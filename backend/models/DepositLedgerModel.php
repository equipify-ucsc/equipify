<?php
/**
 * SQL for the `deposit_ledger` table. Only place that reads/writes it. Rows are
 * only ever added (schema/052). Releases and captures join it in Week 6.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class DepositLedgerModel
{
    /** The deposit came in with this payment. */
    public static function hold(int $rentalId, int $paymentId, string $amountLkr): void
    {
        $stmt = getDbConnection()->prepare(
            "INSERT INTO deposit_ledger (rental_id, payment_id, entry_type, amount_lkr) VALUES (?, ?, 'hold', ?)"
        );
        $stmt->execute([$rentalId, $paymentId, $amountLkr]);
    }
}
