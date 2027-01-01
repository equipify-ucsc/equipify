<?php
/**
 * SQL for the `damage_claims` table: one claim at most per rental, raised by the
 * renting party after the return, answered by the customer and settled by an
 * admin (schema/039).
 *
 * Nothing here checks who is asking. The parties' controllers first find the
 * rental for the signed-in user, and only then ask for its claim; the list and
 * find() are for admins, who may see every claim.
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

    /**
     * Stores an admin's decision, once, and only after the customer has answered.
     *
     * @return bool false when it is not waiting for a decision
     */
    public static function settle(int $claimId, int $adminId, string $awardedLkr, string $note): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE damage_claims
                SET status = 'settled', awarded_lkr = ?, settlement_note = ?, settled_by = ?, settled_at = CURRENT_TIMESTAMP
              WHERE claim_id = ? AND status IN ('accepted', 'disputed')"
        );
        $stmt->execute([$awardedLkr, $note, $adminId, $claimId]);
        return $stmt->rowCount() === 1;
    }

    /** A claim with its rental and both parties. */
    private const SELECT =
        'SELECT c.*, r.rental_ref, r.customer_id, r.start_date, r.end_date, r.deposit_lkr, r.status AS rental_status,
                e.owner_id, e.title, rp.business_name, COALESCE(cu.company_name, u.full_name) AS customer_name
           FROM damage_claims c
           JOIN rentals r          ON r.rental_id = c.rental_id
           JOIN equipment e        ON e.equipment_id = r.equipment_id
           JOIN renting_parties rp ON rp.user_id = e.owner_id
           JOIN customers cu       ON cu.user_id = r.customer_id
           JOIN users u            ON u.user_id = r.customer_id';

    /** @return array<string,mixed>|null */
    public static function find(int $claimId): ?array
    {
        $stmt = getDbConnection()->prepare(self::SELECT . ' WHERE c.claim_id = ?');
        $stmt->execute([$claimId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * @param string $status '' = every status
     * @return array<int,array<string,mixed>> those waiting for a decision first, then the oldest first
     */
    public static function page(string $status, int $limit, int $offset): array
    {
        $stmt = getDbConnection()->prepare(
            self::SELECT . ($status === '' ? '' : ' WHERE c.status = ?') . "
              ORDER BY FIELD(c.status, 'disputed', 'accepted', 'submitted', 'settled'), c.created_at, c.claim_id
              LIMIT " . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute($status === '' ? [] : [$status]);
        return $stmt->fetchAll();
    }

    /** @return array<string,int> status => count, only for statuses that have claims */
    public static function statusCounts(): array
    {
        return array_map('intval', getDbConnection()->query(
            'SELECT status, COUNT(*) AS n FROM damage_claims GROUP BY status'
        )->fetchAll(PDO::FETCH_KEY_PAIR));
    }
}
