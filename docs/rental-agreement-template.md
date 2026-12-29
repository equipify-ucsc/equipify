# Rental agreement template

Owner: K.T.D. Rangajeewa · Reviewer: K.W.P.N. Vidmantha · Week 1 draft · `template_version`: `v1`

`AgreementService` (Week 3) fills this in when a renting party accepts a request
and stores the result in `rental_agreements` (035). Its `TEMPLATE` constant is a
copy of the text below, so change both together.

This text was written from the rental contract and the pricing rules.
**Compare it with section 5.3 of the Interim Action Plan before Week 3**: that
document is not in the repository. It is student project text, not legal advice.

## Rules for the generator

- Fill every `{{placeholder}}` from the **rental row**, not the listing, where
  the rental has its own copy (rate, fees, deposit, addresses).
- The result is plain text. Show it with `textContent`, never as HTML: names and
  addresses are typed by users.
- `body_sha256` is `hash('sha256', $body)` of exactly the stored text, with `\n`
  line endings. Nothing may change `body` afterwards. The signature is printed
  below the text from the `signed_*` columns, not added to it.
- Dates read `5 November 2026`, money `LKR 124,000.00`.
- Changing the wording means a new version (`v2`). Agreements already made keep
  their text.
- Line breaks in a value become spaces, so nobody can type an address that looks
  like another clause. A missing value reads `not stated`.
- Lines marked `[platform_delivery]` or `[self_pickup]` are kept only for that
  `logistics` value, without the marker.

## Placeholders

| Placeholder | Source |
|---|---|
| `rental_ref` | `rentals.rental_ref` |
| `agreement_date` | the day it is generated |
| `customer_name` | `customers.company_name`, otherwise `users.full_name` |
| `customer_address` | `customers.billing_address`, otherwise `users.address_line` |
| `owner_name`, `owner_reg_no`, `owner_address` | `renting_parties.business_name`, `business_reg_no`, `business_address` |
| `equipment_title`, `serial_no`, `condition_grade` | `equipment` |
| `units`, `start_date`, `end_date` | `rentals` |
| `handover_date` | `start_date` − 1 day |
| `days` | `end_date` − `start_date` |
| `pickup_address` | `equipment.address` |
| `delivery_address` | `rentals.delivery_address`, `delivery_district` |
| `daily_rate`, `rental_fee`, `delivery_fee`, `deposit`, `total` | `rentals.*_lkr` |
| `pay_by` | `rentals.pay_by` |
| `return_grace_hours`, `overdue_block_days`, `overdue_capture_days` | `platform_settings` |
| `late_fee_per_day` | `daily_rate_lkr` × `late_fee_pct_of_daily_rate` ÷ 100 × `units` |

## Template

```text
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
```

Printed below the text once it is signed, from the `signed_*` columns:

```text
Signed electronically by {{customer_name}} on {{signed_at}} from {{signed_ip}}
Document fingerprint (SHA-256): {{body_sha256}}
```
