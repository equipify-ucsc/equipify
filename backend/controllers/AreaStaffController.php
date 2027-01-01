<?php
/**
 * One member of an area manager's staff, a delivery person or a technician:
 * their profile, and whether they can be given work. The lists and the
 * registration forms are in DeliveryPersonnelController and
 * MaintenanceTechController.
 */

declare(strict_types=1);

require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/../models/DeliveryPersonnelModel.php';
require_once __DIR__ . '/../models/MaintenanceTechModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../services/DeliveryService.php';

final class AreaStaffController
{
    /** What a manager can set. 'busy' follows from work, so nobody picks it. */
    private const AVAILABILITY = ['available', 'unavailable'];

    /** How many finished trips the profile shows. */
    private const RECENT_TRIPS = 5;

    /** DeliveryModel's filters for "all of them". */
    private const NO_FILTERS = ['q' => '', 'trip_type' => '', 'from' => '', 'to' => ''];

    /** GET /area-manager/staff/{id} */
    public static function show(array $params = []): void
    {
        Response::ok(self::present(self::findOr404($params)));
    }

    /** GET /area-manager/staff/{id}/photo */
    public static function photo(array $params = []): void
    {
        Upload::sendImage(self::findOr404($params)['profile_photo_url']);
    }

    /** PUT /area-manager/staff/{id}/availability  {availability_status: available | unavailable} */
    public static function updateAvailability(array $params = []): void
    {
        $person = self::findOr404($params);
        $status = Router::jsonBody()['availability_status'] ?? null;
        if ($m = Validator::oneOf($status, self::AVAILABILITY, 'availability')) {
            Response::error('Please fix the highlighted fields.', 422, ['availability_status' => $m]);
        }

        $userId = (int) $person['user_id'];
        if ($person['role'] === 'maintenance_tech') {
            MaintenanceTechModel::setAvailability($userId, $status);
        } elseif (DeliveryService::setAvailability($userId, $status) === DeliveryService::HAS_TRIPS) {
            Response::error($person['full_name'] . ' still has deliveries to make. Give them to somebody else first.', 409);
        }
        Response::ok(self::present(self::findOr404($params)));
    }

    // ------------------------------------------------------------- helpers

    /**
     * The account and the staff details of the {id} path segment, or a 404 unless
     * they are this manager's staff.
     *
     * @return array<string,mixed>
     */
    private static function findOr404(array $params): array
    {
        $id      = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $account = ($id === false || $id < 1) ? null : UserModel::findAccount($id);
        $details = null;
        if ($account !== null && $account['role'] === 'delivery_personnel') {
            $details = DeliveryPersonnelModel::findForManager($id, (int) Auth::userId());
        } elseif ($account !== null && $account['role'] === 'maintenance_tech') {
            $details = MaintenanceTechModel::findForManager($id, (int) Auth::userId());
        }
        if ($details === null) {
            Response::error('Staff member not found.', 404);
        }
        return $account + $details;
    }

    /** @param array<string,mixed> $row from findOr404() @return array<string,mixed> */
    private static function present(array $row): array
    {
        $userId = (int) $row['user_id'];
        $photo  = (string) $row['profile_photo_url'];
        $staff  = [
            'user_id'             => $userId,
            'role'                => $row['role'],
            'full_name'           => $row['full_name'],
            'email'               => $row['email'],
            'phone'               => $row['phone'],
            'district'            => $row['district'],
            // The version is the random file name, so a new photo gets a new URL.
            'photo_url'           => $photo === ''
                ? null
                : '/area-manager/staff/' . $userId . '/photo?v=' . rawurlencode((string) pathinfo($photo, PATHINFO_FILENAME)),
            'account_status'      => $row['account_status'],
            'availability_status' => $row['availability_status'],
            'area_name'           => $row['area_name'],
            'registered_by'       => $row['registered_by_name'],
            'registered_at'       => $row['created_at'],
            'bio'                 => $row['bio'],
            'years_experience'    => $row['years_experience'] === null ? null : (int) $row['years_experience'],
        ];
        if ($row['role'] === 'maintenance_tech') {
            return $staff + ['categories' => MaintenanceTechModel::categoryNames($userId)];
        }

        $finished = DeliveryModel::statusCountsForPerson($userId, DeliveryModel::FINISHED, self::NO_FILTERS);
        return $staff + [
            'driving_license_no' => $row['driving_license_no'],
            'license_class'      => $row['license_class'],
            'license_expiry'     => $row['license_expiry'],
            'license_expired'    => $row['license_expiry'] < date('Y-m-d'),
            'vehicle_type'       => $row['vehicle_type'],
            'avg_rating'         => (float) $row['avg_rating'],
            'rating_count'       => (int) $row['rating_count'],
            'trip_counts'        => $finished + array_fill_keys(DeliveryModel::FINISHED, 0),
            'current_trips'      => self::trips($userId, DeliveryModel::ACTIVE, 'scheduled_asc', ListQuery::MAX_PER_PAGE),
            'recent_trips'       => self::trips($userId, DeliveryModel::FINISHED, 'ended_desc', self::RECENT_TRIPS),
        ];
    }

    /** @param string[] $statuses @return array<int,array<string,mixed>> */
    private static function trips(int $userId, array $statuses, string $sort, int $limit): array
    {
        return array_map(static fn (array $trip): array => [
            'delivery_ref'     => $trip['delivery_ref'],
            'trip_type'        => $trip['trip_type'],
            'status'           => $trip['status'],
            'equipment'        => $trip['equipment_title'],
            'pickup_district'  => $trip['pickup_district'],
            'dropoff_district' => $trip['dropoff_district'],
            'scheduled_at'     => $trip['scheduled_at'],
            'vehicle'          => $trip['vehicle_plate_number'],
        ], DeliveryModel::pageForPerson($userId, $statuses, self::NO_FILTERS, $sort, $limit, 0));
    }
}
