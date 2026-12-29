<?php
/**
 * SQL for the `damage_claims` table: one claim at most per rental, raised by the
 * renting party after the return, answered by the customer and settled by an
 * admin (schema/039).
 *
 * Nothing here checks who is asking. The controller first finds the rental for
 * the signed-in user, and only then asks for its claim.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class DamageClaimModel
{
    /** @return array<string,mixed>|null */
    public static function findByRental(int $rentalId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT claim_id, rental_id, description, estimated_cost_lkr, status, customer_responded_at,
                    dispute_reason, awarded_lkr, settlement_note, settled_at, created_at
               FROM damage_claims WHERE rental_id = ?'
        );
        $stmt->execute([$rentalId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return int the new claim_id */
    public static function insert(int $rentalId, string $description, float $estimatedCost): int
    {
        $db = getDbConnection();
        $db->prepare('INSERT INTO damage_claims (rental_id, description, estimated_cost_lkr) VALUES (?, ?, ?)')
            ->execute([$rentalId, $description, number_format($estimatedCost, 2, '.', '')]);
        return (int) $db->lastInsertId();
    }

    /**
     * Stores the customer's answer, once.
     *
     * @param string      $status        accepted or disputed
     * @param string|null $disputeReason only for disputed
     * @return bool false when it had already been answered
     */
    public static function respond(int $claimId, string $status, ?string $disputeReason): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE damage_claims
                SET status = ?, dispute_reason = ?, customer_responded_at = CURRENT_TIMESTAMP
              WHERE claim_id = ? AND status = 'submitted'"
        );
        $stmt->execute([$status, $disputeReason, $claimId]);
        return $stmt->rowCount() === 1;
    }
}
