<?php
/**
 * The digital rental agreement: writes it when a request is accepted, and
 * handles the one-time code the customer signs it with. Changing the rental's
 * status along with it is RentalService's job (accept() and sign()).
 *
 * The rules and the wording are docs/rental-agreement-template.md. The text is
 * plain text made from names and addresses people typed, so pages must show it
 * with textContent.
 *
 * Owner of the generator: K.T.D. Rangajeewa. Owner of the signing: K.W.P.N. Vidmantha.
 */

declare(strict_types=1);

require_once __DIR__ . '/../core/Mailer.php';
require_once __DIR__ . '/../models/PlatformSettingModel.php';
require_once __DIR__ . '/../models/RentalAgreementModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/EmailTemplates.php';
require_once __DIR__ . '/PricingService.php';

final class AgreementService
{
    /** Results of checkCode(). */
    public const CODE_OK     = 'ok';
    public const CODE_WRONG  = 'wrong';
    public const CODE_NONE   = 'none';
    public const CODE_LOCKED = 'locked';

    private const OTP_TTL_MINUTES  = 10;
    private const OTP_MAX_ATTEMPTS = 5;

    /**
     * New wording is a new version: change both together, and never reuse a
     * version number. Agreements already made keep their own text.
     */
    private const TEMPLATE_VERSION = 'v1';

    private const TEMPLATE = <<<'TEXT'
EQUIPMENT RENTAL AGREEMENT
Reference: {{rental_ref}}
Date: {{agreement_date}}

1. PARTIES
   Owner:    {{owner_name}} (business registration {{owner_reg_no}})
             {{owner_address}}
   Customer: {{customer_name}}
             {{customer_address}}
   Equipify runs the platform on which this agreement is made. It collects the
   payment, holds the deposit and, where chosen, delivers the equipment. It is
   not the owner of the equipment.

2. EQUIPMENT
   {{equipment_title}}
   Serial number: {{serial_no}}
   Units: {{units}}
   Listed condition: {{condition_grade}}

3. RENTAL PERIOD
   From {{start_date}} to {{end_date}}: {{days}} day(s) charged.

4. HANDOVER
   [platform_delivery] Equipify delivers the equipment on {{handover_date}} to:
   [platform_delivery] {{delivery_address}}
   [self_pickup] The Customer collects the equipment on {{handover_date}} from:
   [self_pickup] {{pickup_address}}
   Before the handover the Owner records the condition of the equipment, with
   photos, and the Customer confirms that record. The rental becomes active when
   the Customer's one-time handover code is entered.

5. PRICE AND PAYMENT
   Daily rate, per unit:   {{daily_rate}}
   Rental fee:             {{rental_fee}}
   Delivery fee:           {{delivery_fee}}
   Refundable deposit:     {{deposit}}
   Total to pay:           {{total}}
   The Customer signs this agreement and pays the total through Equipify by
   {{pay_by}}. If not, the request expires and neither party owes the other
   anything.

6. DEPOSIT
   Equipify holds the deposit during the rental. It is returned in full when the
   post-return inspection finds no new damage. It may be used, in whole or in
   part, only for a damage claim under clause 9 or a late return under clause 8.

7. USE AND CARE
   The Customer agrees to
   a) use the equipment only for its intended purpose, safely and within the law;
   b) let only competent people operate it;
   c) not lend, rent out, sell or alter it; and
   d) report any breakdown, damage, loss or theft to the Owner without delay.
   The Owner agrees to hand over equipment that matches its listing and is fit
   for use.

8. RETURN AND LATE RETURN
   The Customer returns the equipment by {{end_date}}, personally or through
   Equipify's return delivery. The return is complete when the return code is
   entered.
   Equipment not returned within {{return_grace_hours}} hours after the end date
   is overdue. From then on:
   a) a late fee of {{late_fee_per_day}} is added for each day or part of a day;
   b) after {{overdue_block_days}} days the Customer cannot place new rentals;
   c) after {{overdue_capture_days}} days Equipify may pay the deposit to the
      Owner and suspend the Customer's account.
   Paying a late fee does not extend the rental. An extension must be requested
   on the platform and approved by the Owner before the end date.

9. DAMAGE
   After the return the Owner inspects the equipment and may claim the repair
   cost of damage that is not in the record made before handover. Normal wear is
   not damage. The Customer may accept or dispute the claim. If it is disputed,
   Equipify compares both inspections and decides how the deposit is divided.

10. RECORDS AND SIGNATURE
   The Customer signs with a one-time code sent to their registered email
   address. Equipify stores the time, the account and the IP address of the
   signature with a SHA-256 fingerprint of this text, so any later change to it
   can be detected. The inspections, code entries, payments and messages on the
   platform are part of the record of this rental.

11. DISPUTES AND LAW
   The parties first try to settle a dispute through Equipify's complaint
   process. This agreement is governed by the laws of Sri Lanka.
TEXT;

    // ---------------------------------------------------------- generation

    /**
     * Writes the agreement of a rental that has just been accepted. Call it in
     * the transaction that accepts it, after pay_by has been set.
     */
    public static function createFor(int $rentalId): void
    {
        $body = self::render((array) RentalModel::findForAgreement($rentalId));
        RentalAgreementModel::insert($rentalId, self::TEMPLATE_VERSION, $body, hash('sha256', $body));
    }

    /** Whether the stored text is still exactly what was generated. @param array<string,mixed> $agreement */
    public static function isIntact(array $agreement): bool
    {
        return hash_equals((string) $agreement['body_sha256'], hash('sha256', (string) $agreement['body']));
    }

    /** @param array<string,mixed> $r a RentalModel::findForAgreement row */
    private static function render(array $r): string
    {
        // The file may have been checked out with Windows line endings, and the
        // fingerprint must not depend on that.
        $template = str_replace("\r\n", "\n", self::TEMPLATE);

        // Keep the lines for this handover method, without their marker.
        $other    = $r['logistics'] === 'self_pickup' ? 'platform_delivery' : 'self_pickup';
        $template = (string) preg_replace('/^ *\[' . $other . '\].*\n/m', '', $template);
        $template = str_replace('[' . $r['logistics'] . '] ', '', $template);

        $start  = new DateTimeImmutable((string) $r['start_date']);
        $end    = new DateTimeImmutable((string) $r['end_date']);
        $units  = (int) $r['units'];
        $values = [
            'rental_ref'           => $r['rental_ref'],
            'agreement_date'       => self::date('today'),
            'owner_name'           => $r['business_name'],
            'owner_reg_no'         => $r['business_reg_no'],
            'owner_address'        => $r['business_address'],
            'customer_name'        => $r['customer_name'],
            'customer_address'     => $r['customer_address'],
            'equipment_title'      => $r['title'],
            'serial_no'            => $r['serial_no'],
            'condition_grade'      => ucfirst((string) $r['condition_grade']),
            'units'                => $units,
            'start_date'           => self::date((string) $r['start_date']),
            'end_date'             => self::date((string) $r['end_date']),
            'days'                 => $start->diff($end)->days,
            'handover_date'        => $start->modify('-1 day')->format('j F Y'),
            'delivery_address'     => $r['delivery_address'] . ', ' . $r['delivery_district'],
            'pickup_address'       => $r['pickup_address'],
            'daily_rate'           => self::money($r['daily_rate_lkr']),
            'rental_fee'           => self::money($r['rental_fee_lkr']),
            'delivery_fee'         => self::money($r['delivery_fee_lkr']),
            'deposit'              => self::money($r['deposit_lkr']),
            'total'                => self::money($r['total_lkr']),
            'pay_by'               => self::date((string) $r['pay_by']),
            'return_grace_hours'   => PlatformSettingModel::value('return_grace_hours'),
            'overdue_block_days'   => PlatformSettingModel::value('overdue_block_days'),
            'overdue_capture_days' => PlatformSettingModel::value('overdue_capture_days'),
            'late_fee_per_day'     => self::money(PricingService::lateFeePerDay((float) $r['daily_rate_lkr'], $units)),
        ];

        // One pass over the template, so a name containing {{...}} stays as it
        // was typed. Line breaks become spaces: an address must not be able to
        // look like another clause.
        return (string) preg_replace_callback('/\{\{(\w+)\}\}/', static function (array $m) use ($values): string {
            if (!array_key_exists($m[1], $values)) {
                throw new LogicException('The agreement template has an unknown placeholder: ' . $m[1]);
            }
            $text = trim((string) preg_replace('/\s+/u', ' ', (string) $values[$m[1]]));
            return $text === '' ? 'not stated' : $text;
        }, $template);
    }

    /** '5 November 2026' */
    private static function date(string $date): string
    {
        return (new DateTimeImmutable($date))->format('j F Y');
    }

    /** 'LKR 124,000.00' @param float|string $amount */
    private static function money($amount): string
    {
        return 'LKR ' . number_format((float) $amount, 2, '.', ',');
    }

    // ------------------------------------------------------------- signing

    /**
     * Emails the customer a new 6-digit code. Only its hash is stored.
     *
     * @param array<string,mixed> $agreement a RentalAgreementModel row
     * @return bool false when it is too soon for another one (see saveOtp)
     */
    public static function sendCode(array $agreement, string $rentalRef, string $email): bool
    {
        $code  = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $saved = RentalAgreementModel::saveOtp(
            (int) $agreement['agreement_id'],
            hash('sha256', $code),
            self::OTP_TTL_MINUTES,
            self::OTP_MAX_ATTEMPTS
        );
        if (!$saved) {
            return false;
        }

        Mailer::send(
            $email,
            'Your code to sign rental agreement ' . $rentalRef,
            EmailTemplates::signingCode($rentalRef, $code, self::OTP_TTL_MINUTES)
        );
        return true;
    }

    /**
     * Checks a code the customer entered. Every call uses up a guess, right or
     * wrong.
     *
     * @param array<string,mixed> $agreement a RentalAgreementModel row
     * @return string one of the CODE_ constants
     */
    public static function checkCode(array $agreement, string $code): string
    {
        $rentalId = (int) $agreement['rental_id'];
        $counted  = RentalAgreementModel::takeOtpAttempt((int) $agreement['agreement_id'], self::OTP_MAX_ATTEMPTS);

        // Read again: the code may have been replaced since $agreement was read.
        $current = (array) RentalAgreementModel::findByRental($rentalId);
        if ($counted && hash_equals((string) $current['otp_hash'], hash('sha256', $code))) {
            return self::CODE_OK;
        }
        if (self::isLocked($current)) {
            return self::CODE_LOCKED;
        }
        return $counted ? self::CODE_WRONG : self::CODE_NONE;
    }

    /** All guesses are used up and the code has not run out yet. @param array<string,mixed> $agreement */
    public static function isLocked(array $agreement): bool
    {
        return $agreement['otp_expires_at'] !== null
            && (int) $agreement['otp_attempts'] >= self::OTP_MAX_ATTEMPTS
            && new DateTimeImmutable((string) $agreement['otp_expires_at']) > new DateTimeImmutable();
    }
}
