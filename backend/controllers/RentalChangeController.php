<?php
/**
 * The customer asks to keep the equipment longer, or to give it back early: what
 * it costs, sending the request, and what became of it. An approved extension is
 * paid through POST /payments/checkout. JSON shapes: docs/rental-api-contract.md,
 * B.3.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/RentalChangeModel.php';
require_once __DIR__ . '/../services/PricingService.php';
require_once __DIR__ . '/../services/RentalChangeService.php';
require_once __DIR__ . '/../services/RentalService.php';
require_once __DIR__ . '/RentalController.php';

final class RentalChangeController
{
    private const MAX_REASON = 500;

    /** GET /customer/rentals/{id}/change-requests */
    public static function index(array $params = []): void
    {
        self::send(self::currentRental($params));
    }

    /** POST /customer/rentals/{id}/change-requests/quote  {type, requested_end_date}. Saves nothing. */
    public static function quote(array $params = []): void
    {
        $rental = self::currentRental($params);
        [$type, $newEnd] = self::readRequest($rental, Router::jsonBody());
        Response::ok(RentalChangeService::price($rental, $newEnd) + [
            'available' => $type !== RentalChangeService::EXTENSION || RentalChangeService::isFree($rental, $newEnd),
        ]);
    }

    /** POST /customer/rentals/{id}/change-requests  {type, requested_end_date, reason?} */
    public static function store(array $params = []): void
    {
        $rental = self::currentRental($params);
        $in     = Router::jsonBody();
        [$type, $newEnd] = self::readRequest($rental, $in);
        $reason = self::str($in, 'reason');
        if ($m = Validator::maxLength($reason, self::MAX_REASON, 'Reason')) {
            self::stopOnErrors(['reason' => $m]);
        }

        switch (RentalChangeService::request($rental, $type, $newEnd, $reason === '' ? null : $reason)) {
            case RentalChangeService::NO_UNITS:
                self::stopOnErrors(['requested_end_date' => 'The equipment is already booked after your rental. Try an earlier date.']);
                // no break: stopOnErrors() ends the request
            case RentalChangeService::MOVED_ON:
                Response::error('This rental has just changed. Refresh to see the latest.', 409);
        }
        self::send(self::currentRental($params), 201);
    }

    /** POST /customer/rentals/{id}/change-requests/{changeId}/cancel */
    public static function cancel(array $params = []): void
    {
        $rental = self::currentRental($params);
        $id     = filter_var($params['changeId'] ?? null, FILTER_VALIDATE_INT);
        $change = ($id === false || $id < 1) ? null : RentalChangeModel::findForRental($id, (int) $rental['rental_id']);
        if ($change === null) {
            Response::error('Request not found.', 404);
        }
        if (!RentalChangeService::withdraw($rental, $change)) {
            Response::error('This request has already been answered.', 409);
        }
        self::send(self::currentRental($params));
    }

    // ------------------------------------------------------------- helpers

    /** @return array<string,mixed> */
    private static function currentRental(array $params): array
    {
        RentalService::expireOverdueDeadlines();
        return RentalController::customerRentalOr404($params);
    }

    /**
     * The type and the new end date, or the end of the request: 409 when this
     * rental cannot change now, 422 when the input is wrong.
     *
     * @param array<string,mixed> $rental
     * @return array{0:string,1:string}
     */
    private static function readRequest(array $rental, array $in): array
    {
        $options = RentalChangeService::options($rental);
        if ($options === []) {
            Response::error(self::cannotChange($rental), 409);
        }
        $type   = self::str($in, 'type');
        $newEnd = self::str($in, 'requested_end_date');
        if ($m = Validator::oneOf($type, [RentalChangeService::EXTENSION, RentalChangeService::EARLY_RETURN], 'request')) {
            self::stopOnErrors(['type' => $m]);
        }
        $limits = $options[$type] ?? null;
        if ($limits === null) {
            self::stopOnErrors(['type' => 'This rental cannot end any earlier.']);
        }

        $error = Validator::date($newEnd, 'New end date');
        if ($error === null && $newEnd < $limits['min']) {
            $error = 'The earliest date you can choose is ' . self::day($limits['min']) . '.';
        } elseif ($error === null && $limits['max'] !== null && $newEnd > $limits['max']) {
            $error = 'To end it early, choose ' . self::day($limits['max']) . ' or before.';
        } elseif ($error === null
            && (float) $rental['total_lkr'] + RentalChangeService::price($rental, $newEnd)['amount_lkr'] > PricingService::MAX_LKR) {
            $error = 'That is too long. Choose an earlier date.';
        }
        if ($error !== null) {
            self::stopOnErrors(['requested_end_date' => $error]);
        }
        return [$type, $newEnd];
    }

    /** @param array<string,mixed> $rental */
    private static function cannotChange(array $rental): string
    {
        if (RentalChangeService::isOpen($rental)) {
            return $rental['change_status'] === 'pending'
                ? 'You already have a request waiting for an answer.'
                : 'Your last extension is waiting for payment. Pay for it first.';
        }
        switch ($rental['status']) {
            case 'active':
                return 'This rental has reached its end date, so it can no longer be changed. Please return the equipment.';
            case 'overdue':
                return 'This rental is overdue, so it can no longer be changed. Please return the equipment.';
            case 'returned':
            case 'closed':
                return 'You have already returned this equipment.';
        }
        return 'You can change the dates once you have received the equipment.';
    }

    /** @param array<string,mixed> $rental */
    private static function send(array $rental, int $status = 200): void
    {
        $options = RentalChangeService::options($rental);
        Response::ok([
            'rental'  => RentalController::present($rental, 'customer'),
            // An object even when it is empty, so the page can look types up in it.
            'options' => (object) $options,
            'blocked' => $options === [] ? self::cannotChange($rental) : null,
            'items'   => array_map(
                static fn (array $row): array => self::present($row, 'customer'),
                RentalChangeModel::allForRental((int) $rental['rental_id'])
            ),
        ], $status);
    }

    /**
     * The request object, for RentingPartyRentalController too.
     *
     * @param array<string,mixed> $row    a RentalChangeModel row
     * @param string              $viewer 'customer' or 'renting_party'
     * @return array<string,mixed>
     */
    public static function present(array $row, string $viewer): array
    {
        $isPending       = $row['status'] === 'pending';
        $waitsForPayment = $row['status'] === 'approved' && $row['applied_at'] === null;
        return [
            'change_request_id'  => (int) $row['change_request_id'],
            'type'               => $row['request_type'],
            'status'             => $row['status'],
            'original_end_date'  => $row['original_end_date'],
            'requested_end_date' => $row['requested_end_date'],
            'amount_lkr'         => (float) $row['amount_difference_lkr'],
            'reason'             => $row['reason'],
            'response_note'      => $row['response_note'],
            'created_at'         => $row['created_at'],
            'responded_at'       => $row['responded_at'],
            'pay_by'             => $row['pay_by'],
            'applied_at'         => $row['applied_at'],
            'actions'            => $viewer === 'customer'
                ? ['can_cancel' => $isPending, 'can_pay' => $waitsForPayment]
                : ['can_answer' => $isPending],
        ];
    }

    /** @param array<string,string> $errors */
    private static function stopOnErrors(array $errors): void
    {
        Response::error('Please fix the highlighted fields.', 422, $errors);
    }

    private static function day(string $date): string
    {
        return (new DateTimeImmutable($date))->format('j M Y');
    }

    /** Trimmed string input, or '' when missing / not a string. */
    private static function str(array $in, string $key): string
    {
        return is_string($in[$key] ?? null) ? trim($in[$key]) : '';
    }
}
