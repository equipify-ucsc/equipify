<?php
/**
 * The trips assigned to the signed-in delivery person, their history, and moving
 * a trip on. The area manager's side is AreaDeliveryController.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/../services/DeliveryService.php';
require_once __DIR__ . '/../services/HandoverService.php';

final class DeliveryController
{
    /** The ones a delivery person sets. */
    private const SETTABLE = ['picked_up', 'in_transit', 'delivered', 'failed'];

    /** GET /delivery-personnel/deliveries?status=&q=&trip_type=&sort=&page=&per_page=, the trips still to make */
    public static function index(array $params = []): void
    {
        DeliveryService::alertLate();
        self::listTrips(DeliveryModel::ACTIVE, 'scheduled_asc', '', '');
    }

    /** GET /delivery-personnel/deliveries/history, the same plus &from=&to=, for the trips that are over */
    public static function history(array $params = []): void
    {
        self::listTrips(DeliveryModel::FINISHED, 'ended_desc', ListQuery::date('from'), ListQuery::date('to'));
    }

    /** @param string[] $statuses */
    private static function listTrips(array $statuses, string $defaultSort, string $from, string $to): void
    {
        $userId  = (int) Auth::userId();
        $status  = ListQuery::enum('status', $statuses);
        $sort    = ListQuery::enum('sort', array_keys(DeliveryModel::PERSON_SORTS)) ?: $defaultSort;
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage(8);
        $filters = [
            'q'         => ListQuery::search(),
            'trip_type' => ListQuery::enum('trip_type', ['outbound', 'return']),
            'from'      => $from,
            'to'        => $to,
        ];

        $counts = array_merge(
            array_fill_keys($statuses, 0),
            DeliveryModel::statusCountsForPerson($userId, $statuses, $filters)
        );
        $all    = array_sum($counts);
        $rows   = DeliveryModel::pageForPerson(
            $userId,
            $status === '' ? $statuses : [$status],
            $filters,
            $sort,
            $perPage,
            ($page - 1) * $perPage
        );

        $data = ListQuery::envelope(
            array_map([self::class, 'present'], $rows),
            $page,
            $perPage,
            $status === '' ? $all : $counts[$status]
        );
        $data['counts'] = ['all' => $all] + $counts;
        Response::ok($data);
    }

    /**
     * POST /delivery-personnel/deliveries/{id}/status
     *   {status: picked_up | in_transit | delivered, code?}
     *   {status: failed, reason}
     * The code is the customer's: their handover code to complete a delivery,
     * their return code to collect the equipment (DeliveryService::needsCode()).
     */
    public static function updateStatus(array $params = []): void
    {
        $userId = (int) Auth::userId();
        $id     = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $trip   = ($id === false || $id < 1) ? null : DeliveryModel::findForPerson($id, $userId);
        if ($trip === null) {
            Response::error('Delivery not found.', 404);
        }

        $in     = Router::jsonBody();
        $status = is_string($in['status'] ?? null) ? $in['status'] : '';
        $code   = is_string($in['code'] ?? null) ? (string) preg_replace('/\s+/', '', $in['code']) : '';
        $reason = is_string($in['reason'] ?? null) ? trim($in['reason']) : '';

        $needsCode = DeliveryService::needsCode($trip, $status);
        $errors    = array_filter([
            'status' => Validator::oneOf($status, self::SETTABLE, 'status'),
            'code'   => $needsCode && preg_match('/\A\d{6}\z/', $code) !== 1
                ? 'Enter the 6-digit code the customer gives you.'
                : null,
            'reason' => $status === 'failed'
                ? (Validator::required($reason, 'Reason') ?? Validator::maxLength($reason, 255, 'Reason'))
                : null,
        ]);
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        switch (DeliveryService::advance($id, $userId, $status, $needsCode ? $code : $reason)) {
            case DeliveryService::MOVED_ON:
                Response::error('This delivery has changed. Refresh to see the latest.', 409);
                // no break: Response::error() ends the request
            case DeliveryService::NOT_INSPECTED:
                Response::error(
                    'The renting party has not recorded the condition check yet. Ask them to do it before you load the equipment.',
                    409
                );
                // no break
            case HandoverService::CODE_WRONG:
                self::codeError('That code is not right. Ask the customer to read it out again.');
                // no break
            case HandoverService::CODE_LOCKED:
                self::codeError('Too many wrong codes. Ask the customer to get a new code from their Rental History.');
                // no break
            case HandoverService::CODE_NONE:
                self::codeError(DeliveryService::isReturn($trip)
                    ? 'The customer has no working code any more. Ask them to get a new one from their Rental History.'
                    : 'The customer has no working code yet. Ask them to open the rental in their Rental History and confirm the condition check or get a new code.');
        }
        Response::ok(self::present((array) DeliveryModel::findForPerson($id, $userId)));
    }

    // ------------------------------------------------------------- helpers

    private static function codeError(string $message): void
    {
        Response::error($message, 409, ['code' => $message]);
    }

    /**
     * @param array<string,mixed> $row a DeliveryModel row
     * @return array<string,mixed>
     */
    private static function present(array $row): array
    {
        $status   = (string) $row['status'];
        $isReturn = DeliveryService::isReturn($row);
        $next     = DeliveryService::NEXT[$status] ?? null;
        $owner    = [
            'name'    => $row['owner_name'],
            'contact' => null,
            'phone'   => $row['owner_phone'],
            'notes'   => null,
        ];
        $customer = [
            'name'    => $row['customer_name'],
            'contact' => $row['contact_name'],
            'phone'   => $row['contact_phone'],
            'notes'   => $row['site_notes'],
        ];
        return [
            'delivery_id'      => (int) $row['delivery_id'],
            'delivery_ref'     => $row['delivery_ref'],
            'rental_ref'       => $row['rental_ref'],
            'trip_type'        => $row['trip_type'],
            'status'           => $status,
            'is_late'          => DeliveryService::isLate($row),
            'equipment'        => $row['equipment_title'],
            'category_icon'    => $row['category_icon'],
            'units'            => (int) $row['units'],
            'scheduled_at'     => $row['scheduled_at'],
            'scheduled_end_at' => $row['scheduled_end_at'],
            'vehicle'          => [
                'plate_number' => $row['vehicle_plate_number'],
                'vehicle_type' => $row['vehicle_type'],
            ],
            'pickup'           => ($isReturn ? $customer : $owner) + [
                'address'  => $row['pickup_address'],
                'district' => $row['pickup_district'],
            ],
            'dropoff'          => ($isReturn ? $owner : $customer) + [
                'address'  => $row['dropoff_address'],
                'district' => $row['dropoff_district'],
            ],
            'failure_reason'   => $row['failure_reason'],
            'cancel_reason'    => $row['cancel_reason'],
            // When it got to each step; null for a step it never reached.
            'picked_up_at'     => $row['picked_up_at'],
            'in_transit_at'    => $row['in_transit_at'],
            'delivered_at'     => $row['delivered_at'],
            'failed_at'        => $row['failed_at'],
            'cancelled_at'     => $row['cancelled_at'],
            // Who this person can rate for it, as in the rental object.
            'reviews'          => $status !== 'delivered' ? [] : [[
                'context' => 'delivery',
                'item_id' => (int) $row['delivery_id'],
                'role'    => 'customer',
                'name'    => $row['customer_name'],
                'rating'  => $row['person_gave'] === null ? null : (int) $row['person_gave'],
            ]],
            'actions'          => [
                'next'       => $next,
                'needs_code' => $next !== null && DeliveryService::needsCode($row, $next),
                'can_fail'   => in_array($status, DeliveryModel::ACTIVE, true),
            ],
        ];
    }
}
