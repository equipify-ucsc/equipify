<?php
/**
 * The customer's side of giving the equipment back: choosing how, the code that
 * proves it, the renting party's check afterwards, and answering a damage claim.
 * JSON shapes: docs/rental-api-contract.md, B.3.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/DamageClaimModel.php';
require_once __DIR__ . '/../models/DepositLedgerModel.php';
require_once __DIR__ . '/../models/InspectionModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../services/HandoverService.php';
require_once __DIR__ . '/../services/ReturnService.php';
require_once __DIR__ . '/RentalController.php';
require_once __DIR__ . '/RentalHandoverController.php';

final class RentalReturnController
{
    private const MAX_REASON = 1000;

    /**
     * POST /customer/rentals/{id}/return-logistics
     *   {return_logistics: self_return}
     *   {return_logistics: platform_return, address_line1?, address_line2?, city?, district?}
     * Equipify collects from the delivery address unless another one is given. A
     * rental the customer picked up themselves has none, so there it is required.
     */
    public static function choose(array $params = []): void
    {
        $rental = RentalController::customerRentalOr404($params);
        self::withCustomerOr409($rental);

        $in  = Router::jsonBody();
        $how = self::str($in, 'return_logistics');
        if ($m = Validator::oneOf($how, [ReturnService::SELF, ReturnService::PLATFORM], 'return option')) {
            self::stopOnErrors(['return_logistics' => $m]);
        }
        [$address, $district] = $how === ReturnService::PLATFORM ? self::readAddress($in, $rental) : ['', ''];

        if (!ReturnService::choose($rental, $how, $address, $district)) {
            $now = (array) RentalModel::findForCustomer((int) $rental['rental_id'], (int) $rental['customer_id']);
            Response::error($now['return_logistics'] === $how
                ? 'You have already chosen this.'
                : 'It is too late to change this: the equipment is already on its way back.', 409);
        }
        self::sendUpdated($rental);
    }

    /** GET /customer/rentals/{id}/return-code */
    public static function showCode(array $params = []): void
    {
        $rental = RentalController::customerRentalOr404($params);
        Response::ok(self::codeOr404((int) $rental['rental_id']));
    }

    /** POST /customer/rentals/{id}/return-code: a new code, once the old one no longer works */
    public static function renewCode(array $params = []): void
    {
        $rental = RentalController::customerRentalOr404($params);
        self::codeOr404((int) $rental['rental_id']);
        self::withCustomerOr409($rental);
        if (!HandoverService::renewCode($rental, HandoverService::RETURN)) {
            Response::error('Your code still works, so you do not need a new one.', 409);
        }
        Response::ok(self::codeOr404((int) $rental['rental_id']), 201);
    }

    /** GET /customer/rentals/{id}/return-inspection */
    public static function showInspection(array $params = []): void
    {
        $rental     = RentalController::customerRentalOr404($params);
        $rentalId   = (int) $rental['rental_id'];
        $inspection = InspectionModel::findByRental($rentalId, InspectionModel::POST_RETURN);
        if ($inspection === null) {
            Response::error('The renting party has not inspected the returned equipment yet.', 404);
        }
        Response::ok(RentalHandoverController::presentInspection(
            $inspection,
            '/customer/rentals/' . $rentalId . '/return-inspection/photos/'
        ));
    }

    /** GET /customer/rentals/{id}/return-inspection/photos/{photoId} */
    public static function photo(array $params = []): void
    {
        RentalHandoverController::sendPhoto(
            RentalController::customerRentalOr404($params),
            $params,
            InspectionModel::POST_RETURN
        );
    }

    /** GET /customer/rentals/{id}/damage-claim */
    public static function showClaim(array $params = []): void
    {
        [$rental, $claim] = self::claimOr404($params);
        Response::ok(self::presentClaim($rental, $claim));
    }

    /** POST /customer/rentals/{id}/damage-claim/accept */
    public static function acceptClaim(array $params = []): void
    {
        self::answer($params, null);
    }

    /** POST /customer/rentals/{id}/damage-claim/dispute  {reason} */
    public static function disputeClaim(array $params = []): void
    {
        self::claimOr404($params); // a missing claim matters more than a missing reason
        $reason = self::str(Router::jsonBody(), 'reason');
        if ($m = Validator::required($reason, 'Reason') ?? Validator::maxLength($reason, self::MAX_REASON, 'Reason')) {
            self::stopOnErrors(['reason' => $m]);
        }
        self::answer($params, $reason);
    }

    // ------------------------------------------------------------- helpers

    private static function answer(array $params, ?string $disputeReason): void
    {
        [$rental, $claim] = self::claimOr404($params);
        if ($claim['status'] !== 'submitted' || !ReturnService::respondToClaim($rental, $claim, $disputeReason)) {
            Response::error('You have already answered this claim.', 409);
        }
        self::sendUpdated($rental);
    }

    /** @return array{0:array<string,mixed>,1:array<string,mixed>} this customer's rental and its damage claim */
    private static function claimOr404(array $params): array
    {
        $rental = RentalController::customerRentalOr404($params);
        $claim  = DamageClaimModel::findByRental((int) $rental['rental_id']);
        if ($claim === null) {
            Response::error('There is no damage claim for this rental.', 404);
        }
        return [$rental, $claim];
    }

    /**
     * @param array<string,mixed> $rental
     * @param array<string,mixed> $claim
     * @return array<string,mixed>
     */
    private static function presentClaim(array $rental, array $claim): array
    {
        return [
            'status'             => $claim['status'],
            'description'        => $claim['description'],
            'estimated_cost_lkr' => (float) $claim['estimated_cost_lkr'],
            'deposit_held_lkr'   => (float) DepositLedgerModel::held((int) $rental['rental_id']),
            'raised_at'          => $claim['created_at'],
            'answered_at'        => $claim['customer_responded_at'],
            'dispute_reason'     => $claim['dispute_reason'],
            'awarded_lkr'        => $claim['awarded_lkr'] === null ? null : (float) $claim['awarded_lkr'],
            'settlement_note'    => $claim['settlement_note'],
            'settled_at'         => $claim['settled_at'],
        ];
    }

    /**
     * Where Equipify collects the equipment, ending the request with 422 when it
     * is not a usable address.
     *
     * @param array<string,mixed> $rental
     * @return array{0:string,1:string} address and district
     */
    private static function readAddress(array $in, array $rental): array
    {
        $line1    = self::str($in, 'address_line1');
        $line2    = self::str($in, 'address_line2');
        $city     = self::str($in, 'city');
        $district = self::str($in, 'district');
        if ($line1 . $line2 . $city . $district === '' && $rental['delivery_address'] !== null) {
            return [(string) $rental['delivery_address'], (string) $rental['delivery_district']];
        }

        $address = $line1 . ($line2 === '' ? '' : ', ' . $line2) . ', ' . $city;
        self::stopOnErrors(array_filter([
            'address_line1' => Validator::required($line1, 'Address line 1')
                ?? Validator::maxLength($address, 255, 'The whole address'),
            'city'          => Validator::required($city, 'City or town'),
            'district'      => RentalController::checkDistrict($district),
        ]));
        return [$address, $district];
    }

    /** @return array<string,mixed> */
    private static function codeOr404(int $rentalId): array
    {
        $code = HandoverService::codeFor($rentalId, HandoverService::RETURN);
        if ($code === null) {
            Response::error('There is no return code yet. You get it when you choose how to return the equipment.', 404);
        }
        return $code;
    }

    /** @param array<string,mixed> $rental */
    private static function withCustomerOr409(array $rental): void
    {
        if (!in_array($rental['status'], ReturnService::WITH_CUSTOMER, true)) {
            Response::error($rental['status'] === 'returned' || $rental['status'] === 'closed'
                ? 'You have already returned this equipment.'
                : 'This rental has not started yet.', 409);
        }
    }

    /** @param array<string,mixed> $rental */
    private static function sendUpdated(array $rental): void
    {
        Response::ok(RentalController::present(
            (array) RentalModel::findForCustomer((int) $rental['rental_id'], (int) $rental['customer_id']),
            'customer'
        ));
    }

    /** @param array<string,string> $errors */
    private static function stopOnErrors(array $errors): void
    {
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }
    }

    /** Trimmed string input, or '' when missing / not a string. */
    private static function str(array $in, string $key): string
    {
        return is_string($in[$key] ?? null) ? trim($in[$key]) : '';
    }
}
