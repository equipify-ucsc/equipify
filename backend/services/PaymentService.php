<?php
/**
 * Taking a payment through PayHere (docs/payhere-integration.md):
 *
 *   startRentalCheckout()     a pending payment and the form for PayHere
 *   startExtensionCheckout()  the same for the extra days of an extension
 *   recordNotify()            PayHere's signed report, the only thing that can
 *                             mark a payment, and with it the rental, as paid
 *
 * Owner: T.S.I. Peiris (payments core).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app_config.php';
require_once __DIR__ . '/../models/DepositLedgerModel.php';
require_once __DIR__ . '/../models/PaymentModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/DeliveryService.php';
require_once __DIR__ . '/InvoiceService.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/PayHereGateway.php';
require_once __DIR__ . '/PricingService.php';
require_once __DIR__ . '/RentalChangeService.php';
require_once __DIR__ . '/RentalService.php';

final class PaymentService
{
    /** Results of recordNotify(). */
    public const RECORDED      = 'recorded';
    public const UNKNOWN_ORDER = 'unknown_order';
    public const MISMATCH      = 'mismatch';

    /** PayHere's status_code => payments.status. */
    public const STATUS_CODES = [
        '2'  => 'paid',
        '0'  => 'pending',
        '-1' => 'cancelled',
        '-2' => 'failed',
        '-3' => 'charged_back',
    ];

    /**
     * Every try is a payment of its own, so if somebody pays in two tabs, both
     * payments are on record.
     *
     * @param array<string,mixed> $rental a RentalModel::findForCustomer row that is waiting for payment
     * @param array{full_name:string,email:string,phone:string,address:string,city:string} $payer
     * @return array{order_id:string,action:string,fields:array<string,string>}
     */
    public static function startRentalCheckout(array $rental, array $payer): array
    {
        $split = PricingService::commission((float) $rental['rental_fee_lkr'], 'rental_commission_pct');
        return self::startCheckout(
            static fn (): string => PaymentModel::insertForRental($rental, $split),
            (string) $rental['total_lkr'],
            'Rental ' . $rental['rental_ref'],
            appUrl() . '/frontend/Customer/Payment/index.html?rental=' . (int) $rental['rental_id'],
            $payer
        );
    }

    /**
     * @param array<string,mixed> $rental a RentalModel::findForCustomer row
     * @param array<string,mixed> $change its approved extension, waiting for payment
     * @param array{full_name:string,email:string,phone:string,address:string,city:string} $payer
     * @return array{order_id:string,action:string,fields:array<string,string>}
     */
    public static function startExtensionCheckout(array $rental, array $change, array $payer): array
    {
        $split = PricingService::commission((float) $change['amount_difference_lkr'], 'rental_commission_pct');
        return self::startCheckout(
            static fn (): string => PaymentModel::insertForExtension($rental, $change, $split),
            (string) $change['amount_difference_lkr'],
            'Extension of rental ' . $rental['rental_ref'],
            appUrl() . '/frontend/Customer/Change%20Dates/index.html?rental=' . (int) $rental['rental_id'],
            $payer
        );
    }

    /**
     * @param callable():string $insert adds the pending payment and returns its order id
     * @param string            $page   where PayHere sends the customer back to
     * @param array<string,string> $payer
     * @return array{order_id:string,action:string,fields:array<string,string>}
     */
    private static function startCheckout(callable $insert, string $amountLkr, string $items, string $page, array $payer): array
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            $orderId = $insert();
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            throw $e;
        }

        return ['order_id' => $orderId] + PayHereGateway::checkoutForm([
            'order_id'   => $orderId,
            'amount_lkr' => $amountLkr,
            'items'      => $items,
            'return_url' => $page . '&order=' . $orderId,
            'cancel_url' => $page . '&cancelled=1',
        ], $payer);
    }

    /**
     * Records a notify call whose signature has been checked. PayHere may send
     * the same one more than once; only the first changes anything.
     *
     * @param array<string,string> $post
     * @return string RECORDED, or why nothing was changed
     */
    public static function recordNotify(array $post): string
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            $payment = PaymentModel::lockByOrder($post['order_id']);
            if ($payment === null) {
                $db->rollBack();
                return self::UNKNOWN_ORDER;
            }
            // The signature proves who sent this, not that it is what we asked for.
            if (!PayHereGateway::isOurMerchant($post['merchant_id'])
                || $post['payhere_currency'] !== PayHereGateway::CURRENCY
                || !is_numeric($post['payhere_amount'])
                || PayHereGateway::amount($post['payhere_amount']) !== PayHereGateway::amount((string) $payment['amount_lkr'])
            ) {
                $db->rollBack();
                return self::MISMATCH;
            }
            self::apply($payment, $post);
            $db->commit();
            return self::RECORDED;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @param array<string,mixed>  $payment the locked payments row
     * @param array<string,string> $post
     */
    private static function apply(array $payment, array $post): void
    {
        $from = (string) $payment['status'];
        $to   = self::STATUS_CODES[$post['status_code']];

        if ($from === 'charged_back' || ($from === 'paid' && $to !== 'charged_back')) {
            // Settled already. The one thing worth knowing is a second charge:
            // the same form sent to PayHere twice.
            if ($to === 'paid' && $post['payment_id'] !== $payment['payhere_payment_id']) {
                NotificationService::notifyAdmins(
                    'system',
                    'Order paid twice',
                    $payment['order_id'] . ' was paid again as PayHere payment ' . $post['payment_id'] . ' (LKR '
                        . self::money($payment) . '). Refund it in PayHere.'
                );
            }
            return;
        }

        PaymentModel::recordResult(
            (int) $payment['payment_id'],
            $to,
            (int) $post['status_code'],
            self::textOrNull($post['payment_id'], 50),
            self::textOrNull($post['method'], 20),
            self::textOrNull($post['status_message'], 255)
        );

        if ($to === 'paid') {
            self::confirm($payment);
        } elseif ($to === 'charged_back') {
            NotificationService::notifyAdmins(
                'system',
                'Payment charged back',
                $payment['order_id'] . ' (LKR ' . self::money($payment) . ') was charged back by the customer\'s bank.'
            );
        } elseif ($to === 'failed' && $from !== 'failed') {
            self::tellPayerItFailed($payment);
        }
    }

    /** Everything that follows from something being paid. @param array<string,mixed> $payment */
    private static function confirm(array $payment): void
    {
        switch ($payment['purpose']) {
            case 'rental':
                self::confirmRental($payment);
                return;
            case 'extension':
                self::confirmExtension($payment);
                return;
        }
        throw new LogicException('Nothing handles a paid ' . $payment['purpose'] . ' yet.');
    }

    /** @param array<string,mixed> $payment */
    private static function confirmExtension(array $payment): void
    {
        $rentalId   = (int) $payment['rental_id'];
        $customerId = (int) $payment['payer_id'];
        $applied    = RentalChangeService::applyPaid((int) $payment['change_request_id'], $customerId);
        $rental     = (array) RentalModel::findForCustomer($rentalId, $customerId);
        if (!$applied) {
            self::paidForNothing($payment, $rental);
            return;
        }

        $invoiceId = InvoiceService::issueFor($payment);
        $end       = (new DateTimeImmutable((string) $rental['end_date']))->format('j M');
        NotificationService::notify(
            $customerId,
            'payment',
            'Extension confirmed',
            $rental['rental_ref'] . ': we received LKR ' . self::money($payment) . '. You can keep ' . $rental['title']
                . ' until ' . $end . '. The invoice is ready to view and print.',
            '../Invoice/index.html?invoice=' . $invoiceId
        );
        NotificationService::notify(
            (int) $payment['payee_id'],
            'payment',
            'Extension paid',
            $rental['rental_ref'] . ': ' . ($rental['company_name'] ?? $rental['customer_name']) . ' paid to keep '
                . $rental['title'] . ' until ' . $end . '. You earn LKR '
                . number_format((float) $payment['payee_earning_lkr'], 2) . ' after commission.',
            '../Rental Requests/index.html?rental=' . $rentalId
        );
    }

    /** @param array<string,mixed> $payment */
    private static function confirmRental(array $payment): void
    {
        $rentalId = (int) $payment['rental_id'];
        $rental   = (array) RentalModel::findForCustomer($rentalId, (int) $payment['payer_id']);

        // No check of pay_by here: until the request has expired its dates are
        // still held, so money that arrives a moment late still confirms it.
        if (!RentalService::markPaid($rental)) {
            self::paidForNothing($payment, $rental);
            return;
        }

        $invoiceId = InvoiceService::issueFor($payment);
        if ((float) $payment['deposit_lkr'] > 0) {
            DepositLedgerModel::hold($rentalId, (int) $payment['payment_id'], (string) $payment['deposit_lkr']);
        }
        DeliveryService::createFromRental($rentalId);

        NotificationService::notify(
            (int) $payment['payer_id'],
            'payment',
            'Payment received',
            $rental['rental_ref'] . ': we received LKR ' . self::money($payment) . ' for ' . $rental['title']
                . '. Your rental is confirmed. The invoice is ready to view and print.',
            '../Invoice/index.html?invoice=' . $invoiceId
        );
        NotificationService::notify(
            (int) $payment['payee_id'],
            'payment',
            'Rental paid',
            $rental['rental_ref'] . ': ' . ($rental['company_name'] ?? $rental['customer_name']) . ' paid for '
                . $rental['title'] . '. You earn LKR ' . number_format((float) $payment['payee_earning_lkr'], 2)
                . ' after commission.',
            '../Rental Requests/index.html?rental=' . $rentalId
        );
    }

    /**
     * The money arrived, but the request or the extension had already expired or
     * was paid with another order. It stays on record as paid, and an admin
     * refunds it.
     *
     * @param array<string,mixed> $payment
     * @param array<string,mixed> $rental
     */
    private static function paidForNothing(array $payment, array $rental): void
    {
        $what = $payment['order_id'] . ' (LKR ' . self::money($payment) . ') for ' . $rental['rental_ref'];
        NotificationService::notifyAdmins(
            'system',
            'Payment to refund',
            $what . ' arrived when the rental was no longer waiting for payment. Refund it in PayHere.'
        );
        NotificationService::notify(
            (int) $payment['payer_id'],
            'payment',
            'Payment will be refunded',
            $what . ' arrived when the rental was no longer waiting for payment, so it was not used. '
                . 'Our team will refund it.',
            '../Payment History/index.html'
        );
    }

    /** @param array<string,mixed> $payment */
    private static function tellPayerItFailed(array $payment): void
    {
        $rental = (array) RentalModel::findForCustomer((int) $payment['rental_id'], (int) $payment['payer_id']);
        $extension = $payment['purpose'] === 'extension';
        if ($extension) {
            $change  = (array) RentalChangeModel::findForCustomer((int) $payment['change_request_id'], (int) $payment['payer_id']);
            $waiting = $change['status'] === 'approved' && $change['applied_at'] === null;
            $payBy   = $change['pay_by'];
        } else {
            $waiting = ($rental['status'] ?? null) === 'agreement_signed';
            $payBy   = $rental['pay_by'] ?? null;
        }
        if (!$waiting) {
            return;
        }
        NotificationService::notify(
            (int) $payment['payer_id'],
            'payment',
            'Payment failed',
            $rental['rental_ref'] . ': your payment of LKR ' . self::money($payment) . ' for '
                . ($extension ? 'the extension of ' : '') . $rental['title']
                . ' did not go through. You can try again until the end of '
                . (new DateTimeImmutable((string) $payBy))->format('j M') . '.',
            ($extension ? '../Change Dates' : '../Payment') . '/index.html?rental=' . (int) $payment['rental_id']
        );
    }

    /** @param array<string,mixed> $payment */
    private static function money(array $payment): string
    {
        return number_format((float) $payment['amount_lkr'], 2);
    }

    private static function textOrNull(string $value, int $max): ?string
    {
        $value = trim($value);
        return $value === '' ? null : mb_substr($value, 0, $max, 'UTF-8');
    }
}
