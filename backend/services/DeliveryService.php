<?php
/**
 * Every change to a delivery. Each one runs in a transaction that also writes
 * the delivery_status_log row and tells whoever needs to know.
 *
 *   createFromRental()  -> pending, when a rental is paid
 *   requestReturn()     -> pending, when a customer has the equipment collected
 *   callOffReturn()     pending / assigned / failed -> cancelled, when they
 *                       return it themselves after all
 *   assign()            pending / failed / cancelled -> assigned, or assigned to
 *                       somebody else (area manager)
 *   cancel()            pending / assigned / failed -> cancelled (area manager)
 *   advance()           assigned -> picked_up -> in_transit -> delivered, or
 *                       failed from any of the first three (delivery person)
 *
 * The customer's code is entered where the customer is: at the end of an outbound
 * trip (the handover code), at the start of a return trip (the return code).
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/AreaManagerModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/../models/DeliveryPersonnelModel.php';
require_once __DIR__ . '/../models/InspectionModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../models/VehicleModel.php';
require_once __DIR__ . '/HandoverService.php';
require_once __DIR__ . '/NotificationService.php';

final class DeliveryService
{
    /** Results of assign(), cancel(), advance() and setAvailability(). advance() can also return a HandoverService::CODE_ one. */
    public const DONE          = 'done';
    public const MOVED_ON      = 'moved_on';
    public const VEHICLE_TAKEN = 'vehicle_taken';
    public const PERSON_TAKEN  = 'person_taken';
    public const NOT_INSPECTED = 'not_inspected';
    public const HAS_TRIPS     = 'has_trips';

    /** Statuses an area manager can plan a trip from. */
    public const ASSIGNABLE = ['pending', 'assigned', 'failed', 'cancelled'];

    /** Statuses an area manager can call a trip off in: not once it is loaded. */
    public const CANCELLABLE = ['pending', 'assigned', 'failed'];

    /** What the delivery person does next, by status. */
    public const NEXT = [
        'assigned'   => 'picked_up',
        'picked_up'  => 'in_transit',
        'in_transit' => 'delivered',
    ];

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

        self::tellDispatchers((array) DeliveryModel::find($deliveryId));
        return $deliveryId;
    }

    /**
     * Asks the area manager to collect the equipment from the customer and take it
     * back. ReturnService calls it in the transaction that stores the choice, with
     * the rental locked and any earlier return trip cancelled.
     */
    public static function requestReturn(int $rentalId, int $customerId, string $address, string $district): void
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Request a return trip in the transaction that stores the customer\'s choice.');
        }
        $trip = DeliveryModel::findReturn($rentalId);
        if ($trip === null) {
            $deliveryId = DeliveryModel::createReturn($rentalId, $address, $district, $customerId);
        } else {
            $deliveryId = (int) $trip['delivery_id'];
            DeliveryModel::reopenReturn($deliveryId, $address, $district);
            DeliveryModel::logStatus($deliveryId, (string) $trip['status'], 'pending', $customerId, 'Requested again');
        }

        $trip = (array) DeliveryModel::find($deliveryId);
        self::tellDispatchers($trip);
        self::tellOwner(
            $trip,
            'Equipify brings it back',
            'Equipify will collect ' . $trip['equipment_title'] . ' from the customer and bring it back to you.'
        );
    }

    /** The customer returns the equipment themselves after all. Does nothing when no trip is planned. */
    public static function callOffReturn(int $rentalId, int $customerId): void
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Call off a return trip in the transaction that stores the customer\'s choice.');
        }
        $trip = DeliveryModel::findReturn($rentalId);
        if ($trip === null || $trip['status'] === 'cancelled') {
            return;
        }
        $deliveryId = (int) $trip['delivery_id'];
        $reason     = 'The customer returns it themselves';
        DeliveryModel::setStatus($deliveryId, 'cancelled', $reason);
        DeliveryModel::logStatus($deliveryId, (string) $trip['status'], 'cancelled', $customerId, $reason);
        if ($trip['vehicle_id'] !== null) {
            VehicleModel::syncInUse((int) $trip['vehicle_id']);
        }

        if ($trip['status'] === 'assigned') {
            self::tellPerson($trip, 'Collection cancelled', 'was cancelled: the customer returns it themselves.', 'Delivery History');
        }
        foreach ($trip['area_id'] === null ? [] : AreaManagerModel::activeInArea((int) $trip['area_id']) as $managerId) {
            NotificationService::notify(
                $managerId,
                'delivery',
                'Collection cancelled',
                $trip['delivery_ref'] . ': the customer returns ' . $trip['equipment_title'] . ' themselves, so nobody has to collect it.',
                '../Delivery Assignments/index.html'
            );
        }
    }

    /**
     * The rental ends on another day than when its collection was planned, so the
     * area manager has to look at the time again. A trip nobody has planned yet
     * just shows the new date.
     */
    public static function returnDateMoved(int $rentalId): void
    {
        $trip = DeliveryModel::findReturn($rentalId);
        if ($trip === null || $trip['status'] !== 'assigned') {
            return;
        }
        foreach (AreaManagerModel::activeInArea((int) $trip['area_id']) as $managerId) {
            NotificationService::notify(
                $managerId,
                'delivery',
                'Return date changed',
                $trip['delivery_ref'] . ': the rental of ' . $trip['equipment_title'] . ' now ends on '
                    . (new DateTimeImmutable((string) $trip['end_date']))->format('j M') . '. The collection is planned for '
                    . self::window($trip) . ': change it if that no longer fits.',
                '../Delivery Assignments/index.html'
            );
        }
    }

    /** Tells whoever has to plan a new trip. @param array<string,mixed> $trip */
    private static function tellDispatchers(array $trip): void
    {
        $what = $trip['delivery_ref'] . ': ' . $trip['equipment_title'] . ' from ' . $trip['pickup_district']
            . ' to ' . $trip['dropoff_district'] . ', due on ' . (new DateTimeImmutable(self::dueDate($trip)))->format('j M') . '.';

        $managers = $trip['area_id'] === null ? [] : AreaManagerModel::activeInArea((int) $trip['area_id']);
        foreach ($managers as $managerId) {
            NotificationService::notify(
                $managerId,
                'delivery',
                self::isReturn($trip) ? 'New return request' : 'New delivery request',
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
    }

    // ---------------------------------------------------------- late trips

    /**
     * Tells the managers of an area, once, about each trip that was not finished
     * in its time window. Runs when somebody who works on deliveries opens or keeps
     * open one of their pages, as RentalService::expireOverdueDeadlines() does for
     * rentals.
     */
    public static function alertLate(): void
    {
        foreach (DeliveryModel::lateUntold() as $deliveryId) {
            self::inTransaction(static function () use ($deliveryId): string {
                if (!DeliveryModel::markLateTold($deliveryId)) {
                    return self::MOVED_ON;
                }
                $trip     = (array) DeliveryModel::find($deliveryId);
                $managers = $trip['area_id'] === null ? [] : AreaManagerModel::activeInArea((int) $trip['area_id']);
                $title    = self::isReturn($trip) ? 'Return is late' : 'Delivery is late';
                $body     = $trip['delivery_ref'] . ': ' . $trip['equipment_title'] . ' was planned for ' . self::window($trip)
                    . ', and ' . $trip['delivery_person_name'] . ' has not finished it. '
                    . ($trip['status'] === 'assigned' ? 'It is not picked up yet.' : 'It is already picked up.');
                foreach ($managers as $managerId) {
                    NotificationService::notify(
                        $managerId,
                        'delivery',
                        $title,
                        $body,
                        '../Delivery Assignments/index.html?q=' . $trip['delivery_ref']
                    );
                }
                if ($managers === []) {
                    NotificationService::notifyAdmins(
                        'system',
                        $title,
                        $body . ' Its area has no active manager.',
                        '../Area Managers/index.html'
                    );
                }
                return self::DONE;
            });
        }
    }

    // -------------------------------------------------------- area manager

    /**
     * Whether a delivery person can be given trips. They cannot become unavailable
     * while they still have one to make.
     *
     * @param string $status available or unavailable
     * @return string DONE or HAS_TRIPS
     */
    public static function setAvailability(int $personId, string $status): string
    {
        return self::inTransaction(static function () use ($personId, $status): string {
            // assign() holds the same row, so a trip cannot slip in between.
            DeliveryPersonnelModel::lock($personId);
            if ($status === 'unavailable' && DeliveryModel::personHasActiveTrip($personId)) {
                return self::HAS_TRIPS;
            }
            DeliveryPersonnelModel::setAvailability($personId, $status);
            return self::DONE;
        });
    }

    /**
     * The manager's vehicles and delivery people, each with why it cannot take a
     * trip in this window ('problem', null = it can).
     *
     * @param int $exceptId the trip being planned, which does not block itself
     * @return array{vehicles:array<int,array<string,mixed>>,people:array<int,array<string,mixed>>}
     */
    public static function options(int $managerId, string $from, string $to, int $exceptId): array
    {
        $busy     = DeliveryModel::busyBetween($from, $to, $exceptId);
        $vehicles = [];
        foreach (VehicleModel::allForManager($managerId) as $v) {
            if ($v['retired_at'] !== null) {
                continue;
            }
            $id = (int) $v['vehicle_id'];
            $vehicles[$id] = [
                'vehicle_id'   => $id,
                'plate_number' => $v['plate_number'],
                'vehicle_type' => $v['vehicle_type'],
                'max_load_kg'  => (int) $v['max_load_kg'],
                'problem'      => $v['status'] === 'maintenance'
                    ? 'In maintenance'
                    : (in_array($id, $busy['vehicles'], true) ? 'On another delivery then' : null),
            ];
        }

        $people = [];
        foreach (DeliveryPersonnelModel::allForManager($managerId) as $p) {
            if ($p['account_status'] !== 'active') {
                continue;
            }
            $id      = (int) $p['user_id'];
            $problem = null;
            if ($p['availability_status'] === 'unavailable') {
                $problem = 'Unavailable';
            } elseif ($p['license_expiry'] < substr($to, 0, 10)) {
                $problem = 'Licence expired by then';
            } elseif (in_array($id, $busy['people'], true)) {
                $problem = 'On another delivery then';
            }
            $people[$id] = [
                'user_id'       => $id,
                'name'          => $p['full_name'],
                'license_class' => $p['license_class'],
                'problem'       => $problem,
            ];
        }
        return ['vehicles' => $vehicles, 'people' => $people];
    }

    /**
     * Gives a trip a vehicle, a person and a time window, or changes them.
     *
     * @param array{vehicle_id:int,delivery_personnel_id:int,scheduled_at:string,scheduled_end_at:string} $plan
     * @return string DONE, or why nothing was changed
     */
    public static function assign(int $deliveryId, int $managerId, array $plan): string
    {
        return self::inTransaction(static function () use ($deliveryId, $managerId, $plan): string {
            // Lock first, then look: two managers' screens can then never both
            // give the same vehicle or person away.
            DeliveryModel::lock($deliveryId);
            VehicleModel::lock($plan['vehicle_id']);
            DeliveryPersonnelModel::lock($plan['delivery_personnel_id']);

            $before = (array) DeliveryModel::find($deliveryId);
            if (!in_array($before['status'], self::ASSIGNABLE, true)) {
                return self::MOVED_ON;
            }
            $options = self::options($managerId, $plan['scheduled_at'], $plan['scheduled_end_at'], $deliveryId);
            $vehicle = $options['vehicles'][$plan['vehicle_id']] ?? null;
            $person  = $options['people'][$plan['delivery_personnel_id']] ?? null;
            if ($vehicle === null || $vehicle['problem'] !== null) {
                return self::VEHICLE_TAKEN;
            }
            if ($person === null || $person['problem'] !== null) {
                return self::PERSON_TAKEN;
            }

            $wasAssigned = $before['status'] === 'assigned';
            $changesHand = $wasAssigned && (int) $before['delivery_personnel_id'] !== $plan['delivery_personnel_id'];
            DeliveryModel::assign($deliveryId, $managerId, $plan);
            DeliveryModel::logStatus(
                $deliveryId,
                (string) $before['status'],
                'assigned',
                $managerId,
                $changesHand ? 'Reassigned from ' . $before['delivery_person_name'] : null
            );
            VehicleModel::syncInUse($plan['vehicle_id']);
            if ($before['vehicle_id'] !== null && (int) $before['vehicle_id'] !== $plan['vehicle_id']) {
                VehicleModel::syncInUse((int) $before['vehicle_id']);
            }

            $trip = (array) DeliveryModel::find($deliveryId);
            if ($changesHand) {
                self::tellPerson($before, 'Delivery reassigned', 'is now with somebody else. You no longer need to do it.');
            }
            self::tellPerson(
                $trip,
                $wasAssigned && !$changesHand ? 'Delivery changed' : 'New delivery',
                'from ' . $trip['pickup_district'] . ' to ' . $trip['dropoff_district'] . ', ' . self::window($trip)
                    . ', with vehicle ' . $trip['vehicle_plate_number'] . '.'
            );
            self::tellCustomer(
                $trip,
                (self::isReturn($trip) ? 'Collection ' : 'Delivery ') . ($wasAssigned ? 'changed' : 'planned'),
                $trip['delivery_person_name'] . (self::isReturn($trip) ? ' collects ' : ' delivers ')
                    . $trip['equipment_title'] . ' on ' . self::window($trip) . '.'
            );
            return self::DONE;
        });
    }

    /** @return string DONE, or MOVED_ON when it is already loaded, delivered or cancelled */
    public static function cancel(int $deliveryId, int $managerId, string $reason): string
    {
        return self::inTransaction(static function () use ($deliveryId, $managerId, $reason): string {
            DeliveryModel::lock($deliveryId);
            $trip = (array) DeliveryModel::find($deliveryId);
            if (!self::canCancel($trip)) {
                return self::MOVED_ON;
            }
            DeliveryModel::setStatus($deliveryId, 'cancelled', $reason);
            DeliveryModel::logStatus($deliveryId, (string) $trip['status'], 'cancelled', $managerId, $reason);

            if ($trip['vehicle_id'] !== null) {
                VehicleModel::syncInUse((int) $trip['vehicle_id']);
            }
            if ($trip['status'] === 'assigned') {
                self::tellPerson($trip, 'Delivery cancelled', 'was cancelled. Reason: ' . $reason, 'Delivery History');
            }
            if (self::isReturn($trip)) {
                NotificationService::notify(
                    (int) $trip['customer_id'],
                    'delivery',
                    'Collection cancelled',
                    $trip['rental_ref'] . ': Equipify will not collect ' . $trip['equipment_title']
                        . ' as planned. Choose again how you return it. Reason: ' . $reason,
                    '../Return/index.html?rental=' . (int) $trip['rental_id']
                );
            } else {
                self::tellCustomer(
                    $trip,
                    'Delivery cancelled',
                    'the delivery of ' . $trip['equipment_title'] . ' was cancelled. Reason: ' . $reason
                );
            }
            return self::DONE;
        });
    }

    /**
     * False once it is loaded, and for a failed return trip that already has the
     * customer's equipment: that one has to be planned again.
     *
     * @param array<string,mixed> $trip
     */
    public static function canCancel(array $trip): bool
    {
        return in_array($trip['status'], self::CANCELLABLE, true)
            && !(self::isReturn($trip) && $trip['rental_status'] === 'returned');
    }

    // ----------------------------------------------------- delivery person

    /**
     * The delivery person moves their trip on.
     *
     * @param string $to     picked_up, in_transit, delivered or failed
     * @param string $detail the customer's code when needsCode() says so, the reason for failed
     * @return string DONE, or why nothing was changed
     */
    public static function advance(int $deliveryId, int $personId, string $to, string $detail = ''): string
    {
        return self::inTransaction(static function () use ($deliveryId, $personId, $to, $detail): string {
            DeliveryModel::lock($deliveryId);
            // Null when it has just been given to somebody else.
            $trip = DeliveryModel::findForPerson($deliveryId, $personId);
            $from = $trip['status'] ?? '';
            if ($to === 'failed' ? !in_array($from, DeliveryModel::ACTIVE, true) : (self::NEXT[$from] ?? null) !== $to) {
                return self::MOVED_ON;
            }
            $rentalId = (int) $trip['rental_id'];

            // The check has to be made while the equipment is still with its owner.
            if ($to === 'picked_up' && !self::isReturn($trip)
                && InspectionModel::findByRental($rentalId, InspectionModel::PRE_HANDOVER) === null) {
                return self::NOT_INSPECTED;
            }
            if (self::needsCode($trip, $to)) {
                $rental = (array) RentalModel::findForCustomer($rentalId, (int) $trip['customer_id']);
                $result = HandoverService::useCode(
                    $rental,
                    self::isReturn($trip) ? HandoverService::RETURN : HandoverService::HANDOVER,
                    $detail,
                    $personId
                );
                if ($result !== HandoverService::CODE_OK) {
                    return $result;
                }
            }

            $reason = $to === 'failed' ? $detail : null;
            DeliveryModel::setStatus($deliveryId, $to, $reason);
            DeliveryModel::logStatus($deliveryId, $from, $to, $personId, $reason);
            if ($to === 'delivered' || $to === 'failed') {
                VehicleModel::syncInUse((int) $trip['vehicle_id']);
            }
            self::tellProgress($trip, $to, $detail);
            return self::DONE;
        });
    }

    /**
     * Does this step need the customer's code? A return trip that is planned again
     * after it had collected the equipment does not: the customer has already
     * given it back.
     *
     * @param array<string,mixed> $trip
     */
    public static function needsCode(array $trip, string $to): bool
    {
        return self::isReturn($trip)
            ? $to === 'picked_up' && $trip['rental_status'] !== 'returned'
            : $to === 'delivered';
    }

    /**
     * The steps that use a code need nothing here: RentalService tells both parties
     * that the rental has started or that the equipment is given back.
     *
     * @param array<string,mixed> $trip as it was before this step
     */
    private static function tellProgress(array $trip, string $to, string $reason): void
    {
        $what = $trip['equipment_title'];
        if (self::isReturn($trip)) {
            self::tellReturnProgress($trip, $to, $reason);
            return;
        }
        if ($to === 'picked_up') {
            self::tellOwner($trip, 'Equipment collected', $trip['delivery_person_name'] . ' collected ' . $what . '.');
        } elseif ($to === 'in_transit') {
            self::tellCustomer(
                $trip,
                'Your equipment is on the way',
                $what . ' is on its way to you. Have your handover code ready: you get it when you confirm the condition check.'
            );
        } elseif ($to === 'failed') {
            // The reason goes last: people rarely end theirs with a full stop.
            $failed = 'the delivery of ' . $what . ' could not be completed. ';
            $why    = 'Reason: ' . $reason;
            self::tellManagersFailed($trip, $failed . 'Plan it again or cancel it. ' . $why);
            self::tellCustomer($trip, 'Delivery failed', $failed . 'Our team will plan it again. ' . $why);
            self::tellOwner($trip, 'Delivery failed', $failed . $why);
        }
    }

    /** @param array<string,mixed> $trip as it was before this step */
    private static function tellReturnProgress(array $trip, string $to, string $reason): void
    {
        $what = $trip['equipment_title'];
        $why  = 'Reason: ' . $reason;
        if ($to === 'in_transit') {
            self::tellOwner($trip, 'Your equipment is on the way back', $what . ' is on its way back to you.');
        } elseif ($to === 'delivered') {
            self::tellOwner($trip, 'Your equipment is back', $trip['delivery_person_name'] . ' brought back ' . $what . '. Inspect it now.');
        } elseif ($to === 'failed' && $trip['rental_status'] === 'returned') {
            // The customer has given it back, so this is no longer their worry.
            $failed = 'the return of ' . $what . ' could not be completed. ';
            self::tellManagersFailed($trip, $failed . 'It is already collected, so plan the trip again. ' . $why);
            self::tellOwner($trip, 'Return failed', $failed . 'Our team will plan it again. ' . $why);
        } elseif ($to === 'failed') {
            $failed = $what . ' could not be collected. ';
            self::tellManagersFailed($trip, $failed . 'Plan it again or cancel it. ' . $why);
            self::tellCustomer($trip, 'Collection failed', $failed . 'Our team will plan it again. ' . $why);
            self::tellOwner($trip, 'Collection failed', $failed . 'Our team will plan it again. ' . $why);
        }
    }

    // ------------------------------------------------------------- helpers

    /** Customer to renting party. @param array<string,mixed> $trip */
    public static function isReturn(array $trip): bool
    {
        return $trip['trip_type'] === 'return';
    }

    /** @param array<string,mixed> $trip */
    private static function tellManagersFailed(array $trip, string $what): void
    {
        foreach (AreaManagerModel::activeInArea((int) $trip['area_id']) as $managerId) {
            NotificationService::notify(
                $managerId,
                'delivery',
                self::isReturn($trip) ? 'Return failed' : 'Delivery failed',
                $trip['delivery_ref'] . ': ' . $what,
                '../Delivery Assignments/index.html?status=failed'
            );
        }
    }

    /** The day a trip is due: the day before the rental starts, or the day it ends. @param array<string,mixed> $trip */
    public static function dueDate(array $trip): string
    {
        return $trip['trip_type'] === 'outbound'
            ? (new DateTimeImmutable((string) $trip['start_date']))->modify('-1 day')->format('Y-m-d')
            : (string) $trip['end_date'];
    }

    /** Still going after its window has passed. @param array<string,mixed> $trip */
    public static function isLate(array $trip): bool
    {
        return in_array($trip['status'], DeliveryModel::ACTIVE, true)
            && new DateTimeImmutable((string) $trip['scheduled_end_at']) < new DateTimeImmutable();
    }

    /** '4 Nov, 8:00 AM to 12:00 PM' @param array<string,mixed> $trip */
    private static function window(array $trip): string
    {
        $from = new DateTimeImmutable((string) $trip['scheduled_at']);
        $to   = new DateTimeImmutable((string) $trip['scheduled_end_at']);
        $sameDay = $from->format('Y-m-d') === $to->format('Y-m-d');
        return $from->format('j M, g:i A') . ' to ' . $to->format($sameDay ? 'g:i A' : 'j M, g:i A');
    }

    /**
     * @param array<string,mixed> $trip
     * @param string              $page the delivery person's page that shows it now
     */
    private static function tellPerson(array $trip, string $title, string $what, string $page = 'Dashboard'): void
    {
        NotificationService::notify(
            (int) $trip['delivery_personnel_id'],
            'delivery',
            $title,
            $trip['delivery_ref'] . ' (' . $trip['equipment_title'] . ') ' . $what,
            '../' . $page . '/index.html'
        );
    }

    /** @param array<string,mixed> $trip */
    private static function tellCustomer(array $trip, string $title, string $what): void
    {
        NotificationService::notify(
            (int) $trip['customer_id'],
            'delivery',
            $title,
            $trip['rental_ref'] . ': ' . $what,
            '../Rental History/index.html?rental=' . (int) $trip['rental_id']
        );
    }

    /** @param array<string,mixed> $trip */
    private static function tellOwner(array $trip, string $title, string $what): void
    {
        NotificationService::notify(
            (int) $trip['owner_id'],
            'rental',
            $title,
            $trip['rental_ref'] . ': ' . $what,
            '../Rental Requests/index.html?rental=' . (int) $trip['rental_id']
        );
    }

    /**
     * Commits whatever $work returns: it only writes once nothing stands in the
     * way, and a wrong handover code has to stay counted.
     */
    private static function inTransaction(callable $work): string
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
