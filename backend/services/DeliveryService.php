<?php
/**
 * Changes to a delivery that also tell somebody about it.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/AreaManagerModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/NotificationService.php';

final class DeliveryService
{
    /**
     * Asks the area manager to deliver a rental that has just been paid. The
     * PayHere callback calls it in the transaction that marks the rental paid
     * (docs/payhere-integration.md). Calling it again, or for a self pickup,
     * does nothing.
     *
     * @return int|null the new delivery_id, or null when nothing was added
     */
    public static function createFromRental(int $rentalId): ?int
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Create a delivery in the transaction that marks its rental paid.');
        }
        $deliveryId = DeliveryModel::createFromRental($rentalId);
        if ($deliveryId === null) {
            return null;
        }

        $trip     = (array) DeliveryModel::find($deliveryId);
        $handover = (new DateTimeImmutable((string) $trip['start_date']))->modify('-1 day')->format('j M');
        $what     = $trip['delivery_ref'] . ': ' . $trip['equipment_title'] . ' from ' . $trip['pickup_district']
            . ' to ' . $trip['dropoff_district'] . ', due on ' . $handover . '.';

        $managers = $trip['area_id'] === null ? [] : AreaManagerModel::activeInArea((int) $trip['area_id']);
        foreach ($managers as $managerId) {
            NotificationService::notify(
                $managerId,
                'delivery',
                'New delivery request',
                $what . ' Assign a vehicle and a delivery person.',
                '../Delivery Assignments/index.html'
            );
        }
        if ($managers === []) {
            NotificationService::notifyAdmins(
                'system',
                'Delivery without an area manager',
                $what . ' ' . ($trip['area_id'] === null
                    ? 'No area covers ' . $trip['pickup_district'] . ' yet.'
                    : 'Its area has no active manager.'),
                '../Area Managers/index.html'
            );
        }
        return $deliveryId;
    }
}
