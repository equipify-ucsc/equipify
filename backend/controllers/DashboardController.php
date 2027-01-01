<?php
/**
 * The admin's platform dashboard and the area manager's. Both answer with how
 * things are now, and with what happened over the chosen period.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/AreaManagerModel.php';
require_once __DIR__ . '/../models/DashboardModel.php';
require_once __DIR__ . '/../models/DeliveryPersonnelModel.php';
require_once __DIR__ . '/../models/MaintenanceTechModel.php';
require_once __DIR__ . '/../models/VehicleModel.php';
require_once __DIR__ . '/../services/DeliveryService.php';
require_once __DIR__ . '/../services/RentalService.php';

final class DashboardController
{
    private const PERIODS        = ['7d', '30d', '12m'];
    private const DEFAULT_PERIOD = '30d';
    private const ACTIVITY_ROWS  = 8;

    /** In the order of their lives (docs/rental-api-contract.md). */
    private const RENTAL_STATUSES = [
        'requested', 'accepted', 'agreement_signed', 'paid', 'active', 'overdue', 'returned', 'closed',
        'rejected', 'cancelled', 'expired',
    ];
    private const ROLES = [
        'customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel', 'area_manager', 'admin',
    ];

    /** GET /admin/dashboard?period=7d|30d|12m */
    public static function admin(array $params = []): void
    {
        RentalService::expireOverdueDeadlines();
        $period  = self::period();
        $users   = array_merge(array_fill_keys(self::ROLES, 0), DashboardModel::usersByRole());
        $rentals = array_merge(array_fill_keys(self::RENTAL_STATUSES, 0), DashboardModel::rentalsByStatus());

        Response::ok([
            'users'             => ['total' => array_sum($users), 'by_role' => $users],
            'rentals'           => [
                'on_rent'           => $rentals['active'] + $rentals['overdue'],
                'awaiting_handover' => $rentals['paid'],
                'by_status'         => $rentals,
            ],
            'pending_documents' => DashboardModel::pendingDocuments(),
            'complaints'        => DashboardModel::openComplaints(),
            'activity'          => DashboardModel::recentActivity(self::ACTIVITY_ROWS),
            'period'            => $period['key'],
            'money'             => DashboardModel::money($period['from']),
            'trends'            => array_map(
                static fn (string $what): array => self::fill($period, DashboardModel::series($what, $period['from'], $period['by_day'])),
                ['income' => 'income', 'rentals' => 'rentals', 'users' => 'users', 'complaints' => 'complaints']
            ),
        ]);
    }

    /**
     * GET /area-manager/dashboard?period=7d|30d|12m
     * "area" is null for a manager without an area, who has no trips but may have staff.
     */
    public static function area(array $params = []): void
    {
        DeliveryService::alertLate();
        $managerId = (int) Auth::userId();
        $area      = AreaManagerModel::areaOf($managerId);
        $areaId    = $area === null ? 0 : (int) $area['area_id']; // no area has id 0
        $period    = self::period();
        $trips     = DashboardModel::areaTrips($areaId);

        Response::ok([
            'area'        => $area === null ? null : $area['name'],
            'deliveries'  => array_diff_key($trips, ['people_out' => 0]),
            'people'      => self::availability(DeliveryPersonnelModel::allForManager($managerId)) + ['out' => $trips['people_out']],
            'technicians' => self::availability(MaintenanceTechModel::allForManager($managerId)),
            'vehicles'    => self::fleet(VehicleModel::allForManager($managerId)),
            'period'      => $period['key'],
            'delivered'   => self::fill($period, DashboardModel::areaDelivered($areaId, $period['from'], $period['by_day'])),
        ]);
    }

    // ------------------------------------------------------------- helpers

    /** @return array{key:string,from:string,by_day:bool} today included; 12m starts on the 1st of a month */
    private static function period(): array
    {
        $key   = ListQuery::enum('period', self::PERIODS) ?: self::DEFAULT_PERIOD;
        $today = new DateTimeImmutable('today');
        switch ($key) {
            case '7d':
                $from = $today->modify('-6 days');
                break;
            case '30d':
                $from = $today->modify('-29 days');
                break;
            default:
                $from = $today->modify('first day of this month')->modify('-11 months');
        }
        return ['key' => $key, 'from' => $from->format('Y-m-d'), 'by_day' => $key !== '12m'];
    }

    /**
     * One point for every day or month of the period, also where nothing happened.
     *
     * @param array{key:string,from:string,by_day:bool} $period
     * @param array<string,float>                       $totals
     * @return array<int,array{date:string,value:float}>
     */
    private static function fill(array $period, array $totals): array
    {
        $format = $period['by_day'] ? 'Y-m-d' : 'Y-m';
        $last   = (new DateTimeImmutable('today'))->format($format);
        $points = [];
        $at     = new DateTimeImmutable($period['from']);
        do {
            $bucket   = $at->format($format);
            $points[] = ['date' => $bucket, 'value' => $totals[$bucket] ?? 0.0];
            $at       = $at->modify($period['by_day'] ? '+1 day' : '+1 month');
        } while ($bucket !== $last);
        return $points;
    }

    /**
     * @param array<int,array<string,mixed>> $staff
     * @return array{available:int,total:int} an account that is not active cannot be given work
     */
    private static function availability(array $staff): array
    {
        return [
            'available' => count(array_filter($staff, static fn (array $one): bool =>
                $one['account_status'] === 'active' && $one['availability_status'] === 'available')),
            'total'     => count($staff),
        ];
    }

    /** @param array<int,array<string,mixed>> $vehicles @return array<string,int> retired ones are not counted */
    private static function fleet(array $vehicles): array
    {
        $fleet    = array_filter($vehicles, static fn (array $v): bool => $v['retired_at'] === null);
        $statuses = array_count_values(array_column($fleet, 'status'));
        return [
            'available'   => $statuses['available'] ?? 0,
            'in_use'      => $statuses['in_use'] ?? 0,
            'maintenance' => $statuses['maintenance'] ?? 0,
            'total'       => count($fleet),
        ];
    }
}
