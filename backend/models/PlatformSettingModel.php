<?php
/**
 * SQL for the `platform_settings` table: the numbers an admin can change
 * without a code change. The keys are listed in schema/049.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class PlatformSettingModel
{
    /** @throws RuntimeException for a key the migration never seeded */
    public static function value(string $key): float
    {
        $stmt = getDbConnection()->prepare(
            'SELECT setting_value FROM platform_settings WHERE setting_key = :key'
        );
        $stmt->execute([':key' => $key]);
        $value = $stmt->fetchColumn();
        if ($value === false) {
            throw new RuntimeException('Missing platform setting: ' . $key);
        }
        return (float) $value;
    }
}
