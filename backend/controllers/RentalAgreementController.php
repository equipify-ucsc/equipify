<?php
/**
 * The customer's side of the rental agreement: read it, ask for the emailed
 * code, sign with it. JSON shapes: docs/rental-api-contract.md, B.3.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/RentalAgreementModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../services/AgreementService.php';
require_once __DIR__ . '/../services/RentalService.php';
require_once __DIR__ . '/RentalController.php';

final class RentalAgreementController
{
    /** GET /customer/rentals/{id}/agreement */
    public static function show(array $params = []): void
    {
        RentalService::expireOverdueDeadlines();
        $rental    = RentalController::customerRentalOr404($params);
        $agreement = RentalAgreementModel::findByRental((int) $rental['rental_id']);
        if ($agreement === null) {
            Response::error('This rental has no agreement. One is written when the renting party accepts a request.', 404);
        }

        Response::ok([
            'body'           => $agreement['body'],
            'body_sha256'    => $agreement['body_sha256'],
            'intact'         => AgreementService::isIntact($agreement),
            'status'         => $agreement['status'],
            'signed_at'      => $agreement['signed_at'],
            'signed_by_name' => $agreement['signed_by_name'],
            'signed_ip'      => $agreement['signed_ip'],
        ]);
    }

    /** POST /customer/rentals/{id}/agreement/otp */
    public static function sendOtp(array $params = []): void
    {
        [$rental, $agreement] = self::signableOr409($params);

        $email = (string) (UserModel::findById((int) $rental['customer_id'])['email'] ?? '');
        $sent  = AgreementService::sendCode($agreement, (string) $rental['rental_ref'], $email);
        $now   = (array) RentalAgreementModel::findByRental((int) $rental['rental_id']);
        if (!$sent) {
            Response::error(AgreementService::isLocked($now)
                ? self::lockedMessage($now)
                : 'We have just sent you a code. Wait a minute before asking for another one.', 429);
        }

        Response::ok([
            'sent_to'    => self::maskEmail($email),
            'expires_at' => $now['otp_expires_at'],
        ]);
    }

    /** POST /customer/rentals/{id}/agreement/sign  {otp, agree} */
    public static function sign(array $params = []): void
    {
        [$rental, $agreement] = self::signableOr409($params);

        $in     = Router::jsonBody();
        $otp    = is_string($in['otp'] ?? null) ? (string) preg_replace('/\s+/', '', $in['otp']) : '';
        $errors = [];
        if (preg_match('/\A\d{6}\z/', $otp) !== 1) {
            $errors['otp'] = 'Enter the 6-digit code from the email.';
        }
        if (($in['agree'] ?? null) !== true) {
            $errors['agree'] = 'Please confirm that you have read and accept the agreement.';
        }
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        switch (AgreementService::checkCode($agreement, $otp)) {
            case AgreementService::CODE_WRONG:
                Response::error('That code is not right. Check the latest email and try again.', 409);
                // no break: Response::error() ends the request
            case AgreementService::CODE_NONE:
                Response::error('That code has expired. Ask for a new one.', 409);
                // no break
            case AgreementService::CODE_LOCKED:
                Response::error(
                    self::lockedMessage((array) RentalAgreementModel::findByRental((int) $rental['rental_id'])),
                    409
                );
        }

        // The address of the connection itself; forwarding headers are whatever
        // the caller says they are.
        $ip = substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
        if (!RentalService::sign($rental, $agreement, $ip)) {
            Response::error('This rental has just changed. Refresh to see the latest.', 409);
        }

        Response::ok(RentalController::present(
            (array) RentalModel::findForCustomer((int) $rental['rental_id'], (int) $rental['customer_id']),
            'customer'
        ));
    }

    // ------------------------------------------------------------- helpers

    /**
     * This customer's rental and its agreement, or an ended request unless the
     * agreement is waiting to be signed.
     *
     * @return array{0:array<string,mixed>,1:array<string,mixed>}
     */
    private static function signableOr409(array $params): array
    {
        RentalService::expireOverdueDeadlines();
        $rental = RentalController::customerRentalOr404($params);
        if ($rental['status'] !== 'accepted') {
            Response::error(self::cannotSign($rental), 409);
        }
        $agreement = RentalAgreementModel::findByRental((int) $rental['rental_id']);
        if ($agreement === null) {
            throw new RuntimeException('Rental ' . $rental['rental_id'] . ' was accepted without an agreement.');
        }
        return [$rental, $agreement];
    }

    /** @param array<string,mixed> $rental */
    private static function cannotSign(array $rental): string
    {
        switch ($rental['status']) {
            case 'requested':
                return 'The renting party has not accepted this request yet.';
            case 'expired':
                return 'This request has expired, so the agreement can no longer be signed.';
            case 'rejected':
            case 'cancelled':
                return 'This request was ' . $rental['status'] . ', so there is nothing to sign.';
        }
        return 'You have already signed this agreement.';
    }

    /** @param array<string,mixed> $agreement */
    private static function lockedMessage(array $agreement): string
    {
        return 'Too many wrong codes. You can ask for a new one after '
            . (new DateTimeImmutable((string) $agreement['otp_expires_at']))->format('g:i A') . '.';
    }

    /** 'nimal@example.lk' -> 'n***@example.lk' */
    private static function maskEmail(string $email): string
    {
        return mb_substr($email, 0, 1) . '***' . strrchr($email, '@');
    }
}
