<?php
/**
 * A customer's wishlist: the hearts on the Browsing and Detailed pages and the
 * Wishlist page itself. Shapes are fixed in docs/rental-api-contract.md, B.5.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/EquipmentModel.php';
require_once __DIR__ . '/../models/WishlistModel.php';

final class WishlistController
{
    /** GET /wishlist */
    public static function index(array $params = []): void
    {
        Response::ok(array_map(
            [self::class, 'present'],
            WishlistModel::allForCustomer((int) Auth::userId())
        ));
    }

    /** GET /wishlist/ids */
    public static function ids(array $params = []): void
    {
        Response::ok(WishlistModel::idsForCustomer((int) Auth::userId()));
    }

    /** POST /wishlist  {equipment_id}. Saving twice is fine: 201 the first time, then 200. */
    public static function store(array $params = []): void
    {
        $id = filter_var(Router::jsonBody()['equipment_id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || !EquipmentModel::isPublic($id)) {
            Response::error('This listing is not available.', 404);
        }
        $isNew = WishlistModel::insert((int) Auth::userId(), $id);
        Response::ok(['equipment_id' => $id, 'saved' => true], $isNew ? 201 : 200);
    }

    /** DELETE /wishlist/{equipmentId}. Removing something that isn't saved is not an error. */
    public static function destroy(array $params = []): void
    {
        $id = filter_var($params['equipmentId'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1) {
            Response::error('Listing not found.', 404);
        }
        WishlistModel::delete((int) Auth::userId(), $id);
        Response::ok(['equipment_id' => $id, 'saved' => false]);
    }

    /**
     * @param array<string,mixed> $row
     * @return array<string,mixed>
     */
    private static function present(array $row): array
    {
        $id       = (int) $row['equipment_id'];
        $isPublic = (bool) $row['is_public'];
        return [
            'equipment_id'   => $id,
            'title'          => $row['title'],
            'type_name'      => $row['type_name'],
            'category_icon'  => $row['category_icon'],
            // The photo endpoint refuses customers once a listing is hidden.
            'photo_url'      => $isPublic && $row['cover_photo_id'] !== null
                ? '/equipment/' . $id . '/photos/' . (int) $row['cover_photo_id']
                : null,
            'daily_rate_lkr' => (float) $row['daily_rate_lkr'],
            'district'       => $row['district'],
            'owner_name'     => $row['business_name'],
            // A listing hidden because its type was switched off is as good as
            // retired to a customer: its detail page answers 404 too.
            'status'         => $isPublic ? $row['status'] : 'retired',
            'saved_at'       => $row['saved_at'],
        ];
    }
}
