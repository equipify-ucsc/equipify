# Availability rules

Owner: K.T.D. Rangajeewa · Reviewer: K.W.P.N. Vidmantha · Week 1

How `AvailabilityService` (Week 2) decides how many units of a listing are free.
Requests, acceptance, extensions, the calendar on the Detailed page and the date
filter on Browsing must all use this one rule.

## The rule

> **Units free on a day** = `equipment.quantity` − units rented that day − units blacked out that day
>
> **Units free for a period** = the lowest value of any day in the period

Count per day, not per overlap. Two bookings that both touch the period but not
each other never need two units at once, so adding up every overlapping booking
would turn customers away for nothing (example 3).

If the result is below zero, for example because the owner lowered the quantity
later, it is reported as 0.

### Which days a rental uses

A rental uses its units from the **handover day** (the day before `start_date`)
to `end_date`, both included. The same goes for the request being checked:

```
first day = start_date − 1
last day  = end_date
```

So the next rental can start two days after the previous one ends: back on the
12th, handed over on the 13th, starting on the 14th.

**Late or unchecked equipment is not free.** While a rental is `active`,
`overdue` or `returned`, its last day is `end_date` or today, whichever is later.

### What counts

| Source | Counts when |
|---|---|
| `rentals` | `status` is `accepted`, `agreement_signed`, `paid`, `active`, `overdue` or `returned` ("holds stock" in [the rental contract](rental-api-contract.md), A.1) |
| `rental_change_requests` | an approved extension that is not paid yet: the days it adds, for the rental's units |
| `equipment_blackouts` | always; `start_date` to `end_date`, both included, `units_blocked` units |

A `requested` rental does **not** hold stock, so several customers can ask for
the same dates. The first one accepted gets them.

A listing whose `status` is not `available` has 0 units free, whatever the dates.
The owner only sets `available` or `maintenance`. "On rent" is not a status (063): it
is an available listing whose units are all in use today.

The query in "The algorithm" below is the Week 1 version. `AvailabilityModel` has
the current one, with the extensions.

## The algorithm

```php
/** The most units free on every day from $from to $to (YYYY-MM-DD, both included). */
function unitsFree(PDO $db, int $equipmentId, string $from, string $to, ?int $ignoreRentalId = null): int
{
    $stmt = $db->prepare('SELECT quantity, status FROM equipment WHERE equipment_id = ?');
    $stmt->execute([$equipmentId]);
    $listing = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($listing === false || $listing['status'] !== 'available') {
        return 0;
    }

    $stmt = $db->prepare(
        "SELECT * FROM (
             SELECT start_date - INTERVAL 1 DAY AS first_day,
                    IF(status IN ('active', 'overdue', 'returned'),
                       GREATEST(end_date, CURDATE()), end_date) AS last_day,
                    units
               FROM rentals
              WHERE equipment_id = ?
                AND status IN ('accepted', 'agreement_signed', 'paid', 'active', 'overdue', 'returned')
                AND rental_id <> ?
             UNION ALL
             SELECT start_date, end_date, units_blocked
               FROM equipment_blackouts
              WHERE equipment_id = ?
         ) AS used
         WHERE first_day <= ? AND last_day >= ?"
    );
    $stmt->execute([$equipmentId, $ignoreRentalId ?? 0, $equipmentId, $to, $from]);
    $used = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Use can only go up on a day something begins, so those are the only
    // days (plus the first) that can be the busiest.
    $busiest = 0;
    foreach (array_merge([$from], array_column($used, 'first_day')) as $day) {
        $day   = max($day, $from);
        $units = 0;
        foreach ($used as $u) {
            if ($u['first_day'] <= $day && $u['last_day'] >= $day) {
                $units += (int) $u['units'];
            }
        }
        $busiest = max($busiest, $units);
    }
    return max(0, (int) $listing['quantity'] - $busiest);
}
```

A rental request for `start_date` to `end_date` calls it with
`from = start_date − 1` and `to = end_date`.

## Examples

A listing with **2 units**.

| # | Already there | Request | Free | Why |
|---|---|---|---|---|
| 1 | nothing | 10–15 Mar, 2 units | 2 | |
| 2 | accepted 10–15 Mar, 1 unit | 12–20 Mar | 1 | they overlap 11–15 Mar |
| 3 | accepted 5–9 Mar and accepted 14–20 Mar, 1 unit each | 8–16 Mar | 1 | never both on the same day |
| 4 | accepted 5–12 Mar, 2 units | 13–16 Mar | 0 | handover on the 12th, still in use |
| 5 | accepted 5–12 Mar, 2 units | 14–16 Mar | 2 | handover on the 13th |
| 6 | requested 10–15 Mar, 2 units | 10–15 Mar | 2 | requests do not hold stock |
| 7 | blackout 12 Mar, 1 unit | 10–15 Mar | 1 | |

## Where it is called

| When | Period | Notes |
|---|---|---|
| Quote, and placing a request | `start_date − 1` to `end_date` | 422 on `units` when too few are free |
| Accepting | the same | inside the transaction, after locking the listing (below) |
| Extension | `end_date + 1` to the new end date | pass the rental's own id as `$ignoreRentalId` |
| Browsing by date: `GET /equipment?start_date=&end_date=` | `start_date − 1` to `end_date` | `bookedOutForRental()`: one query for every listing, and leaves out those with 0 units free |
| "Available now" and "On Rent" | today | `bookedOutToday()` |
| `GET /equipment/{id}/availability` | the month shown | the same query once, then count each day |
| Creating a blackout | its own dates | refuse it if units already rented would no longer fit |

**Two people at once.** Accepting must run
`SELECT … FROM equipment WHERE equipment_id = ? FOR UPDATE` first, and only then
check. Otherwise two requests for the last unit can both pass the check and both
be accepted. Approving an extension and adding a blackout take the same lock.
