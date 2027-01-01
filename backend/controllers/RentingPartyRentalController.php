<?php
/**
 * The renting party's side of a rental: the requests for their own listings,
 * accepting and rejecting, and answering a customer who wants another end date.
 * Rules and JSON shapes: docs/rental-api-contract.md, B.4.
 * RentalController::present() builds the rental object for both sides.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/RentalChangeModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../services/PricingService.php';
require_once __DIR__ . '/../services/RentalChangeService.php';
require_once __DIR__ . '/../services/RentalService.php';
require_once __DIR__ . '/RentalChangeController.php';
require_once __DIR__ . '/RentalController.php';

final class RentingPartyRentalController
{
    private const REJECT_REASONS = ['Not available on these dates', 'Under maintenance', 'Other'];

    /** Leaves room for the reason in front of it: reject_reason holds 255 characters. */
    private const MAX_MESSAGE = 220;

    /** rental_change_requests.response_note */
    private const MAX_NOTE = 500;

    /** GET /renting-party/rentals */
    public static function index(array $params = []): void
    {
        RentalService::expireOverdueDeadlines();

        $ownerId = (int) Auth::userId();
        $filter  = ListQuery::enum('status', array_keys(RentalController::OWNER_TABS));
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage();
        $counts  = RentalController::tabCounts(
            RentalModel::statusCountsForOwner($ownerId),
            RentalController::OWNER_TABS
        );

        $rows = RentalModel::pageForOwner(
            $ownerId,
            $filter === '' ? [] : RentalController::OWNER_TABS[$filter],
            $perPage,
            ($page - 1) * $perPage
        );
        $items = array_map(
            static fn (array $row): array => RentalController::present($row, 'renting_party'),
            $rows
        );

        $data = ListQuery::envelope($items, $page, $perPage, $counts[$filter === '' ? 'all' : $filter]);
        $data['counts'] = $counts;
        Response::ok($data);
    }

    /** GET /renting-party/rentals/{id} */
    public static function show(array $params = []): void
    {
        RentalService::expireOverdueDeadlines();
        $row = self::findOr404($params);
        Response::ok(RentalController::present($row, 'renting_party')
            + ['history' => RentalController::presentHistory((int) $row['rental_id'])]);
    }

    /** POST /renting-party/rentals/{id}/accept */
    public static function accept(array $params = []): void
    {
        $row = self::undecidedOr409($params);

        switch (RentalService::accept($row)) {
            case RentalService::NO_UNITS:
                Response::error('Not enough units are free on those dates any more, so this request cannot be accepted.', 409);
                // no break: Response::error() ends the request
            case RentalService::ALREADY_DECIDED:
                self::justChanged();
        }
        self::sendUpdated($row);
    }

    /** POST /renting-party/rentals/{id}/reject  {reason, message?} */
    public static function reject(array $params = []): void
    {
        $row     = self::undecidedOr409($params);
        $in      = Router::jsonBody();
        $reason  = is_string($in['reason'] ?? null) ? trim($in['reason']) : '';
        $message = is_string($in['message'] ?? null) ? trim($in['message']) : '';

        $errors = array_filter([
            'reason'  => Validator::oneOf($reason, self::REJECT_REASONS, 'reason'),
            'message' => Validator::maxLength($message, self::MAX_MESSAGE, 'Message'),
        ]);
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        if (!RentalService::reject($row, $message === '' ? $reason : $reason . ': ' . $message)) {
            self::justChanged();
        }
        self::sendUpdated($row);
    }

    /**
     * GET /renting-party/rentals/{id}/change-requests: every request for another
     * end date. One that waits for an answer also says what an answer needs to
     * know: are the units free, and what does the extension earn.
     */
    public static function changes(array $params = []): void
    {
        RentalService::expireOverdueDeadlines();
        $rental = self::findOr404($params);

        Response::ok(array_map(static function (array $row) use ($rental): array {
            $item    = RentalChangeController::present($row, 'renting_party');
            $extends = $row['request_type'] === RentalChangeService::EXTENSION;
            if (!$item['actions']['can_answer']) {
                return $item;
            }
            return $item + [
                'available'   => !$extends || RentalChangeService::isFree($rental, (string) $row['requested_end_date']),
                'earning_lkr' => $extends
                    ? PricingService::commission($item['amount_lkr'], 'rental_commission_pct')['payee_earning_lkr']
                    : null,
            ];
        }, RentalChangeModel::allForRental((int) $rental['rental_id'])));
    }

    /** POST /renting-party/rentals/{id}/change-requests/{changeId}/approve  {note?} */
    public static function approveChange(array $params = []): void
    {
        [$rental, $change] = self::pendingChangeOr409($params);
        $note = self::readNote(false);

        switch (RentalChangeService::approve($rental, $change, $note === '' ? null : $note)) {
            case RentalChangeService::NO_UNITS:
                Response::error('The equipment is booked on the extra days, so you cannot approve this extension.', 409);
                // no break: Response::error() ends the request
            case RentalChangeService::MOVED_ON:
                self::changeJustChanged();
        }
        self::sendUpdated($rental);
    }

    /** POST /renting-party/rentals/{id}/change-requests/{changeId}/reject  {note} */
    public static function rejectChange(array $params = []): void
    {
        [$rental, $change] = self::pendingChangeOr409($params);
        if (!RentalChangeService::reject($rental, $change, self::readNote(true))) {
            self::changeJustChanged();
        }
        self::sendUpdated($rental);
    }

    // ------------------------------------------------------------- helpers

    /**
     * The rental for the {id} path segment, or a 404 unless it is for one of
     * this renting party's own listings.
     *
     * @return array<string,mixed>
     */
    public static function findOr404(array $params): array
    {
        $id  = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $row = ($id === false || $id < 1) ? null : RentalModel::findForOwner($id, (int) Auth::userId());
        if ($row === null) {
            Response::error('Rental not found.', 404);
        }
        return $row;
    }

    /** @return array<string,mixed> */
    private static function undecidedOr409(array $params): array
    {
        RentalService::expireOverdueDeadlines();
        $row = self::findOr404($params);
        switch ($row['status']) {
            case 'requested':
                return $row;
            case 'rejected':
                Response::error('You have already rejected this request.', 409);
                // no break: Response::error() ends the request
            case 'cancelled':
                Response::error('The customer has cancelled this request.', 409);
                // no break
            case 'expired':
                Response::error('This request has expired.', 409);
        }
        Response::error('You have already accepted this request.', 409);
    }

    /** @return array{0:array<string,mixed>,1:array<string,mixed>} one of this renting party's rentals, and a request on it */
    private static function pendingChangeOr409(array $params): array
    {
        RentalService::expireOverdueDeadlines();
        $rental = self::findOr404($params);
        $id     = filter_var($params['changeId'] ?? null, FILTER_VALIDATE_INT);
        $change = ($id === false || $id < 1) ? null : RentalChangeModel::findForRental($id, (int) $rental['rental_id']);
        if ($change === null) {
            Response::error('Request not found.', 404);
        }
        switch ($change['status']) {
            case 'pending':
                return [$rental, $change];
            case 'cancelled':
                Response::error('The customer has withdrawn this request.', 409);
                // no break: Response::error() ends the request
            case 'expired':
                Response::error('This request has expired.', 409);
        }
        Response::error('You have already answered this request.', 409);
    }

    /** The message to the customer. They have to know why when it is a no. */
    private static function readNote(bool $required): string
    {
        $in   = Router::jsonBody();
        $note = is_string($in['note'] ?? null) ? trim($in['note']) : '';
        $m    = ($required && $note === '' ? 'Tell the customer why.' : null)
            ?? Validator::maxLength($note, self::MAX_NOTE, 'Message');
        if ($m !== null) {
            Response::error('Please fix the highlighted fields.', 422, ['note' => $m]);
        }
        return $note;
    }

    private static function changeJustChanged(): void
    {
        Response::error('This request has just changed. Refresh to see the latest.', 409);
    }

    private static function justChanged(): void
    {
        Response::error('This request has just been decided. Refresh to see the latest.', 409);
    }

    /** @param array<string,mixed> $row */
    public static function sendUpdated(array $row): void
    {
        Response::ok(RentalController::present(
            (array) RentalModel::findForOwner((int) $row['rental_id'], (int) $row['owner_id']),
            'renting_party'
        ));
    }
}
