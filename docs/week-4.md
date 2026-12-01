# Week 4: personnel and vehicle assignment

## Independent review — 1 December 2026

**NOT READY to push as a completed Maintenance Assignment module.** Reviewed all four modified paths and the sole untracked file on `feature/admin-ui-updates`, HEAD `ccf1299`. The maintenance page deliberately exposes an unavailable state. There is still no local maintenance request table/model/controller or list/assignment/reassignment route. Consequently maintenance request listing, request-specific category/availability matching, assignment/reassignment, booking races, request-area authorization and transactional technician assignment notifications are **BLOCKED, not passed**. Delivery tests below cannot establish those behaviors. No production assignment code was fabricated to bypass missing ownership/scheduling contracts.

Fresh tests used a newly bootstrapped MariaDB instance at `127.0.0.1:13307`, with verified datadir under ignored `tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`. The original `equipify` database was never selected or modified. Mail sending was disabled throughout. No real email, merge, pull, commit or push occurred.

| Fresh check | Result |
| --- | --- |
| Week 4 backend/security; vehicle/lifecycle | PASS: 89 + 41 |
| Actual multi-process delivery/resource concurrency | PASS: 14 checks, 22 worker transactions |
| Delivery HTTP/security; vehicle HTTP/security | PASS: 162 + 116 |
| Synthetic login production/database isolation guard | PASS: 62 |
| Week 3 backend; notification/delivery HTTP | PASS: 129 + 88 |
| Notification frontend/session | PASS: 63 |
| Complaint offline; selected-database; controller | PASS: 118; 132; 39 (overlapping suites, not additive) |
| Week 1 clean install; schema-only upgrade; integration/security | PASS: 34 migrations; pending migrations; 50 checks |
| Week 1 HTTP via isolated PHP router | PASS: 66; suite's printed Apache label does not prove Apache execution |
| Area model; area/registration/scoping HTTP | PASS: model suite; 168 + 116 = 284 |
| Area Admin live-account/session security | PASS: 140 |
| Complaint session/account-status security, corrected fixture | PASS: 664 assertions, 102 suspended/banned HTTP requests denied |
| Offline email formatting; disabled-send fallback | PASS: 55 + 8 |
| Syntax; whitespace | PASS: all 102 PHP and 66 JavaScript files; `git diff --check` |
| Messaging regression | FAIL/BLOCKED: `messages_test.php --existing-data` stops on SQLSTATE 42S02, missing `conversation_participants` |
| Maintenance assignment acceptance scenarios | BLOCKED: missing runtime/schema contracts described above |
| Maintenance unavailable-state smoke checks | PASS: no sample request/forms; Refresh reports unavailable; roster link exists |
| Visual browser QA and native Apache configuration | Not verified in this review |

Migration review reconfirmed local/remote-snapshot numeric collisions at 029–035. No migration was applied outside synthetic databases, added or renumbered. Credential-signature and tracked-artifact checks found no exposed credential in the reviewed changes; `.env.example` has an empty SMTP password. The untracked `signments and SMTP configuration…` file contained only a 38-line colored diff summary; preserved it as ignored `tmp/review-preserved-terminal-output.txt` to remove the accidental root artifact without losing content. No application bug was identified beyond the missing maintenance functionality; the pre-existing runner repair passed unchanged. This review changes this document and relocates that temporary artifact; the existing runner and maintenance HTML/JavaScript edits remain intact.

An initial complaint-security invocation against the area-only fixture failed at active complaint submission because that fixture intentionally lacks the complaints table. This was a fixture-selection error; the suite passed all 664 assertions when repeated against the fully migrated isolated Week 1 fixture. The initial failure is retained in `tmp/review-complaint-security.log`; the passing repeat uses `tmp/review-complaint-security-repeat.log`.

Fresh evidence: ignored `tmp/review-week4-run.log`, `tmp/review-week3.log`, `tmp/review-week1.log`, `tmp/review-areas.log`, `tmp/review-*_test.php.log`, `tmp/review-notifications.log`, `tmp/review-complaints.log`, `tmp/review-email.log`, `tmp/review-mailer.log`, `tmp/review-messages.log`. Earlier dated results below are historical.

### Current isolated manual browser instructions

1. Use **http://127.0.0.1:18086**. Before login, verify the `X-Equipify-Test-Database` response header equals `tmp/week4-active.json`: `equipify_week4_test_20261201_033516_ea7e9076`, MariaDB port 13307. Do not use normal localhost/3306 or older database names below. The isolated server is retained; test DB process metadata is `tmp/review-week4-db.json`.
2. Open http://127.0.0.1:18086/frontend/Area%20Manager/Login/index.html and use synthetic `area_manager@week4.test`, password **`Week4-Test-Only!42`**. Same-area peer: `manager_peer@week4.test`; foreign-area manager: `manager_foreign@week4.test`, same password. Use separate browser profiles for roles and managers.
3. Open http://127.0.0.1:18086/frontend/Area%20Manager/Maintenance%20Assignments/index.html. Expect the explicit unavailable message, no sample requests/technicians and no assignment forms. Click Refresh: expect an unavailable status update, no success message and no assignment write request. Follow View maintenance technicians to the scoped roster. The generic maintenance fixture account has no technician subtype; an empty roster is not an eligibility pass.
4. Check keyboard focus, navigation, notification bell and layout at desktop and 390px widths. Log out and revisit to verify session protection. These are manual checks still to perform.
5. For delivery regression use http://127.0.0.1:18086/frontend/Area%20Manager/Delivery%20Assignments/index.html. Reserve a remaining pending request for a free future interval; verify overlapping resource rejection, reassignment, stale second-tab conflict and cancellation release using the detailed delivery steps below. Personnel login: http://127.0.0.1:18086/frontend/Delivery%20Personnel/Login/index.html, `delivery_personnel@week4.test` or `driver_two@week4.test`, same password; verify persisted notification bell state.
6. Maintenance assignment/category/availability/concurrency/notification browser tests cannot proceed until the authoritative request-area, scheduling, migration and API decisions listed below are supplied and implemented. Passing placeholder-page checks is not acceptance of that module.

## Maintenance assignment verification — 30 November 2026

Reviewed `feature/admin-ui-updates` at `ccf1299`. **Maintenance assignment remains blocked on the authoritative request schema and API contract.** Per the task's explicit missing-schema restriction, only independent UI cleanup and regression-runner repairs were implemented. This section supersedes older readiness statements only for the maintenance phase. Week 5 was not started.

### Delivered changes

- `frontend/Area Manager/Maintenance Assignments/index.html`: removed hard-coded sample requests, technician names, filter counts and assignment forms. Added a visible, accessible unavailable state and a link to the existing technician roster. Retained the shared shell, styles, responsive structure, session guard, manager-area display and notification bell.
- `frontend/Area Manager/Maintenance Assignments/script.js`: removed simulated assignment/reassignment and false refresh-success messages. Refresh now accurately reports the unavailable request integration through an `aria-live` status. No request data is loaded, mutated or presented as an empty database result.
- `backend/tests/run_week4.ps1`: directed the two backend suites' expected notification-rollback diagnostics to ignored `tmp/week4-expected-errors.log`. Windows PowerShell with `ErrorActionPreference=Stop` previously terminated on that native stderr despite a passing PHP suite. Nonzero exit checks remain enforced. No application error handling was changed.
- `docs/week-4.md`: this verification, contract/dependency record and manual test instructions.

The initial unrelated untracked file named `signments and SMTP configuration…` was left untouched. No production PHP models/controllers/routes, migrations, SMTP settings or teammate modules were changed.

### Repository and remote snapshot review

Reviewed both Week 3 and Week 4 documents, current delivery models/controllers/fixtures/tests, maintenance technician registration/rosters, category tables, equipment identity/location, routes and `NotificationService`. No separate Equipify 10-Week Completion Plan was present in the checkout; the requested Week 4 requirements define this pass's scope.

Read-only inspection used the existing remote-tracking snapshots; no fetch, pull or merge was performed:

| Snapshot | Revision | Relevant finding |
| --- | --- | --- |
| `origin/dev` | `3baa197` | No authoritative maintenance request persistence/API implementation found. |
| `origin/week-1-pasindu` | `5c24822` | Rental schema and `docs/rental-api-contract.md`; no maintenance assignment API. Rental migrations depend on integration with other owners. |
| `origin/feature/week-1-trimasha` | `b63a1ae` | `030_create_maintenance_requests.sql` and `034_create_maintenance_request_photos.sql` exist only on that snapshot; no implemented request/assignment controller or route. |

Migration collisions remain: local 029 areas vs remote equipment blackouts; local 030 personnel areas vs remote maintenance requests; local 031 complaints vs Pasindu wishlists; local 032 complaint actions vs rentals; local 033 notifications vs rental status log; local 034 login attempts vs maintenance photos; local 035 deliveries vs rental agreements. Trimasha's agreement/lifecycle tables additionally depend on the rental migration from Pasindu. No migration numbers or files were added, imported or renamed.

### Existing schema and API contracts

There is **no `maintenance_requests` migration/table definition, request model, assignment controller or assignment route on this branch**. The remote schema is design evidence, not an integrated runtime contract:

- Remote request key: `request_id`; ownership: `requested_by -> renting_parties.user_id`, `equipment_id -> equipment.equipment_id`.
- Remote assignment fields: nullable `assigned_to -> maintenance_techs.user_id`, `assigned_by -> area_managers.user_id`, `assigned_at`; lifecycle timestamps and `updated_at` also exist.
- Remote statuses: `pending`, `assigned`, `in_progress`, `completed`, `cancelled`. It has only a nullable `preferred_date`, no scheduled interval, reservation version or assignment audit table.
- Remote comments describe the category join correctly: `maintenance_requests.equipment_id -> equipment.type_id -> equipment_types.category_id -> maintenance_tech_categories.category_id`. Match the category ID, never `specialization` display text.
- Local `maintenance_techs` has `area_id` after migration 030 and `availability_status` (`available`, `busy`, `unavailable`); linked users have role/account status. `maintenance_tech_categories` has a composite `(user_id, category_id)` primary key. Older technicians may have display specialization without category mappings and must not be assumed eligible.
- Local equipment has a `district` string, **no `area_id`**. Local areas are not an authoritative equipment-district mapping. Inferring request area from district text, requester registration, or the assigning manager would introduce an unapproved access-control contract.
- `NotificationService::notify(userId, type, title, body, link)` persists a notification through the shared database connection and throws on persistence failure. It is suitable for inclusion inside the eventual assignment transaction; it does not send email. Maintenance-specific notification events/recipients are not wired because no assignment transaction exists.

Existing endpoints remain unchanged, under `/backend/api`:

| Method/path | Existing contract |
| --- | --- |
| `GET /area-manager/area` | Current active operational area; session-derived identity. |
| `GET /area-manager/technicians` | Real roster in the manager's current active area; **not request-specific eligibility**. |
| `GET /area-manager/technicians/{id}` | Scoped technician detail; unavailable/foreign technicians are not exposed through an unscoped lookup. |
| `POST /area-manager/technicians` | Existing technician registration with validated active `category_ids`; inherits the manager's area. |

No maintenance list, eligibility, assignment or reassignment endpoint was invented. Existing routes require the area-manager role and operational-area guard. No API call can persist assignments from the cleaned-up page.

### Required teammate decisions before assignment implementation

1. Request/equipment owner: provide the authoritative request migration, creation/read contract and durable request-to-area relationship, including equipment moves and existing-request backfill rules.
2. Maintenance owner: agree scheduled start/end and timezone semantics or a formally approved whole-job reservation policy. `preferred_date` alone cannot establish overlapping intervals. Agree how `busy` changes, unfinished work and adjacent windows affect eligibility/release.
3. Group migration owner: reconcile the numbered collisions in one dependency-ordered manifest and provide a clean-install/upgrade strategy. Do not apply the remote 030 over the local 030 or renumber deployed migrations blindly.
4. API owners: agree assignment/reassignment payloads, stale-write token, permissible status transitions, error responses, notification recipients and technician progress integration. The current second-resolution `updated_at` must not be assumed to provide reliable concurrency versioning.

Once those contracts exist, the implementation must revalidate actor/area, request state, category, account status and availability inside a transaction; serialize competing assignments through a consistent shared locking protocol (including technician rows), recheck active holds under locks, reject stale edits and roll back notifications with the assignment. Advisory eligibility reads alone cannot prevent double booking. This is a design checklist for the next maintenance pass, **not implemented behavior**.

### Test results for this pass

All database work used a fresh separate MariaDB instance on loopback **13307**, with datadir under ignored `tmp/maintenance-verification-*`. Tests created only named `equipify_*_test_*` databases; the Week 1 upgrade fixture also used its separate `equipify_week1_upgrade_*` database. The original `equipify` database was never selected or modified. `EQUIPIFY_MAIL_ENABLE_SEND=0` was set for every fixture/server; offline mail tests sent no real email.

| Suite | Result |
| --- | --- |
| `run_week4.ps1 -XamppRoot C:/xampp1 -KeepServer` | PASS after runner repair: 89 backend/security, 41 vehicle/lifecycle, 14 multi-process concurrency checks (22 transactions), 162 delivery HTTP/security, 116 vehicle HTTP/security, 62 fixture-login production/isolation checks. |
| `week3_test.php` | PASS: 129 checks on `equipify_week3_test_20261130_080219_20e8bf7a`. |
| `week3_http_test.php` | PASS: 88 checks through isolated PHP router. |
| `notifications_frontend_test.js` | PASS: 63 notification/session checks. |
| `complaints_test.php` | PASS: 118 offline checks. Week 1's selected-fixture run also passed 132 policy/database checks and 39 controller response checks. |
| `complaints_security_test.php` | PASS: 664 assertions, including 102 suspended/banned HTTP requests denied. |
| `week1_test.php` | PASS: 34 clean-install migrations, pending migrations on isolated clone and 50 integration/security checks; source was explicitly the new Week 3 fixture, never `equipify`. |
| `week1_http_test.php` | PASS: 66 assertions through isolated PHP router; its printed Apache label does not establish Apache execution. |
| `areas_test.php` | PASS: existing migrations and area persistence/uniqueness/status checks. |
| `area_scope_http_test.php` | PASS on repeat with workspace-local temporary directories: 168 base API/role/registration plus 116 area-scoping assertions, 284 total. Fresh database `equipify_areas_test_20261130_081204_a113de3e`. |
| `area_admin_security_test.php` | PASS: 140 live-account/session assertions through isolated PHP router. |
| `email_format_test.php`, `mailer_test.php` | PASS: 55 offline formatting/template checks and 8 isolated disabled-send/fallback cases. |
| Syntax/whitespace | PASS: all 102 PHP files, maintenance JavaScript syntax and `git diff --check`. |
| Native Apache runners | BLOCKED: both existing Week 1/area runners reject this workspace's DocumentRoot. PHP-router HTTP results above are separate evidence and do not validate Apache configuration. |
| Browser automation | NOT VERIFIED: existing `week4_frontend_test.js` attempted with disposable headless Chrome; DevTools connection refused/reset before completion. No browser pass or visual QA is claimed. |
| Maintenance assignment/reassignment/category eligibility/overlap/area isolation/transactional notifications | BLOCKED: request schema and ownership/scheduling/API contracts absent. Existing technician registration/area tests do not prove request assignment behavior. |

The first area-scope HTTP attempt also failed when PHP fell back from its configured upload temporary directory and emitted startup output before session headers. Repeating on a fresh fixture with workspace-local `upload_tmp_dir`/`sys_temp_dir` passed all 284 assertions and another 140 area Admin security assertions. Messaging remains blocked on missing authoritative `conversations`, `conversation_participants` and `messages` migrations as documented previously. Live SMTP delivery was not attempted.

Passing Week 4 runner evidence: ignored `tmp/maintenance-week4-results.log`. Other available logs include `tmp/maintenance-week1-results.log`, `tmp/maintenance-week3-results.log`, `tmp/maintenance-areas-results.log` and `tmp/maintenance-chrome-error.log`; early runner logs record the environment failures described above. Temporary test data/logs were not staged.

### Manual browser testing for this checkpoint

1. Check `tmp/week4-active.json` and verify the server response header `X-Equipify-Test-Database` matches it. The passing runner retained `http://127.0.0.1:18086` for database `equipify_week4_test_20261130_080631_abc98228` on 13307. If the process has stopped, rerun `backend/tests/run_week4.ps1 -XamppRoot C:/xampp1 -KeepServer` against the separate 13307 instance and use its newly generated metadata. Do not use normal XAMPP/3306 or stale fixture names.
2. Log in at `/frontend/Area%20Manager/Login/index.html` with synthetic `area_manager@week4.test`, password `Week4-Test-Only!42`.
3. Open `/frontend/Area%20Manager/Maintenance%20Assignments/index.html`. Verify the explicit unavailable message, no sample requests/names, no assignment/reassignment forms and no apparent empty-database result.
4. Click Refresh: expect an unavailable-status update, no success toast and no assignment write request. Follow View maintenance technicians to the existing real scoped roster. The standard Week 4 fixture may show no technicians because its generic maintenance account has no subtype row; this is not an eligibility test.
5. At desktop and 390px mobile widths check the card, link, page actions and shared navigation. Verify keyboard focus, mobile drawer, logout/session protection and notification bell. These visual checks remain manual, not completed automated QA.
6. Delivery regression remains available at `/frontend/Area%20Manager/Delivery%20Assignments/index.html`; use the earlier manual assignment/reassignment/conflict/notification instructions with a remaining synthetic request. Keep separate browser profiles for roles.

Maintenance assignment cannot be tested end to end at this checkpoint. Obtain the four dependency decisions above before connecting request data or adding assignment actions. Stop here at Week 4.

Verified on 28 November 2026 (Asia/Colombo), on `feature/admin-ui-updates`, based on pushed checkpoint `4465f9d`. No merge, commit or push was performed. The real `equipify` database was never selected or modified during implementation/testing.

## Scope and readiness

**READY for a Week 4 resource-assignment checkpoint and review. NOT READY for a complete production delivery rollout.** Personnel and vehicle reservation, reassignment, rescheduling, cancellation, resource release and explicit delivery progress are implemented for existing deliveries. Authoritative rental/payment/agreement integration remains a teammate dependency. The pre-existing messaging regression suite also requires missing messaging migrations.

| Requirement | Result |
| --- | --- |
| Database-backed, area-scoped deliveries and eligible personnel | Complete |
| Atomic personnel reservation, reassignment and rescheduling | Complete |
| Overlap prevention, optimistic version checks and concurrency handling | Complete |
| Valid cancellation with retained audit/history | Complete |
| Transactional notifications to new and previous personnel | Complete |
| Responsive controls, confirmation dialogs, feedback and status display | Complete |
| Filters, pagination, loading/empty/error states and session protection | Preserved and tested |
| Area-scoped vehicle eligibility, overlap prevention and atomic resource assignment | Complete |
| Vehicle reassignment, cancellation/release and guarded fleet edits | Complete |
| Explicit Assigned -> In transit -> Delivered transitions | Complete |
| Production delivery creation from real paid rentals | Blocked on teammate lifecycle/schema integration |
| Full messaging regression on a fresh checkout database | Blocked on missing messaging tables/migrations |

## Existing schema and implementation

`035_create_deliveries.sql` already provides `deliveries` and `delivery_actions`. Each delivery has an area, responsible manager, nullable personnel/vehicle resources, reference, addresses, start time and lifecycle status. Personnel have an area, account status, licence expiry/class and a global availability flag. Vehicles belong to managers, inherit area scope through those managers, and have maintenance/in-use/retirement state and capacity fields. Personnel do not belong to vehicles.

The existing `DeliveryModel`, `DeliveryController`, `VehicleModel`, `AreaManagerModel::operationalArea()` and `NotificationService` are reused. No second delivery subsystem, assignment endpoint or roster CRUD was introduced. `createFromRental()` still fails closed for unsupported rental integration. The existing assignment operation now accepts an optional, server-validated `vehicle_id`; supplied area, actor or final status fields remain forbidden.

### Explicit schema extension

Existing Week 4 file: `schema/extensions/week4_delivery_personnel_assignment.sql`. **The vehicle phase requires no additional schema changes or migration numbers.** Existing vehicle foreign keys/indexes and status fields are reused.

- Adds nullable `scheduled_end_at DATETIME`, without fabricating end times for existing deliveries.
- Adds `assignment_version INT UNSIGNED NOT NULL DEFAULT 0` for stale-write protection.
- Adds a personnel/status/time-window index and a check requiring a provided end to follow a non-null start.
- Preserves all existing resource foreign keys and status values. No new numbered migration competes with teammate branches.

Apply this file **once**, after schema 035, to a reviewed target schema as a separate deployment step. It is deliberately outside the numbered glob and is not automatically applied by the application. `run_week4.ps1` applies it only inside a newly created synthetic database. Do not run it against the real database as part of testing. MariaDB/MySQL DDL auto-commits; a future rollout needs a backup and a reviewed migration ledger/integration order.

Before the extension is installed, the existing delivery listing works with `assignment_supported: false`; the page remains read-only and assignment endpoints return 409. Existing rows are not backfilled. An active personnel or vehicle booking with an unknown start/end conservatively blocks that resource's new bookings until the legacy booking is explicitly resolved by its owner. An orphaned `in_use` vehicle without an identifiable active delivery is also unavailable; it is not silently released by a listing request.

### Scheduling, status and concurrency contract

Start and end are explicit local Sri Lanka times. Accepted formats are `YYYY-MM-DD HH:mm:ss`, `YYYY-MM-DDTHH:mm` and `YYYY-MM-DDTHH:mm:ss`. Start must be in the future, end must follow start, and the licence must cover the entire half-open `[start, end)` interval. No duration, travel buffer or timezone is guessed. Adjacent reservations are permitted; operational travel/buffer policy requires a separately agreed rule.

Only active `delivery_personnel` users in the manager's active assigned area, with global availability `available` and a valid licence, are offered and accepted. Personnel already reserved on overlapping `pending` or `assigned` deliveries are unavailable. An unresolved `in_transit` delivery blocks that driver even after its planned end. Availability is advisory on GET and rechecked under locks on POST. Future reservations do not set the driver's global flag to `busy`.

Vehicle eligibility requires a non-retired vehicle whose custodian belongs to the manager's active area, without maintenance, unknown in-use state, overlapping active reservation or unresolved in-transit delivery. Managers share their area's fleet. Adjacent vehicle reservations are permitted. GET eligibility is advisory; every criterion is rechecked under locks on POST.

Each mutation uses one transaction (or a savepoint inside a caller's transaction): lock the shared active **area first**, then revalidate/lock its manager, lock the delivery, check `expected_version`, lock affected personnel user rows in ID order, validate personnel, lock old/new vehicles in ID order and perform current locking reads for conflicts. Shared area locks serialize different managers and fleet edits. Locking manager rows before the area could deadlock when selecting another manager's vehicle; concurrency testing exposed this and the lock order was corrected. Successful changes increment the version and persist resource state, audit and notifications atomically. Notification failure rolls everything back. Deadlock/lock-timeout errors return a generic retryable 409 through the delivery controller.

| Operation | Allowed current state | Result |
| --- | --- | --- |
| Reserve, reassign or reschedule personnel | `pending`, `assigned` | `pending`; vehicle confirmation still required |
| Reserve/reassign/reschedule with eligible personnel and vehicle | `pending`, `assigned` | `assigned`; both resources reserved atomically |
| Repeat identical reservation with current version | Editable state | No change, version increment or duplicate notification |
| Cancel delivery | `pending`, `assigned` | `cancelled`; audit/notification persisted |
| Repeat cancellation with current version | `cancelled` | No change or duplicate notification |
| Start delivery | `assigned`, during its reserved window | `in_transit`; resources revalidated |
| Complete actual delivery | `in_transit` | `delivered`; resources released when no other hold remains |
| Repeat a start/completion with current version | Same target state | No duplicate action or notification |
| Reassign/cancel in-transit or delivered deliveries; reserve cancelled deliveries | Disallowed | 409 |
| Any stale version | Disallowed | 409; refresh before retrying |

Cancellation/completion retain resource IDs, addresses and schedule as history; terminal status releases personnel and vehicle time. Vehicle reassignment releases the old hold. A vehicle is `in_use` while any `pending`/`assigned`/`in_transit` delivery references it, and returns to `available` after its last hold ends. `in_use` means reserved/on delivery, not necessarily physically moving now: a known reservation does not block non-overlapping future windows. Maintenance/retirement state is not overwritten during release. An unfinished in-transit delivery blocks further reservations even after its planned end. There is no automatic clock-driven completion or release.

Omitting `vehicle_id` or sending `null` deliberately performs personnel-only reservation: it clears the current vehicle hold and leaves the delivery pending. To retain a vehicle while rescheduling or reassigning personnel, explicitly select and send it again for validation. The UI preselects the existing vehicle only when it remains eligible. Even identical legacy rows are promoted to Assigned only after both resources have been validated.

Fleet edits/retirement/restoration reject active reservations, including inconsistent legacy rows whose flag still says available. Fleet mutations use the same area-first lock order. Starting requires both resources, an active eligible driver, an eligible vehicle and the current reserved window. Completion can resolve an overdue real in-transit delivery. No paid-rental event is simulated by these explicit logistics transitions.

Vehicle payload capacity and personnel licence class are displayed; vehicle dimensions are available in the eligibility API. Automatic load fit and vehicle-class/licence compatibility are not claimed: deliveries lack authoritative cargo requirements and there is no agreed class-mapping policy. Operators must review physical suitability until those contracts exist. No travel buffer, payment or agreement workflow has been invented.

Notifications use type `delivery`: new personnel receive resource/schedule details, including the selected vehicle ID; previous personnel receive reassignment removal; vehicle changes, cancellation, start and completion notify the affected personnel. They appear through the existing shared popup and unread/read APIs. No email is dispatched by assignment code.

## API

Paths below are relative to `/backend/api`. Session authentication and the `area_manager` role are required, and active account/area are revalidated on every request.

| Method | Path | Input |
| --- | --- | --- |
| GET | `/area-manager/deliveries` | Existing `page`, `per_page`, `status` filters |
| GET | `/area-manager/deliveries/{id}/available-personnel` | `scheduled_at`, `scheduled_end_at` query parameters |
| GET | `/area-manager/deliveries/{id}/available-vehicles` | `scheduled_at`, `scheduled_end_at` query parameters |
| POST | `/area-manager/deliveries/{id}/assign` | `delivery_personnel_id`, optional `vehicle_id`, `scheduled_at`, `scheduled_end_at`, `expected_version` |
| POST | `/area-manager/deliveries/{id}/cancel` | `expected_version`, non-empty `reason` (up to 500 characters) |
| POST | `/area-manager/deliveries/{id}/status` | `expected_version`, `status`: `in_transit` or `delivered` |

Assignment and reassignment use the same POST. The listing includes personnel ID/name, vehicle ID/plate/type, end time and version, plus top-level `assignment_supported`. Successful mutations return `{changed, delivery}` inside the normal success envelope. IDs/version must be integers; booleans, arrays, floats, negative values and oversized identifiers are rejected. Unknown mutation fields are rejected. Personnel availability exposes safe identity/licence fields; vehicle availability exposes ID, plate, type and dimensions/capacity, without owner or credential details.

Example synthetic assignment body:

```json
{
  "delivery_personnel_id": 6,
  "vehicle_id": 1,
  "scheduled_at": "2030-01-01T10:00",
  "scheduled_end_at": "2030-01-01T11:00",
  "expected_version": 0
}
```

Use IDs and the version from the actual test listing rather than assuming this example matches a future fixture. Errors: 401 missing/revoked identity, 403 wrong role/inactive account, 404 outside-area or missing resource, 409 state/schedule conflict/stale version/unavailable schema or area, 422 invalid fields, 415 non-JSON mutation, 400 malformed JSON. Unexpected storage errors retain the existing generic 500 response.

## Frontend

`frontend/Area Manager/Delivery Assignments/` retains the navy/green/white cards and displays personnel and vehicle details, reserve/reassign/reschedule/cancel controls and valid start/complete actions. The existing native dialog supplies accessible labels, keyboard focus containment, Escape handling and focus restoration. Availability loads both real endpoints; time changes invalidate both selectors. An empty fleet permits personnel-only reservation, but the UI never claims it is fully assigned. Review/confirmation includes the chosen vehicle; errors and stale versions remain visible. Successful saves reload the real listing while preserving filters/page.

All new data is inserted using text nodes; no API content is inserted as HTML. New CSS is scoped to `.delivery-page` and `.delivery-assignment-dialog`. Visibility/session changes close and remove the dialog, clear private content, and invalidate delayed responses. No mock production API or assignment state is used.

## Fresh verification results

Environment: PHP 8.2.12 and MariaDB 10.4.32 from `C:/xampp1`. All DB tests used loopback port **13307**, with a temporary datadir under this repository's ignored `tmp/` directory. Week 4 fixture creation verifies the port, temporary datadir and non-production environment before creating a unique database. No real rental/payment/agreement events were fabricated. Mail sending is forced off for the isolated HTTP router and application suites.

| Suite | Fresh result |
| --- | --- |
| Week 4 backend/controller/security | **89 passed** |
| Week 4 vehicle backend/lifecycle/security | **41 passed** |
| Week 4 real HTTP/session/role validation | **162 passed** |
| Week 4 vehicle HTTP/security | **116 passed** |
| Week 4 actual multi-process InnoDB concurrency | **14 passed**, 22 worker transactions |
| Week 4 live Chrome/frontend | **47 passed**, widths 1440/768/390/320 |
| Public synthetic login production/DB isolation guard | **62 passed**, all seven roles |
| Existing shared notification/delivery frontend | **63 passed** |
| Week 3 backend | **129 passed** |
| Week 3 HTTP | **88 passed** |
| Week 1 fresh migration + schema-only upgrade | **34 ordered migrations passed** |
| Week 1 integration/security | **50 passed** |
| Complaint policy/upload/database and controller | **132 + 39 passed** |
| Week 1 Apache/API/security | **66 passed** |
| Area/registration/vehicle scoping HTTP | **168 + 116 passed** |
| Admin/complaint session and sanction verification | **781 passed** (includes 664 complaint-security assertions; do not add twice) |
| All four email template formatting/validation | **55 passed**, offline |
| Configurable mail fallback | **8 passed**, real sending disabled |
| Native XAMPP sendmail regression | **62 passed**, loopback-only SMTP sink, no Internet delivery |
| PHP syntax | **102 files passed** |
| JavaScript syntax | **66 files passed** |
| Git whitespace checks | Passed |
| Existing messaging route/model/discovery/concurrency suites | **BLOCKED/failed to run to completion**: SQLSTATE 42S02, missing `conversation_participants` (and no committed messaging table migrations) |

Concurrency checks cover competing same-area managers booking overlapping personnel or vehicles, adjacent windows, stale competing resource edits, cancellation versus assignment, and maintenance/retirement versus assignment. The area-first fix passed three fresh-database concurrency runs before the expanded fleet-race suite. Backend tests include nested transactions, rollback of both vehicle states on notification failure, legacy unknown windows, unfinished/overdue in-transit work, expiry across midnight, release of the last hold, invalid transitions and field injection. Browser checks use the real API to verify personnel-only and combined assignments, vehicle reassignment/rescheduling/release, start/completion, confirmations, empty/loading/offline availability, persisted state, stale conflicts, pagination/filters and keyboard/session behavior.

The Week 1 HTTP retirement test was updated to first assert 409 for a pending delivery, then set that isolated fixture to terminal history and assert successful retirement. This preserves historical retirement coverage without allowing an actively reserved vehicle to disappear.

The fixture-login verifier must run without concurrent browser logins: it snapshots user rows to prove failed production logins do not update them. A combined parallel run detected the browser's legitimate login timestamp update; the verifier was rerun alone and all 62 checks passed. `run_week4.ps1` now runs that verifier before browser work.

Current vehicle-phase evidence is in ignored `tmp/week4-vehicle-final-results.log`, `tmp/week4-vehicle-browser-results.log`, `tmp/week4-vehicle-week1-results.log`, `tmp/week4-vehicle-week3-results.log`, `tmp/week4-vehicle-area-results.log`, `tmp/week4-vehicle-legacy-http-results.log` and `tmp/week4-vehicle-smtp-results.log`. Final browser screenshots/results are under `tmp/week4-browser-1795846092104/`; desktop/mobile layouts were inspected. Prior personnel-checkpoint evidence remains under its original names. Local test databases, logs, mail, browser profiles and sessions remain excluded by the existing ignore rules.

### Repeat the tests safely

Use the already verified isolated MariaDB instance on 13307. If absent, follow the isolated bootstrap in `docs/week-3.md`, substituting the actual `C:/xampp1` installation. Never point these tests at 3306. No test runner starts, stops or reconfigures the normal XAMPP database.

```powershell
& backend/tests/run_week4.ps1 -XamppRoot C:/xampp1 -KeepServer
```

The runner creates fresh schema/fixtures, applies the extension, runs backend/concurrency/HTTP/fixture-login safety checks, and optionally retains the loopback server on 18086. It refuses an occupied port and does not stop an existing service. Close only a previously verified test server before rerunning. Without `-KeepServer`, its own server is stopped after the checks. `tmp/week4-fixture.json` is test output; `tmp/week4-active.json` describes the retained HTTP server, so a backend-only test cannot change the manual server metadata.

To repeat live browser tests after a fresh fixture, start a disposable Chrome profile (keep its directory under ignored `tmp/`):

```powershell
$profile = Join-Path (Get-Location) ('tmp/week4-chrome-' + [guid]::NewGuid().ToString('N'))
Start-Process 'C:/Program Files/Google/Chrome/Application/chrome.exe' -WindowStyle Hidden -ArgumentList @('--headless=new', '--no-first-run', '--remote-debugging-port=19223', ('--user-data-dir="' + $profile + '"'), 'about:blank')
# Wait for http://127.0.0.1:19223/json to respond, then:
node backend/tests/week4_frontend_test.js
```

Use a free debugging port and a new profile; do not attach to a personal Chrome session. The browser test uses port 19223 and consumes fresh synthetic records. Run it after the fixture-login verifier, not concurrently. Supporting commands:

```powershell
$env:EQUIPIFY_DB_PORT = '13307'
$env:EQUIPIFY_MAIL_ENABLE_SEND = '0'
node backend/tests/notifications_frontend_test.js
& C:/xampp1/php/php.exe backend/tests/email_format_test.php
& C:/xampp1/php/php.exe backend/tests/mailer_test.php
# Native test runs a local sink; it never targets Gmail or another Internet server.
node backend/tests/sendmail_smtp_test.js
$env:EQUIPIFY_TEST_SOURCE_DB = '<explicit equipify_week3_test_... fixture name>'
& backend/tests/run_week1.ps1 -XamppRoot C:/xampp1
& backend/tests/run_areas.ps1 -XamppRoot C:/xampp1
```

## Manual browser verification

The retained Week 4 server serves this Git working copy at `C:/Users/Cyborg/Downloads/New folder/equipify`, on **http://127.0.0.1:18086**. Its database is `equipify_week4_test_20261128_060726_91ab1717`, on 13307. Check the `X-Equipify-Test-Database` response header against `tmp/week4-active.json` before testing. Port 18083 remains the separate Week 3 fixture server. Normal XAMPP Apache has document root `C:/xampp1/htdocs`; its independent `equipify` project copy is not this working copy and was not updated.

| Purpose | Exact URL | Synthetic email |
| --- | --- | --- |
| Area Manager login | http://127.0.0.1:18086/frontend/Area%20Manager/Login/index.html | `area_manager@week4.test` |
| Delivery Assignments | http://127.0.0.1:18086/frontend/Area%20Manager/Delivery%20Assignments/index.html | Log in first |
| Delivery Personnel login | http://127.0.0.1:18086/frontend/Delivery%20Personnel/Login/index.html | `delivery_personnel@week4.test` or `driver_two@week4.test` |
| Delivery Personnel dashboard/bell | http://127.0.0.1:18086/frontend/Delivery%20Personnel/Dashboard/index.html | Log in first |

All these synthetic accounts use **`Week4-Test-Only!42`**. They are fixture-only `.test` identities; login rejects them in production mode and outside a matching `equipify_week4_test_...` database, even if rows were accidentally copied elsewhere. Do not create these accounts in the real database. Use separate browser profiles for manager/personnel so logging in as one role does not replace another role's session. Cookies are shared across localhost ports; separate profiles also avoid interfering with Week 3 sessions.

1. Log in as the manager and open Delivery Assignments. Existing synthetic pending deliveries are available with real pagination.
2. Choose a pending delivery, click **Reserve resources**, enter **1 January 2030, 10:00–11:00 (Sri Lanka)**, check availability and choose personnel. Keep **No vehicle** to verify Pending, or select `W4-VAN-1`/`W4-VAN-2` to verify Assigned. Review and confirm.
3. Try another delivery with the same person or vehicle/window: it must be unavailable or return 409. An adjacent 11:00–12:00 window is permitted. Maintenance, retired, foreign-area and orphaned in-use vehicles must not appear.
4. Use **Reassign / reschedule** to change either resource or the explicit schedule. The vehicle must be selected again for revalidation. Choosing no vehicle releases the old hold and returns Pending. Both old/new personnel receive appropriate notifications.
5. Open the same delivery in two manager tabs. Save one and try the old form in the other: expect a conflict and refresh guidance.
6. Cancel with a reason and confirm. Verify the cancelled badge, retained history and release of both resources for that window. A vehicle with other reservations must remain in_use globally, while being bookable in a free window. Verify filters/pagination and responsive keyboard behavior.
7. In the personnel profile, inspect the shared bell, unread count, mark-as-read and reload persistence. No real email should be sent.

8. To verify start/completion manually, reserve both resources for a window starting a few minutes ahead, wait for the start and click **Start delivery**. Early starts must return 409. Use **Complete delivery** only after the actual synthetic test activity is finished; verify Delivered and resource release. Reassignment/cancellation during transit must be rejected. No SQL edits or rental/payment events are needed for this manual path.

Some fixtures are already cancelled, delivered or reserved by regression tests; choose a remaining pending record and a free future interval. Tests use dates in 2090–2098; 2030 is separate and within fixture licence validity. A deliberately incomplete legacy in-transit fixture remains for security regression and cannot be finalized without resolving its missing resources. The automated valid lifecycle fixture was completed by browser tests.

## Teammate dependencies and safe integration plan

Read-only inspection of existing local remote-tracking refs found `origin/dev` at `3baa197`, `origin/week-1-pasindu` at `5c24822`, and `origin/feature/week-1-trimasha` at `b63a1ae`. These are local snapshots, not a claim about newly published remote work. No branch was fetched, pulled or merged.

- Pasindu has rental/rental-status schema numbered 032/033 and wishlists 031; these conflict numerically with local complaint actions/notifications/complaints.
- Trimasha has equipment blackouts 029, maintenance requests 030, maintenance photos 034 and rental agreements 035; these conflict numerically with local areas/personnel-area changes/login attempts/deliveries. Its 036–040 lifecycle tables also need a reviewed dependency order.
- The teammate rental/agreement schemas are not integrated into this working branch. No authoritative payment persistence/event contract or safe paid-rental delivery-creation path is available here. Those remote files alone do not establish the complete runtime dependency chain.
- No committed migration in this checkout creates `conversations`, `conversation_participants` or `messages`; this prevents claiming a complete messaging regression pass on a fresh schema. No substitute production messaging schema was invented.

Before group integration, agree a single migration ledger/order with owners; reconcile the existing 029–035 collisions without renaming migrations already applied elsewhere blindly. Review rental/payment/agreement identity and status contracts and their event idempotency before enabling delivery creation. Apply reconciled schemas and the existing namespaced extension to a new integration database and run every suite again. Vehicle reservation and logistics transitions are now implemented; they do not prove the missing paid-rental integration. Keep the production database untouched until that review and explicit deployment approval.

Resource release and explicit delivery start/finish are tested. Travel buffers, automatic cargo suitability and vehicle/licence compatibility remain policy/data dependencies. Live Gmail delivery retains its independently documented Week 3 configuration/provider blockers; SMTP and file fallback were preserved.

## Changed files and preservation

Week 4 production changes: `backend/models/DeliveryModel.php`, `backend/controllers/DeliveryController.php`, `backend/controllers/NotificationController.php`, `backend/controllers/AuthController.php`, `backend/routes.php`, the three files under `frontend/Area Manager/Delivery Assignments/`, and the namespaced schema extension.

Week 4 verification/documentation: this file; `backend/tests/run_week4.ps1`; `week4_fixture.php`; `week4_test.php`; `week4_http_test.php`; `week4_assignment_worker.php`; `week4_concurrency_test.js`; `week4_frontend_test.js`; plus narrow extensions to `fixture_login_security_test.php` and `isolated_router.php`.

Vehicle-phase changes extend `DeliveryModel.php`, `DeliveryController.php`, `AreaManagerModel.php`, `VehicleModel.php`, `routes.php`, the delivery page's `script.js`/`index.html`, existing Week 4 fixture/runner/worker/concurrency/browser tests, `week1_http_test.php` and this document. New files are `backend/tests/week4_vehicle_test.php` and `backend/tests/week4_vehicle_http_test.php`. No vehicle-phase migration, SMTP/configuration or unrelated dashboard styling was added.

All 14 pre-existing uncommitted SMTP-related paths were retained. Thirteen remain byte-for-byte unchanged from the initial snapshot; the existing test router additionally accepts the Week 4 prefix and separates Week 4 sessions by database, while retaining its SMTP send-disable protection. Mailer, SendmailTransport, SMTP tooling/tests/config example and `docs/week-3.md` were not overwritten. No credentials, local mail, sessions, test databases or logs were staged. Nothing was committed or pushed.
