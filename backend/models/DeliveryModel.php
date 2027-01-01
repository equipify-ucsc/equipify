<?php
/**
 * SQL for the `deliveries` and `delivery_status_log` tables. Only place that
 * reads/writes them.
 *
 * Area manager queries (…ForArea) always filter on area_id and the delivery
 * person's (…ForPerson) on who the trip is assigned to, so a guessed
 * delivery_id never reaches somebody else's trip. Status changes go through
 * DeliveryService, which writes the log row and the notifications with them.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class DeliveryModel
{
    /** Statuses in which a trip occupies its vehicle and its delivery person. */
    public const ACTIVE = ['assigned', 'picked_up', 'in_transit'];

    /** Status => the column that records when it was entered ('pending' is created_at). */
    private const STATUS_TIMES = [
        'picked_up'  => 'picked_up_at',
        'in_transit' => 'in_transit_at',
        'delivered'  => 'delivered_at',
        'failed'     => 'failed_at',
        'cancelled'  => 'cancelled_at',
    ];

    /** Statuses in which a delivery person has nothing left to do: their history. */
    public const FINISHED = ['delivered', 'failed', 'cancelled'];

    /** When a finished trip ended. */
    private const ENDED_AT =
        "CASE d.status WHEN 'delivered' THEN d.delivered_at WHEN 'failed' THEN d.failed_at ELSE d.cancelled_at END";

    /** The day the area manager looks a trip up by: when it ended, else when it is planned, else when it is due. */
    private const AREA_DAY =
        "CASE WHEN d.status IN ('delivered', 'failed', 'cancelled') THEN " . self::ENDED_AT . "
              WHEN d.status = 'pending' THEN IF(d.trip_type = 'return', r.end_date, r.start_date - INTERVAL 1 DAY)
              ELSE d.scheduled_at END";

    /** Sort key of the delivery person's list => ORDER BY. */
    public const PERSON_SORTS = [
        'scheduled_asc'  => 'd.scheduled_at, d.delivery_id',
        'scheduled_desc' => 'd.scheduled_at DESC, d.delivery_id DESC',
        'ended_desc'     => self::ENDED_AT . ' DESC, d.delivery_id DESC',
        'ended_asc'      => self::ENDED_AT . ', d.delivery_id',
        'customer'       => 'customer_name, d.delivery_id',
        'reference'      => 'd.delivery_id',
    ];

    /** A trip with the rental, both parties, and who is assigned to it. */
    private const SELECT =
        'SELECT d.*, r.rental_ref, r.status AS rental_status, r.customer_id, r.units, r.start_date, r.end_date, r.notes AS site_notes,
                e.owner_id, e.title AS equipment_title, c.icon AS category_icon,
                rp.business_name AS owner_name, ou.phone AS owner_phone,
                COALESCE(cu.company_name, u.full_name) AS customer_name,
                v.plate_number AS vehicle_plate_number, v.vehicle_type, dp.full_name AS delivery_person_name,
                (SELECT w.rating FROM reviews w
                  WHERE w.delivery_id = d.delivery_id AND w.reviewer_id = d.delivery_personnel_id) AS person_gave
           FROM deliveries d
           JOIN rentals r          ON r.rental_id = d.rental_id
           JOIN equipment e        ON e.equipment_id = r.equipment_id
           JOIN equipment_types t  ON t.type_id = e.type_id
           JOIN equipment_categories c ON c.category_id = t.category_id
           JOIN renting_parties rp ON rp.user_id = e.owner_id
           JOIN users ou           ON ou.user_id = e.owner_id
           JOIN customers cu       ON cu.user_id = r.customer_id
           JOIN users u            ON u.user_id = r.customer_id
      LEFT JOIN vehicles v         ON v.vehicle_id = d.vehicle_id
      LEFT JOIN users dp           ON dp.user_id = d.delivery_personnel_id';

    /**
     * Adds the outbound trip of a rental that has just been paid, routed to the
     * area that covers the pickup district (NULL when none does yet). Needs a
     * transaction: the reference is built from the new id.
     *
     * @return int|null the new delivery_id, or null when there is nothing to
     *         add: self pickup, not paid, or the trip is already there
     */
    public static function createFromRental(int $rentalId): ?int
    {
        $db   = getDbConnection();
        $stmt = $db->prepare(
            "INSERT INTO deliveries
                 (rental_id, trip_type, area_id, pickup_address, pickup_district,
                  dropoff_address, dropoff_district, contact_name, contact_phone)
             SELECT r.rental_id, 'outbound', ad.area_id, e.address, e.district,
                    r.delivery_address, r.delivery_district, r.onsite_contact_name, r.onsite_contact_phone
               FROM rentals r
               JOIN equipment e            ON e.equipment_id = r.equipment_id
               LEFT JOIN area_districts ad ON ad.district = e.district
              WHERE r.rental_id = :id
                AND r.status = 'paid'
                AND r.logistics = 'platform_delivery'
                AND NOT EXISTS (SELECT 1 FROM deliveries d
                                 WHERE d.rental_id = r.rental_id AND d.trip_type = 'outbound')"
        );
        $stmt->execute([':id' => $rentalId]);
        if ($stmt->rowCount() === 0) {
            return null;
        }
        return self::numbered(null);
    }

    /**
     * Adds the return trip of a rental: from where the customer has the equipment
     * back to the renting party, routed to the area that covers the customer's
     * district. Needs a transaction, like createFromRental().
     *
     * @return int the new delivery_id
     */
    public static function createReturn(int $rentalId, string $address, string $district, int $customerId): int
    {
        getDbConnection()->prepare(
            "INSERT INTO deliveries
                 (rental_id, trip_type, area_id, pickup_address, pickup_district,
                  dropoff_address, dropoff_district, contact_name, contact_phone)
             SELECT r.rental_id, 'return', (SELECT ad.area_id FROM area_districts ad WHERE ad.district = :area_of),
                    :address, :district, e.address, e.district, r.onsite_contact_name, r.onsite_contact_phone
               FROM rentals r
               JOIN equipment e ON e.equipment_id = r.equipment_id
              WHERE r.rental_id = :id"
        )->execute([':area_of' => $district, ':address' => $address, ':district' => $district, ':id' => $rentalId]);
        return self::numbered($customerId);
    }

    /** Gives the trip that was just inserted its reference and first log row. */
    private static function numbered(?int $createdBy): int
    {
        $db         = getDbConnection();
        $deliveryId = (int) $db->lastInsertId();
        $db->prepare(
            "UPDATE deliveries SET delivery_ref = CONCAT('DL-', LPAD(delivery_id, 6, '0')) WHERE delivery_id = ?"
        )->execute([$deliveryId]);
        self::logStatus($deliveryId, null, 'pending', $createdBy, null);
        return $deliveryId;
    }

    /**
     * Puts a locked, cancelled return trip back to pending: a rental has one
     * return trip at most (uq_deliveries_rental_trip).
     */
    public static function reopenReturn(int $deliveryId, string $address, string $district): void
    {
        getDbConnection()->prepare(
            "UPDATE deliveries
                SET status = 'pending', pickup_address = :address, pickup_district = :district,
                    area_id = (SELECT ad.area_id FROM area_districts ad WHERE ad.district = :area_of),
                    vehicle_id = NULL, delivery_personnel_id = NULL, assigned_by = NULL,
                    scheduled_at = NULL, scheduled_end_at = NULL, assigned_at = NULL,
                    picked_up_at = NULL, in_transit_at = NULL, failed_at = NULL, cancelled_at = NULL,
                    failure_reason = NULL, cancel_reason = NULL
              WHERE delivery_id = :id"
        )->execute([':address' => $address, ':district' => $district, ':area_of' => $district, ':id' => $deliveryId]);
    }

    /** The return trip of a rental, whatever its status. @return array<string,mixed>|null */
    public static function findReturn(int $rentalId): ?array
    {
        $stmt = getDbConnection()->prepare(self::SELECT . " WHERE d.rental_id = ? AND d.trip_type = 'return'");
        $stmt->execute([$rentalId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @param int|null $changedBy null = the system */
    public static function logStatus(int $deliveryId, ?string $from, string $to, ?int $changedBy, ?string $note): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO delivery_status_log (delivery_id, from_status, to_status, changed_by, note)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$deliveryId, $from, $to, $changedBy, $note]);
    }

    /** @return array<string,mixed>|null */
    public static function find(int $deliveryId): ?array
    {
        $stmt = getDbConnection()->prepare(self::SELECT . ' WHERE d.delivery_id = :id');
        $stmt->execute([':id' => $deliveryId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** find(), but only a trip of this area. @return array<string,mixed>|null */
    public static function findForArea(int $deliveryId, int $areaId): ?array
    {
        $trip = self::find($deliveryId);
        return $trip !== null && (int) $trip['area_id'] === $areaId ? $trip : null;
    }

    /** find(), but only a trip assigned to this delivery person. @return array<string,mixed>|null */
    public static function findForPerson(int $deliveryId, int $userId): ?array
    {
        $trip = self::find($deliveryId);
        return $trip !== null && (int) $trip['delivery_personnel_id'] === $userId ? $trip : null;
    }

    /** find(), but only a trip of a rental of this customer. @return array<string,mixed>|null */
    public static function findForCustomer(int $deliveryId, int $customerId): ?array
    {
        $trip = self::find($deliveryId);
        return $trip !== null && (int) $trip['customer_id'] === $customerId ? $trip : null;
    }

    /**
     * Holds the trip until the transaction ends. Read it again after this: only
     * then is its status certain to stay what it says.
     */
    public static function lock(int $deliveryId): void
    {
        getDbConnection()->prepare('SELECT delivery_id FROM deliveries WHERE delivery_id = ? FOR UPDATE')
            ->execute([$deliveryId]);
    }

    /**
     * Gives a locked trip a vehicle, a person and a time window. A trip that had
     * failed or been cancelled starts again; what happened before is in its log.
     *
     * @param array{vehicle_id:int,delivery_personnel_id:int,scheduled_at:string,scheduled_end_at:string} $plan
     */
    public static function assign(int $deliveryId, int $assignedBy, array $plan): void
    {
        getDbConnection()->prepare(
            "UPDATE deliveries
                SET status = 'assigned', vehicle_id = :vehicle_id, delivery_personnel_id = :person_id,
                    scheduled_at = :scheduled_at, scheduled_end_at = :scheduled_end_at,
                    assigned_by = :assigned_by, assigned_at = CURRENT_TIMESTAMP, late_alerted_at = NULL,
                    picked_up_at = NULL, in_transit_at = NULL, failed_at = NULL, cancelled_at = NULL,
                    failure_reason = NULL, cancel_reason = NULL
              WHERE delivery_id = :id"
        )->execute([
            ':vehicle_id'       => $plan['vehicle_id'],
            ':person_id'        => $plan['delivery_personnel_id'],
            ':scheduled_at'     => $plan['scheduled_at'],
            ':scheduled_end_at' => $plan['scheduled_end_at'],
            ':assigned_by'      => $assignedBy,
            ':id'               => $deliveryId,
        ]);
    }

    /**
     * Moves a locked trip on. $reason is stored for failed and cancelled.
     */
    public static function setStatus(int $deliveryId, string $to, ?string $reason = null): void
    {
        $set  = ['status = :to', self::STATUS_TIMES[$to] . ' = CURRENT_TIMESTAMP'];
        $bind = [':to' => $to, ':id' => $deliveryId];
        if ($to === 'failed' || $to === 'cancelled') {
            $set[] = ($to === 'failed' ? 'failure_reason' : 'cancel_reason') . ' = :reason';
            $bind[':reason'] = $reason;
        }
        getDbConnection()->prepare('UPDATE deliveries SET ' . implode(', ', $set) . ' WHERE delivery_id = :id')
            ->execute($bind);
    }

    /**
     * Who and what is already on a trip that overlaps this window. A trip still
     * on the road after its window has passed counts until now.
     *
     * @param int $exceptId the trip being planned
     * @return array{vehicles:int[],people:int[]}
     */
    public static function busyBetween(string $from, string $to, int $exceptId): array
    {
        $stmt = getDbConnection()->prepare(
            "SELECT vehicle_id, delivery_personnel_id
               FROM deliveries
              WHERE delivery_id <> ?
                AND scheduled_at < ?
                AND ((status = 'assigned' AND scheduled_end_at > ?)
                     OR (status IN ('picked_up', 'in_transit') AND GREATEST(scheduled_end_at, NOW()) > ?))"
        );
        $stmt->execute([$exceptId, $to, $from, $from]);
        $rows = $stmt->fetchAll();
        return [
            'vehicles' => array_map('intval', array_column($rows, 'vehicle_id')),
            'people'   => array_map('intval', array_column($rows, 'delivery_personnel_id')),
        ];
    }

    /** Whether somebody still has a trip to make. */
    public static function personHasActiveTrip(int $userId): bool
    {
        $stmt = getDbConnection()->prepare(
            "SELECT 1 FROM deliveries
              WHERE delivery_personnel_id = ? AND status IN ('" . implode("', '", self::ACTIVE) . "') LIMIT 1"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * @param string[]             $statuses only trips in one of these
     * @param array<string,string> $filters  see personFilter()
     * @param string               $sort     a PERSON_SORTS key
     * @return array<int,array<string,mixed>>
     */
    public static function pageForPerson(int $userId, array $statuses, array $filters, string $sort, int $limit, int $offset): array
    {
        [$where, $bind] = self::personFilter($userId, $statuses, $filters);
        $stmt = getDbConnection()->prepare(
            self::SELECT . ' WHERE ' . $where . '
              ORDER BY ' . self::PERSON_SORTS[$sort] . '
              LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /**
     * @param string[]             $statuses
     * @param array<string,string> $filters
     * @return array<string,int> status => count, only for statuses that have any
     */
    public static function statusCountsForPerson(int $userId, array $statuses, array $filters): array
    {
        [$where, $bind] = self::personFilter($userId, $statuses, $filters);
        $stmt = getDbConnection()->prepare(
            'SELECT status, COUNT(*) AS n FROM (' . self::SELECT . ' WHERE ' . $where . ') AS mine GROUP BY status'
        );
        $stmt->execute($bind);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /**
     * Every filter is '' when it is not used:
     *   q          part of a reference, the equipment, the customer or an address
     *   trip_type  outbound or return
     *   from, to   the days a finished trip ended between, both included
     *
     * @param string[]                                                    $statuses
     * @param array{q:string,trip_type:string,from:string,to:string} $filters
     * @return array{0:string,1:array<int,int|string>} WHERE and its values
     */
    private static function personFilter(int $userId, array $statuses, array $filters): array
    {
        [$where, $bind] = self::tripFilter($filters, self::ENDED_AT);
        return [
            'd.delivery_personnel_id = ? AND d.status IN (' . implode(', ', array_fill(0, count($statuses), '?')) . ')' . $where,
            array_merge([$userId], array_values($statuses), $bind),
        ];
    }

    /**
     * personFilter()'s filters, plus 'person' and 'vehicle' (0 = any). The dates
     * are AREA_DAY's, and q also finds the delivery person and the plate.
     *
     * @param array{q:string,trip_type:string,from:string,to:string,person:int,vehicle:int} $filters
     * @return array{0:string,1:array<int,int|string>} WHERE and its values
     */
    private static function areaFilter(int $areaId, array $filters): array
    {
        [$where, $bind] = self::tripFilter($filters, self::AREA_DAY, 'dp.full_name, v.plate_number');
        foreach (['person' => 'd.delivery_personnel_id', 'vehicle' => 'd.vehicle_id'] as $key => $column) {
            if ($filters[$key] !== 0) {
                $where .= ' AND ' . $column . ' = ?';
                $bind[] = $filters[$key];
            }
        }
        return ['d.area_id = ?' . $where, array_merge([$areaId], $bind)];
    }

    /**
     * What both lists filter by, to put behind their own first condition.
     *
     * @param array<string,mixed> $filters
     * @param string              $day     the SQL date 'from' and 'to' are about
     * @param string              $alsoIn  more columns for q to search
     * @return array{0:string,1:array<int,string>}
     */
    private static function tripFilter(array $filters, string $day, string $alsoIn = "''"): array
    {
        $where = '';
        $bind  = [];
        if ($filters['trip_type'] !== '') {
            $where .= ' AND d.trip_type = ?';
            $bind[] = $filters['trip_type'];
        }
        if ($filters['from'] !== '') {
            $where .= ' AND ' . $day . ' >= ?';
            $bind[] = $filters['from'];
        }
        if ($filters['to'] !== '') {
            $where .= ' AND ' . $day . ' < ? + INTERVAL 1 DAY';
            $bind[] = $filters['to'];
        }
        if ($filters['q'] !== '') {
            $where .= " AND CONCAT_WS(' ', d.delivery_ref, r.rental_ref, e.title, cu.company_name, u.full_name,
                                      d.pickup_address, d.pickup_district,
                                      d.dropoff_address, d.dropoff_district, " . $alsoIn . ") LIKE ?";
            $bind[] = '%' . addcslashes($filters['q'], '%_\\') . '%';
        }
        return [$where, $bind];
    }

    /**
     * Gives an area the pending trips that were waiting for one, now that it
     * covers their pickup district.
     *
     * @return int how many
     */
    public static function routeWaiting(int $areaId): int
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE deliveries d
               JOIN area_districts ad ON ad.district = d.pickup_district
                SET d.area_id = ad.area_id
              WHERE ad.area_id = :area_id AND d.area_id IS NULL AND d.status = 'pending'"
        );
        $stmt->execute([':area_id' => $areaId]);
        return $stmt->rowCount();
    }

    /**
     * @param string              $status  '' = every status
     * @param array<string,mixed> $filters see areaFilter()
     * @return array<int,array<string,mixed>> open trips first, the soonest due
     *         first; then the ones that are over, the latest first
     */
    public static function pageForArea(int $areaId, string $status, array $filters, int $limit, int $offset): array
    {
        [$where, $bind] = self::areaFilter($areaId, $filters);
        if ($status !== '') {
            $where .= ' AND d.status = ?';
            $bind[] = $status;
        }
        $stmt = getDbConnection()->prepare(
            self::SELECT . ' WHERE ' . $where . "
              ORDER BY d.status IN ('delivered', 'cancelled'),
                       IF(d.status IN ('delivered', 'cancelled'), " . self::ENDED_AT . ", NULL) DESC,
                       IF(d.trip_type = 'return', r.end_date, r.start_date), d.delivery_id
              LIMIT " . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /**
     * @param array<string,mixed> $filters see areaFilter()
     * @return array<string,int> status => count, only for statuses that have trips
     */
    public static function statusCountsForArea(int $areaId, array $filters): array
    {
        [$where, $bind] = self::areaFilter($areaId, $filters);
        $stmt = getDbConnection()->prepare(
            'SELECT status, COUNT(*) AS n FROM (' . self::SELECT . ' WHERE ' . $where . ') AS trips GROUP BY status'
        );
        $stmt->execute($bind);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    // ---------------------------------------------------------- late trips

    /** Unfinished trips whose window has passed and whose managers have not been told. */
    private const LATE_UNTOLD =
        "late_alerted_at IS NULL AND scheduled_end_at < NOW()
         AND status IN ('assigned', 'picked_up', 'in_transit')";

    /** @return int[] delivery ids */
    public static function lateUntold(): array
    {
        return array_map('intval', getDbConnection()->query(
            'SELECT delivery_id FROM deliveries WHERE ' . self::LATE_UNTOLD . ' ORDER BY delivery_id'
        )->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return bool false when another request got there first, or it is not late any more */
    public static function markLateTold(int $deliveryId): bool
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE deliveries SET late_alerted_at = CURRENT_TIMESTAMP WHERE delivery_id = ? AND ' . self::LATE_UNTOLD
        );
        $stmt->execute([$deliveryId]);
        return $stmt->rowCount() === 1;
    }
}
