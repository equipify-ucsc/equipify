<?php
/**
 * SQL for the `rentals` and `rental_status_log` tables. Only place that
 * reads/writes them.
 *
 * Customer queries (…ForCustomer) always filter on customer_id and renting
 * party queries (…ForOwner) on the listing's owner_id, so a guessed rental_id
 * never reaches somebody else's rental. Status changes go through
 * RentalService, which writes the log row and the notification with them.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class RentalModel
{
    /** Status => the column that records when it was entered ('requested' is created_at). */
    private const STATUS_TIMES = [
        'accepted'         => 'accepted_at',
        'agreement_signed' => 'agreement_signed_at',
        'paid'             => 'paid_at',
        'active'           => 'active_at',
        'overdue'          => 'overdue_at',
        'returned'         => 'returned_at',
        'closed'           => 'closed_at',
        'rejected'         => 'rejected_at',
        'cancelled'        => 'cancelled_at',
        'expired'          => 'expired_at',
    ];

    /** Columns a status change may set along with the status. */
    private const TRANSITION_COLUMNS = ['pay_by', 'reject_reason', 'cancel_reason'];

    /**
     * A rental with its listing, both parties, how far its handover and its return
     * are, its latest change request and the ratings given for it, as
     * RentalController::present() needs it.
     */
    private const SELECT =
        "SELECT r.*,
                e.owner_id, e.title, e.serial_no, e.district AS equipment_district,
                e.address AS equipment_address, c.icon AS category_icon,
                (e.status <> 'retired' AND t.is_active = 1 AND c.is_active = 1) AS listing_is_public,
                (SELECT p.photo_id FROM equipment_photos p
                  WHERE p.equipment_id = e.equipment_id
                  ORDER BY p.is_cover DESC, p.sort_order, p.photo_id
                  LIMIT 1) AS cover_photo_id,
                (SELECT i.invoice_id FROM invoices i
                   JOIN payments pay ON pay.payment_id = i.payment_id
                  WHERE pay.rental_id = r.rental_id AND pay.purpose = 'rental' AND i.audience = 'payer'
                  LIMIT 1) AS payer_invoice_id,
                rp.business_name, rp.district AS owner_district, ou.phone AS owner_phone,
                cu.company_name, u.full_name AS customer_name,
                u.district AS customer_district, u.phone AS customer_phone,
                ins.created_at AS inspected_at, ins.acknowledged_at,
                d.delivery_ref, d.status AS delivery_status, d.scheduled_at, d.scheduled_end_at,
                rd.delivery_ref AS return_ref, rd.status AS return_status,
                rd.scheduled_at AS return_scheduled_at, rd.scheduled_end_at AS return_scheduled_end_at,
                rd.pickup_address AS return_pickup_address, rd.pickup_district AS return_pickup_district,
                post.created_at AS return_inspected_at, post.damage_noted AS return_damage_noted,
                dc.status AS claim_status, dc.estimated_cost_lkr, dc.awarded_lkr,
                (SELECT COALESCE(SUM(l.amount_lkr), 0) FROM deposit_ledger l
                  WHERE l.rental_id = r.rental_id AND l.entry_type = 'release') AS deposit_released_lkr,
                (SELECT COALESCE(SUM(l.amount_lkr), 0) FROM deposit_ledger l
                  WHERE l.rental_id = r.rental_id AND l.entry_type = 'capture') AS deposit_captured_lkr,
                ch.change_request_id, ch.request_type AS change_type, ch.status AS change_status,
                ch.requested_end_date AS change_end_date, ch.amount_difference_lkr AS change_amount_lkr,
                ch.pay_by AS change_pay_by, ch.applied_at AS change_applied_at,
                d.delivery_id, dpu.full_name AS delivery_person_name,
                rd.delivery_id AS return_id, rdu.full_name AS return_person_name,
                (SELECT v.rating FROM reviews v
                  WHERE v.rental_id = r.rental_id AND v.reviewer_id = r.customer_id) AS customer_gave_rental,
                (SELECT v.rating FROM reviews v
                  WHERE v.rental_id = r.rental_id AND v.reviewer_id = e.owner_id) AS owner_gave_rental,
                (SELECT v.rating FROM reviews v
                  WHERE v.delivery_id = d.delivery_id AND v.reviewer_id = r.customer_id) AS customer_gave_delivery,
                (SELECT v.rating FROM reviews v
                  WHERE v.delivery_id = rd.delivery_id AND v.reviewer_id = r.customer_id) AS customer_gave_return
           FROM rentals r
           JOIN equipment e            ON e.equipment_id = r.equipment_id
           JOIN equipment_types t      ON t.type_id = e.type_id
           JOIN equipment_categories c ON c.category_id = t.category_id
           JOIN renting_parties rp     ON rp.user_id = e.owner_id
           JOIN users ou               ON ou.user_id = e.owner_id
           JOIN customers cu           ON cu.user_id = r.customer_id
           JOIN users u                ON u.user_id = r.customer_id
      LEFT JOIN inspections ins        ON ins.rental_id = r.rental_id AND ins.inspection_type = 'pre_handover'
      LEFT JOIN deliveries d           ON d.rental_id = r.rental_id AND d.trip_type = 'outbound'
      LEFT JOIN deliveries rd          ON rd.rental_id = r.rental_id AND rd.trip_type = 'return'
      LEFT JOIN inspections post       ON post.rental_id = r.rental_id AND post.inspection_type = 'post_return'
      LEFT JOIN damage_claims dc       ON dc.rental_id = r.rental_id
      LEFT JOIN rental_change_requests ch ON ch.change_request_id =
                (SELECT MAX(c2.change_request_id) FROM rental_change_requests c2 WHERE c2.rental_id = r.rental_id)
      LEFT JOIN users dpu              ON dpu.user_id = d.delivery_personnel_id
      LEFT JOIN users rdu              ON rdu.user_id = rd.delivery_personnel_id";

    /** Whose rentals a query may see. */
    private const OF_CUSTOMER = 'r.customer_id = ?';
    private const OF_OWNER    = 'e.owner_id = ?';

    // --------------------------------------------------------------- reads

    /** @return array<string,mixed>|null */
    public static function findForCustomer(int $rentalId, int $customerId): ?array
    {
        return self::find($rentalId, self::OF_CUSTOMER, $customerId);
    }

    /** @return array<string,mixed>|null */
    public static function findForOwner(int $rentalId, int $ownerId): ?array
    {
        return self::find($rentalId, self::OF_OWNER, $ownerId);
    }

    /**
     * @param string[] $statuses empty = every status
     * @return array<int,array<string,mixed>> newest first
     */
    public static function pageForCustomer(int $customerId, array $statuses, int $limit, int $offset): array
    {
        return self::page(self::OF_CUSTOMER, $customerId, $statuses, $limit, $offset);
    }

    /**
     * @param string[] $statuses empty = every status
     * @return array<int,array<string,mixed>> newest first
     */
    public static function pageForOwner(int $ownerId, array $statuses, int $limit, int $offset): array
    {
        return self::page(self::OF_OWNER, $ownerId, $statuses, $limit, $offset);
    }

    /** @return array<string,int> status => count, only for statuses that have rentals */
    public static function statusCountsForCustomer(int $customerId): array
    {
        return self::statusCounts(self::OF_CUSTOMER, $customerId);
    }

    /** @return array<string,int> status => count, only for statuses that have rentals */
    public static function statusCountsForOwner(int $ownerId): array
    {
        return self::statusCounts(self::OF_OWNER, $ownerId);
    }

    /** Has somebody booked this listing, or not finished with it? The statuses that hold stock. */
    public static function listingHasOpen(int $equipmentId): bool
    {
        $stmt = getDbConnection()->prepare(
            "SELECT 1 FROM rentals
              WHERE equipment_id = ?
                AND status IN ('accepted', 'agreement_signed', 'paid', 'active', 'overdue', 'returned')
              LIMIT 1"
        );
        $stmt->execute([$equipmentId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * What the rental agreement states about the parties and the equipment, on
     * top of the rental's own columns.
     *
     * @return array<string,mixed>|null
     */
    public static function findForAgreement(int $rentalId): ?array
    {
        $stmt = getDbConnection()->prepare(
            "SELECT r.*, e.title, e.serial_no, e.condition_grade, e.address AS pickup_address,
                    rp.business_name, rp.business_reg_no, rp.business_address,
                    COALESCE(cu.company_name, u.full_name) AS customer_name,
                    COALESCE(NULLIF(cu.billing_address, ''), u.address_line) AS customer_address
               FROM rentals r
               JOIN equipment e        ON e.equipment_id = r.equipment_id
               JOIN renting_parties rp ON rp.user_id = e.owner_id
               JOIN customers cu       ON cu.user_id = r.customer_id
               JOIN users u            ON u.user_id = r.customer_id
              WHERE r.rental_id = :id"
        );
        $stmt->execute([':id' => $rentalId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    // -------------------------------------------------------------- insert

    /**
     * Stores a new request with its reference and response deadline (the end of
     * tomorrow). Needs a transaction: the reference is built from the new id,
     * so it takes a second statement.
     *
     * @param array<string,mixed> $v validated fields plus the price (see RentalService::place)
     * @return int the new rental_id
     */
    public static function insert(int $customerId, array $v): int
    {
        $db   = getDbConnection();
        $stmt = $db->prepare(
            "INSERT INTO rentals
                 (customer_id, equipment_id, units, start_date, end_date, logistics,
                  delivery_address, delivery_district, onsite_contact_name,
                  onsite_contact_phone, notes, daily_rate_lkr, rental_fee_lkr,
                  delivery_fee_lkr, deposit_lkr, total_lkr, respond_by)
             VALUES (:customer_id, :equipment_id, :units, :start_date, :end_date, :logistics,
                     :delivery_address, :delivery_district, :contact_name,
                     :contact_phone, :notes, :daily_rate_lkr, :rental_fee_lkr,
                     :delivery_fee_lkr, :deposit_lkr, :total_lkr,
                     TIMESTAMP(CURDATE() + INTERVAL 1 DAY, '23:59:59'))"
        );
        $stmt->execute([
            ':customer_id'       => $customerId,
            ':equipment_id'      => $v['equipment_id'],
            ':units'             => $v['units'],
            ':start_date'        => $v['start_date'],
            ':end_date'          => $v['end_date'],
            ':logistics'         => $v['logistics'],
            ':delivery_address'  => $v['delivery_address'],
            ':delivery_district' => $v['delivery_district'],
            ':contact_name'      => $v['contact_name'],
            ':contact_phone'     => $v['contact_phone'],
            ':notes'             => $v['notes'],
            ':daily_rate_lkr'    => self::money($v['daily_rate_lkr']),
            ':rental_fee_lkr'    => self::money($v['rental_fee_lkr']),
            ':delivery_fee_lkr'  => self::money($v['delivery_fee_lkr']),
            ':deposit_lkr'       => self::money($v['deposit_lkr']),
            ':total_lkr'         => self::money($v['total_lkr']),
        ]);
        $rentalId = (int) $db->lastInsertId();

        $stmt = $db->prepare(
            "UPDATE rentals SET rental_ref = CONCAT('RQ-', LPAD(rental_id, 6, '0')) WHERE rental_id = :id"
        );
        $stmt->execute([':id' => $rentalId]);
        return $rentalId;
    }

    // --------------------------------------------------------------- status

    /**
     * Moves a rental on, but only if it is still in $from: two people acting at
     * once can never both succeed.
     *
     * @param array<string,?string> $extra TRANSITION_COLUMNS to set as well
     * @return bool false when the rental had already left $from
     */
    public static function changeStatus(int $rentalId, string $from, string $to, array $extra = []): bool
    {
        $set  = ['status = :to', self::STATUS_TIMES[$to] . ' = CURRENT_TIMESTAMP'];
        $bind = [':to' => $to, ':id' => $rentalId, ':from' => $from];
        foreach ($extra as $column => $value) {
            if (!in_array($column, self::TRANSITION_COLUMNS, true)) {
                throw new InvalidArgumentException('A status change cannot set ' . $column . '.');
            }
            $set[] = $column . ' = :' . $column;
            $bind[':' . $column] = $value;
        }
        $stmt = getDbConnection()->prepare(
            'UPDATE rentals SET ' . implode(', ', $set) . ' WHERE rental_id = :id AND status = :from'
        );
        $stmt->execute($bind);
        return $stmt->rowCount() === 1;
    }

    /**
     * Holds the rental until the transaction ends. Read it again after this: only
     * then is what it says certain to stay true.
     */
    public static function lock(int $rentalId): void
    {
        getDbConnection()->prepare('SELECT rental_id FROM rentals WHERE rental_id = ? FOR UPDATE')
            ->execute([$rentalId]);
    }

    /** @param string $how self_return or platform_return */
    public static function setReturnLogistics(int $rentalId, string $how): void
    {
        getDbConnection()->prepare('UPDATE rentals SET return_logistics = ? WHERE rental_id = ?')
            ->execute([$how, $rentalId]);
    }

    /**
     * Gives a locked rental a new end date, and adds what that costs to its price.
     *
     * @param string $differenceLkr e.g. '24000.00', negative for an early return
     */
    public static function moveEnd(int $rentalId, string $endDate, string $differenceLkr): void
    {
        getDbConnection()->prepare(
            'UPDATE rentals
                SET end_date = ?, rental_fee_lkr = rental_fee_lkr + ?, total_lkr = total_lkr + ?
              WHERE rental_id = ?'
        )->execute([$endDate, $differenceLkr, $differenceLkr, $rentalId]);
    }

    /** @param int|null $changedBy null = the system */
    public static function logStatus(int $rentalId, ?string $from, string $to, ?int $changedBy, ?string $note): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO rental_status_log (rental_id, from_status, to_status, changed_by, note)
             VALUES (:rental_id, :from_status, :to_status, :changed_by, :note)'
        );
        $stmt->execute([
            ':rental_id'   => $rentalId,
            ':from_status' => $from,
            ':to_status'   => $to,
            ':changed_by'  => $changedBy,
            ':note'        => $note,
        ]);
    }

    /** The log, oldest first, with the role of whoever made each change. @return array<int,array<string,mixed>> */
    public static function history(int $rentalId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT l.from_status, l.to_status, l.note, l.created_at, u.role AS changed_by_role
               FROM rental_status_log l
               LEFT JOIN users u ON u.user_id = l.changed_by
              WHERE l.rental_id = :id
              ORDER BY l.log_id'
        );
        $stmt->execute([':id' => $rentalId]);
        return $stmt->fetchAll();
    }

    /**
     * Rentals of every customer whose response or payment deadline has passed.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function pastDeadline(): array
    {
        return getDbConnection()->query(
            "SELECT r.rental_id, r.rental_ref, r.status, r.customer_id, e.owner_id, e.title
               FROM rentals r
               JOIN equipment e ON e.equipment_id = r.equipment_id
              WHERE (r.status = 'requested' AND r.respond_by < NOW())
                 OR (r.status IN ('accepted', 'agreement_signed') AND r.pay_by < NOW())
              ORDER BY r.rental_id"
        )->fetchAll();
    }

    // ------------------------------------------------------------- helpers

    /** @param string $scope OF_CUSTOMER or OF_OWNER */
    private static function find(int $rentalId, string $scope, int $userId): ?array
    {
        $stmt = getDbConnection()->prepare(self::SELECT . ' WHERE r.rental_id = ? AND ' . $scope);
        $stmt->execute([$rentalId, $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @param string[] $statuses */
    private static function page(string $scope, int $userId, array $statuses, int $limit, int $offset): array
    {
        $where = $scope;
        if ($statuses !== []) {
            $where .= ' AND r.status IN (' . implode(', ', array_fill(0, count($statuses), '?')) . ')';
        }
        $stmt = getDbConnection()->prepare(
            self::SELECT . ' WHERE ' . $where . '
              ORDER BY r.created_at DESC, r.rental_id DESC
              LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute(array_merge([$userId], array_values($statuses)));
        return $stmt->fetchAll();
    }

    /** @return array<string,int> */
    private static function statusCounts(string $scope, int $userId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT r.status, COUNT(*) AS n
               FROM rentals r
               JOIN equipment e ON e.equipment_id = r.equipment_id
              WHERE ' . $scope . '
              GROUP BY r.status'
        );
        $stmt->execute([$userId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    private static function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
