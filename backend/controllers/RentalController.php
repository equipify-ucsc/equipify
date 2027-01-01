<?php
/**
 * A customer's rentals: price preview, placing a request, the Rental History
 * list and cancelling. Rules and JSON shapes: docs/rental-api-contract.md.
 *
 * present() builds the rental object for the renting party's endpoints too, so
 * both sides always see the same thing.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/EquipmentModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../services/AvailabilityService.php';
require_once __DIR__ . '/../services/PricingService.php';
require_once __DIR__ . '/../services/RentalChangeService.php';
require_once __DIR__ . '/../services/RentalService.php';
require_once __DIR__ . '/../services/ReturnService.php';
require_once __DIR__ . '/RentingPartyEquipmentController.php';

final class RentalController
{
    private const LOGISTICS = ['platform_delivery', 'self_pickup'];

    /** Rental History tab => the statuses it shows. */
    private const CUSTOMER_TABS = [
        'response'  => ['requested'],
        'payment'   => ['accepted', 'agreement_signed'],
        'active'    => ['paid', 'active', 'overdue', 'returned'],
        'completed' => ['closed'],
        'cancelled' => ['rejected', 'cancelled', 'expired'],
    ];

    /** Rental Requests filter => the statuses it shows. */
    public const OWNER_TABS = [
        'response'  => ['requested'],
        'payment'   => ['accepted', 'agreement_signed'],
        'confirmed' => ['paid', 'active', 'overdue', 'returned', 'closed'],
        'rejected'  => ['rejected'],
        'expired'   => ['cancelled', 'expired'],
    ];

    /** Once paid, the parties see each other's phone and the pickup address. */
    public const PAID_STATUSES = ['paid', 'active', 'overdue', 'returned', 'closed'];

    /** POST /customer/rentals/quote. Saves nothing. */
    public static function quote(array $params = []): void
    {
        $in       = Router::jsonBody();
        $listing  = self::rentableOr404($in);
        $errors   = [];
        $period   = self::readPeriod($in, $listing, $errors);
        $district = self::str($in, 'district');
        if ($district !== '' && ($m = self::checkDistrict($district))) {
            $errors['district'] = $m;
        }
        self::stopOnErrors($errors);

        $price = self::priceOrFail($listing, $period, $district === '' ? null : $district);
        $free  = AvailabilityService::unitsFreeForRental(
            (int) $listing['equipment_id'],
            $period['start_date'],
            $period['end_date']
        );
        if ($free < $period['units']) {
            self::stopOnErrors(['units' => $free === 0
                ? 'This equipment is already booked on those dates. Try other dates.'
                : 'Only ' . $free . ($free === 1 ? ' unit is' : ' units are') . ' free on those dates.']);
        }

        Response::ok([
            'days'            => $period['days'],
            'handover_date'   => self::handoverDate($period['start_date']),
            'earliest_start'  => RentalService::earliestStart(),
            'units_available' => $free,
            'price'           => $price,
        ]);
    }

    /** GET /customer/rentals */
    public static function index(array $params = []): void
    {
        RentalService::expireOverdueDeadlines();

        $customerId = (int) Auth::userId();
        $tab        = ListQuery::enum('tab', array_keys(self::CUSTOMER_TABS));
        $page       = ListQuery::page();
        $perPage    = ListQuery::perPage();

        $counts     = self::tabCounts(RentalModel::statusCountsForCustomer($customerId), self::CUSTOMER_TABS);

        $rows = RentalModel::pageForCustomer(
            $customerId,
            $tab === '' ? [] : self::CUSTOMER_TABS[$tab],
            $perPage,
            ($page - 1) * $perPage
        );
        $items = array_map(static fn (array $row): array => self::present($row, 'customer'), $rows);

        $data = ListQuery::envelope($items, $page, $perPage, $counts[$tab === '' ? 'all' : $tab]);
        $data['counts'] = $counts;
        Response::ok($data);
    }

    /** GET /customer/rentals/{id} */
    public static function show(array $params = []): void
    {
        RentalService::expireOverdueDeadlines();
        $row = self::customerRentalOr404($params);
        Response::ok(self::present($row, 'customer') + ['history' => self::presentHistory((int) $row['rental_id'])]);
    }

    /** POST /customer/rentals */
    public static function store(array $params = []): void
    {
        $customerId = (int) Auth::userId();
        $in         = Router::jsonBody();
        $listing    = self::rentableOr404($in);
        $request    = self::readRequest($in, $listing);

        $rentalId = RentalService::place($customerId, $listing, $request);
        if ($rentalId === null) {
            Response::error('Those dates are no longer available. Pick other dates on the equipment page.', 409);
        }

        Response::ok(self::present((array) RentalModel::findForCustomer($rentalId, $customerId), 'customer'), 201);
    }

    /** POST /customer/rentals/{id}/cancel  {reason} */
    public static function cancel(array $params = []): void
    {
        RentalService::expireOverdueDeadlines();
        $row = self::customerRentalOr404($params);

        if ($row['status'] !== 'requested') {
            Response::error(self::cannotCancel((string) $row['status']), 409);
        }
        $reason = self::str(Router::jsonBody(), 'reason');
        if ($m = Validator::required($reason, 'Reason') ?? Validator::maxLength($reason, 255, 'Reason')) {
            self::stopOnErrors(['reason' => $m]);
        }
        if (!RentalService::cancel($row, $reason)) {
            Response::error('This request has just been decided. Refresh to see the latest.', 409);
        }

        Response::ok(self::present(
            (array) RentalModel::findForCustomer((int) $row['rental_id'], (int) $row['customer_id']),
            'customer'
        ));
    }

    // --------------------------------------------------------- presentation

    /**
     * The rental object (contract B.2). The status rules (tab, outcome,
     * actions) are worked out here so the pages never repeat them.
     *
     * @param array<string,mixed> $row    a RentalModel row
     * @param string              $viewer 'customer' or 'renting_party'
     * @return array<string,mixed>
     */
    public static function present(array $row, string $viewer): array
    {
        $forCustomer = $viewer === 'customer';
        $status      = (string) $row['status'];
        $isPaid      = in_array($status, self::PAID_STATUSES, true);
        // A hidden listing's photos are only served to its owner.
        $isOut       = in_array($status, ReturnService::WITH_CUSTOMER, true);
        $changes     = $forCustomer ? RentalChangeService::options($row) : [];
        $hasPhoto    = $row['cover_photo_id'] !== null && (!$forCustomer || (bool) $row['listing_is_public']);

        return [
            'rental_id'    => (int) $row['rental_id'],
            'rental_ref'   => $row['rental_ref'],
            'status'       => $status,
            'tab'          => self::tabOf($status, $forCustomer ? self::CUSTOMER_TABS : self::OWNER_TABS),
            'equipment'    => [
                'equipment_id'  => (int) $row['equipment_id'],
                'title'         => $row['title'],
                'category_icon' => $row['category_icon'],
                'photo_url'     => $hasPhoto
                    ? '/equipment/' . (int) $row['equipment_id'] . '/photos/' . (int) $row['cover_photo_id']
                    : null,
                'district'      => $row['equipment_district'],
                'serial_no'     => $row['serial_no'],
            ],
            'counterparty' => $forCustomer
                ? [
                    'user_id'  => (int) $row['owner_id'],
                    'name'     => $row['business_name'],
                    'district' => $row['owner_district'],
                    'phone'    => $isPaid ? $row['owner_phone'] : null,
                ]
                : [
                    'user_id'  => (int) $row['customer_id'],
                    'name'     => $row['company_name'] ?? $row['customer_name'],
                    'district' => $row['customer_district'],
                    'phone'    => $isPaid ? $row['customer_phone'] : null,
                ],
            'start_date'           => $row['start_date'],
            'end_date'             => $row['end_date'],
            'handover_date'        => self::handoverDate((string) $row['start_date']),
            'days'                 => self::daysBetween((string) $row['start_date'], (string) $row['end_date']),
            'units'                => (int) $row['units'],
            'logistics'            => $row['logistics'],
            'return_logistics'     => $row['return_logistics'],
            'delivery_address'     => $row['delivery_address'],
            'delivery_district'    => $row['delivery_district'],
            'pickup_address'       => $isPaid && $row['logistics'] === 'self_pickup' ? $row['equipment_address'] : null,
            // Where the equipment goes back to, once somebody has it.
            'return_address'       => $isOut || $status === 'returned'
                ? $row['equipment_address'] . ', ' . $row['equipment_district']
                : null,
            'onsite_contact_name'  => $row['onsite_contact_name'],
            'onsite_contact_phone' => $row['onsite_contact_phone'],
            'notes'                => $row['notes'],
            'price'                => [
                'daily_rate_lkr'   => (float) $row['daily_rate_lkr'],
                'rental_fee_lkr'   => (float) $row['rental_fee_lkr'],
                'delivery_fee_lkr' => (float) $row['delivery_fee_lkr'],
                'deposit_lkr'      => (float) $row['deposit_lkr'],
                'late_fee_lkr'     => (float) $row['late_fee_lkr'],
                'total_lkr'        => (float) $row['total_lkr'],
            ],
            'respond_by'          => $row['respond_by'],
            'pay_by'              => $row['pay_by'],
            'reject_reason'       => $row['reject_reason'],
            'cancel_reason'       => $row['cancel_reason'],
            'outcome'             => self::outcome($row, $forCustomer),
            'actions'             => [
                'can_cancel' => $forCustomer && $status === 'requested',
                'can_accept' => !$forCustomer && $status === 'requested',
                'can_reject' => !$forCustomer && $status === 'requested',
                'can_sign'   => $forCustomer && $status === 'accepted',
                'can_pay'    => $forCustomer && $status === 'agreement_signed',
                'can_acknowledge' => $forCustomer && $status === 'paid'
                    && $row['inspected_at'] !== null && $row['acknowledged_at'] === null,
                // The code itself has an endpoint of its own, for the customer only.
                'can_see_code'    => $forCustomer && $status === 'paid' && $row['acknowledged_at'] !== null,
                'can_see_return_code' => $forCustomer && $isOut && $row['return_logistics'] !== null,
                'can_answer_claim'    => $forCustomer && $row['claim_status'] === 'submitted',
                'can_extend'          => isset($changes[RentalChangeService::EXTENSION]),
                'can_return_early'    => isset($changes[RentalChangeService::EARLY_RETURN]),
                'can_answer_change'   => !$forCustomer && $row['change_status'] === 'pending',
                'can_take_back'       => !$forCustomer && $isOut && $row['return_logistics'] === ReturnService::SELF,
                'can_inspect_return'  => !$forCustomer && ReturnService::canInspect($row),
                'can_inspect'         => !$forCustomer && $status === 'paid' && $row['inspected_at'] === null,
                'can_hand_over'       => !$forCustomer && $status === 'paid'
                    && $row['logistics'] === 'self_pickup' && $row['acknowledged_at'] !== null,
            ],
            'return_choices'      => $forCustomer ? ReturnService::choices($row) : [],
            'change_request'      => $row['change_request_id'] === null ? null : [
                'change_request_id'  => (int) $row['change_request_id'],
                'type'               => $row['change_type'],
                'status'             => $row['change_status'],
                'requested_end_date' => $row['change_end_date'],
                'amount_lkr'         => (float) $row['change_amount_lkr'],
                'pay_by'             => $row['change_pay_by'],
                'applied_at'         => $row['change_applied_at'],
            ],
            'reviews'             => self::presentReviews($row, $forCustomer),
            'condition_check'     => $row['inspected_at'] === null ? null : [
                'recorded_at'     => $row['inspected_at'],
                'acknowledged_at' => $row['acknowledged_at'],
            ],
            'delivery'            => $row['delivery_ref'] === null ? null : [
                'delivery_ref'     => $row['delivery_ref'],
                'status'           => $row['delivery_status'],
                'scheduled_at'     => $row['scheduled_at'],
                'scheduled_end_at' => $row['scheduled_end_at'],
            ],
            'return_delivery'     => $row['return_ref'] === null ? null : [
                'delivery_ref'     => $row['return_ref'],
                'status'           => $row['return_status'],
                'scheduled_at'     => $row['return_scheduled_at'],
                'scheduled_end_at' => $row['return_scheduled_end_at'],
                'pickup_address'   => $row['return_pickup_address'] . ', ' . $row['return_pickup_district'],
            ],
            'return_check'        => $row['return_inspected_at'] === null ? null : [
                'recorded_at'  => $row['return_inspected_at'],
                'damage_noted' => (bool) $row['return_damage_noted'],
            ],
            'damage_claim'        => $row['claim_status'] === null ? null : [
                'status'             => $row['claim_status'],
                'estimated_cost_lkr' => (float) $row['estimated_cost_lkr'],
                'awarded_lkr'        => $row['awarded_lkr'] === null ? null : (float) $row['awarded_lkr'],
            ],
            'deposit'             => [
                'released_lkr' => (float) $row['deposit_released_lkr'],
                'captured_lkr' => (float) $row['deposit_captured_lkr'],
            ],
            'invoice_id'          => $forCustomer && $row['payer_invoice_id'] !== null
                ? (int) $row['payer_invoice_id']
                : null,
            'created_at'          => $row['created_at'],
            'accepted_at'         => $row['accepted_at'],
            'agreement_signed_at' => $row['agreement_signed_at'],
            'paid_at'             => $row['paid_at'],
            'active_at'           => $row['active_at'],
            'overdue_at'          => $row['overdue_at'],
            'returned_at'         => $row['returned_at'],
            'closed_at'           => $row['closed_at'],
            'rejected_at'         => $row['rejected_at'],
            'cancelled_at'        => $row['cancelled_at'],
            'expired_at'          => $row['expired_at'],
        ];
    }

    /**
     * Who the viewer can rate for this rental, and the rating once they have
     * (null before). Only work that is finished is in it: ReviewService decides
     * the same way.
     *
     * @return array<int,array{context:string,item_id:int,role:string,name:string,rating:?int}>
     */
    private static function presentReviews(array $row, bool $forCustomer): array
    {
        $reviews = [];
        $add     = static function (string $context, $itemId, string $role, $name, $rating) use (&$reviews): void {
            $reviews[] = [
                'context' => $context,
                'item_id' => (int) $itemId,
                'role'    => $role,
                'name'    => (string) $name,
                'rating'  => $rating === null ? null : (int) $rating,
            ];
        };
        if ($row['status'] === 'closed') {
            $forCustomer
                ? $add('rental', $row['rental_id'], 'renting_party', $row['business_name'], $row['customer_gave_rental'])
                : $add('rental', $row['rental_id'], 'customer', $row['company_name'] ?? $row['customer_name'], $row['owner_gave_rental']);
        }
        if ($forCustomer && $row['delivery_status'] === 'delivered') {
            $add('delivery', $row['delivery_id'], 'delivery_personnel', $row['delivery_person_name'], $row['customer_gave_delivery']);
        }
        if ($forCustomer && $row['return_status'] === 'delivered') {
            $add('delivery', $row['return_id'], 'delivery_personnel', $row['return_person_name'], $row['customer_gave_return']);
        }
        return $reviews;
    }

    /** The status log as the pages show it: a role, never a user id. @return array<int,array<string,mixed>> */
    public static function presentHistory(int $rentalId): array
    {
        return array_map(static fn (array $row): array => [
            'from_status' => $row['from_status'],
            'to_status'   => $row['to_status'],
            'by'          => $row['changed_by_role'] ?? 'system',
            'note'        => $row['note'],
            'at'          => $row['created_at'],
        ], RentalModel::history($rentalId));
    }

    /**
     * How many rentals each tab shows, plus 'all'.
     *
     * @param array<string,int>      $byStatus
     * @param array<string,string[]> $tabs
     * @return array<string,int>
     */
    public static function tabCounts(array $byStatus, array $tabs): array
    {
        $counts = ['all' => array_sum($byStatus)];
        foreach ($tabs as $tab => $statuses) {
            $counts[$tab] = array_sum(array_intersect_key($byStatus, array_flip($statuses)));
        }
        return $counts;
    }

    /** @param array<string,string[]> $tabs */
    private static function tabOf(string $status, array $tabs): string
    {
        foreach ($tabs as $tab => $statuses) {
            if (in_array($status, $statuses, true)) {
                return $tab;
            }
        }
        throw new LogicException('No tab shows the rental status ' . $status . '.');
    }

    /** Why a rental ended early, in words for the viewer; null for every other status. */
    private static function outcome(array $row, bool $forCustomer): ?string
    {
        switch ($row['status']) {
            case 'rejected':
                return 'Rejected: ' . $row['reject_reason'];
            case 'cancelled':
                return ($forCustomer ? 'Cancelled by you: ' : 'Cancelled by the customer: ') . $row['cancel_reason'];
            case 'expired':
                if ($row['accepted_at'] === null) {
                    return 'No response by the deadline';
                }
                return $forCustomer ? 'You did not pay in time' : 'Customer did not pay in time';
        }
        return null;
    }

    private static function cannotCancel(string $status): string
    {
        switch ($status) {
            case 'cancelled':
                return 'This request is already cancelled.';
            case 'rejected':
                return 'The renting party has already rejected this request.';
            case 'expired':
                return 'This request has expired, so there is nothing to cancel.';
        }
        return 'The renting party has already accepted this request, so it can no longer be cancelled.';
    }

    // ---------------------------------------------------------------- input

    /**
     * Validates the whole request, ending it with 422 and a per-field map when
     * anything is wrong.
     *
     * @param array<string,mixed> $listing
     * @return array<string,mixed> the fields and price RentalModel::insert stores
     */
    private static function readRequest(array $in, array $listing): array
    {
        $errors = [];
        $period = self::readPeriod($in, $listing, $errors);
        $name   = self::str($in, 'contact_name');
        $phone  = self::str($in, 'contact_phone');
        $notes  = self::str($in, 'notes');

        $checks = [
            'contact_name'  => Validator::required($name, 'Contact name') ?? Validator::maxLength($name, 150, 'Contact name'),
            'contact_phone' => self::checkMobile($phone),
            'notes'         => Validator::maxLength($notes, 500, 'Notes'),
            'agree_terms'   => ($in['agree_terms'] ?? null) === true ? null : 'Please accept the Rental Agreement to continue.',
        ];
        if ($checks['contact_name'] === null && mb_strlen($name) < 2) {
            $checks['contact_name'] = 'Contact name must be at least 2 characters.';
        }

        // The address only matters when Equipify delivers; self pickup ignores it.
        $address  = null;
        $district = null;
        if ($period['logistics'] === 'platform_delivery') {
            $line1    = self::str($in, 'address_line1');
            $line2    = self::str($in, 'address_line2');
            $city     = self::str($in, 'city');
            $district = self::str($in, 'district');
            $address  = $line1 . ($line2 === '' ? '' : ', ' . $line2) . ', ' . $city;
            $checks += [
                'address_line1' => Validator::required($line1, 'Address line 1')
                    ?? Validator::maxLength($address, 255, 'The whole address'),
                'city'          => Validator::required($city, 'City or town'),
                'district'      => self::checkDistrict($district),
            ];
        }
        self::stopOnErrors($errors + array_filter($checks));

        return self::priceOrFail($listing, $period, $district) + [
            'equipment_id'      => (int) $listing['equipment_id'],
            'start_date'        => $period['start_date'],
            'end_date'          => $period['end_date'],
            'units'             => $period['units'],
            'logistics'         => $period['logistics'],
            'delivery_address'  => $address,
            'delivery_district' => $district,
            'contact_name'      => $name,
            'contact_phone'     => Validator::normalizePhone($phone),
            'notes'             => $notes === '' ? null : $notes,
        ];
    }

    /**
     * The dates, units and logistics shared by quote and store. Adds messages
     * to $errors; the values are only usable when it stays empty.
     *
     * @param array<string,mixed>  $listing
     * @param array<string,string> $errors
     * @return array{start_date:string,end_date:string,days:int,units:int,logistics:string}
     */
    private static function readPeriod(array $in, array $listing, array &$errors): array
    {
        $start     = self::str($in, 'start_date');
        $end       = self::str($in, 'end_date');
        $logistics = self::str($in, 'logistics');
        $units     = filter_var($in['units'] ?? null, FILTER_VALIDATE_INT);
        $quantity  = (int) $listing['quantity'];
        $errors   += self::checkDates($start, $end);

        if ($units === false || $units < 1 || $units > $quantity) {
            $errors['units'] = $quantity === 1
                ? 'Only 1 unit of this equipment can be rented.'
                : 'Units must be between 1 and ' . $quantity . '.';
        }
        if ($m = Validator::oneOf($logistics, self::LOGISTICS, 'handover option')) {
            $errors['logistics'] = $m;
        }

        return [
            'start_date' => $start,
            'end_date'   => $end,
            'days'       => $errors === [] ? self::daysBetween($start, $end) : 0,
            'units'      => (int) $units,
            'logistics'  => $logistics,
        ];
    }

    /** The price, or a 422 when it would not fit the money columns. @return array<string,float> */
    private static function priceOrFail(array $listing, array $period, ?string $district): array
    {
        $price = PricingService::rentalPrice(
            $listing,
            $period['days'],
            $period['units'],
            $period['logistics'],
            $district
        );
        if ($price['total_lkr'] > PricingService::MAX_LKR) {
            self::stopOnErrors(['end_date' => 'This booking is too large. Choose a shorter period or fewer units.']);
        }
        return $price;
    }

    /** The listing being asked for, or a 404 unless a customer can rent it now. @return array<string,mixed> */
    private static function rentableOr404(array $in): array
    {
        $id  = filter_var($in['equipment_id'] ?? null, FILTER_VALIDATE_INT);
        $row = ($id === false || $id < 1) ? null : EquipmentModel::findPublic($id);
        if ($row === null || $row['status'] !== 'available' || (int) $row['owner_id'] === Auth::userId()) {
            Response::error('This equipment is not available to rent.', 404);
        }
        return $row;
    }

    /**
     * This customer's rental for the {id} path segment, or a 404. Somebody
     * else's rental is indistinguishable from one that doesn't exist.
     *
     * @return array<string,mixed>
     */
    public static function customerRentalOr404(array $params): array
    {
        $id  = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $row = ($id === false || $id < 1)
            ? null
            : RentalModel::findForCustomer($id, (int) Auth::userId());
        if ($row === null) {
            Response::error('Rental not found.', 404);
        }
        return $row;
    }

    /** What is wrong with the dates of a rental, by field. @return array<string,string> */
    public static function checkDates(string $start, string $end): array
    {
        $errors   = [];
        $earliest = RentalService::earliestStart();
        if ($m = Validator::date($start, 'Start date')) {
            $errors['start_date'] = $m;
        } elseif ($start < $earliest) {
            $errors['start_date'] = 'The earliest start date is '
                . (new DateTimeImmutable($earliest))->format('j M Y') . '.';
        }
        if ($m = Validator::date($end, 'End date')) {
            $errors['end_date'] = $m;
        } elseif (!isset($errors['start_date']) && $end <= $start) {
            $errors['end_date'] = 'The end date must be after the start date.';
        }
        return $errors;
    }

    public static function checkDistrict(string $district): ?string
    {
        return Validator::oneOf($district, RentingPartyEquipmentController::DISTRICTS, 'district');
    }

    /** Validator::phone() also accepts landlines; someone on site needs a mobile. */
    private static function checkMobile(string $phone): ?string
    {
        if ($m = Validator::required($phone, 'Mobile number')) {
            return $m;
        }
        return preg_match('/^\+947\d{8}$/', (string) Validator::normalizePhone($phone)) === 1
            ? null
            : 'Enter a Sri Lankan mobile number, e.g. 0771234567.';
    }

    /** @param array<string,string> $errors */
    private static function stopOnErrors(array $errors): void
    {
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }
    }

    private static function handoverDate(string $startDate): string
    {
        return (new DateTimeImmutable($startDate))->modify('-1 day')->format('Y-m-d');
    }

    /** Days charged: the end date itself is not counted. */
    private static function daysBetween(string $start, string $end): int
    {
        return (int) (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days;
    }

    /** Trimmed string input, or '' when missing / not a string. */
    private static function str(array $in, string $key): string
    {
        return is_string($in[$key] ?? null) ? trim($in[$key]) : '';
    }
}
