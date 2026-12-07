# S. Dishanthan — work audit and populated demo

S. Dishanthan (24000485), Group 49, UCSC. Prepared 7 December 2026 (Asia/Colombo).
Scope: Admin Operations, Area Manager, complaints, notifications, email, security and documentation.
**Human manual testing: NOT RUN. No production or whole-project acceptance is claimed.**

## Evidence and interpretation

Both supplied attachments contain the same request. Audited actual controllers/models/services,
`backend/routes.php`, numbered SQL and approved extensions, seven role pages, shared components,
`docs/week-1.md`, `week-3.md`, `week-4.md`, `week-5.md`, integration and feature/permission inventories.
The authoritative **Equipify 10-Week Completion Plan is not in the available repository**.
Its location was requested asynchronously; this does not block source audit/demo work. Exact
Week 1–10 attribution cannot be certified without that document. The week matrix below
explicitly separates documented history from missing plan evidence.

COMPLETE means the stated bounded implementation exists and has supporting fresh checks;
it never means human acceptance, deployment approval or completion of its dependent workflow.
PARTIAL means useful code exists but a listed capability or verification remains missing.
BLOCKED means a contract/schema/fixture/permission dependency prevents a valid demonstration.
NOT IMPLEMENTED means no operational implementation was found. MOCK DATA means displayed
sample values are not supported by database operations. These distinctions apply per requirement.

## Week 1–10 checklist

| Week | Available evidence / scope | Classification |
| --- | --- | --- |
| 1 | `docs/week-1.md`: areas, complaint/action tables, notification APIs, login auditing, reset URL builder, private-path protection; source and native security checks support these bounded modules | COMPLETE for those foundations; delivery creation remains BLOCKED |
| 2 | No Week 2 document or authoritative plan in available files; role registration/staff modules audited below | BLOCKED for exact week attribution; do not infer missing code from a missing plan |
| 3 | `docs/week-3.md`: notification UI, mail transport, URL/security and delivery-page work; native notification checks and file-mail test pass | PARTIAL: no live email or rental-triggered events demonstrated |
| 4 | `docs/week-4.md`: area resource scoping, vehicle lifecycle, delivery assignment implementation, unavailable maintenance boundary | PARTIAL: delivery intake dependency and maintenance backend blocked |
| 5 | `docs/week-5.md`: five-role complaints, classification, investigation/outcomes, sanctions, transactional notifications | PARTIAL: area-complaint ownership and reactivation unavailable |
| 6 | No authoritative Week 6 requirement list; integration Stage 6 is messaging, not proof of Week 6 completion | BLOCKED for week mapping; messaging implementation audited below |
| 7 | No authoritative Week 7 list; integration Stage 7 is not a Week 7 completion certificate | BLOCKED for week mapping |
| 8 | No authoritative Week 8 list or acceptance criteria | BLOCKED for week mapping |
| 9 | No authoritative Week 9 list or acceptance criteria | BLOCKED for week mapping |
| 10 | No authoritative Week 10 list; human acceptance and production readiness not performed | BLOCKED |

## Admin Operations audit

| Requirement | Result and actual implementation |
| --- | --- |
| Login/logout and role portal | COMPLETE: `AuthController`, `Auth`, router active-account checks; seven real form logins/profile/logout browser regression |
| Profile/photo | COMPLETE for self-service fields and protected photo upload/delete; `ProfileController`, `ProfileMutationService`, separate review storage |
| Operational user management | COMPLETE for existing five operational roles: `AdminUserController`, `UserModel::operationalUsers`; Admin/manager accounts deliberately excluded from sanction targets |
| Search/filter/sort/pagination | COMPLETE for supported complaint, user and document lists; array-backed users filtered before paging; browser and HTTP checked |
| Suspend/ban | COMPLETE for approved targets with reason and append-only sanction history; synthetic sanctioned accounts only; original seven remain active |
| Reactivate | NOT IMPLEMENTED: no reactivation route. Do not add raw SQL status resets or a new permission |
| Area manager registration | COMPLETE for Admin registration API/service; four synthetic managers created through it; populated roster and area UI checked |
| Areas/manager assignment | COMPLETE for existing create/edit/activate/deactivate and assignment APIs, active-area enforcement; five areas/managers demonstrated; not geographic/rental routing |
| Document verification | COMPLETE for supported credential queue, protected file stream, approve/reject and notification service; 15 synthetic PNG documents, multiple statuses; browser approval checked |
| Complaint investigation | COMPLETE for five-role intake, authorized targets, severity/priority, optimistic versions and Admin-only action history; evidence attachments use protected storage |
| Resolution/dismissal/escalation | COMPLETE for existing legal transitions/reason requirements; demo data covers all five statuses; no reopening terminal cases added |
| System/complaint alerts | PARTIAL: implemented event notifications persist and deduplicate; unspecified general system/scheduled alerts are not invented |
| Bell/full notification page | COMPLETE for existing seven-role APIs, recipient-only access, persisted read state, count and session handling; populated role alerts where real events exist |
| Dashboard | PARTIAL → corrected supported totals: new Admin-only `/admin/dashboard`, real total users/pending document/open complaint counts; rentals/trends explicitly unavailable |
| Report button | PARTIAL: “Review Reports” is navigation to Complaints & Users, not an analytics/PDF/export report generator |

Dashboard findings before correction: **2,486 users, 318 active rentals, 42 pending verifications,
17 complaints**, +8.4% growth, “5 high priority”, seven rental chart bars (42/58/51/76/88/96/73),
verification percentages (78/64/86/71) and four named/timed activities were hard-coded HTML.
All fabricated operational values/activities were removed. Supported counts use SQL in a consistent
read transaction; pending means **documents**, not an inferred count of people. The activity section
now explicitly shows **the current Admin's notifications**, not a platform-wide audit log.
Refresh performs real requests, removes old counts on failure, and guards delayed responses after
session changes. No frontend local storage is used for these metrics. Existing report destination
is retained. Existing auth rules and route order are preserved; one Admin-only GET is appended.

## Area Manager audit

| Requirement | Classification / evidence / limitation |
| --- | --- |
| Login/profile/photo | COMPLETE within self-service scope; actual native seven-role checks |
| Dashboard | PARTIAL: resource links/area context exist; activity summaries explicitly unavailable |
| Delivery staff registration/list/detail | COMPLETE for manager API/service and same-area roster; 10 total drivers across multiple areas, original manager sees seven |
| Technician registration/list/detail/categories | COMPLETE for manager registration and category relationships; 10 total technicians with differing categories |
| Availability | PARTIAL: staff profile/availability fields and assignment resource checks exist; no universal manager-edit availability workflow was added |
| Vehicle CRUD/retire/restore | COMPLETE for existing lifecycle; 12 seeded vehicles plus browser-test vehicles; available/maintenance/retired demonstrated; `in_use` not manually fabricated |
| Area restrictions | COMPLETE for current assigned-active-area resource access; foreign staff detail returns 404; no district-based access expansion |
| Delivery assignment/reassignment | PARTIAL: `DeliveryModel::assign`, resource overlap/version/area checks and routes exist. No legitimate intake data can be created from this preview |
| Delivery request creation | BLOCKED: `DeliveryModel::createFromRental()` explicitly throws because rental/payment persistence is absent; no approved creation API |
| Return deliveries | BLOCKED: do not interpret arbitrary inserted deliveries as a completed rental return workflow |
| Monitoring/history | PARTIAL: existing delivery listing/status/action code; no operational intake means empty preview and no end-to-end claim |
| Late/failed alerts | NOT IMPLEMENTED as a proven scheduler/event workflow; no fabricated late/failed event data |
| Maintenance requests/assignments/reassignment | BLOCKED: missing maintenance_requests schema and corresponding operational API; page says unavailable |
| Area complaints | BLOCKED: no authoritative incident-to-area ownership. Existing fail-closed HTTP 403 is retained |
| Notifications | COMPLETE for recipient-scoped API/UI; original manager has an empty list because no legitimate manager event was fabricated |
| Messaging | BLOCKED by established permission for Admin/Area Manager. The five operational roles retain approved messaging only |

## Shared modules/security audit

- Complaints: five complainant roles with role-target restrictions; owner-only details; Admin-only
  investigation, dismissal/escalation reasons and sanctions. Area Manager access is not broadened.
- Notifications: `NotificationService`/`NotificationModel` transaction/event keys; no message body
  copied into notices; recipient-only list/read; counts independently verified against persisted rows.
  APIs support seven roles, but event coverage is not proof every role receives every event.
- Messaging: `MessageModel` conversation participants/read markers/request keys; only approved role
  pairs, real database histories; deduplication and rollback checked. Admin/manager access stays closed.
- Account restrictions: current database role/status revalidated; logout destroys identity; suspended
  or banned demo logins denied. Login identifier five-failure/IP thirty-failure limits tested inside
  a rolled-back transaction without locking out the manual accounts.
- Sessions: regenerated login ID, HttpOnly/SameSite, no-store private responses, shared API identity
  tracking, private-page clearing, delayed-response test; HTTP local preview does not demonstrate
  production HTTPS/Secure-cookie deployment.
- Uploads: actual PNG bytes via upload APIs, randomized protected paths, review-only storage;
  private backend/tmp/schema/docs paths denied. No original uploads copied or deleted by seed.
- XSS: displayed dashboard/alert text uses `textContent`; literal malicious-looking text and stale
  response clearing have dedicated checks. No blanket claim of a full penetration test.
- Password reset: trusted URL builder rejects unsafe HTTP/nonlocal, credentials, queries/fragments,
  controls and bad tokens; Host spoofing ignored. End-to-end reset routes remain deferred.
- Email: `Mailer` file-only output tested with synthetic `.test` addresses. Disabled live sendmail
  and header-injection rejection verified; no real email sent and SMTP delivery not certified.
- Documentation: integration history preserved; this report and updated Tamil manual guide separate
  operational scope, dependencies, test failures and human acceptance.

## Safe seed and demo inventory

Run from the workspace in a native PowerShell terminal while the retained preview is running:

```powershell
C:/xampp1/php/php.exe backend/tools/seed_dishanthan_demo.php
```

The script refuses any database except the retained `equipify_review_test_*` on **13307** with
exact workspace datadir identity, takes a single-process file lock, validates the HTTP isolation
marker, and uses fixed `http://localhost:18099/backend/api` endpoints. SQL is **SELECT only**;
all seed writes go through current authenticated registration, staff, area, vehicle, equipment,
document, complaint, messaging, sanction and read-state APIs. Stable natural keys/subjects and
message request keys permit resume/rerun. No DDL or production migrations. Authentication timestamps
legitimately advance; original seven identities/password hashes/roles/statuses are preserved.
The final rerun reports **zero new rows in all 14 measured tables**. This is demo preparation,
not a production restoration facility; existing reviewed classifications are retained. Do not run concurrent
manual changes while reseeding. Synthetic IDs are discovered, never assumed to be production IDs.

| Record | Prepared quantity / context |
| --- | --- |
| Users | 50 across all seven roles; active and restricted states; pending verification belongs to subtype/document state, not a fabricated users.account_status |
| Areas / managers | 5 / 5 assigned |
| Delivery personnel / technicians | 10 / 10; foreign-area resources included for authorization checks |
| Vehicles | 12 seeded; 2 additional synthetic vehicle records created by browser lifecycle tests = 14 |
| Equipment | 20; no fake on-rent workflow |
| Documents | 15 real stored synthetic PNG attachments; pending/verified/rejected |
| Complaints | 25 across all five complainant roles, all eight categories and supported priorities/severities/statuses |
| Investigation actions | 85 after seed; browser outcome tests add genuine API-generated actions (final inventory below) |
| Notifications | 82 after seed; browser workflow/sanction tests add legitimate events (final inventory below) |
| Conversations / messages | 5 / 15; approved role pairs; durable read/unread examples |
| Deliveries / maintenance requests | 0 / unavailable; blocked instead of raw inserted fake workflows |

## Automated verification

| Check | Actual result |
| --- | --- |
| Seed repeat | PASS: no duplicate business rows; zero deltas in 14 tables; original seven preserved |
| Native seven-role/route/session/private paths | PASS: 385 checks (included in 667 below) |
| Native HTTP/demo/ownership/counts/role/privacy | PASS: 667 combined checks (final rerun; earlier 661 before additional workflow events) |
| Populated Admin/manager browser | PASS: 44 checks; documents, users, complaints, search/filter/sort/page, vehicle form/refresh/retire/restore, failure state and screenshots |
| Existing seven-role real form/profile/logout browser regression | PASS: 28 checks |
| Rate limit/message replay/participant/read marker/rollback/reset URL/file mail | PASS: 29 checks |
| Delayed dashboard/session/role/literal-text/error unit regression | PASS: 8 checks |
| Existing Admin frontend / notification session regression | PASS: 14 / 73 checks |
| Stage 1 bootstrap/route preservation | PASS: 472 checks; 156 routes; same 17 deferred probes; expected additions extended only for authorized Admin summary |

Do not sum overlapping suites. These are automated outcomes, not human manual testing.

Retained test limitations/failures: Stage 3/4 browser harnesses need now-absent CDP ports 19225/19223;
Stage 5 browser harness references an unavailable old Week 4 database. They were attempted and
**did not pass** in this session; the native review suite is the fresh regression evidence.
Legacy `messages_discovery_test.php` fails an old 422 assertion after active-account enforcement;
no production validation/authorization was relaxed to satisfy it. A fully refreshed stage harness
matrix remains work. Initial new harness issues (first versus regenerated cookie, actual credential
primary key, action route names, login timestamp comparison, actual 403 policy, case labels,
three-row complaint pagination and native dialog selector) were corrected in test/seed tooling.
The security harness initially lacked ListQuery; it was added and the transaction rerun passed.

## URLs and credentials

Base: **http://localhost:18099/**. Shared synthetic password: **`Equipify-Test-Only!2026`**.
The seven existing emails remain `admin`, `area_manager`, `customer`, `renting_party`,
`freelance_worker`, `delivery_personnel`, `maintenance_tech` at `@equipify.test`.
Additional seeded identities follow `demo.<role>.<number>@equipify.test`, same password;
suspended/banned demo customer accounts cannot log in. Never use them as real users.

- Admin login: http://localhost:18099/frontend/Admin/Login/index.html
- Admin dashboard: http://localhost:18099/frontend/Admin/Dashboard/index.html
- Admin complaints/users: http://localhost:18099/frontend/Admin/Complaints%20%26%20Users/index.html
- Area managers/areas: http://localhost:18099/frontend/Admin/Area%20Managers/index.html
- Documents: http://localhost:18099/frontend/Admin/Document%20Verification/index.html
- Admin notifications: http://localhost:18099/frontend/Admin/Notifications/index.html
- Manager login: http://localhost:18099/frontend/Area%20Manager/Login/index.html
- Manager dashboard: http://localhost:18099/frontend/Area%20Manager/Dashboard/index.html
- Drivers: http://localhost:18099/frontend/Area%20Manager/Delivery%20Personnel/index.html
- Technicians: http://localhost:18099/frontend/Area%20Manager/Maintenance%20Technicians/index.html
- Vehicles: http://localhost:18099/frontend/Area%20Manager/Vehicles/index.html
- Delivery assignments: http://localhost:18099/frontend/Area%20Manager/Delivery%20Assignments/index.html
- Maintenance unavailable: http://localhost:18099/frontend/Area%20Manager/Maintenance%20Assignments/index.html
- Manager notifications: http://localhost:18099/frontend/Area%20Manager/Notifications/index.html

All seven exact login URLs, session precautions and service resume/stop commands remain in
[manual-testing-guide.md](manual-testing-guide.md). Separate browser profiles are required for
simultaneous roles; tabs share the cookie. Only port 18099 has the isolated PHP prepend guard.

## 10-minute Tamil manual checklist — no record creation needed

1. **0–2 நிமிடம்:** Admin login (`admin@equipify.test`). Dashboard-இல் real users,
   pending documents, open complaints மற்றும் rentals “Unavailable” பார்க்கவும். Refresh அழுத்தவும்.
2. **2–4 நிமிடம்:** Complaints & Users → “SYNTHETIC DEMO” தேடவும். Status/priority filter
   மாற்றவும்; View Details-இல் history/முடிவு பார்க்கவும். Suspended/banned demo users பார்க்கவும்.
3. **4–5 நிமிடம்:** Document Verification → Pending/Verified/Rejected filter மாற்றவும்.
   View document-இல் synthetic image திறக்கிறதா பார்க்கவும்; புதிய ஆவணம் upload செய்யத் தேவையில்லை.
4. **5–6 நிமிடம்:** Area Managers → ஐந்து areas மற்றும் assigned managers பார்க்கவும்.
   Notifications → unread/read நிலையைச் சரிபார்க்கவும். Admin Logout செய்யவும்.
5. **6–8 நிமிடம்:** Area Manager login (`area_manager@equipify.test`). Delivery Personnel
   மற்றும் Maintenance Technicians → populated list மற்றும் View profile பார்க்கவும்.
6. **8–9 நிமிடம்:** Vehicles → available/maintenance/retired filter மாற்றவும்; ஏற்கெனவே உள்ள
   demo vehicle-இன் Edit modal திறந்து Cancel செய்யவும். புதிய records உருவாக்க வேண்டியதில்லை.
7. **9–10 நிமிடம்:** Logout → Back/Refresh. பழைய private தகவல் தெரியக்கூடாது.
   கண்ட பிரச்சினைக்கு role, URL, expected/actual, screenshot பதிவு செய்யவும்.

**ஒவ்வொரு manual case-க்கும் உங்கள் முடிவு வரும் வரை NOT RUN.** Rental/payment/maintenance/return
workflow-ஐ completed functionality எனச் சோதிக்க வேண்டாம். Area complaint denial/empty delivery list
என்பது அந்த business workflow முடிந்துவிட்டது என்று பொருள் அல்ல.

## Remaining work in priority order

1. Obtain authoritative 10-week plan and reconcile the exact weekly acceptance checklist.
2. Define/approve rental contract and logistics intake before delivery/return demonstrations;
   define maintenance ownership/scheduling schema before assignment work. No changes made here.
3. Define authoritative incident-area relationship before Area Manager complaints; preserve denial.
4. Decide whether Admin reactivation is intended and approve that permission/workflow explicitly.
5. Refresh stale stage fixtures/harnesses and finish exhaustive browser coverage for all CRUD forms,
   concurrent workflows, scheduled late/failed alerts and all dashboard/report requirements.
6. User performs the short manual checklist; then triage actual defects. Original database
   compatibility, production mail/HTTPS configuration and deployment acceptance remain separate.

## Final inventory, screenshots and Git preservation

Final read-only inventory (`tmp/dishanthan-final-inventory.json`): **50 users, 5 areas,
5 area managers, 10 delivery personnel, 10 technicians, 14 vehicles, 20 equipment,
15 credential documents, 25 complaints, 91 investigation actions, 92 notifications,
5 conversations, 15 messages, 0 deliveries**. Account states: 46 active, 1 suspended,
3 banned. Documents: 4 pending, 7 verified, 4 rejected. Complaints: 5 open, 3 under review,
7 resolved, 5 dismissed, 5 escalated. Eight freelance profiles remain pending verification.
Seed report and final guard checks confirm all seven original accounts remain active with
unchanged credentials. Demo customer 4/5/7 are banned, 6 suspended after synthetic UI tests.

Additional completed browser suite: **41 checks**, covering real classification save,
escalation/resolve forms with reason and checkbox, persisted investigation outcomes,
Suspend/Ban buttons, native staff-detail dialogs, desktop/mobile layout and all five
roles' populated complaint/message pages. Earlier supplementary attempts stopped at
harness pagination/native-dialog assertions; those runs are not counted as passes.
Final successful suite has no uncaught runtime exceptions. Existing three-row complaint
pagination required sorting before selecting an exact matching subject. Browser suites
modify synthetic records; reseeding is not a way to undo terminal complaint decisions.

Screenshot directories:

- [Populated Admin dashboard](../tmp/dishanthan-final-screens-1796610586939/admin-dashboard-desktop.png)
- [Mobile dashboard](../tmp/dishanthan-final-screens-1796610586939/admin-dashboard-mobile.png)
- [Complaints and users](../tmp/dishanthan-browser-1796609906895/admin-complaints-users.png)
- [Document queue](../tmp/dishanthan-browser-1796609906895/admin-document-queue.png)
- [Approved document](../tmp/dishanthan-browser-1796609906895/admin-document-approved.png)
- [Escalation investigation](../tmp/dishanthan-workflows-1796610369444/admin-escalation-investigation.png)
- [Resolution history](../tmp/dishanthan-workflows-1796610369444/admin-resolution-history.png)
- [Synthetic banned user](../tmp/dishanthan-workflows-1796610369444/admin-sanctioned-demo-user.png)
- [Driver details](../tmp/dishanthan-workflows-1796610369444/manager-driver-profile.png)
- [Technician details](../tmp/dishanthan-workflows-1796610369444/manager-technician-profile.png)
- [Fleet](../tmp/dishanthan-browser-1796609906895/manager-vehicles.png)
- [Retired vehicle](../tmp/dishanthan-browser-1796609906895/manager-vehicle-retired.png)
- [Customer message history](../tmp/dishanthan-workflows-1796610369444/customer-messages.png)

Final desktop and mobile screenshots were visually inspected; cards, actual values and
unavailable states render. Hosted fonts/icons/logo were deliberately blocked during offline
browser tests; resulting icon words/missing logo are a known screenshot limitation. The first
mobile capture retained an open navigation drawer after resize; final capture explicitly
closes it. No full offline visual-asset replacement was made across unrelated role pages.

Fresh final schema audit: **36 tables, 314 columns, 60 FK groups / 61 FK columns, no
structural failures or orphan groups**. Six changed/new PHP files and four JavaScript files
pass syntax checks. Scoped changed-source Git whitespace passes. **Global staged whitespace
still fails solely on the pre-existing `frontend/Renting Party/Dashboard/styles.css:342`
blank line at EOF**; that index/worktree content was preserved. This is not reported as a
clean whole-repository check.

Git checkpoint: `integration/admin-dev-week5`, HEAD
`2a362958281c97ff7630701c6737bcac902ebc2e`, MERGE_HEAD
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`. **250 staged paths and all 492 index entries
are byte-for-byte unchanged; 0 conflicts before/after.** Hash comparison confirms only
six tracked worktree files changed in this task. The existing unrelated unstaged work is
preserved. No staging, branch switch, merge abort, commit, push, deployment, original database
connection/modification or production migration occurred. Evidence:
`tmp/dishanthan-baseline.json`, `tmp/dishanthan-git-audit.json`.

Changed tracked files:

- `backend/api/index.php` — loads Admin summary controller.
- `backend/routes.php` — appends one Admin-only summary route.
- `backend/tests/integration_stage1_test.py` — retains baseline expectations, explicitly includes that one route.
- `frontend/Admin/Dashboard/index.html` — replaces mock totals/charts/activity and enables private-page clearing.
- `frontend/Admin/Dashboard/script.js` — real refresh, error/empty handling, session-scoped response guards.
- `frontend/Admin/Dashboard/styles.css` — existing grid/cards and responsive spacing.

New files:

- `backend/controllers/AdminDashboardController.php`
- `backend/tools/seed_dishanthan_demo.php`
- `backend/tests/dishanthan_http_test.php`
- `backend/tests/dishanthan_security_test.php`
- `backend/tests/dishanthan_dashboard_state_test.js`
- `backend/tests/dishanthan_browser_test.js`
- `backend/tests/dishanthan_workflows_browser_test.js`
- `docs/dishanthan-work-audit.md`

Updated existing untracked document: `docs/manual-testing-guide.md`; populated counts and link
to the short Tamil checklist replace the earlier empty-data preparation note. Ignored `tmp`
contains logs, final inventory, synthetic email artifact, browser profiles/screenshots and
read-only verification helpers; these are not staged or served over HTTP.

Primary fresh evidence: `tmp/dishanthan-seed-final.log`, `tmp/dishanthan-demo-result.json`,
`tmp/dishanthan-http-final.log`, `tmp/dishanthan-security.log`, `tmp/dishanthan-browser.log`,
`tmp/dishanthan-browser-result.json`, `tmp/dishanthan-workflows-browser.log`,
`tmp/dishanthan-workflows-result.json`, `tmp/dishanthan-seven-role-browser.log`,
`tmp/dishanthan-stage1.log`, `tmp/dishanthan-isolation-final.log`.

The isolated Apache/MariaDB remain running for manual review. Human manual testing stays
**NOT RUN**. Unknown weekly requirements, blocked dependencies and failed legacy harness
reruns are explicitly retained above rather than represented as completed work.

Cleanup: the disposable headless browser was closed; final Admin login URL returned HTTP 200
with the retained synthetic database marker. Owned Apache PID 25208 and MariaDB PID 2992
were still running. No user browser session or original XAMPP service was stopped.
