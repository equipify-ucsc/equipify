<?php
/**
 * The deliveries an area manager dispatches: the trips of their own area.
 * Assigning a vehicle and a person joins it in Week 4.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/AreaManagerModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';

final class AreaDeliveryController
{
    private const STATUSES = ['pending', 'assigned', 'picked_up', 'in_transit', 'delivered', 'failed', 'cancelled'];

    /**
     * GET /area-manager/deliveries?status=&page=&per_page=
     * "area" is null for a manager without an area, who therefore has no trips.
     */
    public static function index(array $params = []): void
    {
        $status  = ListQuery::enum('status', self::STATUSES);
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage();
        $area    = AreaManagerModel::areaOf((int) Auth::userId());

        $counts = array_fill_keys(self::STATUSES, 0);
        $rows   = [];
        if ($area !== null) {
            $areaId = (int) $area['area_id'];
            $counts = array_merge($counts, DeliveryModel::statusCountsForArea($areaId));
            $rows   = DeliveryModel::pageForArea($areaId, $status, $perPage, ($page - 1) * $perPage);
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
     * @param array<string,mixed> $row a DeliveryModel row
     * @return array<string,mixed>
     */
    private static function present(array $row): array
    {
        // Out on the day before the rental starts, back on the day it ends.
        $due = $row['trip_type'] === 'outbound'
            ? (new DateTimeImmutable((string) $row['start_date']))->modify('-1 day')->format('Y-m-d')
            : $row['end_date'];

        return [
            'delivery_id'      => (int) $row['delivery_id'],
            'delivery_ref'     => $row['delivery_ref'],
            'rental_ref'       => $row['rental_ref'],
            'trip_type'        => $row['trip_type'],
            'status'           => $row['status'],
            'equipment'        => $row['equipment_title'],
            'units'            => (int) $row['units'],
            'owner_name'       => $row['owner_name'],
            'customer_name'    => $row['customer_name'],
            'pickup_address'   => $row['pickup_address'],
            'pickup_district'  => $row['pickup_district'],
            'dropoff_address'  => $row['dropoff_address'],
            'dropoff_district' => $row['dropoff_district'],
            'contact_name'     => $row['contact_name'],
            'contact_phone'    => $row['contact_phone'],
            'due_date'         => $due,
            'scheduled_at'     => $row['scheduled_at'],
            'scheduled_end_at' => $row['scheduled_end_at'],
            'vehicle'          => $row['vehicle_id'] === null ? null : [
                'vehicle_id'   => (int) $row['vehicle_id'],
                'plate_number' => $row['vehicle_plate_number'],
            ],
            'delivery_person'  => $row['delivery_personnel_id'] === null ? null : [
                'user_id' => (int) $row['delivery_personnel_id'],
                'name'    => $row['delivery_person_name'],
            ],
            'created_at'       => $row['created_at'],
        ];
    }
}
