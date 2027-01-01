<?php
/**
 * Paying: the checkout form, PayHere's notify call, the customer's payment
 * history and the invoices. JSON shapes: docs/rental-api-contract.md, B.3.
 *
 * Checkout and notify belong to the payments core (T.S.I. Peiris); the history
 * and the invoice view to the customer pages (K.W.P.N. Vidmantha).
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/CustomerModel.php';
require_once __DIR__ . '/../models/InvoiceModel.php';
require_once __DIR__ . '/../models/PaymentModel.php';
require_once __DIR__ . '/../models/RentalChangeModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/../services/InvoiceService.php';
require_once __DIR__ . '/../services/PayHereGateway.php';
require_once __DIR__ . '/../services/PaymentService.php';
require_once __DIR__ . '/../services/RentalService.php';
require_once __DIR__ . '/RentalController.php';

final class PaymentController
{
    /** The only write that is not JSON: api/index.php lets it through. */
    public const NOTIFY_PATH = '/payments/payhere/notify';

    private const NOTIFY_FIELDS = [
        'merchant_id', 'order_id', 'payment_id', 'payhere_amount', 'payhere_currency',
        'status_code', 'md5sig', 'method', 'status_message',
    ];

    /**
     * POST /payments/checkout
     *   {purpose: 'rental', rental_id}
     *   {purpose: 'extension', change_request_id}
     */
    public static function checkout(array $params = []): void
    {
        $in      = Router::jsonBody();
        $purpose = $in['purpose'] ?? null;
        // Late fees and jobs have their own rows in `payments`, but no checkout yet.
        if ($purpose !== 'rental' && $purpose !== 'extension') {
            Response::error('Please fix the highlighted fields.', 422, [
                'purpose' => 'Only a rental or an extension can be paid for here.',
            ]);
        }

        RentalService::expireOverdueDeadlines();
        $change = $purpose === 'extension' ? self::payableExtension($in['change_request_id'] ?? null) : null;
        $rental = RentalController::customerRentalOr404(['id' => $change['rental_id'] ?? $in['rental_id'] ?? null]);
        if ($change === null && $rental['status'] !== 'agreement_signed') {
            Response::error(self::cannotPay((string) $rental['status']), 409);
        }
        if (!PayHereGateway::isConfigured()) {
            error_log('Payments are off: backend/config/payhere_config.php is missing or empty.');
            Response::error('Online payment is not set up on this server yet.', 503);
        }

        $payer = self::payer((int) Auth::userId());
        Response::ok($change === null
            ? PaymentService::startRentalCheckout($rental, $payer)
            : PaymentService::startExtensionCheckout($rental, $change, $payer), 201);
    }

    /**
     * This customer's approved, unpaid extension; 404 or 409 otherwise.
     *
     * @param mixed $id
     * @return array<string,mixed>
     */
    private static function payableExtension($id): array
    {
        $id     = filter_var($id, FILTER_VALIDATE_INT);
        $change = ($id === false || $id < 1) ? null : RentalChangeModel::findForCustomer($id, (int) Auth::userId());
        if ($change === null || $change['request_type'] !== RentalChangeService::EXTENSION) {
            Response::error('Extension not found.', 404);
        }
        if ($change['applied_at'] !== null) {
            Response::error('This extension is already paid.', 409);
        }
        if ($change['status'] !== 'approved') {
            Response::error($change['status'] === 'pending'
                ? 'The renting party has not answered this request yet.'
                : 'This extension is no longer waiting for payment.', 409);
        }
        return $change;
    }

    /** Who PayHere should expect. @return array{full_name:string,email:string,phone:string,address:string,city:string} */
    private static function payer(int $customerId): array
    {
        $user    = (array) UserModel::findById($customerId);
        $details = (array) CustomerModel::findDetails($customerId);
        return [
            'full_name' => (string) $user['full_name'],
            'email'     => (string) $user['email'],
            'phone'     => (string) $user['phone'],
            'address'   => (string) $details['billing_address'],
            'city'      => (string) ($user['district'] ?? 'Colombo'),
        ];
    }

    /**
     * POST /payments/payhere/notify, called by PayHere's server. There is no
     * session: the signature says who it is.
     */
    public static function notify(array $params = []): void
    {
        if (!PayHereGateway::isConfigured()) {
            Response::error('Online payment is not set up.', 503);
        }
        $post = [];
        foreach (self::NOTIFY_FIELDS as $field) {
            $post[$field] = is_string($_POST[$field] ?? null) ? $_POST[$field] : '';
        }

        if (!PayHereGateway::isSigned($post)) {
            error_log('PayHere notify with a wrong signature for order "' . substr($post['order_id'], 0, 40) . '".');
            Response::error('Wrong signature.', 400);
        }
        if (!isset(PaymentService::STATUS_CODES[$post['status_code']])
            || ($post['status_code'] === '2' && trim($post['payment_id']) === '')) {
            Response::error('Unknown status or missing payment id.', 400);
        }

        switch (PaymentService::recordNotify($post)) {
            case PaymentService::UNKNOWN_ORDER:
                Response::error('Unknown order.', 404);
                // no break: Response::error() ends the request
            case PaymentService::MISMATCH:
                error_log('PayHere notify does not match order ' . $post['order_id'] . '.');
                Response::error('The merchant, amount or currency does not match the order.', 400);
        }
        Response::ok();
    }

    /** GET /customer/payments */
    public static function index(array $params = []): void
    {
        $customerId = (int) Auth::userId();
        $page       = ListQuery::page();
        $perPage    = ListQuery::perPage();
        Response::ok(ListQuery::envelope(
            array_map([self::class, 'present'], PaymentModel::pageForPayer($customerId, $perPage, ($page - 1) * $perPage)),
            $page,
            $perPage,
            PaymentModel::countForPayer($customerId)
        ));
    }

    /** GET /customer/payments/{orderId}: how a checkout ended, for the page PayHere returns to. */
    public static function show(array $params = []): void
    {
        $row = PaymentModel::findForPayer((string) ($params['orderId'] ?? ''), (int) Auth::userId());
        if ($row === null) {
            Response::error('Payment not found.', 404);
        }
        Response::ok(self::present($row));
    }

    /** GET /invoices/{id}, for whoever it was issued to. */
    public static function invoice(array $params = []): void
    {
        $id  = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $row = ($id === false || $id < 1) ? null : InvoiceModel::findIssuedTo($id, (int) Auth::userId());
        if ($row === null) {
            Response::error('Invoice not found.', 404);
        }

        Response::ok([
            'invoice_id'     => (int) $row['invoice_id'],
            'invoice_no'     => $row['invoice_no'],
            'audience'       => $row['audience'],
            'issued_at'      => $row['issued_at'],
            'payer'          => ['name' => $row['payer_name'], 'address' => $row['payer_address']],
            'payee'          => ['name' => $row['payee_name'], 'address' => $row['payee_address']],
            'title'          => $row['title'],
            'rental'         => $row['rental_id'] === null ? null : [
                'rental_id'      => (int) $row['rental_id'],
                'rental_ref'     => $row['rental_ref'],
                'start_date'     => $row['start_date'],
                'end_date'       => $row['end_date'],
                'days'           => (new DateTimeImmutable((string) $row['start_date']))
                    ->diff(new DateTimeImmutable((string) $row['end_date']))->days,
                'units'          => (int) $row['units'],
                'daily_rate_lkr' => (float) $row['daily_rate_lkr'],
            ],
            'purpose'        => $row['purpose'],
            'order_id'       => $row['order_id'],
            'payment_status' => $row['payment_status'],
            'paid_at'        => $row['paid_at'],
            'method'         => $row['payhere_method'],
            'payhere_id'     => $row['payhere_payment_id'],
            'lines'          => InvoiceService::lines($row),
            'total_lkr'      => (float) $row['total_lkr'],
        ]);
    }

    /**
     * A payment as its payer sees it. The commission is not theirs to know, so
     * it is left out.
     *
     * @param array<string,mixed> $row a PaymentModel row
     * @return array<string,mixed>
     */
    private static function present(array $row): array
    {
        return [
            'order_id'         => $row['order_id'],
            'purpose'          => $row['purpose'],
            'status'           => $row['status'],
            // Paid, but too late to be used: see PaymentService::paidForNothing().
            'to_refund'        => $row['status'] === 'paid' && $row['invoice_id'] === null,
            'title'            => $row['title'],
            'payee_name'       => $row['payee_name'],
            'rental_id'        => $row['rental_id'] === null ? null : (int) $row['rental_id'],
            'rental_ref'       => $row['rental_ref'],
            'base_amount_lkr'  => (float) $row['base_amount_lkr'],
            'delivery_fee_lkr' => (float) $row['delivery_fee_lkr'],
            'deposit_lkr'      => (float) $row['deposit_lkr'],
            'amount_lkr'       => (float) $row['amount_lkr'],
            'method'           => $row['payhere_method'],
            'invoice_id'       => $row['invoice_id'] === null ? null : (int) $row['invoice_id'],
            'invoice_no'       => $row['invoice_no'],
            'created_at'       => $row['created_at'],
            'paid_at'          => $row['paid_at'],
        ];
    }

    private static function cannotPay(string $status): string
    {
        switch ($status) {
            case 'requested':
                return 'The renting party has not accepted this request yet.';
            case 'accepted':
                return 'Sign the rental agreement before you pay.';
            case 'expired':
                return 'This request has expired, so it can no longer be paid.';
            case 'rejected':
            case 'cancelled':
                return 'This request was ' . $status . ', so there is nothing to pay.';
        }
        return 'This rental is already paid.';
    }
}
