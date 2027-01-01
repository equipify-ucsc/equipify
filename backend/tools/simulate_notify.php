<?php
/**
 * Plays PayHere's part on localhost, where their servers cannot reach us: sends
 * a correctly signed notify call for an order.
 *
 *   php backend/tools/simulate_notify.php PAY-000123 124000.00 [status_code] [payment_id]
 *
 * status_code: 2 paid (default), 0 pending, -1 cancelled, -2 failed, -3 charged back.
 * Give the same payment_id twice to repeat a call exactly.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

require_once __DIR__ . '/../services/PayHereGateway.php';

if ($argc < 3 || !is_numeric($argv[2])) {
    exit("Usage: php simulate_notify.php ORDER_ID AMOUNT [status_code] [payment_id]\n");
}
if (!PayHereGateway::isConfigured()) {
    exit("Fill in backend/config/payhere_config.php first (see payhere_config.example.php).\n");
}

$orderId = $argv[1];
$amount  = PayHereGateway::amount($argv[2]);
$status  = $argv[3] ?? '2';
$fields  = [
    'merchant_id'      => PAYHERE_MERCHANT_ID,
    'order_id'         => $orderId,
    'payment_id'       => $argv[4] ?? 'TEST' . time() . random_int(100, 999),
    'payhere_amount'   => $amount,
    'payhere_currency' => PayHereGateway::CURRENCY,
    'status_code'      => $status,
    'method'           => 'TEST',
    'status_message'   => 'Simulated',
    'custom_1'         => '',
    'custom_2'         => '',
    'md5sig'           => PayHereGateway::sign($orderId . $amount . PayHereGateway::CURRENCY . $status),
];

$url   = appUrl() . '/backend/api/payments/payhere/notify';
$reply = file_get_contents($url, false, stream_context_create(['http' => [
    'method'        => 'POST',
    'ignore_errors' => true,
    'header'        => 'Content-Type: application/x-www-form-urlencoded',
    'content'       => http_build_query($fields),
]]));
echo ($http_response_header[0] ?? 'No answer from ' . $url) . "\n" . $reply . "\n";
