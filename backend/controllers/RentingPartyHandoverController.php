<?php
/**
 * The renting party's side of the handover and the return: recording the
 * condition of the equipment before it leaves and after it is back, and entering
 * the customer's code when they collect it or bring it back themselves. JSON
 * shapes: docs/rental-api-contract.md, B.4.
 *
 * Owner: K.T.D. Rangajeewa.
 */

declare(strict_types=1);

require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/../models/DamageClaimModel.php';
require_once __DIR__ . '/../models/InspectionModel.php';
require_once __DIR__ . '/../services/HandoverService.php';
require_once __DIR__ . '/../services/PricingService.php';
require_once __DIR__ . '/../services/ReturnService.php';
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

        $errors = [];
        $check  = self::readCheck(Router::jsonBody(), $errors);
        self::stopOnErrors($errors);

        $done = self::withStoredPhotos($check['photos'], static fn (array $photos): bool => HandoverService::recordConditionCheck(
            $rental,
            $check['checklist'],
            in_array(false, array_column($check['checklist'], 'ok'), true),
            $check['notes'],
            $photos
        ));
        if (!$done) {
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
        self::enterCode($rental, HandoverService::HANDOVER,
            'The customer has no working code yet. Ask them to open the rental in their Rental History and confirm the condition check or get a new code.');
    }

    /** POST /renting-party/rentals/{id}/return  {code}: the customer brings it back themselves */
    public static function takeBack(array $params = []): void
    {
        $rental = RentingPartyRentalController::findOr404($params);
        if (!in_array($rental['status'], ReturnService::WITH_CUSTOMER, true)) {
            Response::error('This rental is not waiting for a return.', 409);
        }
        if ($rental['return_logistics'] !== ReturnService::SELF) {
            Response::error($rental['return_logistics'] === null
                ? 'The customer has not chosen how to return it yet. Ask them to open Arrange Return in their Rental History.'
                : 'Equipify collects this rental, so the delivery person enters the code.', 409);
        }
        self::enterCode($rental, HandoverService::RETURN,
            'The customer has no working code any more. Ask them to get a new one from their Rental History.');
    }

    /** GET /renting-party/rentals/{id}/return-inspection */
    public static function showReturnInspection(array $params = []): void
    {
        $rental     = RentingPartyRentalController::findOr404($params);
        $rentalId   = (int) $rental['rental_id'];
        $inspection = InspectionModel::findByRental($rentalId, InspectionModel::POST_RETURN);
        if ($inspection === null) {
            Response::error('You have not inspected the returned equipment yet.', 404);
        }
        $claim = DamageClaimModel::findByRental($rentalId);
        Response::ok(RentalHandoverController::presentInspection(
            $inspection,
            '/renting-party/rentals/' . $rentalId . '/return-inspection/photos/'
        ) + [
            'claim' => $claim === null ? null : [
                'status'             => $claim['status'],
                'description'        => $claim['description'],
                'estimated_cost_lkr' => (float) $claim['estimated_cost_lkr'],
                'dispute_reason'     => $claim['dispute_reason'],
                'awarded_lkr'        => $claim['awarded_lkr'] === null ? null : (float) $claim['awarded_lkr'],
                'settlement_note'    => $claim['settlement_note'],
            ],
        ]);
    }

    /** GET /renting-party/rentals/{id}/return-inspection/photos/{photoId} */
    public static function returnPhoto(array $params = []): void
    {
        RentalHandoverController::sendPhoto(
            RentingPartyRentalController::findOr404($params),
            $params,
            InspectionModel::POST_RETURN
        );
    }

    /**
     * POST /renting-party/rentals/{id}/return-inspection
     *   {checklist, notes, photos, claim: null | {description, estimated_cost_lkr}}
     * Without a claim the deposit is released and the rental closes. An item that
     * is not ok is no claim by itself: it can be damage from before the handover.
     */
    public static function storeReturnInspection(array $params = []): void
    {
        $rental = RentingPartyRentalController::findOr404($params);
        if (!ReturnService::canInspect($rental)) {
            Response::error($rental['return_inspected_at'] !== null
                ? 'You have already inspected this equipment.'
                : 'This equipment is not back with you yet.', 409);
        }

        $in     = Router::jsonBody();
        $errors = [];
        $check  = self::readCheck($in, $errors);
        $claim  = self::readClaim($in, $errors);
        self::stopOnErrors($errors);

        $done = self::withStoredPhotos($check['photos'], static fn (array $photos): bool => ReturnService::recordInspection(
            $rental,
            $check['checklist'],
            $check['notes'],
            $photos,
            $claim
        ));
        if (!$done) {
            Response::error('You have already inspected this equipment.', 409);
        }
        RentingPartyRentalController::sendUpdated($rental);
    }

    // ------------------------------------------------------------- helpers

    /**
     * Reads the customer's code from the request and uses it, then answers.
     *
     * @param array<string,mixed> $rental one that waits for this code
     * @param string              $none   what to say when there is no code that works
     */
    private static function enterCode(array $rental, string $purpose, string $none): void
    {
        $in   = Router::jsonBody();
        $code = is_string($in['code'] ?? null) ? (string) preg_replace('/\s+/', '', $in['code']) : '';
        if (preg_match('/\A\d{6}\z/', $code) !== 1) {
            self::stopOnErrors(['code' => 'Enter the 6-digit code the customer gives you.']);
        }

        switch (HandoverService::enterCode($rental, $purpose, $code, (int) Auth::userId())) {
            case HandoverService::CODE_WRONG:
                self::codeError('That code is not right. Ask the customer to read it out again.');
                // no break: Response::error() ends the request
            case HandoverService::CODE_LOCKED:
                self::codeError('Too many wrong codes. Ask the customer to get a new code from their Rental History.');
                // no break
            case HandoverService::CODE_NONE:
                self::codeError($none);
        }
        RentingPartyRentalController::sendUpdated($rental);
    }

    /**
     * @param array<string,string> $errors
     * @return array{checklist:array<int,array{item:string,ok:bool,note:string}>,notes:?string,
     *               photos:array<int,array{file:array{bytes:string,ext:string},caption:?string}>}
     */
    private static function readCheck(array $in, array &$errors): array
    {
        $notes = is_string($in['notes'] ?? null) ? trim($in['notes']) : '';
        if ($m = Validator::maxLength($notes, 2000, 'Notes')) {
            $errors['notes'] = $m;
        }
        return [
            'checklist' => self::readChecklist($in['checklist'] ?? null, $errors),
            'notes'     => $notes === '' ? null : $notes,
            'photos'    => self::readPhotos($in['photos'] ?? null, $errors),
        ];
    }

    /**
     * 'claim' has to be there, as null when there is no damage: leaving it out by
     * mistake would give the whole deposit back.
     *
     * @param array<string,string> $errors
     * @return array{description:string,estimated_cost_lkr:float}|null
     */
    private static function readClaim(array $in, array &$errors): ?array
    {
        if (!array_key_exists('claim', $in) || ($in['claim'] !== null && !is_array($in['claim']))) {
            $errors['claim'] = 'Say whether there is new damage.';
            return null;
        }
        if ($in['claim'] === null) {
            return null;
        }
        $description = is_string($in['claim']['description'] ?? null) ? trim($in['claim']['description']) : '';
        $cost        = $in['claim']['estimated_cost_lkr'] ?? null;
        $cost        = is_int($cost) || is_float($cost) || is_string($cost) ? trim((string) $cost) : '';
        $errors += array_filter([
            'claim_description' => Validator::required($description, 'Description')
                ?? Validator::maxLength($description, 2000, 'Description'),
            'claim_cost'        => Validator::required($cost, 'Repair estimate')
                ?? Validator::decimalRange($cost, 1, PricingService::MAX_LKR, 2, 'Repair estimate'),
        ]);
        return ['description' => $description, 'estimated_cost_lkr' => (float) $cost];
    }

    /**
     * Saves the photo files for $record, and removes them again unless it returns
     * true.
     *
     * @param array<int,array{file:array{bytes:string,ext:string},caption:?string}> $prepared
     * @param callable(array<int,array{path:string,caption:?string}>):bool          $record
     */
    private static function withStoredPhotos(array $prepared, callable $record): bool
    {
        $photos = [];
        $done   = false;
        try {
            foreach ($prepared as $photo) {
                $photos[] = ['path' => Upload::store($photo['file']), 'caption' => $photo['caption']];
            }
            return $done = $record($photos);
        } finally {
            if (!$done) {
                self::discard($photos);
            }
        }
    }

    /** @param array<string,string> $errors */
    private static function stopOnErrors(array $errors): void
    {
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }
    }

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
