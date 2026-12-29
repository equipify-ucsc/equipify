<?php
/**
 * SQL for the `delivery_fee_rates` table: what Equipify charges to deliver, by
 * the district the equipment goes to.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class DeliveryFeeRateModel
{
    /** @return array{same_district_fee_lkr:string,other_district_fee_lkr:string}|null */
    public static function find(string $district): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT same_district_fee_lkr, other_district_fee_lkr
               FROM delivery_fee_rates WHERE district = :district'
        );
        $stmt->execute([':district' => $district]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }
}
