> Final Week 5 checkpoint: Prompt 7 review is documented at the end. Ready only for a partial source checkpoint after explicit commit/push approval; not a complete Week 5 delivery or production deployment. Prompt 5 remains blocked. Prior reports are retained.

> Current checkpoint: Prompt 6 complaint notifications and Admin alerts are documented in the final section. Prompt 5 remains blocked on authoritative complaint-area ownership. All prior work and reports are preserved.

> Current checkpoint: Prompt 5 ownership review and fail-closed safeguards are documented in the final section. Area-scoped manager complaint access remains BLOCKED by the missing authoritative incident relationship. Prompt 2/3/4 work is preserved.

> Current checkpoint: Prompt 4 is implemented in the final section below. Earlier Prompt 2/3 reports, stopping points and fixtures remain as historical evidence.

> Current checkpoint: Prompt 3 is implemented below. The Prompt 2 report is retained as historical evidence; its stopping point and earlier manual fixture are superseded by the Prompt 3 section.

# Week 5 — Prompt 2: complaint severity, priority and security foundation

Implemented on `feature/admin-ui-updates`, starting at `d067699`, on 1 December 2026 (Asia/Colombo). Prompt 2 only. No dismissal, escalation, complaint-linked sanctions, rental/payment/messaging integration or maintenance implementation was added. No merge, pull, reset, commit or push occurred.

## Delivered behavior

The existing `ComplaintModel`, `ComplaintController`, `ComplaintActionModel`, shared complaint frontend and list helper are extended. Search, category/status filtering, sorting, pagination, submission, protected evidence, Admin status changes and sanctions remain in use.

- Severity values: `low`, `medium`, `high`, `critical`, displayed as Low/Medium/High/Critical.
- Priority values: `P1`, `P2`, `P3`, `P4`, displayed as Urgent/High/Normal/Low.
- Each dimension is independently nullable. SQL NULL means **Unclassified**; no automatic mapping between severity and priority is imposed.
- Historical complaints retain all previous fields and start with NULL severity/priority and version 0. Newly submitted complaints also start unclassified. Submitters cannot set classification through complaint creation.
- Active Admin users can classify or explicitly clear either value. Operational users retain access to their own submitted complaints.
- The Admin table and details display classification; filters and sortable headers use the real server-side list. Existing shared responsive layouts are preserved; classification controls wrap and stack on small screens.
- Save feedback, empty/loading/error states and explicit stale-conflict reload are provided. Failed stale forms cannot silently overwrite newer values.

## Database changes and deployment boundary

Pending unnumbered additive file: `schema/extensions/week5_complaint_classification.pending.sql`.

| Table | Additions |
| --- | --- |
| `complaints` | Nullable severity ENUM; nullable priority ENUM; `complaint_version INT UNSIGNED NOT NULL DEFAULT 0`; priority/time/ID and severity/time/ID indexes |
| `complaint_actions` | Nullable `previous_severity`, `new_severity`, `previous_priority`, `new_priority`, using the corresponding ENUMs |

Existing complaint/status/audit fields, foreign keys, role CHECKs and applied numbered migrations are unchanged. No classification or historical status backfill occurs. Severity/priority changes append `severity_changed`/`priority_changed` actions, with session-derived actor, previous/new classification snapshots and current status snapshots. A combined classification change increments the version once and writes one action per changed dimension. Repeating current values with the current version is a no-op. A stale no-op still returns conflict.

**No production migration number is assigned.** Existing local/remote-snapshot conflicts at 029–035 remain unresolved. This file was applied only to newly created isolated test databases. It is outside the numbered migration glob, is a one-time script and is not run by application startup. MySQL/MariaDB DDL commits implicitly; the two ALTER statements are not an atomic deployment transaction.

Before production application, obtain the agreed group migration manifest, dependency order, target-schema review, backup and explicit deployment approval. Do not rerun `031`, rewrite applied migrations, renumber deployed files or execute this pending file on `equipify` during testing. Review existing-data/clean-install paths in the eventual migration ledger.

The application detects classification support without creating schema. Before the extension is installed, the old listing/details/submission/status behavior remains available, classification is unavailable, and classification-specific filtering/sorting returns 409. The UI disables unavailable classification filters/sorts and explains unavailable controls. If complaint version columns exist but the audit extension is incomplete, mutation fails closed with 409 rather than updating without version/audit support. Finish or repair such a reviewed deployment before enabling mutations.

## API contracts

All paths are relative to `/backend/api`; existing success/error envelopes remain unchanged.

### Metadata and reads

`GET /complaints/metadata` adds `severities`, `priorities` and `classification_supported`. Existing categories, statuses, target roles and attachment limit remain.

Complaint list/detail/create/mutation responses add:

```json
{"severity":null,"priority":null,"complaint_version":0,"classification_supported":true}
```

Before schema installation, `complaint_version` is null and `classification_supported` is false. Unclassified values are always JSON null, not a fabricated default.

`GET /complaints` retains `q`, `status`, `category`, `sort`, `direction`, `page`, `per_page` and adds:

- `severity=low|medium|high|critical|unclassified`
- `priority=P1|P2|P3|P4|unclassified`
- Empty/omitted classification filters mean no classification restriction. Invalid strings or array-shaped classification filters return 422.
- `sort=priority&direction=asc` orders P1, P2, P3, P4, then NULL. Descending reverses the classified order and still places NULL last.
- `sort=severity` orders Low through Critical ascending; NULL remains last in either direction.
- Complaint ID in the requested direction breaks ties deterministically before LIMIT/OFFSET. Filtering is applied before pagination. Existing size limits and owner restrictions remain.

Example: `GET /complaints?status=open&category=Other&severity=high&priority=P1&sort=priority&direction=asc&page=1&per_page=10`.

### Classification mutation

`POST /complaints/{id}/classification`, **active Admin only**:

```json
{"severity":"critical","priority":"P1","expected_version":0}
```

Both classification fields must be present; either can be null to explicitly clear it. Values are case-sensitive and strictly validated. Only these three keys are accepted. `expected_version` must be a JSON integer in 0–4294967295. The endpoint returns the persisted complaint and its resulting version.

Responses: 401 missing/invalidated session; 403 wrong role/inactive actor; 404 unknown complaint; 422 invalid/missing fields/version; 409 stale version, pending/incomplete schema or retryable database lock conflict. Unexpected persistence failures retain the existing generic 500 response and roll back the mutation.

### Existing status mutation

`POST /complaints/{id}/status` retains the three existing statuses. **Once versioning is installed**, include the version from the current detail response:

```json
{"status":"under_review","expected_version":1}
```

Status and classification share one version counter, so neither can overwrite a decision based on stale details. Status changes also increment the version once. Before extension installation, the legacy status payload remains supported. Clients must be updated together with the versioned schema; omission on an upgraded database returns 422.

No history-read API or new workflow-notification events were introduced in Prompt 2. Audit persistence is tested directly. Existing notification service/bell and existing sanction endpoints remain intact.

## Security and transaction decisions

Area Manager listing, metadata, detail and attachment access now return **403**, irrespective of current area, registration ownership or district. The model's `canView` also denies Area Manager access. The page shows an explicit unavailable state and does not fetch complaint records. No area ownership is inferred. Existing role identifiers remain in the route/reviewer role catalog so current-account validation still runs before the explicit deny.

Admin retains global complaint access. The five operational roles retain only their own submitted complaints; being the target does not grant access. Attachment authorization is checked before any evidence bytes are streamed. Existing MIME/size validation, randomized upload names, sandbox/nosniff/no-store headers and text-node rendering are retained.

Every status/classification mutation uses this protocol:

1. Begin a transaction or create a savepoint inside the caller's transaction.
2. Lock the actor user row and revalidate current active Admin authority.
3. Lock the complaint row and compare `expected_version` with its current version.
4. Persist actual changes, advance the shared version and append audit records.
5. Commit/release the savepoint, or roll back all mutation/audit/version changes on failure.

Complaint submission also locks/revalidates the active submitter inside its transaction and preserves the existing SQL target recheck. Uploaded evidence is discarded if insertion fails.

Shared complaint lists now enable the existing `sessionScoped` behavior. Detail dialogs/private content and form target choices are cleared on session change, page exit and hiding the tab. Delayed detail/save/target/file-reader callbacks cannot repopulate or save stale private state after invalidation. Conflict recovery requires an explicit reload of current details. These controls do not invent an area-access policy.

## Verification

All database work used the separate MariaDB instance on **127.0.0.1:13307**, verified with `@@port` and a datadir under ignored workspace `tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`. No connection selected the original `equipify` database. The Week 1 source was explicitly an existing isolated Week 3 fixture. No production database migrations ran.

Week 5 reuses the guarded Week 4 fixture factory and therefore intentionally uses `equipify_week4_test_*` database names and `@week4.test` accounts. Week 5 fixture/active metadata is separate from Week 4 metadata. It does not imply that the maintenance module is implemented. Sending is disabled by environment and the isolated HTTP router; test PHP servers additionally disable `mail()`. No real email was sent.

| Check | Result |
| --- | --- |
| Week 5 backend/classification/security | PASS: 70 checks |
| Separate-process classification/classification and classification/status races | PASS: 4 checks; exactly one success and one stale 409 per race |
| Actor revoked while mutation's locking authorization read is pending | PASS: 8 checks, both classification and status denied without mutation |
| Week 5 real HTTP/role/filter/evidence | PASS: 137 checks |
| Live Chrome classification, conflict reload/focus restoration, responsive controls, error/empty/loading and session clearing | PASS: 32 checks at 1440/768/390/320px |
| Existing complaint policy/database and controller | PASS: 132 + 39 |
| Week 1 clean install, upgrade and integration/security | PASS: 34 migrations, schema-only upgrade, 50 checks |
| Existing Week 1 HTTP/API/security | PASS: 66 through isolated PHP router |
| Complaint session/account enforcement | PASS: 663 assertions, 102 suspended/banned requests denied |
| Combined complaint/sanction/session/database verification | PASS: 780 total, includes preceding 663; do not add twice |
| Existing shared notification frontend/session | PASS: 63 |
| Week 3 backend and HTTP notification/delivery regression | PASS: 129 + 88 |
| Week 4 delivery and vehicle backend/lifecycle | PASS: 89 + 41 |
| Week 4 actual resource concurrency | PASS: 14 checks, 22 worker transactions |
| Week 4 delivery and vehicle HTTP/security | PASS: 162 + 116 |
| PHP/JavaScript syntax and Git whitespace | PASS: all 106 PHP and 68 JavaScript files; `git diff --check` |

The complaint-security count is one lower than the prior 664 because Area Manager evidence access is now denied, so its former successful-evidence-byte assertion is inapplicable. Its list/detail/attachment access assertions now explicitly expect 403; owner/Admin evidence-byte checks remain. Existing tests were updated only for this authorized security change.

Backend coverage includes all classification values, invalid values and database constraints, independent unclassification, preserved historical fields, combined filters, deterministic order/pagination, no-op/stale behavior, actor role/status revalidation, shared status versions, incomplete migration, nested transactions and rollback when the **second** audit insert fails after the first succeeded.

The first Chrome startup refused the DevTools connection; a disposable headless profile with `--no-sandbox --disable-gpu` worked. The first browser attempt then exposed a test polling assumption during the loading state; its null-safe wait was corrected. Actor-wait harness attempts initially assumed Windows pipes supported nonblocking reads and then assumed MariaDB published a row wait immediately; the final test observes the pending actor locking statement before committing revocation. These were corrected test-harness failures, not waived application assertions. Passing runs are recorded separately. External font/icon fetching was unavailable in screenshots; local controls/layout were inspected.

Delivery HTTP assertions ran unchanged via ignored temporary copies adjusting only the server port to 18088, fixture metadata path and include base path. Other HTTP tests used isolated PHP routing; their printed Apache labels do not establish native Apache configuration verification. Native Apache, real SMTP and missing messaging integration are not claimed as passes.

Evidence remains ignored under `tmp/week5-prompt2-*`, `tmp/week5-browser-*` and `tmp/week5-active.json`. Test data/uploads, logs, profiles and sessions must not be staged.

### Repeat safely

Start/verify the separate 13307 instance using the existing Week 3 isolated bootstrap documentation. Never substitute normal XAMPP/3306. From this workspace:

```powershell
& backend/tests/run_week5.ps1 -XamppRoot C:/xampp1 -KeepServer
```

The runner refuses an occupied 18087, creates a new synthetic database, tests the pending migration, runs backend/concurrency/actor/HTTP suites and optionally retains its own loopback server. It does not start/stop normal XAMPP services. If replacing a retained test server, verify its metadata, process and matching response marker before stopping only that owned process. Without `-KeepServer`, the runner stops its server.

For browser automation, start a disposable Chrome profile under ignored `tmp` on debugging port 19225 (never attach to a personal profile), then run `node backend/tests/week5_frontend_test.js`. The browser suite consumes synthetic records; run it after backend/HTTP verification.

## Manual browser instructions

Use **http://127.0.0.1:18087**. First verify `X-Equipify-Test-Database` on `/frontend/shared/api.js` equals the database in `tmp/week5-active.json`; the matching database is on 13307. Metadata is authoritative after a rerun. Do not use normal localhost or the old Week 4 server URL for Week 5 acceptance.

Final retained fixture for this pass: `equipify_week4_test_20261201_042904_531ea4bf`. The complete fresh runner passed 70 backend, 4 race, 8 actor-revocation and 137 HTTP checks; see `tmp/week5-prompt2-final-run.log`. The final browser pass is `tmp/week5-prompt2-browser-final-focus.log`; its screenshots are under `tmp/week5-browser-1796099367477`. Conflict reload preserves the originating row's focus target when the dialog closes.

All synthetic accounts below use **`Week4-Test-Only!42`**. These are test-fixture credentials; do not create them in the original database. Use separate browser profiles for roles because localhost session cookies are shared across ports.

| Role | Login URL | Account |
| --- | --- | --- |
| Admin | `/frontend/Admin/Login/index.html` | `admin@week4.test` |
| Second Admin | Same Admin login | `admin_peer@week4.test` |
| Customer/submitter | `/frontend/Customer/Login%20%26%20Register%20Page/login.html` | `customer@week4.test` |
| Area Manager | `/frontend/Area%20Manager/Login/index.html` | `area_manager@week4.test` |
| Foreign-area manager | Same manager login | `manager_foreign@week4.test` |
| Unrelated operational user | `/frontend/Delivery%20Personnel/Login/index.html` | `delivery_personnel@week4.test` |

1. As Admin open `/frontend/Admin/Complaints%20%26%20Users/index.html`. Confirm historical/unclassified values are labeled accurately. Existing fixtures may already be classified by automated tests.
2. Open View Details, select severity and priority independently, save and reload. Verify persistence and success feedback. Clear one/both with Unclassified and verify persistence.
3. Combine severity/priority with category/status/search. Sort priority ascending: P1 precedes P4 and unclassified is last. Check pagination and empty results. Test offline/recovery states.
4. Open the same detail in two Admin tabs/profiles. Save one, then save the stale form: expect 409 feedback and Reload details. Reload/review values before saving again. Repeat classification versus an existing status action.
5. Check the dialog at desktop and 390/320px. Scroll to reach classification/status controls, use keyboard navigation and Escape, and verify focus returns. Hide the tab or change sessions and verify private complaint details clear.
6. As customer, open `/frontend/Customer/Complaints/index.html`. Only submitted complaints should appear; no classification controls should exist. Own evidence downloads succeed; another user's detail/evidence returns 404. Submit a synthetic complaint to verify it starts unclassified.
7. As either manager open `/frontend/Area%20Manager/Complaints/index.html`. Expect the explicit unavailable state and no records. Direct list/detail/attachment requests must return 403 even for a guessed valid ID.
8. Classification audit rows can be inspected only in the named isolated database. Check actor and previous/new severity/priority values. There is no new audit timeline UI in Prompt 2.

## Unresolved dependencies and stopping point

Changed application files: `backend/controllers/ComplaintController.php`, `backend/models/ComplaintModel.php`, `backend/models/ComplaintActionModel.php`, `backend/routes.php`, `frontend/Admin/Complaints & Users/index.html`, `frontend/shared/complaints.js`, `frontend/shared/complaints.css`.

Existing regression updates: `backend/tests/complaints_test.php`, `complaints_controller_test.php`, `complaints_security_test.php`. New verification files: `backend/tests/run_week5.ps1`, `week5_test.php`, `week5_http_test.php`, `week5_worker.php`, `week5_concurrency_test.js`, `week5_actor_transaction_test.php`, `week5_frontend_test.js`. New schema/documentation files are the pending extension and this document. Existing numbered migrations, notification/delivery/sanction implementation, configuration/credentials and `docs/week-4.md` are unchanged.

- Group migration manifest and production rollout approval remain required.
- Authoritative complaint-area ownership/backfill/cross-area policy is absent; Area Manager complaint access stays closed.
- Rental/payment relationships, refund/action contracts and messaging migrations remain teammate dependencies. No substitutes were created.
- Week 4 maintenance request schema/API, request-area relationship, scheduling/reservation rules, concurrency/notification contracts and migration conflicts remain documented in `docs/week-4.md`, unchanged.
- Dismissal, escalation, resolution details, complaint-linked sanctions and complaint workflow notifications remain outside Prompt 2.

Prompt 2 is ready for review after the recorded checks. This is not approval to deploy the pending migration or proof of a completed Week 5 workflow. Stop here and obtain user approval before Prompt 3.


# Week 5 Prompt 3: advanced complaint workflow and audit history

Implemented on `feature/admin-ui-updates` on 1 December 2026 (Asia/Colombo), preserving the uncommitted Prompt 2 work. Prompt 4 has not started. No commit, merge, pull, reset or push was performed.

## Implementation and compatibility

The existing complaint model/controller/routes and shared frontend now support reviewed resolution, dismissal and escalation. No second workflow engine was introduced. The unused raw `ComplaintModel::updateStatus` writer was removed so there is no unaudited status helper. Classification retains independent nullable severity/priority, filtering, sorting, pagination and its existing no-op semantics.

| Previous status | Permitted next statuses |
| --- | --- |
| Open (`open`) | Under Review (`under_review`) |
| Under Review (`under_review`) | Resolved, Dismissed, Escalated |
| Escalated (`escalated`) | Under Review, Resolved, Dismissed |
| Resolved (`resolved`) | None |
| Dismissed (`dismissed`) | None |

All other transitions, including a same-status submission with the current version, return 422. A repeated request with its original version returns 409 before transition validation and creates no additional audit record. There is no reopening policy. Direct Open -> Resolved updates and the old ability to reopen a resolved complaint are intentionally removed.

**Client/deployment contract change:** every status mutation now requires an integer `expected_version`; resolution also requires a public explanation. Existing `/status` remains an alias for the same controlled workflow, accepting `status`, `reason` and `expected_version`. Both pending extensions must be installed before status mutations can proceed. Before workflow installation or during an incomplete workflow installation, they fail closed with 409; the UI explains that workflow is unavailable and hides workflow buttons. Read/submission and compatible classification remain available. The previous Prompt 2 promise of legacy, unversioned status writes is superseded. Update clients and reviewed schema together; do not deploy only frontend or only database changes.

The Admin detail dialog shows only permitted actions. Resolve, Dismiss and Escalate open an inline decision form with a reason/outcome textarea, explicit confirmation checkbox, Confirm and Cancel buttons. Resolution is clearly labeled complainant-visible; dismissal and escalation reasons are labeled Admin-only. Blank input, overlong input and missing confirmation are blocked. Backend validation remains authoritative. Cancel reloads details without mutating the complaint. Admin status filters now include Escalated and Dismissed, using the existing server-filtered, sorted, paginated list; escalation remains in this Admin queue.

The details show a chronological action timeline, including existing status/severity/priority events. It has loading, empty, error and retry states. Reasons and outcomes use text nodes, including HTML-looking text. Existing save progress, success feedback, explicit 409 reload/review, focus return, Escape/Tab handling, responsive layout, classification controls and session-scoped clearing remain in use. New reason controls receive focus; disabled controls are excluded from the modal keyboard loop. Hiding/leaving the page, closing a dialog or changing session invalidates pending detail/history/save callbacks and clears private details.

## Database extension and dependency order

New one-time, additive unnumbered file: `schema/extensions/week5_complaint_workflow.pending.sql`.

1. Agreed base schema including existing `031_create_complaints.sql` and `032_create_complaint_actions.sql`.
2. `week5_complaint_classification.pending.sql` from Prompt 2.
3. `week5_complaint_workflow.pending.sql` from Prompt 3.

| Table | Changes |
| --- | --- |
| `complaints` | Status ENUM extends to all five statuses; nullable `resolution_outcome`, `resolved_by`, `resolved_at`, `dismissal_reason`, `dismissed_by`, `dismissed_at`, `escalation_reason`, `escalated_by`, `escalated_at` |
| `complaint_actions` | Both previous/new status ENUMs extend consistently; nullable `workflow_reason` |

Actor metadata stores the authenticated user's numeric ID. Decision timestamps use database `CURRENT_TIMESTAMP`, never client input. Existing rows retain their original values, classifications, versions, evidence references and action history. Unknown historical decision metadata stays NULL; no invented resolution/backfill occurs. A subsequent escalation updates its latest metadata while every decision reason remains in the append-only action history. Status indexes already present support the queue; no assignment, sanction, refund or rental update accompanies escalation.

No numbered migration was rewritten. Conflicts at 029-035 and production rollout approval remain unresolved. These pending files are outside the numbered migration glob, not startup migrations and not idempotent rerun scripts. MySQL DDL implicitly commits; partial deployment fails closed for workflow. Test both files together in manifest order, back up and review the eventual target schema before any separately authorized deployment. **Neither extension was applied to the original `equipify` database.**

## API contracts

Paths are relative to `/backend/api`. Existing response envelopes remain `{success:true,data:...}` and `{success:false,error:"...",fields:{...}}` (fields optional). Metadata and complaint responses add `workflow_supported`.

| Endpoint | Authorization and body |
| --- | --- |
| `POST /complaints/{id}/status` | Active Admin; `status`, integer `expected_version`, optional text `reason`; decisions require nonblank reason |
| `POST /complaints/{id}/resolve` | Active Admin; `reason` (public resolution explanation), integer `expected_version` |
| `POST /complaints/{id}/dismiss` | Active Admin; private `reason`, integer `expected_version` |
| `POST /complaints/{id}/escalate` | Active Admin; private `reason`, integer `expected_version` |
| `GET /complaints/{id}/history` | Active Admin only; chronological array ordered by `created_at`, then `action_id` |
| `GET /complaints?status=escalated` | Existing reader/owner policy, server filters, sorting and pagination |

Example review followed by resolution (use the current returned version, not a hardcoded number):

```http
POST /backend/api/complaints/123/status
Content-Type: application/json

{"status":"under_review","expected_version":0}
```

```http
POST /backend/api/complaints/123/resolve
Content-Type: application/json

{"reason":"We reviewed the evidence and corrected the reported issue.","expected_version":1}
```

Dismiss/escalate use the same decision body at `/dismiss` or `/escalate`. Only the listed payload keys are accepted. Reasons must be strings, at most 2000 characters; decision reasons must contain non-whitespace text. Optional review reasons obey the same length limit. `expected_version` is an integer in 0-4294967295, not a numeric string. Actor IDs and timestamps cannot be supplied. Status alias cannot bypass reason, transition, authorization or version checks.

Responses: 200 persisted complaint; 401 missing/invalidated session; 403 unauthorized role/inactive actor; 404 absent or inaccessible complaint; 422 invalid payload/reason/version/transition; 409 stale version, missing/incomplete workflow schema or retryable lock conflict; generic 500 on unexpected persistence failure, with rollback. Existing classification and evidence contracts remain.

## Security, atomicity and history visibility

Each workflow uses the existing transaction/savepoint protocol: lock actor row and revalidate active Admin; lock complaint row; compare the shared expected version; enforce transition; update status, outcome/reason, actor and server timestamp; increment version once; append the audit action; commit together. Audit failure rolls back status, metadata and version. Nested callers retain their transaction. Concurrent Admin decisions serialize at the complaint row; only one succeeds from the same expected version. Actor revocation pending ahead of the locking authorization read denies the mutation. No notifications or alerts are emitted here.

Actions preserve complaint ID, actor ID, `status_changed` action type, previous/new statuses, classification snapshots, reason/outcome and server timestamp. Existing severity/priority history is preserved and rendered. History returns full complaint action rows only to active Admins, with numeric actor IDs rather than user profiles. Complainants receive their own complaint status plus public `resolution_outcome` and `resolved_at`; private dismissal/escalation reasons/actors/timestamps and resolution actor are removed from list/detail/create/mutation presentations for operational readers. Full history is denied even to the owner; unrelated owners receive 404. This conservative separation also protects historical private action descriptions. Area Managers remain denied at list, metadata, detail, evidence and history; no district/registration-based ownership is inferred.

Evidence stays protected by the existing owner/Admin checks and file-streaming safeguards. Complaints/evidence are not deleted on dismissal. Existing sanction endpoints remain independent; no complaint-linked sanctions were added. Account/rental/payment state is not changed by complaint decisions.

## Automated verification

All database suites used the documented separate MariaDB instance at **127.0.0.1:13307**, with verified datadir under `tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`. It was stopped initially and was restarted using this isolated data directory; normal XAMPP/3306 was untouched. All created databases were synthetic. Mail sending was disabled in environments and routers, with PHP test servers also disabling `mail()`.

| Check | Observed result |
| --- | --- |
| Week 5 foundation/classification + partial/fresh workflow migration | PASS, 74 checks |
| Prompt 3 workflow model | PASS, 120 checks: all 25 status pairs, all seven allowed transitions, persistence, required reasons, optional reason length, unauthorized/inactive actors, stale/duplicate decisions, audit-failure and nested rollback, escalation queue order/pagination |
| Historical synthetic upgrade | PASS, every original complaint/action field and row preserved, including prior status and classification audit; upgraded escalation succeeds |
| Separate-process complaint races | PASS, 8 checks: classification/classification, classification/status, resolution/dismissal, resolution/escalation |
| Concurrent actor revocation | PASS, 20 checks covering classification, review, resolution, dismissal and escalation |
| Existing Week 5 HTTP/security/filter/evidence | PASS, 137 checks |
| Prompt 3 HTTP/workflow/history/privacy | PASS, 98 checks, including owner-list privacy |
| Existing classification real Chrome | PASS, 32 checks, 1440/768/390/320px, stale reload/focus/session and loading/error/empty behavior |
| Prompt 3 real Chrome | PASS, 24 checks: review/escalate/resolve/dismiss/cancel/confirmation/history/public outcome, terminal controls, text rendering, focus, mobile scroll reachability and session clearing |
| Existing complaint policy/database and controller | PASS, 132 + 39 |
| Week 1 fresh/upgrade/integration | PASS, 34 numbered migrations and schema-only upgrade, 52 checks; uses an isolated Week 3 source, never original equipify |
| Week 1 HTTP/API | PASS, 67 checks |
| Complaint session enforcement | PASS, 663 assertions, 102 suspended/banned HTTP requests denied |
| Combined sanction/session/database suite | PASS, 780 total (includes its own 663 complaint-session assertions; do not double-count) |
| Shared notification frontend/session | PASS, 63 |
| Week 3 backend + HTTP notifications/delivery | PASS, 129 + 88 |
| Week 4 delivery and vehicle backend | PASS, 89 + 41 |
| Week 4 resource concurrency | PASS, 14 checks, 22 worker transactions |
| Week 4 delivery + vehicle HTTP/security | PASS, 162 + 116 |
| Syntax / whitespace | PASS, 109 PHP + 69 JavaScript files, `git diff --check`; changed application files rechecked after final edits |

Week 1 fixtures now explicitly apply the two pending extensions only to their newly created isolated database before invoking the upgraded workflow. The regression assertions now expect version validation, stale duplicate rejection and terminal resolved complaints; transaction and audit assertions remain. Its HTTP tests now review before resolving and supply versions/reason. Complaint-security active-Admin status requests now supply their current version. These are documented workflow contract updates, not suppressed failures.

Observed setup/harness failures were corrected: isolated DB was initially unavailable; a stale Week 3 source name was absent on this isolated instance (a newly generated Week 3 fixture was used); Chrome needed startup time before CDP attached; a browser helper initially waited for Admin controls in the customer view; the escalation test originally counted unrelated synthetic records and now uses a unique queue label. The security regression initially used an unversioned active-Admin payload and was updated to the new contract. No application assertions were waived. A denied process-inspection query was replaced by checking the known owned server PID/executable and matching response marker before replacing only that test server.

HTTP regressions ran through the isolated PHP router, not native Apache; older printed Apache labels do not establish native Apache verification. Delivery HTTP suites used ignored copies changing only port, metadata path and include base. External font/icon assets were unavailable; local workflow controls and layouts were exercised and screenshots visually inspected. Native Apache/SMTP, human screen-reader review and personal-browser manual acceptance are unverified; no real SMTP was attempted.

Evidence: `tmp/week5-prompt3-workflow-final.log`, `week5-prompt3-workflow-http-final.log` (latest 120/98-check targeted runs), `tmp/week5-prompt3-final-run.log` (complete runner before those final validation additions), `week5-prompt3-week1.log`, `week5-prompt3-week3.log`, `week5-prompt3-http-regression.log`, `week5-prompt3-sanctions.log`, `week5-prompt3-browser-classification.log`, `week5-prompt3-browser-workflow.log`, and screenshot folders referenced by browser logs. Fixtures, sessions, uploads, browser profiles and logs remain ignored and must not be staged.

## Manual testing server and synthetic accounts

Verified retained URL: **http://127.0.0.1:18087**. The `X-Equipify-Test-Database` response header on `/frontend/shared/api.js` was checked against `tmp/week5-active.json` and SQL `DATABASE(), @@port, @@datadir` before writing these instructions. Current database: **`equipify_week4_test_20261201_074615_54a62f96`**, port **13307**. The retained PHP PID is recorded in metadata. Metadata/marker after a rerun supersede this fixture name. Never substitute normal localhost/3306 or the original `equipify` database.

All following synthetic accounts use **`Week4-Test-Only!42`**. Use separate browser profiles for simultaneous roles/Admins; localhost cookies are shared across ports.

| Role | URL | Login |
| --- | --- | --- |
| Admin | http://127.0.0.1:18087/frontend/Admin/Login/index.html | `admin@week4.test` |
| Second Admin | Same Admin login | `admin_peer@week4.test` |
| Customer | http://127.0.0.1:18087/frontend/Customer/Login%20%26%20Register%20Page/login.html | `customer@week4.test` |
| Area Manager | http://127.0.0.1:18087/frontend/Area%20Manager/Login/index.html | `area_manager@week4.test` |
| Foreign Area Manager | Same manager login | `manager_foreign@week4.test` |
| Unrelated operational user | http://127.0.0.1:18087/frontend/Delivery%20Personnel/Login/index.html | `delivery_personnel@week4.test` |

1. As customer open `/frontend/Customer/Complaints/index.html` and submit a synthetic complaint against an eligible synthetic user, optionally with synthetic PNG/PDF evidence. It starts Open and unclassified. Existing automated fixtures are intentionally in mixed/terminal states.
2. As Admin open `/frontend/Admin/Complaints%20%26%20Users/index.html`, find that complaint and open details. Open offers only Mark Under Review. Review it, reopen and choose Escalate. Try blank reason/missing confirmation; then enter an Admin-only reason, confirm, and verify Escalated status, timestamp/actor metadata and chronological action history.
3. Filter status to Escalated. Combine search/category/severity/priority, sort and paginate. This is the Admin escalation queue; no supervisor or unrelated user receives assignment. Verify independent classification still persists and its history appears.
4. Resolve an Under Review/Escalated complaint with a public explanation. As customer verify the outcome/date and status are visible while escalation reason, Admin actor and full history are absent. HTML-looking text must display literally. Own evidence still opens; unrelated detail/evidence returns 404.
5. On a separate review complaint choose Dismiss, cancel first (no change), then supply reason and confirmation. Verify dismissal persists, complaint/evidence remain, private reason is Admin-only, and resolved/dismissed complaints offer no workflow actions. Direct attempts to reopen must return 422 with current version.
6. With two Admin profiles open the same current complaint. Mutate in one, then save a decision/classification in the other. Expect 409; use Reload details, inspect current values and retry only an allowed action. Repeat resolution versus dismissal/escalation. Reposting an old payload cannot create another audit event.
7. At 1440/768/390/320px inspect timeline/forms and scroll to confirmation. Navigate by keyboard, verify reason focus, required checkbox, Tab loop, Escape and return focus. Simulate offline errors, history retry and empty list. Change session or hide tab while history/save is pending; stale private details must not repopulate.
8. As owner directly request `/backend/api/complaints/{id}/history`: expect 403. As unrelated operational user expect 404. As either Area Manager, page remains unavailable and direct list/detail/evidence/history calls return 403. Inactive actors cannot mutate. Use only synthetic accounts for revocation experiments.

Repeat with `backend/tests/run_week5.ps1 -XamppRoot C:/xampp1 -KeepServer` after verifying isolated 13307 availability and freeing only the previously owned test server. The runner refuses an occupied 18087 and does not stop existing services. It now includes Prompt 3 workflow, migration-upgrade, decision-race, actor and HTTP suites. Start a disposable Chrome profile on debugging port 19225 and run `node backend/tests/week5_frontend_test.js` followed by `node backend/tests/week5_workflow_frontend_test.js`. Browser tests consume synthetic records; do not expect pristine fixture state afterward.

## Changed-file inventory and remaining dependencies

Prompt 3 extends these existing Prompt 2 application files: `backend/models/ComplaintModel.php`, `backend/models/ComplaintActionModel.php`, `backend/controllers/ComplaintController.php`, `backend/routes.php`, `frontend/shared/complaints.js`, `frontend/shared/complaints.css`.

Prompt 3 extends Prompt 2 verification files: `backend/tests/week5_test.php`, `week5_worker.php`, `week5_concurrency_test.js`, `week5_actor_transaction_test.php`, `week5_http_test.php`, `run_week5.ps1`; and existing `backend/tests/week1_test.php`, `week1_http_test.php`, `complaints_security_test.php` for the new workflow contract.

New Prompt 3 files: `schema/extensions/week5_complaint_workflow.pending.sql`, `backend/tests/week5_workflow_test.php`, `week5_workflow_migration_test.php`, `week5_workflow_http_test.php`, `week5_workflow_frontend_test.js`. This document is updated. All other previously uncommitted Prompt 2 files listed in its original inventory remain preserved, including the Admin page, pending classification migration and frontend/classification/security tests.

- Group migration manifest, 029-035 conflicts and production deployment approval remain unresolved.
- Authoritative complaint-area ownership/backfill/cross-area access policy is still absent; Area Manager access stays closed.
- Formal escalation destination is not agreed; escalations remain in the authorized Admin queue.
- Reopening policy is not approved; Resolved/Dismissed remain terminal.
- Week 4 maintenance schema/API/area/scheduling/concurrency/notification blockers remain in `docs/week-4.md`, unchanged.
- Teammate rental/payment/refund/messaging contracts remain dependencies; no replacement contracts were invented.
- Complaint-linked sanctions remain deferred. Automatic complaint notifications and Admin alerts remain deferred to Prompt 6.

Prompt 3 is the stopping point. Await user approval before starting Prompt 4; pending migration deployment is a separate approval.


# Week 5 Prompt 4: complaint-linked account sanctions and immutable sanction history

Implemented on `feature/admin-ui-updates`, checkpoint `d067699`, on 1 December 2026 (Asia/Colombo). All existing uncommitted Prompt 2/3 changes and documentation are preserved. Prompt 5 has not started. No merge, pull, reset, commit or push occurred.

## Policy and implementation

Complaint-linked suspension and ban are permitted only on **Under Review** or **Escalated** complaints. Open complaints must first enter review. Resolved/Dismissed remain terminal and cannot be used to initiate linked sanctions. A sanction leaves complaint status unchanged; each actual linked account change increments the existing shared complaint version once. Classification, resolution, dismissal, escalation, evidence, filters and pagination remain independent.

The existing `UserModel::sanction` is extended, rather than replaced with a second sanction engine. Existing standalone `/admin/users/{id}/suspend` and `/ban` use this same implementation. Linked requests derive the target ID from the complaint, never a body parameter. Both flows lock and revalidate actor/target, enforce eligible operational roles, preserve existing user metadata and append sanction history within one transaction/savepoint. Self-sanctioning and current Admin/Area Manager targets are denied. A banned account cannot become suspended. No automatic expiry, restoration, unban, complaint closure, rental/payment/refund or notification action is introduced.

Repeated sanctions preserve existing behavior: if the account already has the requested status, return current user/complaint without rewriting its reason, actor or timestamp, adding history or incrementing complaint version. Linked repeats still require an eligible complaint and its current version; repeating an old changed request returns 409. No fictitious complaint association is created for an existing standalone sanction/no-op. An eligible suspended target offers only Ban; banned targets offer no sanction buttons.

## Migration, history and deployment contract

New unnumbered pending file: `schema/extensions/week5_account_sanctions.pending.sql`.

Dependency order: agreed base users/complaints/actions schemas -> Prompt 2 `week5_complaint_classification.pending.sql` -> Prompt 3 `week5_complaint_workflow.pending.sql` -> Prompt 4 `week5_account_sanctions.pending.sql`.

| Object | Additions |
| --- | --- |
| `account_sanctions` | Auto-increment `sanction_id`; target, nullable related complaint, actor, suspend/ban type, previous/new account statuses, reason (255 characters), server timestamp; target/time and complaint/time indexes |
| `complaint_actions` | Nullable `sanction_id`, previous/new account statuses; unique sanction linkage and foreign key |
| History protection | BEFORE UPDATE/DELETE triggers reject sanction-history rewrites; application exposes insert/read operations only |

Target, actor and related complaint foreign keys use RESTRICT for delete/update. This deliberately retains identifiable sanction history and prevents deleting/rekeying referenced users/complaints after a sanction. Existing complaint target `ON DELETE SET NULL` remains unchanged for targets without sanction history; missing targets fail safely. The complaint action's sanction FK is restrictive and unique, preventing duplicate action linkage. Existing complaint-action/status/classification records and users metadata remain intact. There is **no history backfill** or invented complaint association for existing `status_reason` metadata.

The migration is one-time, non-idempotent DDL with implicit commits, outside the numbered migration glob. No numbered migration was edited. Detection checks required table/action columns and both immutable-history triggers. Incomplete or absent history schema fails closed with 409, including standalone sanctions: the application must never update an account without its required new audit. This is an intentional deployment contract change; deploy reviewed schema and clients together. Legacy standalone payload and successful/no-op response shapes remain supported once installed.

Only verified isolated test databases received this SQL. Conflicts at 029-035, the group migration manifest, target-schema review, backup and separate production rollout approval remain unresolved. Never apply this file to `equipify` during testing.

## API contracts and authorization

Existing success/error envelopes are unchanged: `{success:true,data:...}` and `{success:false,error:"...",fields:{...}}` (optional fields).

| Endpoint (under `/backend/api`) | Contract |
| --- | --- |
| `POST /complaints/{id}/suspend-target` | Active Admin; mandatory private reason, `confirmed:true`, integer expected complaint version; derived target |
| `POST /complaints/{id}/ban-target` | Same contract, existing ban rules |
| `GET /complaints/{id}/sanctions` | Active Admin only; chronological sanctions linked to this complaint and its target, excluding standalone/unrelated complaint history |
| `GET /admin/users/{id}/sanctions` | Active Admin only; complete chronological target account history, including standalone sanctions |
| Existing standalone `/admin/users/{id}/suspend` and `/ban` | Existing reason payload/response, shared transaction engine, newly audited |

Example:

```http
POST /backend/api/complaints/123/suspend-target
Content-Type: application/json

{"reason":"Investigation confirmed misuse requiring suspension.","confirmed":true,"expected_version":4}
```

Only `reason`, `confirmed`, `expected_version` are accepted on linked mutations. Confirmation must be JSON boolean true. Reasons must be nonblank strings of 1-255 characters, following existing sanction limits. Version must be a JSON integer in 0-4294967295. Target/actor IDs and timestamps are rejected as extra fields. Session identity supplies the actor and the database supplies timestamps.

Successful linked requests return the current complaint, including Admin-only target account status and permitted `sanction_actions`, so clients use its new version. `sanctions_supported` indicates schema readiness. These Admin-only presentation fields are absent for operational readers. History entries include sanction ID, target ID, nullable complaint ID, actor ID, action type, previous/new account statuses, private reason and server timestamp. Existing complaint history contains `account_suspended` / `account_banned` entries with linked sanction ID, account and complaint/classification snapshots and reason.

Responses: 200 persisted/current record; 401 missing or invalidated session; 403 wrong role/inactive actor/protected target; 404 missing complaint/user; 422 invalid payload/reason/confirmation/version or ineligible complaint status; 409 stale complaint, unavailable/changed target, banned-to-suspended transition, pending schema or retryable lock conflict; generic 500 with rollback on unexpected persistence failure. If a target disappears during the locking window, a safe 404 may result; a complaint already showing a NULL target returns 409.

Full account sanction history is active-Admin-only. Operational users and Area Managers cannot retrieve either new history API or private complaint audit. Owners continue to receive only their own complaint/public resolution outcome. No target account status, sanction reason or actor is added to their complaint response. Area Manager complaint access remains fail-closed; no area ownership is inferred.

## Transactions and concurrency

All standalone and linked sanctions lock user rows individually in ascending numeric user-ID order (including actor), then linked sanctions lock the complaint. Target discovery is nonlocking; its ID is checked again against the locked complaint so a concurrent target replacement causes 409 rather than sanctioning an unintended user. Current actor role/active state and target role/status are read with `FOR UPDATE`. Complaint workflow/classification continue their existing actor-before-complaint order and do not lock sanction targets afterward.

Inside the same transaction: update existing users sanction metadata; insert immutable account history; for linked changes advance complaint version and insert the linked complaint action. Any required insert failure rolls all of this back. Caller transactions use a savepoint and retain ownership of commit/rollback. Concurrent linked decisions using the same version have one winner; standalone/linked races serialize at the target account and cannot downgrade a ban. Audit uniqueness plus no-op/version checks prevent duplicate entries. Existing authentication revalidates account status on subsequent protected requests and clears invalid sessions; suspending/banning does not rely on a stale frontend identity.

## Admin frontend

Complaint details now include target account status, eligible Suspend User/Ban User buttons, an inline confirmation dialog/form identifying the target, mandatory 255-character reason and confirmation checkbox, and a complaint-scoped sanction history. Existing complaint timeline also shows sanction linkage and account status snapshots. Empty/loading/error/retry and save/success feedback are included. Full unrelated account history is available only through the authorized account history API, not mixed into the complaint view.

Buttons depend on server-derived permissions and current complaint/target state. Missing targets and protected/ineligible targets have no actions. Reasons use text nodes. Submission disables controls to prevent double clicks, and 409 requires explicit reload/review. Cancel leaves the account unchanged. Existing focus entry/return, Tab/Escape handling, responsive scrollable details and session-scoped invalidation apply to new forms and asynchronous history callbacks. No automatic sanction is tied to complaint creation, classification or escalation.

## Verification results

Database work uses only `127.0.0.1:13307`, with verified datadir under ignored workspace `tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`. All records and accounts used for sanctions are synthetic. No original `equipify` connection, production credential/configuration change, real email or real-account sanction occurred. Mail sending stays disabled in test environments/router, with PHP HTTP servers also disabling `mail()`.

| Automated check | Result |
| --- | --- |
| Prompt 4 model/migration/security/rollback | PASS, 413 checks, including all original audit field preservation, user/complaint preservation, incomplete migration, no historical backfill, linked/standalone/no-op rules, target derivation, roles, statuses, stale updates, both audit failure points, nested rollback and immutable history/FKs |
| Separate-process sanction races | PASS, 4 races + 8 persistence/history/version/privacy checks: linked suspend/ban, linked ban/standalone suspend, repeated linked suspension and repeated standalone ban |
| Concurrent actor and target changes | PASS, 16 checks: actor revocation for suspend/ban; current target role and banned status revalidated after lock wait |
| Prompt 4 HTTP/security/privacy/session | PASS, 113 checks |
| Prompt 2 foundation + Prompt 3 workflow | PASS, 74 + 120 checks and separate historical upgrade preservation |
| Existing complaint decision races + actor revocation | PASS, 8 + 20 checks |
| Existing Week 5 HTTP and workflow/privacy | PASS, 137 + 98 checks |
| Week 1 fresh/upgrade/integration | PASS, 34 numbered migrations; isolated schema upgrade; 52 checks, plus 132 complaint and 39 controller checks |
| Week 3 backend notifications/delivery | PASS, 129 checks |
| Week 4 delivery/vehicle backend + concurrency | PASS, 89 + 41 + 14 checks; 22 resource worker transactions |
| Shared notification frontend/session | PASS, 63 checks |

Week 1's isolated fresh fixture now applies the sanction extension after Prompt 2/3 before upgraded standalone APIs are exercised. Existing tests are preserved; this adds the newly required audit schema to the guarded test installation. Native Apache and SMTP are not implied by legacy HTTP suite labels. Human browser/screen-reader acceptance remains separate from automated Chrome checks. No real SMTP was attempted.

Final HTTP regression, browser, syntax and marker results are recorded below. Logs, disposable browser profiles, sessions, uploads and fixture metadata remain ignored under `tmp`; do not stage them.

## Manual testing and accounts

Use the retained isolated **http://127.0.0.1:18087** server and verify `X-Equipify-Test-Database` on `/frontend/shared/api.js` exactly matches `tmp/week5-active.json`. SQL must show that same synthetic database, port 13307 and the workspace temporary datadir. The final verified fixture is recorded below. Never substitute normal localhost/3306 or `equipify`.

All synthetic accounts use `Week4-Test-Only!42`. Admin: `admin@week4.test`; peer Admin: `admin_peer@week4.test`; owner: `customer@week4.test`; managers: `area_manager@week4.test`, `manager_foreign@week4.test`; unrelated operational account: `delivery_personnel@week4.test`.

- Admin login: http://127.0.0.1:18087/frontend/Admin/Login/index.html
- Complaint management: http://127.0.0.1:18087/frontend/Admin/Complaints%20%26%20Users/index.html
- Customer login: http://127.0.0.1:18087/frontend/Customer/Login%20%26%20Register%20Page/login.html
- Customer complaints: http://127.0.0.1:18087/frontend/Customer/Complaints/index.html
- Manager login: http://127.0.0.1:18087/frontend/Area%20Manager/Login/index.html

1. Use only synthetic targets in the marked fixture. Create a complaint as customer against an eligible synthetic target, then review it as Admin. Check the displayed account status; Open/Resolved/Dismissed must not offer sanctions.
2. Choose Suspend User, try missing/blank reason and missing confirmation, then cancel. Verify no account/history/version change. Repeat with reason and confirmation; verify suspension, one account-history row, one linked complaint action and one version increment, while complaint stays Under Review/Escalated.
3. Reopen details: suspended offers only Ban. Ban with a different reason and verify both chronological events. Banned offers no further actions. Existing standalone sanctions must also append history with NULL complaint association; repeated same sanctions preserve metadata and create no extra row.
4. In separate Admin profiles open the same complaint/version. Sanction in one and submit the stale decision/classification in the other: expect 409 and explicit reload. Repeat linked versus standalone sanction; a ban must never become suspended. Old payload reposts must not create additional audits.
5. With a separate target session established before sanctioning, request a protected page/API afterward: suspension/ban must deny it and invalidate identity. Banned login must fail. Do not test this against real accounts.
6. As owner and either Area Manager directly request complaint sanctions or account sanctions: expect 403. Private reasons/actors/account status must be absent from owner complaint responses. Manager complaint list/detail/evidence/history remain denied. Verify own evidence and existing public resolution behavior independently.
7. At 1440/768/390/320px scroll to reason/confirmation, use keyboard Tab/Escape and check focus return. Hide tab/change session with history pending; private data must clear and late callbacks must not repopulate. Test offline/history retry and stale reload. HTML-looking reasons must display literally.
8. Test missing/deleted targets only in synthetic fixtures; no actions should appear. Direct attempts to sanction protected Admin/Area Manager/self, an invalid complaint status, unrelated supplied target ID or a banned-to-suspended transition must be rejected without partial audit/account changes.

Repeat `backend/tests/run_week5.ps1 -XamppRoot C:/xampp1 -KeepServer` against verified isolated 13307 after freeing only the previously owned test server; it refuses an occupied 18087. It now includes Prompt 4 migration/model/race/actor-target/HTTP checks. Then use disposable Chrome on port 19225 and run the existing classification/workflow suites and `node backend/tests/week5_sanction_frontend_test.js`. The sanction browser suite consumes its dedicated synthetic fixture; rerun the backend runner for a fresh active target before repeating it.

## Changed files and blockers

Prompt 4 application changes: `backend/models/UserModel.php`, `backend/controllers/AdminUserController.php`, `backend/controllers/ComplaintController.php`, `backend/routes.php`, `frontend/shared/complaints.js`, `frontend/shared/complaints.css`.

Prompt 4 shared test changes: `backend/tests/week1_test.php`, `backend/tests/week5_worker.php`, `backend/tests/run_week5.ps1`.

New files: `schema/extensions/week5_account_sanctions.pending.sql`; `backend/tests/week5_sanction_test.php`, `week5_sanction_concurrency_test.js`, `week5_sanction_race_verify.php`, `week5_sanction_actor_test.php`, `week5_sanction_http_test.php`, `week5_sanction_frontend_test.js`. `docs/week-5.md` is appended; all prior Prompt 2/3 inventories/work remain preserved.

Remaining dependencies: group migration manifest and conflicts at 029-035; production deployment review/approval; authoritative Area Manager ownership/backfill/access policy; formal escalation destination; approved reopening/restoration/unban/expiry policies if desired; teammate rental/payment/refund/messaging contracts; Week 4 maintenance schema/area/scheduling/concurrency/notification contracts documented unchanged in `docs/week-4.md`. None is invented here. Automatic complaint notifications/Admin alerts remain deferred to Prompt 6.

Prompt 4 is the stopping point. Await user approval before starting Prompt 5. Pending migration deployment requires its own approval.


### Prompt 4 final verification and retained fixture

| Final check | Result |
| --- | --- |
| Week 1 HTTP/API | PASS, 67 checks |
| Combined complaint/sanction/session/database regression | PASS, 780 total (includes its own 663 complaint-session assertions and 102 suspended/banned requests; do not add twice) |
| Week 3 notification/delivery HTTP | PASS, 88 checks |
| Week 4 delivery and vehicle HTTP/security | PASS, 162 + 116 checks |
| Existing classification and workflow real Chrome | PASS, 32 + 24 checks |
| New sanction real Chrome | PASS, 25 checks: reason/confirmation, cancel, shared-version stale recovery, suspension/ban, duplicate prevention, scoped/linked history, text rendering/privacy, session clearing, focus, actual Shift-Tab/Tab loop and 1440/768/390/320px scroll reachability |
| Syntax / whitespace | PASS, 113 PHP files + 71 JavaScript files; `git diff --check`; final changed test files rechecked |

The final marker was verified against `tmp/week5-active.json` and SQL `DATABASE(), @@port, @@datadir`: **`equipify_week4_test_20261201_085416_3522fea4`**, **13307**, workspace datadir **`tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`**. Retained PHP server PID: **16732**, **http://127.0.0.1:18087**. A later rerun's metadata/marker supersedes this database/PID. The original database remains untouched.

Logs: `tmp/week5-prompt4-final-run.log`, `week5-prompt4-week1.log`, `week5-prompt4-week3.log`, `week5-prompt4-week4.log`, `week5-prompt4-http-regression.log`, `week5-prompt4-browser-classification.log`, `week5-prompt4-browser-workflow.log`, `week5-prompt4-browser-sanctions-keyboard.log`. The complete runner initially logged four race persistence checks; a final targeted verifier added complaint-scoped history privacy assertions and passed eight. The first sanction Chrome run passed 23 checks; a fresh additional synthetic target/complaint was created for the final 25-check keyboard run. Both targets remain sanctioned synthetic records, not reset real accounts. Screenshots, including the 320px confirmation form, were visually reviewed under the folders printed in the browser logs.

HTTP regressions used the isolated PHP router; ignored delivery-suite copies adjusted only port/fixture metadata/include base. Native Apache, real SMTP, human screen-reader testing and personal-browser manual acceptance remain unverified. Automated Chrome is reported separately from these manual scenarios. No failing application checks were waived.

Prompt 4 is complete for review. Prompt 5 has not started; production migration rollout is not authorized by these test results.


# Week 5 Prompt 5: Area Manager complaint ownership review and fail-closed access

Reviewed on 1 December 2026 (Asia/Colombo), branch `feature/admin-ui-updates`, committed checkpoint `d067699`. Prompt 4 implementation approval is acknowledged; this does not authorize production migrations. All uncommitted Prompt 2/3/4 functionality, tests and documentation remain preserved.

**Status: authoritative ownership cannot be established from the verified existing relationships. Area Manager complaint access remains closed. The requested area-scoped, database-backed complaint queue/details are BLOCKED, not implemented or passed.** This uses the user's explicit fallback instruction, not a guessed area policy. Prompt 6 has not started.

## Evidence and authorization decision

Repository schemas, complaint creation/authorization, area assignment/operational-area locking, delivery area scoping, pending extensions and the isolated live information schema were reviewed.

| Existing verified relationship | What it proves | Why it cannot authorize complaint access |
| --- | --- | --- |
| `area_managers.area_id -> areas.area_id` | A manager's current operational area; active account/area validation exists | Identifies the reviewer area, not the complaint incident area |
| `delivery_personnel.area_id`, `maintenance_techs.area_id` | Current personnel assignment | Complaints target users generally, not a particular incident; present staff assignment is not approved historical incident ownership |
| `deliveries.area_id -> areas.area_id` | A delivery's authoritative area | Complaints have no delivery ID/foreign key or verified link table to select the relevant delivery |
| `complaints.complainant_id`, `against_user_id -> users.user_id` | Original complainant and complained-against user | Neither establishes a delivery or maintenance request, or the incident's area |
| Complaint category/subject/description | User-supplied labels/free text | `Delivery Issue`, `Service Issue`, a delivery number or area written in text is not trusted relational ownership |
| `deliveries.related_reference` | Free-text operational reference | Not a complaint foreign key or an authenticated linkage contract |
| Maintenance schema | Technician profiles and technician-category associations | No maintenance request/incident table with an authoritative request-area relationship exists |

The live isolated schema confirms that `complaints` has no `area_id`, `delivery_id`, `maintenance_request_id` or equivalent incident ownership relationship. Its foreign keys point only to users. Inbound complaint references belong to complaint actions and account sanctions, neither providing an incident area. Maintenance tables are only `maintenance_techs` and `maintenance_tech_categories`. Prior pending migrations add classification, workflow and sanctions, not area ownership. Runtime `ComplaintModel::insert` creates only the user/category/text/evidence relationship.

Therefore no ownership is inferred from district, registration manager, complainant location, target's current area, technician specialization, vehicle owner, delivery free text, severity, priority or category. No nullable ownership column/link table, arbitrary backfill or Admin assignment endpoint was invented as a substitute. No Prompt 5 migration is prepared/applied, and no existing migration is rewritten. The approved Prompt 2 -> Prompt 3 -> Prompt 4 extension order and unresolved numbered migration conflicts at 029-035 remain unchanged.

## Preserved access policy and delivered safeguards

- Active Admins retain global complaint reads, evidence, classification, workflow, sanctions and private history under the existing rules.
- Active operational complainants retain only their original complaints and protected evidence; being the target is not a visibility grant. Private Admin/complaint/sanction history remains denied; public resolution outcomes remain visible according to Prompt 3.
- Area Managers remain denied regardless of current area, matching personnel, registration relationship, inactive/unassigned area or submitted area/query parameters. This applies to metadata, listings, details, evidence and complaint/sanction history.
- Resolve, dismiss, escalate, classify, suspend and ban remain Admin-only. No Area Manager mutation permission is introduced.
- Complaints without authoritative area/domain linkage remain accessible only to authorized Admins and their original complainants, as appropriate. Severity/priority classification never substitutes for area classification.

Backend `ComplaintController::requireReader` still validates the current account and explicitly returns 403 for Area Managers before reading complaint records; `ComplaintModel::canView` separately denies that role. Existing routes retain their active-account/session validation. This fail-closed rule is unchanged by Prompt 5 and is tested against every new workflow/sanction endpoint.

The existing Area Manager page now explicitly displays the ownership-unavailable explanation even before JavaScript runs, with search/status/category/sort controls disabled in HTML. Shared complaint JavaScript clears records, associates the table with that explanation, disables unavailable controls and reports `Access unavailable`. It makes no complaint data requests for this role. Disabled controls are excluded from keyboard focus. The UI does not imply an empty authorized queue or display sample records. Database-backed filtering, sorting, pagination and detail access cannot safely be enabled until ownership exists; existing Admin/operational functionality remains unchanged.

## Dependency required to unblock the area queue

The owning team must supply an approved, verifiable complaint-to-incident relationship and policy before manager access can be enabled:

1. A durable complaint-to-delivery association, referencing the existing delivery record and its authoritative area, with a trusted creation/linking path and participant validation. A user-supplied ID alone is insufficient.
2. The missing maintenance request/incident schema, its authoritative area relationship and an equivalent trusted complaint link. A technician profile's current area is not a maintenance incident.
3. Approved behavior for historical area ownership versus reassignment/handover, multi-area incidents, area deactivation, missing/deleted incidents and migration/backfill of existing complaints. Unknown records must stay unassigned/restricted.
4. Read-only manager projections/history rules that exclude confidential investigation and sanction information. Full Admin history cannot simply be exposed to a manager once a link exists.
5. A reviewed additive migration manifest/dependency order and concurrency policy for linking/relinking incidents while manager assignments change. Positive same-area access, cross-area denial and evidence/history checks must all use the same authoritative scope before pagination.

This is a dependency list, not an approved schema or invented policy. Existing manager area locks and delivery scoping are reusable after the missing complaint relationship is agreed. Week 4 maintenance and teammate rental/payment/refund/messaging blockers remain documented in `docs/week-4.md`, unchanged.

## New automated coverage

`backend/tests/week5_area_access_test.php` uses the guarded Week 5 synthetic database/isolated HTTP marker and creates synthetic delivery-target, foreign-delivery-target, technician-target and unclassified/general complaints. Labels represent potential ownership clues only; no maintenance/delivery ownership is fabricated. A real synthetic evidence file is submitted through the existing API. A new manager without fleet records allows the existing area-assignment method to test null/same/foreign/unassigned transitions safely.

The suite verifies:

- Every manager is denied on list/detail/evidence/history/sanction history, regardless of staff area or supplied category/area parameters.
- All Admin-only complaint mutations remain denied to managers; denied calls preserve complaint version/status.
- Forged creation `area_id`/`delivery_id` fields do not establish or expose ownership, and free text naming a real delivery cannot authorize access.
- Admin and original complainants keep detail/evidence access; unrelated operational readers receive 404 and private history remains denied to owners.
- Current matching/foreign/null manager areas, area deactivation and suspended/banned manager accounts do not open access.
- While one DB connection holds an uncommitted manager-area reassignment, separate HTTP requests still deny evidence/history, without waiting for or treating the uncommitted area as an access grant. This is a negative concurrency check, not proof of an implemented area-scoping transaction protocol.

`backend/tests/week5_area_frontend_test.js` uses disposable Chrome and a verified synthetic server marker. It tests same-area, foreign-area and unassigned managers, no complaint network fetches, no records/private dialogs, disabled filters/sort/search and keyboard focus, dependency explanation, direct API denial and responsive 1440/768/390/320px layout. Positive area-scoped list/filter/page/detail behavior is blocked and is not counted as passed.

## Changed-file inventory

Prompt 5 changes only:

- `frontend/Area Manager/Complaints/index.html`: explicit unavailable explanation and disabled controls.
- `frontend/shared/complaints.js`: manager-only unavailable control/state handling; existing Admin/operational behavior retained.
- `backend/tests/week5_area_access_test.php`: new isolated HTTP/model/security/area-change verification.
- `backend/tests/week5_area_frontend_test.js`: new real-Chrome fail-closed UI verification.
- `backend/tests/run_week5.ps1`: includes the new area-access security suite after existing Prompt 2/3/4 checks.
- `docs/week-5.md`: this report, preserving previous documentation.

No backend authorization model, endpoint, production configuration, numbered migration or pending Prompt 2/3/4 SQL file was changed for Prompt 5. All files already dirty/untracked at the start remain preserved. No merge, pull, reset, commit or push occurred; no real emails or original database/account changes occurred.

## Testing and manual acceptance

All DB work uses the separate instance on `127.0.0.1:13307`, verified workspace datadir `tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`. The Week 1 source is a newly generated isolated Week 3 database, never original `equipify`. Outgoing mail remains disabled in test environments/router, and PHP test servers disable `mail()`. Complete final results and the verified retained fixture are recorded below.

Manual acceptance must distinguish the available **fail-closed state** from the blocked area queue. Log in as assigned, foreign-area or unassigned synthetic manager and open `/frontend/Area%20Manager/Complaints/index.html`: expect an ownership-unavailable message, disabled controls and no complaint records or details. Direct list/detail/evidence/history/mutation requests must return 403 even with guessed valid complaint IDs or matching area parameters. Existing Admin and original-complainant reads remain usable. Positive same-area access is not ready for manual acceptance.

Production migration approval remains pending. The missing authoritative ownership contract is the functional blocker. Stop after Prompt 5; no Prompt 6 work is authorized by this checkpoint.


### Prompt 5 final verification results

| Check | Result |
| --- | --- |
| New ownership/fail-closed security suite | PASS, 514 assertions, including same/foreign/unassigned areas, protected evidence, histories, all Admin-only mutations, forged scope, account status and uncommitted reassignment denial |
| New fail-closed Chrome suite | PASS, 39 checks for assigned/foreign/unassigned managers, zero complaint network requests, disabled controls/focus, dependency message and 1440/768/390/320px layout |
| Existing classification/workflow/sanction Chrome suites | PASS, 32 + 24 + 25 checks |
| Prompt 2 foundation + Prompt 3 workflow | PASS, 74 + 120 checks and historical upgrade preservation |
| Prompt 4 model/migration/rollback | PASS, 413 checks |
| Sanction races / persistence and scoped history | PASS, 4 races + 8 checks |
| Concurrent actor/target revalidation | PASS, 16 checks |
| Existing complaint races / actor revocation | PASS, 8 + 20 checks |
| Existing Week 5 classification/workflow/sanction HTTP | PASS, 137 + 98 + 113 checks |
| Week 1 clean install/schema upgrade/integration | PASS, 34 numbered migrations, schema upgrade, 52 checks; isolated complaint/controller suites 132 + 39 |
| Week 1 HTTP / combined sanction-session regression | PASS, 67 / 780 total (the latter includes its own 663 complaint-session assertions and 102 inactive-account requests; do not double count) |
| Week 3 notification/delivery backend + HTTP | PASS, 129 + 88 |
| Week 4 delivery/vehicle backend + HTTP | PASS, 89 + 41 backend; 162 + 116 HTTP |
| Week 4 resource concurrency | PASS, 14 checks, 22 worker transactions |
| Notification frontend/session | PASS, 63 |
| PHP / JavaScript syntax / whitespace | PASS, 114 PHP files, 72 JavaScript files, `git diff --check` |

The schema review and new negative access tests passed; this does **not** establish an authoritative complaint-area relation or prove positive area filtering/sorting/pagination. Those functional acceptance cases remain BLOCKED. No Prompt 5 schema was applied. Full Prompt 2/3/4 fresh-install and synthetic upgrade regression remains passing.

Final HTTP suites use the isolated PHP router. Older printed Apache labels do not establish native Apache verification. Chrome suites are automated browser checks, and the unavailable-state 320px screenshot was visually inspected. Human browser/screen-reader acceptance, native Apache and real SMTP remain unverified. External icon/font resources were unavailable; local controls/message were inspected. No application test failures were waived.

Evidence: ignored `tmp/week5-prompt5-final-run.log`, `week5-prompt5-week1.log`, `week5-prompt5-week3.log`, `week5-prompt5-week4.log`, `week5-prompt5-http-regression.log`, `week5-prompt5-browser-classification.log`, `week5-prompt5-browser-workflow.log`, `week5-prompt5-browser-sanctions.log`, `week5-prompt5-browser-area.log`. The schema inspection helper is `tmp/week5-prompt5-schema-review.php`; the initial negative access pass is `tmp/week5-prompt5-area-first.log`. Logs/screenshots/uploads/sessions/profiles remain ignored and must not be staged.

### Verified isolated manual server

The HTTP `X-Equipify-Test-Database` marker was checked against `tmp/week5-active.json` and SQL `DATABASE(), @@port, @@datadir` before publishing this final checkpoint. Current database: **`equipify_week4_test_20261201_091102_c37fa8e4`**, port **13307**, workspace temporary datadir documented above. Retained PHP PID: **14484**. Metadata/marker after a later rerun supersedes this name/PID.

- Manager login: http://127.0.0.1:18087/frontend/Area%20Manager/Login/index.html
- Manager complaint page: http://127.0.0.1:18087/frontend/Area%20Manager/Complaints/index.html
- Admin login: http://127.0.0.1:18087/frontend/Admin/Login/index.html
- Admin complaints: http://127.0.0.1:18087/frontend/Admin/Complaints%20%26%20Users/index.html
- Owner login: http://127.0.0.1:18087/frontend/Customer/Login%20%26%20Register%20Page/login.html

All accounts below are synthetic and use **`Week4-Test-Only!42`**:

| Role/scenario | Account |
| --- | --- |
| Assigned area manager | `area_manager@week4.test` |
| Foreign-area manager | `manager_foreign@week4.test` |
| Unassigned manager, no fleet | `manager_scope_87cc6820@week4.test` |
| Admin | `admin@week4.test` |
| Second Admin | `admin_peer@week4.test` |
| Original customer complainant | `customer@week4.test` |
| Renting-party complainant | `renting_party@week4.test` |
| Unrelated operational user | `freelance_worker@week4.test` |

Use separate browser profiles for simultaneous roles; localhost session cookies are shared across ports. Existing synthetic fixtures have been consumed by tests and contain mixed statuses/sanctioned synthetic targets. The unassigned manager remains active but has no area. Managers should all see the unavailable state, not an authorized queue. Admin/owners can use existing synthetic complaints independently; no real account or database is needed.

Repeat the full guarded `backend/tests/run_week5.ps1 -XamppRoot C:/xampp1 -KeepServer` against verified isolated 13307 after freeing only the owned test server; it refuses occupied 18087. The area-access suite creates one-time synthetic technician/complaint/manager records, so use a fresh runner fixture rather than rerunning that PHP script against an already consumed fixture. With disposable Chrome debugging on 19225, run the three existing Week 5 frontend suites and `node backend/tests/week5_area_frontend_test.js`. Check the new marker after rerunning. Do not change normal XAMPP services or the original database.

Prompt 5 review and fail-closed hardening are complete for review; area-based manager complaint management remains blocked by the authoritative incident ownership dependency. No deployment or Prompt 6 work was performed.


# Week 5 Prompt 6: transactional complaint notifications and Admin alerts

Implemented on `feature/admin-ui-updates`, committed checkpoint `d067699`, on 1 December 2026 (Asia/Colombo). Prompt 5's security fallback approval is acknowledged. All uncommitted Prompt 2-5 work and documentation remain preserved. Production migration approval is still pending. Prompt 7 has not started.

## Event and recipient matrix

The existing `NotificationService`, `NotificationModel`, notification API, shared bell/list and unread poller are extended; no second notification system, queue or email transport is introduced. Notifications use existing type `complaint` and fixed, privacy-safe titles/bodies.

| Committed event | Recipients | Safe preview / navigation |
| --- | --- | --- |
| New complaint | Current active users whose role is Admin, including peer Admins | Complaint ID and submitted-for-review message; Admin Complaint Management page |
| Under Review | Original complainant, unless their current role is Area Manager | Complaint ID and Under Review; current role's complaint page |
| Resolved | Same original complainant rule | Complaint ID and Resolved; public outcome stays in authorized complaint details, not preview |
| Dismissed | Same original complainant rule | Complaint ID and Dismissed; private dismissal reason excluded |
| Escalated | Same original complainant rule | Complaint ID and Escalated; internal escalation reason excluded |
| Escalation Admin alert | Current active Admins | Complaint ID, Escalated, validated severity and priority or Unclassified; existing Admin queue page |
| Actual suspension/ban, standalone or linked | Affected target account only | Generic own account-status update and contact-support message; no private reason, actor, complaint association or inaccessible link |
| Classification changes, stale/rejected requests, repeated no-op sanctions | None | Existing classification/version/no-op semantics preserved |
| Area Manager complaint events | None | Authoritative complaint-area ownership is still unavailable |

The existing authorization policy prevents suspended/banned accounts from listing notifications, polling unread counts or marking read. Sanction notices are persisted atomically but **not deliverable through protected UI/API while that restriction remains**. No authentication exception, expiry, restoration, unban, email or public notification-reading endpoint was added. Affected accounts are not promised delivery or an external fallback channel. Inactive operational complainants may also have stored workflow notices they cannot currently read.

## Database and deployment order

New additive unnumbered extension: `schema/extensions/week5_notification_events.pending.sql`.

It adds nullable ASCII `event_key VARCHAR(120)` to existing notifications, plus unique `(user_id,event_key)` index `uq_notifications_user_event`. Existing rows, read state, timestamps, IDs and other fields are preserved; their keys stay NULL, allowing existing unkeyed delivery/other notifications. No historical notifications are deleted, invented, backfilled or guessed to be duplicates.

The extension depends only on base `033_create_notifications.sql`; install it before enabling Prompt 6 complaint/sanction writers. The complete reviewed deployment also retains the existing base schema -> Prompt 2 classification -> Prompt 3 workflow -> Prompt 4 sanction extensions. The notification extension can follow those three in the manifest, but fresh legacy-schema tests may install it immediately after base schema because it has no complaint-version/workflow/sanction DDL dependency. Prompt 5 adds no ownership migration.

No production number was assigned and no numbered or prior pending migration was rewritten. Conflicts at 029-035, the group manifest and production rollout review/backup/approval remain unresolved. DDL implicitly commits; this is a one-time non-idempotent file, not a startup migration. Support detection requires both event-key column and the expected unique index. Missing/incomplete support fails closed with 409 for notification-generating operations; independent read/classification behavior remains available. Existing unkeyed notification calls continue to work against the old schema. Apply the extension before deploying new writers; do not deploy only the application and silently omit required notices.

All schema application occurred only in guarded isolated synthetic fixtures, never `equipify`. The shared Week 4 test fixture installs this independent extension after base schema; Week 1's newly created test database installs it before upgraded complaint writes. These are test installation changes, not application auto-migrations.

## Transaction and deduplication design

Notification hooks run inside existing complaint creation, complaint mutation and shared account-sanction transactions/savepoints. Source inserts/updates, versions and required complaint/account audits commit together with notices. A notification failure rolls the whole operation back. Creation failure also reaches the existing evidence-discard path. Caller-owned transactions retain commit/rollback ownership. No source transaction invokes a mailer or performs network delivery.

Stable internal event keys:

- `complaint:{id}:submitted` for each eligible Admin recipient.
- `complaint:{id}:version:{newVersion}:status` for the original complainant.
- `complaint:{id}:version:{newVersion}:escalation` for each eligible Admin recipient.
- `sanction:{sanction_id}` for the affected user.

The shared complaint version includes classification changes, so source status events cannot overwrite a decision based on stale state. Each later real escalation has a new version/key and legitimately creates another event. Sanction IDs identify actual immutable history entries; no-op repeats create neither history nor notice. The per-recipient unique index handles replay/concurrent delivery attempts. A duplicate insert returns the original notification ID without resetting read state, changing content or creating another row. Event keys are internal; list/API response shapes do not expose them.

This deduplicates processing of the **same persisted source event**, not distinct complaint submissions. Two separately accepted complaint-creation requests still create different complaints and therefore different events; no client submission idempotency contract was invented. There is no asynchronous replay endpoint, backfill scheduler or outbox delivery worker. Internal event helpers require an active source transaction. Recipient discovery on an internal replay uses currently eligible Admins; no historical recipient snapshot/backfill is implied.

Admin selection uses a current locking read of active Admin-role user rows, avoiding selection from an old consistent-read snapshot. Complainant role is also rechecked to suppress notices after promotion to Area Manager and choose the current valid role page. Existing actor/target locks and expected versions remain. FK/recipient locking can produce a retryable deadlock during mixed concurrent operations; 1205/1213 propagate to existing 409 handling, with source and notices rolled back. No deadlock is reported as success and no automatic unsafe replay is attempted. Rejected/stale mutations do not call the event hooks.

## Privacy and authorization

New previews never contain user names, emails, subjects, descriptions, evidence locations, resolution text, private investigation/dismissal/escalation reasons, sanction history or actor identities. Only safe source IDs, canonical statuses, Admin-only severity/priority and the affected user's own generic account status are emitted. Notifications never grant access; destination pages/APIs retain existing session, role, ownership, protected evidence and Prompt 5 fail-closed checks.

Area Managers are excluded from Admin fan-out and complainant workflow emission even if an operational complainant is later promoted to that role. New complaint event rows are also filtered from manager notification listing/count/read operations. Admin-only submission/escalation events become invisible to a recipient who loses active Admin status; generic existing unkeyed notifications retain their prior behavior. Thus demotion cannot expose saved restricted complaint event previews or counts. Full complaint/sanction audit remains Admin-only.

The shared service accepts an optional internal event key with strict length/character validation; existing callers need not supply one. Local-link validation now permits percent-encoded spaces in legitimate role paths while rejecting raw whitespace, decoded control characters/backslashes, external/protocol-relative paths and unsafe schemes. Existing URL-safety regressions remain passing.

## API and frontend integration

No new public notification endpoint or dependency is introduced. Existing `GET /notifications` (including `type=complaint`), `GET /notifications/unread-count` and `POST /notifications/read` keep their envelopes, pagination, recipient scoping and mark-one/all contracts. Unauthorized requests stay 401/403; another recipient's notification ID cannot be marked. Hidden role-restricted events are excluded consistently from list, unread count and mark-as-read.

The existing bell previously displayed content/read controls but did not render saved navigation links. It now renders a keyboard-accessible `View update` anchor for a validated same-origin local path. Invalid saved URLs render without a navigation control. Encoded Admin and operational role paths open their existing authorized complaint pages; complaint reference text identifies the record. This is page navigation, not an unauthenticated complaint-detail route or a new deep-linking policy.

The existing 30-second polling, list pagination, unread badge, mark-one/all updates, loading/error/retry/empty states, native dialog/focus behavior and session-scoped clearing remain in use. No second poller is introduced. New links reuse existing control styling with a small shared CSS rule. Session/identity changes, tab hiding/page exit and delayed callbacks follow existing generation invalidation; no previous-user notification content is retained.

## Changed-file inventory

Prompt 6 application files:

- `backend/models/NotificationModel.php`: event-key support/upsert, role-aware event visibility for list/count/read.
- `backend/services/NotificationService.php`: optional internal deduplication key, privacy-safe event helpers, current recipient selection, local encoded-path validation and retryable DB conflict propagation.
- `backend/models/ComplaintModel.php`: transactional submission hook.
- `backend/models/ComplaintActionModel.php`: transactional actual status-transition hook.
- `backend/models/UserModel.php`: actual standalone/linked sanction notification hook.
- `backend/controllers/ComplaintController.php`: submission deployment/conflict status mapping while retaining evidence cleanup.
- `frontend/shared/notifications.js`, `notifications.css`: validated navigation links in the existing bell.

Test/deployment artifacts:

- New `schema/extensions/week5_notification_events.pending.sql`.
- New `backend/tests/week5_notification_test.php`, `week5_notification_concurrency_test.js`, `week5_notification_race_verify.php`, `week5_notification_http_test.php`, `week5_notification_frontend_test.js`.
- Updated `backend/tests/run_week5.ps1`, `week4_fixture.php`, `week1_test.php`, `week1_http_test.php`, `week5_worker.php`, `notifications_frontend_test.js`: isolated schema installation, independent unread assertions, new suites and conflict-aware concurrency worker.
- Updated `docs/week-5.md`, retaining all earlier reports and blockers.

No production credentials/configuration, area ownership contract, numbered migration, rental/payment/messaging/maintenance contract or Area Manager mutation permission was changed. All previous uncommitted work is preserved; no merge, pull, reset, commit or push occurred.

## Test interpretation and remaining limits

DB work uses only the documented isolated MariaDB on `127.0.0.1:13307`, workspace temporary datadir. Week 1 reads only a newly generated isolated Week 3 source. All accounts/complaints/sanctions are synthetic. Mail sending is disabled in environments/router, and HTTP PHP servers disable `mail()`. No real email or real-account sanction occurred.

Model verification covers missing-schema failure and preserved historical notifications/read state, eligible/inactive Admins, all workflow statuses, canonical escalation classification, all five operational role links, Area Manager promotion suppression, duplicate replay/read-state preservation, stale/no-op behavior, caller rollback, partial recipient-fan-out failure, standalone/linked sanction failure and recipient privacy. Separate-process tests cover competing escalations and simultaneous event replay; persisted recipient sets are checked afterward. HTTP/browser and regression results are recorded below.

Initial verification found the existing encoded-space validation mismatch and missing bell navigation controls; both were corrected and tested. An HTTP harness was initially launched while another suite was creating complaints and incorrectly assumed its notice was the newest; it now matches the exact complaint reference and runs against the completed fixture. No failing application assertion was waived.

Remaining dependencies: production manifest/conflicts and rollout approval; authoritative complaint-to-delivery/maintenance incident ownership and manager-safe history projection from Prompt 5; Week 4 maintenance schema/area/scheduling/concurrency contracts; teammate rental/payment/refund/messaging contracts. No Area Manager complaint alerts are enabled without that ownership. Restricted-account notice delivery remains limited to persistence; no approved external delivery/restoration policy exists.

Stop after Prompt 6. Prompt 7 and production migration deployment require separate approval.


### Prompt 6 final verification results

| Check | Observed result |
| --- | --- |
| New notification/model/privacy/migration/rollback suite | PASS, 67 checks |
| New escalation and event-replay separate-process races | PASS, 4 race checks + 3 persisted recipient/deduplication checks |
| New notification HTTP/unread/navigation/security | PASS, 86 checks |
| New real Chrome notification bell | PASS, 26 checks: Admin/owner/escalation previews, real unread count/read/all-read, authorized navigation, session clearing, manager denial, 1440/768/390/320px panel |
| Existing notification/session/frontend behavior | PASS, 73 checks, including 10 added safe/unsafe link assertions; prior loading/error/empty/polling/session/delayed-response/delivery tests retained |
| Existing complaint classification/workflow/sanction/area Chrome | PASS, 32 + 24 + 25 + 39 checks |
| Prompt 2 / Prompt 3 backend | PASS, 74 + 120; separate historical upgrade preservation |
| Prompt 4 model/migration/audit rollback | PASS, 413 |
| Sanction races / persisted history privacy | PASS, 4 races + 8 checks |
| Concurrent sanction actor/target revalidation | PASS, 16 |
| Existing complaint decision races / actor revocation | PASS, 8 + 20 |
| Existing Week 5 classification/workflow/sanction HTTP | PASS, 137 + 98 + 113 |
| Prompt 5 fail-closed security/area changes | PASS, 514; positive area queue still BLOCKED |
| Week 1 clean install/upgrade/integration | PASS, 34 numbered migrations; isolated schema upgrade; 52 checks, plus 132 complaint + 39 controller checks |
| Week 1 HTTP / combined sanction-session regression | PASS, 67 / 780 total (includes its own 663 complaint-session assertions and 102 inactive-account requests; do not double count) |
| Week 3 notifications/delivery backend + HTTP | PASS, 129 + 88 |
| Week 4 delivery/vehicle backend + HTTP | PASS, 89 + 41 backend; 162 + 116 HTTP |
| Week 4 resource concurrency | PASS, 14 checks; 22 worker transactions |
| Syntax / whitespace | PASS, 117 PHP + 74 JavaScript files; `git diff --check`; final edited test file rechecked |

The notification migration upgrade simulation uses only synthetic data: it models a legacy table without event keys, tests fail-closed submission, then applies the extension and verifies the historical notice/NULL key. No production downgrade/reapplication was performed. Existing notifications keep their read state on event replay. Partial fan-out failure targets the second Admin, after the complainant/first Admin inserts where applicable, to verify rollback rather than merely failing before all writes.

Logs: ignored `tmp/week5-prompt6-final-run.log`, `week5-prompt6-week1.log`, `week5-prompt6-week3.log`, `week5-prompt6-week4.log`, `week5-prompt6-http-regression.log`, `week5-prompt6-browser-notifications.log`, `week5-prompt6-browser-classification.log`, `week5-prompt6-browser-workflow.log`, `week5-prompt6-browser-sanctions.log`, `week5-prompt6-browser-area.log`; controlled persistence failures log only generic errors under `tmp/week5-notification-expected-errors.log`. Screenshots are in folders printed by browser logs; the 320px real notification panel was visually reviewed. Test fixtures/uploads/sessions/profiles/logs remain ignored and must not be staged.

HTTP regressions used the isolated PHP router, not native Apache despite legacy suite labels. Automated Chrome and visual screenshot review are distinct from human browser/screen-reader acceptance, which remains unverified. No real SMTP was attempted or claimed. External font/icon fetch availability does not establish delivery or access policy.

### Verified isolated manual server and accounts

Final `X-Equipify-Test-Database` marker on `/frontend/shared/api.js` matched `tmp/week5-active.json` and SQL `DATABASE(), @@port, @@datadir`: **`equipify_week4_test_20261201_093824_5f1dba74`**, **13307**, workspace **`tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`**. Retained PHP PID: **10632**. Server: **http://127.0.0.1:18087**. A later rerun's marker/metadata supersedes this fixture/PID; do not use normal localhost/3306 or the original `equipify` database.

All accounts below are synthetic and use **`Week4-Test-Only!42`**. Use separate browser profiles for simultaneous roles; localhost cookies are shared across ports.

| Role | Login URL | Account |
| --- | --- | --- |
| Admin | http://127.0.0.1:18087/frontend/Admin/Login/index.html | `admin@week4.test` |
| Peer Admin | Same Admin login | `admin_peer@week4.test` |
| Customer/complainant | http://127.0.0.1:18087/frontend/Customer/Login%20%26%20Register%20Page/login.html | `customer@week4.test` |
| Renting-party complainant | http://127.0.0.1:18087/frontend/Renting%20Party/Login%20%26%20Register%20Page/login.html | `renting_party@week4.test` |
| Assigned manager | http://127.0.0.1:18087/frontend/Area%20Manager/Login/index.html | `area_manager@week4.test` |
| Foreign manager | Same manager login | `manager_foreign@week4.test` |

1. Verify the marker first. As customer open `/frontend/Customer/Complaints/index.html` and submit a synthetic complaint against an eligible synthetic target. Admin and peer Admin bells should receive a safe complaint-reference notice; no subject/evidence/personal data appears in the preview.
2. As Admin open `/frontend/Admin/Complaints%20%26%20Users/index.html`, review the complaint, escalate it, then resolve/dismiss another eligible complaint. Original complainant receives status notices. Escalation also alerts active Admins with safe severity/priority, preserving the existing queue. No private reason/outcome is copied into the preview.
3. Open the existing bell; allow up to its 30-second polling interval or reload the authorized page for a fresh unread count. `View update` should navigate to that role's existing complaint page. Read one and mark all; count/badge and list state must agree. Reopening an already read notice must not reset it.
4. With two Admin profiles edit the same current complaint. The stale request should return 409 and produce no additional event. A true later escalation after returning to review is a distinct version and should alert again. Repeating a same-status/no-op sanction does not create another notice.
5. Use only synthetic accounts for sanction tests. A real suspension/ban stores one generic affected-user notice alongside audit/account changes. The target's existing protected session and subsequent notification/count/read requests remain denied, so **do not expect the restricted account to open its bell**. No email or public-reading workaround exists.
6. As either manager, the notification API must reveal no new complaint event and direct complaint URLs/APIs remain unavailable. Staff area/district/registration text cannot grant access. Managers may still receive unrelated authorized notifications such as existing delivery events.
7. Check the bell at 1440/768/390/320px, keyboard controls, loading/empty/error/retry, read state and navigation. Log out/switch profiles or hide the tab with a request pending; previous-user notification data must clear and delayed responses must not repopulate it. Human screen-reader/manual acceptance remains outstanding.

Repeat with the guarded `backend/tests/run_week5.ps1 -XamppRoot C:/xampp1 -KeepServer` after verifying isolated 13307 and freeing only the previously owned 18087 test server. It now includes Prompt 6 model/migration/concurrency/HTTP verification along with Prompts 2-5. With disposable Chrome debugging on 19225, run `node backend/tests/week5_notification_frontend_test.js` plus the existing four Week 5 browser suites. The sanction suite consumes its dedicated synthetic target; use a fresh runner fixture before repeating it. `node backend/tests/notifications_frontend_test.js` runs offline with no browser/network.

Prompt 6 is complete for review. Prompt 5's authoritative ownership blocker and Week 4 blockers remain unchanged. No production deployment or Prompt 7 work occurred.


# Week 5 Prompt 7: comprehensive verification, security review and partial push readiness

Review date: 1 December 2026 (Asia/Colombo). Branch: `feature/admin-ui-updates`; committed checkpoint remains `d067699`. Prompt 6 approval is acknowledged. All pre-existing uncommitted Prompt 2-6 work and prior documentation were retained. No merge, pull, reset, commit, push or Week 6 work occurred. The working tree is intentionally uncommitted/unstaged for review.

## Final implementation scope

| Functionality | State at this checkpoint |
| --- | --- |
| Severity/priority | Implemented: independent nullable classifications, strict validation, history, shared version and Admin controls |
| Lists/search/filter/sort/page | Implemented for authorized Admins/original operational complainants; server filtering before pagination, deterministic ID tie breaks and NULL classification ordering |
| Resolution/dismissal/escalation | Implemented: controlled backend transition table, reasons, public resolution outcome, private investigation metadata and terminal states |
| Complaint history | Implemented: chronological Admin-only status/classification/workflow/sanction audit; original complainants do not receive private investigation history |
| Account sanctions | Implemented: shared standalone/linked service, active Admin/target revalidation, complaint-derived target, no-op/stale protection and atomic metadata/history/version/notice writes |
| Sanction history | Implemented: append-only database/application design, restrictive references and complaint linkage; compatibility with existing deactivated accounts corrected in review |
| Complaint/Admin notifications | Implemented: transactional submission/workflow/escalation/account notices, per-recipient event keys, safe previews/navigation and role-change isolation |
| Restricted-account notice delivery | Persistence implemented; suspended/banned accounts cannot access protected notice APIs/UI; no authentication exception or external channel |
| Area Manager complaint access | Intentionally fail-closed; authoritative complaint-to-incident/area relationship missing |
| Area Manager complaint queue/filter/page/details | BLOCKED, not implemented or counted as a pass |
| Rental/payment/messaging history integration | Not implemented without owning teams' verified contracts; missing messaging schema remains a failing external dependency |
| Week 4 maintenance assignment | BLOCKED as documented in `docs/week-4.md`; delivery/vehicle tests do not establish maintenance implementation |

The complete API tables, transition matrix, notification recipient matrix and privacy decisions from Prompts 2-6 above remain applicable, with the sanction-state compatibility/deployment amendment below. No Admin mutation permission was delegated to Area Managers.

## Confirmed findings and fixes

1. **Sanction-state compatibility defect (fixed).** Existing `users.account_status` includes `deactivated`. Existing standalone Admin controls/service allow a deactivated operational account to be suspended or banned, but Prompt 4 history ENUMs originally represented only active/suspended/banned. A synthetic reproduction failed with driver code 1265 at audit insertion; transaction rollback preserved the deactivated account. A separate pending extension now appends the existing state consistently to both account-sanction and complaint-action previous/new status ENUMs. Current source requires the complete compatible schema and fails closed while incomplete. Complaint detail actions now match the established standalone eligibility rule. This adds no restore/unban/expiry policy and does not allow inactive actors to act.
2. **Notification upgrade test damaged fixture identities (fixed).** The old synthetic upgrade simulation removed event keys from the main fixture, weakening later replay evidence. Legacy/partial upgrade verification now uses a dedicated fresh fixture without event support. It preserves every old notice field, read/unread flag and read timestamp. Main notification tests now explicitly assert that each pre-existing event identity is unchanged. No source event keys are removed from the main fixture.
3. **Fixture import safety test failed on populated sanction metadata (fixed).** A users-only copy could violate the users/Admin circular foreign key. Data copy now uses temporary NULL actor pointers only during insert ordering, copies real Admin subtype rows, then restores exact actor metadata and `updated_at` with FK checks enabled throughout data operations. Production/imported-fixture rejection tests remain intact, with an added exact-copy assertion. A fresh synthetic fixture with existing sanction metadata passes; no source records or rate-limiter entries are erased to force a pass.
4. **Additional security evidence.** A new reusable review suite checks hostile SQL search/sort/filter strings, strict mutation payloads/versions, literal HTML-looking content, ownership/history denial, protected evidence headers, the existing JSON/SameSite CSRF barrier, unchanged data after rejected requests and deactivated-target API behavior.

The application/security review found no remaining confirmed high/critical Week 5 issue in the reviewed paths after these fixes. This is a scoped engineering review and regression result, not a penetration-test guarantee or proof that unrelated incomplete modules work.

## Pending migration deployment amendment

All previous numbered and pending extension files remain unchanged by Prompt 7. New file: `schema/extensions/week5_sanction_status_compatibility.pending.sql`.

| Order | Dependency / action |
| --- | --- |
| Base | Reviewed shared users/Admins/areas/complaints/actions/notifications schema; local numbered conflicts at 029-035 remain unresolved |
| 1 | `week5_complaint_classification.pending.sql` after base complaint/action tables |
| 2 | `week5_complaint_workflow.pending.sql` after classification |
| 3 | `week5_account_sanctions.pending.sql` after workflow/classification |
| 4 | **`week5_sanction_status_compatibility.pending.sql`** after account sanctions; extends all four audit account-status ENUMs with existing `deactivated` |
| 5 | `week5_notification_events.pending.sql` after base notifications and before enabling required-notice writers; independent of steps 1-4, so a manifest may install it earlier |

The compatibility migration appends ENUM values without reordering existing values or rewriting historical reasons, actors, statuses, IDs, versions or timestamps. Dedicated upgrade tests seed a known synthetic prior sanction and linked complaint action and compare all user/complaint/action/sanction/notification values before/after. Partial status extension remains unsupported until both tables are consistent. No production number is assigned. All DDL is one-time, implicitly committed and requires a reviewed manifest/backups/target-schema validation and production approval. Required application writers now need **both** complete sanction-state compatibility and notification event support. Reads/classification retain their documented fallback behavior; no startup auto-migration is introduced.

Only newly created/verified synthetic databases on 13307 received schema application. The isolated database used for the compatibility reproduction was also synthetic. No original `equipify` database was selected or modified.

## Security review conclusions

- Authorization: current account status/role is checked before sensitive reads/mutations; actors/targets are revalidated under row locks for writes. Self/protected-role sanctions, banned-to-suspended changes, invalid complaint transitions and stale versions are rejected. Area Manager complaint access remains denied before record/evidence reads regardless of area/category/query clues.
- SQL injection: value predicates use prepared parameters; sort/direction/field names are fixed allowlists. The review HTTP suite verifies hostile search/sort/filter input cannot escape owner scope, execute statements or change users.
- XSS/content: subjects, descriptions, workflow reasons, timeline data and notification previews use text nodes. Notification navigation requires a safe same-origin local URL; explicit valid encoded paths and malicious stored URLs are tested. Evidence remains controlled MIME/size/random filename streaming with sandbox, nosniff and private no-store headers.
- Session/CSRF: existing HttpOnly/SameSite cookies, JSON-only mutations, identity revalidation, session invalidation and generation-based clearing remain. Wrong content-type form mutations are rejected. Human session/account changes cannot restore private data through late UI callbacks. Inactive accounts do not gain notification access.
- Privacy: only Admins receive investigation/sanction history and global complaints. Original operational complainants receive their own complaint/public outcome. Notification bodies exclude names/contact/evidence/private reasons; recipient isolation and role-change visibility are tested. Area ownership is never guessed.
- Atomicity/concurrency: source changes, audit, versions and required notices share transactions/savepoints. Audit/notification failures roll back changes; unique event keys and stale/no-op checks prevent duplicate source-event processing. Retryable DB lock conflicts remain 409, not success. Separate creation requests still create distinct complaints: no creation idempotency contract is invented.
- Credentials/artifacts: review scans candidate files for private-key material, common API/token formats and literal production password assignments without printing secret values. Synthetic `*-Test-Only!42` credentials are intentional, guarded fixture data, not production credentials; production/imported-fixture login rejection is tested.

Three tiny PNG uploads (8x8/1x1/1x1 pixels) already tracked in the pre-existing checkpoint remain unchanged. `.gitignore` does not untrack existing files; none is part of this Week 5 diff. New evidence files, database directories, browser profiles, sessions, `.env`, encryption keys, mail artifacts, logs and PIDs are ignored and are not commit candidates. No cleanup/reset of existing files was performed.

## Test execution and honest failure accounting

All DB tests use the separate instance at `127.0.0.1:13307`, datadir under ignored workspace `tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`. Week 1 schema/source reads use a new isolated Week 3 fixture. Real mail is disabled; offline mail tests explicitly disable native mail and native sendmail profiles. All sanctions use synthetic accounts.

The final result table and verified manual fixture are appended below. Earlier Prompt 2-6 counts/reports are historical evidence, not overwritten by later harness improvements.

Failures retained and corrected during this review: notification upgrade test design; populated-FK fixture import; exact timestamp restoration in its copy assertion; fixture safety re-runs eventually reaching the expected rate limiter (a fresh synthetic fixture was used, without deleting rate-limit history); an ignored area-suite copy initially used the host default encoding for Unicode and was regenerated in UTF-8; its PHP server needed the workspace temp-directory overrides already used by the main runner. Corrected runs are recorded separately. No failed application assertion was removed or marked passed.

**Messaging regression failure remains unresolved:** existing-data, route, discovery and concurrency suites fail with SQLSTATE 42S02 / missing `conversation_participants` on the fully numbered isolated Week 1 installation. This matches the prior Week 4/Week 3 schema dependency and is outside the approved complaint scope. No fake messaging migration/contract was created. Maintenance, authoritative manager complaint ownership and positive area-queue acceptance also remain blocked, not passed.

Native Apache, live SMTP and human browser/screen-reader acceptance are not established by isolated PHP routing or automated Chrome. Their outstanding status is retained explicitly.

## Checkpoint candidate inventory

Include only the reviewed source/tests/docs/unnumbered SQL files listed below. Do not use blanket staging of ignored/temporary artifacts. The inventory includes every current modified and untracked candidate, including new Prompt 2-7 tests and all pending extensions; it is not a claim that these files have been staged.

Modified tracked files (22):

- `backend/controllers/AdminUserController.php`
- `backend/controllers/ComplaintController.php`
- `backend/models/ComplaintActionModel.php`
- `backend/models/ComplaintModel.php`
- `backend/models/NotificationModel.php`
- `backend/models/UserModel.php`
- `backend/routes.php`
- `backend/services/NotificationService.php`
- `backend/tests/complaints_controller_test.php`
- `backend/tests/complaints_security_test.php`
- `backend/tests/complaints_test.php`
- `backend/tests/fixture_login_security_test.php`
- `backend/tests/notifications_frontend_test.js`
- `backend/tests/week1_http_test.php`
- `backend/tests/week1_test.php`
- `backend/tests/week4_fixture.php`
- `frontend/Admin/Complaints & Users/index.html`
- `frontend/Area Manager/Complaints/index.html`
- `frontend/shared/complaints.css`
- `frontend/shared/complaints.js`
- `frontend/shared/notifications.css`
- `frontend/shared/notifications.js`

New files (33):

- `backend/tests/run_week5.ps1`
- `backend/tests/week5_actor_transaction_test.php`
- `backend/tests/week5_area_access_test.php`
- `backend/tests/week5_area_frontend_test.js`
- `backend/tests/week5_concurrency_test.js`
- `backend/tests/week5_frontend_test.js`
- `backend/tests/week5_http_test.php`
- `backend/tests/week5_notification_concurrency_test.js`
- `backend/tests/week5_notification_frontend_test.js`
- `backend/tests/week5_notification_http_test.php`
- `backend/tests/week5_notification_migration_test.php`
- `backend/tests/week5_notification_race_verify.php`
- `backend/tests/week5_notification_test.php`
- `backend/tests/week5_review_security_test.php`
- `backend/tests/week5_sanction_actor_test.php`
- `backend/tests/week5_sanction_compatibility_test.php`
- `backend/tests/week5_sanction_concurrency_test.js`
- `backend/tests/week5_sanction_frontend_test.js`
- `backend/tests/week5_sanction_http_test.php`
- `backend/tests/week5_sanction_race_verify.php`
- `backend/tests/week5_sanction_test.php`
- `backend/tests/week5_test.php`
- `backend/tests/week5_worker.php`
- `backend/tests/week5_workflow_frontend_test.js`
- `backend/tests/week5_workflow_http_test.php`
- `backend/tests/week5_workflow_migration_test.php`
- `backend/tests/week5_workflow_test.php`
- `docs/week-5.md`
- `schema/extensions/week5_account_sanctions.pending.sql`
- `schema/extensions/week5_complaint_classification.pending.sql`
- `schema/extensions/week5_complaint_workflow.pending.sql`
- `schema/extensions/week5_notification_events.pending.sql`
- `schema/extensions/week5_sanction_status_compatibility.pending.sql`

Prompt 7 itself changes the shared test fixture option, legacy notification test split, fixture-login import safety, final review security tests/runner, deactivated sanction compatibility/readiness/UI handling, isolated Week 1 schema setup and this documentation. Previously uncommitted application work outside those corrections is preserved. No production credentials/configuration or old migration was edited.

## Partial GitHub checkpoint readiness

**Assessment: suitable only for a partial Week 5 source checkpoint after the final checks below and explicit user approval to commit/push. Not suitable to label Week 5 complete, enable manager complaint access or deploy migrations.**

Recommended commit message:

```text
feat: add partial Week 5 complaint workflows, sanctions and alerts
```

Suggested body: implement classification, reviewed complaint decisions, immutable sanction history and transactional notices; preserve fail-closed Area Manager access pending authoritative incident ownership; include unnumbered pending migrations and isolated regression coverage. Record the deactivated-account compatibility correction and remaining integration/deployment blockers.

Required Git commands (`branch --show-current`, `status --short`, `diff --stat`, `diff --check`) are run and recorded for review. Note that `git diff --stat` excludes untracked files, so the explicit new-file inventory above is essential. Local tracking points at `origin/feature/admin-ui-updates`; no fetch/pull/live remote comparison was performed. Eventual remote divergence/branch protection must be checked at the separately approved push step. No commit or push has occurred.

Remaining blockers: authoritative complaint-area incident linkage/backfill and manager queue/filter/details/history policy; Week 4 maintenance request/area/scheduling/concurrency contracts; teammate rental/payment/refund/history integration; missing messaging tables/history contracts; migration-number conflicts and shared manifest; production migration review/approval; native Apache; live SMTP; human acceptance/accessibility review. Restricted-account notification delivery remains persistence-only under current access policy.

Stop at Prompt 7. Explicit user approval is required before committing or pushing; Week 6 has not started.


### Prompt 7 final result table

| Final check | Result |
| --- | --- |
| Complaint classification foundation | PASS, 74 |
| Complaint workflow/invalid transitions/reasons/rollback | PASS, 120 |
| Historical complaint/action workflow upgrade | PASS, all pre-existing fields/rows preserved |
| New deactivated sanction compatibility/clean install/partial upgrade | PASS, 19 |
| Sanction/security/history/rollback main suite | PASS, 415 |
| Dedicated notification legacy/partial upgrade | PASS, 30, including exact historical read/unread metadata |
| Notification events/privacy/replay/rollback + original identities | PASS, 198; count includes checks for each baseline event identity |
| New notification process races / recipient verification | PASS, 4 + 3 |
| Sanction process races / persisted history/privacy | PASS, 4 races + 8 checks |
| Sanction actor/target revocation | PASS, 16 |
| Complaint decision races / actor revocation | PASS, 8 + 20 |
| Existing Week 5 classification/workflow/sanction HTTP | PASS, 137 + 98 + 113 |
| Prompt 5 fail-closed ownership/access/reassignment | PASS, 514; positive area queue remains BLOCKED |
| Notification HTTP/unread/navigation/privacy | PASS, 86 |
| New SQL injection/content/evidence/CSRF/deactivated API review | PASS, 66 |
| Fixture login/import/production safety on fresh fixture | PASS, 63; exact imported metadata assertion added |
| Week 1 fresh/upgrade/integration | PASS, 34 numbered migrations, schema-only upgrade, 52 checks; 132 complaint + 39 controller checks |
| Week 1 HTTP / combined sanction/session regression | PASS, 67 / 780 total (includes 663 complaint-session assertions and 102 inactive-account requests; do not double count) |
| Week 3 notifications/delivery backend + HTTP | PASS, 129 + 88 |
| Week 4 delivery/vehicle backend | PASS, 89 + 41 |
| Week 4 resource concurrency | PASS, 14 checks, 22 worker transactions |
| Week 4 delivery + vehicle HTTP, final fresh fixture | PASS, 162 + 116 |
| Area model / registration/scoping HTTP / live-account security | PASS, model suite; 168 + 116 = 284 HTTP; 140 security |
| Notification/session/frontend/link-safety offline | PASS, 73 |
| Offline email validation/templates / disabled native fallback | PASS, 55 + 8; no SMTP possible |
| Automated Chrome: classification/workflow/sanction/manager/notifications | PASS, 32 + 24 + 25 + 39 + 26 = 146 |
| PHP / JavaScript syntax / whitespace | PASS, 120 PHP files + 74 JavaScript files; `git diff --check` |
| Messaging existing-data/routes/discovery/concurrency | FAIL/BLOCKED, all four stop on missing `conversation_participants` / SQLSTATE 42S02; unchanged external schema dependency |
| Positive area-scoped manager complaint queue/details | BLOCKED, authoritative incident ownership absent |
| Maintenance assignment acceptance | BLOCKED, Week 4 contracts/schema absent |
| Native Apache / live SMTP / human acceptance | NOT VERIFIED |

A broadened second delivery HTTP attempt initially reused an already booked fixture and correctly returned a 409 where the harness expected an unused resource. The final delivery/vehicle backend, concurrency and HTTP suites ran on a **new** fixture and passed; no bookings/statuses were reset to force that result. Initial area-copy encoding/temp-dir failures and fixture-import/rate-limit failures are described above. The successful clean runs are separately logged. Messaging failures remain visible, not relabeled as successful tests.

Evidence (all ignored): `tmp/week5-prompt7-final-complete.log`, `week5-prompt7-week1-final.log`, `week5-prompt7-week3.log`, `week5-prompt7-week4-final.log`, `week5-prompt7-http-regression-final.log`, `week5-prompt7-delivery-http-final.log`, `week5-prompt7-area-http-final.log`, `week5-prompt7-fixture-security-clean.log`, `week5-prompt7-email.log`, `week5-prompt7-manual-smoke.log`, and `week5-prompt7-messages.log` / `week5-prompt7-message-routes.log` / `week5-prompt7-message-discovery.log` / `week5-prompt7-message-concurrency.log`. Before-fix compatibility evidence: `week5-prompt7-deactivated-before-fix.log`. Earlier unsuccessful/setup runs retain their original filenames; they are not the final result evidence.

Final browser evidence: `week5-prompt7-browser-classification-final.log`, `week5-prompt7-browser-workflow-final.log`, `week5-prompt7-browser-sanctions-final.log`, `week5-prompt7-browser-area-final.log`, `week5-prompt7-browser-notifications-final.log`. The 320px sanction form screenshot was visually inspected; browser suites exercise 1440/768/390/320px, confirmation/cancel/focus/stale recovery and session clearing. Native Apache is not implied by legacy suite output labels. Area/delivery HTTP copies are ignored and adjust only port/metadata/include base; the corrected area copy uses UTF-8. Real browser automation and screenshot review are distinct from outstanding human acceptance/screen-reader testing.

### Final retained manual acceptance environment

Verified server: **http://127.0.0.1:18087**. HTTP `X-Equipify-Test-Database` on `/frontend/shared/api.js` matches `tmp/week5-active.json` and SQL `DATABASE(), @@port, @@datadir`: **`equipify_week4_test_20261201_101319_42b2fbb7`**, **13307**, workspace datadir **`tmp/review-week4-6828bf7615a443d2a2f2b66ea918cd30/mysql-data`**. Retained PHP PID: **16132**. Fifteen final marker/login/current-role assertions verify the Admin, Customer and Area Manager accounts against this exact server. Do not substitute normal localhost/3306 or `equipify`; later reruns replace the metadata/fixture/PID.

All credentials below are guarded **synthetic fixture credentials**, password **`Week4-Test-Only!42`**. Use separate browser profiles for concurrent roles/Admins; localhost session cookies are shared across ports. Existing fixture records are deliberately in mixed workflow/sanction states after automated testing.

| Role | Login | Account |
| --- | --- | --- |
| Admin | http://127.0.0.1:18087/frontend/Admin/Login/index.html | `admin@week4.test` |
| Peer Admin | Same Admin login | `admin_peer@week4.test` |
| Original customer complainant | http://127.0.0.1:18087/frontend/Customer/Login%20%26%20Register%20Page/login.html | `customer@week4.test` |
| Renting-party complainant | http://127.0.0.1:18087/frontend/Renting%20Party/Login%20%26%20Register%20Page/login.html | `renting_party@week4.test` |
| Assigned Area Manager | http://127.0.0.1:18087/frontend/Area%20Manager/Login/index.html | `area_manager@week4.test` |
| Foreign manager | Same manager login | `manager_foreign@week4.test` |
| Unassigned manager | Same manager login | `manager_scope_99ec6ed3@week4.test` |

Human acceptance steps (not claimed as performed by this automated review):

1. Verify the response marker and metadata first. As Customer open `/frontend/Customer/Complaints/index.html`, submit synthetic complaints against eligible fixture users, optionally attaching a synthetic PNG/PDF. Create separate scenario complaints before sanctioning a shared target; banning a target prevents later submissions against that now-inactive account.
2. As Admin open `/frontend/Admin/Complaints%20%26%20Users/index.html`. Find the complaint and open View Details. Set severity and priority independently, save and reload; clear either to Unclassified and verify persistence.
3. Combine search, category, status, severity and priority filters; sort severity/priority both directions, check NULL placement and page navigation. Confirm empty/error/loading behavior without fabricated records.
4. Open complaint offers Mark Under Review. Review it, reopen and resolve with a public explanation and confirmation. Customer should see the status/outcome/date, not private investigation or sanction history. Resolved offers no reopening/decision controls.
5. Use another reviewed complaint to test Dismiss: cancel first, then provide reason/confirmation. Complaint and evidence must remain; private reason is Admin-only. Use a third reviewed complaint to Escalate, inspect the Escalated filter/queue, then return it to review or resolve/dismiss via permitted transitions.
6. Inspect the chronological Admin history, including classification, status and account snapshots/actor IDs. HTML-looking text must display literally. Owner direct history requests remain denied; unrelated users cannot read another complaint/evidence.
7. On an eligible Under Review/Escalated complaint test Suspend User: target status, mandatory reason, checkbox, Cancel, then Confirm. Reopen: only Ban remains for a suspended target. Ban last with reason/confirmation. Complaint status must remain independent; both sanction history and linked complaint actions persist. Banned offers no further sanctions. Only synthetic targets may be used.
8. Confirm standalone user-management sanctions still work and preserve repeat/no-op behavior. The review also tests deactivated targets through the same established account rules; this does not approve restore/unban/automatic-expiry behavior.
9. Check Admin/peer bells for safe submission and escalation alerts, and the original complainant's bell for Under Review/Resolved/Dismissed/Escalated notices. No names/evidence/subjects/private reasons should appear in previews. Allow up to the existing 30-second poll or reload the authorized page. `View update` opens the appropriate authorized complaints page.
10. Mark one notification and mark all, checking unread count/badge and persistence. Restricted targets cannot open protected notifications after suspension/ban even though generic own-account notices are stored. Do not expect an email or public reading route.
11. Open the same current complaint in two Admin profiles. Save classification/workflow/sanction in one and a stale action in the other: expect 409 and explicit Reload details/review, without duplicate audit/notice or overwritten decision. Retry only a currently allowed action.
12. As assigned, foreign or unassigned manager open `/frontend/Area%20Manager/Complaints/index.html`: expect the ownership-unavailable explanation, disabled controls and no records. Direct list/detail/evidence/history/mutation requests remain 403 even with matching/forged area parameters. No complaint event should leak through manager notifications.
13. At desktop/tablet/390/320px check scrolling to confirmations, native bell dialog, keyboard Tab/Shift-Tab/Escape, focus entry/return and literal text rendering. Hide the tab/log out/change session with requests pending; previous-user details/list/bell content must clear and delayed callbacks must not repopulate it. Human screen-reader/accessibility sign-off remains outstanding.

Safe repeat: use verified isolated 13307; replace only an owned, marker-verified 18087 test server. `backend/tests/run_week5.ps1 -XamppRoot C:/xampp1 -KeepServer` refuses an occupied port, creates fresh synthetic data, runs all current Week 5 suites including the separate legacy upgrade, compatibility and review checks, and retains its own server. Do not rerun one-time seed/upgrade tests against a consumed fixture. Use a fresh fixture for repeated fixture-login/rate-limit or booked-resource tests; do not erase history or rate limits to make assertions pass. Run the five Week 5 browser scripts on a disposable Chrome profile/debug port 19225, then the offline notification frontend suite. Never attach to a personal browser profile or touch normal XAMPP databases/services.

### Final Git and readiness result

The required Git checks confirm branch `feature/admin-ui-updates`, unchanged HEAD `d067699`, **22 modified tracked files + 33 untracked candidate files (55 total)**, no staged paths and a clean `git diff --check`. `git diff --stat` shows tracked changes only; every new test/doc/SQL candidate is explicitly listed above. Candidate secret scanning has no reported private-key/common API-token/production-password matches; this is scoped heuristic scanning, not a promise about unrelated repository history. Ignored artifacts and existing tracked tiny fixture PNGs were reviewed as described above.

**Ready for an explicitly approved partial checkpoint commit/push only.** Preserve the partial-scope commit message above and disclose the Area Manager, maintenance, messaging, integration, migration/deployment and acceptance blockers. This is not a complete Week 5 claim, not production migration approval and not a claim that the four failing messaging suites passed. No files were staged, committed or pushed. Stop here for user review and explicit commit/push approval.
