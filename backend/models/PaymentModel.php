<?php
/**
 * SQL for the `payments` table. Only place that reads/writes it.
 *
 * The customer's queries (…ForPayer) always filter on payer_id, so a guessed
 * order id never reaches somebody else's payment. The amounts are written once
 * and never changed; only PaymentService moves the status.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class PaymentModel
{
    /** A payment with what it was for, who earns it and the payer's invoice. */
    private const SELECT =
        "SELECT p.*, r.rental_ref, r.status AS rental_status, COALESCE(e.title, j.title) AS title,
                COALESCE(rp.business_name, u.full_name) AS payee_name,
                i.invoice_id, i.invoice_no
           FROM payments p
           JOIN users u                ON u.user_id = p.payee_id
           LEFT JOIN renting_parties rp ON rp.user_id = p.payee_id
           LEFT JOIN rentals r          ON r.rental_id = p.rental_id
           LEFT JOIN equipment e        ON e.equipment_id = r.equipment_id
           LEFT JOIN jobs j             ON j.job_id = p.job_id
           LEFT JOIN invoices i         ON i.payment_id = p.payment_id AND i.audience = 'payer'";

    /**
     * Leaves out checkouts that were opened and never finished: PayHere has
     * said nothing about them, so nothing happened as far as the payer knows.
     */
    private const HEARD_FROM_PAYHERE = "(p.status <> 'pending' OR p.payhere_status_code IS NOT NULL)";

    /**
     * Starts a pending rental payment. Needs a transaction: the order id is
     * built from the new id, so it takes a second statement.
     *
     * @param array<string,mixed> $rental a RentalModel row; its price was fixed when it was requested
     * @param array{commission_pct:float,commission_lkr:float,payee_earning_lkr:float} $split
     * @return string the new order id, e.g. PAY-000123
     */
    public static function insertForRental(array $rental, array $split): string
    {
        return self::insert($rental, $split, [
            'purpose'           => 'rental',
            'change_request_id' => null,
            'base'              => $rental['rental_fee_lkr'],
            'delivery'          => $rental['delivery_fee_lkr'],
            'deposit'           => $rental['deposit_lkr'],
            'amount'            => $rental['total_lkr'],
        ]);
    }

    /**
     * Starts a pending payment for the extra days of an approved extension. Needs
     * a transaction, like insertForRental().
     *
     * @param array<string,mixed> $rental a RentalModel row
     * @param array<string,mixed> $change its RentalChangeModel row
     * @param array{commission_pct:float,commission_lkr:float,payee_earning_lkr:float} $split
     */
    public static function insertForExtension(array $rental, array $change, array $split): string
    {
        return self::insert($rental, $split, [
            'purpose'           => 'extension',
            'change_request_id' => $change['change_request_id'],
            'base'              => $change['amount_difference_lkr'],
            'delivery'          => 0,
            'deposit'           => 0,
            'amount'            => $change['amount_difference_lkr'],
        ]);
    }

    /**
     * @param array<string,mixed> $rental
     * @param array{commission_pct:float,commission_lkr:float,payee_earning_lkr:float} $split
     * @param array<string,mixed> $what
     */
    private static function insert(array $rental, array $split, array $what): string
    {
        $db   = getDbConnection();
        $stmt = $db->prepare(
            'INSERT INTO payments
                 (purpose, rental_id, change_request_id, payer_id, payee_id, base_amount_lkr, delivery_fee_lkr,
                  deposit_lkr, amount_lkr, commission_pct, commission_lkr, payee_earning_lkr)
             VALUES (:purpose, :rental_id, :change_id, :payer_id, :payee_id, :base, :delivery,
                     :deposit, :amount, :pct, :commission, :earning)'
        );
        $stmt->execute([
            ':purpose'    => $what['purpose'],
            ':rental_id'  => $rental['rental_id'],
            ':change_id'  => $what['change_request_id'],
            ':payer_id'   => $rental['customer_id'],
            ':payee_id'   => $rental['owner_id'],
            ':base'       => $what['base'],
            ':delivery'   => $what['delivery'],
            ':deposit'    => $what['deposit'],
            ':amount'     => $what['amount'],
            ':pct'        => number_format($split['commission_pct'], 2, '.', ''),
            ':commission' => number_format($split['commission_lkr'], 2, '.', ''),
            ':earning'    => number_format($split['payee_earning_lkr'], 2, '.', ''),
        ]);
        $paymentId = (int) $db->lastInsertId();
        $orderId   = 'PAY-' . str_pad((string) $paymentId, 6, '0', STR_PAD_LEFT);

        $db->prepare('UPDATE payments SET order_id = ? WHERE payment_id = ?')->execute([$orderId, $paymentId]);
        return $orderId;
    }

    /** Locks the row until the transaction ends, so two callbacks take turns. @return array<string,mixed>|null */
    public static function lockByOrder(string $orderId): ?array
    {
        $stmt = getDbConnection()->prepare('SELECT * FROM payments WHERE order_id = :order_id FOR UPDATE');
        $stmt->execute([':order_id' => $orderId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** Stores what PayHere reported. paid_at is set the first time it says paid. */
    public static function recordResult(
        int $paymentId,
        string $status,
        int $statusCode,
        ?string $payherePaymentId,
        ?string $method,
        ?string $message
    ): void {
        $stmt = getDbConnection()->prepare(
            "UPDATE payments
                SET status = :status,
                    paid_at = IF(:is_paid = 1, COALESCE(paid_at, NOW()), paid_at),
                    payhere_status_code = :code,
                    payhere_payment_id = COALESCE(:payhere_id, payhere_payment_id),
                    payhere_method = COALESCE(:method, payhere_method),
                    payhere_message = :message
              WHERE payment_id = :id"
        );
        $stmt->execute([
            ':status'     => $status,
            ':is_paid'    => $status === 'paid' ? 1 : 0,
            ':code'       => $statusCode,
            ':payhere_id' => $payherePaymentId,
            ':method'     => $method,
            ':message'    => $message,
            ':id'         => $paymentId,
        ]);
    }

    /** @return array<string,mixed>|null */
    public static function findForPayer(string $orderId, int $payerId): ?array
    {
        $stmt = getDbConnection()->prepare(self::SELECT . ' WHERE p.order_id = ? AND p.payer_id = ?');
        $stmt->execute([$orderId, $payerId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> newest first */
    public static function pageForPayer(int $payerId, int $limit, int $offset): array
    {
        $stmt = getDbConnection()->prepare(
            self::SELECT . ' WHERE p.payer_id = ? AND ' . self::HEARD_FROM_PAYHERE . '
              ORDER BY p.created_at DESC, p.payment_id DESC
              LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute([$payerId]);
        return $stmt->fetchAll();
    }

    /**
     * What a customer's rentals and jobs have cost them. A deposit is their own
     * money, so it only counts once it is paid to the owner for damage. Left out:
     * money that arrived too late to be used and has no invoice
     * (PaymentService::paidForNothing()). An early return gives the unused days back.
     */
    public static function totalSpent(int $payerId): float
    {
        $stmt = getDbConnection()->prepare(
            "SELECT (SELECT COALESCE(SUM(p.base_amount_lkr + p.delivery_fee_lkr), 0)
                       FROM payments p
                       JOIN invoices i ON i.payment_id = p.payment_id AND i.audience = 'payer'
                      WHERE p.payer_id = ? AND p.status = 'paid')
                  + (SELECT COALESCE(SUM(c.amount_difference_lkr), 0)
                       FROM rental_change_requests c
                       JOIN rentals r ON r.rental_id = c.rental_id
                      WHERE r.customer_id = ? AND c.request_type = 'early_return' AND c.applied_at IS NOT NULL)
                  + (SELECT COALESCE(SUM(l.amount_lkr), 0)
                       FROM deposit_ledger l
                       JOIN rentals r ON r.rental_id = l.rental_id
                      WHERE r.customer_id = ? AND l.entry_type = 'capture')"
        );
        $stmt->execute([$payerId, $payerId, $payerId]);
        return (float) $stmt->fetchColumn();
    }

    public static function countForPayer(int $payerId): int
    {
        $stmt = getDbConnection()->prepare(
            'SELECT COUNT(*) FROM payments p WHERE p.payer_id = ? AND ' . self::HEARD_FROM_PAYHERE
        );
        $stmt->execute([$payerId]);
        return (int) $stmt->fetchColumn();
    }
}
