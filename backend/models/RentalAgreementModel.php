<?php
/**
 * SQL for the `rental_agreements` table. Only place that reads/writes it.
 *
 * There is deliberately no way to change body or body_sha256 after insert(),
 * and every other write only touches an agreement that is still 'pending', so a
 * signed one is locked.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class RentalAgreementModel
{
    public static function insert(int $rentalId, string $templateVersion, string $body, string $bodySha256): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO rental_agreements (rental_id, template_version, body, body_sha256)
             VALUES (:rental_id, :template_version, :body, :body_sha256)'
        );
        $stmt->execute([
            ':rental_id'        => $rentalId,
            ':template_version' => $templateVersion,
            ':body'             => $body,
            ':body_sha256'      => $bodySha256,
        ]);
    }

    /** The rental's agreement, with the name of whoever signed it. @return array<string,mixed>|null */
    public static function findByRental(int $rentalId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT a.*, COALESCE(cu.company_name, u.full_name) AS signed_by_name
               FROM rental_agreements a
               LEFT JOIN customers cu ON cu.user_id = a.signed_by
               LEFT JOIN users u      ON u.user_id = a.signed_by
              WHERE a.rental_id = :rental_id'
        );
        $stmt->execute([':rental_id' => $rentalId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /**
     * Stores a new code, replacing the last one. Refused within a minute of the
     * last code, and after too many wrong guesses until that code runs out.
     * Guesses carry over to the new code while the old one is still valid, so
     * asking for another code does not buy more of them.
     *
     * otp_attempts is set first because MariaDB applies SET from left to right,
     * and it has to compare with the old expiry time.
     *
     * @return bool false when refused (nothing is changed)
     */
    public static function saveOtp(int $agreementId, string $otpHash, int $ttlMinutes, int $maxAttempts): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE rental_agreements
                SET otp_attempts   = IF(otp_expires_at > NOW(), otp_attempts, 0),
                    otp_hash       = :otp_hash,
                    otp_expires_at = NOW() + INTERVAL :ttl MINUTE
              WHERE agreement_id = :id
                AND status = 'pending'
                AND (otp_expires_at IS NULL
                     OR otp_expires_at <= NOW()
                     OR (otp_attempts < :max_attempts
                         AND otp_expires_at <= NOW() + INTERVAL :wait MINUTE))"
        );
        $stmt->execute([
            ':otp_hash'     => $otpHash,
            ':ttl'          => $ttlMinutes,
            ':id'           => $agreementId,
            ':max_attempts' => $maxAttempts,
            ':wait'         => $ttlMinutes - 1,
        ]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Uses up one guess at the current code. Counting it before the code is
     * compared means that guesses sent at the same moment cannot get past the
     * limit.
     *
     * @return bool false when there is no valid code or no guess left
     */
    public static function takeOtpAttempt(int $agreementId, int $maxAttempts): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE rental_agreements
                SET otp_attempts = otp_attempts + 1
              WHERE agreement_id = :id
                AND status = 'pending'
                AND otp_hash IS NOT NULL
                AND otp_expires_at > NOW()
                AND otp_attempts < :max_attempts"
        );
        $stmt->execute([':id' => $agreementId, ':max_attempts' => $maxAttempts]);
        return $stmt->rowCount() === 1;
    }

    /** Records the signature and locks the agreement. @return bool false when it was not pending */
    public static function markSigned(int $rentalId, int $customerId, string $ip): bool
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE rental_agreements
                SET status = 'signed', signed_at = NOW(), signed_by = :customer_id, signed_ip = :ip,
                    otp_hash = NULL, otp_expires_at = NULL
              WHERE rental_id = :rental_id AND status = 'pending'"
        );
        $stmt->execute([':customer_id' => $customerId, ':ip' => $ip, ':rental_id' => $rentalId]);
        return $stmt->rowCount() === 1;
    }

    /** The rental ended before anyone signed. A signed agreement is left alone. */
    public static function voidUnsigned(int $rentalId): void
    {
        $stmt = getDbConnection()->prepare(
            "UPDATE rental_agreements
                SET status = 'void', otp_hash = NULL, otp_expires_at = NULL
              WHERE rental_id = :rental_id AND status = 'pending'"
        );
        $stmt->execute([':rental_id' => $rentalId]);
    }
}
