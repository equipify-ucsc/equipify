# PayHere sandbox integration

Owner: T.S.I. Peiris · Reviewer: S. Dishanthan · Week 1

What the Week 3 payment code has to do. Checked against PayHere's
[Checkout API](https://support.payhere.lk/api-&-mobile-sdk/checkout-api) and
[Sandbox](https://support.payhere.lk/sandbox-and-testing) pages on 24 December 2026.

## Set up the merchant (by hand, once)

1. Sign up at <https://sandbox.payhere.lk/merchant/sign-up>. It is separate from
   a live PayHere account.
2. Integrations → Add Domain/App → enter the domain → Request to Allow. Approval
   can take up to 24 hours.
3. Copy the **Merchant ID** (one per account) and the **Merchant Secret** (one
   per domain).
4. Put them in `backend/config/payhere_config.php`. It is git-ignored: **the
   secret must never be committed**, because anyone who has it can forge a
   successful payment.

```php
<?php
declare(strict_types=1);

const PAYHERE_MERCHANT_ID     = '...';
const PAYHERE_MERCHANT_SECRET = '...';
const PAYHERE_CHECKOUT_URL    = 'https://sandbox.payhere.lk/pay/checkout';
```

## The flow

```
page ── POST /payments/checkout ──► our API: creates a pending payment, returns the form fields
page ── submits a form ───────────► PayHere: the customer pays
PayHere ── POST notify_url ───────► our API: checks the signature, marks it paid
PayHere ── return_url ────────────► page: asks our API for the status and shows it
```

**Only the notify call may mark something paid.** `return_url` carries no
status, and anyone can open it.

## 1. Checkout form

`POST` these as a normal HTML form to `PAYHERE_CHECKOUT_URL`. All are required.

| Field | Value |
|---|---|
| `merchant_id` | from the config |
| `return_url`, `cancel_url` | `appUrl()` + the Payment page (`backend/config/app_config.php`) |
| `notify_url` | the public address of `/backend/api/payments/payhere/notify` |
| `order_id` | `payments.order_id`, e.g. `PAY-000123` |
| `items` | e.g. `Rental RQ-000042` |
| `currency`, `amount` | `LKR`, `payments.amount_lkr` |
| `first_name`, `last_name`, `email`, `phone`, `address`, `city`, `country` | the customer |
| `hash` | below |

```php
$amount = number_format($amountLkr, 2, '.', '');   // 124000.00, no thousands separator
$hash   = strtoupper(md5(
    PAYHERE_MERCHANT_ID . $orderId . $amount . 'LKR' . strtoupper(md5(PAYHERE_MERCHANT_SECRET))
));
```

Always make the hash on the server. Send exactly the same `amount` text in the form.

## 2. Notify callback

PayHere posts `merchant_id`, `order_id`, `payment_id`, `payhere_amount`,
`payhere_currency`, `status_code`, `md5sig`, `custom_1`, `custom_2`, `method`
and `status_message`. Card payments add a masked card number, the holder's name
and the expiry: do not store or log those.

> **Our API refuses this request today.** It arrives as
> `application/x-www-form-urlencoded`, and `api/index.php` answers 415 to every
> write that is not JSON. Week 3 must let exactly this one path through. That is
> safe because it uses no session and is protected by its signature. Read it from
> `$_POST`; `Router::jsonBody()` cannot.

```php
$expected = strtoupper(md5(
    PAYHERE_MERCHANT_ID . $_POST['order_id'] . $_POST['payhere_amount'] . $_POST['payhere_currency']
    . $_POST['status_code'] . strtoupper(md5(PAYHERE_MERCHANT_SECRET))
));
```

In this order:

1. Compare with `hash_equals($expected, $_POST['md5sig'])`. If it differs, answer
   400 and change nothing.
2. In a transaction, `SELECT … FROM payments WHERE order_id = ? FOR UPDATE`.
   Unknown order: 404.
3. Check that the merchant id, amount and `LKR` match the row. The signature
   proves who sent it, not that it is the amount we asked for.
4. Already `paid`, and this is not a chargeback? Answer 200 and stop. PayHere may
   call more than once.
5. Update the payment. If the new status is `paid`, then in the **same**
   transaction: rental → `paid`, deposit `hold`, both invoices,
   `DeliveryService::createFromRental()`, and notify both parties.
6. Answer 200.

| `status_code` | Means | `payments.status` |
|---:|---|---|
| 2 | success | `paid` |
| 0 | pending | `pending` |
| -1 | cancelled | `cancelled` |
| -2 | failed | `failed` |
| -3 | charged back | `charged_back` |

**Paid after the deadline.** The money can arrive when `pay_by` has passed and
the rental has already `expired`. Record the payment as `paid`, because it is,
but leave the rental expired and alert the admins to refund it.

## 3. Testing

| Card | Success | Insufficient funds | Limit exceeded | Do not honor | Network error |
|---|---|---|---|---|---|
| Visa | 4916217501611292 | 4024007194349121 | 4929119799365646 | 4929768900837248 | 4024007120869333 |
| MasterCard | 5307732125531191 | 5459051433777487 | 5491182243178283 | 5388172137367973 | 5237980565185003 |
| AMEX | 346781005510225 | 370787711978928 | 340701811823469 | 374664175202812 | 373433500205887 |

Any name, CVV and future expiry date work. Every other card number fails.

### On localhost

PayHere's servers cannot reach `localhost`, so the notify call never arrives.
Send it yourself, correctly signed. Save this **outside the web folder**, or as a
command-line tool in `backend/tools/`:

```php
<?php
// php simulate_notify.php PAY-000123 124000.00 [status_code]
if (PHP_SAPI !== 'cli') { exit; }
require 'C:/xampp/htdocs/equipify/backend/config/payhere_config.php';

[, $orderId, $amount] = $argv;
$status = $argv[3] ?? '2';
$fields = [
    'merchant_id' => PAYHERE_MERCHANT_ID, 'order_id' => $orderId,
    'payment_id' => 'TEST' . time(), 'payhere_amount' => $amount, 'payhere_currency' => 'LKR',
    'status_code' => $status, 'method' => 'TEST', 'status_message' => 'Simulated',
    'custom_1' => '', 'custom_2' => '',
    'md5sig' => strtoupper(md5(PAYHERE_MERCHANT_ID . $orderId . $amount . 'LKR' . $status
        . strtoupper(md5(PAYHERE_MERCHANT_SECRET)))),
];
echo file_get_contents('http://localhost/equipify/backend/api/payments/payhere/notify', false,
    stream_context_create(['http' => [
        'method' => 'POST', 'ignore_errors' => true,
        'header' => 'Content-Type: application/x-www-form-urlencoded',
        'content' => http_build_query($fields),
    ]]));
```

Cases to try: the same call twice, a wrong amount, a wrong signature, each status
code, and a payment after `pay_by`. For the demo a public tunnel to localhost can
receive the real callback; set `notify_url` to the tunnel's address.
