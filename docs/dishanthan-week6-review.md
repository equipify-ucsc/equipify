# Dishanthan Week 6 — delivery monitoring and history

Developer: S. Dishanthan (24000485), Group 49, UCSC.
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
