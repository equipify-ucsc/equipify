# Pricing and commission rules

Owner: T.S.I. Peiris · Reviewer: S. Dishanthan · Week 1

What the customer pays, what the payee earns and where the deposit goes.
`PricingService` (Week 3) is the only place that does this arithmetic. The
rental price itself is fixed in [the rental contract](rental-api-contract.md), A.4.

## What the customer pays for a rental

```
rental_fee_lkr   = daily_rate_lkr × days × units          days = end_date − start_date
delivery_fee_lkr = platform_delivery ? fee table : 0
deposit_lkr      = equipment.deposit_lkr × units
total_lkr        = rental_fee_lkr + delivery_fee_lkr + deposit_lkr
```

**Delivery fee.** Look up `delivery_fee_rates` (048) by the district the
equipment is delivered **to**. Use `same_district_fee_lkr` if the listing is in
that district and `other_district_fee_lkr` if not. It is charged once per
rental, not per unit. Without a delivery district (the price preview), use the
listing's own.

**Return delivery.** There is no separate fee: `total_lkr` is fixed when the
request is placed, and the customer chooses how to return the equipment only
afterwards. This also holds for a customer who picked it up themselves.

## What the payee earns

```
commission_lkr    = round(base_amount_lkr × commission_pct ÷ 100, 2)
payee_earning_lkr = base_amount_lkr − commission_lkr
```

| `purpose` | Base amount | Commission | Payee |
|---|---|---|---|
| `rental` | the rental fee only | `rental_commission_pct` | renting party |
| `extension` | extra days × daily rate × units | `rental_commission_pct` | renting party |
| `late_fee` | the late fee | `rental_commission_pct` | renting party |
| `job` | the agreed job price | `job_commission_pct` | freelance worker |

- The customer never sees or pays a commission. It comes out of the payee's share.
- **No commission on the delivery fee**, which is Equipify's own income, or on
  **the deposit**, which is the customer's money.
- The percentage is copied onto the payment, so changing the setting only
  affects later payments.

### Example

A loader at LKR 12,000 a day, 7 days, 1 unit, delivered from Gampaha to Colombo,
deposit 25,000, commission 8%.

| Customer pays | LKR | Renting party earns | LKR |
|---|---:|---|---:|
| Rental fee | 84,000 | Rental fee | 84,000 |
| Delivery fee | 15,000 | Commission, 8% | −6,720 |
| Deposit | 25,000 | | |
| **Total** | **124,000** | **Earnings** | **77,280** |

Equipify keeps 6,720 + 15,000 and holds the 25,000.

## Afterwards

- **Late fee:** `daily_rate_lkr × late_fee_pct_of_daily_rate ÷ 100 × units` for
  each day or part of a day after the rental becomes `overdue`. It builds up in
  `rentals.late_fee_lkr`, is never added to `total_lkr`, and is a payment of its own.
- **Extension:** extra days × the daily rate the rental was booked at × units, a
  payment of its own (`purpose` `extension`). Once it is paid, it is added to the
  rental's `rental_fee_lkr` and `total_lkr`.
- **Early return:** unused days × daily rate × units, refunded in full. It is
  recorded as a negative `rental_change_requests.amount_difference_lkr` and taken
  off the rental's `rental_fee_lkr` and `total_lkr`. The sandbox moves no money, so
  this is a record only: the admins are told to refund it. The commission on the
  first payment is not recalculated.
- **Deposit:** `deposit_ledger` (052) gets a `hold` when the rental is paid, then
  - no damage: a `release` of all of it to the customer;
  - a settled claim: a `capture` of `damage_claims.awarded_lkr` to the renting
    party and a `release` of the rest. An award cannot be more than is held.

  Captures carry no commission.

## Calculating in PHP

Money is `DECIMAL(10,2)`. Round to 2 decimals after each line above, not only at
the end, and work out the earnings by subtraction. The CHECKs on `payments` (050)
refuse a row whose parts do not add up to the cent.

## To confirm with the team

These are seeded as proposals. An admin can change them later without code.

| Setting | Seeded | Where it comes from |
|---|---|---|
| `job_commission_pct` | 8% | the freelancer invoice page already shows 8% |
| `rental_commission_pct` | 8% | proposal: the same as jobs |
| `late_fee_pct_of_daily_rate` | 150% | proposal: a late day should cost more than a booked one |
| Delivery, other district | LKR 15,000 | what the pages hard-code today |
| Delivery, same district | LKR 10,000 | proposal |

Also still open: whether Equipify should charge for collecting equipment that the
customer had picked up themselves (free today, see Return delivery). And the deposit is **per unit** here, as the rental contract
proposes, but the pages show it once per rental.
