<?php
/**
 * SQL for the `rentals` and `rental_status_log` tables. Only place that
 * reads/writes them.
 *
 * Customer queries (…ForCustomer) always filter on customer_id, so a guessed
 * rental_id never reaches somebody else's rental. Status changes go through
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

    /** A rental with its listing and both parties, as RentalController::present() needs it. */
    private const SELECT =
        "SELECT r.*,
                e.owner_id, e.title, e.serial_no, e.district AS equipment_district,
                e.address AS equipment_address, c.icon AS category_icon,
                (e.status <> 'retired' AND t.is_active = 1 AND c.is_active = 1) AS listing_is_public,
                (SELECT p.photo_id FROM equipment_photos p
                  WHERE p.equipment_id = e.equipment_id
                  ORDER BY p.is_cover DESC, p.sort_order, p.photo_id
                  LIMIT 1) AS cover_photo_id,
                rp.business_name, rp.district AS owner_district, ou.phone AS owner_phone,
                cu.company_name, u.full_name AS customer_name,
                u.district AS customer_district, u.phone AS customer_phone
           FROM rentals r
           JOIN equipment e            ON e.equipment_id = r.equipment_id
           JOIN equipment_types t      ON t.type_id = e.type_id
           JOIN equipment_categories c ON c.category_id = t.category_id
           JOIN renting_parties rp     ON rp.user_id = e.owner_id
           JOIN users ou               ON ou.user_id = e.owner_id
           JOIN customers cu           ON cu.user_id = r.customer_id
           JOIN users u                ON u.user_id = r.customer_id";

    // ------------------------------------------------------------- customer

    /** @return array<string,mixed>|null */
    public static function findForCustomer(int $rentalId, int $customerId): ?array
    {
        $stmt = getDbConnection()->prepare(
            self::SELECT . ' WHERE r.rental_id = :id AND r.customer_id = :customer_id'
        );
        $stmt->execute([':id' => $rentalId, ':customer_id' => $customerId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param string[] $statuses empty = every status
     * @return array<int,array<string,mixed>> newest first
     */
    public static function pageForCustomer(int $customerId, array $statuses, int $limit, int $offset): array
    {
        $where = 'r.customer_id = ?';
        if ($statuses !== []) {
            $where .= ' AND r.status IN (' . implode(', ', array_fill(0, count($statuses), '?')) . ')';
        }
        $stmt = getDbConnection()->prepare(
            self::SELECT . ' WHERE ' . $where . '
              ORDER BY r.created_at DESC, r.rental_id DESC
              LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute(array_merge([$customerId], array_values($statuses)));
        return $stmt->fetchAll();
    }

    /** @return array<string,int> status => count, only for statuses that have rentals */
    public static function statusCountsForCustomer(int $customerId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT status, COUNT(*) AS n FROM rentals WHERE customer_id = :customer_id GROUP BY status'
        );
        $stmt->execute([':customer_id' => $customerId]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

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

    private static function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
