<?php
/**
 * SQL for the `login_attempts` table, and the lock it exists for: 5 failed
 * logins in a row for one email from one IP address, within 15 minutes, lock
 * that pair for the next 15.
 *
 * It is the pair and not the email alone, so nobody can lock somebody else out
 * of their account by typing its address wrong from another computer.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class LoginAttemptModel
{
    private const MAX_FAILURES = 5;
    private const LOCK_SECONDS = 900;

    /**
     * Seconds until this email may try again from this address; 0 = not locked.
     *
     * A refused attempt is not recorded, so trying during the lock does not
     * extend it. A success in between ends the run of failures.
     */
    public static function secondsLocked(string $email, string $ip): int
    {
        $stmt = getDbConnection()->prepare(
            'SELECT succeeded,
                    TIMESTAMPDIFF(SECOND, attempted_at, NOW()) AS seconds_ago
               FROM login_attempts
              WHERE identifier = :email AND request_ip = :ip
              ORDER BY login_attempt_id DESC
              LIMIT ' . self::MAX_FAILURES
        );
        $stmt->execute([':email' => $email, ':ip' => $ip]);
        $rows = $stmt->fetchAll();

        if (count($rows) < self::MAX_FAILURES || in_array(1, array_map('intval', array_column($rows, 'succeeded')), true)) {
            return 0;
        }

        $newest = (int) $rows[0]['seconds_ago'];
        $oldest = (int) $rows[self::MAX_FAILURES - 1]['seconds_ago'];
        if ($oldest - $newest > self::LOCK_SECONDS) {
            return 0;
        }
        return max(0, self::LOCK_SECONDS - $newest);
    }

    /** @param string|null $failureReason null = the login succeeded */
    public static function record(string $email, ?int $userId, string $ip, ?string $failureReason): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO login_attempts (user_id, identifier, succeeded, request_ip, failure_reason)
             VALUES (:user_id, :email, :succeeded, :ip, :reason)'
        );
        $stmt->execute([
            ':user_id'   => $userId,
            ':email'     => $email,
            ':succeeded' => $failureReason === null ? 1 : 0,
            ':ip'        => $ip,
            ':reason'    => $failureReason,
        ]);
    }

    /** Forgets an email's failures, once its owner has proved who they are with a reset link. */
    public static function clearFailures(string $email): void
    {
        $stmt = getDbConnection()->prepare(
            'DELETE FROM login_attempts WHERE identifier = :email AND succeeded = 0'
        );
        $stmt->execute([':email' => $email]);
    }
}
