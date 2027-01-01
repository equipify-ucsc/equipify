<?php
/**
 * The deliveries an area manager dispatches: the trips of their own area, and
 * which vehicle and delivery person makes each one. The vehicles and people are
 * the manager's own (VehicleController, DeliveryPersonnelController).
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/AreaManagerModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/../services/DeliveryService.php';

final class AreaDeliveryController
{
    private const STATUSES = ['pending', 'assigned', 'picked_up', 'in_transit', 'delivered', 'failed', 'cancelled'];

    /**
     * GET /area-manager/deliveries?status=&q=&trip_type=&person=&vehicle=&from=&to=&page=&per_page=
     * The dates are when a trip ended, or is planned for while it has not.
     * "counts" follows every filter but status. "area" is null for a manager
     * without an area, who therefore has no trips.
     */
    public static function index(array $params = []): void
    {
        DeliveryService::alertLate();
        $status  = ListQuery::enum('status', self::STATUSES);
        $filters = [
            'q'         => ListQuery::search(),
            'trip_type' => ListQuery::enum('trip_type', ['outbound', 'return']),
            'person'    => ListQuery::id('person'),
            'vehicle'   => ListQuery::id('vehicle'),
            'from'      => ListQuery::date('from'),
            'to'        => ListQuery::date('to'),
        ];
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage();
        $area    = AreaManagerModel::areaOf((int) Auth::userId());

        $counts = array_fill_keys(self::STATUSES, 0);
        $rows   = [];
        if ($area !== null) {
            $areaId = (int) $area['area_id'];
            $counts = array_merge($counts, DeliveryModel::statusCountsForArea($areaId, $filters));
            $rows   = DeliveryModel::pageForArea($areaId, $status, $filters, $perPage, ($page - 1) * $perPage);
        }
        $all = array_sum($counts);

        $data = ListQuery::envelope(
            array_map([self::class, 'present'], $rows),
            $page,
            $perPage,
            $status === '' ? $all : $counts[$status]
        );
        $data['counts'] = ['all' => $all] + $counts;
        $data['area']   = $area === null ? null : ['area_id' => (int) $area['area_id'], 'name' => $area['name']];
        Response::ok($data);
    }

    /**
     * GET /area-manager/deliveries/{id}/options?scheduled_at=&scheduled_end_at=
     * Every vehicle and person of this manager; 'problem' says why one cannot
     * take the trip in that window, and is null when it can.
     */
    public static function options(array $params = []): void
    {
        $trip   = self::tripOr404($params);
        $errors = [];
        $window = self::readWindow($_GET, $trip, $errors);
        self::stopOnErrors($errors);

        $options = DeliveryService::options((int) Auth::userId(), $window[0], $window[1], (int) $trip['delivery_id']);
        Response::ok([
            'vehicles' => array_values($options['vehicles']),
            'people'   => array_values($options['people']),
        ]);
    }

    /**
     * POST /area-manager/deliveries/{id}/assign
     *   {vehicle_id, delivery_personnel_id, scheduled_at, scheduled_end_at}
     * Plans a trip, or plans it again: until it is picked up, and after it has
     * failed or been cancelled.
     */
    public static function assign(array $params = []): void
    {
        $trip = self::tripOr404($params);
        if (!in_array($trip['status'], DeliveryService::ASSIGNABLE, true)) {
            Response::error(self::tooLate($trip), 409);
        }

        $in      = Router::jsonBody();
        $vehicle = filter_var($in['vehicle_id'] ?? null, FILTER_VALIDATE_INT);
        $person  = filter_var($in['delivery_personnel_id'] ?? null, FILTER_VALIDATE_INT);
        $errors  = [];
        $window  = self::readWindow($in, $trip, $errors);
        if ($vehicle === false || $vehicle < 1) {
            $errors['vehicle_id'] = 'Choose a vehicle.';
        }
        if ($person === false || $person < 1) {
            $errors['delivery_personnel_id'] = 'Choose a delivery person.';
        }
        self::stopOnErrors($errors);

        $deliveryId = (int) $trip['delivery_id'];
        switch (DeliveryService::assign($deliveryId, (int) Auth::userId(), [
            'vehicle_id'            => $vehicle,
            'delivery_personnel_id' => $person,
            'scheduled_at'          => $window[0],
            'scheduled_end_at'      => $window[1],
        ])) {
            case DeliveryService::VEHICLE_TAKEN:
                Response::error('That vehicle is not free at that time. Choose another one.', 409, [
                    'vehicle_id' => 'Not free at that time.',
                ]);
                // no break: Response::error() ends the request
            case DeliveryService::PERSON_TAKEN:
                Response::error('That delivery person is not free at that time. Choose somebody else.', 409, [
                    'delivery_personnel_id' => 'Not free at that time.',
                ]);
                // no break
            case DeliveryService::MOVED_ON:
                Response::error(self::tooLate((array) DeliveryModel::find($deliveryId)), 409);
        }
        Response::ok(self::present((array) DeliveryModel::find($deliveryId)));
    }

    /** POST /area-manager/deliveries/{id}/cancel  {reason} */
    public static function cancel(array $params = []): void
    {
        $trip = self::tripOr404($params);
        if (!DeliveryService::canCancel($trip)) {
            Response::error(self::tooLate($trip), 409);
        }
        $in     = Router::jsonBody();
        $reason = is_string($in['reason'] ?? null) ? trim($in['reason']) : '';
        if ($m = Validator::required($reason, 'Reason') ?? Validator::maxLength($reason, 255, 'Reason')) {
            self::stopOnErrors(['reason' => $m]);
        }

        $deliveryId = (int) $trip['delivery_id'];
        $result     = DeliveryService::cancel($deliveryId, (int) Auth::userId(), $reason);
        $now        = (array) DeliveryModel::find($deliveryId);
        if ($result !== DeliveryService::DONE) {
            Response::error(self::tooLate($now), 409);
        }
        Response::ok(self::present($now));
    }

    // ------------------------------------------------------------- helpers

    /**
     * The trip for the {id} path segment, or a 404 unless this manager's area
     * dispatches it.
     *
     * @return array<string,mixed>
     */
    private static function tripOr404(array $params): array
    {
        $id   = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $area = AreaManagerModel::areaOf((int) Auth::userId());
        $trip = ($id === false || $id < 1 || $area === null)
            ? null
            : DeliveryModel::findForArea($id, (int) $area['area_id']);
        if ($trip === null) {
            Response::error('Delivery not found.', 404);
        }
        return $trip;
    }

    /**
     * Reads scheduled_at and scheduled_end_at ('YYYY-MM-DD HH:MM'). Adds messages
     * to $errors; the values are only usable when it stays empty.
     *
     * @param array<string,mixed>  $in
     * @param array<string,mixed>  $trip
     * @param array<string,string> $errors
     * @return array{0:string,1:string} as the DATETIME columns store them
     */
    private static function readWindow(array $in, array $trip, array &$errors): array
    {
        $from = self::dateTime($in['scheduled_at'] ?? null);
        $to   = self::dateTime($in['scheduled_end_at'] ?? null);
        if ($from === null) {
            $errors['scheduled_at'] = 'Choose the date and the start time.';
        }
        if ($to === null) {
            $errors['scheduled_end_at'] = 'Choose the end time.';
        }
        if ($from === null || $to === null) {
            return ['', ''];
        }

        // Until the day before the start, the units may still be with somebody
        // else (docs/availability-rules.md). And until the end date, the customer
        // is paying for them.
        $due      = DeliveryService::dueDate($trip);
        $isReturn = DeliveryService::isReturn($trip);
        if ($from->format('Y-m-d') < $due) {
            $errors['scheduled_at'] = ($isReturn ? 'The customer has rented it until ' : 'The equipment is only reserved from ')
                . self::day($due) . '.';
        } elseif (!$isReturn && $to->format('Y-m-d') > $trip['end_date']) {
            $errors['scheduled_end_at'] = 'The rental ends on ' . self::day((string) $trip['end_date']) . '.';
        } elseif ($to <= $from) {
            $errors['scheduled_end_at'] = 'The end time must be after the start time.';
        } elseif ($to <= new DateTimeImmutable()) {
            $errors['scheduled_end_at'] = 'That time has already passed.';
        }
        return [$from->format('Y-m-d H:i:s'), $to->format('Y-m-d H:i:s')];
    }

    /** @param mixed $value */
    private static function dateTime($value): ?DateTimeImmutable
    {
        $time = is_string($value) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i', $value) : false;
        return $time !== false && $time->format('Y-m-d H:i') === $value ? $time : null;
    }

    private static function day(string $date): string
    {
        return (new DateTimeImmutable($date))->format('j M Y');
    }

    /** Why the trip can no longer be planned or cancelled. @param array<string,mixed> $trip */
    private static function tooLate(array $trip): string
    {
        switch ($trip['status']) {
            case 'delivered':
                return 'This delivery is already completed.';
            case 'cancelled':
                return 'This delivery is already cancelled.';
            case 'failed':
                return 'The equipment is already collected from the customer, so this trip has to be planned again.';
        }
        return 'This delivery is already on its way. The delivery person has to report it as failed first.';
    }

    /** @param array<string,string> $errors */
    private static function stopOnErrors(array $errors): void
    {
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }
    }

    /**
     * @param array<string,mixed> $row a DeliveryModel row
     * @return array<string,mixed>
     */
    private static function present(array $row): array
    {
        return [
            'delivery_id'      => (int) $row['delivery_id'],
            'delivery_ref'     => $row['delivery_ref'],
            'rental_ref'       => $row['rental_ref'],
            'trip_type'        => $row['trip_type'],
            'status'           => $row['status'],
            'equipment'        => $row['equipment_title'],
            'units'            => (int) $row['units'],
            'customer_name'    => $row['customer_name'],
            'pickup_name'      => DeliveryService::isReturn($row) ? $row['customer_name'] : $row['owner_name'],
            'dropoff_name'     => DeliveryService::isReturn($row) ? $row['owner_name'] : $row['customer_name'],
            'pickup_address'   => $row['pickup_address'],
            'pickup_district'  => $row['pickup_district'],
            'dropoff_address'  => $row['dropoff_address'],
            'dropoff_district' => $row['dropoff_district'],
            'contact_name'     => $row['contact_name'],
            'contact_phone'    => $row['contact_phone'],
            'due_date'         => DeliveryService::dueDate($row),
            'scheduled_at'     => $row['scheduled_at'],
            'scheduled_end_at' => $row['scheduled_end_at'],
            'is_late'          => DeliveryService::isLate($row),
            'failure_reason'   => $row['failure_reason'],
            'cancel_reason'    => $row['cancel_reason'],
            'delivered_at'     => $row['delivered_at'],
            'failed_at'        => $row['failed_at'],
            'cancelled_at'     => $row['cancelled_at'],
            'vehicle'          => $row['vehicle_id'] === null ? null : [
                'vehicle_id'   => (int) $row['vehicle_id'],
                'plate_number' => $row['vehicle_plate_number'],
            ],
            'delivery_person'  => $row['delivery_personnel_id'] === null ? null : [
                'user_id' => (int) $row['delivery_personnel_id'],
                'name'    => $row['delivery_person_name'],
            ],
            'actions'          => [
                'can_assign' => in_array($row['status'], DeliveryService::ASSIGNABLE, true),
                'can_cancel' => DeliveryService::canCancel($row),
            ],
            'created_at'       => $row['created_at'],
        ];
    }
}
