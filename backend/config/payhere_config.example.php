<?php
/**
 * The PayHere sandbox merchant. Without this file the site works, but nobody
 * can pay: POST /payments/checkout answers 503.
 *
 * 1. Copy this file to payhere_config.php in the same folder (it is git-ignored).
 * 2. Put in the Merchant ID and the Merchant Secret of your sandbox account.
 *    How to get them: docs/payhere-integration.md.
 *
 * Never commit the secret: anyone who has it can forge a successful payment.
 */

declare(strict_types=1);

const PAYHERE_MERCHANT_ID     = '';
const PAYHERE_MERCHANT_SECRET = '';
const PAYHERE_CHECKOUT_URL    = 'https://sandbox.payhere.lk/pay/checkout';

/**
 * Where PayHere reports the result. '' = this site's own address, which PayHere
 * cannot reach on localhost: run backend/tools/simulate_notify.php instead, or
 * put a public tunnel here, e.g.
 * https://abc.example/equipify/backend/api/payments/payhere/notify
 */
const PAYHERE_NOTIFY_URL = '';
