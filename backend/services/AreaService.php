<?php
/**
 * Changes to an area that reach further than its own row, each in one
 * transaction:
 *
 *   save()           the area with the districts it covers, which also hands it
 *                    the deliveries that were waiting for an area there
 *   assignManager()  who runs it, which also places the staff and vehicles that
 *                    manager added while they had no area
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/AreaManagerModel.php';
require_once __DIR__ . '/../models/AreaModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/../models/DeliveryPersonnelModel.php';
require_once __DIR__ . '/../models/MaintenanceTechModel.php';
require_once __DIR__ . '/../models/VehicleModel.php';
require_once __DIR__ . '/NotificationService.php';

final class AreaService
{
    /**
     * Staff and vehicles that are already in an area stay there, for the managers
     * who still run it or come after.
     *
     * @param int|null $areaId null = no area
     */
    public static function assignManager(int $managerId, ?int $areaId): void
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            AreaManagerModel::setArea($managerId, $areaId);
            if ($areaId !== null) {
                DeliveryPersonnelModel::placeInArea($managerId, $areaId);
                MaintenanceTechModel::placeInArea($managerId, $areaId);
                VehicleModel::placeInArea($managerId, $areaId);
            }
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param int|null $areaId    null = a new area
     * @param string[] $districts ignored when $isActive is false
     * @return int its area_id
     * @throws PDOException SQLSTATE 23000 when somebody took the name or a
     *         district in the meantime
     */
    public static function save(?int $areaId, string $name, ?string $description, array $districts, bool $isActive): int
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            if ($areaId === null) {
                $areaId = AreaModel::insert($name, $description);
            } else {
                AreaModel::update($areaId, $name, $description, $isActive);
            }
            AreaModel::setDistricts($areaId, $isActive ? $districts : []);

            $waiting = DeliveryModel::routeWaiting($areaId);
            if ($waiting > 0) {
                foreach (AreaManagerModel::activeInArea($areaId) as $managerId) {
                    NotificationService::notify(
                        $managerId,
                        'delivery',
                        'Delivery requests waiting',
                        $waiting . ($waiting === 1 ? ' delivery request is' : ' delivery requests are')
                            . ' now yours: ' . $name . ' covers the pickup district.',
                        '../Delivery Assignments/index.html'
                    );
                }
            }
            $db->commit();
            return $areaId;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
