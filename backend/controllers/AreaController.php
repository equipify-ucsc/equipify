<?php
/**
 * Admin: the operational areas, the districts each one covers, and which area
 * a manager runs. Areas are deactivated, never deleted, because staff and
 * deliveries point at them.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/AreaManagerModel.php';
require_once __DIR__ . '/../models/AreaModel.php';
require_once __DIR__ . '/../services/AreaService.php';
require_once __DIR__ . '/RentingPartyEquipmentController.php';

final class AreaController
{
    /** GET /admin/areas */
    public static function index(array $params = []): void
    {
        Response::ok(array_map([self::class, 'present'], AreaModel::all()));
    }

    /** POST /admin/areas  {name, description, districts: []} */
    public static function store(array $params = []): void
    {
        self::save(null);
    }

    /** PUT /admin/areas/{id}  {name, description, districts: [], is_active} */
    public static function update(array $params = []): void
    {
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id === false || $id < 1 || AreaModel::find($id) === null) {
            Response::error('Area not found.', 404);
        }
        self::save($id);
    }

    /** PUT /admin/area-managers/{id}/area  {area_id: 3 | null} */
    public static function assignManager(array $params = []): void
    {
        $managerId = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        if ($managerId === false || $managerId < 1 || !AreaManagerModel::exists($managerId)) {
            Response::error('Area manager not found.', 404);
        }

        $areaId = Router::jsonBody()['area_id'] ?? null;
        if ($areaId !== null) {
            $areaId = filter_var($areaId, FILTER_VALIDATE_INT);
            $area   = $areaId === false ? null : AreaModel::find($areaId);
            if ($area === null || !(bool) $area['is_active']) {
                Response::error('Please fix the highlighted fields.', 422, ['area_id' => 'Select an active area.']);
            }
        }
        AreaService::assignManager($managerId, $areaId);
        Response::ok(['user_id' => $managerId, 'area_id' => $areaId]);
    }

    // ------------------------------------------------------------- helpers

    private static function save(?int $areaId): void
    {
        $in          = Router::jsonBody();
        $name        = is_string($in['name'] ?? null) ? trim($in['name']) : '';
        $description = is_string($in['description'] ?? null) ? trim($in['description']) : '';
        $isActive    = $areaId === null || ($in['is_active'] ?? true) === true;
        $districts   = is_array($in['districts'] ?? null) ? array_values(array_unique($in['districts'], SORT_REGULAR)) : [];

        $errors = array_filter([
            'name'        => Validator::required($name, 'Area name') ?? Validator::maxLength($name, 100, 'Area name'),
            'description' => Validator::maxLength($description, 500, 'Description'),
        ]);
        if ($errors === [] && AreaModel::nameTaken($name, $areaId ?? 0)) {
            $errors['name'] = 'Another area already has this name.';
        }
        if ($isActive) {
            $taken = AreaModel::districtsOfOthers($areaId ?? 0);
            foreach ($districts as $district) {
                if ($m = Validator::oneOf($district, RentingPartyEquipmentController::DISTRICTS, 'district')) {
                    $errors['districts'] = $m;
                } elseif (isset($taken[$district])) {
                    $errors['districts'] = $district . ' already belongs to ' . $taken[$district] . '.';
                }
            }
        }
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        try {
            $id = AreaService::save($areaId, $name, $description === '' ? null : $description, $districts, $isActive);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                Response::error('Another admin has just used that name or district. Refresh and try again.', 409);
            }
            throw $e;
        }

        foreach (AreaModel::all() as $area) {
            if ((int) $area['area_id'] === $id) {
                Response::ok(self::present($area), $areaId === null ? 201 : 200);
            }
        }
    }

    /**
     * @param array<string,mixed> $area
     * @return array<string,mixed>
     */
    private static function present(array $area): array
    {
        return [
            'area_id'     => (int) $area['area_id'],
            'name'        => $area['name'],
            'description' => $area['description'],
            'is_active'   => (bool) $area['is_active'],
            'districts'   => $area['districts'],
        ];
    }
}
