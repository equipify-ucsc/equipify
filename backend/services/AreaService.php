<?php
/**
 * Saves an area together with the districts it covers, and hands it the
 * deliveries that were waiting for an area there. One transaction.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/AreaManagerModel.php';
require_once __DIR__ . '/../models/AreaModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/NotificationService.php';

final class AreaService
{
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
