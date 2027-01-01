<?php
/**
 * The end of a rental, from the customer's choice of how to give the equipment
 * back to the deposit (docs/rental-api-contract.md, B.3):
 *
 *   choose()            the customer takes it back themselves, or has Equipify
 *                       collect it, which adds a return trip. Issues their code
 *   recordInspection()  the renting party checks it once it is back. No damage:
 *                       the deposit is released and the rental closes. Damage:
 *                       a claim, which the customer has to answer
 *   respondToClaim()    the customer accepts or disputes the claim. Either way
 *                       an admin settles it
 *   settleClaim()       the admin divides the deposit, and the rental closes
 *
 * In between, the return code makes the rental 'returned' (HandoverService).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/DamageClaimModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/../models/DepositLedgerModel.php';
require_once __DIR__ . '/../models/InspectionModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/DeliveryService.php';
require_once __DIR__ . '/HandoverService.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/RentalService.php';

final class ReturnService
{
    public const SELF     = 'self_return';
    public const PLATFORM = 'platform_return';

    /** Statuses in which the customer has the equipment. */
    public const WITH_CUSTOMER = ['active', 'overdue'];

    /** Return trip statuses in which the customer can still change their mind: nobody is on the way back with it. */
    private const CHANGEABLE = ['pending', 'assigned', 'failed', 'cancelled'];

    /**
     * The ways this customer can pick now, without the one that already stands.
     *
     * @param array<string,mixed> $rental a RentalModel row
     * @return string[] empty when there is nothing (more) to choose
     */
    public static function choices(array $rental): array
    {
        $trip = $rental['return_status'];
        if (!in_array($rental['status'], self::WITH_CUSTOMER, true)
            || ($trip !== null && !in_array($trip, self::CHANGEABLE, true))) {
            return [];
        }
        switch ($rental['return_logistics']) {
            case self::SELF:
                return [self::PLATFORM];
            case self::PLATFORM:
                // Asking again only makes sense when the area manager called the trip off.
                return $trip === 'cancelled' ? [self::SELF, self::PLATFORM] : [self::SELF];
        }
        return [self::SELF, self::PLATFORM];
    }

    /**
     * Stores how the customer returns the equipment, and adds or calls off the
     * collection that goes with it.
     *
     * @param array<string,mixed> $rental   a RentalModel::findForCustomer row
     * @param string              $address  where Equipify collects it; only for PLATFORM
     * @param string              $district only for PLATFORM
     * @return bool false when that is not one of its choices() any more (nothing is changed)
     */
    public static function choose(array $rental, string $how, string $address = '', string $district = ''): bool
    {
        $rentalId   = (int) $rental['rental_id'];
        $customerId = (int) $rental['customer_id'];
        $tripId     = DeliveryModel::findReturn($rentalId)['delivery_id'] ?? null;
        $code       = null;

        $done = self::inTransaction(static function () use ($rentalId, $customerId, $tripId, $how, $address, $district, &$rental, &$code): bool {
            // Lock first, then look, in the same order as a delivery person who
            // is collecting it right now: the trip, the rental, the code.
            if ($tripId !== null) {
                DeliveryModel::lock((int) $tripId);
            }
            RentalModel::lock($rentalId);
            $rental = (array) RentalModel::findForCustomer($rentalId, $customerId);
            if (!in_array($how, self::choices($rental), true)) {
                return false;
            }

            RentalModel::setReturnLogistics($rentalId, $how);
            if ($how === self::PLATFORM) {
                DeliveryService::requestReturn($rentalId, $customerId, $address, $district);
            } else {
                DeliveryService::callOffReturn($rentalId, $customerId);
                NotificationService::notify(
                    (int) $rental['owner_id'],
                    'rental',
                    'Customer brings it back',
                    $rental['rental_ref'] . ': ' . self::customerName($rental) . ' will bring ' . $rental['title']
                        . ' back to you by ' . self::day((string) $rental['end_date'])
                        . '. Ask for their return code when you have it.',
                    self::ownerLink($rentalId)
                );
            }
            $rental = (array) RentalModel::findForCustomer($rentalId, $customerId);
            $code   = HandoverService::issueReturnCode($rental);
            return true;
        });
        if ($done && $code !== null) {
            HandoverService::emailCode($rental, HandoverService::RETURN, $code);
        }
        return $done;
    }

    /**
     * Stores the renting party's check of returned equipment. Without a claim the
     * whole deposit goes back to the customer and the rental closes; with one,
     * the customer is asked to answer it. The caller validates the input and
     * stores the photo files.
     *
     * @param array<string,mixed>                               $rental    a RentalModel row, status returned
     * @param array<int,array{item:string,ok:bool,note:string}> $checklist
     * @param array<int,array{path:string,caption:?string}>     $photos    paths from Upload::store()
     * @param array{description:string,estimated_cost_lkr:float}|null $claim null = no new damage
     * @return bool false when it is already inspected, or not back with the renting party yet
     */
    public static function recordInspection(array $rental, array $checklist, ?string $notes, array $photos, ?array $claim): bool
    {
        $rentalId   = (int) $rental['rental_id'];
        $customerId = (int) $rental['customer_id'];
        $ownerId    = (int) $rental['owner_id'];

        return self::inTransaction(static function () use ($rentalId, $customerId, $ownerId, $checklist, $notes, $photos, $claim): bool {
            RentalModel::lock($rentalId);
            $rental = (array) RentalModel::findForCustomer($rentalId, $customerId);
            if (!self::canInspect($rental)) {
                return false;
            }

            $inspectionId = InspectionModel::insert(
                $rentalId,
                InspectionModel::POST_RETURN,
                $ownerId,
                $checklist,
                $claim !== null,
                $notes
            );
            foreach ($photos as $i => $photo) {
                InspectionModel::insertPhoto($inspectionId, $photo['path'], $photo['caption'], $i);
            }

            if ($claim !== null) {
                DamageClaimModel::insert($rentalId, $claim['description'], $claim['estimated_cost_lkr']);
                NotificationService::notify(
                    $customerId,
                    'rental',
                    'Damage claim: please answer',
                    $rental['rental_ref'] . ': ' . $rental['business_name'] . ' found damage on ' . $rental['title']
                        . ' and estimates LKR ' . number_format($claim['estimated_cost_lkr'], 2)
                        . ' to repair it. Read the claim, and accept or dispute it.',
                    self::customerLink($rentalId)
                );
                return true;
            }

            $held = DepositLedgerModel::held($rentalId);
            if ((float) $held > 0) {
                DepositLedgerModel::release($rentalId, $customerId, $held, 'No new damage after the return');
            }
            if (!RentalService::close($rental, $ownerId, 'No new damage')) {
                throw new LogicException('Rental ' . $rentalId . ' could not be closed.');
            }
            NotificationService::notify(
                $customerId,
                'rental',
                'Rental completed',
                $rental['rental_ref'] . ': ' . $rental['business_name'] . ' found no new damage on ' . $rental['title'] . '. '
                    . ((float) $held > 0
                        ? 'Your deposit of LKR ' . number_format((float) $held, 2) . ' is released to you.'
                        : 'There was no deposit to release.'),
                self::customerLink($rentalId)
            );
            return true;
        });
    }

    /** Back with the renting party, and not inspected yet. @param array<string,mixed> $rental a RentalModel row */
    public static function canInspect(array $rental): bool
    {
        return $rental['status'] === 'returned'
            && $rental['return_inspected_at'] === null
            && ($rental['return_logistics'] !== self::PLATFORM || $rental['return_status'] === 'delivered');
    }

    /**
     * The customer answers a damage claim. An admin settles it either way: only
     * they can divide the deposit.
     *
     * @param array<string,mixed> $rental        a RentalModel::findForCustomer row
     * @param array<string,mixed> $claim         its DamageClaimModel row
     * @param string|null         $disputeReason null = the customer accepts the claim
     * @return bool false when it was already answered (nothing is changed)
     */
    public static function respondToClaim(array $rental, array $claim, ?string $disputeReason): bool
    {
        return self::inTransaction(static function () use ($rental, $claim, $disputeReason): bool {
            $accepts = $disputeReason === null;
            if (!DamageClaimModel::respond((int) $claim['claim_id'], $accepts ? 'accepted' : 'disputed', $disputeReason)) {
                return false;
            }

            $what = $rental['rental_ref'] . ': ' . self::customerName($rental) . ($accepts ? ' accepted' : ' disputed')
                . ' the damage claim of LKR ' . number_format((float) $claim['estimated_cost_lkr'], 2)
                . ' for ' . $rental['title'] . '. ';
            // The reason goes last: people rarely end theirs with a full stop.
            $why   = $accepts ? '' : ' Reason: ' . $disputeReason;
            $title = $accepts ? 'Damage claim accepted' : 'Damage claim disputed';
            NotificationService::notify(
                (int) $rental['owner_id'],
                'rental',
                $title,
                $what . 'Equipify now decides how the deposit is divided.' . $why,
                self::ownerLink((int) $rental['rental_id'])
            );
            NotificationService::notifyAdmins(
                'system',
                $title,
                $what . 'It is waiting to be settled.' . $why,
                '../Damage Mediation/index.html?claim=' . (int) $claim['claim_id']
            );
            return true;
        });
    }

    /**
     * An admin decides how much of the deposit pays for the damage. The rest goes
     * back to the customer and the rental closes.
     *
     * @param array<string,mixed> $claim   a DamageClaimModel::find row
     * @param string              $award   e.g. '18500.00', at most what is held
     * @return bool false when it is not waiting for a decision, or the award is
     *         more than what is held (nothing is changed)
     */
    public static function settleClaim(array $claim, int $adminId, string $award, string $note): bool
    {
        return self::inTransaction(static function () use ($claim, $adminId, $award, $note): bool {
            $claimId    = (int) $claim['claim_id'];
            $rentalId   = (int) $claim['rental_id'];
            $customerId = (int) $claim['customer_id'];
            $ownerId    = (int) $claim['owner_id'];

            RentalModel::lock($rentalId);
            $rental = (array) RentalModel::findForCustomer($rentalId, $customerId);
            $held   = (float) DepositLedgerModel::held($rentalId);
            $rest   = round($held - (float) $award, 2);
            if ($rest < 0 || !DamageClaimModel::settle($claimId, $adminId, $award, $note)) {
                return false;
            }
            if ((float) $award > 0) {
                DepositLedgerModel::capture($rentalId, $ownerId, $award, 'Damage claim settled', $claimId, $adminId);
            }
            if ($rest > 0) {
                DepositLedgerModel::release(
                    $rentalId,
                    $customerId,
                    number_format($rest, 2, '.', ''),
                    'Damage claim settled',
                    $claimId,
                    $adminId
                );
            }
            if (!RentalService::close($rental, $adminId, 'Damage claim settled')) {
                throw new LogicException('Rental ' . $rentalId . ' could not be closed.');
            }

            $decided = $rental['rental_ref'] . ': Equipify settled the damage claim for ' . $rental['title'] . '. LKR '
                . number_format((float) $award, 2);
            NotificationService::notify(
                $customerId,
                'rental',
                'Damage claim settled',
                $decided . ' of your deposit goes to ' . $rental['business_name'] . ' and LKR ' . number_format($rest, 2)
                    . ' is released to you. ' . $note,
                self::customerLink($rentalId)
            );
            NotificationService::notify(
                $ownerId,
                'rental',
                'Damage claim settled',
                $decided . ' of the deposit is paid to you. ' . $note,
                self::ownerLink($rentalId)
            );
            return true;
        });
    }

    // ------------------------------------------------------------- helpers

    /** @param array<string,mixed> $rental */
    private static function customerName(array $rental): string
    {
        return (string) ($rental['company_name'] ?? $rental['customer_name']);
    }

    private static function customerLink(int $rentalId): string
    {
        return '../Return/index.html?rental=' . $rentalId;
    }

    private static function ownerLink(int $rentalId): string
    {
        return '../Rental Requests/index.html?rental=' . $rentalId;
    }

    /** '5 Nov' */
    private static function day(string $date): string
    {
        return (new DateTimeImmutable($date))->format('j M');
    }

    /** Commits when $work returns true, rolls back when it returns false or throws. */
    private static function inTransaction(callable $work): bool
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            if ($work() !== true) {
                $db->rollBack();
                return false;
            }
            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
