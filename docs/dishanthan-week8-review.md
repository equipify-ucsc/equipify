# Dishanthan Week 8 — database-backed dashboards

Review checkpoint: 9 December 2026 (Asia/Colombo). Planned Week 8: 9–15 December.
Developer: S. Dishanthan, Admin Operations and Area Manager, UCSC Group 49.

**REVIEWED AND CONDITIONALLY APPROVED — PARTIALLY COMPLETE.
Supported implementation is approved for the branch-only commit and push; overall Week 8 remains PARTIALLY COMPLETE.
Week 7 remains partially complete. M2 is BLOCKED. PR #27 remains Draft /
NOT MERGE-READY.** Nothing is cut or deferred by unilateral decision.

Work began from clean `feature/admin-ui-updates` at approved `3d65808`.
The user supplied the official Equipify Completion Plan page 18 requirements
on 9 December 2026. Those supplied requirements are the authoritative checklist
for the reconciliation below. The original PDF has not been inspected directly;
that source-inspection limitation does not prevent reconciliation against the
official requirement text supplied by the user.
The user's 9 December conditional acceptance supersedes the earlier local-only
hold and full-completion push condition. The supported implementation may be
committed and pushed only to origin/feature/admin-ui-updates, and existing
PR #27 updated while remaining Draft / NOT MERGE-READY. No merge or Week 9/10 work.

## Source audit and initial status

| Surface / responsibility | Before implementation | Evidence and result |
| --- | --- | --- |
| Admin totals | PARTIAL | `AdminDashboardController::index` already read total users, exact-open complaints and `CredentialDocModel::summary`; no role breakdown or trend data. Existing response keys are retained. |
| Admin dashboard frontend | PARTIAL | `frontend/Admin/Dashboard/index.html` and `script.js` already fetched real totals and the current Admin's notifications. Rental card/activity were explicitly unavailable, not mock production figures. |
| Area Manager dashboard | MISSING analytics | `frontend/Area Manager/Dashboard/index.html` exposed area/navigation and an unavailable activity notice. Its old `script.js` contained toast/stub behavior but was not included by the HTML. It is now connected to the dashboard API. |
| Hardcoded/mock/localStorage audit | COMPLETE within both dashboard pages | No hardcoded business statistic, mock chart series, fixture-backed runtime metric or stored localStorage metric was found in the starting pages. Static blocked notices were retained and made more specific. Shared API localStorage is an identity-change signal only. No other role's dashboard or unrelated mock removal was changed. |
| Identity and area authority | COMPLETE reused | `Router::dispatch`, `Auth::requireRole/requireActiveAccount`, `AreaManagerModel::operationalArea`; `VehicleModel` scopes vehicles through custodian area. No permission widening. |
| Complaints, sanctions, documents | COMPLETE reused contracts | `ComplaintModel`, `ComplaintActionModel`, `UserModel`, `CredentialDocModel::summary`, `DocumentVerificationService::decide`; current status and individual-document records, not invented account-level verification or event histories. |
| Delivery lifecycle/history | COMPLETE reused definitions | `DeliveryModel::listing` defines active as assigned/in_transit; scheduled filters use scheduled_at; `staffActivity` and assignment guards preserve outstanding pending/assigned/in_transit holds. No delivery write changed. |
| Staff and vehicles | PARTIAL supported | `DeliveryPersonnelModel::updateAvailability`, `DeliveryModel::availablePersonnel/availableVehicles/validateVehicle`, `VehicleModel`; driver licence/state and all outstanding holds inform the explicitly conservative free-resource snapshot. Technician scheduling remains blocked. |
| Rental, finance, maintenance contracts | BLOCKED for integration | Read available `origin/dev 4bcc186` schema/032 rentals, schema/033 rental_status_log, schema/030 maintenance_requests and docs/rental-api-contract.md without merging, switching or executing them. This branch has incompatible numbered identities at 029–037, no integrated rental lifecycle, no authoritative finance ledger/commission contract, and no approved maintenance area ownership. DDL presence does not authorize integration. |

Remaining shell placeholders are intentional loading name/area/avatar fallbacks,
not business statistics. The existing Area Manager Complaints sidebar stub and
unsupported maintenance navigation remain outside this dashboard task; no
complaint-area or maintenance permission/workflow is activated. Admin recent
notifications remain the current user's real notices, not platform analytics.
The remote logo/fonts and fixed role labels are preserved design elements.

## Requirement status, implementation and definitions

Shared query implementation: [AnalyticsModel](../backend/models/AnalyticsModel.php).
UI: [Admin dashboard](../frontend/Admin/Dashboard/index.html) and
[Area Manager dashboard](../frontend/Area%20Manager/Dashboard/index.html).
All counts are integers from a consistent, read-only database snapshot.
Generated time is SQL NOW() with the existing +05:30 connection timezone.
Date labels and chart tables explicitly use Asia/Colombo.

| Requirement | Status | Function / database source / exact meaning | Dependency or owner |
| --- | --- | --- | --- |
| Users by role | COMPLETE | `AnalyticsModel::admin`; users grouped by role, every current account status included, seven role keys including real zeros. Total is the sum. No identities/contact details. | Dishanthan |
| Rentals by authoritative status | BLOCKED | API `rentals={available:false,value:null,...}`; no rental query or substitute table. Legacy active_rentals/rental_activity remain null. | Rental owners Pasindu/Vidmantha and shared-schema owners; compatible manifest and lifecycle required |
| Revenue (LKR) | BLOCKED | Explicit unavailable; no equipment-rate/rental-total/deposit arithmetic. | Peiris: authoritative settled finance ledger and revenue definition |
| Commission (LKR) | BLOCKED | Explicit unavailable; no guessed percentage or status. No numerical amount exists to format or precision-test. | Peiris: commission records and recognition/reversal rules |
| Pending document verifications | COMPLETE, document-level | `AnalyticsModel::admin` reuses `CredentialDocModel::summary`; count credential_docs pending rows once each, verified-today and rejected summary retained. Multiple legitimate documents for one owner are multiple documents, not multiple accounts. | Dishanthan; unified account-level aggregation remains BLOCKED pending group-required-document/expiry/rejection policy |
| Open complaints | COMPLETE | `AnalyticsModel::admin`; exact status=open retained. Separate unresolved count=open+under_review+escalated, excluding resolved/dismissed. Missing optional workflow simply has no escalated rows. | Approved complaint workflow; no privacy/audit change |
| Database-backed trends | COMPLETE for supported sources; overall PARTIAL | `AnalyticsModel::admin/dateRange`; daily new users by created_at, complaints by created_at, documents by submitted_at; zero-filled inclusive range, default 30 days, maximum 92. These are surviving stored records by creation/submission date, not immutable historical event snapshots. | Rental/financial series remain blocked on their owners |
| Deliveries today | COMPLETE | `AnalyticsModel::area`; deliveries.area_id equals current authorized area and scheduled_at in [local today 00:00, tomorrow 00:00), across all statuses. NULL schedules excluded; creation date is never substituted. This is scheduled-start-day workload, not actual completion or a promised deadline. | Existing scheduling field and SQL timezone |
| Active deliveries | COMPLETE | `AnalyticsModel::area`; assigned+in_transit in authorized area, all scheduled dates; pending excluded, consistent with `DeliveryModel::listing(view=active)`. | Existing delivery lifecycle |
| Delayed deliveries | BLOCKED | Always unavailable in this dashboard; no scheduled_end_at completion-deadline assumption or assigned_by responsibility inference. Existing 30-minute grace policy unchanged; no checker/return/failure workflow activated. | Group approval of completion-deadline and current recipient mappings; prior handoffs in Week 6 review |
| Staff availability | PARTIAL | `AnalyticsModel::area`; active same-area delivery_personnel joined to actual active driver accounts. Free eligible driver=available, licence valid today, no outstanding pending/assigned/in_transit delivery anywhere, including future/unknown windows. Each driver counted once via NOT EXISTS, not a fan-out join. | Technician scheduling/availability BLOCKED on maintenance owner/group contract |
| Vehicle availability | COMPLETE for conservative free-resource snapshot | `AnalyticsModel::area`; vehicle custodian's current area; free=not retired, status=available, no outstanding delivery hold (including future). Maintenance/retired/orphan in_use/held excluded. Each vehicle once. Not a substitute for window/load-specific assignment eligibility. | Existing custodian/assignment rules unchanged |
| Maintenance queue | BLOCKED | Explicit unavailable; neither fake requests nor an assigned_by-derived queue. | Maintenance workflow owner/group to confirm; relevant DDL came through Trimasha's changes, but runtime ownership/area policy is not inferred from authorship |
| Dashboard UX | COMPLETE supported scope | Page scripts, shared dashboard-analytics.css and dashboard-charts.js; loading/empty/error/unavailable, refresh/retry, responsive cards, accessible SVG plus exact date/count tables, literal text output, role checks, revision/session guards and BFCache reload. | Existing shared design/navigation/auth preserved |
| Official page 18 reconciliation | COMPLETE against user-supplied requirements | Every supplied requirement is mapped below to actual implementation and 9 December test evidence. This is reconciliation, not full implementation or human acceptance. | Original PDF direct inspection remains unavailable |

Snapshot totals do not change when Admin trend dates change. `open_complaints`
retains the existing API definition, avoiding a silent Week 1–7 contract change.
Free-resource counts deliberately exclude every outstanding reservation; for a
particular future delivery use the existing assignment picker and its final
transactional checks. No mutable eligibility/business rule was introduced.

## APIs, authorization and failure behavior

- Existing `GET /backend/api/admin/dashboard` is extended. Authenticated active
  Admin only; users_by_role, supported trends/range and explicit blocked
  capabilities are added while total_users/open_complaints/documents and legacy
  rental keys are retained. Optional from/to must be strings with strict valid
  YYYY-MM-DD dates in 1000–9998, ordered and no longer than 92 inclusive days.
  Missing bounds use the local default endpoints; unsupported keys are rejected.
- New `GET /backend/api/area-manager/dashboard` uses
  `AreaDashboardController::index` and `AnalyticsModel::area`. Active Area
  Manager and active assigned area required; no client area/date override is
  accepted. Current area assignment is reread inside the same snapshot.
- Router/controller authenticate and revalidate active status. The model also
  validates current role/account state inside its read snapshot. Missing session
  gives 401; wrong/revoked role/account 403; missing/inactive area 409; invalid
  filter 422; wrong method 405. Database failures propagate to the existing
  generic JSON 500 boundary, never fake zero values or raw SQL.
- Parameter values use prepared statements. Table/field identifiers in trend
  queries are a closed source-code map, never user input. No personal documents,
  complaint body, emails, payment data or user identifiers are returned.
- Response::ok/error preserve the shared envelope, private no-store behavior
  and identity header. Single repeatable-read, read-only transactions give
  coherent aggregates and authorization. Caller transactions are not committed
  or rolled back by the model; owned snapshots are rolled back on failure.
- No N+1 queries: grouped summaries and three bounded series, at most 276 daily
  points. Existing indexes are used where applicable; user/date aggregate scans
  are not asserted production-scale fast from tiny fixtures. No speculative
  index migration was added. Scale/ledger integration needs separate review.

## Schema compatibility and preserved boundaries

No SQL file, migration runner manifest, schema name/number/history, index,
constraint or production execution policy changed. All 38 numbered SQL files
and seven separate root additions remain unchanged from `3d65808`;
schema/extensions is absent. Week 8 analytics works against numbered-only
schema as well as explicit isolated complaint upgrades.

`week8_fixture.php` creates only disposable synthetic databases after checking
port 13307, non-production environment and a datadir within this workspace tmp.
It reuses the guarded Week 4 fixture. It explicitly selects the previously
approved isolated classification/workflow additions to exercise escalated
complaints; it does not change normal discovery or execute production DDL.
The separate legacy test deliberately installs no optional SQL. No rental,
finance or maintenance records are fabricated.

The existing isolated listener was verified before reuse. No original database
was selected, read as a source, migrated or modified. Nothing was fetched or
merged from dev, and no other member's schema/runtime functionality changed.

## Previous local testing and initial failures (8 December evidence)

Results are separate groups; overlapping counts must not be summed.

| Executed check | Actual result |
| --- | --- |
| Week 8 model tests | 54 passed: real counts, date/midnight/leap/92-day bounds, database timezone/default clock, roles/revocation, cross-area/empty/eligibility, privacy, caller rollback and real DB failure |
| Numbered-only Week 8 compatibility | 4 passed without optional SQL |
| Week 8 HTTP | 168 passed: all seven roles, current area reassignment, inactive/unassigned area, suspended/banned/deactivated cookie rejection, invalid filters/injection, zero/unavailable, generic real DB failure, private no-store, all seven SQL files denied |
| Week 8 frontend state | 31 passed: role/session change, stale and overlapping requests, network/HTTP errors, retry, zeros, literal output, charts and BFCache |
| Real headless Chrome/CDP | 31 passed against persisted local API; live counts, chart/exact tables, date filters, empty trends, offline/retry, delayed logout, cross-area account switching, literal XSS, desktop/tablet/mobile at 1440/768/390/320; no uncaught JS exceptions |
| Week 1 regression | 37 ordered migrations, synthetic fresh/legacy upgrade, 132/39/52 database/controller/integration checks passed; Apache configuration validation still BLOCKED (DocumentRoot must be a directory) |
| Week 3 / areas | 129 Week 3 passed; area persistence/uniqueness/status checks passed; not claimed as standalone Week 2 acceptance |
| Week 4 full supported runner | 89/41/14/162/116/63 backend/vehicle/process/HTTP/isolation checks passed |
| Week 5 full supported runner | 74/120/19/415/30/198 backend groups, legacy workflow upgrade, races 3/4/8/4/16/8/20, HTTP/security 137/98/113/514/86/66 passed |
| Week 6 fresh runner / alert regressions | 216 model/HTTP and 21 contracts passed; grace policy 39 and isolated late-event DB 33 passed. Default late-demo mappings, return and failure integration remain BLOCKED |
| Week 7 fresh supported runner | 33 model, 4 process race, 5 persisted race, 320 HTTP/security passed |
| Messaging | 15 metadata and 15 dedicated synthetic legacy preservation/dedup/concurrency/rollback/partial-upgrade checks passed; original installed schema still unverified |
| Existing Admin dashboard state regression | 8 passed |
| Final schema identity/fresh/upgrade/constraint/HTTP protection | 132 passed; 38 numbered and seven relocated SQL identities preserved |
| Syntax and whitespace | All 183 PHP and 121 JavaScript files passed syntax checks; git diff --check passed |

Ignored logs: tmp/week8-*.log. Browser screenshots include admin/area desktop,
tablet/mobile, charts with exact values and empty-area scenarios under
tmp/week8-browser-1796720758318; representative desktop/mobile/chart renders
were visually inspected. External HTTPS assets were deliberately blocked in
the automated browser: existing remote logo/font/icon appearance is not
certified by those screenshots; local card/chart layout and interactions were
verified. Human browser acceptance remains NOT COMPLETED.

Initial failures were retained, not hidden: the first model assertion expected
five active local drivers, but the seeded roster has four after excluding the
foreign and suspended drivers; the expectation was corrected. The first
headless Chrome launch exited before opening its port; a separately permitted
isolated launch worked. Chrome found real 768px overflow; a scoped min-width /
wrapping fix resolved it and all viewport assertions then passed. Network retry
during identity lookup was also made retryable rather than permanently stopping
the dashboard on a transient connection error. No authorization or application
assertion was removed to turn these into passes.

## Local demo and beginner Tamil testing guide

Start a disposable/verified isolated MariaDB and the demo automatically:

```powershell
backend/tests/run_week8.ps1 -Test
```

The runner refuses an occupied HTTP port; it never stops an unknown service.
If port 13307 is free it initializes a new tmp datadir; otherwise PHP verifies
the existing listener's datadir before creating synthetic data. The review
server stays running on loopback 18108. Use the current ignored
tmp/week8-fixture.json for its exact DB identity and PID. Existing Week 6/7
review metadata and functionality are not used as Week 8 production data.

| Portal / scenario | Local URL or credentials |
| --- | --- |
| Admin login | http://127.0.0.1:18108/frontend/Admin/Login/index.html |
| Admin dashboard | http://127.0.0.1:18108/frontend/Admin/Dashboard/index.html |
| Area Manager login | http://127.0.0.1:18108/frontend/Area%20Manager/Login/index.html |
| Area Manager dashboard | http://127.0.0.1:18108/frontend/Area%20Manager/Dashboard/index.html |
| Admin | admin@week4.test |
| Area A manager | area_manager@week4.test |
| Foreign-area manager | manager_foreign@week4.test |
| Empty-area manager | manager_empty@week8.test |
| Password, synthetic accounts only | Week4-Test-Only!42 |

Expected current demo: 15 users, 2 pending documents, 2 exact-open / 4 unresolved
complaints. Main area: 3 scheduled today, 2 active, 1 free eligible driver,
0 free vehicles. Foreign area: 1 scheduled/active; empty area: zero supported
counts. The HTML-like synthetic area name is intentional XSS test data and
must appear literally. Demo dates are generated from local SQL today; restart
with a fresh fixture on a later day rather than expecting yesterday's counts.

1. Admin login பக்கத்தில் மேலுள்ள சோதனை கணக்கைப் பயன்படுத்தவும். Dashboard-இல்
   users 15, pending documents 2, open complaints 2 என்று உள்ளதா பார்க்கவும்.
2. Trend dates-ஐ மாற்றி Apply dates அழுத்தவும். 2000-01-01 முதல் 2000-01-02 வரை
   தேர்ந்தெடுத்தால் காலியான chart தெரியும்; current total users மாறக்கூடாது.
   Daily values திறந்து சரியான தேதி மற்றும் எண்ணிக்கையைப் பார்க்கவும்.
3. Logout செய்து Area Manager login செய்யவும். Deliveries today 3, active 2,
   free drivers 1, free vehicles 0 என்று வர வேண்டும். 0 என்பது உண்மையான
   எண்ணிக்கை; Unavailable என்பது தரவு/ஒப்புதல் இன்னும் இல்லை என்பதாகும்.
4. Foreign-area மற்றும் empty-area manager கணக்குகளில் தனித்தனியாக login
   செய்யவும். முந்தைய area's எண்ணிக்கைகள் அல்லது தனிப்பட்ட தகவல்கள் தெரியக்கூடாது.
5. Network-ஐ offline செய்து Refresh அழுத்தவும்; பிழை/Retry காணப்பட வேண்டும்.
   Online செய்தபின் Refresh மூலம் சரியான தகவல்கள் திரும்ப வேண்டும்.
6. Mobile அகலத்தில் cards மற்றும் charts படிக்க முடிகிறதா பார்க்கவும்.
   Rental/revenue/commission/maintenance/delay எண்ணிக்கைகளை கற்பனை செய்து
   நிரப்ப வேண்டாம். இந்த மனிதச் சோதனைகள் இன்னும் முடிக்கப்பட்டதாகக் கூறவில்லை.

## Feature-freeze readiness and remaining blockers

Supported dashboard code is ready for review, not an unconditional feature
freeze or deployment. Group/user approval is required to explicitly cut or
defer missing requirements; none has been cut here:

- Finance ledger/revenue/commission and precision/reversal acceptance (Peiris).
- Compatible rental lifecycle/status integration (rental/shared-schema owners).
- Maintenance queue area ownership and technician scheduling (maintenance owner
  and group to confirm); completion-deadline/current-recipient policies.
- Direct inspection of the original plan PDF remains unavailable; reconciliation
  against the supplied page 18 requirements is complete. Human acceptance remains incomplete.
- Unified migration manifest/target ledger/fresh-and-legacy proof resolving
  029–037 collisions; production database compatibility and rollout approval.

All earlier Week 1–7 blockers remain: M2, maintenance ownership/scheduling,
return requests/type/durable rental links, immediate failure sources, late
activation, complaint-area visibility, document account aggregation, reset/
deployment limitations, damage/dispute/event/recipient contracts and financial
workflows. Standalone Week 2 remains unverified. The old Week 5 incomplete-run
record remains historical; later complete runs, including this pass, passed
its final 86/66 groups. Earlier schema review evidence is preserved verbatim.

## Changed files and local checkpoint

Modified: backend/api/index.php; backend/controllers/AdminDashboardController.php;
backend/routes.php; frontend/Admin/Dashboard/index.html and script.js;
frontend/Area Manager/Dashboard/index.html and script.js;
docs/integration-admin-dev.md.

New: backend/controllers/AreaDashboardController.php;
backend/models/AnalyticsModel.php; backend/tests/run_week8.ps1;
week8_fixture.php, week8_model_test.php, week8_http_test.php,
week8_frontend_test.js, week8_browser_test.js; backend/tools/prepare_week8_demo.php;
frontend/shared/dashboard-analytics.css and dashboard-charts.js;
docs/dishanthan-week8-review.md.

No existing tests were weakened or application mutation policies changed.
SQL, authentication core, delivery/vehicle/staff mutation models, finance/rental/
maintenance implementations and other group members' pages are unchanged.
The approved change set contains eight modified tracked files and twelve new
source/test/documentation files. The commit starts from approved `3d65808`.
Temporary databases, logs, screenshots, browser profiles and review tooling stay
under ignored tmp and are excluded from the commit.

## Conditional approval and fresh verification — 9 December 2026

**REVIEWED AND CONDITIONALLY APPROVED — PARTIALLY COMPLETE. M2 BLOCKED.**
The user accepts the independently supported Week 8 scope despite external
dependencies. This does not complete Week 8, waive remaining requirements,
approve production deployment/migrations, or make PR #27 merge-ready.

All 20 files were reviewed. Supported metrics read actual SQL aggregates in
read-only snapshots; the browser renders API results. Synthetic values occur
only in guarded fixtures/tests. Unsupported rental, revenue, commission,
delayed-delivery, technician availability and maintenance metrics stay
Unavailable. Existing schema and mutation/authentication policies are preserved.

Official-plan reconciliation is complete against the page 18 requirements
supplied by the user on 9 December. The original PDF itself remains unavailable
for direct inspection; its layout, exact wording beyond the supplied text and
any surrounding material have not been independently verified. This limitation
is distinct from the now-completed requirement reconciliation below.

Fresh verification uses only loopback 13307, verified workspace-tmp MariaDB
storage and unique synthetic databases. Week 1 clones the fresh Week 3 test
schema as its source, never the original database. Mail sending is disabled.
No original database is selected or changed; no production migration runs.

| Fresh check | Actual result |
| --- | --- |
| Week 8 runner | 54 model, 4 numbered-only compatibility, 168 HTTP/security, 31 frontend state checks passed |
| Real browser | 31 Chromium/Edge CDP checks passed: live API counts, chart values, filters, empty states, offline/retry, role/session/account switching, area isolation, XSS, widths 1440/768/390/320; zero uncaught JS errors |
| Week 1 database/controller | 37 ordered migrations, fresh and synthetic legacy upgrade; 132 complaint, 39 controller, 52 integration/security checks passed |
| Week 3 and areas | 129 checks and area persistence/uniqueness/status checks passed; standalone Week 2 acceptance remains unverified |
| Week 4 complete runner | 89/41/14/162/116/63 backend/vehicle/concurrency/HTTP/isolation checks passed |
| Week 5 complete runner | 74/120/19/415/30/198 backend groups, legacy workflow upgrade, races 3/4/8/4/16/8/20, HTTP/security 137/98/113/514/86/66 passed |
| Week 6 fresh runner | 216 model/HTTP and 21 contract checks passed; default late-demo activation remains BLOCKED as designed |
| Week 7 fresh runner | 33 model, 4 process races, 5 persisted race, 320 HTTP/security checks passed |
| Schema preservation | 104 identity/exclusion/fresh/upgrade/constraint/replay checks passed; 132 including SQL HTTP protection checks passed on the final run |
| Grace/late regression | 39 policy checks passed; 33 real late-event/rollback/privacy/configuration checks passed; failed-state integration remains BLOCKED |
| Existing dashboard regression | 8 state checks passed |
| Syntax and whitespace | All 183 PHP and 121 JavaScript files passed; git diff --check passed |

Initial verification infrastructure failures: the sandbox could not reach
GitHub, but approved network escalation succeeded. FETCH_HEAD has explicit
write-deny ACLs; no ACL or file attributes were changed. Normal approved Git fetch succeeded with the remote still at 3d65808; Git
execution is used, without force-push or manual Git-internal edits. Headless
Edge initially failed its debugging connection in the sandbox; an approved
isolated headless launch succeeded and all 31 application checks then passed.
The late regression deliberately logs a notification persistence failure;
PowerShell treated native stderr as terminating, so the unchanged test was rerun
with PHP error_log directed to an ignored file. No assertion was weakened.

Screenshots: ignored tmp/week8-browser-1796810547682. Representative Admin
mobile and Area Manager desktop renders were inspected. External HTTPS fonts,
icons and logo were blocked by the automated test, so their appearance is not
certified. Human manual acceptance remains NOT COMPLETED. Week 1 Apache
configuration was not rerun; its documented deployment blocker remains open.
Earlier messaging evidence above is historical, not a fresh-run claim.

All external blockers and owner handoffs listed above remain, including finance,
rental integration, maintenance ownership/scheduling, deadline/recipient rules,
direct PDF inspection, human acceptance, schema collisions/target ledger and deployment.
Week 8 remains PARTIALLY COMPLETE; M2 remains BLOCKED; PR #27 must remain
Draft / NOT MERGE-READY. No Week 9 work is authorized.


## Official Week 8 requirement reconciliation — user-supplied page 18

Source: the user's 9 December 2026 message explicitly identifies the following
as Dishanthan's official Equipify Completion Plan page 18 requirements. Each
requirement is retained, including blocked portions. No missing capability is
declared complete merely because its Unavailable state passes a test.

Evidence refers to the fresh isolated verification on 9 December for application
commit `b791b600d8fd7d6cc23d0d91d32228c6a2117c61`: 54 model, 4 numbered-only,
168 HTTP/security, 31 frontend-state and 31 real-browser checks. These groups
overlap and are not summed. Tests below are in backend/tests/week8_model_test.php,
week8_http_test.php, week8_frontend_test.js and week8_browser_test.js. This
follow-up changes documentation only; application, regression and syntax suites
were not rerun because executable code and schema are unchanged. Staged scope,
credential-pattern and Git whitespace checks are performed for this update.

| Official requirement | Actual implementation and status | Fresh evidence and remaining limitation |
| --- | --- | --- |
| Admin: users by role | COMPLETE for current accounts. AnalyticsModel::admin groups users by role, includes inactive accounts and all seven role keys, and the UI renders the API totals. | Model verifies total 15 and all role keys; frontend verifies a real zero; browser verifies seven roles. No personal identities are exposed. |
| Admin: rentals by status | BLOCKED / Unavailable. API rentals has available=false/value=null; legacy rental keys remain null; UI has no invented rental counts. | Model and HTTP assert null/unavailable. These tests verify honest absence, not rental analytics. Compatible approved rental lifecycle/schema integration is still required from rental/shared-schema owners. |
| Admin: revenue and commission | BLOCKED / Unavailable for both metrics. No ledger approximation, deposit arithmetic or guessed commission rate. | Model and HTTP verify both unavailable/null; browser checks the financial Unavailable display. No monetary calculation, precision or reversal acceptance is claimed. Peiris must supply authoritative finance/commission records and recognition rules. |
| Admin: pending verifications | PARTIALLY COMPLETE against the broad requirement; COMPLETE for pending document submissions. CredentialDocModel::summary counts pending credential_docs rows, not distinct accounts. | Model verifies 2 pending documents plus verified/rejected summary; HTTP and browser verify the pending count. Account-level verification remains Unavailable pending required-document, expiry and rejection aggregation policy. The supplied plan text does not resolve that policy. |
| Admin: open complaints | COMPLETE for the retained exact-open definition. SQL groups complaints by status; open_complaints excludes under_review/escalated, while a separate unresolved metric includes them. | Model, HTTP and browser verify 2 open versus 4 unresolved. Existing complaint contracts and privacy are preserved. |
| Admin: trend charts | PARTIALLY COMPLETE overall; COMPLETE for registrations, complaint submissions and document submissions. Daily SQL counts use bounded inclusive dates (default 30, maximum 92), zero filling and Asia/Colombo; accessible SVG and exact-value tables are rendered. | Model covers midnight, leap/date bounds, SQL clock and empty ranges; HTTP covers daily range/real zero; frontend and browser cover chart/table values, filters and empty states. Rental/financial series remain blocked; these are surviving-record submission dates, not immutable historical status snapshots. |
| Area Manager: deliveries today | COMPLETE for the documented scheduled-start-day definition. Current authorized area only; scheduled_at in local [today,tomorrow), all statuses, NULL excluded. | Model verifies 3 today and day boundaries, foreign and empty areas, and SQL clock; HTTP and browser verify 3. Actual completion-day counts are not substituted. |
| Area Manager: active and delayed deliveries | PARTIALLY COMPLETE. Active=assigned+in_transit in the authorized area across all dates; delayed remains Unavailable. | Model, HTTP and browser verify 2 active, foreign-area isolation and real zero; model verifies delayed=null/unavailable. Late-policy regression has 39 policy and 33 isolated event checks, but does not authorize the missing dashboard deadline/current-recipient mappings. Approved 30-minute grace is unchanged. |
| Area Manager: staff and vehicle availability | PARTIALLY COMPLETE overall. Active same-area drivers are free only if available, licence valid today and without any outstanding delivery hold; vehicles use custodian area and exclude retired/maintenance/in-use/held resources. Technician availability remains Unavailable. | Model verifies 4 active drivers, 1 free eligible driver and 0 free vehicles, duplicate/future holds, eligibility and cross-area/empty cases; HTTP/browser verify free counts; model verifies technician unavailable. These are conservative current free-resource snapshots, not window/load-specific assignment guarantees. Technician scheduling/ownership contract is still required. |
| Area Manager: maintenance queue | BLOCKED / Unavailable. No queue ownership inferred from assigned_by or schema authorship. | Model verifies unavailable/null; the UI preserves its explicit blocked notice. No maintenance workload calculation is claimed. Authoritative maintenance workflow and operational area ownership remain required. |

Reconciliation outcome: all ten supplied requirement entries are accounted for;
supported implementation and tested limitations are explicit. **Week 8 remains
REVIEWED AND CONDITIONALLY APPROVED — PARTIALLY COMPLETE. M2 remains BLOCKED.**
The supplied text resolves the missing-requirements-source blocker only. It does
not resolve the unavailable original-PDF inspection, unsupported business
contracts, schema/target-ledger/deployment blockers or human acceptance limits.
Human manual acceptance remains NOT COMPLETED; automated external asset
appearance remains uncertified. PR #27 stays Draft / NOT MERGE-READY.
