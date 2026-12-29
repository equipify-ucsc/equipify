<?php
/**
 * Plays the renting party's part until their condition-check form is built
 * (Week 5, Rangajeewa): records a pre-handover inspection for a paid rental, so
 * the customer has something to confirm and can get a handover code.
 *
 *   php backend/tools/simulate_inspection.php RQ-000042 [damage]
 *
 * With "damage", one item of the checklist has existing damage. The form will
 * call the same HandoverService::recordConditionCheck(); delete this file then.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}
date_default_timezone_set('Asia/Colombo');

require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../services/HandoverService.php';

if (preg_match('/\ARQ-(\d+)\z/', $argv[1] ?? '', $m) !== 1) {
    exit("Usage: php simulate_inspection.php RQ-000042 [damage]\n");
}
$found  = RentalModel::findForAgreement((int) $m[1]);
$rental = $found === null ? null : RentalModel::findForCustomer((int) $m[1], (int) $found['customer_id']);
if ($rental === null) {
    exit("There is no rental {$argv[1]}.\n");
}
if ($rental['status'] !== 'paid' || $rental['inspected_at'] !== null) {
    exit("{$argv[1]} is {$rental['status']}" . ($rental['inspected_at'] === null ? '' : ' and already inspected')
        . ". It has to be paid and not inspected yet.\n");
}

/** A plain coloured PNG, so the photo grid has something to show. @param int[] $rgb */
function placeholderPhoto(array $rgb): string
{
    $chunk = static fn (string $type, string $data): string =>
        pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data));
    $row = "\0" . str_repeat(pack('C3', ...$rgb), 320);
    return "\x89PNG\r\n\x1a\n" . $chunk('IHDR', pack('NNCCCCC', 320, 240, 8, 2, 0, 0, 0))
        . $chunk('IDAT', (string) gzcompress(str_repeat($row, 240))) . $chunk('IEND', '');
}

$damage    = ($argv[2] ?? '') === 'damage';
$checklist = [
    ['item' => 'Body and paint', 'ok' => !$damage, 'note' => $damage ? 'Scratch on the left side, about 20 cm' : ''],
    ['item' => 'Engine and fluids', 'ok' => true, 'note' => ''],
    ['item' => 'Controls and safety devices', 'ok' => true, 'note' => ''],
    ['item' => 'Attachments and accessories', 'ok' => true, 'note' => 'Bucket and manual included'],
];
$photos = [];
foreach (['Front' => [46, 64, 87], 'Left side' => [0, 108, 78]] as $caption => $rgb) {
    $photos[] = ['path' => Upload::store(['bytes' => placeholderPhoto($rgb), 'ext' => 'png']), 'caption' => $caption];
}

$done = HandoverService::recordConditionCheck($rental, $checklist, $damage, 'Recorded by simulate_inspection.php.', $photos);
echo $done ? "Condition check recorded for {$argv[1]}. The customer has been told.\n" : "Nothing was recorded.\n";
