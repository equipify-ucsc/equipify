<?php
/**
 * SQL for the `handover_codes` table: one row per rental and purpose, updated
 * when a fresh code is issued. The code itself is encrypted by HandoverService
 * and never leaves it in plain text except to the customer.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class HandoverCodeModel
{
    /** @return array<string,mixed>|null */
    public static function find(int $rentalId, string $purpose): ?array
    {
        return self::fetch($rentalId, $purpose, '');
    }

    /**
     * find(), holding the row until the transaction ends, so two guesses at once
     * are counted one after the other.
     *
     * @return array<string,mixed>|null
     */
    public static function lock(int $rentalId, string $purpose): ?array
    {
        return self::fetch($rentalId, $purpose, ' FOR UPDATE');
    }

    /** Stores a new code, or replaces one that has not been used, with no wrong entries counted. */
    public static function save(int $rentalId, string $purpose, string $cipher, string $expiresAt): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO handover_codes (rental_id, purpose, code_cipher, expires_at)
             VALUES (?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
                 code_cipher     = IF(used_at IS NULL, VALUES(code_cipher), code_cipher),
                 expires_at      = IF(used_at IS NULL, VALUES(expires_at), expires_at),
                 failed_attempts = IF(used_at IS NULL, 0, failed_attempts)'
        );
        $stmt->execute([$rentalId, $purpose, $cipher, $expiresAt]);
    }

    public static function countWrongEntry(int $handoverCodeId): void
    {
        getDbConnection()->prepare(
            'UPDATE handover_codes SET failed_attempts = failed_attempts + 1 WHERE handover_code_id = ?'
        )->execute([$handoverCodeId]);
    }

    /** @param int $userId who typed it in */
    public static function markUsed(int $handoverCodeId, int $userId): void
    {
        getDbConnection()->prepare(
            'UPDATE handover_codes SET used_at = CURRENT_TIMESTAMP, used_by = ? WHERE handover_code_id = ?'
        )->execute([$userId, $handoverCodeId]);
    }

    /** @return array<string,mixed>|null */
    private static function fetch(int $rentalId, string $purpose, string $lock): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT handover_code_id, rental_id, purpose, code_cipher, expires_at, failed_attempts, used_at
               FROM handover_codes WHERE rental_id = ? AND purpose = ?' . $lock
        );
        $stmt->execute([$rentalId, $purpose]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }
}
