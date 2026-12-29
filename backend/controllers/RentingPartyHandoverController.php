<?php
/**
 * The renting party's side of the handover: recording the condition of the
 * equipment before it leaves, and entering the customer's code when they collect
 * it themselves. JSON shapes: docs/rental-api-contract.md, B.4.
 *
 * Owner: K.T.D. Rangajeewa.
 */

declare(strict_types=1);

require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/../models/InspectionModel.php';
require_once __DIR__ . '/../services/HandoverService.php';
require_once __DIR__ . '/RentalHandoverController.php';
require_once __DIR__ . '/RentingPartyRentalController.php';

final class RentingPartyHandoverController
{
    private const MAX_ITEMS       = 20;
    private const MAX_PHOTOS      = 6;
    private const MAX_PHOTO_BYTES = 3145728; // 3 MB, same ceiling as listing photos

    /** GET /renting-party/rentals/{id}/inspection */
    public static function showInspection(array $params = []): void
    {
        $rental     = RentingPartyRentalController::findOr404($params);
        $rentalId   = (int) $rental['rental_id'];
        $inspection = InspectionModel::findByRental($rentalId, InspectionModel::PRE_HANDOVER);
        if ($inspection === null) {
            Response::error('There is no condition check yet.', 404);
        }
        Response::ok(RentalHandoverController::presentInspection(
            $inspection,
            '/renting-party/rentals/' . $rentalId . '/inspection/photos/'
        ));
    }

    /** GET /renting-party/rentals/{id}/inspection/photos/{photoId} */
    public static function photo(array $params = []): void
    {
        RentalHandoverController::sendPhoto(
            RentingPartyRentalController::findOr404($params),
            $params,
            InspectionModel::PRE_HANDOVER
        );
    }

    /**
     * POST /renting-party/rentals/{id}/inspection
     *   {checklist: [{item, ok, note}], notes, photos: [{name, data, caption}]}
     * An item that is not ok is existing damage, so it needs a note.
     */
    public static function storeInspection(array $params = []): void
    {
        $rental = RentingPartyRentalController::findOr404($params);
        if ($rental['status'] !== 'paid') {
            Response::error('This rental is not waiting for a handover.', 409);
        }
        if ($rental['inspected_at'] !== null) {
            Response::error('You have already recorded the condition check.', 409);
        }

        $in     = Router::jsonBody();
        $notes  = is_string($in['notes'] ?? null) ? trim($in['notes']) : '';
        $errors = array_filter(['notes' => Validator::maxLength($notes, 2000, 'Notes')]);

        $checklist = self::readChecklist($in['checklist'] ?? null, $errors);
        $prepared  = self::readPhotos($in['photos'] ?? null, $errors);
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        $photos = [];
        try {
            foreach ($prepared as $photo) {
                $photos[] = ['path' => Upload::store($photo['file']), 'caption' => $photo['caption']];
            }
            $damaged = in_array(false, array_column($checklist, 'ok'), true);
            $done    = HandoverService::recordConditionCheck($rental, $checklist, $damaged, $notes === '' ? null : $notes, $photos);
        } catch (Throwable $e) {
            self::discard($photos);
            throw $e;
        }
        if (!$done) {
            self::discard($photos);
            Response::error('You have already recorded the condition check.', 409);
        }
        RentingPartyRentalController::sendUpdated($rental);
    }

    /** POST /renting-party/rentals/{id}/handover  {code}: the customer collects it themselves */
    public static function handOver(array $params = []): void
    {
        $rental = RentingPartyRentalController::findOr404($params);
        if ($rental['status'] !== 'paid') {
            Response::error('This rental is not waiting for a handover.', 409);
        }
        if ($rental['logistics'] !== 'self_pickup') {
            Response::error('Equipify delivers this rental, so the delivery person enters the code.', 409);
        }
        $in   = Router::jsonBody();
        $code = is_string($in['code'] ?? null) ? (string) preg_replace('/\s+/', '', $in['code']) : '';
        if (preg_match('/\A\d{6}\z/', $code) !== 1) {
            Response::error('Please fix the highlighted fields.', 422, ['code' => 'Enter the 6-digit code the customer gives you.']);
        }

        switch (HandoverService::enterCode($rental, HandoverService::HANDOVER, $code, (int) Auth::userId())) {
            case HandoverService::CODE_WRONG:
                self::codeError('That code is not right. Ask the customer to read it out again.');
                // no break: Response::error() ends the request
            case HandoverService::CODE_LOCKED:
                self::codeError('Too many wrong codes. Ask the customer to get a new code from their Rental History.');
                // no break
            case HandoverService::CODE_NONE:
                self::codeError('The customer has no working code yet. Ask them to open the rental in their Rental History and confirm the condition check or get a new code.');
        }
        RentingPartyRentalController::sendUpdated($rental);
    }

    // ------------------------------------------------------------- helpers

    /**
     * @param mixed                $raw
     * @param array<string,string> $errors
     * @return array<int,array{item:string,ok:bool,note:string}>
     */
    private static function readChecklist($raw, array &$errors): array
    {
        $rows = is_array($raw) ? array_values($raw) : [];
        if ($rows === [] || count($rows) > self::MAX_ITEMS) {
            $errors['checklist'] = 'Check between 1 and ' . self::MAX_ITEMS . ' items.';
            return [];
        }
        $checklist = [];
        foreach ($rows as $row) {
            $item = is_array($row) && is_string($row['item'] ?? null) ? trim($row['item']) : '';
            $note = is_array($row) && is_string($row['note'] ?? null) ? trim($row['note']) : '';
            $ok   = is_array($row) ? ($row['ok'] ?? null) : null;
            if ($item === '' || mb_strlen($item) > 100 || !is_bool($ok)) {
                $errors['checklist'] = 'Mark every item as OK or damaged.';
            } elseif (!$ok && $note === '') {
                $errors['checklist'] = 'Describe the damage to "' . $item . '".';
            } elseif (mb_strlen($note) > 255) {
                $errors['checklist'] = 'The note for "' . $item . '" must be at most 255 characters.';
            }
            if (isset($errors['checklist'])) {
                return [];
            }
            $checklist[] = ['item' => $item, 'ok' => $ok, 'note' => $note];
        }
        return $checklist;
    }

    /**
     * At least one photo: this is what a damage claim is compared with later.
     *
     * @param mixed                $raw
     * @param array<string,string> $errors
     * @return array<int,array{file:array{bytes:string,ext:string},caption:?string}>
     */
    private static function readPhotos($raw, array &$errors): array
    {
        $rows = is_array($raw) ? array_values($raw) : [];
        if ($rows === [] || count($rows) > self::MAX_PHOTOS) {
            $errors['photos'] = 'Add between 1 and ' . self::MAX_PHOTOS . ' photos.';
            return [];
        }
        $photos = [];
        foreach ($rows as $row) {
            $file    = Upload::prepare($row, Upload::IMAGES, self::MAX_PHOTO_BYTES, 'Photo');
            $caption = is_array($row) && is_string($row['caption'] ?? null) ? trim($row['caption']) : '';
            $problem = is_string($file) ? $file : Validator::maxLength($caption, 255, 'A caption');
            if ($problem !== null) {
                $errors['photos'] = $problem;
                return [];
            }
            $photos[] = ['file' => $file, 'caption' => $caption === '' ? null : $caption];
        }
        return $photos;
    }

    /** @param array<int,array{path:string,caption:?string}> $photos */
    private static function discard(array $photos): void
    {
        foreach ($photos as $photo) {
            Upload::discard($photo['path']);
        }
    }

    private static function codeError(string $message): void
    {
        Response::error($message, 409, ['code' => $message]);
    }
}
