<?php
/**
 * SQL for the `rental_change_requests` table: a customer asking to keep the
 * equipment longer, or to give it back early (schema/040, 061).
 *
 * Nothing here checks who is asking. The controller first finds the rental for
 * the signed-in user, and only then asks for its requests.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class RentalChangeModel
{
    /** Still going: not answered yet, or an extension that is not paid yet. */
    private const IS_OPEN = "(c.status = 'pending' OR (c.status = 'approved' AND c.applied_at IS NULL))";

    /** @return array<int,array<string,mixed>> newest first */
    public static function allForRental(int $rentalId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT * FROM rental_change_requests WHERE rental_id = ? ORDER BY change_request_id DESC'
        );
        $stmt->execute([$rentalId]);
        return $stmt->fetchAll();
    }

    /** One request, but only of this rental. @return array<string,mixed>|null */
    public static function findForRental(int $changeId, int $rentalId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT * FROM rental_change_requests WHERE change_request_id = ? AND rental_id = ?'
        );
        $stmt->execute([$changeId, $rentalId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** One request, but only of a rental of this customer. @return array<string,mixed>|null */
    public static function findForCustomer(int $changeId, int $customerId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT c.* FROM rental_change_requests c
               JOIN rentals r ON r.rental_id = c.rental_id
              WHERE c.change_request_id = ? AND r.customer_id = ?'
        );
        $stmt->execute([$changeId, $customerId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param string $type      extension or early_return
     * @param float  $amountLkr what it costs the customer; negative = their refund
     * @return int the new change_request_id
     */
    public static function insert(
        int $rentalId,
        string $type,
        string $fromDate,
        string $toDate,
        float $amountLkr,
        ?string $reason
    ): int {
        $db = getDbConnection();
        $db->prepare(
            'INSERT INTO rental_change_requests
                 (rental_id, request_type, original_end_date, requested_end_date, amount_difference_lkr, reason)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$rentalId, $type, $fromDate, $toDate, number_format($amountLkr, 2, '.', ''), $reason]);
        return (int) $db->lastInsertId();
    }

    /**
     * Ends the wait for an answer.
     *
     * @param string      $to    approved, rejected or cancelled
     * @param string|null $payBy only for an approved extension
     * @return bool false when it was no longer pending
     */
    public static function answer(int $changeId, string $to, ?string $note = null, ?string $payBy = null): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE rental_change_requests
                SET status = ?, response_note = ?, pay_by = ?, responded_at = CURRENT_TIMESTAMP
              WHERE change_request_id = ? AND status = 'pending'"
        );
        $stmt->execute([$to, $note, $payBy, $changeId]);
        return $stmt->rowCount() === 1;
    }

    /** The rental now has the new end date. @return bool false when it had already, or the request is over */
    public static function markApplied(int $changeId): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE rental_change_requests SET applied_at = CURRENT_TIMESTAMP
              WHERE change_request_id = ? AND status = 'approved' AND applied_at IS NULL"
        );
        $stmt->execute([$changeId]);
        return $stmt->rowCount() === 1;
    }

    /** @return bool false when it was answered, paid or expired meanwhile */
    public static function expire(int $changeId): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE rental_change_requests c SET c.status = 'expired'
              WHERE c.change_request_id = ? AND " . self::IS_OPEN
        );
        $stmt->execute([$changeId]);
        return $stmt->rowCount() === 1;
    }

    /** The equipment is back, so nothing that was still open can happen any more. */
    public static function expireOpenOf(int $rentalId): void
    {
        getDbConnection()->prepare(
            "UPDATE rental_change_requests c SET c.status = 'expired' WHERE c.rental_id = ? AND " . self::IS_OPEN
        )->execute([$rentalId]);
    }

    /**
     * Open requests of every rental that can no longer happen: nobody answered
     * before the day it was about, the extension was not paid in time, or the
     * rental is not active any more.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function pastDeadline(): array
    {
        return getDbConnection()->query(
            'SELECT c.*, r.rental_ref, r.customer_id, e.owner_id, e.title
               FROM rental_change_requests c
               JOIN rentals r   ON r.rental_id = c.rental_id
               JOIN equipment e ON e.equipment_id = r.equipment_id
              WHERE ' . self::IS_OPEN . "
                AND (r.status <> 'active'
                     OR (c.status = 'pending' AND LEAST(c.original_end_date, c.requested_end_date) < CURDATE())
                     OR (c.status = 'approved' AND c.pay_by < NOW()))
              ORDER BY c.change_request_id"
        )->fetchAll();
    }
}
