# Dishanthan Week 6 — delivery monitoring and history

## Week 6 completion checkpoint - 8 December 2026

**Supported scope verified; Week 6 remains partially complete.** The user explicitly
selected **keep late activation disabled pending group policy** in this session.
The approved grace remains **30 minutes**, inclusive at deadline plus 30 minutes.
No new business rule, permission, schema migration or Week 7 implementation was added.

### Latest group review

Fetched origin before running implementation checks. Latest `origin/dev` is
`4bcc186b7e894fd16d85b56e9b21028706ceca2c` (PR #28), following PR #25 (`776ed64`).
Reviewed the incoming rental contract and numbered rental, status-log, blackout,
maintenance, wishlist, agreement, handover-code, inspection, damage-claim,
change-request and review schemas read-only. The draft rental contract now proposes
`POST /customer/rentals/{id}/return-logistics`, and handover codes distinguish
`handover` from `return`. Neither supplies an implemented durable return-request
producer linked to deliveries or a persisted failed-delivery event. Rental overdue
policy (24 hours) is separate from the approved delivery grace (30 minutes).
Incoming numbered files collide with this branch's existing numbered schema;
no merge, renumbering, combined-schema compatibility claim or migration was attempted.

### Task outcomes

| Requested task | Verified outcome |
| --- | --- |
| Return delivery assignment | BLOCKED: durable return request, delivery link and lifecycle contract absent; explicit unavailable UI retained |
| Live active delivery board | Implemented; actual 30-second refresh and dialog pause verified |
| Automatic late alerts | Implemented worker/policy tested in explicit test processes; activation DISABLED by user decision pending deadline/recipient policy |
| Immediate failed alerts | BLOCKED: durable failure source, legal transitions and recipient contract absent |
| Area-specific delivery history | Implemented; terminal history and audited completion verified |
| Search/filter/sort/pagination | Implemented; real API and browser checks pass |
| Database notifications | Existing supported events persist; late writes, replay, rollback and privacy verified under explicit test mappings |
| Area authorization/security | Passed model/API/browser and existing regression suites |
| Automatic synthetic demo | Prepared automatically on isolated port 13307; 42 synthetic logistics records across two areas, plus API test mutation; no manual data setup |
| Backend/API/browser/Week 1-5 regressions | Actual results below; no separate Week 2 suite or human acceptance claimed |

### Actual automated results from this session

Logs are ignored `tmp/week6-dec8-*` artifacts; overlapping suites are not additive.
Tests ran against disposable databases in workspace `tmp`, never the original database.

| Check | Result |
| --- | --- |
| Week 6 model/API/security (`run_week6.ps1 -Fresh`) | 216 passed |
| Reservation/assignment/area contract evidence | 21 passed |
| 30-minute grace/configuration/timezone policy | 39 passed |
| Late-event database/privacy/replay/rollback | 33 passed |
| Separate-process late races and persisted verification | 3 + 3 passed |
| Real Chrome Week 6 | 30 passed; zero uncaught errors; 16 observed delivery API requests |
| Week 1 fresh/upgrade, complaint/controller/integration | 37 ordered migrations; upgrade passed; 132 / 39 / 52 checks passed |
| Week 1 Apache/API/security | 74 passed |
| PHP syntax | 177 files passed |
| Week 3 | 129 passed |
| Week 4 backend/vehicle/concurrency/HTTP/vehicle HTTP/fixture safety | 89 / 41 / 14 / 162 / 116 / 63 passed |
| Week 5 backend/workflow/compatibility/sanction/notification upgrade/events | 74 / 120 / 19 / 415 / 30 / 198 passed; workflow upgrade passed |
| Week 5 process races | 3 / 4 / 8 / 4 / 16 / 8 / 20 passed |
| Week 5 HTTP/workflow/sanction/area/notification/security | 137 / 98 / 113 / 514 / 86 / 66 passed |
| Week 2 | Shared CRUD, authentication and area regressions exercised; no standalone suite claimed |
| Human acceptance / combined latest-dev database / production | NOT RUN / BLOCKED / NOT RUN |

The first alert attempt preceded database readiness and failed to connect; the
ready-state rerun passed. Initial sandbox Chrome failed to expose its debug port;
the isolated escalated Chrome rerun passed. Initial sandbox Apache could not read
DocumentRoot; the isolated escalated Apache rerun passed. No assertion was disabled.
Mobile history screenshot was visually inspected. Cosmetic CDN assets remain blocked
in the browser harness; icon-font fallback text is a known visual test limitation.
Screenshots: `tmp/week6-browser-1796695579437/`; summary: `tmp/week6-browser-results.json`.

### Localhost demonstration

- Login: <http://127.0.0.1:18106/frontend/Area%20Manager/Login/index.html>
- Assignments: <http://127.0.0.1:18106/frontend/Area%20Manager/Delivery%20Assignments/index.html>
- Active: <http://127.0.0.1:18106/frontend/Area%20Manager/Delivery%20Assignments/index.html?view=active>
- History: <http://127.0.0.1:18106/frontend/Area%20Manager/Delivery%20Assignments/index.html?view=history>
- Notifications: <http://127.0.0.1:18106/frontend/Area%20Manager/Notifications/index.html>

Synthetic local manager: `area_manager@week4.test`; other-area manager:
`manager_foreign@week4.test`; password for both: `Week4-Test-Only!42`.
Fixture: `equipify_week4_test_20261208_020240_0c7bdb2a` on loopback port 13307.
Use History, search `SYNTHETIC-HISTORY`, sort by delivery ID ascending and move to
page 2; compare the foreign manager's area; open Active and observe automatic refresh.
Returns display the dependency blocker. Deadlines and late alerts remain unavailable
in the running demo by explicit policy decision. No return/failure events were fabricated.
To restart the prepared environment use `backend/tests/run_week6.ps1` without `-Fresh`.

### Delivery and scope boundaries

Only this checkpoint is staged for this turn. Pre-existing uncommitted schema
relocation and its test/documentation changes are preserved separately. Regression
results describe that local working tree; no claim is made that those separate
uncommitted changes were published. This checkpoint supersedes older latest-dev
hashes and current-run counts below. Existing supported implementation was already
present; this turn found no additional confirmed application defect in the assigned
supported scope. PR #27 remains draft and not merge-ready due to the documented
external dependencies, migration collisions and outstanding human acceptance.



Developer: S. Dishanthan (24000485), Group 49, UCSC.

## Source-backed blocker audit — 7 December 2026

**Current decision: keep late activation disabled.** The approved grace remains
30 minutes. Neither an authoritative completion-deadline mapping nor a current
sole alert-owner rule can be established conclusively from the available group
requirements and source. No return/failure contract has arrived to integrate.
This audit supersedes the earlier suggestion that confirmation alone was pending
without a detailed source trace. No new business rule, schema or permission was
introduced.

### Evidence and mapping verdicts

Fetched `origin` again for this audit: `origin/dev` is still
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec` (PR #24), already an ancestor of this
branch. Read its routes, delivery controller/fixture, customer history and driver
UI; searched its backend and schema for return requests and durable failure
events. Its delivery controller still uses JSON fixtures plus session-only status
overrides (`pending_pickup`, `in_transit`, `delayed`, `delivered`). `delayed` is not
a persisted failed event, reason or legal lifecycle for our database model.
There are no return-request or failure-source APIs/migrations in integrated dev.

Also inspected the current available teammate refs read-only:
`origin/week-1-pasindu` at `5c24822` and
`origin/feature/week-1-trimasha` at `b63a1ae`. Pasindu's unintegrated rental schema
has `rental_id`, `equipment_id`, `return_logistics` and `returned_at`, but no durable
return request, delivery link or failure event. `return_logistics` is merely a
nullable choice; rental `end_date` is not a delivery completion deadline.
Trimasha's agreement/change-request migrations do not supply those contracts.
Their migration numbers conflict with this branch's integrated numbered schema;
none was merged, renumbered or executed. The original group plan/page 16 is still
not supplied, so member allocation below follows the user's supplied allocation,
not a newly discovered authoritative requirements document.

| Candidate | Source evidence | Verdict |
| --- | --- | --- |
| `scheduled_end_at` = completion deadline | [Extension](../schema/week4_delivery_personnel_assignment.sql) adds nullable interval end, index and end-after-start check; [DeliveryModel](../backend/models/DeliveryModel.php) lines 125–137 validate a future reservation, lines 204–209 and 297–303 use overlap windows, lines 356–366 reject starting outside that window. [Week 4 rules](week-4.md) describe the half-open resource reservation interval; UI labels are Start/End. | Proven reservation end. Not proven pickup time or contractual delivery completion deadline. It could be approved for both purposes, but no current requirement establishes that dual meaning. |
| `assigned_by` = original creator only | [Schema 035](../schema/035_create_deliveries.sql) requires an Area Manager FK; [assignPersonnel](../backend/models/DeliveryModel.php) lines 217–223 preserves it for identical retries and overwrites it with the acting manager on a changed reservation/reassignment/reschedule. | Not immutable creator. It is the latest successful changed-assignment actor under the current model, except creation supplies its initial value. |
| `assigned_by` = current responsible/sole alert manager | Area-scoped reads and mutations use `delivery.area_id`, not `assigned_by`. A peer manager may start/complete/cancel without changing the assignment actor. [assignArea](../backend/models/AreaManagerModel.php) changes only the manager's area (with a fleet-handover guard); a fleet-free manager can move while deliveries retain their old area and `assigned_by`. Schema 030 allows multiple managers in one area. | Not a proven current sole alert owner. Earlier Week 4 prose saying “responsible manager” does not establish handover, peer-action or replacement rules and is insufficient against these runtime cases. |

The new [contract evidence suite](../backend/tests/week6_contract_test.php)
executes real model operations in a new disposable database. **21 checks passed**:
initial actor, peer idempotent retry, changed driver assignment, foreign-area
denial, peer start/completion and separate audit actor, expired-window start
denial, completion after reservation end, rejected failed/return requests,
fleet-free manager area move and retained delivery area/actor, and disabled
mapping capability. Late completion being legal is not itself proof against a
deadline; it demonstrates that completion policy is not established by the
reservation guard. Tests report actual mechanics, not business approval.

### Exact integration contracts required from owners

The API spellings and additional field names below are **review proposals**, not
existing endpoints, migrations or approved lifecycle states. They make the
missing handoff concrete; owners must approve the contract and migration order
before implementation. Existing assignment endpoint/fields are identified
separately. No failure-reason values, eligible rental statuses or recipient
fallbacks have been invented.

**Return producer — Vidmantha; rental identifiers/schema integration — Pasindu.**

- Proposed `POST /customer/rentals/{rental_id}/return-requests`: session-derived
  customer; payload containing the chosen return option, requested pickup window
  and an idempotency key. Owner must specify legal rental states, request timing,
  option changes/cancellation and whether addresses may be edited. Rental/equipment
  ownership, addresses and operational area must be verified on the server.
- Required durable request data: `return_request_id BIGINT UNSIGNED` primary key;
  `rental_id` and authoritative `equipment_id` compatible with the approved parent
  keys; `requested_by` user FK; approved return-option/state values;
  `pickup_address`/`delivery_address` verified snapshots; `area_id` FK;
  requested start/end `DATETIME` with timezone semantics; `created_at`,
  `updated_at`, concurrency version and a unique retry/request identity. Whether
  multiple attempts per rental are allowed must determine the uniqueness rule.
- The creation service must atomically create or expose exactly one delivery for
  each eligible request/attempt and return the persisted request and delivery IDs
  in the existing success envelope. Proposed delivery link:
  `return_request_id` FK with a reviewed unique request/attempt constraint, plus
  an approved leg/type discriminator. A free-text `related_reference` is not a FK.
  Current mandatory `assigned_by` also needs an approved pre-assignment owner or
  reviewed schema adjustment; a system/customer actor cannot be inserted there.
- Dishanthan can then implement `GET /area-manager/deliveries?view=returns` using
  those real links/area ownership. Reuse **existing**
  `POST /area-manager/deliveries/{id}/assign` with
  `delivery_personnel_id`, `vehicle_id`, `scheduled_at`, `scheduled_end_at`,
  `expected_version`; retain existing locks, resource eligibility and audit.
  The producer must define request withdrawal versus assignment races and
  retry behavior so a cancelled request cannot be assigned.
- Return trip/code belongs to Vidmantha; verified returned/inspection lifecycle
  to Rangajeewa. Delivery completion must not silently mean equipment returned,
  code verified, inspection passed or deposit released. Peiris owns financial
  settlement. No changes to those workflows are included here.

**Failure producer — driver-workflow owner Vidmantha and manager/logistics owner
Dishanthan; legal failure policy requires group agreement.** The supplied
allocation does not establish a sole failure-state owner; this is a required
joint handoff, not an inferred authority for another member's schema.

- Decide who may report/confirm failure. If it is the assigned driver, propose
  `POST /delivery-personnel/deliveries/{id}/failure-reports` with
  `expected_version`, `reason_code` (only if an approved vocabulary exists),
  `reason_text` and an idempotency key. Actor comes from session; delivery must
  belong to the driver/current area. If only managers may confirm it, extend the
  **existing** manager status endpoint only after that rule is approved; do not
  register the driver permission speculatively.
- Required durable event data: `failure_event_id BIGINT UNSIGNED` primary key,
  delivery FK, actor user FK, recorded server timestamp, approved reason data,
  source version/attempt identity and unique retry key. Persist immutable history
  and, if the approved design uses a failed status, add that exact approved token
  consistently to deliveries and delivery-actions state columns. A client error,
  cancelled row or fixture `delayed` label is not a failure report.
- Agree legal source/target states, whether reporting itself changes delivery
  state, mandatory reason/limits/privacy, retry versus terminal outcomes,
  reattempt identity, driver/vehicle release/retention, concurrent completion,
  and whether notices remain historical after reassignment. Rangajeewa must
  define effects on return verification; Peiris must approve any financial
  consequences. Neither is assumed from a delivery failure alone.
- Dishanthan will create the manager notification in the actual accepted failure
  transaction through `NotificationService`, using a durable event-derived
  deduplication key. Commit event/state/audit/resource effects/notice atomically;
  rollback on failure. “Immediate” means at that source commit, not dashboard
  polling. Recipient contract below is also required. Tests must cover replay,
  reason validation, unauthorized/foreign driver, rollback and completion races.

**Deadline and recipient policy — Dishanthan's logistics requirements, with the
group/customer/driver owners agreeing the source semantics.**

- Either explicitly approve `scheduled_end_at` as the delivery completion
  deadline in addition to its existing reservation role, or supply a distinct
  authoritative deadline with source/timezone, null/legacy and reschedule rules.
  Do not substitute pickup time or rental end date. Confirm which unfinished
  statuses are eligible and whether deadline changes create a new alert occurrence.
  The implemented grace is 30 minutes and does not resolve these source rules.
- Either explicitly approve latest changed-assignment actor as the sole alert
  recipient, with the documented peer/area-move cases, or define current owner
  persistence (e.g. a reviewed `responsible_manager_id` FK) or an area-recipient
  query policy. Specify multiple managers, no active manager, area/role changes,
  handover, retired/suspended owner, fallback/escalation, duplicate occurrence
  versus new-recipient delivery, and historical visibility. No broadcast,
  automatic handover or fallback was added.
- Once approved, activate only the matching policy, rerun privacy/race tests and
  start the isolated worker. Current demo and worker activation remain disabled;
  test-only explicit mappings remain available to validate the existing worker.

### Audit-turn regression evidence

New contract suite **21**, existing Week 6 API/model/security **216**, Chrome
**30**, grace policy **39**, late database **33**, and process/persisted race
**3 + 3** checks passed. Week 1 fresh/upgrade and **132/39/52/67**
complaint/controller/integration/Apache groups passed; **171 PHP** syntax checks
passed. Week 3 **129**, offline mail **55 + 8**, shared session/dashboard
**12 + 8**, and Week 4 **89/41/14/162/116/63** passed. Current logs are
`tmp/week6-contract-*`; all are ignored and contain synthetic test data.
Week 5's complete runner also passed: **74/120/19/415/30/198** backend groups,
legacy upgrade, notification/sanction/version/actor process races, and
**137/98/113/514/86/66** HTTP/security groups. Week 2 behavior is exercised through
the existing shared CRUD/authentication/area regressions; no separate Week 2
suite is claimed.
The audit reran the existing Week 4 Chrome suite (**47 passed**) and all five
Week 5 Chrome suites (**35 + 24 + 29 + 26 + 39 = 153 passed**) against the new
isolated fixtures. Only the disposable Chrome debug-port string was selected
at runtime; no application/API assertion was replaced or mocked.

Initial Week 4/5 restart was blocked by sandbox process-inspection restrictions;
then PowerShell Stop-Process failed to stop the verified fixture processes. No
unidentified service was stopped. Native process termination after executable,
command-line and fixture-marker checks allowed the successful Week 4 rerun.
Human acceptance and production compatibility remain **NOT RUN**. No original
database, production migration, other branch or protected branch was modified.

## Remaining Week 6 checkpoint — 7 December 2026

This checkpoint supersedes older late-alert statements below. The supported
delivery board, history, filters, database notifications and area controls are
implemented. Full Week 6 remains partial because return intake and failed-state
contracts are absent. Human acceptance remains **NOT RUN**.

Refreshed `origin` before implementation: `origin/dev` remains `3baa197` (PR #24),
already integrated into this branch. Reviewed the latest password-reset, staff,
admin-document and messaging integrations and the delivery/notification schema;
none establishes return-request persistence or a failed-delivery lifecycle.
Preserved and reviewed the existing uncommitted late-alert work. No other branch,
production database, production migration, permission registration or Week 7 work
was changed.

### Approved grace and pending mappings

The late policy defaults to the newly approved **30 minutes**, in Asia/Colombo.
At deadline plus 30 minutes the unfinished record is late (inclusive boundary).
Completed/cancelled/unknown states and missing or corrupt schedules do not alert.
Configuration arithmetic is bounded; an invalid grace setting fails closed.

The grace approval alone does not establish which reservation field represents
the delivery completion deadline or which manager owns its alerts. The prior
uncommitted implementation incorrectly described both mappings as approved and
enabled them by default. That has been corrected. A clarification is pending for
`scheduled_end_at` as completion deadline and `assigned_by` as sole responsible
manager. Until approved, the application leaves late capability disabled and
shows deadline unavailable. Explicit test processes use these mappings to verify
the implementation; that is not evidence of an approved business contract.

After those mappings are approved, server configuration uses
`EQUIPIFY_DELIVERY_DEADLINE_SOURCE=scheduled_end_at` and
`EQUIPIFY_DELIVERY_MANAGER_SOURCE=assigned_by`; the optional
`EQUIPIFY_DELIVERY_GRACE_MINUTES` defaults to 30. These are server settings, never
request parameters. No schema change is needed for this supported mapping.

`DeliveryLateAlertService` scans eligible unfinished records in finite keyset
batches and checks each under area/recipient/delivery locks. It writes through
the real `NotificationService` and existing unique recipient/event index.
Delivery ID plus deadline identifies an occurrence; repeated scans and grace
changes do not duplicate it, while a new deadline is a new occurrence. The
checker validates the current active area and current active responsible manager
and rolls back a failed notification write. It never changes delivery state.
Notification reads/counts/read operations hide old-area or reassigned-manager
late events. Existing complaint/assignment notice behavior is retained.

### Isolated environment and automation

`backend/tests/run_week6.ps1` prepares/reuses the synthetic localhost environment.
No user-created test records are needed. It retains the existing 42 logistics
records across the two areas (plus the assignment changed by API tests), and
adds overdue, within-grace and future-deadline synthetic scenarios automatically
when the explicit mappings are enabled. Reuse preserves accounts and scenarios.
The current review environment keeps those mappings disabled pending approval.

When enabled, the runner starts the owned CLI checker hidden, checking every
30 seconds independently of page traffic. Reuse verifies the checker executable
and command line; changed configuration restarts that owned checker. Replacement
of fixture metadata stops an old watcher. No OS scheduled task or production
worker was installed. Alerts therefore have up to one polling interval of
detection latency. Persistent production worker deployment is outside this
localhost authorization.

The isolated demo tool was exercised separately with explicit test mappings:
first preparation created the three real scheduled synthetic scenarios; reuse
preserved them; first CLI scan created **1** late notice and the second created
**0** with **1 duplicate**. The original demo metadata was restored afterwards.
No return/failure facts were manufactured.

Current localhost links:

- [Login](http://127.0.0.1:18106/frontend/Area%20Manager/Login/index.html)
- [Assignments](http://127.0.0.1:18106/frontend/Area%20Manager/Delivery%20Assignments/index.html)
- [Active board](http://127.0.0.1:18106/frontend/Area%20Manager/Delivery%20Assignments/index.html?view=active)
- [History](http://127.0.0.1:18106/frontend/Area%20Manager/Delivery%20Assignments/index.html?view=history)
- [Notifications](http://127.0.0.1:18106/frontend/Area%20Manager/Notifications/index.html)

Synthetic manager logins: `area_manager@week4.test` (local) and
`manager_foreign@week4.test` (other area). Password: `Week4-Test-Only!42`.
Driver: `delivery_personnel@week4.test`, same password. Test local history,
pagination, live refresh, literal reference search and area switching; return
assignment shows its explicit unavailable state. No late/failed manager alert
is claimed in the current disabled configuration.

### New automated evidence

Counts below are actual reruns for this checkpoint; overlapping suites must not
be added together. Ignored artifacts and logs are under `tmp/week6-current-*`.

| Check | Actual result |
| --- | --- |
| Week 6 model/API/security | **216 passed**, including malformed filters, foreign-area resources, role/account restrictions, assignment replay and stale versions |
| Grace policy | **39 passed**, including before/at/after boundary, date rollover, terminal states, invalid schedules/configuration and disabled mappings |
| Real late-event database tests | **33 passed**, including recipient privacy/reassignment, rollback/retry, rescheduling, unavailable dedup schema, batch starvation and repeated sweeps |
| Separate-process late races | **3 race assertions + 3 persisted assertions passed**; duplicate check and cancellation races |
| Week 6 Chrome | **30 passed**, actual polling/dialog pause, history/filter/pagination, four widths, literal XSS and session/area cleanup |
| Week 4 runner | **89 + 41 + 14 + 162 + 116 + 63 passed**; concurrency includes 22 worker transactions |
| Week 4 Chrome | **47 passed** |
| Five Week 5 Chrome suites | **35 + 24 + 29 + 26 + 39 = 153 passed**; shared disposable Chrome debug port selected at runtime |
| Week 5 runner | **74/120/19/415/30/198** backend groups; **137/98/113/514/86/66** HTTP/security groups and all notification/sanction/version/actor races passed; legacy upgrade passed |
| Week 1 | **37 fresh migrations**, legacy upgrade, **132 complaint / 39 controller / 52 integration / 67 Apache/API/security** passed |
| Week 3 and offline mail | **129 / 55 / 8 passed** |
| Shared session/dashboard | **12 / 8 passed** |
| Syntax | **170 PHP / 115 JavaScript** passed |

Initial attempts are not hidden: the late test safety guard rejected a missing
isolated-port setting, and an old race fixture had no running database. Those
passed after starting the workspace-owned database on 13307 and supplying the
required environment. Headless Chrome crashed under the execution sandbox and
Week 1 Apache rejected DocumentRoot there; both passed when run outside that
sandbox against the same isolated localhost resources. Two optional legacy
checks selected absent databases from stale master-review metadata/defaults;
they were not counted as passes. The current Week 1 runner and Week 4/5/6 security
suites passed against explicitly selected synthetic fixtures instead.
One browser invocation used a nonexistent review-suite filename; the intended
workflow suite was then run and passed its 24 checks. No test assertion was
skipped or converted into a pass. Week 2 behavior is covered through the existing
shared CRUD/authentication/area regressions; no separate Week 2 suite is claimed.

### Remaining blockers

1. Return assignment needs the authoritative durable customer return request,
   unique identity, rental/equipment references, destinations and area ownership.
   No such integrated contract exists in `origin/dev`.
2. Immediate failed alerts need a legal failed state/action, authorized actor,
   reason, retry/terminal policy and resource-release contract. No failed status
   was added or simulated; unsupported transitions remain rejected.
3. Late-alert activation awaits the deadline and responsible-manager mappings
   above. The approved 30-minute policy and independently testable worker are
   implemented, but the current demo does not claim activated late alerts.
4. Production compatibility/deployment and human acceptance were not performed.

Existing Draft PR **#27** remains the only review destination, on
`feature/admin-ui-updates` into `dev`. Historical evidence follows below.
Date: 7 December 2026, Asia/Colombo.

**Partial Week 6 implementation. Human manual testing NOT RUN.** No deployment,
production migration, original database modification, real email/payment, or
Week 7–10 implementation is included.

## Scope and allocation

The task allocation below comes from the user's supplied Week 6 request. The
original 10-Week Completion Plan PDF/page 16 was not supplied, so this is not a
claim of independently verifying that page.

| Member | Supplied responsibility | Integration boundary |
| --- | --- | --- |
| Dishanthan | Area Manager return assignments, live delivery monitoring, late/failed alerts and area history | Implement only supported logistics reads/controls; preserve assignment security |
| Vidmantha | Customer return options/request creation, claim response, driver return trip/code, completed Customer Rental History | Needs durable return request API/schema, equipment/rental references and area ownership |
| Rangajeewa | Return-code verification, returned status, inspection/claims, no-damage closure/deposit release, Renting Party Rental History | Owns those return/inspection/financial lifecycle rules; not reimplemented here |
| Peiris | Damage mediation, deposit capture/settlement, ledger, related notices and rental closure | Financial operations remain outside this implementation |

## Git checkpoint and architecture audit

Started clean on existing `feature/admin-ui-updates` at
`c58c13f52426aa09b8e86c9ebc454ce3652d4105`. Fetched all remote refs; `origin/dev`
remained `3baa19750000f2ad9a9314912dbc5ab70ebc78ec` and was already an ancestor.
The remote Admin branch matched the local branch. No new permanent branch,
history rewrite, wholesale conflict resolution or duplicate PR was created.
Draft PR #27 is the existing review destination.

Audited `DeliveryModel`, `DeliveryController`, `AreaManagerModel`, area/staff and
vehicle models, `NotificationModel`/`NotificationService`, routes, Area Manager
and Delivery Personnel pages, numbered schema and existing extensions. Existing
Week 4 assignment transactions, optimistic versions, area-first lock order,
eligibility, overlap detection, lifecycle/resource release and notifications were
reused rather than duplicated.

`origin/dev` has no operational rental/return-delivery persistence. The Pasindu
feature branch contains proposed `032_create_rentals.sql`/`033_create_rental_status_log.sql`;
Trimasha's feature branch has agreement and lifecycle schema dependent on rentals.
These collide numerically with integrated complaint/action/notification/delivery
migrations. They do not establish an approved return-request-to-delivery contract
or failure/late rules. They were inspected read-only, not blindly merged or run.
No other group member's branch was modified.

## Delivered behavior

The existing Delivery Assignments page now has four views:

- **Assignments:** all supported deliveries in the current assigned active area,
  retaining the existing reserve/reassign/reschedule/cancel/start/complete controls.
- **Live active board:** only `assigned`/`in_transit` rows, refreshed from the real API
  every 30 seconds while visible, with manual refresh. Polls pause during dialogs,
  concurrent requests and keyboard focus inside the delivery list.
- **Delivery history:** only `delivered`/`cancelled` rows, with real audit-derived
  completion timestamps. A legacy delivered row without an action timestamp shows
  unknown completion time; `updated_at` is never presented as completion time.
- **Return assignments:** explicit unavailable state, with no fabricated requests
  or assignment actions. An API request for the unsupported return view returns 409.

All supported views provide literal reference/exact-ID search, status filtering,
inclusive scheduled-date ranges (Sri Lanka time), personnel/vehicle filters, stable
allowlisted sorting, pagination, reset, loading/empty/error states and responsive
layout. Lists show real reference, driver, vehicle, pickup/destination, status,
schedule/end, last update and completion where supported. There is no invented
outbound/return label, equipment FK, GPS coordinate, ETA, failure reason or metric.

The page clears returned records and private filter options after session changes
or hidden-page cleanup. Generation counters reject delayed old-view responses;
poll timers stop on logout/pagehide. Browser back/forward restoration reloads the
private view under the current session. Errors clear private resource options and
replace stale list data with an error state.

## Database/API contract and authorization

No schema changes, new tables, new models/controllers or new routes were added.

Tables reused: `deliveries`, `delivery_actions`, `areas`, `area_managers`, `users`,
`delivery_personnel`, `vehicles`, `notifications`, and the existing notification
event-key extension when exercised by prior workflows. The Week 4 assignment
extension remains separately applied only in isolated fixtures.

`GET /backend/api/area-manager/deliveries` now supports:

| Parameter | Meaning |
| --- | --- |
| `view` | `all`, `active`, `history`; `returns` returns 409 |
| `status` | Existing `pending`, `assigned`, `in_transit`, `delivered`, `cancelled` |
| `q` | At most 100 characters; literal reference substring or exact delivery ID |
| `from`, `to` | Valid YYYY-MM-DD bounds on scheduled start; inclusive dates |
| `personnel_id`, `vehicle_id` | Positive bounded identifiers; always intersect current area |
| `sort` | `created_at`, `scheduled_at`, `updated_at`, `delivery_id`, `status`, `completed_at` |
| `direction` | `asc` or `desc`; ID breaks ordering ties |
| `page`, `per_page` | Existing clamped pagination; maximum 50 rows |
| `type` | Nonempty values return 409 because no authoritative type exists |

Explicit views reject malformed filters with 422. Legacy callers without `view`
retain the Week 3 unknown-status fallback convention. Supplied `area_id` never
controls scope. All reads require an authenticated, active Area Manager with an
active assigned area. Existing Router/current-role checks and area ownership
remain unchanged. Cross-area resource filters return no rows or options from
that area. Existing assignment endpoints retain their independent version,
ownership, eligibility, locking, audit and rollback checks.

The success envelope retains `items`, paging, `assignment_supported`, server time
and timezone, and adds `view`, area-scoped `filter_options` and explicit unavailable
capabilities. Items add real `updated_at` and nullable audited `completed_at`.
SQL values use placeholders; SQL sort identifiers come only from a fixed list.
`LOCATE` treats `%`, `_` and SQL-looking text literally. DOM rendering uses
`textContent`, not HTML interpolation.

## Blocked features and required decisions

| Feature | Why unavailable | Responsible dependency / required contract |
| --- | --- | --- |
| Return request queue/assignment and outbound/return filtering | No supported customer return request, rental/equipment FK or delivery type in integrated schema | Vidmantha's durable request API, unique request identity, rental/equipment IDs, verified pickup/return destination, incident/operational area and creation ownership |
| Return trip/code, verification and returned status | No approved integrated lifecycle | Vidmantha and Rangajeewa contracts; do not derive codes or rental states from logistics completion |
| Late alerts | `scheduled_at`/end are reservation windows, not an approved alert deadline/grace rule | Rule requested from user; needs event identity, reset/escalation policy, recipient ownership and approved worker/trigger |
| Failed alerts/reasons | Neither `deliveries.status` nor `delivery_actions` has a failed state/reason contract | Group-approved legal failure transitions, actor, reason, retry/terminal behavior, resource release and responsible-manager policy |
| Manager event recipients | Multiple managers can share an area; assigned_by alone is not proof of current alert responsibility | Agree current-area recipient/assignee policy, including reassignment and history visibility |
| Financial return closure | Not part of Dishanthan's scope | Rangajeewa/Peiris inspection, deposit, ledger and closure workflows |

No late/failed notices are synthesized on GET/polling, and no browser-local
notification store is introduced. Existing real assignment/lifecycle notices
still use `NotificationService` in their source transaction. Recipient scopes,
unread counts, read operations, links and deduplication behavior are preserved.
There is no new manager alert delivery claim while its source events are absent.

### Schema proposal — not implemented, approval required

If the owners approve the missing contracts, extend existing deliveries rather
than duplicate the table: a reviewed type, an FK to the authoritative return
request/rental table, and a unique request/kind key to prevent repeated creation.
The source table's real PK/type and migration order must be agreed first. Index
area/type/status/schedule for queue reads. Prefer audited completion timestamps
already present in `delivery_actions`; do not backfill them from `updated_at`.

A failed-state extension would need compatible delivery/action ENUM changes,
an explicit failure reason/history policy, legal retry/terminal transitions and
resource release rules. Late detection needs an approved deadline source and
grace rule before adding any worker or timestamp. Event notifications should reuse
the existing unique `(user_id,event_key)` boundary inside the actual source
transaction, with event keys based on durable source ID/version, not poll time.

Before implementation: reconcile the group migration manifest and target ledger,
approve PK/FK/index and state contracts, test fresh/legacy upgrades in isolation,
back up the real target under separate deployment authorization, and define an
additive rollback that preserves request/history/notification rows. No ALTER,
backfill, migration-number reassignment or production SQL is provided/executed here.

## Synthetic demo and manual testing

`backend/tools/prepare_week6_demo.php` uses only loopback port 13307 and a verified
workspace `tmp/` datadir. It creates a separate randomly named synthetic schema;
it never targets `equipify`. Default mode reuses its metadata/database and retains
accounts; `--fresh` explicitly creates a new disposable fixture without dropping
the old one. Existing seven-role master-review accounts/databases are untouched.

Fresh initial records: two areas; local/peer/foreign managers; available, busy,
expired and suspended staff; available/maintenance/retired/orphaned vehicles;
18 pending standalone deliveries, three future assigned, one in transit,
12 completed with genuine synthetic model lifecycle audit, four cancelled and
four foreign-area deliveries. Assignment/lifecycle methods create the real
synthetic driver notices; read/unread flags are prepared. Test-only schedule
adjustments allow immediate lifecycle exercise without waiting a day. These are
standalone logistics fixtures, not successful rental/return intake. No late,
failed, outbound or return business facts are invented.

After backend tests, one pending synthetic delivery is additionally assigned.
The Area Manager's delivery-alert list may be empty because unsupported manager
events were not fabricated. Driver notices are not passed off as manager alerts.

Start/reuse the manual environment:

```powershell
& backend/tests/run_week6.ps1
```

Run a fresh backend/HTTP fixture, leaving its server available:

```powershell
& backend/tests/run_week6.ps1 -Fresh
```

The isolated database on 13307 must already be running. The runner verifies port
18106 and stops only a prior server whose PID, PHP executable and DB marker match
its own metadata; it refuses an unknown occupied service. Mail is disabled.

Local URLs (server readiness is verified by the runner, not assumed):

- Login: `http://127.0.0.1:18106/frontend/Area%20Manager/Login/index.html`
- Assignments: `http://127.0.0.1:18106/frontend/Area%20Manager/Delivery%20Assignments/index.html`
- Active: same page with `?view=active`.
- History: same page with `?view=history`.
- Return unavailable state: same page with `?view=returns`.
- Notifications: `http://127.0.0.1:18106/frontend/Area%20Manager/Notifications/index.html`

Synthetic-only logins: `area_manager@week4.test` and
`manager_foreign@week4.test`, password `Week4-Test-Only!42`, portal Area Manager.
Driver: `delivery_personnel@week4.test`, same password, Delivery Personnel portal.
These are disposable synthetic credentials, never production credentials.

Five-minute checklist (human results remain **NOT RUN**):

1. Log in as the local manager. Confirm real `SYNTHETIC` records, current area,
   reference text, resource names and schedule. Foreign records must be absent.
2. Open Live active board, then manually refresh. Leave it visible for 30 seconds;
   confirm last-refresh time changes. Open a reservation dialog: polling pauses.
   Close/cancel it without saving if no assignment change is intended.
3. Open History, search `SYNTHETIC-HISTORY`, use date/personnel/vehicle filters,
   sort ID ascending and visit the next page. Expect 12 completed records and
   persisted audit completion times. Reset filters and test an empty search.
4. Open Return assignments. Expect unavailable, no assign controls and no fake
   return records. Read the late/failed dependency explanation; no alerts are claimed.
5. Log out, then log in as `manager_foreign@week4.test`. Expect only four foreign
   area records. Use browser back/forward: prior-area rows must not reappear.

## Automated evidence and changed files

Initial new native suite: **216 passed** real model/HTTP/filter/history/area,
active-account, idempotent replay and stale-version checks. Seeder idempotence
verified: reuse preserved the existing synthetic environment.

Baseline/follow-up Week 1–5 results and final browser/syntax/security evidence are
recorded in the final checkpoint below after execution. Counts from combined
harnesses overlap and must not be summed. Initial failures are retained honestly:
legacy invalid-status compatibility was restored; numeric reference search and
literal underscores were corrected in test expectations; session-cleanup testing
now checks the shared guard's actual removal of private markup. No failing
application assertion was skipped or changed into a pass without investigation.

Production files: `backend/controllers/DeliveryController.php`,
`backend/models/DeliveryModel.php`, and Delivery Assignments `index.html`,
`script.js`, `styles.css`. Tools/tests: `prepare_week6_demo.php`, `run_week6.ps1`,
`week6_delivery_test.php`, `week6_browser_test.js`. Documentation: this report and
the integration log. No other member's workflow/source was taken over.

### Final automated checkpoint

| Check | Actual result |
| --- | --- |
| New Week 6 model/HTTP suite | **216 passed**; returns/late/failed blocked explicitly |
| New Week 6 real Chrome | **30 passed**; actual 30-second polling and dialog pause, filters/history, four widths, literal XSS, delayed logout, switch/back navigation |
| Existing Week 4 Chrome assignments | **47 passed** against the updated page; cosmetic font/image CDN requests blocked to prevent `document.fonts.ready` timeout |
| Existing Week 4 runner | **89** backend, **41** vehicle, **14** process concurrency (22 workers), **162** HTTP, **116** vehicle HTTP, **63** fixture safety passed |
| Existing Week 5 runner | **74** base, **120** workflow, legacy upgrade, **19** sanction compatibility, **415** sanction/atomicity, **30** notification migration, **198** event/rollback, process notification/sanction/version/actor races; **137/98/113/514/86/66** HTTP/security groups passed |
| Five existing Week 5 Chrome suites | **35 + 24 + 29 + 26 + 39 = 153 passed** |
| Week 1 | **37** fresh migrations and legacy upgrade; **132** complaint, **39** controller and **52** integration/security checks passed |
| Week 3 / mail | **129** backend, **55** offline mail formatting, **8** disabled-send fallback passed |
| Offline bootstrap | **472 passed**, same **156** routes; no new permission registrations |
| Native security / upload | **29** rate-limit/privacy/mail; **419** combined separate-storage HTTP/upload/evidence checks passed |
| Complete revoked-account route audit | **1469** combined checks; **229** protected route/role pairs denied suspended sessions |
| Shared session/dashboard regression | **12** registration identity and **8** dashboard state/race checks passed |
| Syntax | **162 PHP**, **114 JavaScript** files passed |
| Whitespace | `git diff --check` passed |
| Precommit source security scan | **517** candidate files; no private-key/provider-token patterns, conflict markers or unexpected sensitive paths; existing `.env.example` reviewed as an empty template |
| Human acceptance / production compatibility | **NOT RUN / BLOCKED**; no production access or migrations |

Final Week 6 browser artifacts are ignored local files under
`tmp/week6-browser-1796623488266/`; summary is `tmp/week6-browser-results.json`.
History desktop/mobile screenshots were visually inspected. Screenshot capture
waits for the existing navigation transition after resizing; external cosmetic
CDNs are blocked, so legacy icon-font labels may appear as fallback text.
Artifacts contain synthetic data only and are not committed. Native fixture
metadata is `tmp/week6-fixture.json`, not a production configuration.

An early Week 4 browser attempt timed out waiting for external fonts; the same
workflow passed 47 checks after blocking only those cosmetic CDN assets. This
test-only change does not bypass any API, identity or delivery assertion.
Only synthetic fixture passwords are present in the new tests/documentation.
Ignored database datadirs, sessions, mail, upload contents, generated server
configuration, screenshots and test metadata remain outside the commit.

## Learning notes — English and தமிழ்

The controller validates the session and obtains the manager's assigned area;
it never trusts a request's `area_id`. `DeliveryModel::queryOptions()` validates
filters, and `listing()` adds `d.area_id = ?` before every other condition.
`frontend/.../Delivery Assignments/script.js` asks for JSON, then renders only
those returned rows. A controller handles HTTP; a model handles SQL; the existing
notification service owns durable notices.

தமிழ்: Controller முதலில் login, active account, manager area ஆகியவற்றைச்
சரிபார்க்கிறது. URL-இல் வரும் `area_id`-ஐ நம்பாது. Model SQL மூலம் அந்த area-வின்
deliveries மட்டும் எடுக்கிறது. Frontend கிடைத்த JSON தகவலை மட்டும் காட்டுகிறது.
Customer return request இல்லாமல் return delivery-ஐ உருவாக்குவதில்லை.

Polling is a repeated GET, not GPS tracking. `setInterval(..., 30000)` refreshes
the visible list; `busy` avoids overlap and an open dialog pauses refresh.
`generation` is a view version: an old request cannot paint after filters/logout
change it. `clearInterval` stops timers when the private view ends.

தமிழ்: Polling என்பது 30 விநாடிக்கு ஒரு முறை server-இல் புதிய தகவல் கேட்பது.
இது GPS tracking அல்ல. Dialog திறந்திருக்கும்போது refresh நிற்கும். Logout ஆனபின்
பழைய response வந்தாலும் `generation` check காரணமாக பழைய data காட்டப்படாது.

Assignment transactions retain the existing area-first/resource locks and
`assignment_version`. Two competing writes cannot both overwrite the same
version. The same successful assignment with the current version is a no-op;
the old version returns conflict. Audit and notification failure rolls back the
source mutation. This is concurrency control and idempotency, not guessed
business policy. Existing event keys deduplicate supported workflow notices;
there is no legitimate late/failed event to send yet.

தமிழ்: Transaction என்பது பல database மாற்றங்களை ஒன்றாக commit செய்வது;
ஏதேனும் தவறு வந்தால் rollback ஆகும். Lock மற்றும் version மூலம் ஒரே delivery-ஐ
இருவர் ஒரே நேரத்தில் மாற்றும்போது data இழப்பைத் தடுக்கிறோம். ஒரே assignment-ஐ
மீண்டும் அனுப்பினால் duplicate ஆகக் கூடாது — இதுவே idempotency. Late/failed rule
இல்லாமல் அந்த notification-ஐ உருவாக்க மாட்டோம்.

Filters are combined with AND, so personnel/date/search never bypass area scope.
Pagination limits SQL rows; a stable ID tie-breaker keeps ordering deterministic.
Completion comes from the delivery action history, while `updated_at` only says
when the row last changed. These are different facts and remain separate.

தமிழ்: Search, date, personnel filters அனைத்தும் area restriction-உடன் சேர்கின்றன.
Pagination ஒரு நேரத்தில் தேவையான rows மட்டும் எடுக்கிறது. `completed_at` என்பது
audit-இல் பதிவான completion நேரம்; `updated_at` என்பது கடைசி row மாற்ற நேரம்.
இரண்டையும் ஒரே தகவலாகக் காட்டுவதில்லை.


## Local schema layout refactor - 7 December 2026

The user authorized local-only relocation of the seven existing unnumbered SQL additions into the original schema root. Filenames, SQL bytes, dependency order and pending/isolated approval status are preserved; no migration number is assigned. Existing tests/tools now explicitly load schema/week*.sql. Normal setup still selects only [0-9][0-9][0-9]_*.sql and must never scan all root SQL. See [schema loading rules](../schema/README.md) and [relocation evidence](schema-consolidation-review.md). All previous Week 1-7 approval boundaries, security restrictions, human acceptance NOT RUN, M2 BLOCKED and PR #27 NOT MERGE-READY remain unchanged. This relocation is local and uncommitted; no original database/production work, push, PR update or Week 8 work is authorized.
