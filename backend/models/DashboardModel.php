<?php
/**
 * The totals on the admin's and the area managers' dashboards. Reads only, and
 * across many tables, so they are here rather than in each table's own model.
 *
 * $from is the first day that counts, 'YYYY-MM-DD'. Everything after it counts:
 * nothing here lies in the future.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class DashboardModel
{
    /**
     * A payment that bought something. Money that arrived too late to be used is
     * also 'paid', but has no invoice and is refunded (PaymentService::paidForNothing).
     */
    private const USED_PAYMENT =
        "p.status = 'paid'
         AND EXISTS (SELECT 1 FROM invoices i WHERE i.payment_id = p.payment_id AND i.audience = 'payer')";

    /** What can be drawn over time => [what to add up, FROM, when it happened, which rows]. */
    private const SERIES = [
        'rentals'    => ['COUNT(*)', 'rentals r', 'r.created_at', '1 = 1'],
        'users'      => ['COUNT(*)', 'users u', 'u.created_at', '1 = 1'],
        'complaints' => ['COUNT(*)', 'complaints c', 'c.created_at', '1 = 1'],
        // docs/pricing-rules.md: Equipify keeps the commission and the delivery fee.
        'income'     => ['SUM(p.commission_lkr + p.delivery_fee_lkr)', 'payments p', 'p.paid_at', self::USED_PAYMENT],
    ];

    /** Trips somebody still has to finish, as DeliveryModel::ACTIVE. */
    private const ON_THE_WAY = "('assigned', 'picked_up', 'in_transit')";

    // --------------------------------------------------------------- admin

    /** @return array<string,int> role => accounts, whatever their status */
    public static function usersByRole(): array
    {
        return self::pairs('SELECT role, COUNT(*) FROM users GROUP BY role');
    }

    /** @return array<string,int> status => rentals */
    public static function rentalsByStatus(): array
    {
        return self::pairs('SELECT status, COUNT(*) FROM rentals GROUP BY status');
    }

    public static function pendingDocuments(): int
    {
        return (int) getDbConnection()->query(
            "SELECT COUNT(*) FROM credential_docs WHERE verification_status = 'pending'"
        )->fetchColumn();
    }

    /** Complaints nobody has closed. @return array{open:int,high:int} high = of those, high priority */
    public static function openComplaints(): array
    {
        $row = (array) getDbConnection()->query(
            "SELECT COUNT(*) AS open, COALESCE(SUM(priority = 'high'), 0) AS high
               FROM complaints WHERE status NOT IN ('resolved', 'dismissed')"
        )->fetch();
        return ['open' => (int) $row['open'], 'high' => (int) $row['high']];
    }

    /**
     * What came in since $from. Deposits are the customers' own money and are left
     * out. An early return gives rental fees back, but not the commission.
     *
     * @return array{fees_lkr:float,commission_lkr:float,delivery_fees_lkr:float}
     */
    public static function money(string $from): array
    {
        $stmt = getDbConnection()->prepare(
            "SELECT COALESCE(SUM(p.base_amount_lkr), 0)
                      + (SELECT COALESCE(SUM(c.amount_difference_lkr), 0)
                           FROM rental_change_requests c
                          WHERE c.request_type = 'early_return' AND c.applied_at >= ?) AS fees,
                    COALESCE(SUM(p.commission_lkr), 0) AS commission,
                    COALESCE(SUM(p.delivery_fee_lkr), 0) AS delivery
               FROM payments p
              WHERE p.paid_at >= ? AND " . self::USED_PAYMENT
        );
        $stmt->execute([$from, $from]);
        $row = (array) $stmt->fetch();
        return [
            'fees_lkr'          => (float) $row['fees'],
            'commission_lkr'    => (float) $row['commission'],
            'delivery_fees_lkr' => (float) $row['delivery'],
        ];
    }

    /**
     * @param string $what  a SERIES key
     * @param bool   $byDay false = by month
     * @return array<string,float> 'YYYY-MM-DD' or 'YYYY-MM' => total, only where there is any
     */
    public static function series(string $what, string $from, bool $byDay): array
    {
        [$total, $table, $when, $which] = self::SERIES[$what];
        return self::buckets($total, $table, $when, $which, [], $from, $byDay);
    }

    /**
     * The latest things that happened on the platform.
     *
     * @return array<int,array{kind:string,who:string,about:string,status:string,happened_at:string}>
     */
    public static function recentActivity(int $limit): array
    {
        $name = 'COALESCE(rp.business_name, cu.company_name, u.full_name)';
        $who  = 'LEFT JOIN renting_parties rp ON rp.user_id = u.user_id LEFT JOIN customers cu ON cu.user_id = u.user_id';
        $last = static fn (string $when): string => ' ORDER BY ' . $when . ' DESC LIMIT ' . $limit . ')';

        return getDbConnection()->query(
            "(SELECT 'document' AS kind, " . $name . " AS who, d.doc_type AS about,
                     d.verification_status AS status, d.submitted_at AS happened_at
                FROM credential_docs d JOIN users u ON u.user_id = d.user_id " . $who . $last('d.submitted_at') . "
             UNION ALL
             (SELECT 'complaint', " . $name . ", c.complaint_ref, c.status, c.created_at
                FROM complaints c JOIN users u ON u.user_id = c.complainant_id " . $who . $last('c.created_at') . "
             UNION ALL
             (SELECT 'rental', " . $name . ", r.rental_ref, l.to_status, l.created_at
                FROM rental_status_log l
                JOIN rentals r ON r.rental_id = l.rental_id
                JOIN users u ON u.user_id = r.customer_id " . $who . "
               WHERE l.to_status IN ('requested', 'paid', 'closed')" . $last('l.created_at') . "
             UNION ALL
             (SELECT 'user', " . $name . ', u.role, u.account_status, u.created_at
                FROM users u ' . $who . $last('u.created_at') . '
             ORDER BY happened_at DESC LIMIT ' . $limit
        )->fetchAll();
    }

    // -------------------------------------------------------- area manager

    /**
     * The trips of an area as they are now.
     *
     * @return array{today:int,active:int,late:int,pending:int,failed:int,people_out:int}
     *         today = planned for today; people_out = delivery people with a load
     */
    public static function areaTrips(int $areaId): array
    {
        $stmt = getDbConnection()->prepare(
            "SELECT COALESCE(SUM(DATE(scheduled_at) = CURDATE() AND status <> 'cancelled'), 0) AS today,
                    COALESCE(SUM(status IN " . self::ON_THE_WAY . "), 0) AS active,
                    COALESCE(SUM(status IN " . self::ON_THE_WAY . " AND scheduled_end_at < NOW()), 0) AS late,
                    COALESCE(SUM(status = 'pending'), 0) AS pending,
                    COALESCE(SUM(status = 'failed'), 0) AS failed,
                    COUNT(DISTINCT IF(status IN ('picked_up', 'in_transit'), delivery_personnel_id, NULL)) AS people_out
               FROM deliveries WHERE area_id = ?"
        );
        $stmt->execute([$areaId]);
        return array_map('intval', (array) $stmt->fetch());
    }

    /** @return array<string,float> as series(): deliveries completed in an area */
    public static function areaDelivered(int $areaId, string $from, bool $byDay): array
    {
        return self::buckets('COUNT(*)', 'deliveries d', 'd.delivered_at', "d.status = 'delivered' AND d.area_id = ?", [$areaId], $from, $byDay);
    }

    // ------------------------------------------------------------- helpers

    /**
     * Every argument but $bind and $from is written in this file, never taken from
     * a request.
     *
     * @param array<int,int|string> $bind values for $which
     * @return array<string,float>
     */
    private static function buckets(
        string $total,
        string $table,
        string $when,
        string $which,
        array $bind,
        string $from,
        bool $byDay
    ): array {
        $stmt = getDbConnection()->prepare(
            "SELECT DATE_FORMAT(" . $when . ", '" . ($byDay ? '%Y-%m-%d' : '%Y-%m') . "') AS bucket, " . $total . "
               FROM " . $table . '
              WHERE ' . $which . ' AND ' . $when . ' >= ?
              GROUP BY bucket'
        );
        $stmt->execute(array_merge($bind, [$from]));
        return array_map('floatval', $stmt->fetchAll(PDO::FETCH_KEY_PAIR));
    }

    /** @return array<string,int> */
    private static function pairs(string $sql): array
    {
        return array_map('intval', getDbConnection()->query($sql)->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
