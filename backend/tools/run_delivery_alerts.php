<?php
/** One scheduled pass. Requires an explicit database and both policy mappings. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require __DIR__.'/../services/DeliveryLateAlertService.php';

if (!getenv('EQUIPIFY_DB_NAME') || !DeliveryAlertPolicy::mappingsApproved()) {
    fwrite(STDERR, "Set the database, delivery deadline and manager mappings before running.\n");
    exit(2);
}
try {
    $summary = DeliveryLateAlertService::sweep();
    echo json_encode($summary, JSON_THROW_ON_ERROR)."\n";
    exit($summary['available'] ? 0 : 2);
} catch (Throwable $e) {
    fwrite(STDERR, "Delivery alert sweep failed. Check database access, migrations and alert settings.\n");
    exit(1);
}
