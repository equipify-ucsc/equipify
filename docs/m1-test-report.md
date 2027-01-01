# Milestone M1: end-to-end test

Owner: K.W.P.N. Vidmantha · Week 4 · Run on 29 December 2026

Run on a separate database built from `schema/001`–`059` and `demo_full.sql`,
with the demo accounts. PayHere's own page was not part of it: there is no
sandbox merchant yet, so its confirmation was sent with a correct signature
instead, as `backend/tools/simulate_notify.php` does.

## The chain

| Step | Result |
|---|---|
| Customer places a request; the renting party is told | Pass |
| Renting party accepts; the agreement is written | Pass |
| Customer signs with the emailed code | Pass |
| Checkout form with the right amount and hash | Pass |
| PayHere's confirmation marks the rental paid | Pass |
| Deposit held, two invoices, commission recorded | Pass |
| Customer sees the invoice, the payment and the Upcoming card | Pass |
| Delivery request reaches the area manager (API and notification) | Pass |
| Area manager assigns a vehicle and a person | **Not built** (bug 1) |

Each step above that passed also stored its notification and email.

## Payment cases

| Case | Expected | Result |
|---|---|---|
| Same confirmation four times, at once | paid once, one of everything | Pass |
| Wrong signature, amount, currency or status code | 400, nothing changes | Pass |
| Unknown order | 404 | Pass |
| Failed, then paid | customer told once, can pay again | Pass |
| Cancelled on PayHere | still payable | Pass |
| Paid in two tabs | one confirms, the other is flagged for a refund | Pass |
| Money arrives after the request expired | stays expired, flagged for a refund | Pass |
| Charged back | recorded, admins told | Pass |
| Somebody else's rental, payment or invoice | 404 | Pass |

## Bugs and open points

| # | What | Owner |
|---|---|---|
| 1 | The Delivery Assignments page is static, and there is no `POST /area-manager/deliveries/{id}/assign`. M1 is not complete without it. **Fixed in Week 5** (K.W.P.N. Vidmantha). | Dishanthan |
| 2 | Not yet tried against PayHere's real sandbox: needs a merchant account and `payhere_config.php`. | Peiris |
| 3 | Fixed: `demo_full.sql` could not be run again once a demo rental had been paid. | Vidmantha |
