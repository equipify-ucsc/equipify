<?php
/**
 * SQL for the `deposit_ledger` table. Only place that reads/writes it. Rows are
 * only ever added (schema/052).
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

    /** What is still held for a rental, e.g. '25000.00'. Lock the rental first if you are about to pay it out. */
    public static function held(int $rentalId): string
    {
        $stmt = getDbConnection()->prepare(
            "SELECT COALESCE(SUM(IF(entry_type = 'hold', amount_lkr, -amount_lkr)), 0.00)
               FROM deposit_ledger WHERE rental_id = ?"
        );
        $stmt->execute([$rentalId]);
        return (string) $stmt->fetchColumn();
    }

    /**
     * Gives money back to the customer.
     *
     * @param int|null $claimId   the damage claim this settles, if any
     * @param int|null $createdBy null = the system (a clean return)
     */
    public static function release(
        int $rentalId,
        int $customerId,
        string $amountLkr,
        string $note,
        ?int $claimId = null,
        ?int $createdBy = null
    ): void {
        $stmt = getDbConnection()->prepare(
            "INSERT INTO deposit_ledger (rental_id, claim_id, entry_type, amount_lkr, recipient_id, note, created_by)
             VALUES (?, ?, 'release', ?, ?, ?, ?)"
        );
        $stmt->execute([$rentalId, $claimId, $amountLkr, $customerId, $note, $createdBy]);
    }

    /** Pays part of it to the renting party: what an admin awarded them for damage. */
    public static function capture(
        int $rentalId,
        int $ownerId,
        string $amountLkr,
        string $note,
        int $claimId,
        int $createdBy
    ): void {
        $stmt = getDbConnection()->prepare(
            "INSERT INTO deposit_ledger (rental_id, claim_id, entry_type, amount_lkr, recipient_id, note, created_by)
             VALUES (?, ?, 'capture', ?, ?, ?, ?)"
        );
        $stmt->execute([$rentalId, $claimId, $amountLkr, $ownerId, $note, $createdBy]);
    }
}
