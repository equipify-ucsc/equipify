<?php
/**
 * The customer's side of the handover: read the renting party's condition check,
 * confirm it, and see the code that proves they have the equipment. JSON shapes:
 * docs/rental-api-contract.md, B.3.
 */

declare(strict_types=1);

require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/../models/InspectionModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../services/HandoverService.php';
require_once __DIR__ . '/RentalController.php';

final class RentalHandoverController
{
    /** GET /customer/rentals/{id}/inspection */
    public static function showInspection(array $params = []): void
    {
        [$rental, $inspection] = self::inspectionOr404($params);
        Response::ok(self::presentInspection(
            $inspection,
            '/customer/rentals/' . (int) $rental['rental_id'] . '/inspection/photos/'
        ));
    }

    /**
     * A condition check, before the handover or after the return, for either party.
     *
     * @param array<string,mixed> $inspection an InspectionModel row
     * @param string              $photoPath  the reader's photo endpoint, up to the photo id
     * @return array<string,mixed>
     */
    public static function presentInspection(array $inspection, string $photoPath): array
    {
        return [
            'checklist'       => json_decode((string) $inspection['checklist'], true) ?: [],
            'damage_noted'    => (bool) $inspection['damage_noted'],
            'notes'           => $inspection['notes'],
            'photos'          => array_map(static fn (array $photo): array => [
                'photo_id' => (int) $photo['media_id'],
                'url'      => $photoPath . (int) $photo['media_id'],
                'caption'  => $photo['caption'],
            ], InspectionModel::photos((int) $inspection['inspection_id'])),
            'recorded_at'     => $inspection['created_at'],
            'acknowledged_at' => $inspection['acknowledged_at'],
        ];
    }

    /** GET /customer/rentals/{id}/inspection/photos/{photoId} */
    public static function photo(array $params = []): void
    {
        self::sendPhoto(RentalController::customerRentalOr404($params), $params, InspectionModel::PRE_HANDOVER);
    }

    /**
     * Streams the photo for the {photoId} path segment, or a 404 unless it belongs
     * to this rental's check of this type.
     *
     * @param array<string,mixed> $rental one the signed-in user may see
     */
    public static function sendPhoto(array $rental, array $params, string $type): void
    {
        $photoId = filter_var($params['photoId'] ?? null, FILTER_VALIDATE_INT);
        Upload::sendImage(($photoId === false || $photoId < 1)
            ? null
            : InspectionModel::photoPath($photoId, (int) $rental['rental_id'], $type));
    }

    /** POST /customer/rentals/{id}/inspection/acknowledge  {agree} */
    public static function acknowledge(array $params = []): void
    {
        [$rental, $inspection] = self::inspectionOr404($params);
        if ($inspection['acknowledged_at'] !== null) {
            Response::error('You have already confirmed this condition check.', 409);
        }
        self::waitingForHandoverOr409($rental);
        if ((Router::jsonBody()['agree'] ?? null) !== true) {
            Response::error('Please fix the highlighted fields.', 422, [
                'agree' => 'Please confirm that you have read the condition check.',
            ]);
        }

        if (!HandoverService::acknowledge($rental, $inspection)) {
            Response::error('You have already confirmed this condition check.', 409);
        }
        Response::ok(RentalController::present(
            (array) RentalModel::findForCustomer((int) $rental['rental_id'], (int) $rental['customer_id']),
            'customer'
        ));
    }

    /** GET /customer/rentals/{id}/handover-code */
    public static function showCode(array $params = []): void
    {
        $rental = RentalController::customerRentalOr404($params);
        Response::ok(self::codeOr404((int) $rental['rental_id']));
    }

    /** POST /customer/rentals/{id}/handover-code: a new code, once the old one no longer works */
    public static function renewCode(array $params = []): void
    {
        $rental = RentalController::customerRentalOr404($params);
        self::codeOr404((int) $rental['rental_id']);
        self::waitingForHandoverOr409($rental);
        if (!HandoverService::renewCode($rental, HandoverService::HANDOVER)) {
            Response::error('Your code still works, so you do not need a new one.', 409);
        }
        Response::ok(self::codeOr404((int) $rental['rental_id']), 201);
    }

    // ------------------------------------------------------------- helpers

    /** @return array{0:array<string,mixed>,1:array<string,mixed>} this customer's rental and its condition check */
    private static function inspectionOr404(array $params): array
    {
        $rental     = RentalController::customerRentalOr404($params);
        $inspection = InspectionModel::findByRental((int) $rental['rental_id'], InspectionModel::PRE_HANDOVER);
        if ($inspection === null) {
            Response::error('There is no condition check yet. The renting party records it before the handover.', 404);
        }
        return [$rental, $inspection];
    }

    /** @return array<string,mixed> */
    private static function codeOr404(int $rentalId): array
    {
        $code = HandoverService::codeFor($rentalId, HandoverService::HANDOVER);
        if ($code === null) {
            Response::error('There is no handover code yet. You get it when you confirm the condition check.', 404);
        }
        return $code;
    }

    /** @param array<string,mixed> $rental */
    private static function waitingForHandoverOr409(array $rental): void
    {
        if ($rental['status'] !== 'paid') {
            Response::error('This rental is not waiting for a handover.', 409);
        }
    }
}
