> 7 December 2026: Current GitHub preparation evidence and remaining dependencies are recorded in [Week 1-5 integration review](week1-5-github-review.md). Earlier no-push statements are historical; the current request authorizes a reviewed integration-branch push and draft PR after passing checks. No production or full Week 1-5 acceptance is claimed.

# Equipify Admin/dev integration

> Current checkpoint: Stages 1-7 preserved; Master schema audit and isolated XAMPP setup completed for the available source. Proposals A/B explicitly approved for isolated work and implemented/tested. Rental contract C and full acceptance phases remain blocked pending authoritative rules. Zero merge conflicts; no deployment, commit, push or merge approval.

## Stage 1: API bootstrap, route ownership and mail compatibility

Date: 5 December 2026 (Asia/Colombo). Scope: Stage 1 only; not Week 6.

Branch: `integration/admin-dev-week5`. HEAD remains
`2a362958281c97ff7630701c6737bcac902ebc2e`; MERGE_HEAD remains
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`. The original feature branch and
`backup/admin-week5-2a36295` remain at HEAD. No commit, push, branch switch,
merge abort, database connection, migration or real email is part of this stage.

The starting merge had 57 conflicts (32 modify/modify, 25 add/add), plus 139
non-conflicted staged paths. Only `backend/api/index.php` and `backend/routes.php`
are resolved here: **55 conflicts remain**, including seven backend files.
Previously staged incoming files remain part of the incomplete merge; their
presence in the index does not mean this stage has approved them for deployment.

### Reviewed changes

| File | Stage 1 action |
| --- | --- |
| `backend/api/index.php` | Resolve imports and preserve security/error behavior; load dependencies inside the exception boundary. |
| `backend/routes.php` | Resolve route ownership; preserve every HEAD registration, order, handler and role list; document deferred incoming endpoints. |
| `backend/core/Mailer.php` | Replace the incoming duplicate global `Mailer` with a `PlainTextMailer` adapter using the existing service. |
| `backend/controllers/PasswordResetController.php` | Use the adapter and correct the transport/scope comments; do not expose reset routes. |
| `backend/tests/integration_stage1_test.py` | Add offline route/bootstrap/mail compatibility checks. |
| `docs/integration-admin-dev.md` | Record decisions, policies, evidence, blockers and learning examples. |

`backend/services/Mailer.php`, `SendmailTransport.php`, `EmailTemplates.php` and
transport configuration are reviewed and preserved unchanged. All Mailer callers
were searched: the incoming reset controller was the plain-text caller; existing
tools and email tests continue to use the service's HTML/boolean interface.
No unrelated controller, model, frontend, SQL or conflict is resolved here.

### Ours versus incoming

Our bootstrap loads database-backed complaints, notifications, operational
messaging, area management, deliveries and sanctions. It correctly treats HTTPS
`off` as HTTP, applies HttpOnly/SameSite cookies, requires JSON for mutations,
and emits generic JSON failures.

Incoming adds imports for real profile/document/reset functionality, but also
competing fixture delivery/message/notification/complaint handlers. Controller
imports are legitimate dependency declarations; they are not permission to
register those handlers. The merged bootstrap includes ProfileController,
AdminDocumentController and PasswordResetController while retaining our
AreaController and operational imports exactly once.

Only Response is loaded outside the `try`. Session setup and mutation content
validation run first. All other imports are inside the exception boundary.
Consequently a remaining dependency ParseError is caught as Throwable and
returns the existing generic JSON 500. We do not suppress conflicts, strip them
at runtime, silently select a branch, load temporary controllers, or fall back
to fixtures. Source errors remain logged server-side.

**Current application status: blocked.** UserModel and six imported controllers
still contain conflicts, so even an ordinary GET currently returns generic 500.
This is verified safe failure, not successful application execution. No endpoint
is considered operationally accepted by the Stage 1 syntax or registry checks.

### Route ownership matrix

All 143 executable registrations are identical to `HEAD:backend/routes.php`: no new route,
method alias, handler or role is enabled. The offline test compares actual
Router registrations, including order, regex, handler and role arrays.

| Existing route family | Owner | Authorization and dependency policy |
| --- | --- | --- |
| `/auth/register*`, `/auth/login`, `/auth/logout`, `/auth/me` | AuthController | Existing public/login/session behavior; UserModel resolution and preserved login audit schema required. `/auth/me` also needs incoming profile-photo model methods later. |
| `GET /notifications`, `/notifications/unread-count`; `POST /notifications/read` | NotificationController | Existing seven roles; active-account revalidation, session recipient, real read state and event visibility retained in our controller contract. Controller conflict remains. |
| `/freelancer/notifications*` | NotificationController | Existing freelancer aliases use the same real persistence; never FreelanceWorkerMockController. |
| `/complaints` reads, metadata, targets, evidence | ComplaintController | Existing reader/submitter lists retained. Area Manager remains denied by the preserved controller's live policy; declaring it in reader roles is not a grant of area ownership. Owner/evidence checks remain mandatory. |
| `/complaints/{id}/classification`, `/status`, `/resolve`, `/dismiss`, `/escalate`, target sanctions/history | ComplaintController | Existing active Admin, version, transition, private history and transactional notification policy. No policy widening. |
| `/freelancer/complaints` GET/POST | ComplaintController | Existing real complaint aliases retained. |
| `/admin/users`, `/{id}/suspend`, `/{id}/ban`, `/{id}/sanctions` | AdminUserController | Existing active Admin checks and operational target policy, immutable sanction history, no restore/deactivate bypass. Controller and UserModel conflicts remain. |
| `/admin/areas*`, `/admin/area-managers*` including `/{id}/area` | AreaController / AreaManagerController | Existing Admin role lists and area assignment rules. No use of district as a replacement for operational area. |
| `/area-manager/area`, personnel and technician list/detail/registration | AreaManagerController / DeliveryPersonnelController / MaintenanceTechController | Existing manager/area authorization and real resource models. |
| `/area-manager/deliveries*` | DeliveryController | Existing manager scope, resource eligibility, availability, versioned assignment/reassignment, lifecycle and cancellation. No fixture driver handler substitution. |
| `/area-manager/vehicles*` | VehicleController | Existing manager/area policy, real fleet, retirement and restore. |
| `/customer`, `/renting-party`, `/freelancer`, `/delivery-personnel`, `/technician` conversation/message/discovery routes | MessageController | Exact existing five-role matrix and participant checks; no Admin/manager messaging. Authoritative conversations/participants/messages schema still missing. Existing live-account gaps require later review. |
| `/catalogue*`, `/equipment*`, Admin catalogue, renting-party equipment/type requests | Existing catalogue/equipment controllers | Existing public reads, owner-scoped mutations and Admin restrictions retained. |
| Freelancer profile, documents, portfolio, payouts, offers/bids; customer jobs | Existing controllers | Existing contracts retained. Incoming bidding/verification compatibility requires later testing. |
| Freelancer dashboard, job history, ratings, payments, invoices | FreelanceWorkerMockController | Pre-existing placeholder contracts retained only; they must not take ownership of real complaints, messages or notifications. Conflict remains. |

The exact endpoint-level source of truth is `backend/routes.php`; the table
groups related registrations for review. No competing parameter-name variants
or duplicate method/path owners are permitted.

### Incoming routes deliberately unavailable

These routes are not registered, with no environment flag to bypass review.
Testing the real Router without controllers returns 404 for absent paths;
`PUT /notifications/read` returns 405 because the path has an existing POST
owner. In the actual unfinished bootstrap, the dependency failure occurs first
and returns generic 500. These two observations must not be confused.

| Incoming methods/paths | Intended owner | Gate before later registration |
| --- | --- | --- |
| GET/PUT `/profile` | ProfileController | Live active-account/current-role checks, own-user identity, field ownership, atomic base/subtype updates and compatible UserModel/UI. Six existing generic-profile roles; freelancer keeps its richer endpoint. |
| GET/POST/DELETE `/profile/photo` | ProfileController | All seven own-account roles only after live checks, upload/type/path/cache review, cleanup and UserModel integration. |
| GET `/admin/documents`, `/{id}/file`; POST `/{id}/verify`, `/{id}/reject` | AdminDocumentController | Active current Admin; protected file access, conditional/transactional decisions and agreed aggregate verification propagation, including freelancer bidding. |
| POST `/auth/forgot-password`; GET/POST `/auth/reset-password` | PasswordResetController | Later reset stage: atomic issue/redeem/invalidate, expiry and actor-state races, trusted origin, session revocation, abuse controls, schema compatibility and reviewed delivery/failure policy. |
| POST `/admin/users/{id}/status` | Incoming AdminUserController | Not accepted: direct SQL bypasses our sanction transaction and broadens restoration/deactivation/privileged-target policy. Any future replacement needs explicit policy and audit design. |
| GET `/deliveries`; PUT `/deliveries/{id}/status` | Incoming driver controller responsibility | Real assigned-driver ownership, active-account validation, agreed lifecycle and audit/version integration. Incoming implementation uses fixtures and session state. |
| GET `/profile-extras` | Incoming delivery responsibility | No verified schema exists for those extra profile facts; do not invent real account facts from fixtures. |
| GET `/appointments`; PUT `/appointments/{id}/status` | AppointmentController | Authoritative maintenance schema, incident area, technician assignment/eligibility/scheduling and real persistence. Fixture status changes do not meet this gate. |
| GET/POST `/conversations`; GET `/conversations/{id}`; GET/POST `/messages`; GET `/messaging/contacts` | Incoming MessageController surface | Adapter to real IDs/membership/snapshots, authoritative schema and existing role policy; no fixture substitution or permission expansion. |
| GET `/notifications/counts`; PUT `/notifications/read` | Incoming NotificationController surface | Adapter to existing real recipient/read state, privacy and session-clearing contract; no mock counts. |

Incoming profile/document/reset source remains preserved for later integration.
Not registering its route is a deliberate safety boundary, not completed
implementation of its security requirements. Do not add these routes merely
because imports now exist.

### Mailer compatibility design

Previously both `core/Mailer.php` and `services/Mailer.php` declared global
`final class Mailer`. `require_once` prevents loading the same file twice; it
does not prevent two different files defining the same class. Loading both
would fail, and choosing whichever loads first would make behavior unpredictable.

There is now one authoritative `Mailer`, still in `services/Mailer.php`:

```php
public static function send(string $to, string $subject, string $html): bool
```

The preserved incoming include path loads that service and declares the distinct
adapter `PlainTextMailer`. It rejects empty/invalid UTF-8 bodies, escapes HTML
characters, preserves line breaks, and delegates to `Mailer::send()`. It returns
the service's boolean result. Both include orders are supported using
`require_once`. PasswordResetController now calls `PlainTextMailer::send()`.

Existing HTML EmailTemplates (OTP, rental acceptance, payment due and deadline
missed) and all existing callers remain unchanged. No reset workflow/template
policy is claimed complete: the reset controller still needs its later security
and mail-failure review, and its routes remain absent.

Transport controls stay in one place:

- `EQUIPIFY_MAIL_TRANSPORT=file` selects private MIME disk output.
- `EQUIPIFY_MAIL_ENABLE_SEND=0` prevents native sending.
- `sendmail` requires explicit enablement; file fallback requires explicit policy.
- `EQUIPIFY_MAIL_DIRECTORY` controls private output; default is ignored `tmp/mail`.
- Synthetic tests use `sender@example.test` and `recipient@example.test`, disable
  native mail, clear the sendmail executable, and never invoke an application
  reset handler or real SMTP profile.

The incoming address-bearing filenames/log summaries, fixed storage directory
and automatic pruning transport are replaced by the existing service's random
filenames, MIME validation, private-directory configuration and no-content-log
behavior. No existing mail files are pruned or removed in this stage.

### Verification and limits

The focused harness is `backend/tests/integration_stage1_test.py`. It runs PHP
with `-n`, mbstring only, no PDO drivers, disabled mail/network/process functions,
synthetic environment and isolated workspace sessions/mail files. It uses the
actual Router and ComplaintModel constants for registry inspection, but never
dispatches a real application handler. Handler methods in conflicted files are
checked against their HEAD source contract only, not called or claimed resolved.

Final Stage 1 results:

| Check | Result |
| --- | --- |
| Focused offline harness | PASS: 441 assertions; 143 route registrations, 26 unavailable method/path probes, mail adaptation and bootstrap safety |
| PHP syntax of four changed PHP files | PASS |
| Bootstrap dependency syntax | Non-conflicted imports PASS; seven known backend conflict files remain BLOCKED |
| Non-conflicted production class scan | PASS: exactly one global Mailer, no duplicate declarations in inspected loadable files |
| Both mailer include orders | PASS: one service, boolean interface, escaped text/line breaks and failure propagation |
| Existing email formatting/templates | PASS: 55 checks; original four templates unchanged |
| Existing isolated fallback regression | PASS: 8 cases; native mail disabled and executable cleared |
| Real emails / database / migrations | None; PDO drivers and network/process functions absent/disabled in focused harness |
| Complete application / native HTTP / database regressions | BLOCKED / NOT RUN; not an application acceptance claim |

Focused command: `python backend/tests/integration_stage1_test.py --php C:/xampp1/php/php.exe`.
Final machine-readable evidence: `tmp/integration-stage1-5vy6xw1w/results.json`. Test output contains
only synthetic messages in a fresh ignored directory. Early harness-only failures
(strict-types eval wrapping, import path parsing, built-in PDO without drivers,
and stdin STDERR handling) were corrected; the final run retains all intended
checks. No failed application assertion was hidden or reclassified as a pass.

The test also verifies 15 actual entry-point invocations (five HTTPS values
times GET, invalid-content POST and JSON POST): generic dependency failure,
JSON validation, HttpOnly/SameSite/path/lifetime flags and HTTPS `off` handling.
These are CLI entry-point checks, not native Apache/browser acceptance.

Separate existing `email_format_test.php` and `mailer_test.php` run offline.
No SMTP test, database-backed suite or migration runner is executed. Complete
application behavior, callable conflicted controllers, session revocation,
notification transactions and database workflows remain blocked/unverified.


### Remaining conflict inventory (55 files)

**Backend (7)**

- `backend/controllers/AdminUserController.php`
- `backend/controllers/ComplaintController.php`
- `backend/controllers/DeliveryController.php`
- `backend/controllers/FreelanceWorkerMockController.php`
- `backend/controllers/MessageController.php`
- `backend/controllers/NotificationController.php`
- `backend/models/UserModel.php`

**Admin (10)**

- `frontend/Admin/Area Managers/index.html`
- `frontend/Admin/Area Managers/script.js`
- `frontend/Admin/Area Managers/styles.css`
- `frontend/Admin/Complaints & Users/index.html`
- `frontend/Admin/Complaints & Users/script.js`
- `frontend/Admin/Complaints & Users/styles.css`
- `frontend/Admin/Document Verification/index.html`
- `frontend/Admin/Document Verification/script.js`
- `frontend/Admin/Document Verification/styles.css`
- `frontend/Admin/Profile/index.html`

**Area Manager (7)**

- `frontend/Area Manager/Dashboard/index.html`
- `frontend/Area Manager/Delivery Assignments/index.html`
- `frontend/Area Manager/Delivery Personnel/index.html`
- `frontend/Area Manager/Maintenance Assignments/index.html`
- `frontend/Area Manager/Maintenance Technicians/index.html`
- `frontend/Area Manager/Profile/index.html`
- `frontend/Area Manager/Vehicles/index.html`

**Customer (8)**

- `frontend/Customer/Complaints/index.html`
- `frontend/Customer/Job History/index.html`
- `frontend/Customer/Messages/index.html`
- `frontend/Customer/Messages/script.js`
- `frontend/Customer/Messages/styles.css`
- `frontend/Customer/Profile/index.html`
- `frontend/Customer/Rental History/index.html`
- `frontend/Customer/Wishlist/index.html`

**Delivery Personnel (5)**

- `frontend/Delivery Personnel/Complaints/index.html`
- `frontend/Delivery Personnel/Messages/index.html`
- `frontend/Delivery Personnel/Messages/script.js`
- `frontend/Delivery Personnel/Messages/styles.css`
- `frontend/Delivery Personnel/Profile/index.html`

**Freelance Worker (4)**

- `frontend/Freelance Worker/Complaints/index.html`
- `frontend/Freelance Worker/Complaints/script.js`
- `frontend/Freelance Worker/Dashboard/script.js`
- `frontend/Freelance Worker/Profile/index.html`

**Renting Party (5)**

- `frontend/Renting Party/Complaints/index.html`
- `frontend/Renting Party/Messages/index.html`
- `frontend/Renting Party/Messages/script.js`
- `frontend/Renting Party/Messages/styles.css`
- `frontend/Renting Party/Profile/index.html`

**Technician (5)**

- `frontend/Technician/Complaints/index.html`
- `frontend/Technician/Messages/index.html`
- `frontend/Technician/Messages/script.js`
- `frontend/Technician/Messages/styles.css`
- `frontend/Technician/Profile/index.html`

**shared (4)**

- `frontend/shared/complaints.css`
- `frontend/shared/complaints.js`
- `frontend/shared/messages.js`
- `frontend/shared/notifications.js`

### Learning: how these pieces work in Equipify

**API entry point.** A browser asks for a URL such as
`/backend/api/notifications`. The API rewrite sends that request to
`backend/api/index.php`. This file starts the session, checks the request's
content type, loads dependencies, determines the relative path, and dispatches:

```php
$router = new Router();
require __DIR__ . '/../routes.php';
$router->dispatch($method, $path);
```

One front door gives requests consistent session and error behavior. Importing
a controller makes its class available; a route registration makes an action
reachable. Stage 1 intentionally separates those decisions.

**Router and Controller.** This real line in `backend/routes.php` assigns one
method/path to one handler and its role gate:

```php
$router->add('GET', '/notifications', [NotificationController::class, 'index'], $notificationRoles);
```

`Router::dispatch()` matches the path and HTTP method, calls
`Auth::requireRole()`, extracts parameters such as `{id}`, then calls the
controller method. A Controller validates the request and coordinates work.
The database-backed NotificationController contract also calls
`Auth::requireActiveAccount()` and uses the session user as recipient. A URL
role check alone is not enough to establish current account status or ownership.
That controller still needs conflict resolution; this describes the retained
contract rather than claiming it currently executes.

**Duplicate classes.** PHP class names identify one definition in a process.
Two different files cannot both declare `class Mailer`. The new adapter has a
different name and explicitly calls the one service, so file load order no
longer decides which incompatible mail implementation is used.

**Service layer.** A Service holds reusable application behavior. In
`backend/services/DocumentVerificationService.php`, deciding a credential starts
a transaction, updates the document conditionally, updates business verification
when relevant, then commits; failures roll back. The service is preserved but
its routes remain deferred pending active-Admin and verification-policy review.
The Mailer service similarly centralizes validation, formatting and transport
policy so every caller uses the same controls.

**Frontend to backend.** An existing example from our shared notification UI is:

```javascript
EquipifyApi.post('/notifications/read', { notification_id: Number(n.notification_id) });
```

`frontend/shared/api.js` sends JSON using `fetch()`, with
`credentials: 'same-origin'` so the session cookie accompanies the request.
The entry point validates JSON, the Router selects `markRead`, and the real
controller/model restricts the update to the session recipient. `Response::ok()`
returns a JSON envelope; the API helper exposes `{ok, status, data, error}` for
the UI to render. The helper also rejects delayed replies after a session change.
A mock function that only changes localStorage does not perform this server
authorization or database persistence.

Stop after Stage 1. Further conflict resolution, endpoint enablement and any
commit/push require the user's next approval.


## Stage 2: Complaint management and account sanctions integration

Date: 5 December 2026 (Asia/Colombo). Stage 1 checkpoint approved; Stage 2 only.
Branch, HEAD, MERGE_HEAD, feature and backup references remain unchanged.
Starting inventory: 55 conflicts and 143 non-conflicted staged paths. Stage 1
previously passed 441 offline assertions, 55 email-format checks and 8 fallback
cases. Its bootstrap, route registry, mail adapter and reset caller are preserved.

### Resolved inventory and integration decisions

This stage resolves **14 conflicts**, leaving **41** (four backend and 37 frontend).
Four automatically merged role complaint initializers are also reconciled. Three
focused test files are added; this document is updated. Only these 22 paths are
reviewed/staged by Stage 2; pre-existing staged incoming work is not a deployment
approval.

| Resolved conflicted file | Decision |
| --- | --- |
| `backend/controllers/AdminUserController.php` | Retain active Admin, operational-user array, audited suspend/ban and history; no unrestricted status route. |
| `backend/controllers/ComplaintController.php` | Retain the complete Week 5 database controller; incoming fixture implementation lacks required persistence, versions, evidence and privacy. |
| `backend/models/UserModel.php` | Retain sanction engine; combine incoming findAccount/profilePhotoPath/setProfilePhoto and real business/list metadata. Exclude direct status setter and privileged target expansion. |
| `frontend/Admin/Complaints & Users/index.html` | Retain real complaint DOM/forms/dialogs; combine compatible notification navigation and avatar hooks. No mock stores or facade scripts. |
| `frontend/Admin/Complaints & Users/script.js` | Combine incoming search/filter/business display with existing array API, global-before-page sorting and audited suspend/ban; add session/view stale-response protection. |
| `frontend/Admin/Complaints & Users/styles.css` | Keep existing responsive/modal rules; scope incoming business/contact, filter and pager styling to the operational-user card. |
| `frontend/Customer/Complaints/index.html` | Retain real complaint DOM/forms/dialogs; combine compatible notification navigation and avatar hooks. No mock stores or facade scripts. |
| `frontend/Delivery Personnel/Complaints/index.html` | Retain real complaint DOM/forms/dialogs; combine compatible notification navigation and avatar hooks. No mock stores or facade scripts. |
| `frontend/Freelance Worker/Complaints/index.html` | Retain real complaint DOM/forms/dialogs; combine compatible notification navigation and avatar hooks. No mock stores or facade scripts. |
| `frontend/Freelance Worker/Complaints/script.js` | Remove incompatible initPage call; shared real module self-initializes once. |
| `frontend/Renting Party/Complaints/index.html` | Retain real complaint DOM/forms/dialogs; combine compatible notification navigation and avatar hooks. No mock stores or facade scripts. |
| `frontend/Technician/Complaints/index.html` | Retain real complaint DOM/forms/dialogs; combine compatible notification navigation and avatar hooks. No mock stores or facade scripts. |
| `frontend/shared/complaints.css` | Retain scoped classification, history, sanction and responsive rules; avoid broad incoming generic selector replacements. |
| `frontend/shared/complaints.js` | Retain real API/session/version/target/evidence workflow; incoming facade and initPage mock contract is incompatible. |

Additional reviewed files:

- Customer, Delivery Personnel, Renting Party and Technician `Complaints/script.js`:
  remove incoming `EquipifyComplaints.initPage()` calls. The shared real module
  self-initializes; comments explain the contract. These files are intentionally
  inert even if loaded later, rather than raising an undefined-facade error.
- `backend/tests/integration_stage2_router.php`: focused isolated server only.
- `backend/tests/integration_stage2_test.php`: actual HTTP/SQL tests for incoming
  profile methods, legacy list envelope, five-role submission and revocation.
- `backend/tests/integration_stage2_frontend_test.js`: executes real Admin JS with
  DOM/API adapters; verifies filters, sorting/pagination, sanctions and session clearing.

The incoming read-only business/contact presentation is preserved without enabling
its broader moderation policy. `GET /admin/users` remains an array, not a new
pagination envelope. It adds only `business_name` and `created_at`; the existing
operational role restriction remains. The Admin UI searches/filters/sorts the
complete real response before applying a 10-row page. This preserves clients and
avoids sorting only the visible page. Fetching the complete list remains a scaling
limitation; an explicitly versioned server-pagination contract can be reviewed later.
No unused broad `pageForAdmin` or unrestricted `setAccountStatus` method is imported.

### Preserved behavior and security boundary

ComplaintController, AdminUserController and shared complaint logic retain our
reviewed implementation because the incoming alternatives implement fixtures or
browser-local workflows. Both versions and dependencies were inspected; this is
an explicit semantic decision, not blanket branch selection. UserModel's sanction
methods are unchanged; three incoming profile/photo methods are added without
redeclaring existing methods. Automatically merged AuthController can now resolve
its required photo method. Profile routes remain deferred by Stage 1.

All five complainant roles retain real target IDs and role validation, own-complaint
access, evidence MIME/size checks and authorized streaming. Admin classification
retains nullable severity/priority, shared expected_version, deterministic filtering,
sorting/paging, reasons, resolve/dismiss/escalate transitions and private history.
Standalone and complaint-linked sanctions retain actor/target row locks, current
account validation, immutable history, deactivated snapshots, transactional notices,
version checks and rollback behavior. Notifications retain event identity/deduplication.
No reactivation, deactivation, restoration or Admin/Area Manager moderation is added.

Area Manager listing/metadata/details/evidence/history remain fail-closed. No
ownership is inferred from district, personnel assignment, current target area or
role. No rental/payment/messaging/maintenance relationship is invented. The unchanged
Area Manager complaints page uses the retained shared unavailable state.

Incoming complaint role scripts and styles were reviewed. Page-only CSS additions
are presentation-only and compatible. `complaints-api.js`, `complaints-mock.js`,
JSON fixtures and unrelated inbox prototypes are preserved, but none is loaded by
the six resolved complaint pages. Real complaint pages do not load inbox mocks.
Compatible navigation links do not grant backend permissions or establish the
unresolved destination pages as production-ready.

### Database order and isolation

No SQL file is edited, renumbered or applied to the original equipify database.
The reviewed order remains base schema -> classification -> workflow -> account
sanctions -> sanction-status compatibility. Notification event keys depend on base
notifications and must exist before new notification writers. Partial extensions
continue to fail closed. Week 4 assignment and the broader 029-035 cross-branch
manifest collisions remain external dependencies, not solved here.

A new MariaDB datadir was initialized under
`tmp/integration-stage2-db-6af5baecf6e64d74b1e96c8333425b5a/mysql-data`, bound only to
127.0.0.1:13307. `SELECT @@port, @@datadir` verified it before test schema creation.
Each installation/upgrade fixture creates a new synthetic database; the principal
fixture was `equipify_week4_test_20261205_034139_a9539ded`. Existing original databases
and default port 3306 were not used. Synthetic schema applications are test setup,
not production migration execution. Mail sending is disabled; no SMTP is invoked.

### Verification results

| Check | Result |
| --- | --- |
| PHP syntax: three resolved backend files and two new PHP test files | PASS |
| JavaScript syntax: shared complaint, Admin list and five role initializers | PASS |
| Six complaint pages: real DOM, required scripts, target/evidence fields, no runtime mock source | PASS |
| Classification and incomplete-schema safeguards | PASS: 74 |
| Workflow/transitions/reasons/rollback | PASS: 120 |
| Historical workflow schema upgrade | PASS: all existing complaint/audit fields preserved |
| Sanction status compatibility/upgrade | PASS: 19 |
| Sanction/security/immutable history/atomicity | PASS: 415 |
| Notification legacy/partial upgrade | PASS: 30 |
| Notification events/privacy/rollback | PASS: 198 |
| Notification process races | PASS: 4 race + 3 persisted recipient/dedup checks |
| Sanction process races | PASS: 4 race + 8 persisted history/version/privacy checks |
| Classification/workflow process races | PASS: 8 |
| Sanction actor/target revalidation | PASS: 16 |
| Workflow actor revocation under lock | PASS: 20 |
| Complaint HTTP authorization/filter/evidence | PASS: 137 |
| Workflow HTTP history/privacy | PASS: 98 |
| Sanction HTTP authorization/privacy/session | PASS: 113 |
| Area ownership fail-closed/reassignment/forged context | PASS: 514; positive area access remains blocked |
| Injection/literal content/evidence/CSRF HTTP | PASS: 66 |
| New profile/list/five-role submission/evidence/revocation HTTP+SQL | PASS: 300 |
| New real Admin JS API/filter/paging/sanction/session harness | PASS: 14 |
| Live Chrome classification/responsive/stale/session behavior | PASS: 32 |
| Live Chrome workflow/history/privacy | PASS: 24 |
| Live Chrome linked-sanction confirmation/history/privacy | PASS: 25 |
| Live Chrome Area Manager unavailable state | PASS: 39 |
| Unmodified Stage 1 regression after marking reviewed resolutions | PASS: 441; all 143 routes and 26 deferred request probes retained |
| Final scope/index/ref/schema/whitespace audit | PASS: only 22 reviewed paths changed; all 41 unrelated conflicts and Stage 1 source/test files preserved |

The HTTP/browser checks use the **focused Stage 2 router**, loading only current
resolved Auth/Complaint/AdminUser controllers and the actual Stage 1 route registry.
It never loads branch snapshot controllers or substitutes production handlers.
Unrelated APIs return 503. The unresolved shared notification script explicitly
returns HTTP 503 in this harness: it is not replaced with a successful stub. The
browser passes therefore cover complaint components, not the notification bell or
complete site. Marker headers identify both synthetic DB and focused test scope.
The normal API bootstrap remains blocked by four unrelated backend conflicts.

The disposable browser uses a new workspace profile. A first launch did not expose
its debug port; a second isolated headless launch succeeded. The 320px sanction
confirmation and desktop classification screenshots were visually inspected;
external icon/font resources were unavailable, so font/icon appearance is not
accepted by these screenshots. Human/screen-reader acceptance remains outstanding.
An initial Stage 1 rerun while resolved paths were still unmerged in the index
stopped at its index-based syntax classification; after marking this stage's
reviewed paths resolved, its unchanged 441 assertions passed. Notification fault injection intentionally
logs persistence failures; its PHP assertions pass. PowerShell treated those stderr
lines as native error records; they are not unexpected persistence acceptance.

Evidence: `tmp/integration-stage2-*.log`, the `week5-browser-*` directories named
in browser logs, and the Stage 2 baseline/index audit under ignored `tmp`.
No existing test assertion is removed or weakened. Results are reported by suite,
not combined into a misleading total of overlapping checks.

Final Stage 1 regression evidence: `tmp/integration-stage1-1tym7eal/results.json`.
Final scope evidence: `tmp/integration-stage2-final-audit.json`. The owned disposable
browser, focused PHP server and verified isolated MariaDB were shut down after
testing; synthetic databases, datadir and logs are retained. Earlier active-test
metadata was restored rather than leaving a pointer to the stopped focused server.

### Remaining blockers

Four backend conflicts remain: DeliveryController, FreelanceWorkerMockController,
MessageController and NotificationController. There are 37 unrelated frontend
conflicts, including shared messages/notifications. Full API startup, production
notification UI, messaging schema, native Apache, authoritative complaint-area
ownership, rental/payment history/events and maintenance assignments remain
unaccepted. Incoming profiles/document verification/password reset remain
unregistered, with their Stage 1 security gates unchanged. Prototype navigation
and mock data are not evidence of completed backend functionality.

### Learning: Controllers, Models, authorization and transactions

1. **A Controller handles an HTTP action.** In
   `backend/controllers/ComplaintController.php`, `store()` reads JSON, checks the
   active session, validates the target and input, prepares evidence and calls
   the Model. It sends a response rather than rendering SQL directly into HTML.

   ```php
   Auth::requireActiveAccount();
   Auth::requireRole(array_keys(ComplaintModel::TARGET_ROLES));
   $in = Router::jsonBody();
   ```

2. **A Model performs database work.** `backend/models/ComplaintModel.php` holds
   `insert()`, `find()`, `listing()`, `canTarget()` and `canView()`. It uses PDO
   prepared statements and current database state. It does not trust a browser
   to decide ownership or to provide the actor identity.

3. **The Controller calls the Model with validated values.** The actual call in
   `ComplaintController::store()` is:

   ```php
   $complaintId = ComplaintModel::insert(
       (int) Auth::userId(), (string) Auth::role(), (int) $id, $input, $path
   );
   ```

   The actor comes from the session; `$id` is the validated target, `$input` holds
   validated complaint fields, and `$path` is the protected stored evidence path.
   The Model revalidates relevant account state under locks before persisting.

4. **Frontend to MySQL.** `frontend/shared/complaints.js` builds the real payload:

   ```javascript
   var payload = { against_user_id: Number(form.elements.against_user_id.value),
     category: form.elements.category.value,
     subject: form.elements.subject.value.trim(),
     description: form.elements.description.value.trim() };
   return EquipifyApi.post(endpoint, payload);
   ```

   `frontend/shared/api.js` sends JSON with the session cookie. The API entry
   point checks the request, `backend/routes.php` selects `ComplaintController::store`,
   and the Model inserts into MySQL. The UI reloads authoritative persisted data.
   Typing into a mock localStorage form cannot perform this authorization/transaction.

5. **Authentication identifies you; authorization decides what you may do.** A
   valid Customer session is authenticated, but cannot read someone else's
   evidence or Admin history. A valid Area Manager session is still denied
   complaints because incident ownership is unavailable. An old Admin cookie
   loses access when the database role/status changes. `Auth::requireActiveAccount`,
   role gates, `ComplaintModel::canView` and row-lock revalidation enforce different
   parts of that policy.

6. **Transactions keep related changes together.** In
   `backend/models/UserModel.php`, `sanction()` locks actor/target users, updates
   account status, inserts `account_sanctions`, writes a linked complaint action
   when applicable, and calls `NotificationService::accountSanction()` before
   committing. If the audit or required notification cannot persist, rollback
   leaves the account/complaint/history unchanged. Savepoints preserve callers'
   outer transactions. A separate independent notification write could otherwise
   announce an action that failed, or silently omit a required notice.

7. **Audit history records decisions rather than replacing them.**
   `backend/models/ComplaintActionModel.php::classify()` and `changeStatus()` append
   actor, previous/new values, reasons and timestamps to `complaint_actions`.
   The shared `complaint_version` detects stale decisions:

   ```javascript
   { severity: selects.severity.value || null,
     priority: selects.priority.value || null,
     expected_version: item.complaint_version }
   ```

   Admin reads `/complaints/{id}/history`; owners receive permitted public outcomes,
   not private investigation/sanction reasons. `account_sanctions` has append-only
   triggers and linked action snapshots. A repeated/no-op action does not fabricate
   another decision, and concurrent stale actions return conflict instead of
   overwriting another Admin's decision.

Stop after Stage 2. No commit/push or further stage is authorized by this checkpoint.

## Stage 3: Profile management and document verification

Date: 5 December 2026 (Asia/Colombo). Stop at this checkpoint for approval.

### Scope and conflict inventory

Starting inventory: 41 unresolved paths. This stage resolves **10**, leaving
**31**. The ten resolved paths are the seven `frontend/<role>/Profile/index.html`
files (Admin, Area Manager, Customer, Renting Party, Freelance Worker, Delivery
Personnel, Technician) and `frontend/Admin/Document Verification/index.html`,
`script.js`, `styles.css`.

Thirty-three reviewed paths comprise this stage. In addition to those ten, the
seven corresponding profile scripts, `frontend/shared/profile.js`, `profile.css`
and `session.js` are integrated. Backend compatibility changes are confined to
`backend/controllers/ProfileController.php`, `FreelanceWorkerController.php`,
`AdminDocumentController.php`, `backend/core/Upload.php`, `backend/routes.php`,
`backend/services/DocumentVerificationService.php` and the new
`ProfileMutationService.php`. Test changes are the existing Stage 1 harness and
four new `backend/tests/integration_stage3_*` harnesses, plus this document.
`UserModel`, AuthController, subtype models, CredentialDocModel and all schema
files were reviewed without changing their completed Stage 2 implementations.
The complete explicit path list and baseline are retained in ignored
`tmp/integration-stage3-reviewed-paths.json` and `tmp/integration-stage3-baseline.json`.

Our existing session protections, richer freelancer profile/portfolio, real
Area Manager assignment and database-backed operations remain. Incoming supplies
real profile/photo contracts and the real credential queue/review UI. These are
combined with live authorization, serialized writes, protected files and private
UI clearing. Fixture inbox loaders were removed from these pages; the driver
profile no longer requests `profile-extras` or presents fixture experience,
biography or vehicle claims. Unrecorded driver facts say `Not recorded`.
Area Manager assignment comes from areas/area-manager relationships, never a
user-editable district. Its assignment control is read-only.

### Route ownership matrix: Stage 1 update

All **143 original registrations remain an exact ordered prefix**, with the same
handlers and role arrays. Nine additions bring the total to **152**; no duplicate
handler competes with an original route. The Stage 1 deferred matrix is historical:
only its profile/document rows are now enabled as specified below. Seventeen
other deferred request probes remain denied, including reset, fixture delivery,
maintenance and unrestricted account-status mutations.

| Method and route | Controller method | Required current account |
|---|---|---|
| GET `/profile` | ProfileController::show | Active own account, six generic-profile roles |
| PUT `/profile` | ProfileController::update | Same; owned field whitelist only |
| GET `/profile/photo` | ProfileController::showPhoto | Active own account, all seven roles |
| POST `/profile/photo` | ProfileController::uploadPhoto | Same; validated image only |
| DELETE `/profile/photo` | ProfileController::deletePhoto | Same; own photo only |
| GET `/admin/documents` | AdminDocumentController::index | Active current Admin |
| GET `/admin/documents/{id}/file` | AdminDocumentController::file | Active current Admin, protected file |
| POST `/admin/documents/{id}/verify` | AdminDocumentController::verify | Active current Admin + admins record, rechecked under lock |
| POST `/admin/documents/{id}/reject` | AdminDocumentController::reject | Same; required rejection reason |

The six generic roles are customer, renting_party, maintenance_tech,
delivery_personnel, area_manager and admin. Freelance workers retain their
existing `/freelancer/profile` handler and richer document/portfolio endpoints;
this stage hardens their current-account checks without changing route ownership.
The Stage 1 harness asserts the exact original 143, the exact nine new methods,
patterns, handlers and role lists, unique ownership and the remaining deferrals.
No previous preservation assertion was removed to accommodate a failure.

### Security and transaction decisions

`Auth::requireActiveAccount()` checks current database role/status on protected
operations. Session identity determines the user ID; payload role, status,
verification and assigned-area fields cannot grant privileges. Profile mutations
use `ProfileMutationService::run`: lock the users row, recheck current role and
active status, lock the expected subtype, then commit users and subtype together.
Missing subtypes fail with 409. Duplicate phone/NIC fails with 422. Rollback
preserves both tables, including failures after the first update. Nested calls
use savepoints. These locks serialize writes with existing account sanctions.

Photos accept only validated JPEG/PNG/WebP, at most 2 MiB. Random server-generated
names, exact storage path syntax, realpath containment, symlink rejection and
content MIME checks protect reads. Clients use `/profile/photo`, not a supplied
storage URL. Reads are private/no-store with nosniff and sandbox headers. Failed
replacement deletes the new orphan while preserving the old photo; successful
replacement/delete removes the old photo after the write commits. Partial disk
writes are discarded. Existing storage denial rules remain in place.

`DocumentVerificationService::decide` locks actor and owner users in stable order,
checks live active Admin plus admins subtype, locks/reloads the document and
performs a pending-only decision. Concurrent requests produce one success and one
409; a repeated decision cannot overwrite reviewer/reason. Rejection requires a
bounded nonempty reason. The established renting-party business-registration
propagation is atomic, requires its subtype and uses the newest submission;
approving an older document cannot overwrite the newer decision. Protected file
reads validate path, containment and MIME, and never trust document file_url alone.

Shared UI helpers bind async work to `EquipifyApi.sessionVersion()`. Session
change/logout clears identity, avatars, inputs, modals and private main content.
Late profile/document responses and pending FileReader conversions cannot restore
private content or submit a photo for the next signed-in user. Hidden private
pages clear and reload when visible; bfcache restoration reloads. Successful
freelancer edits refresh the session header. Responsive grid constraints fix an
observed Customer tablet overflow.

### Freelancer verification: explicit unresolved policy

The schema and existing registration/profile requirements do not define a complete
required credential set, any-versus-all approval rule, expiry handling or rejection
precedence. The banner mentions NIC/licences/certificates but is not an aggregation
policy. Therefore individual document approval **does not promote**
`freelance_workers.verification_status`. Existing verified statuses are preserved;
a pending freelancer remains unable to bid (403), even after one credential is
approved. Required decision: define the credential types required for each worker,
aggregation, replacement/expiry/rejection rules and who can override eligibility.
Positive end-to-end approval-to-bidding acceptance is blocked pending that policy.
No inference from fixtures or a frontend success message substitutes for it.

### Verification results and practical limits

All databases used here were newly created synthetic `equipify_week4_test_*`
databases on a newly initialized, workspace-owned MariaDB instance at loopback
13307. No connection to the original database or production migrations was used.
Focused HTTP servers at 18088 (Stage 3) and 18087 (unchanged Stage 2 router) load
only resolved controllers. Real SMTP/email sending was not invoked.

| Check | Result |
|---|---|
| Stage 3 HTTP + SQL profile/photo/document/security/rollback | PASS: 540 |
| Stage 3 separate-process review races, actor revocation, profile role change and outer rollback | PASS: 8 |
| Stage 3 real browser, all seven profiles, live saves, protected documents, approve/reject, session clearing, delayed photo conversion, responsive widths 1440/768/390/320 | PASS: 68 |
| Updated Stage 1 bootstrap, mailer, ordered routes, ownership and deferrals | PASS: 460 |
| Unchanged Stage 2 HTTP + SQL | PASS: 300 |
| Unchanged Stage 2 frontend VM regression | PASS: 14 |
| Existing classification/workflow/sanction/notification model suites | PASS: 74 / 120 / 415 / 198 |
| Existing sanction compatibility / notification upgrade | PASS: 19 / 30 |
| Existing synthetic historical workflow upgrade | PASS |
| Existing notification races / sanction races / workflow races | PASS: 7 / 12 / 8 |
| Existing sanction actor / workflow actor revalidation | PASS: 16 / 20 |
| Existing complaint / workflow / sanction HTTP suites | PASS: 137 / 98 / 113 |
| Existing fail-closed Area Manager ACL / injection-content-evidence-CSRF | PASS: 514 / 66 |
| Reviewed PHP and JavaScript syntax, scoped whitespace | PASS |
| Complete production bootstrap, notification and messaging UI | BLOCKED by unrelated merge conflicts |
| Freelancer aggregate verification-to-bidding success | BLOCKED by missing authoritative policy |

Backend tests cover all seven roles, revoked read/write/photo requests,
unauthenticated and cross-account access, duplicate identity fields, injected
transaction failures, invalid/oversize photos, failed replacement cleanup,
protected files, Admin-only queue/search/filter, duplicate decisions, business
propagation and traversal/MIME rejection. Test code is staged only in the
pending index; synthetic outputs remain ignored in tmp.

During testing, initial failures exposed real Customer tablet overflow and a stale
freelancer header; both were fixed and browser checks rerun. A PHP test server
startup lacked a writable upload temporary directory for oversized requests; the
harness configuration was corrected to workspace-owned upload/sys temp directories
and the full backend suite rerun. The oversized-input assertion remains. Browser
screenshots are in `tmp/integration-stage3-browser-1796444804502`. External icon
fonts were unavailable in the isolated browser, so icon typography is not accepted
by these checks; existing area-label encoding also needs later visual cleanup.
Regression summaries/logs are retained under `tmp/integration-stage3-regressions.json`
and `tmp/integration-stage3-regression-*`.

The main application still has four backend conflict files: DeliveryController,
FreelanceWorkerMockController, MessageController and NotificationController.
Shared notifications.js/messages.js and other frontend modules remain unresolved.
Notification references stay in the integrated pages; the focused harness explicitly
returns 503 for unresolved notification JavaScript. This is not successful
notification UI acceptance. No mock replacement was introduced. Other remaining
blockers (conversation participants, rental/payment history, maintenance, complaint
incident-area ownership, delivery event creation and password reset) are not
resolved by Stage 3. Fail-closed Area Manager complaint access is unchanged.

Final Git audit: branch/HEAD/MERGE_HEAD/feature/backup references match the starting
checkpoint. Exactly 33 index paths changed; ten conflict paths resolved and all
31 remaining conflict index entries are byte-for-byte unchanged. All tracked
worktree files outside the review list match their starting hashes, including
schemas and prior regression tests. No nonconflicted unstaged changes remain.
Scoped staged whitespace checks passed. Audit details and the full remaining
inventory are in `tmp/integration-stage3-final-audit.json`. The workspace-owned
test MariaDB, focused PHP servers and isolated browser were stopped; synthetic
files/logs were retained and prior Stage 2 metadata restored. No commit, push,
branch switch, merge abort, original database write, real email or Week 6 work
occurred.

### Learning: the seven connections in actual Equipify code

1. **Frontend to database.** `frontend/Customer/Profile/script.js` submits with
   `EquipifyApi.put('/profile', payload)`. The route selects
   `backend/controllers/ProfileController.php::update()`, which validates owned
   fields and calls `UserModel::updateProfile` plus the matching subtype update.
   A later GET returns persisted values; the browser is not the database.

2. **Separate common and role data.** `users` stores shared identity, phone, role
   and account status. `customers` stores customer-only information, while
   `freelance_workers` stores the richer professional profile. This avoids adding
   every profession's optional fields to every account. The profile controller
   chooses its subtype from a fixed server-side role mapping.

3. **Primary and foreign keys.** `users.user_id` identifies one account.
   Role-table `user_id` refers to that same account, rather than an unrelated
   person. `credential_docs.user_id` identifies the document owner. For example,
   the actual lock in `ProfileMutationService::run` is:
   ```php
   $stmt=$db->prepare('SELECT * FROM users WHERE user_id=? FOR UPDATE');
   $stmt->execute([$id]);
   ```
   Here `$id` comes from the authenticated session, not a profile form's target ID.
   Database foreign keys enforce valid references; authorization still decides
   whether the caller may use a valid reference.

4. **Controller, Model, Service.** `ProfileController::update` interprets HTTP
   input. `UserModel::updateProfile` handles a users-table write.
   `ProfileMutationService::run` coordinates current-account locking and the
   transaction across writes. `AdminDocumentController::verify` delegates the
   business decision to `DocumentVerificationService::decide`, which calls
   `CredentialDocModel::decide`. Each layer has a different responsibility.

5. **Uploading differs from viewing.** `frontend/shared/profile.js` converts a
   selected file to the JSON upload contract. `Upload::prepare` verifies decoded
   bytes/type/size and `Upload::store` chooses a random name. The server persists
   the path. Later `ProfileController::showPhoto` authenticates a new GET and reads
   only that account's permitted file. Knowing a storage path grants no access.
   The browser requests the protected `/profile/photo` endpoint with its session.

6. **Transactions prevent half a decision.** Document approval can change both
   `credential_docs` and the renting-party verification status. In
   `DocumentVerificationService::decide`, both happen between `beginTransaction`
   and `commit`; an exception executes `rollBack`. A failed second write cannot
   leave an approved document and stale business status. `FOR UPDATE` plus the
   pending-only decision prevents two reviewers overwriting each other. Nested
   transactions use a savepoint so the caller can still roll everything back.

7. **Authentication and authorization.** A cookie identifies a session;
   `Auth::requireActiveAccount()` checks the live user. Route role arrays restrict
   which controller may run, and profile methods derive their user ID from Auth.
   Before writing, `ProfileMutationService::run` checks again under the row lock:
   ```php
   if (!$account || $account['role']!==$role || $account['account_status']!=='active')
       throw new DomainException('Your account or role changed. Please sign in again.',403);
   ```
   Thus an authenticated Customer cannot approve documents, a suspended user cannot
   edit a profile, and a stale Admin session cannot win a race against revocation.

Stop after Stage 3. No commit/push or next-stage implementation is authorized.

## Stage 4: Area management and delivery operations

Date: 5 December 2026 (Asia/Colombo). Stage 3 checkpoint approved by the user.
Actual starting inventory verified from Git: **31 conflicted paths**. Stage 4
resolves **10**, leaving **21**. Branch remains `integration/admin-dev-week5`,
HEAD `2a362958281c97ff7630701c6737bcac902ebc2e`, MERGE_HEAD
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`. Both original feature and backup refs
remain at HEAD. No later stage or Week 6 is included.

### Resolved inventory and comparison of implementations

| Conflicted path | Resolution and reason |
|---|---|
| `backend/controllers/DeliveryController.php` | Retain our operational database-backed controller unchanged from stage 2 of the merge index. Incoming is a competing fixture implementation with pending_pickup/delayed statuses and session-only writes. Its index/status/profileExtras methods are incompatible with the verified area/assignment contract. Do not combine those handlers. |
| `frontend/Admin/Area Managers/index.html` | Preserve real area CRUD, seven-column manager list, assignment and registration forms. Combine incoming identity/avatar, profile/messages/notification navigation and real manager counters. Exclude incoming unrestricted status form and mock inbox scripts. |
| `frontend/Admin/Area Managers/script.js` | Preserve real manager registration, active-area selection, assignment/unassignment and fleet-handover restrictions. Add compatible district presentation filter and API-derived statistics, plus session-bound callbacks. Do not adopt broad moderation controls. |
| `frontend/Admin/Area Managers/styles.css` | Preserve long-name/description and accessible assignment-dialog layout; add scoped private-content sizing for tablet/mobile. |
| `frontend/Area Manager/Dashboard/index.html` | Combine incoming navigation/avatars with authoritative area display. Replace static charts, fabricated totals and misleading Live badge with operational-list links and explicit unavailable analytics. |
| `frontend/Area Manager/Delivery Personnel/index.html` | Preserve area-scoped list, live count hooks, Area column, real registration and area-resources.js. Add compatible incoming shell; reject incoming hardcoded counts and district-based scope. |
| `frontend/Area Manager/Maintenance Technicians/index.html` | Preserve real category-aware staff registration/list/detail hooks and operational area. Combine incoming shell, not its sample totals. |
| `frontend/Area Manager/Vehicles/index.html` | Preserve scoped fleet list, lifecycle/retirement/restoration controls and Area column; combine incoming navigation/avatars. |
| `frontend/Area Manager/Delivery Assignments/index.html` | Keep the real paginated request list and script hooks for reservations, vehicles, rescheduling, cancellation and lifecycle. Combine incoming shell, not its static assignment cards. |
| `frontend/Area Manager/Maintenance Assignments/index.html` | Preserve explicit unavailable state and real technician-list link. Combine incoming shell; do not render fixture appointments or enable assignment forms. |

There are **26 reviewed Stage 4 paths**. Additional compatibility edits are
`frontend/Admin/Area Managers/areas.js`, the Delivery Personnel/Maintenance
Technicians/Vehicles area-manager scripts, shared `area-resources.js`,
`area-manager-display.js`, `area-manager-display.css`, and Delivery Personnel
`Dashboard/index.html`, `script.js`, `styles.css`. Five focused Stage 4 test files
and this document complete the list. `tmp/integration-stage4-reviewed-paths.json`
records the exact whitelist.

AreaController, AreaModel, AreaManagerController/Model, DeliveryModel, VehicleModel,
DeliveryPersonnelModel, MaintenanceTechModel, registration services,
NotificationService and delivery scripts were reviewed. Their operational business
logic is preserved without schema changes. Original delivery assignment JavaScript
already guards generations, private dialogs and session invalidation; it remains
unchanged. Shared session/profile code and all earlier regression sources remain
unchanged. The area helper callbacks added here refuse late rendering after a
session/view change, using the existing Stage 3 private-page clearing mechanism.

### Preserved API contracts and authorization

**No routes added or changed.** All 152 Stage 3 registrations, including original
143 ordering, ownership and role arrays, remain byte-for-byte unchanged.

| Contract | Controller and authorization |
|---|---|
| GET/POST `/admin/areas`; PUT `/admin/areas/{id}` | AreaController; live active Admin. Name/description only, validated and unique. No hard-delete contract is invented. |
| POST `/admin/areas/{id}/activate` or `/deactivate` | AreaController; active Admin, empty JSON object; inactive areas cannot support operational access or new assignments. |
| GET/POST `/admin/area-managers`; PUT `/admin/area-managers/{id}/area` | AreaManagerController; active Admin. Assignment accepts real active area ID or null. Changing/removing a manager area with vehicle records requires explicit fleet handover and returns 409. Registration history/district/account status are not changed by area assignment. |
| GET `/area-manager/area` | Active current Area Manager and assigned active operational area; unavailable/unassigned context returns 409. |
| GET/POST `/area-manager/delivery-personnel`, GET `/{id}` | DeliveryPersonnelController; roster shared only inside the manager's operational area. Registration inherits authoritative area; district remains profile metadata. |
| GET/POST `/area-manager/technicians`, GET `/{id}` | MaintenanceTechController; same area restriction, real equipment category IDs and existing eligibility/registration rules. |
| GET/POST `/area-manager/vehicles`, GET/PUT/DELETE `/{id}`, POST `/{id}/restore` | VehicleController; area-scoped fleet. DELETE retires, not hard-deletes; in-use/delivery reservations and invalid lifecycle changes remain blocked. |
| GET `/area-manager/deliveries` | DeliveryController::index; live active Area Manager, authoritative area derived from session. Status/page/per_page filter real records; caller area_id cannot widen scope. |
| GET `/area-manager/deliveries/{id}/available-personnel` or `/available-vehicles` | DeliveryController; same scope and validated explicit scheduled_at/scheduled_end_at. Safe availability response, checked again on write. |
| POST `/area-manager/deliveries/{id}/assign` | DeliveryController::assign; personnel ID, optional vehicle ID, explicit Sri Lankan schedule window and expected_version. Reuses the same atomic operation for assignment, reassignment and rescheduling. |
| POST `/area-manager/deliveries/{id}/cancel` | DeliveryController::cancel; expected_version plus required bounded reason; resources/history/notifications updated atomically. |
| POST `/area-manager/deliveries/{id}/status` | DeliveryController::status; expected_version and permitted lifecycle target only. Driver role cannot invoke this manager handler. |

JSON mutation validation, HTTPS/HttpOnly/SameSite session protections, live account
checks, restricted sanctions and fail-closed Area Manager complaint authorization
remain unchanged. A URL ID or user district never grants operational access.
Cross-area delivery/resource lookups fail without disclosing foreign records.

### Assignment rules, lifecycle and resource safety

`DeliveryModel::assignPersonnel` requires the assignment extension, locks the active
area/current manager context and delivery, compares `assignment_version`, locks
personnel users in stable order, checks current active role/availability/licence
through the complete window, locks vehicles and rechecks overlap. Reservations use
half-open windows: existing start < new end AND existing end > new start. Adjacent
windows can coexist. In-transit or unresolved unscheduled reservations remain
blocking. Retired, maintenance and orphan in-use vehicles cannot be assigned.
The schedule is validated again after lock waits, avoiding a start that became
past while waiting. Existing vehicle load/dimension validation is retained; no
unavailable equipment payload is invented for delivery eligibility.

Personnel-only reservation remains `pending`; personnel plus a verified vehicle
becomes `assigned`. Reassignment/rescheduling increments the version and notifies
affected personnel. `assigned -> in_transit` requires currently eligible resources
and current server time inside the reserved window. `in_transit -> delivered`
completes the delivery. Cancellation remains limited by the established editable
states. There is no delayed/pending_pickup/return/handed-over state added here.

`syncVehicles` derives in_use/available from outstanding reservations, so finishing
one delivery does not free a vehicle still reserved by another. Retirement and
restoration retain their existing safeguards. Delivery row, version, vehicle
state, `delivery_actions` and required notifications share the same transaction.
Failures in either audit or notification persistence roll back the operation.
Savepoints preserve an outer caller's ability to roll back.

### Driver and maintenance limitations

The incoming driver dashboard calls fixture `/deliveries` and PUT status, expects
pending_pickup/delayed and invented equipment/customer/reference relationships.
Existing `DeliveryModel::listing` is manager-area based, not an authorized
assigned-driver read contract; its lifecycle mutations are explicitly manager-only.
Therefore no driver API has been enabled. The driver dashboard retains its shell,
profile link and an explicitly unavailable prototype notice, without sample cards,
status selectors or fixture/messaging loaders. Its old fixture script is replaced
by a comment documenting why it is intentionally inactive. Backend role tests
verify drivers cannot read or mutate manager delivery operations. Positive driver
assigned-record/status acceptance is **blocked**, not claimed as implemented.

Required driver agreement: a session-derived assigned-personnel list/detail
contract and permitted response fields; current assignment/account/resource checks;
explicit actor ownership of each lifecycle transition; version/error/audit and
notification semantics. Rental/payment relationships, handover codes, proof and
return delivery rules need authoritative persistence and requirements first.
`DeliveryModel::createFromRental` still throws at its reserved integration boundary.

Incoming AppointmentController explicitly reads appointments fixtures and keeps
status in session. It provides none of the required authoritative maintenance
request persistence, category match, incident area ownership, scheduling/overlap
or assignment audit contracts. It is not enabled, changed or treated as completed
integration. Maintenance Assignments remains unavailable; the real technician
roster/category registration remains operational.

### Verification and failures distinguished

Every DB suite used newly created synthetic databases on a newly initialized
workspace-owned MariaDB datadir at loopback 13307. Focused servers load actual
resolved controllers and the actual routes; they never use branch snapshots or
fake controllers to mask merge conflicts. Mail send remains disabled. No original
database, production migration, real email or external user account was used.

| Checks | Result |
|---|---|
| Existing Week 4 backend/security | PASS: 89 |
| Existing vehicle lifecycle/backend/security | PASS: 41 |
| Existing multi-process assignment/vehicle concurrency | PASS: 14; 22 worker transactions |
| New Stage 4 focused assignment HTTP/security | PASS: 157; notification HTTP explicitly unavailable |
| Existing vehicle HTTP/security | PASS: 116 |
| New audit-failure assignment/cancellation rollback and successful retry | PASS: 8 |
| Existing area CRUD/validation/registration/roles + area scope | PASS: 168 + 116 = 284 |
| Existing area Admin live account/session security | PASS: 140 |
| New live assignment browser: actual reservations/reassignment/cancellation, stale versions, availability loading/errors, confirmation, modal focus, responsive and session clearing | PASS: 47 |
| New live area/navigation/responsive/session/prototype browser | PASS: 46 |
| Unchanged Stage 3 backend / separate-process revocation/rollback | PASS: 540 / 8 |
| Unchanged Stage 3 all-seven-profile/document live browser | PASS: 68 |
| Updated-through-Stage-3 Stage 1 bootstrap/mailer/route harness | PASS: 460, 152 routes, 17 deferred probes |
| Unchanged Stage 2 HTTP/SQL / frontend VM | PASS: 300 / 14 |
| Existing Week 5 classification/workflow/sanction/notification models | PASS: 74 / 120 / 415 / 198 |
| Existing notification / sanction / workflow races | PASS: 7 / 12 / 8 |
| Existing sanction actor / workflow actor revalidation | PASS: 16 / 20 |
| Existing complaint/workflow/sanction HTTP | PASS: 137 / 98 / 113 |
| Existing fail-closed area ACL / injection-evidence-CSRF | PASS: 514 / 66 |
| Reviewed PHP/JS syntax and scoped Git whitespace | PASS |
| Original Week 4 full HTTP/browser notification acceptance | BLOCKED by NotificationController/shared notifications.js conflicts |
| Full production bootstrap and messaging/notification UI | BLOCKED by three unresolved backend controller conflicts and unrelated frontend conflicts |
| Driver assigned-record/lifecycle and real maintenance assignments | BLOCKED pending authoritative contracts above |

The original Week 4 HTTP test correctly stopped at notification API 503. Its
original file is unchanged. The new focused HTTP test retains assignment assertions
and explicitly checks notification API unavailability and real SQL notification
persistence; actual notification/rollback model suites remain in use. The focused
browser retains assignment behavior assertions and records notification HTTP as
unavailable, never as a successful stub. Browser readiness allows slow local page
loads and blocks unavailable external font requests; font/icon typography is not
accepted by these tests. Screenshots are retained under
`tmp/integration-stage4-browser-1796445512313` and
`tmp/integration-stage4-areas-browser-1796445762927`; Stage 3 regression screenshots
are in `tmp/integration-stage3-browser-1796445829541`.

Early harness attempts exposed a missing technicians URL in focused test scope,
non-writable PHP temporary upload configuration, copied-test text encoding and a
real Admin tablet content-width defect. Harness scope/temp/encoding were corrected
without editing prior regression files or weakening behavior assertions. Scoped
layout sizing was fixed at the shell's actual 768px sidebar breakpoint and all
focused browser checks rerun successfully. Backend audit-failure tests deliberately
log synthetic errors. Summaries/logs remain under `tmp/integration-stage4-*`.

### Learning: actual area and delivery source

1. **Area authorization is a relationship check.**
   `AreaManagerController::requireOperationalArea` calls
   `AreaManagerModel::operationalArea(Auth::userId())`, joining area_managers,
   active areas and active users with current area_manager role. The returned
   area ID is passed to `DeliveryModel::listing`. A manager's Colombo profile
   district does not identify which operational area's deliveries they may see.

2. **Business logic describes permitted actions.**
   `DeliveryController::assign` parses HTTP JSON; the Model decides whether a
   reservation is valid. In `DeliveryModel::assignPersonnel`, an expired licence,
   overlapping reservation or stale version raises a DomainException. The
   Controller converts it into an appropriate client error. A select box showing
   a driver as available is a preview, not permission to bypass the second check.

3. **Database relationships connect real records.**
   `area_managers.user_id` links to users; `area_managers.area_id` links to areas.
   Personnel have their own area_id. Vehicles link through managed_by to their
   owner manager's operational area. Deliveries link to their area, personnel and
   optional vehicle; delivery_actions links back to the delivery and actor.
   Foreign keys protect references, while scoped queries enforce who may use them.

4. **A race is two valid-looking actions at the same time.** Two managers might
   both see the same driver free. `assignment_version` catches competing edits
   to one delivery. The resource locking/overlap check also catches two different
   deliveries competing for one driver; a version check alone cannot do that.
   The actual predicate in DeliveryModel is:
   ```sql
   scheduled_at < ? AND scheduled_end_at > ?
   ```
   Its parameters are the proposed end and start, respectively. A 10-11 booking
   overlaps 10:30-11:30, while 11-12 is adjacent and may be allowed.

5. **Locks make the second checker wait for the first.**
   `AreaManagerModel::operationalArea($managerId, true)` first locks the shared
   active area. `DeliveryModel` then uses current `SELECT ... FOR UPDATE` reads
   of the delivery/personnel/vehicle and reservations. Managers in the same area
   cannot both commit conflicting reservations from an old availability screen.
   Stable lock order reduces deadlocks; the values are rechecked after waiting.

6. **A transaction keeps the operation whole.** The actual service boundary is
   `DeliveryModel::transaction`, which runs the callback between beginTransaction
   and commit, or uses the delivery_assignment savepoint inside an outer
   transaction. After `audit(...)`, the same callback invokes:
   ```php
   NotificationService::notify($personnelId, 'delivery', $action, $context);
   ```
   If audit or notification insertion fails, rollBack also undoes the assignment,
   version and vehicle change. The new synthetic trigger tests verify this for
   reservation and cancellation rather than merely checking the happy response.

7. **A state machine restricts transitions.**
   `DeliveryModel::transition` accepts only in_transit or delivered, and checks
   the previous state with the actual expression:
   ```php
   if ($delivery['status']!==($status==='in_transit'?'assigned':'in_transit'))
       throw new DomainException('Invalid delivery status transition.',409);
   ```
   A pending request cannot jump straight to delivered. Start time and resource
   checks add conditions to the assigned-to-in_transit edge. Cancellation has its
   own versioned method. The incoming driver's delayed/pending_pickup options
   cannot safely create new edges just by being displayed in a dropdown.

Stop after Stage 4 for approval. No commit/push or later-stage work is authorized.

### Final preservation audit and remaining inventory

PASS: exactly 26 reviewed index paths changed; ten conflicts resolved and all
21 remaining conflict entries match the Stage 3 checkpoint byte-for-byte.
All tracked worktree paths outside the whitelist retain their starting hashes.
There are no nonconflicted unstaged changes. Branch, HEAD, MERGE_HEAD, feature and
backup references are unchanged. Routes, bootstrap, all Stage 1-3 test sources,
models and schema files retain their checkpoint contents. Scoped staged whitespace
and reviewed source syntax pass. The full machine-readable audit is retained in
`tmp/integration-stage4-final-audit.json`.

The remaining conflicts are:

- `backend/controllers/FreelanceWorkerMockController.php`
- `backend/controllers/MessageController.php`
- `backend/controllers/NotificationController.php`
- `frontend/Customer/Job History/index.html`
- `frontend/Customer/Messages/index.html`
- `frontend/Customer/Messages/script.js`
- `frontend/Customer/Messages/styles.css`
- `frontend/Customer/Rental History/index.html`
- `frontend/Customer/Wishlist/index.html`
- `frontend/Delivery Personnel/Messages/index.html`
- `frontend/Delivery Personnel/Messages/script.js`
- `frontend/Delivery Personnel/Messages/styles.css`
- `frontend/Freelance Worker/Dashboard/script.js`
- `frontend/Renting Party/Messages/index.html`
- `frontend/Renting Party/Messages/script.js`
- `frontend/Renting Party/Messages/styles.css`
- `frontend/Technician/Messages/index.html`
- `frontend/Technician/Messages/script.js`
- `frontend/Technician/Messages/styles.css`
- `frontend/shared/messages.js`
- `frontend/shared/notifications.js`

Owned test services were stopped after verification: MariaDB 13307, focused HTTP
18081/18086/18087/18088 and the two disposable Chrome profiles. Prior Stage 2/3
metadata was restored; synthetic artifacts were retained. No commit, push,
branch switch, merge abort, original database write, production migration,
real email or Week 6 work occurred. Stop at Stage 4 for explicit approval.


## Stage 5: Unified database-backed notifications

Date: 5 December 2026 (Asia/Colombo). Stage 5 reviewed and approved by the user.
No Stage 6, commit, push, branch switch or merge abort is authorized.

### Checkpoint and approval verification

Before edits, Git confirmed branch `integration/admin-dev-week5`, HEAD
`2a362958281c97ff7630701c6737bcac902ebc2e`, and MERGE_HEAD
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`. There were exactly **21 unresolved
paths**, matching the Stage 4 final audit. The index already contained incoming
merge files and approved earlier work; these were retained. Unresolved status
alone was not used to infer that the worktree still contained conflict markers.

The user's current message explicitly approves Stage 5 and instructs preservation
of approved earlier stages. This is the authorization to proceed from Stage 4;
the historical Stage 4 report itself ends awaiting approval. No separate earlier
approval transcript is stored in this repository. The initial implementation authorization was not
final Stage 5 acceptance; the subsequent explicit approval is recorded below. No separate original Stage 5 specification was found;
this implementation follows the current approved scope and checkpoint policies.

`tmp/integration-stage5-baseline.json` records the pre-interruption refs, full index,
unmerged entries and file hashes. `tmp/integration-stage5-resume.json` records the
resumed state before further edits. Partial changes already existed in the two
controllers, NotificationModel, shared notification JS/CSS, seven notification
pages and freelancer dashboard. Those were inspected and completed. Final scope
and preservation evidence are in `tmp/integration-stage5-reviewed-paths.json` and
`tmp/integration-stage5-final-audit.json`.

### Implementation and ownership

There are **26 reviewed paths**: NotificationController, FreelanceWorkerMockController,
NotificationModel; shared notifications JS/CSS; index.html and script.js for the
seven notification pages; freelancer dashboard index.html/script.js; the existing
notification DOM regression test; three new Stage 5 test files; and this document.
Notification-page stylesheets already staged by the merge were preserved.

The incoming full-page layout now uses the authoritative endpoints:

| Operation | Authoritative contract |
| --- | --- |
| Paged feed | `GET /notifications`, returning `items`, `page`, `per_page`, `total`, `total_pages` |
| Filters | `type=job|bid|payment|complaint|delivery`, `unread=1`; filtering happens in SQL before pagination |
| Unread badges | `GET /notifications/unread-count`, returning `count` |
| One read | `POST /notifications/read` with `notification_id` |
| All read | Same POST endpoint with boolean `all:true` |
| Freelancer aliases | Existing `/freelancer/notifications*` routes retain the same controller and persistence |

No `/notifications/counts` or PUT mutation adapter was needed: the incoming clients
were adapted to the existing API. Routes and role arrays are unchanged. Fixture
notifications, inbox mocks, local read flags and competing badge scripts are not
used by these seven pages. Shared full-page and modal views refresh each other
and the bell after writes. Pagination clamps after the last unread item disappears.
Unsupported filter values retain the existing ListQuery behavior: safely ignore
them instead of interpolating SQL or inventing a new category.

Freelancer dashboard uses the existing `JobOfferController::dashboardSummary()`:
open offers use the Job Offers page's derived status/decline/expiry rules; pending
bids count this worker's submitted/shortlisted bids. Recent offers use the same
presenter as the offer page. These are database facts, not generated sample rows.
`active_jobs` and `month_earnings` are null, earnings history is an empty array, and
the UI says **Unavailable**. Existing unrelated job-history/payment placeholders
remain outside Stage 5 and are not claimed integrated. Dashboard activity comes
from the recipient's real persisted notifications.

### Security decisions

- All reads and writes revalidate the live account and session role through
  `Auth::requireActiveAccount()`. No client-supplied recipient selects another inbox.
- Read mutations accept only `notification_id` and `all`; mixed selectors, extra
  fields, non-boolean `all`, fractional/zero/invalid IDs are rejected. Existing
  positive IDs up to 2147483647 are accepted. Foreign IDs return zero changed rows.
- Read writes run through `ProfileMutationService`, locking the actor's user row
  and rechecking active status/current role inside the transaction. This uses the
  same serialization boundary as sanctions. Errors roll back; nested writes retain
  savepoint behavior. No new session-only permission shortcut is introduced.
- Recipient, unread and complaint-event visibility constraints remain in SQL for
  listing, counts and writes. Old Admin complaint events remain hidden after role
  changes, and managers do not acquire complaint access through notification links.
- NotificationService, its event keys, eligible-recipient selection, safe complaint
  previews, unique recipient/event index and caller transaction ownership are
  unchanged. Replayed events do not reset read state. Business rollback rolls back
  its notification too. Schema additions are unchanged; no original database
  migration was executed. The pending event-key extension remains a deployment gate.
- NotificationModel sanitizes saved navigation links on reads, including legacy
  rows. Both page and modal render text through DOM textContent and permit only
  local root-relative links; schemes, protocol-relative URLs, backslashes and
  encoded control/protocol-relative forms are rejected. Destination APIs still
  enforce their own authorization; a notification is not an access grant.
- Session changes, hidden pages and page teardown clear private notification data
  and invalidate delayed results. One shared poller owns notification badges. The
  dashboard clears real offers/activity/metrics and reloads on return to visibility.
  Bulk-read state now updates after single reads; detached views stop polling.

### Tests, failures found, and actual results

All database tests used a newly initialized MariaDB datadir under
`tmp/integration-stage5-db-f106fddf2307414aa13a7a2061775d7d/mysql-data`, bound to
127.0.0.1:13307. The main synthetic database was
`equipify_week4_test_20261205_165034_13c3b463`; migration tests created additional
synthetic databases there. Only generated `@week4.test` accounts and synthetic
content were used. Tests disabled native mail and external sendmail; the focused
HTTP server additionally disabled PHP mail(). No connection to the original
127.0.0.1:3306 database, real email or original-account mutation was made.

| Fresh check | Actual result |
| --- | --- |
| Base Week 5 fixture/backend | PASS: 74 |
| Complaint workflow | PASS: 120 |
| Workflow migration | PASS |
| Notification legacy/partial migration | PASS: 30 |
| Sanction compatibility/install/upgrade | PASS: 19 |
| Sanction model/migration/atomicity | PASS: 532 |
| Notification events/privacy/rollback | PASS: 213 |
| Existing notification HTTP/security | PASS: 86 |
| New Stage 5 HTTP/security/dashboard | PASS: 370 |
| Notification recipient/dedup process races | PASS: 3 persistence + 4 process-race checks |
| Sanction process races | PASS: 8 persistence + 4 process-race checks |
| Complaint process races | PASS: 8 separate-process checks |
| Sanction HTTP / workflow HTTP / complaint HTTP | PASS: 113 / 98 / 137 |
| Area fail-closed security | PASS: 514 |
| Actor transaction / sanction actor revalidation | PASS: 20 / 16 |
| SQL/content/evidence/CSRF regression | PASS: 66 |
| Existing notification DOM/session suite | PASS: 73 |
| New live Chrome Stage 5 suite | PASS: 83 |
| Scoped PHP lint / JavaScript syntax | PASS |

The browser suite covers all seven roles, real paged/unread filters, one/all read
mutations, badge synchronization, safe rendering, bell focus, logout cleanup,
and dashboard real/unavailable values. Layout checks pass at 1440/768/390/320.
Screenshots are under the final path printed in
`tmp/integration-stage5-browser-tests-final.log`. Google font requests were blocked
for offline browser verification; existing shell icon ligature names can therefore
appear as text in screenshots. Hosted-font rendering is not claimed verified.

Failures were corrected, not hidden: the first notification DB run omitted its
sanction-table prerequisite; rerunning after the established setup passed. The
small DOM adapter needed getElementById support. Browser harness waits initially
assumed plural results and an existing DOM after logout; those assumptions were
corrected. Expanded browser testing found a real bulk-read button remaining
disabled after a single read, and dashboard cleanup accessing DOM already cleared
by the session layer; both production defects were corrected and rerun.

Machine-readable regression results are in
`tmp/integration-stage5-first-results.json`, `tmp/integration-stage5-db-results.json`
and `tmp/integration-stage5-regressions.json`. HTTP and browser final outputs are
`tmp/integration-stage5-http-tests-final.log` and
`tmp/integration-stage5-browser-tests-final.log`. Earlier failures remain in the
initial logs. These ignored artifacts are local evidence, not staged production files.

To reproduce, initialize a fresh temporary MariaDB on port 13307; never substitute
the original database. Set `EQUIPIFY_DB_PORT=13307`, `EQUIPIFY_MAIL_ENABLE_SEND=0`,
`EQUIPIFY_SENDMAIL_EXE=` and `EQUIPIFY_TEST_PHP=C:/xampp1/php/php.exe`. Run the existing
Week 5 fixture, workflow/migration and sanction setup suites before notification
model/migration/race suites. Set `EQUIPIFY_DB_NAME` to the generated week5 fixture's
name, and serve `backend/tests/integration_stage5_router.php` at 127.0.0.1:18087
using PHP's CLI server and the repository as document root. Then run
`php backend/tests/integration_stage5_test.php`. For the browser suite, start a
disposable Chrome profile on debugging port 19225 and run
`node backend/tests/integration_stage5_frontend_test.js`; it adds only synthetic
unread fixtures through the guarded `--browser-fixture` mode. Run
`node backend/tests/notifications_frontend_test.js` for the offline DOM regression.
Do not run fixture-mutating suites simultaneously against the same test database.

### Remaining conflicts and limits

Four Stage 5 conflicts are resolved and staged: NotificationController,
FreelanceWorkerMockController, shared notifications.js and freelancer dashboard
script.js. **17 unrelated conflicts remain**, with their index entries and worktree
bytes preserved:

- `backend/controllers/MessageController.php`
- `frontend/Customer/Job History/index.html`
- `frontend/Customer/Rental History/index.html`
- `frontend/Customer/Wishlist/index.html`
- Customer, Delivery Personnel, Renting Party and Technician `Messages/index.html`,
  `Messages/script.js` and `Messages/styles.css` (12 paths)
- `frontend/shared/messages.js`

The application bootstrap still imports the conflicted MessageController, so a
complete production-bootstrap HTTP acceptance run remains blocked. The focused
Stage 5 router is a CLI-test-only harness loading actual reviewed controllers and
actual routes; it is not an application fallback or a claim the merge is deployable.
Earlier-stage frontend/profile/delivery acceptance evidence remains historical;
those complete suites were not all rerun in Stage 5. Relevant complaint, sanctions,
notifications and ownership regressions above were run fresh. No Stage 6 messaging
conflict, unrelated history page or pending deployment migration was resolved.

### Beginner-friendly explanation

A notification row belongs to one user. The server takes that user ID from the
signed-in session, so changing a URL parameter cannot open someone else's inbox.
Marking read updates that row in MySQL, which makes the result persist across
browsers. A repeated click changes zero rows and preserves the original read time.

The event key is like a receipt number for one business event. A database unique
constraint permits one receipt per recipient, so two simultaneous workers cannot
create duplicate notices. A transaction keeps the business decision and notice
together: if either fails, neither becomes permanent. Locking the actor row also
prevents a read mutation from passing an account check while a sanction changes
that account mid-write.

An unavailable earnings value means the application lacks an integrated source
for that fact. Zero would assert a real measured amount; a generated number would
mislead the user. Real offer and bid counts can be shown because their database
queries already exist and are shared with the Job Offers page.

### Stage 5 review and approval checkpoint

On 5 December 2026 (Asia/Colombo), the user explicitly reviewed and approved Stage 5
based on this implementation report and the reported test results. The user accepted:

- Database-backed notifications across all seven roles, preserving recipient
  authorization, active-account restrictions, privacy, transactions and deduplication.
- Consistent bells, badges and full-page interfaces; real freelancer offer/bid
  counts, with unsupported metrics marked Unavailable.
- The reported 370 integration/security, 83 browser and 73 notification/session
  checks, exactly 26 reviewed paths staged, and the reduction from 21 to 17 conflicts.
- Preservation of all previously approved integration stages.

The approved implementation and staged changes are the checkpoint for subsequent
integration work. This approval accepts Stage 5 only; it is **not final application
or merge approval**. The unrelated MessageController conflict remains an acknowledged
blocker for complete application acceptance. All 17 unrelated conflicts remain
untouched. Branch, HEAD and MERGE_HEAD remain as recorded above.

Only this documentation approval record was changed for this checkpoint; test
results above remain the reported Stage 5 evidence and were not rerun for this
text-only update. No original database was modified. No commit, push, branch switch,
merge abort or unrelated conflict resolution occurred. Stage 6 requires explicit
user instruction. Stop here and await further instructions.

## Stage 6: Secure database-backed messaging integration

Date: 6 December 2026 (Asia/Colombo). Stage 6 reviewed and approved by the user;
this section supersedes earlier instructions to stop before Stage 6. No later
stage, commit, push, branch change or merge abort is included.

### Pre-integration verification and preservation

Branch: `integration/admin-dev-week5`. HEAD:
`2a362958281c97ff7630701c6737bcac902ebc2e`. MERGE_HEAD:
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`. Initial unresolved paths: **17**.
The index already contains the incoming merge and approved earlier work; it was
not reset. The Stage 5 approval record explicitly preserves Stages 1–4, and the
current user instruction approves Stage 5 and authorizes only Stage 6. Separate
original approval transcripts for every earlier stage are not stored here; their
recorded checkpoints and the user's preservation instruction are the evidence.

Substantial Stage 6 worktree changes and test artifacts already existed when this
verification began. They were reviewed and tested rather than overwritten or
represented as a clean starting tree. `tmp/integration-stage6-baseline.json`
contains the earlier full index, unmerged entries and file hashes. Comparison
against it found no tracked worktree changes outside the reviewed Stage 6 list.
The three unrelated conflict paths retain their baseline bytes and index entries.

### Source comparison and files reviewed

The database controller (index side 2) uses MessageModel and five role-specific
APIs; incoming side 3 uses JSON fixtures and session FixtureState, generic inbox
endpoints and broader role rules. The database model's existing counterpart
matrix is retained. The fixture/session implementation is retired from operational
messaging. The two shared frontend implementations were compared: the database
version supplies participant IDs, stable history boundaries and role-specific
prefixes; incoming pages supply role shells and mock-inbox adapters. Final pages
retain their role navigation and use the database frontend contract.

Resolved: `backend/controllers/MessageController.php`, `frontend/shared/messages.js`,
and `index.html`, `script.js`, `styles.css` in Customer, Delivery Personnel,
Renting Party and Technician Messages directories (**14 conflict paths**).

Additional reviewed changes:

- `backend/models/MessageModel.php`: actor/recipient checks, transaction/savepoint
  ownership, ordered locking, unread total, validated content and idempotent sends.
- `schema/036_create_messaging.sql`: conversations, membership/read markers,
  message foreign keys, bounded content and unique send request keys.
- `backend/controllers/NotificationController.php` and
  `frontend/shared/notifications.js`: add the message filter to existing lists.
- Admin and Area Manager `Messages/index.html` and `Messages/script.js`: explicit
  unavailable state; no synthetic conversations or new permissions.
- Freelancer `Messages/index.html`: shared database inbox badge integration.
- `frontend/shared/inbox-api.js` and `inbox-mock.js`: retired adapters without
  fixture data or browser-local message storage; `inbox-badges.js`: real counts;
  `messages.css`: responsive messaging layout.
- `backend/tests/integration_stage6_test.php`, `integration_stage6_worker.php`,
  `integration_stage6_race_test.js`, `integration_stage6_frontend_test.js`.
- `backend/tests/integration_stage1_test.py`: once backend conflicts are resolved,
  expect authenticated routing failures (401/405), rather than a dependency 500.
- This integration report.

Reviewed without change: messaging routes and bootstrap, Auth, shared API/session/
list/Portal helpers, NotificationModel and approved NotificationService, existing
messaging tests, existing notification event schema, role page shells and styles.
Routes retain the approved five-role gates; no generic messaging fallback is added.

### Permission, privacy and lifecycle decisions

The retained symmetric role pairs are customer–renting party, customer–freelancer,
customer–delivery personnel, renting party–delivery personnel and renting
party–technician. Admin, Area Manager and same-role messaging are not enabled.
The broader incoming permission proposal is ambiguous and requires explicit review.
Discovery requires a nonempty name search, returns at most 20 eligible active
accounts, and excludes emails and private profile fields. Existing policy allows
these role pairs without a job/rental relationship check; this stage adds no
broader eligibility and does not infer new relationship permissions.

Every endpoint requires a real active account and the correct route role. Models
recheck current roles/status under user-row locks. Reads require membership;
foreign history returns 404 and a foreign list selector returns no metadata.
Existing participants retain historical access after a counterpart role/status
change, while new sends require all recipients to be active and eligible. A user
whose own account is suspended/banned/deactivated cannot read protected history.
Admin complaint text is never used to populate contacts, messages or previews.

Starting a direct thread locks both user rows in numeric order and reuses an
existing two-person thread, preserving history under simultaneous reverse starts.
Sending validates UTF-8, nonempty trimmed text, a 2000-character limit, control
characters and accepted request fields. Sender identity comes from the session.
A 64-hex request key identifies one logical submission; replay returns its existing
row, while reuse with another sender/thread/body is rejected. The database unique
index is the final duplicate barrier. Account and membership checks precede replay.

Message and notification creation share one transaction. Nested calls use
savepoints, preserving caller transaction ownership. A failure creating the notice
rolls back the message. NotificationService is unchanged: the recipient/event
unique constraint still deduplicates, with event `message:<message_id>:sent`.
Notices contain a generic preview and exact conversation link, never the private
body. Only actual eligible other participants receive them. A missing Stage 5
event-key extension fails closed and leaves no message.

The database-backed UI handles loading, empty search/history, unavailable links,
HTTP errors and offline retry. Thread IDs and snapshot boundaries keep earlier
pages stable while messages arrive. Counts come from persisted read markers and
include all conversations, independent of list pagination. The shared notification
owner still owns notification polling; inbox code does not create duplicate bells.

No message history is stored in localStorage/sessionStorage. API session epochs,
selection counters and DOM attachment checks reject stale results. Logout/account
switch/hidden-page teardown clears private text, drafts and timers. The approved
session layer reloads private pages when visibility returns. Message bodies and
names render as text nodes/textContent, never HTML. Existing unrelated frontend
behavior and approved business services remain intact.

### Database deployment boundary

Only the disposable MariaDB instance on 127.0.0.1:13307 is used. Its datadir is
`tmp/integration-stage6-db-64901bea716f4b9ba0f2fc39ec7f21c5/mysql-data`.
Main messaging fixture: `equipify_week4_test_20261205_175438_79987fa7`.
All accounts/content are synthetic (`@week4.test`). Native mail and external
sendmail are disabled; test HTTP servers disable PHP mail(). No original database,
production migration, real recipient or external messaging service is used.

036 is deliberately a fresh-install migration: it fails if unknown existing tables
are present, and does not import demo messages or replace history. Reapplication
is tested to preserve existing rows. An installation with existing messaging tables
needs a reviewed schema inventory and additive upgrade for `request_key`, indexes
and compatible foreign-key types before deployment. Stage 5's complete event-key
migration is also required. No automatic destructive schema reconciliation occurs.

### Actual verification results and evidence

Fresh verification during this run:

| Check | Result |
| --- | --- |
| Stage 6 real-bootstrap HTTP/model/security/history/notification | PASS: 658 |
| Separate-process reverse starts, duplicate sends, revocation while locked | PASS: 13 |
| Live Chrome all five roles, paging, XSS, retry, logout/account switch, inaccessible links, empty search, responsive widths | PASS: 69 |
| Stage 1 offline route/bootstrap/session protections | PASS: 460; 152 routes; no backend conflicts |
| Existing notification DOM/session regression | PASS: 73 |
| Stage 2 focused five-role submission/profile/evidence/session | PASS: 299 |
| Stage 3 focused profile/photo/document/security/rollback HTTP+SQL | PASS: 540 |
| Fresh complaint/workflow/sanction/area/security HTTP regressions | PASS: 137 / 98 / 113 / 514 / 66 |
| Stage 5 notification HTTP + integration | PASS: 86 + 370 |
| Stage 4 focused delivery assignment HTTP/security | PASS: 157 (historical focused harness intentionally blocks notification HTTP) |
| Fresh delivery model/security setup | PASS: 89 |
| Fresh complaint/workflow/sanction/notification model regressions | PASS: 74 / 120 / 415 / 198 |
| Scoped PHP lint and JavaScript syntax | PASS |
| Scoped staged/worktree whitespace | PASS |

Messaging tests cover unauthenticated requests, every role combination, foreign
participants, content/selector validation, persistent history/read state, snapshot
boundaries, inactive accounts, role changes, private generic notices, duplicate
request keys, caller rollback, injected notification failure and a missing unique
event index. Browser checks use the actual local API; offline rendering blocks
Google fonts. Inspected 320px screenshots show literal malicious HTML text without
execution. Existing shell icon ligatures display text with hosted fonts blocked;
hosted font appearance is not claimed verified.

Evidence: `tmp/integration-stage6-verified-tests.log`, `tmp/integration-stage6-verified-races.log`, and
`tmp/integration-stage6-browser-current.log`; screenshots in
`tmp/integration-stage6-browser-1796522125444`. Syntax details are in
`tmp/integration-stage6-verified-lint.json`. Fresh earlier-stage model setup/results
are in `tmp/stage6-fresh-regression-setup.json`. HTTP results are in
`tmp/stage6-fresh-http-results.json`; Stage 2 and delivery results are in
`tmp/stage6-stage2-fresh.log` and `tmp/stage6-stage4-fresh.log`. Stage 3 results
are in `tmp/stage6-stage3-fresh-verified.log`.

Earlier-stage tests have fixed ports and metadata names. Ignored `tmp/stage6-*-runner.php`
wrappers change only test directory constants, ports and synthetic metadata paths
while executing the existing test source. They do not alter application handlers
or return stub successes. Separate fresh fixtures/servers prevent tests from
mutating the messaging fixture. The original tracked earlier-stage tests are
unchanged except the documented Stage 1 bootstrap expectation update.

Failures retained in the logs: initial attempts found stopped local services;
services were restarted against the verified disposable datadir. Reusing the
messaging fixture exposed a test assumption that exactly one unread message
existed; the test now measures a decrease and proves that a subsequent arrival
remains unread. An early browser harness clicked a conversation during its list
reload; it now waits for the actual button. A failed browser run retained emulated
network conditions; every run now explicitly resets them.

Legacy `messages_test.php` and `messages_routes_test.php` fail because their fake
session shortcuts no longer satisfy active-account authentication. Their weaker
session assumptions were not restored; the new real-login model/HTTP coverage
supersedes those authorization paths. A rerun of old complaint/area suites against
already-mutated fixtures hit stale versions/duplicate seed rows. Fresh fixtures
are used for the final regression results. These initial failures are not reported
as passes or production regressions. The profile regression initially failed its
isolation-header check on a large body because PHP emitted a startup temporary-file
notice before headers. A fresh isolated fixture/server with a writable workspace
`sys_temp_dir`, sufficient `post_max_size`, and `display_errors=0` passed all 540
checks; no approved profile implementation was changed.

### Beginner guide using the implementation

1. **Relationships:** 036 creates one `conversations` row for a thread. Each
   `conversation_participants` row joins that thread to a `users.user_id`; each
   `messages` row joins a thread and sender membership. A composite foreign key
   prevents persisting a sender who is outside that thread.
2. **Participant authorization:** `MessageModel::isParticipant()` and
   `lockThread()` check the signed-in user's membership. Knowing a conversation
   ID is insufficient. Role gates decide which API can be entered; membership
   decides which particular private conversation can be read.
3. **Message lifecycle:** `startConversation()` reuses/creates membership,
   `insert()` validates and saves a message plus notice, `messages()` fetches
   history, and `markRead()` advances the participant's durable marker.
4. **API flow:** a role script calls `EquipifyMessages.init('/customer')`, for
   example. `EquipifyApi.post('/customer/messages', ...)` sends JSON. The route
   authenticates the role, MessageController validates the input, MessageModel
   performs SQL, and Response returns the stored row. The frontend renders that
   response, rather than pretending an unsaved local message succeeded.
5. **Unread tracking:** each participant has `last_read_message_id`. SQL counts
   messages after that marker from other senders. `GREATEST` advances it without
   moving backward. Reading a stable snapshot cannot mark a later arrival read.
6. **Polling/asynchrony:** `poll()` runs every 30 seconds while the private view
   is live. Requests resolve later, possibly out of order. Session and selection
   versions ensure an old response cannot fill a new account's screen. Older
   history uses `snapshot_id` so arrivals do not shift pagination underneath it.
7. **Transactions:** `MessageModel::transaction()` groups insert and
   `NotificationService::notify()`. Commit saves both; rollback saves neither.
   The request key and event key protect different duplicates: repeated logical
   sends and repeated notifications for one saved message.
8. **XSS prevention:** `messageBubble()` uses `document.createTextNode(body)`.
   A saved `<script>` string is displayed as writing, not parsed as executable
   markup. Backend validation and parameterized SQL protect separate boundaries;
   input validation alone is not the HTML execution defense.
9. **Session-scoped state:** active thread, draft, snapshot and timers live only
   in the current page. `alive()` compares `EquipifyApi.sessionVersion()` and
   teardown clears the DOM. A delayed response after logout or account switch
   therefore cannot restore the previous user's messages.

### Remaining conflicts and review boundary

**Before: 17. Resolved in Stage 6: 14. After: 3.** Untouched conflicts:

- `frontend/Customer/Job History/index.html`
- `frontend/Customer/Rental History/index.html`
- `frontend/Customer/Wishlist/index.html`

A repository-wide whitespace check still reports conflict markers in those three
paths. Full application/merge approval remains blocked by them and the deployment
schema checks above. Only the 33 reviewed Stage 6 paths are added to the existing
index; earlier staged work is preserved. `tmp/integration-stage6-final-audit.json`
records unchanged branch/merge refs, no index or tracked-worktree changes outside
the Stage 6 list, and the three remaining baseline conflict paths. Stop after
Stage 6 for user review.

After verification, the owned local HTTP servers and disposable Chrome profile
were stopped, and only the temporary MariaDB on 13307 was shut down gracefully.
Synthetic artifacts are retained. The main messaging fixture metadata was restored
after generating separate regression fixtures. No original database, real email,
commit, push, branch switch, merge abort or subsequent integration stage occurred.


### Stage 6 review and approval checkpoint

On 6 December 2026 (Asia/Colombo), the user explicitly reviewed and approved
Stage 6 based on its implementation report and reported verification results.
The user accepted database-backed messaging, participant authorization, existing
role restrictions, message persistence, transactional notifications, event
deduplication, XSS protection and session cleanup.

The accepted reported results are 658 integration/security checks, 13 concurrency
checks and 69 live-browser checks passed; relevant Stages 1?5 regressions passed;
33 reviewed paths staged; and conflicts reduced from 17 to 3. These results are
the reported implementation evidence, not tests rerun for this documentation-only
approval record.

All approved Stages 1?6 and their staged changes are preserved. Existing
messaging-table upgrades require schema review before deployment. The remaining
Customer Job History, Rental History and Wishlist conflicts must remain untouched
until explicitly authorized.

This approval applies only to Stage 6. It is not final application acceptance or
merge approval and does not authorize a subsequent integration stage. Branch
`integration/admin-dev-week5`, HEAD
`2a362958281c97ff7630701c6737bcac902ebc2e` and MERGE_HEAD
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec` remain unchanged.

Only this documentation approval record is updated for this checkpoint. No commit,
push, branch switch, merge abort, original database modification or production
migration is performed. Stop here and await further instructions.

## Stage 7: Customer History and Wishlist Integration

Date: 6 December 2026 (Asia/Colombo). Stage 7 reviewed and approved for integration
with the documented limitations. Supported customer jobs are integrated. Rental history and wishlist
operations are unavailable because their backend/schema does not exist here.
Resolving the remaining merge conflicts does not constitute application acceptance,
merge approval or authorization to deploy.

### Checkpoint verification and source comparison

Before changes, the Stage 6 review-and-approval record was present above. It accepts
Stages 1-6 and their staged changes; the current user instruction authorizes only
Stage 7. Branch `integration/admin-dev-week5`, HEAD
`2a362958281c97ff7630701c6737bcac902ebc2e`, MERGE_HEAD
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`. Git reported exactly three unmerged
paths: Customer Job History, Rental History and Wishlist `index.html`. There were
no nonconflicted unstaged implementation changes. The full initial index, tracked
worktree hashes and status were saved in `tmp/integration-stage7-baseline.json`.

Both index sides of each conflict were compared before editing; snapshots are in
`tmp/stage7-Job-History.side2.html`/`.side3.html` and corresponding Rental-History
and Wishlist files. Job History uses the existing SQL job workflow on both sides;
the incoming shell adds notification/message links, badges and session avatars.
The incoming Rental History adds mock deadlines, fake automatic expiry and
browser-only cancellation to static example cards. Wishlist uses static sample
cards and browser-only remove/request actions on both sides. Those examples are
not database records and cannot become operational history by resolving HTML.

Final shells retain the incoming real session identity, navigation and badge hooks,
and load the approved shared notifications implementation. The retired inbox-mock
script is removed from all three pages. Static sample people, rentals, saved items,
amounts and simulated operations are removed from the unsupported pages.

### Reviewed and changed files

Exactly 12 paths form the Stage 7 review list:

- `backend/controllers/JobController.php`: explicit customer-role and live active-
  account checks on all nine customer job handlers. Routes and model contracts stay
  unchanged; this tightens access without granting a new role permission.
- `frontend/Customer/Job History/index.html`: resolved shell, private-page flag,
  search/sort/pager controls, retry and accurate budget/payment wording.
- `frontend/Customer/Job History/script.js`: real history, safe text rendering,
  supported workflow preservation, client filtering/sorting/paging and session/
  selection/request guards.
- `frontend/Customer/Job History/styles.css`: responsive search and paging layout.
- `frontend/Customer/Rental History/index.html` and `script.js`: resolved protected
  unavailable page, removing mock rental cards, countdowns and fake cancellation.
- `frontend/Customer/Wishlist/index.html` and `script.js`: resolved protected
  unavailable page, removing fake saved rows, removal and request-start success.
- `frontend/Customer/Browsing page/script.js`: the wishlist heart no longer toggles
  an unsaved state; it is disabled and labelled Wishlist unavailable. Other
  catalogue card/filter/navigation behavior is unchanged.
- `backend/tests/integration_stage7_test.php` and
  `backend/tests/integration_stage7_frontend_test.js`.
- This document.

Reviewed without changing: `backend/routes.php`, bootstrap, Auth, JobModel,
JobBidModel, JobHiringService, customer/job/bid/equipment schemas, the shared API,
session and notification/badge implementations, existing regression sources,
related customer pages and both conflict sides. No numbered migration, new route,
new model or successful placeholder API response is introduced.

### Backend/frontend decisions and supported behavior

`GET /customer/jobs` calls `JobModel::allForCustomer(Auth::userId())`; individual
records use `findForCustomer(job_id, customer_id)`. These SQL owner conditions are
preserved for history, details and every mutation. Request parameters cannot select
another customer's history. Unknown/foreign IDs return 404. Existing draft/open/
hired/completed/cancelled states, real timestamps, dates, budgets, bid details,
worker names and server editability decisions remain available.

Draft creation/editing/deletion, publish, bid comparison, hire, cancellation and
completion continue through their existing endpoints and business services.
Editing after bids and invalid state transitions remain rejected. No rental
cancellation, payment, refund, booking or wishlist action is invented.

The job API still returns its existing complete owner-scoped array. The frontend
filters that array by status and case-insensitive title/reference/equipment/site/
district/worker search, sorts by newest/oldest/start date/budget, and pages eight
items at a time. Changing a filter/sort resets to page one; bounds clamp after a
reload. Ownership is enforced before these presentation operations. This is client
pagination, not a claim of server pagination; very large histories remain a future
scalability concern. The API contract is unchanged for its existing consumers.

Job prices are labelled Budget; bid amounts remain bids. There is no payment-table
integration, so the page explicitly says payment records are unavailable. Missing
worker details say unavailable rather than inventing names. No fake zero totals,
settlement statuses, rental dates or saved-item counts are presented.

Rental History and Wishlist say currently unavailable, rather than falsely saying
there are zero real records. Browsing remains available. The unsupported rental
flow's mock deadline/cancellation implementation is removed from this page, while
shared timing and other unrelated pages remain unchanged.

### Security and state management

All customer job handlers require the customer role and revalidate the live user,
role and active account through `Auth::requireActiveAccount()`. Suspended, banned,
deactivated and role-changed sessions fail; revoked server identity cannot regain
access just because the account is later restored. IDs always come from the
session for ownership; sending a forged customer_id does not transfer ownership.
The existing job services and SQL transition guards remain intact. This stage
checks active status at endpoint entry; it does not claim a new serialization
contract for job writes racing with a later account sanction.

The three pages use `data-private-page`. The approved shared API/session layer
invalidates identities, clears private DOM and reloads restored private pages.
Job History also clears its array, forms, modal contents, toast and list on session
change, hidden-page teardown or pagehide. Every asynchronous job callback checks
its session epoch, attachment and view liveness. List request versions reject
out-of-order refreshes; bid modal versions reject responses for a closed/replaced
selection. Chained draft-save/publish stops when its session is invalidated.

Bodies, job titles, names, sites and bid messages use textContent/createTextNode;
server text is not interpolated into HTML. Literal malicious tags are visible text
in the browser tests. The new wishlist entry point cannot simulate a successful
save. No job/history/wishlist data is persisted in localStorage or sessionStorage.
The shared API's existing session-change signal contains no private records.

Notification, complaint, sanction, delivery and messaging routes, services,
ownership rules and permission matrices retain their approved implementation.
Their regression suites below were run against separate synthetic fixtures.

### Actual test results

All database work used a newly initialized MariaDB datadir under
`tmp/integration-stage7-db-*`, bound to 127.0.0.1:13307. Exact ownership metadata is
`tmp/integration-stage7-db.json`. Main Stage 7 database:
`equipify_week4_test_20261206_023302_e92b4e60`; regression, profile and delivery
fixtures use separate uniquely named synthetic databases in that same temporary
instance. Only generated `@week4.test` users and synthetic records were used.
Mail sending and external sendmail were disabled; local PHP servers disable mail().
No connection to the original 3306 database or production migration was made.

| Fresh check | Actual result |
| --- | --- |
| Stage 7 real-bootstrap job history/ownership/account/workflow/gap checks | PASS: 449 |
| Stage 7 real Chrome history/state/search/filter/sort/paging/XSS/gap checks | PASS: 42 |
| Stage 1 offline routes/bootstrap/session regression | PASS: 460; 152 routes |
| Stage 2 customer/other-role complaint/profile/evidence/session regression | PASS: 300 |
| Stage 3 profile/photo/document/security/rollback HTTP+SQL regression | PASS: 540 |
| Stage 4 delivery fixture/model/security | PASS: 89 |
| Stage 4 focused assignment HTTP/security / atomic rollback | PASS: 157 / 8 |
| Complaint / workflow / sanction / notification model regressions | PASS: 74 / 120 / 415 / 198 |
| Complaint / workflow / sanction / area ownership / injection-security HTTP regressions | PASS: 137 / 98 / 113 / 514 / 66 |
| Stage 5 existing notification HTTP / integration | PASS: 86 / 370 |
| Existing notification DOM/session regression | PASS: 73 |
| Stage 6 real-bootstrap messaging/security/history/notification regression | PASS: 658 |
| Stage 6 process races / live-browser regression | PASS: 13 / 69 |
| Reviewed PHP and JavaScript syntax | PASS |
| Stage 7 scoped staged/worktree whitespace | PASS |
| Global staged whitespace | Reports one pre-existing blank line at EOF in Renting Party Dashboard/styles.css:342; retained unchanged |
| Tracked backend/frontend/schema/docs conflict-marker scan | PASS: no matches |
| Rental record ownership/status/amount integration | BLOCKED: no backend/schema |
| Wishlist add/remove/view, persistence across logout/login and duplicate prevention | BLOCKED: no backend/schema |

The 449 checks include anonymous/wrong-role access for every customer job handler,
foreign-user IDs on each existing operation, spoofed ownership, all supported
account sanctions, role change, real empty history, literal user content, locked
job edits, publish/cancel/hire/complete transitions, repeated completion rejection,
and persistence across logout/login. Missing rental/wishlist API methods return
404; schema inspection confirms the relevant tables do not exist. Those absence
checks do not establish working rental or wishlist functionality.

The 42 browser checks cover all supported statuses, case-insensitive search,
three nondefault sorts, every page without duplication, draft creation/refresh,
actual empty and failed API states, retry, unsafe text, paused real responses
released after logout or account switch, wrong-role navigation, and back navigation
after logout. Synthetic catalogue data verifies that the disabled wishlist heart
cannot claim a save. Layout checks run at 1440/768/390/320. Offline verification
blocks hosted assets, so existing font icon names display as text; hosted font
appearance is not claimed verified. The final 320px screenshots were inspected,
including the visible unavailable wishlist state.

Evidence: `tmp/integration-stage7-tests-final.log`,
`tmp/integration-stage7-browser-complete.log`, screenshots in
`tmp/integration-stage7-browser-1796525244374`, `tmp/integration-stage7-lint.json`,
`tmp/stage7-bootstrap-tests.log`, `tmp/integration-stage7-reg-setup.json` and
`tmp/integration-stage7-reg-http.json`. Focused final regression logs are
`tmp/stage7-complaints-tests.log`, `tmp/stage7-profile-tests.log`,
`tmp/stage7-delivery-tests.log`, `tmp/stage7-delivery-atomic.log`,
`tmp/stage7-notifications-final.log`, `tmp/stage7-messaging-races.log` and
`tmp/stage7-messaging-browser.log`. The initial HTTP aggregate retains the failed
Stage 5 invocation; the final notification log supplies its successful rerun.

Ignored test wrappers adapt fixed legacy fixture names/ports and test directory
constants to separate Stage 7 synthetic fixtures; they do not stub handlers or
change assertions. The profile HTTP server uses a writable workspace temporary
directory and sufficient request-body limits. Legacy tests remain unchanged.

Failures were corrected and retained in logs: the first synthetic setup omitted
required customer billing_address and failed before creating the test fixture.
The initial job browser harness assumed a newly saved March draft would appear
on page one while sorting by January start dates; it now searches for that stored
record. It also attempted logout before an unavailable page's scripts had loaded;
it now waits for page completion and session visibility. A screenshot taken while
the authentication guard still hid the page was replaced after waiting for actual
visibility. The first Stage 5 wrapper left an included legacy suite reading old
fixture metadata; the included test source was adapted to the same synthetic
fixture and passed 86 + 370 checks. Application behavior was not weakened to make
these test harness failures pass. Expected injected rollback failures log
Notification persistence failed during successful negative tests.

### Remaining gaps, schema compatibility and deployment blockers

There is no RentalModel, rental history API, rental ownership relation, or rental
payment/agreement schema. `schema/035_create_deliveries.sql` explicitly says rental
booking does not exist; a delivery reference is not a rental record. Existing
rental cards cannot be matched to real records. Implementing rental histories,
authoritative statuses and cancellation requires an approved backend and schema.

There is no WishlistModel, WishlistController, registered wishlist route, wishlist
table, customer/equipment foreign-key pair or wishlist uniqueness constraint.
The WishlistController example in Router's comment is not an implementation.
Therefore wishlist CRUD, duplicate prevention and durable saved-item lifecycle
cannot honestly pass. A future approved implementation needs owner-scoped reads
and writes, foreign keys to real users/equipment, a database unique constraint on
the customer/equipment pair, and concurrency/persistence tests. This stage does
not create those tables or pretend that a browser flag is persistence.

JobModel expects the existing numbered 004 customer, 014 jobs, 015 bids and 016
job-decline schemas, compatible unsigned BIGINT foreign keys and supported job
status/timestamp columns. Inspect installed schema and data before deployment;
no original schema was inspected or changed. The customer FK currently cascades
on account deletion; historical retention policy must be reviewed before changing
that behavior. `schema/dump/jobs_and_bids.sql` is demo data and was not imported.
Payment settlement, paid totals and rental amounts are not inferred from budgets.

Previously documented Stage 4/5 extension deployment gates and Stage 6 existing-
messaging-table upgrade review remain in effect. No deployment/final acceptance
is performed or implied by a clean conflict index.

### Beginner explanation using Equipify source

1. **Database-backed history:** JobController::index() reads jobs through
   JobModel::allForCustomer(). Refreshing the browser repeats a SELECT against
   durable rows rather than reconstructing sample cards. API tests create a job,
   log out, log back in, and verify its saved status.
2. **Foreign keys and ownership:** `schema/014_create_jobs.sql` connects
   jobs.customer_id to customers.user_id and hired_worker_id to freelance_workers.
   The relationship says who owns a row; `WHERE j.customer_id = :customer_id` in
   JobModel enforces which rows the current request may read. A foreign key alone
   does not authorize a caller who guesses another job_id.
3. **CRUD:** POST /customer/jobs creates; GET lists/reads; PUT edits supported
   jobs; DELETE removes drafts or cancels open jobs through the existing workflow.
   Those are Create, Read, Update and Delete. Wishlist currently has none of these
   server operations; disabling its simulated buttons is not implementing CRUD.
4. **API integration:** `loadJobs()` calls EquipifyApi.get('/customer/jobs').
   routes.php selects JobController; Auth checks the session; JobModel executes
   parameterized SQL; Response returns JSON. The frontend renders only the
   returned jobs, and displays failure rather than creating a successful response.
5. **Filtering, sorting and pagination:** `applyFilter()` selects matching records
   from the authenticated owner's returned array, sorts a copy and slices eight
   rows for the current page. The counter distinguishes matching rows from all
   owned jobs. These presentation controls never replace SQL ownership checks.
6. **Duplicate prevention:** hiding a second button is insufficient when two tabs
   submit simultaneously. A future wishlist needs a unique customer/equipment
   database key. As an existing Equipify example, 015's unique job/worker bid pair
   prevents two bids from the same worker on one job. Stage 6's unique request key
   similarly protects message retries. Neither constraint creates a wishlist table.
7. **Authentication versus authorization:** Auth identifies the signed-in user;
   requireRole checks that the role may use customer operations; requireActiveAccount
   checks current eligibility. JobModel's owner predicate then decides which
   specific jobs that authenticated customer may access.
8. **Frontend state:** jobs, search/sort/page, modal selection and request counters
   are page memory. `alive()` compares the API session epoch and DOM attachment.
   `stop()` clears private values and invalidates pending work. An old response
   resolving after logout/account switching cannot put another person's jobs into
   the current screen. The shared session guard reloads cached private pages.

### Final review boundary

Three Customer HTML conflicts are resolved in Stage 7: **before 3, resolved 3,
after 0**, verified using Git after staging. Zero
conflicts is not final application acceptance or merge approval. Rental/wishlist
backend gaps and all deployment gates above remain open. Preserve all approved
Stages 1-6 and stop after Stage 7 for review; no commit, push, branch switch,
merge abort, production migration or subsequent integration stage is authorized.


Final preservation audit: exactly 12 reviewed Stage 7 index paths changed. All
other index entries and tracked worktree files match the Stage 6 approval baseline.
There are zero unresolved paths, zero unstaged changes and unchanged branch, HEAD
and MERGE_HEAD. Details: `tmp/integration-stage7-final-audit.json`. Scoped whitespace
passes. The global staged check reports only the pre-existing blank line at EOF
in `frontend/Renting Party/Dashboard/styles.css:342`; its baseline index entry is
unchanged, so it is preserved under the instruction to retain approved stages.
No conflict markers remain in tracked backend/frontend/schema/docs source.

The verified Stage 7 local HTTP servers and disposable Chrome profile were stopped;
the temporary MariaDB on 13307 was shut down gracefully. Cleanup results are in
`tmp/integration-stage7-cleanup.json`; synthetic artifacts are retained. No original
database modification, production migration, real email/message, commit, push,
branch switch, merge abort, deployment or final merge acceptance occurred.
Stop at Stage 7 and await user review and approval.


### Stage 7 review and approval checkpoint

On 6 December 2026 (Asia/Colombo), the user explicitly reviewed and approved
Stage 7 for integration purposes, based on the implementation report and reported
verification results, with all documented limitations acknowledged.

Accepted scope: database-backed Customer Job History, customer ownership,
active-account validation, search, filtering, sorting, pagination and session
cleanup; safe unavailable states for Rental History and Wishlist; preservation
of all previously approved integration stages. Unavailable features are not
classified as completed functional features.

Accepted reported evidence: 449 Stage 7 integration checks and 42 browser checks
passed; relevant Stages 1-6 regressions passed; exactly 12 reviewed Stage 7 paths
staged; unresolved conflicts reduced from 3 to 0. These are the reported
implementation results, not test suites rerun for this documentation-only approval.

Outstanding issues explicitly remain open:

- Rental History backend and schema functionality are missing.
- Wishlist backend and schema functionality are missing; CRUD, persistence and
  duplicate-prevention functionality remain unimplemented and unverified.
- Existing messaging-table upgrades require schema compatibility review.
- The pre-existing whitespace issue in Renting Party Dashboard/styles.css:342
  remains documented and unchanged.
- All other previously documented implementation gaps, schema compatibility
  concerns and deployment blockers remain open.

Final integration checkpoint verified using Git:

- Branch: `integration/admin-dev-week5`.
- HEAD: `2a362958281c97ff7630701c6737bcac902ebc2e`.
- MERGE_HEAD: `3baa19750000f2ad9a9314912dbc5ab70ebc78ec`.
- Staged paths: **230**, comprising the retained merge and approved Stages 1-7;
  the 12 Stage 7 reviewed paths are enumerated in the Stage 7 report above.
- Unresolved conflict count: **0**.
- Unstaged tracked changes: **0** after staging this approval record.
- Only this documentation index entry changes for the approval checkpoint;
  all other index entries and tracked implementation files are preserved.

The full staged-path inventory below records Git name/status entries at this
checkpoint. Machine-readable before/after audit evidence is retained locally in
`tmp/integration-stage7-approval-baseline.json` and
`tmp/integration-stage7-approval-final-audit.json`.

<details>
<summary>Final staged files (230 paths)</summary>

```text
M	.gitignore
M	README.md
M	backend/api/index.php
A	backend/controllers/AdminDocumentController.php
A	backend/controllers/AppointmentController.php
M	backend/controllers/AuthController.php
M	backend/controllers/FreelanceWorkerController.php
M	backend/controllers/FreelanceWorkerMockController.php
M	backend/controllers/JobController.php
M	backend/controllers/JobOfferController.php
M	backend/controllers/MessageController.php
M	backend/controllers/NotificationController.php
A	backend/controllers/PasswordResetController.php
A	backend/controllers/ProfileController.php
A	backend/core/FixtureState.php
A	backend/core/Fixtures.php
A	backend/core/Mailer.php
M	backend/core/Upload.php
A	backend/fixtures/appointments.json
A	backend/fixtures/complaints.json
A	backend/fixtures/contacts.json
A	backend/fixtures/conversations.json
A	backend/fixtures/deliveries.json
A	backend/fixtures/messages.json
A	backend/fixtures/notifications.json
A	backend/fixtures/profile-extras.json
M	backend/models/CredentialDocModel.php
M	backend/models/CustomerModel.php
M	backend/models/DeliveryPersonnelModel.php
M	backend/models/FreelanceWorkerModel.php
M	backend/models/JobBidModel.php
M	backend/models/MaintenanceTechModel.php
M	backend/models/MessageModel.php
M	backend/models/NotificationModel.php
A	backend/models/PasswordResetModel.php
M	backend/models/RentingPartyModel.php
M	backend/models/UserModel.php
M	backend/routes.php
A	backend/services/DocumentVerificationService.php
A	backend/services/ProfileMutationService.php
M	backend/storage/.htaccess
A	backend/storage/mail/.gitkeep
A	backend/storage/profile-photos/.gitkeep
A	backend/tests/integration_stage1_test.py
A	backend/tests/integration_stage2_frontend_test.js
A	backend/tests/integration_stage2_router.php
A	backend/tests/integration_stage2_test.php
A	backend/tests/integration_stage3_frontend_test.js
A	backend/tests/integration_stage3_race_test.php
A	backend/tests/integration_stage3_router.php
A	backend/tests/integration_stage3_test.php
A	backend/tests/integration_stage4_area_frontend_test.js
A	backend/tests/integration_stage4_atomic_test.php
A	backend/tests/integration_stage4_frontend_test.js
A	backend/tests/integration_stage4_router.php
A	backend/tests/integration_stage4_test.php
A	backend/tests/integration_stage5_frontend_test.js
A	backend/tests/integration_stage5_router.php
A	backend/tests/integration_stage5_test.php
A	backend/tests/integration_stage6_frontend_test.js
A	backend/tests/integration_stage6_race_test.js
A	backend/tests/integration_stage6_test.php
A	backend/tests/integration_stage6_worker.php
A	backend/tests/integration_stage7_frontend_test.js
A	backend/tests/integration_stage7_test.php
M	backend/tests/notifications_frontend_test.js
A	docs/integration-admin-dev.md
A	frontend/Account/Forgot Password/index.html
A	frontend/Account/Forgot Password/script.js
A	frontend/Account/Forgot Password/styles.css
A	frontend/Account/Reset Password/index.html
A	frontend/Account/Reset Password/script.js
A	frontend/Account/Reset Password/styles.css
A	frontend/Account/portals.js
M	frontend/Admin/Area Managers/areas.js
M	frontend/Admin/Area Managers/index.html
M	frontend/Admin/Area Managers/script.js
M	frontend/Admin/Area Managers/styles.css
M	frontend/Admin/Complaints & Users/index.html
M	frontend/Admin/Complaints & Users/script.js
M	frontend/Admin/Complaints & Users/styles.css
M	frontend/Admin/Dashboard/index.html
M	frontend/Admin/Document Verification/index.html
M	frontend/Admin/Document Verification/script.js
M	frontend/Admin/Document Verification/styles.css
M	frontend/Admin/Equipment Catalogue/index.html
A	frontend/Admin/Messages/index.html
A	frontend/Admin/Messages/script.js
A	frontend/Admin/Messages/styles.css
A	frontend/Admin/Notifications/index.html
A	frontend/Admin/Notifications/script.js
A	frontend/Admin/Notifications/styles.css
M	frontend/Admin/Profile/index.html
M	frontend/Admin/Profile/script.js
M	frontend/Area Manager/Dashboard/index.html
M	frontend/Area Manager/Delivery Assignments/index.html
M	frontend/Area Manager/Delivery Personnel/index.html
M	frontend/Area Manager/Delivery Personnel/script.js
M	frontend/Area Manager/Login/index.html
M	frontend/Area Manager/Maintenance Assignments/index.html
M	frontend/Area Manager/Maintenance Technicians/index.html
M	frontend/Area Manager/Maintenance Technicians/script.js
A	frontend/Area Manager/Messages/index.html
A	frontend/Area Manager/Messages/script.js
A	frontend/Area Manager/Messages/styles.css
A	frontend/Area Manager/Notifications/index.html
A	frontend/Area Manager/Notifications/script.js
A	frontend/Area Manager/Notifications/styles.css
M	frontend/Area Manager/Profile/index.html
M	frontend/Area Manager/Profile/script.js
M	frontend/Area Manager/Vehicles/index.html
M	frontend/Area Manager/Vehicles/script.js
M	frontend/Customer/Browsing page/index.html
M	frontend/Customer/Browsing page/script.js
M	frontend/Customer/Complaints/index.html
A	frontend/Customer/Complaints/script.js
A	frontend/Customer/Complaints/styles.css
A	frontend/Customer/Confirm Request/index.html
A	frontend/Customer/Confirm Request/script.js
A	frontend/Customer/Confirm Request/styles.css
M	frontend/Customer/Detailed page/index.html
M	frontend/Customer/Detailed page/script.js
M	frontend/Customer/Detailed page/styles.css
M	frontend/Customer/Job History/index.html
M	frontend/Customer/Job History/script.js
M	frontend/Customer/Job History/styles.css
M	frontend/Customer/Login & Register Page/login.html
M	frontend/Customer/Messages/index.html
M	frontend/Customer/Messages/script.js
A	frontend/Customer/Notifications/index.html
A	frontend/Customer/Notifications/script.js
A	frontend/Customer/Notifications/styles.css
A	frontend/Customer/Payment/index.html
A	frontend/Customer/Payment/script.js
A	frontend/Customer/Payment/styles.css
M	frontend/Customer/Profile/index.html
M	frontend/Customer/Profile/script.js
M	frontend/Customer/Profile/styles.css
M	frontend/Customer/Rental History/index.html
M	frontend/Customer/Rental History/script.js
M	frontend/Customer/Rental History/styles.css
M	frontend/Customer/Wishlist/index.html
M	frontend/Customer/Wishlist/script.js
M	frontend/Delivery Personnel/Complaints/index.html
A	frontend/Delivery Personnel/Complaints/script.js
A	frontend/Delivery Personnel/Complaints/styles.css
M	frontend/Delivery Personnel/Dashboard/index.html
M	frontend/Delivery Personnel/Dashboard/script.js
M	frontend/Delivery Personnel/Dashboard/styles.css
M	frontend/Delivery Personnel/Login/index.html
M	frontend/Delivery Personnel/Messages/index.html
M	frontend/Delivery Personnel/Messages/script.js
A	frontend/Delivery Personnel/Notifications/index.html
A	frontend/Delivery Personnel/Notifications/script.js
A	frontend/Delivery Personnel/Notifications/styles.css
M	frontend/Delivery Personnel/Profile/index.html
M	frontend/Delivery Personnel/Profile/script.js
M	frontend/Freelance Worker/Complaints/index.html
M	frontend/Freelance Worker/Complaints/script.js
M	frontend/Freelance Worker/Complaints/styles.css
M	frontend/Freelance Worker/Credentials/index.html
M	frontend/Freelance Worker/Dashboard/index.html
M	frontend/Freelance Worker/Dashboard/script.js
M	frontend/Freelance Worker/Job History/index.html
M	frontend/Freelance Worker/Job Offers/index.html
M	frontend/Freelance Worker/Login & Register Page/login.html
M	frontend/Freelance Worker/Messages/index.html
M	frontend/Freelance Worker/Notifications/index.html
M	frontend/Freelance Worker/Notifications/script.js
M	frontend/Freelance Worker/Payments/index.html
M	frontend/Freelance Worker/Profile/index.html
M	frontend/Freelance Worker/Profile/script.js
M	frontend/Freelance Worker/Profile/styles.css
M	frontend/Renting Party/Complaints/index.html
A	frontend/Renting Party/Complaints/script.js
A	frontend/Renting Party/Complaints/styles.css
M	frontend/Renting Party/Dashboard/index.html
M	frontend/Renting Party/Dashboard/styles.css
M	frontend/Renting Party/Equipment Details/index.html
M	frontend/Renting Party/Login & Register Page/login.html
M	frontend/Renting Party/Messages/index.html
M	frontend/Renting Party/Messages/script.js
M	frontend/Renting Party/My Equipment/index.html
A	frontend/Renting Party/Notifications/index.html
A	frontend/Renting Party/Notifications/script.js
A	frontend/Renting Party/Notifications/styles.css
M	frontend/Renting Party/Profile/index.html
M	frontend/Renting Party/Profile/script.js
M	frontend/Renting Party/Profile/styles.css
M	frontend/Renting Party/Rental Requests/index.html
M	frontend/Renting Party/Rental Requests/script.js
M	frontend/Renting Party/Rental Requests/styles.css
M	frontend/Technician/Complaints/index.html
A	frontend/Technician/Complaints/script.js
A	frontend/Technician/Complaints/styles.css
M	frontend/Technician/Dashboard/index.html
M	frontend/Technician/Dashboard/script.js
M	frontend/Technician/Dashboard/styles.css
M	frontend/Technician/Login/index.html
M	frontend/Technician/Messages/index.html
M	frontend/Technician/Messages/script.js
A	frontend/Technician/Notifications/index.html
A	frontend/Technician/Notifications/script.js
A	frontend/Technician/Notifications/styles.css
M	frontend/Technician/Profile/index.html
M	frontend/Technician/Profile/script.js
A	frontend/shared/account-status.js
M	frontend/shared/area-manager-display.css
M	frontend/shared/area-manager-display.js
M	frontend/shared/area-resources.js
M	frontend/shared/auth.css
A	frontend/shared/complaints-api.js
A	frontend/shared/complaints-mock.js
A	frontend/shared/inbox-api.js
A	frontend/shared/inbox-badges.js
A	frontend/shared/inbox-mock.js
A	frontend/shared/inbox.css
M	frontend/shared/list.js
M	frontend/shared/messages.css
M	frontend/shared/messages.js
M	frontend/shared/notifications.css
M	frontend/shared/notifications.js
A	frontend/shared/profile.css
A	frontend/shared/profile.js
A	frontend/shared/rental-timing.js
M	frontend/shared/session.js
M	frontend/shared/styles.css
A	schema/028_create_password_resets.sql
A	schema/036_create_messaging.sql
A	schema/dump/jobs_and_bids.sql
```

</details>

This approval applies only to Stage 7 integration. Zero merge conflicts do not
constitute final application acceptance, deployment approval or merge approval.
Stage 8 must not begin without explicit instruction. All approved Stages 1-7 and
their staged changes are preserved. No commit, push, branch switch, merge abort,
original database modification or production migration is performed. Stop at this
checkpoint and await further instructions.


## Complete Master Prompt continuation: Phase 2 onward

Date: 6 December 2026 (Asia/Colombo). The user's latest instruction authorizes the
remaining phases sequentially, superseding the earlier instruction to wait before
Stage 8. Stages 1-7 remain approved and preserved; later work does not retroactively
mark unavailable features complete. No commit, push, branch switch, merge abort,
original database modification, production migration or deployment is authorized.
Significant schema changes, new business rules and permission expansions require
explicit approval before implementation/application.

### Resumable checkpoint and phase status

The exact starting checkpoint was verified: branch `integration/admin-dev-week5`,
HEAD `2a362958281c97ff7630701c6737bcac902ebc2e`, MERGE_HEAD
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`, 230 staged paths, zero unresolved
conflicts, zero unstaged changes. Full index/worktree hashes are saved in
`tmp/master-phase2-baseline.json`. The Complete Master Prompt itself is absent
from the visible conversation and local repository; its authoritative rental
rules were requested through a text clarification. Current explicit instructions
govern safe audit/setup work while that source is missing.

| Requested phase | Current status |
| --- | --- |
| 2. Complete database schema audit | Repository and full isolated install inventoried; original metadata connection unavailable, so actual original compatibility remains unverified |
| Isolated test database setup | Complete for existing approved schema: separate MariaDB 13307, native XAMPP Apache 18099, seven synthetic role accounts |
| Messaging schema compatibility/upgrade review | Approved A: 15 metadata cases and 15 canonical synthetic legacy preservation/concurrency/rollback checks pass; actual original compatibility remains unverified |
| Missing Rental History | Approval/rental contract required; no table/API invented; safe unavailable state preserved |
| Missing Wishlist | Approved B implemented in isolated environments; 225 backend/security/race checks and 32 browser checks pass |
| Project-wide functionality audit | Independent schema/placeholder preflight only; full audit not completed |
| Confirmed defect fixes | Narrow approved A/B changes and related expectations/docs updated; broader confirmed-defect phase pending |
| Seven-role integration / cross-role workflows | Existing role/session/path smoke checks performed; full workflow acceptance pending |
| Full security audit | Existing role/path smoke checks only; full audit pending |
| Complete automated/browser regressions | New audit/environment smoke checks only; full regression phase pending |
| XAMPP manual environment preparation | Preliminary environment and Tamil instructions available for existing features; not complete final manual-test readiness |
| Final code quality / documentation / acceptance report | Syntax checked; audit/proposal/checkpoint documents updated; final acceptance report pending |

### Phase 2: complete current-schema inventory

Detailed audit: [database-schema-audit.md](database-schema-audit.md), including every
table/column/index/foreign-key definition, script ordering, branch comparison,
model table-reference review, integrity/retention concerns and missing contracts.
There are 44 SQL files: 37 numbered (000-036), six extensions and one optional demo
file. A clean isolated install ran 001-036 plus all six existing approved extensions
(42 scripts). Literal-original-database script 000 and demo account data were not
run. Historical drop-column scripts were used only in the new empty synthetic
install; no new or existing-data destructive migration was executed.

Live isolated inventory: 35 InnoDB tables, 311 columns, 126 distinct indexes (168
index-column positions), 53 primary/unique indexes, 58 FK constraints (59 linked
column pairs), 26 CHECK constraints and two append-only sanction triggers. No FK
type mismatches or orphan references were found in the synthetic installation.
Delivery assignment, notification event keys and sanction-history capabilities
are available. Evidence: `tmp/master-schema-source-audit.json`,
`tmp/master-schema-inventory.json`, `tmp/master-schema-audit-final.log`, and
`tmp/master-model-table-candidates.json`.

Actual merge-parent comparison: HEAD has 41 schema paths including 029-035;
MERGE_HEAD has 30, ending at numbered 028 plus demo data. No shared numeric/content
collision exists between these two actual parents. Older external-snapshot collision
notes are historical, not proof of a current target ledger. Pending extension
manifest and deployment approvals remain necessary.

Original audit limitation: a metadata-only PDO connection to configured
127.0.0.1:3306 was unavailable (code 2002). Its program contains SELECTs against
information_schema and no application-row reads or mutations. No original business
records were selected or original database modified. The installed original schema
must be supplied/reviewed before any legacy upgrade can be declared compatible.
Evidence: `tmp/master-original-schema-metadata.json`.

### Isolated setup and preliminary manual environment

New database: `equipify_review_test_20261206_032039_64f4ae18`, using a private
workspace datadir `tmp/master-review-db-314d1d3dc3254f77a6fd8c20b5429076/mysql-data`.
Native XAMPP PHP/Apache/MariaDB serve only `127.0.0.1:18099` and `127.0.0.1:13307`.
Original XAMPP configs are unchanged. The config selects the synthetic database,
disables PHP mail(), sets outgoing mail permission off, and blocks direct access
to metadata/docs/schema/private backend layers through the existing .htaccess.
Seven real synthetic user/subtype rows, an area, a vehicle, equipment and an open
job were installed; no rental, payment, wishlist or maintenance records were faked.
Freelancer verification is an explicitly seeded test fact, not real credential
verification. Seeding now uses one transaction after schema installation.

Beginner Tamil instructions, exact seven login URLs and test-only credentials:
[manual-testing-ta.md](manual-testing-ta.md). All seven synthetic passwords are
`Equipify-Test-Only!2026`, and emails are each role name plus `@equipify.test`.
Metadata/ownership details: `tmp/master-review-environment.json` and
`tmp/master-review-processes.json`. The environment is for reviewing existing
features only; it is not a declaration of final human manual-test readiness.

Reusable helpers:

- `backend/tools/prepare_isolated_review.php`: CLI-only, unique test database,
  verified workspace datadir/port, existing manifest and seven synthetic accounts.
- `backend/tools/audit_isolated_schema.php`: guarded read-only isolated structure,
  capability and FK/orphan inventory.
- `backend/tools/start_isolated_review.ps1`: separate hidden processes/config,
  refuses occupied ports; `-Resume` reuses only verified isolated metadata.
- `backend/tools/stop_isolated_review.ps1`: validates process identity and temporary
  paths before stopping only owned services; retains databases and logs.

Initial helper verification failures are retained in isolated logs: a seed INSERT
had a placeholder count mismatch, then an oversized synthetic license number.
Both were corrected without changing existing schema. The successful seed uses a
valid test license and transactional seeding. Apache rejected workspace paths in
the sandbox; outside-sandbox syntax validation succeeded and the separate instance
started. Its original host php.ini logs an optional missing pdo_sqlite extension;
MySQL/PDO works and no original PHP configuration was edited. This warning does
not certify full platform configuration review complete.

### Messaging review and essential approval boundary

Review plan: [database-change-proposals.md](database-change-proposals.md).
`backend/tools/MessagingSchemaReview.php` is metadata-only and changes no tables or
permissions. Fifteen cases verify rejection of missing/partial keys, prefix unique
indexes, incompatible identifiers, nullable/case-insensitive keys, absent membership,
nontransactional tables, cascade history deletion, missing generated IDs/content
bounds and nullable content. Fresh schema metadata passes; original history is
explicitly not validated. No legacy ALTER, backfill or upgrade clone was run.

The proposal contains concrete conditional message-key SQL and a minimal
customer/equipment wishlist table/API contract. These are documentation-only;
no new numbered/pending migration or customer permission has been installed.
Existing-data backfills, new integrity constraints and the new wishlist table
require approval. Rental dates/statuses/pricing/payment/deadline/inventory/area/
retention rules require the missing Master Prompt or explicit decisions before a
reviewable rental schema can be finalized. UI mock intentions are not authority.

Schema audit also confirms missing rentals/items, payments, agreements and
maintenance requests. Customer Profile still contains acknowledged sample rental
figures/reviews; these are not database facts and are queued for the full
functionality/defect phase. No unsupported profile/dashboard figure is claimed
verified by the smoke suite. Existing unavailable states remain unchanged.

### Actual fresh verification in this continuation

| Check | Actual result |
| --- | --- |
| Existing schema isolated installation | PASS: 42 scripts |
| Structural/identifier checks and synthetic FK orphan scan | PASS: 35 tables / 58 FK groups; no mismatches/orphans |
| Metadata-only messaging compatibility cases | PASS: 15 |
| Native Apache/PHP/MariaDB seven-role/session/private-path smoke | PASS: 301 |
| Seven-role real login-form/profile/logout browser smoke | PASS: 23 (limited smoke, not workflow acceptance) |
| Project PHP / frontend and test JavaScript syntax | PASS: 148 PHP / 108 JavaScript files |
| Full workflows, full security, full regressions, final manual acceptance | NOT COMPLETE; dependent schema/business approval required |

The Apache suite proves real sessions/profile access for each role, unchanged
customer/Admin/manager/messaging route gates, logout, no-store/cookie protections,
and denied private schema/config/tmp/docs paths. It does not grant messaging to
Admin or Area Manager. The browser smoke uses actual role-specific login forms;
its initial assumption that the customer public browsing landing page had a
private-page role marker was corrected. No application code was changed to make
the harness pass. Hosted assets are blocked for offline screenshots, so icon
ligature names can appear as text.

Fresh evidence: `tmp/master-review-http-tests.log`,
`tmp/master-messaging-schema-tests.log`, `tmp/master-review-browser-tests-verified.log`
and `tmp/master-code-syntax.json`. Browser screenshots are under the final directory
printed by its log. Prior Stages 1-7 results remain their reported historical
checkpoint evidence; they are not represented as rerun in this continuation.

### Resume instructions

1. Read this section and the database audit/proposals before modifying code.
2. Revalidate branch/HEAD/MERGE_HEAD/index against `tmp/master-phase2-baseline.json`.
3. Check the review process metadata/listeners. Do not start/stop global XAMPP or
   reuse an unidentified listener. Use the dedicated stop/start `-Resume` helpers.
4. Obtain the Master Prompt/rental contract and schema approvals. Do not interpret
   elapsed time, safe unavailable states or a clean merge as approval.
5. After approval, validate legacy upgrades only in isolated synthetic clones;
   implement the approved rental/wishlist contracts in sequence, then run the
   remaining full functionality, defect, role/workflow, security and regression
   phases. Update this checkpoint with every actual result and remaining gap.
6. Leave original database, production migrations, deployment, commit/push and final
   merge acceptance untouched until explicitly authorized.


### Steering update: proposals A and B explicitly approved

On 6 December 2026 (Asia/Colombo), the user answered: "Approve A and B for isolated
work." This explicitly authorizes the conditional legacy messaging upgrade
validation and the proposed customer-only Wishlist table/API contract in
`docs/database-change-proposals.md`. It is not permission for original database
changes, production migrations, real communications, deployment, commit or push.
Rental contract C and the missing Complete Master Prompt remain unresolved.
Independent approved A/B work proceeds while Rental History remains unavailable.

037_create_wishlist_items.sql implements the approved composite ownership key and
RESTRICT FK policy. It was installed only into the named isolated review database,
with target-prefix/datadir checks, schema readiness verification and its hash
recorded in the isolated manifest. The pre-A/B schema inventory is preserved in
`tmp/master-schema-inventory-before-ab.json`. No legacy messaging backfill has yet
been executed at this intermediate checkpoint. Wishlist application/test work is
in progress; no functional test pass is claimed yet.


### Approved A/B implementation checkpoint and essential remaining boundary

The explicit "Approve A and B for isolated work" reply was acted on; approval for
A/B must not be requested again. This update supersedes earlier intermediate
statements that those two proposals were pending or unimplemented. Rental contract
C/the original Complete Master Prompt has not been supplied. Rental History remains
unavailable. No rental/payment/agreement/status/deadline/inventory rule was invented.

Approved B changes:

- `schema/037_create_wishlist_items.sql`: customer/equipment composite PK, immutable
  creation timestamp, RESTRICT foreign keys. Installed only in the guarded review
  database and fresh synthetic test databases. Future isolated clean installs now
  use 43 scripts (001-037 plus six existing extensions).
- `WishlistModel` and `WishlistController`: actual owner-scoped read/add/remove;
  live active customer checks, matching customer subtype, actor row serialization
  with sanctions, strict IDs/body selectors and no notification side effects.
  Missing/partial/incompatible schema returns 409 without simulating persistence.
- `EquipmentModel`: server-only wishlist filters reuse its exact catalogue
  visibility/search/sort SQL. Public browsing does not accept those internal
  filters from user query strings. Its existing isPublic() has an optional locking
  read used only for wishlist additions, preventing concurrent retirement/category
  deactivation from slipping through an eligibility check.
- Three customer-only routes are appended after every existing registration;
  baseline route order and prior role lists remain exact. Generic `/wishlist`
  remains unavailable; no Admin/Area Manager/other-role grant was added.
- Real Wishlist page/search/sort/server paging/removal, plus catalogue hearts
  hydrated from owned database rows in a bounded batch. Visible counts are actual
  public saved matches; errors say Count unavailable. No browser-local record store.
  Mutations render success only after the server confirms persistence; duplicate
  adds retain the existing timestamp and create one relation.
- Logout/account switching/pagehide/hidden views clear saved states and invalidate
  delayed results; public catalogue widgets reload on return and cached restore.
  HTML-like titles are rendered as text. Only current public eligible equipment
  appears; retiring/hiding a listing does not silently delete the saved relation.
- README's wishlist request example now names the actual customer route. Narrow
  Stage 1/7 regression expectations were updated only for the explicitly approved
  new wishlist contract. Historical Stage 7 449/42 evidence remains historical;
  refreshed jobs/gap coverage is 445/40, supplemented by dedicated Wishlist tests.

Approved A changes:

`IsolatedMessagingUpgrade` refuses any target outside the dedicated
`equipify_messaging_upgrade_test_*` prefix, port 13307 and workspace temporary
MariaDB datadir. It requires stopped writers/no caller transaction, an exact
reviewed missing-key shape, valid message content and valid existing read markers.
It adds nullable keys, backfills deterministic unique legacy keys, and finalizes
NOT NULL plus uniqueness. History IDs/body/sender/time, memberships/read markers
and old event identities are retained; no retroactive notices are sent. Completed
reruns are metadata-only; partial upgrades are refused rather than silently
completed. MySQL/MariaDB DDL commits implicitly, so a synthetic interruption case
is deliberately retained for review. This tool is not registered as a web route
and is not an upgrade for an unknown original schema.

The upgrade test creates canonical synthetic legacy clones from the approved
schema with only request_key/index omitted. It does not pretend that this is an
export of the unavailable original database. Actual original schema/ledger/data
compatibility remains a deployment blocker. Tools currently target the verified
MariaDB 10.4 metadata layout; other MySQL versions require separate compatibility
review, including CHECK metadata/enforcement.

Fresh final A/B evidence:

| Check | Result |
| --- | --- |
| Wishlist HTTP/model/ownership/persistence/duplicate/visibility/sanction/rollback/process races | PASS: 225 |
| Wishlist live-browser persistence, catalogue hydration, paging/sort/search, XSS, errors, logout/account switch/back navigation | PASS: 32 |
| Metadata messaging compatibility cases | PASS: 15 |
| Canonical isolated legacy upgrade history/read-state preservation, concurrent retry, rollback, rerun/partial refusal | PASS: 15 |
| Current isolated structure | PASS: 36 tables, 314 columns, 60 FK groups/61 linked columns; no type mismatches/orphans |
| Native XAMPP seven-role/session/private-path HTTP smoke | PASS: 301 |
| Native seven-role real login-form/profile/logout browser smoke | PASS: 23 |
| Bootstrap/route preservation | PASS: 468; 155 routes; 17 intentionally deferred requests |
| Refreshed Job History/backend account/workflow/gap regression | PASS: 445 |
| Refreshed customer history/session browser regression | PASS: 40 |
| Notification DOM/session regression | PASS: 73 |
| Complaint/workflow/sanction/notification model regressions | PASS: 74 / 120 / 415 / 198 |
| Complaint/workflow/sanction/area/security HTTP regressions | PASS: 137 / 98 / 113 / 514 / 66 |
| Stage 5 notification HTTP/integration regressions | PASS: 86 / 370 |
| Stage 6 messaging HTTP/integration / separate-process races / browser regression | PASS: 658 / 13 / 69 |
| Current syntax inventory | PASS: 153 PHP / 109 JavaScript; both PowerShell helpers parse |

Evidence: `tmp/master-wishlist-tests-complete.log`,
`tmp/master-wishlist-browser-final-labels.log` (final screenshots directory printed
there), `tmp/master-messaging-upgrade-tests.log`, `tmp/master-schema-audit-complete.log`,
`tmp/master-native-http-final.log`, `tmp/master-native-browser-complete.log`,
`tmp/master-bootstrap-approved-b-verified.log`, `tmp/master-jobs-tests.log`,
`tmp/master-jobs-browser-tests.log`, `tmp/master-ab-reg-models.json`,
`tmp/master-ab-reg-http.json`, `tmp/master-ab-messaging-races.log`,
`tmp/master-ab-messaging-browser-final.log` and `tmp/master-code-syntax-final.json`.
The 320px Wishlist screenshot was inspected: actual synthetic saved rows, rates,
state and buttons render without overflow; malicious-looking title text does not
execute. Hosted-font icons remain intentionally blocked during offline QA.

Failures and corrections are retained: initial new route placement interrupted
baseline prefix order, so routes were moved to the end and the exact approved
additions asserted. A Windows anonymous pipe did not honor nonblocking reads;
reading it before committing a held sanction waited until lock timeout. The race
harness now checks child process liveness while the row is locked, commits, then
reads the 403 result; application authorization was not relaxed. New readiness
tests reject a creation timestamp with ON UPDATE and prove saved times survive.
One messaging browser run hit an unavailable owned DB process and a generic login
failure. Its cause was not established; the retained isolated datadir was resumed
with the verified helper and the full 69-check browser suite passed afterward.
No original service was started or database modified to recover the tests.

The dedicated review config now uses `EQUIPIFY_REVIEW_SESSION` and its own session
folder to avoid colliding with other localhost applications. Native Apache/PHP
checks and real seven-role form logins passed with this setting. Loopback preview:
http://localhost:18099/ . Seven exact role URLs, emails/password and beginner Tamil
steps are in [manual-testing-ta.md](manual-testing-ta.md). The review database is
still `equipify_review_test_20261206_032039_64f4ae18`; its seven synthetic accounts
retain `Equipify-Test-Only!2026`. Original XAMPP configs remain untouched.

Full project functionality/defect/security/workflow/final acceptance phases are
not completed. Missing authoritative rental rules, missing rental/payment/agreement/
maintenance schemas, unknown original compatibility, historical sample metrics,
the existing Dashboard stylesheet whitespace issue and other prior deployment
gates remain open. A/B approval does not settle those issues or approve deployment.
Stop for the essential remaining rental contract/approval; do not request A/B again.


### Final continuation checkpoint (paused at Rental contract C)

Branch `integration/admin-dev-week5`, HEAD
`2a362958281c97ff7630701c6737bcac902ebc2e` and MERGE_HEAD
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec` are unchanged. All 230 originally
staged paths remain staged. Total staged paths are now **250**: 18 new files plus
EquipmentModel.php and Wishlist/styles.css, which were tracked but previously
clean. Exactly **31 reviewed index paths** changed in this continuation, including
13 existing paths updated only for the authorized audit/A/B scope. There are
**0 conflicts, 0 unstaged changes and 0 untracked files**. The audit asserts no
index or tracked worktree changes outside the reviewed list. Details:
`tmp/master-final-audit.json`; baseline: `tmp/master-phase2-baseline.json`.

Reviewed files:

- `README.md`
- `backend/api/index.php`
- `backend/controllers/WishlistController.php`
- `backend/models/EquipmentModel.php`
- `backend/models/WishlistModel.php`
- `backend/routes.php`
- `backend/tests/integration_stage1_test.py`
- `backend/tests/integration_stage6_frontend_test.js`
- `backend/tests/integration_stage7_frontend_test.js`
- `backend/tests/integration_stage7_test.php`
- `backend/tests/master_review_browser_test.js`
- `backend/tests/master_review_http_test.php`
- `backend/tests/messaging_schema_review_test.php`
- `backend/tests/messaging_upgrade_test.php`
- `backend/tests/wishlist_frontend_test.js`
- `backend/tests/wishlist_test.php`
- `backend/tools/IsolatedMessagingUpgrade.php`
- `backend/tools/MessagingSchemaReview.php`
- `backend/tools/audit_isolated_schema.php`
- `backend/tools/prepare_isolated_review.php`
- `backend/tools/start_isolated_review.ps1`
- `backend/tools/stop_isolated_review.ps1`
- `docs/database-change-proposals.md`
- `docs/database-schema-audit.md`
- `docs/integration-admin-dev.md`
- `docs/manual-testing-ta.md`
- `frontend/Customer/Browsing page/script.js`
- `frontend/Customer/Wishlist/index.html`
- `frontend/Customer/Wishlist/script.js`
- `frontend/Customer/Wishlist/styles.css`
- `schema/037_create_wishlist_items.sql`

Scoped staged whitespace passes. The global staged check still reports only the
pre-existing new blank line at EOF in Renting Party Dashboard/styles.css:342;
that file/index entry is unchanged. Tracked source conflict-marker scan has no
matches. The first final-audit assertion guessed 248 staged paths by counting
new files alone; Git verified 250 because two previously clean tracked files are
now modified. The final audit uses the actual retained/new staged sets and passes.
No application implementation was changed to satisfy this bookkeeping correction.

Disposable regression PHP servers and headless Chrome were stopped. The native
isolated review Apache/MariaDB remain running on 18099/13307 with the same retained
synthetic database and separate review-session cookie. If the host stops these
processes later, the documented stop/start -Resume helpers validate ownership and
reuse the retained datadir; no service installation or original config change is
needed. Cleanup evidence: `tmp/master-test-cleanup.json`.

Outstanding essential input: the Complete Master Prompt or explicit authoritative
Rental contract C from `docs/database-change-proposals.md`. A/B are already approved
and their isolated implementations/tests are complete for the scope reported above.
Do not invent rental status transitions, pricing, payments, expiry, inventory or
area permissions, and do not ask for A/B approval again. Subsequent full-function,
security/workflow/regression/final acceptance phases remain pending this boundary.
No original database modification, production migration, real communication,
branch change, merge abort, commit, push, deployment or final acceptance occurred.

### Stage 6 re-entry verification � 7 December 2026

The user approved Stage 5 and requested Stage 6 from the reported 17-conflict
checkpoint. Read-only verification found a materially later workspace:

- Branch: `integration/admin-dev-week5`.
- HEAD: `2a362958281c97ff7630701c6737bcac902ebc2e`.
- MERGE_HEAD: `3baa19750000f2ad9a9314912dbc5ab70ebc78ec`.
- `git ls-files -u` and `git diff --name-only --diff-filter=U`: no entries.
- 250 staged paths, 18 paths with unstaged changes, and 10 untracked files.
- Earlier sections record Stages 1�5 approvals, an existing Stage 6 implementation
  and approval, Stage 7, and later schema/review work. Those are historical records,
  not fresh verification of implementation or test results in this re-entry.
- MessageController is already resolved in the index; Stage 6 model, frontend,
  concurrency tests and messaging schema are already present.

Actual before/after unresolved conflict counts for this re-entry: **0 / 0**.
The reported 17-conflict starting state is not the current index. No source,
index entry, branch, database or running service was changed. No tests were run,
so no prior pass counts are claimed as current results. Only this audit note was
appended, and it was left unstaged to preserve the existing index pending scope
clarification. The complete Stage 6 implementation report and beginner source
explanations already appear in the historical Stage 6 section; they were not
re-certified here.

Blocker: establish whether the requested task is a fresh Stage 6-only audit of
this later workspace or work from a separately supplied Stage 5 checkpoint.
Reconstructing a 17-conflict index would overwrite later work and is not authorized.
Do not reset, reverse later stages, stage unrelated files, or infer permission to
continue subsequent stages from their presence in this workspace.


## Week 6 Area Manager continuation - 7 December 2026

Authorized on existing feature/admin-ui-updates after c58c13f. See [Dishanthan Week 6 review](dishanthan-week6-review.md) for the architecture audit, tested live board/history, isolated demo and manual instructions. Existing assignments and team history are preserved. No schema, route permission, rental/payment or other member workflow changes. Return requests, delivery type, failed events and late deadline/recipient rules remain blocked; no alerts or returns are simulated. New tests: 216 native model/HTTP checks and 30 live Chrome checks passed; existing Week 4 browser 47 and five Week 5 browser suites 153 passed, plus native regressions and security audits recorded in that report. Human manual testing NOT RUN; no deployment or Week 7-10 work.

## Week 7 staff profiles and approved notification preferences — 7 December 2026

Continued clean from 2b95e3a on feature/admin-ui-updates. origin/dev remains 3baa197 and already integrated. See [Week 7 review](dishanthan-week7-review.md) for task statuses, actual source/API/schema/security evidence, approval text, isolated data, tests, learning notes and manual checklist. Staff View now opens real same-area profiles/photos; only approved free active driver available/unavailable changes are enabled. Technician writes and missing maintenance history remain unavailable. The user approved the minimal message/in_app preference extension for isolated implementation; existing complaint/escalation alerts and all other notifications are unchanged. Real message creation filters only its optional notice inside the existing source transaction. No new dispute/intake/rental-overdue source is invented, no Week 6 mapping is activated, and M2 remains blocked. This supersedes historical “no Week 7 work” scope statements for this explicitly authorized continuation only. Week 1–6 is not claimed fully complete; no production/original database changes or Week 8–10 work.

Final Week 7 dev refresh correction: origin/dev advanced to **776ed64** (PR #25, Trimasha's nine DDL additions). These were reviewed; no runtime producer arrived. Missing rentals prerequisites and collisions with existing numbered migrations prevent safe executable-schema integration. See proposal F and the Week 7 final checkpoint. The group DDL is preserved unchanged on origin/dev, not blindly merged/run or renumbered. This branch is not certified against a combined latest-dev schema; Draft PR remains not merge-ready.


## Week 7 conditional review approval - 7 December 2026

**REVIEWED AND CONDITIONALLY APPROVED — PARTIALLY COMPLETE.** The user approved
the supported implementation at `01571c3`, its reported automated security,
model, concurrency, persistence, browser/regression results and English/Tamil
documentation, with all limitations and external dependencies.

Approved scope: database-backed driver/technician profiles, protected photos,
same-area driver availability safeguards, optional in-app message preferences,
existing Admin complaint/escalation alerts and automated synthetic preparation.
See [the recorded decision](dishanthan-week7-review.md#review-decision---7-december-2026)
for the approval boundary and unchanged dependency handoffs.

Technician ownership/scheduling, damage-dispute and new-delivery event/recipient
contracts, Week 6 return/failure dependencies and unverified deadline/recipient
mappings remain blocked. Missing rental prerequisites and migration collisions
with dev `776ed64` still require an owner-approved unified manifest and isolated
fresh/legacy integration proof. All previously documented Week 1-6 blockers,
including maintenance, complaint-area ownership, document aggregation, reset
deployment and database compatibility, remain in force. No group responsibility
is reassigned and no blocked functionality is activated.

**Human manual acceptance: NOT RUN. M2: BLOCKED. Draft PR #27: NOT MERGE-READY.**
This documentation-only approval preserves code, schema, tests, evidence and
security restrictions without claiming new test results. No original database
work, production migration, unapproved collision resolution, deployment or merge
is authorized. Stop after recording approval and await instruction before Week 8.


## Local schema layout refactor - 7 December 2026

The user authorized local-only relocation of the seven existing unnumbered SQL additions into the original schema root. Filenames, SQL bytes, dependency order and pending/isolated approval status are preserved; no migration number is assigned. Existing tests/tools now explicitly load schema/week*.sql. Normal setup still selects only [0-9][0-9][0-9]_*.sql and must never scan all root SQL. See [schema loading rules](../schema/README.md) and [relocation evidence](schema-consolidation-review.md). All previous Week 1-7 approval boundaries, security restrictions, human acceptance NOT RUN, M2 BLOCKED and PR #27 NOT MERGE-READY remain unchanged. This relocation is local and uncommitted; no original database/production work, push, PR update or Week 8 work is authorized.


## Functional SQL consolidation review - 8 December 2026

See [the complete local consolidation review](schema-consolidation-review.md). No SQL definition was safely foldable into an already applied numbered file under the existing pending/isolated policy. The seven byte-identical additions remain explicit root-level upgrade files; normal numbered selection and all upgrade paths are preserved. The locally available origin/dev is now 4bcc186 (PR #28), adding rental/wishlist/review schema and a rental API contract document but no runtime PHP in that merge. Rental DDL is now available remotely, yet remains unintegrated locally; numbering collisions now cover 029-037. Earlier dated absence statements are historical, not a claim that the new rental DDL is missing from origin. A combined manifest, target-ledger review and approved fresh-baseline/legacy strategy remain required before further consolidation. No migration history or execution policy was rewritten. Work stays local/unstaged at HEAD 2d83e40; no PR update, production migration, merge or Week 8.


## Schema folder refactoring approval - 8 December 2026

**REVIEWED AND CONDITIONALLY APPROVED.** The user accepts relocation of all
seven SQL additions from `schema/extensions/` into the original `schema/`
directory and explicitly directs that all seven remain separate. No further
SQL consolidation is required or authorized.

Preserve all 38 numbered SQL files, existing migration history, dependency
ordering, pending approval boundaries and isolated-only execution restrictions.
This approval accepts the folder refactoring only; it does not authorize
automatic pending-schema execution, migration renumbering, migration-history
rewriting, original-database changes or production rollout.

The following verification limitations remain explicit:

- Week 1 Apache configuration validation remains blocked.
- Final Week 5 runner groups remain unconfirmed.
- Standalone Week 2 results remain unverified.
- Human browser acceptance has not been completed.
- Migration-number collisions at 029–037 remain unresolved.

All existing Week 1–7 functionality and documented blockers remain unchanged.
M2 remains BLOCKED and PR #27 remains NOT MERGE-READY. Work is local only:
no commit, push, merge or PR #27 update. Stop after recording this approval and
reporting the local checkpoint. **Week 8 remains on hold until the user's
explicit instruction.**

Final read-only checkpoint: branch `feature/admin-ui-updates`, HEAD `7b556db`;
38 numbered root SQL files, seven separate root additions, `schema/README.md`
and the optional `schema/dump/` directory; no `schema/extensions/` directory.
Backend/test/tool references use the root paths; old paths in the review's
before/after table are historical evidence only. Normal loading still selects
only `[0-9][0-9][0-9]_*.sql`, with 000 handled separately. The explicit isolated
loader retains its six-file order and does not automatically add Week 7
preferences. Git remains unstaged with 31 modified tracked files, seven old-path
deletions and ten untracked files. Only approval documentation was changed in
this approval-recording pass; no database or regression tests were run.

See [the schema review approval](schema-consolidation-review.md#schema-folder-refactoring-approval---8-december-2026). This checkpoint supersedes the earlier HEAD 2d83e40 layout note.

## Authorized commit/push checkpoint - 8 December 2026

The user explicitly authorized committing the approved Week 7/schema changes
with message `refactor: restore original schema structure and finalize Week 7 updates`,
pushing only `origin/feature/admin-ui-updates`, and updating existing Draft
PR #27. This supersedes the earlier local-only/no-push/no-PR-update instructions
for this checkpoint only. No dev/main push, force push, merge, original-database
change, production migration, migration-history rewrite or Week 8 work is
authorized. Week 7 remains partially complete; M2 remains BLOCKED and the PR
remains DRAFT / NOT MERGE-READY.

Pre-push remote verification found branch HEAD `7b556db`, matching local HEAD.
The intervening documentation-only checkpoint after `2d83e40` was already
remote; it is not new unrelated work being added to this push.

Reviewed all 31 modified tracked files, seven old-path deletions and ten
untracked files. Staging recognizes seven R100 renames and 41 changed paths:
README, 18 backend test/tool files, 14 documentation files, schema README and
seven SQL relocations. No temporary files, credentials, test artifacts or dumps
are included. All 38 numbered SQL blobs match `2d83e40`; all seven relocated
SQL blobs match their previous committed versions. The old directory is absent,
runtime references use root paths, the six-file explicit isolated loader order
is unchanged, and Week 7 preferences are not added to normal migration discovery.

New isolated checks for this push (logs in ignored `tmp/schema-push-*`):

- Complete Week 5 runner passed: backend groups **74/120/19/415/30/198**,
  workflow legacy upgrade, process/actor/race groups **3/4/8/4/16/8/20**, and
  HTTP/security groups **137/98/113/514/86/66**. The previously unconfirmed
  final groups are now confirmed by this new run; earlier incomplete-run
  records remain historical evidence.
- Fresh Week 7 runner passed: **33 model, 4 process race, 5 persisted race,
  320 HTTP/security checks**.
- Fresh Week 6 runner passed: **216 model/HTTP and 21 contract checks**.
  Default late activation and return/failed integration remain blocked.
- Schema fresh/legacy/order/constraint/identity/replay and SQL HTTP protection
  suite passed **132 checks** (104 without the optional HTTP checks).
- Messaging passed **15 metadata and 15 legacy upgrade checks**; Week 3
  passed **129 checks**.
- Week 1 passed **37 fresh ordered migrations**, legacy upgrade and
  **132/39/52 database/controller/integration checks**. Apache configuration
  validation still fails with `DocumentRoot must be a directory`; no new
  Apache success is claimed.
- Changed PHP files and the new schema test passed syntax validation.
  Unstaged and staged `git diff --check` passed.

No new application defect or unexpected file changes were found. Standalone
Week 2 results remain unverified; human browser acceptance remains incomplete.
Migration collisions at 029–037 against the available `origin/dev 4bcc186`
snapshot remain unresolved. Combined-schema/target-ledger/deployment acceptance
and all previously documented business-policy, maintenance, return/failure,
deadline/recipient, complaint-area and dispute blockers remain in force.
No original database was selected or modified. Tests used a newly initialized
loopback MariaDB instance under workspace `tmp/master-review-db-*/mysql-data`
on port 13307 and synthetic databases only.


## Week 8 supported dashboard implementation - 8 December 2026

The user explicitly authorized Week 8 local implementation from approved
`3d65808`. See [the Week 8 audit, metric definitions, test evidence, owner
handoffs and Tamil guide](dishanthan-week8-review.md). This supersedes the
previous Week 8 hold for the initial local task. The 9 December conditional
acceptance now authorizes the supported branch-only commit/push and PR #27
update; no merge or Week 9/10 work is authorized.

Existing Admin GET /admin/dashboard now adds real users-by-role and bounded
daily registration/complaint/document trends, preserving legacy snapshot keys.
New GET /area-manager/dashboard derives its scope from the current active
manager/area and reports scheduled-today workload, active deliveries and
conservative free-driver/free-vehicle counts. No browser area override is
accepted. Existing mutation policies and Week 1–7 functionality are preserved.

Rentals, revenue/commission, technician scheduling, maintenance queue and delayed
delivery metrics remain explicitly Unavailable. No guessed revenue/deposit/
commission arithmetic, rental statuses or deadline/owner mapping was introduced.
All 38 numbered SQL files and seven separate root additions remain unchanged;
no schema/extensions directory, automatic pending execution, migration history
rewrite or collision resolution.

Week 8 checks passed: 54 model, 4 numbered-only legacy, 168 HTTP/security,
31 frontend state and 31 real Chrome integration/responsive checks. Week 1
database, Week 3/area, full Week 4/5/6/7 supported runners and messaging
regressions passed as detailed in the review. Week 1 Apache configuration is
still BLOCKED; standalone Week 2 and official-plan page 18 remain unverified.
The previous incomplete Week 5 record remains historical; its final groups
passed in later complete runs, including this one. External fonts/logo were
blocked in automated Chrome; human browser acceptance remains incomplete.

Week 8 overall remains PARTIAL; supported scope is ready for review only.
No requirement has been cut or deferred without group/user approval.
**M2 BLOCKED; PR #27 DRAFT / NOT MERGE-READY.** Existing business-policy,
maintenance, finance/rental, return/failure, deadline/recipient, complaint-area,
document aggregation, dispute/reset/deployment blockers and 029–037 collisions
remain open. No original database work or production migration occurred.


### Week 8 conditional acceptance - 9 December 2026

**REVIEWED AND CONDITIONALLY APPROVED — PARTIALLY COMPLETE. M2 BLOCKED.**
The user explicitly accepts pushing the verified supported analytics to
origin/feature/admin-ui-updates and updating existing PR #27 as Draft /
NOT MERGE-READY. This supersedes earlier local-only and full-completion gates.
See the fresh 9 December verification table in the Week 8 review; the preceding
8 December results are historical. Official page 18 requirements have now been
supplied by the user and reconciled in the Week 8 review. Direct inspection of
the original PDF remains unavailable; human acceptance is incomplete. Unsupported metrics and every
documented external/deployment/schema blocker remain. No original database,
production migration, dev/main push, merge or Week 9 work is authorized.


### Official Week 8 plan reconciliation - 9 December 2026

The user supplied the official page 18 checklist: Admin users by role, rentals
by status, revenue/commission, pending verifications, open complaints and trend
charts; Area Manager deliveries today, active/delayed deliveries, staff/vehicle
availability and maintenance queue. Every entry is reconciled in the Week 8
review against implementation and fresh 9 December test evidence for b791b60.

Users by role, exact-open complaints and scheduled-today deliveries are
implemented. Pending documents are supported but account aggregation is not;
trends cover registrations/complaints/documents; active deliveries, eligible
drivers and conservative free vehicles are supported. Rentals, finance,
delayed deliveries, technician availability and maintenance remain Unavailable.
The requirement-text source gap is resolved. Direct PDF inspection remains
unavailable and is not claimed; no additional PDF wording is inferred.

**REVIEWED AND CONDITIONALLY APPROVED — PARTIALLY COMPLETE. M2 BLOCKED.**
All unsupported functionality, owner handoffs, schema/deployment blockers and
human acceptance limits remain. This follow-up is documentation only: existing
fresh model/API/frontend/browser/regression/syntax results are reused and are
not represented as a new run. Staged scope/security/whitespace are checked.
PR #27 remains Draft / NOT MERGE-READY. No production database or migration,
dev/main push, merge or Week 9 work.
