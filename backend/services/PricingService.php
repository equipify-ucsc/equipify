<?php
/**
 * The only place that works out what a rental costs and what the payee earns
 * from a payment. The rules are in
 * docs/pricing-rules.md; every amount is rounded to 2 decimals as it is made.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/DeliveryFeeRateModel.php';
require_once __DIR__ . '/../models/PlatformSettingModel.php';

final class PricingService
{
    /** The largest amount a DECIMAL(10,2) column can hold. */
    public const MAX_LKR = 99999999.99;

    /**
     * @param array<string,mixed> $listing    needs daily_rate_lkr, deposit_lkr, district
     * @param string|null         $toDistrict where it is delivered; null = the
     *                                        listing's own district (a preview)
     * @return array{daily_rate_lkr:float,rental_fee_lkr:float,delivery_fee_lkr:float,
     *               deposit_lkr:float,total_lkr:float}
     */
    public static function rentalPrice(
        array $listing,
        int $days,
        int $units,
        string $logistics,
        ?string $toDistrict = null
    ): array {
        $rate      = (float) $listing['daily_rate_lkr'];
        $rentalFee = round($rate * $days * $units, 2);
        $deposit   = round((float) $listing['deposit_lkr'] * $units, 2);
        $delivery  = $logistics === 'platform_delivery'
            ? self::deliveryFee((string) $listing['district'], $toDistrict ?? (string) $listing['district'])
            : 0.0;

        return [
            'daily_rate_lkr'   => $rate,
            'rental_fee_lkr'   => $rentalFee,
            'delivery_fee_lkr' => $delivery,
            'deposit_lkr'      => $deposit,
            'total_lkr'        => round($rentalFee + $delivery + $deposit, 2),
        ];
    }

    /**
     * Equipify's cut of what the payee earns from. Taken from their share, so
     * it never changes what the customer pays.
     *
     * @param float  $base    the rental fee, extra days, late fee or job price
     * @param string $setting rental_commission_pct or job_commission_pct
     * @return array{commission_pct:float,commission_lkr:float,payee_earning_lkr:float}
     */
    public static function commission(float $base, string $setting): array
    {
        $pct        = PlatformSettingModel::value($setting);
        $commission = round($base * $pct / 100, 2);
        return [
            'commission_pct'    => $pct,
            'commission_lkr'    => $commission,
            'payee_earning_lkr' => round($base - $commission, 2),
        ];
    }

    /**
     * What moving the end of a rental by some days costs, at the rate it was
     * booked at. Negative days give the refund of an early return.
     */
    public static function extraDays(float $dailyRate, int $days, int $units): float
    {
        return round($dailyRate * $days * $units, 2);
    }

    /** What each day (or part of a day) overdue costs, for all the units together. */
    public static function lateFeePerDay(float $dailyRate, int $units): float
    {
        return round($dailyRate * PlatformSettingModel::value('late_fee_pct_of_daily_rate') / 100 * $units, 2);
    }

    /** Charged once per rental, not per unit. */
    private static function deliveryFee(string $fromDistrict, string $toDistrict): float
    {
        $rates = DeliveryFeeRateModel::find($toDistrict);
        if ($rates === null) {
            throw new RuntimeException('No delivery fee is set for ' . $toDistrict . '.');
        }
        return (float) $rates[$fromDistrict === $toDistrict ? 'same_district_fee_lkr' : 'other_district_fee_lkr'];
    }
}
