<?php
/**
 * Plays the renting party's part of a return until their Week 6 pages are built
 * (Rangajeewa): takes the equipment back and records the post-return inspection.
 *
 *   php backend/tools/simulate_return.php RQ-000042                no new damage: the rental closes
 *   php backend/tools/simulate_return.php RQ-000042 damage 35000   a claim for LKR 35,000
 *
 * The customer chooses how to return it first. For a self return, this enters
 * their return code; for a platform return, the delivery person has to bring it
 * back first, on their Dashboard. The pages will call the same
 * HandoverService::enterCode() and ReturnService::recordInspection(); delete this
 * file then.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}
date_default_timezone_set('Asia/Colombo');

require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../services/HandoverService.php';
require_once __DIR__ . '/../services/ReturnService.php';

$ref    = $argv[1] ?? '';
$damage = ($argv[2] ?? '') === 'damage';
$cost   = (float) ($argv[3] ?? 0);
if (preg_match('/\ARQ-(\d+)\z/', $ref, $m) !== 1 || ($damage ? $cost <= 0 : isset($argv[2]))) {
    exit("Usage: php simulate_return.php RQ-000042 [damage 35000]\n");
}

/** @return array<string,mixed>|null */
function rentalNow(int $rentalId): ?array
{
    $found = RentalModel::findForAgreement($rentalId);
    return $found === null ? null : RentalModel::findForCustomer($rentalId, (int) $found['customer_id']);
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

$rental = rentalNow((int) $m[1]);
if ($rental === null) {
    exit("There is no rental {$ref}.\n");
}

if (in_array($rental['status'], ReturnService::WITH_CUSTOMER, true)) {
    if ($rental['return_logistics'] === null) {
        exit("The customer has not chosen how to return {$ref} yet.\n");
    }
    if ($rental['return_logistics'] === ReturnService::PLATFORM) {
        exit("Equipify collects {$ref}: the delivery person has to bring it back first.\n");
    }
    $code   = HandoverService::codeFor((int) $rental['rental_id'], HandoverService::RETURN);
    $result = HandoverService::enterCode($rental, HandoverService::RETURN, (string) ($code['code'] ?? ''), (int) $rental['owner_id']);
    if ($result !== HandoverService::CODE_OK) {
        exit("The return code of {$ref} does not work any more. The customer can get a new one.\n");
    }
    echo "Return code accepted: {$ref} is returned.\n";
    $rental = (array) rentalNow((int) $m[1]);
}
if (!ReturnService::canInspect($rental)) {
    exit("{$ref} is {$rental['status']} and cannot be inspected now: it is either inspected already, or not back yet.\n");
}

$checklist = [
    ['item' => 'Body and paint', 'ok' => !$damage, 'note' => $damage ? 'New dent on the rear panel' : ''],
    ['item' => 'Engine and fluids', 'ok' => true, 'note' => ''],
    ['item' => 'Controls and safety devices', 'ok' => true, 'note' => ''],
    ['item' => 'Attachments and accessories', 'ok' => true, 'note' => 'All back'],
];
$photos = [];
foreach (['Front' => [46, 64, 87], 'Rear panel' => $damage ? [163, 35, 31] : [0, 108, 78]] as $caption => $rgb) {
    $photos[] = ['path' => Upload::store(['bytes' => placeholderPhoto($rgb), 'ext' => 'png']), 'caption' => $caption];
}
$claim = $damage
    ? ['description' => 'New dent on the rear panel, which has to be replaced and repainted.', 'estimated_cost_lkr' => $cost]
    : null;

if (!ReturnService::recordInspection($rental, $checklist, 'Recorded by simulate_return.php.', $photos, $claim)) {
    exit("Nothing was recorded.\n");
}
echo $damage
    ? "Damage claim raised for {$ref}. The customer has been told.\n"
    : "No new damage: {$ref} is closed and the deposit is released.\n";
