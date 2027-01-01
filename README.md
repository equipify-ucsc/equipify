# Equipify
 
A B2B equipment rental platform connecting customers, renting parties, and freelance workers across Sri Lanka's construction and industrial sectors.
 
## About the project
 
Equipify is a group project developed for SCS2301 Group Project at the University of Colombo School of Computing (UCSC), supervised by Mr. M. Kovarthan and Mr. Thulasigaran.
 
The platform enables:
- **Customers** to browse and book industrial/construction equipment
- **Renting parties** to list and manage their equipment inventory
- **Freelance workers** to offer delivery and operational services
- **Admins** to oversee platform activity and manage disputes
## Tech stack
 
| Layer | Technology |
|---|---|
| Frontend | HTML, CSS, JavaScript |
| Backend | PHP |
| Database | MySQL |

No frameworks or libraries are used anywhere. The frontend is plain HTML, CSS, and JavaScript, and the backend is plain PHP.

## Architecture

Equipify uses a **3-tier layered client–server architecture**, with the **MVC pattern** on the PHP backend.

```
 TIER 1: PRESENTATION        TIER 2: APPLICATION             TIER 3: DATA
 (browser)                   (Apache + PHP)                  (MySQL)
┌──────────────────┐  HTTP   ┌──────────────────────────┐  SQL  ┌─────────────┐
│ HTML / CSS / JS  │ ──────► │ api/index.php            │ ────► │  equipify   │
│                  │  JSON   │   → Router + role check  │ ◄──── │  database   │
│     (VIEW)       │ ◄────── │   → Controller           │       │             │
│                  │         │   → Service (optional)   │       │ tables from │
│ fetch() + DOM    │         │   → Model                │       │  schema/    │
└──────────────────┘         └──────────────────────────┘       └─────────────┘
```

- **View:** the pages in `frontend/`. They request data from the backend with `fetch()`, get JSON back, and show it on the page. PHP never generates HTML.
- **Controller:** PHP classes in `backend/controllers/`. A controller reads and validates a request, calls a model or service, and returns JSON.
- **Model:** PHP classes in `backend/models/`. Models are the only code that runs SQL, and they always use prepared statements.

### Rules

1. Each layer talks only to the layer directly below it. Pages never touch the database, controllers never write SQL, and models never read `$_POST`/`$_SESSION` or output anything.
2. The server decides. Frontend checks are only for a better user experience, so the backend validates every input again.
3. The logged-in user's identity always comes from the PHP session, never from data the browser sends.
4. Every API response uses the same JSON shape: `{ "success": true, "data": ... }` or `{ "success": false, "error": "..." }`.

### How a request flows

Example: a customer removes an item from their wishlist.

1. `frontend/Customer/Wishlist/script.js` sends `DELETE /equipify/backend/api/wishlist/42`.
2. `backend/api/.htaccess` routes the request to `backend/api/index.php`.
3. `index.php` starts the session and hands the request to the router.
4. The router finds the matching route in `routes.php`, and `Auth` checks that the user is logged in as a `customer`.
5. The wishlist controller validates `42` and calls the wishlist model with the user id from the session.
6. The model runs a prepared `DELETE` through `getDbConnection()`.
7. `Response` returns `{ "success": true }`, and the page removes the card.

## Project structure

```
equipify/
├── frontend/          Tier 1: pages (View)
│   ├── shared/        code shared by many pages (dashboard shell, login/register shell)
│   └── <Role>/<Page>/ index.html + styles.css + script.js for each page
├── backend/           Tier 2: PHP application (Controller + Model)
├── schema/            Tier 3: numbered MySQL migration files
│   └── dump/          optional demo data, run by hand (not part of the build)
└── docs/              design documents the code is written against
```

| Document | What it fixes |
|---|---|
| [rental-api-contract.md](docs/rental-api-contract.md) | Rental states, deadlines, prices, and every rental and wishlist endpoint |
| [availability-rules.md](docs/availability-rules.md) | How many units of a listing are free on given dates |
| [rental-agreement-template.md](docs/rental-agreement-template.md) | The agreement text and where each value comes from |
| [pricing-rules.md](docs/pricing-rules.md) | What the customer pays, commission, earnings, deposit |
| [payhere-integration.md](docs/payhere-integration.md) | Checkout hash, notify callback, test cards, testing on localhost |

### Backend

```
backend/
├── api/
│   ├── .htaccess      sends every /api/... URL to index.php
│   └── index.php      front controller: the only entry point for the browser
├── config/
│   ├── db_config.php  database settings and getDbConnection()
│   ├── app_config.php the site's own address, for links in emails and PayHere
│   ├── payhere_config.php  PayHere merchant id and secret — git ignored, copy the .example file
│   └── app_key.php    encryption key, generated on first use — git ignored, never committed
├── core/              small hand-written framework, built once and reused everywhere
│   ├── Router.php     matches method + URL to a controller method and runs the role check
│   ├── Response.php   sends JSON replies with the correct HTTP status code
│   ├── Auth.php       reads the logged-in user and role from the session; blocks with 401/403
│   ├── Validator.php  reusable input checks (integers, emails, lengths, dates, allowed values)
│   └── Crypto.php     authenticated encryption for stored secrets (payout account details)
├── routes.php         list of every API endpoint, its handler, and the roles allowed to call it
├── controllers/       one controller per module; handles requests
├── models/            one model per main table; the only place that runs SQL
├── services/          workflows that change several tables at once, run in a transaction
└── storage/
    ├── .htaccess      blocks direct browser access to uploaded files
    └── uploads/       uploaded credential documents, inspection photos, portfolio files
```

| Folder / file | Responsibility | Must not |
|---|---|---|
| `api/` | Receive every request, start the session, catch errors | Contain feature logic |
| `config/` | Hold settings, the shared database connection and the encryption key | Contain real passwords or keys in git |
| `core/` | Routing, JSON responses, authentication, validation | Know about specific features |
| `routes.php` | Map each URL to a controller method and its allowed roles | Contain logic |
| `controllers/` | Read input → validate → call model/service → respond | Run SQL or output HTML |
| `models/` | Read and write one table or entity with prepared statements | Read request data or send responses |
| `services/` | Multi-step business workflows inside a database transaction (for example, accepting a rental: confirm it, block the dates, hold the deposit, notify the customer) | Be used for simple one-table actions |
| `storage/uploads/` | Keep uploaded files private; files are served only through a controller that checks permission | Be reachable by URL |

### Adding a feature

Build each feature through every layer on its own `feature/<name>` branch:

1. `schema/`: add a new numbered migration for any new table.
2. `backend/models/`: add a model for the table.
3. `backend/controllers/`: add a controller (and a service in `backend/services/` if the action changes several tables).
4. `backend/routes.php`: register the endpoint and its allowed roles.
5. `frontend/<Role>/<Page>/script.js`: call the endpoint and render the result.

### Telling a user something happened

Every module uses the same call, inside the transaction of the change it reports:

```php
require_once __DIR__ . '/NotificationService.php';
NotificationService::notify($customerId, 'rental', 'Request accepted',
    'RQ-000042 was accepted. Sign the agreement and pay by 30 Oct.',
    '../Rental History/index.html?rental=42');   // a page of the reader's own role, or null
```

It stores a row in `notifications`, which the reader sees on their Notifications page and in the badges, and emails them the same message. If the transaction rolls back, neither happens. `NotificationService::notifyAdmins()` does the same for every active admin. A new `type` also needs a label and an icon in `TYPES` in `frontend/shared/notifications.js`.

### Accounts and access

- **Every request** checks that the account is still active. Suspending or banning a user signs them out immediately, wherever they are logged in.
- **Five wrong passwords** in a row for one email from one IP address lock that pair for 15 minutes (429). A successful password reset unlocks it. To unlock by hand while testing: `DELETE FROM login_attempts;`
- **Over HTTP**, Apache serves only `frontend/` and `backend/api/`. The rest of `backend/`, `schema/`, folder listings and anything starting with a dot (such as `.git`) are blocked by `.htaccess` files.

### Running locally

Open pages over HTTP, never by double-clicking the file: `fetch()` and PHP session cookies only work over HTTP. Because the frontend and backend share the same origin, no CORS setup is needed either way.

**With XAMPP (Windows).** Place the repository in XAMPP's web root (for example `C:\xampp\htdocs\equipify`), start Apache and MySQL, and open `http://localhost/equipify/frontend/...`.

**Without XAMPP (Linux/macOS).** PHP's built-in server can serve the whole project, using `dev-router.php` in place of the two `.htaccess` files Apache would apply:

```bash
php -S localhost:8000 -t . dev-router.php
```

Then open `http://localhost:8000/frontend/Customer/Login%20&%20Register%20Page/login.html` (or any other page). `dev-router.php` is a development convenience only — Apache uses the committed `.htaccess` files and ignores it. It is git-ignored, so get a copy from a teammate, and make sure it blocks the same paths. Links in emails use the address in `backend/config/app_config.php`, so also set `EQUIPIFY_APP_URL=http://localhost:8000` in the environment.

You still need a MySQL on `127.0.0.1:3306` matching `backend/config/db_config.php`. Either install MySQL locally, or run one in Docker:

```bash
docker run -d --name equipify-mysql \
  -e MYSQL_ALLOW_EMPTY_PASSWORD=yes \
  -p 127.0.0.1:3306:3306 mysql:8.0

# load the schema once the container is accepting connections
cd schema
docker exec -i equipify-mysql mysql -uroot < 000_create_database.sql
for f in $(ls [0-9][0-9][0-9]_*.sql | grep -v '^000_'); do
  docker exec -i equipify-mysql mysql -uroot equipify < "$f"
done
```

Afterwards, `docker stop equipify-mysql` and `docker start equipify-mysql` keep the data between sessions.

## Database

The database is built step by step from numbered migration files in `schema/`, named `NNN_verb_object.sql` (e.g. `001_create_users.sql`, `003_add_users_status_changed_by_fk.sql`).

- **Run in order:** run `000_create_database.sql` once, then every later file in numeric order with the `equipify` database selected.
- **Append-only:** never edit a migration once it is committed. To change the schema, add a new file with the next number (e.g. an `ALTER TABLE`). Claim the number in the team chat first.
- **After every pull**, run the migrations you do not have yet. The code expects them: without `058_create_login_attempts.sql`, for example, nobody can log in, and without `061_add_payment_to_rental_change_requests.sql` and `062_add_delivery_ratings.sql` no rental and no profile loads. `063_drop_equipment_on_rent_status.sql` makes listings that were marked On Rent by hand bookable again. Without `064_add_evidence_to_complaints.sql` no complaint can be filed, and without `065_place_staff_and_vehicles_in_areas.sql` no area manager can open the vehicles or assign a delivery. Without `066_add_late_alert_to_deliveries.sql` the pages of area managers and delivery personnel cannot load their deliveries or notification counts.
- **Current:** `001`–`066`. `041`–`059` add areas and their districts, deliveries, complaints, notifications, fees and settings, payments, invoices, the deposit ledger, messaging, the audit log and login attempts.
- **Conventions:** InnoDB, `utf8mb4` / `utf8mb4_unicode_ci`, plural snake_case table names, `BIGINT UNSIGNED` ids, and named constraints (`pk_<table>`, `fk_<table>_<col>`, `uq_<table>_<col>`, `idx_<table>_<col>`, `chk_<table>_<rule>`).

MySQL CLI, from the `schema/` folder:

```bash
mysql -u root -p < 000_create_database.sql
mysql -u root -p equipify < 001_create_users.sql
```

…and so on for each file in order. In phpMyAdmin, select the `equipify` database and **Import** each file in order.

### Emails

Every notification is also emailed, and so are password reset links and the
6-digit codes that sign a rental agreement. `backend/core/Mailer.php` sends them
after the response has gone out, so no page waits for the mail server.

**By default nothing is really sent.** Each message is written to
`backend/storage/mail/` as an `.eml` text file, so on localhost you read a reset
link or a signing code off disk. To see the latest signing code:

```bash
grep -hA3 "Use this code" $(ls -t backend/storage/mail/*.eml) | head -3
```

That folder is blocked over HTTP and git-ignored, because the files hold live
links and codes.

**To send real email with XAMPP:**

1. Copy `backend/config/mail_config.example.php` to `mail_config.php` in the same
   folder (git-ignored) and put in the address you send from.
2. Put the mail account in `C:/xampp/sendmail/sendmail.ini`. The example file
   lists the lines for Gmail, which needs an app password.

A message that cannot be sent is written to the folder instead, and the reason
is in the PHP error log and `C:/xampp/sendmail/error.log`. Messages to the demo
accounts (`@equipify.test`) always go to the folder: that address has no mailbox.

Links in emails use the address in `backend/config/app_config.php`, never the
request.

### Payments

Customers pay on PayHere's sandbox page. Copy
`backend/config/payhere_config.example.php` to `payhere_config.php` (git-ignored)
and put in your sandbox merchant id and secret. Without it nobody can pay.

PayHere cannot reach `localhost` to confirm a payment, so after paying, confirm
the order by hand. The Payment page shows the order id:

```bash
php backend/tools/simulate_notify.php PAY-000001 124000.00
```

That call marks the rental paid, holds the deposit, writes both invoices, creates
the delivery request and tells everybody. See
[payhere-integration.md](docs/payhere-integration.md).

### Areas and deliveries

An admin groups districts into areas and gives each manager an area, on the
Area Managers page. When a platform-delivery rental is paid,
`DeliveryService::createFromRental()` creates the delivery request in the area
that covers the pickup district. If no area does, the admins are told and the
request waits until one is given that district.

Delivery personnel, technicians and vehicles belong to an area, and all its managers
work with them. A new one joins the area of the manager who adds it. One added by a
manager without an area joins when an admin gives them one. Staff and vehicles stay in
their area when the manager moves to another. View on either staff list opens the
profile, where a manager marks somebody unavailable. A delivery person who still has a
delivery to make has to hand it over first.

The area manager then picks a vehicle, a delivery person and a time window on the
Delivery Assignments page. The delivery person moves the trip on from their
Dashboard: picked up, in transit, then delivered or failed. A trip that is over moves
to their Delivery History, which can be searched and filtered by dates.

On Delivery Assignments the manager can filter every trip of the area, also the ones that
are done, by delivery person, vehicle, dates and more. A trip that is not finished in its
time window is late: the managers of the area get one notification and email about it. That
is noticed when a manager or delivery person has one of their pages open, so nothing has
to be scheduled.

### Availability

A renting party only sets a listing to Available or Maintenance. Whether it is on rent
is worked out from its rentals by `AvailabilityService`, the one place that knows the
rule ([availability-rules.md](docs/availability-rules.md)). On the Browsing page,
customers can choose a start and an end date to see only what is free for all of them;
"Available now" means free today.

### Handover

A paid rental becomes active in three steps:

1. The renting party records the condition of the equipment, with photos (Rental
   Requests → Record Condition).
2. The customer confirms it (Rental History → Confirm Condition) and gets a
   6-digit handover code, on the rental card and by email.
3. The delivery person types that code in to complete the delivery. For a self
   pickup, the renting party does it on the same page as step 1.

**This needs PHP's `sodium` extension**, as freelancer payout methods do: both are
stored encrypted. XAMPP ships it switched off. Remove the `;` in front of
`extension=sodium` in `C:/xampp/php/php.ini` and restart Apache. Without it,
confirming a condition check answers "Something went wrong".

### Return

1. The customer chooses how the equipment goes back (Rental History → Arrange
   Return) and gets a 6-digit return code. If Equipify collects it, the area manager
   plans the return trip like any delivery.
2. Whoever takes it from the customer types the code in: the delivery person on
   their Dashboard, or the renting party. The rental is then returned.
3. The renting party inspects it. With no new damage the deposit is released and the
   rental closes. Otherwise they raise a damage claim, which the customer accepts or
   disputes on the same Return page, and an admin settles.

The renting party does both from Rental Requests (Enter Return Code, then Inspect
Return), and the admin settles on Damage Mediation, which closes the rental. To do
the renting party's part in one go while testing, once the customer has chosen:

```bash
php -d extension=sodium backend/tools/simulate_return.php RQ-000042                # no damage
php -d extension=sodium backend/tools/simulate_return.php RQ-000042 damage 35000   # a claim
```

### Extensions and early returns

While a rental is active, the customer can ask for another end date (Rental History
→ Extend or End Early, or Extend on their Profile). The renting party answers:

- **Extension:** the customer then pays the extra days by the end of the next day,
  through PayHere like a rental. Only then does the end date move. Until that
  deadline the extra days are held for them.
- **Early return:** the end date moves at once, and the admins are told what to
  refund. The sandbox moves no money back.

They answer on Rental Requests, with the calendar button on the rental or from the
notification. If nobody answers before the day it is about, the request expires and
the end date stays as it was.

### Ratings

Both sides of finished work can rate each other once, with 1 to 5 stars: a closed
rental, a completed job, a delivered trip. The button is on the card of the rental,
job or delivery (for a delivery person, in their Delivery History). Every rating updates the average on the other person's profile.
See [the contract](docs/rental-api-contract.md), B.8.

### Complaints

Every role except area managers and admins can file a complaint on its Complaints page,
with one photo or PDF as evidence. A reference such as `RQ-000042`, `DL-000012` or
`JOB-15` must be the user's own work. It links the complaint to that work and, when it
shows who was on the other side, to their account.

Admins are told about each new complaint and work on it from Complaints & Users: they set
a priority and severity, mark it under review, escalate, resolve or dismiss it, and can
suspend or ban the account it was matched to. The complainant is told about every change
of status, and reads the note when it is resolved or dismissed. `ComplaintService` holds
who may complain about whom and which status can follow which.

### Dashboards

The admin and area manager dashboards read `DashboardModel`: the top half is how things
are now, the rest follows the chosen period. Equipify's income is the commission and the
delivery fees of payments that were used ([pricing-rules.md](docs/pricing-rules.md)):
deposits, charge-backs and money that arrived too late do not count. Charts are drawn by
`frontend/shared/charts.js`.

### Demo data

`schema/dump/` holds optional demo data — sample rows for trying the pages out, not part of the numbered build. Run these by hand after the migrations, and skip them entirely on a clean deployment:

```bash
mysql -u root -p equipify < dump/demo_full.sql
mysql -u root -p equipify < dump/jobs_and_bids.sql
```

`demo_full.sql` creates one account for every role. They all use the password `Demo2026`:

| Role | Email |
|---|---|
| Admin | `demo.admin@equipify.test` |
| Area manager | `demo.areamanager@equipify.test` |
| Delivery personnel | `demo.delivery@equipify.test` |
| Technician | `demo.technician@equipify.test` |
| Customer | `demo.customer@equipify.test` |
| Renting party (verified, with 4 listings) | `demo.rentingparty@equipify.test` |
| Freelance worker (verified) | `demo.freelancer@equipify.test` |

The demo customer also has two saved listings, a completed job and eight rentals: four requests (waiting, rejected, cancelled and expired), one that is due back today, one with five days to go (to try an extension), one returned with a damage claim to answer, and one completed. Three people have rated them, and they have not rated anybody yet. To try the agreement, accept the waiting request as the renting party (Rental Requests), then sign it and pay as the customer (Rental History → Payment Due). The demo area manager has two vehicles and the delivery person to assign it to. There are three complaints: one waiting for an admin, one under review and one resolved.

Running it again deletes these accounts and their rentals and creates them afresh. It touches no other account.

`jobs_and_bids.sql` fills the freelance worker pages. It needs a freelance worker registered as `nuwan@example.lk` first, and stops with a foreign key error without one.

### Connecting from PHP

PHP code gets its connection from `getDbConnection()` in `backend/config/db_config.php` (PDO) instead of opening its own:

```php
require_once __DIR__ . '/../config/db_config.php';
$db = getDbConnection();
```

The file is committed with XAMPP's defaults (`root`, empty password). If your local MySQL uses a different password, change it locally but **never commit a real password**.

Notes:
- The connection turns on strict SQL mode and Sri Lanka time (`+05:30`). XAMPP's default mode silently stores invalid `ENUM` values as `''` instead of raising an error, so keep that in mind when running SQL by hand in phpMyAdmin or the CLI.

## Branching strategy
 
- `main` — stable, always working. No direct commits.
- `dev` — integration branch. All feature branches merge here first.
- `feature/<name>` — one branch per feature/module, e.g. `feature/customer-browsing`, `feature/admin-panel`.
Workflow: branch off `dev` → commit your work → push → open a pull request into `dev` → get it reviewed → merge.
