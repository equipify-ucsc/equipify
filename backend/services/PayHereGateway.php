<?php
/**
 * How we talk to PayHere: the signed checkout form, and checking that a notify
 * call really comes from them. Knows nothing about rentals or the database.
 * The rules are docs/payhere-integration.md.
 *
 * Owner: T.S.I. Peiris (payments core).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/app_config.php';

final class PayHereGateway
{
    public const CURRENCY = 'LKR';

    private const CONFIG = __DIR__ . '/../config/payhere_config.php';

    /** False until somebody has filled in payhere_config.php. */
    public static function isConfigured(): bool
    {
        if (is_file(self::CONFIG)) {
            require_once self::CONFIG;
        }
        return defined('PAYHERE_MERCHANT_ID') && PAYHERE_MERCHANT_ID !== ''
            && defined('PAYHERE_MERCHANT_SECRET') && PAYHERE_MERCHANT_SECRET !== '';
    }

    /**
     * The form the browser has to POST to PayHere.
     *
     * @param array{order_id:string,amount_lkr:string,items:string,return_url:string,cancel_url:string} $order
     * @param array{full_name:string,email:string,phone:string,address:string,city:string}              $payer
     * @return array{action:string,fields:array<string,string>}
     */
    public static function checkoutForm(array $order, array $payer): array
    {
        self::requireConfig();
        $amount = self::amount($order['amount_lkr']);

        // PayHere wants two names. Everything after the first word is the last
        // name, and somebody with one name has it in both.
        $names = preg_split('/\s+/u', trim($payer['full_name']), 2) ?: [''];

        return [
            'action' => PAYHERE_CHECKOUT_URL,
            'fields' => [
                'merchant_id' => (string) PAYHERE_MERCHANT_ID,
                'return_url'  => $order['return_url'],
                'cancel_url'  => $order['cancel_url'],
                'notify_url'  => self::notifyUrl(),
                'order_id'    => $order['order_id'],
                'items'       => $order['items'],
                'currency'    => self::CURRENCY,
                'amount'      => $amount,
                'first_name'  => $names[0],
                'last_name'   => $names[1] ?? $names[0],
                'email'       => $payer['email'],
                'phone'       => $payer['phone'],
                'address'     => $payer['address'],
                'city'        => $payer['city'],
                'country'     => 'Sri Lanka',
                'hash'        => self::sign($order['order_id'] . $amount . self::CURRENCY),
            ],
        ];
    }

    /**
     * Whether PayHere signed this notify call. Says who sent it, not that the
     * amount is the one we asked for: compare that with the payment.
     *
     * @param array<string,string> $post
     */
    public static function isSigned(array $post): bool
    {
        self::requireConfig();
        $expected = self::sign(
            $post['order_id'] . $post['payhere_amount'] . $post['payhere_currency'] . $post['status_code']
        );
        return hash_equals($expected, strtoupper($post['md5sig']));
    }

    public static function isOurMerchant(string $merchantId): bool
    {
        self::requireConfig();
        return hash_equals((string) PAYHERE_MERCHANT_ID, $merchantId);
    }

    public static function notifyUrl(): string
    {
        return defined('PAYHERE_NOTIFY_URL') && PAYHERE_NOTIFY_URL !== ''
            ? PAYHERE_NOTIFY_URL
            : appUrl() . '/backend/api/payments/payhere/notify';
    }

    /** '124000.00': no thousands separator, exactly as it is signed. */
    public static function amount(string $amountLkr): string
    {
        return number_format((float) $amountLkr, 2, '.', '');
    }

    /** The signature of a checkout form and of a notify call only differ in what is signed. */
    public static function sign(string $text): string
    {
        self::requireConfig();
        return strtoupper(md5(PAYHERE_MERCHANT_ID . $text . strtoupper(md5(PAYHERE_MERCHANT_SECRET))));
    }

    private static function requireConfig(): void
    {
        if (!self::isConfigured()) {
            throw new RuntimeException('backend/config/payhere_config.php is missing or empty.');
        }
    }
}
