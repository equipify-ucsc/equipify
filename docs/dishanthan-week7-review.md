# Dishanthan Week 7 — staff profiles, availability and notifications

Developer: S. Dishanthan (24000485), Group 49, UCSC.
Review date: 7 December 2026, Asia/Colombo. Requested period: December 2–8, 2026.

**PARTIAL Week 7. Human acceptance NOT RUN. M2 BLOCKED.** This implements the
independently supported scope; Week 1–6 is not claimed fully complete.

## Review decision - 7 December 2026

**REVIEWED AND CONDITIONALLY APPROVED — PARTIALLY COMPLETE.** The user explicitly
approved the supported Week 7 implementation at `01571c3`, with all documented
limitations and external dependency blockers.

Approved functionality: database-backed Delivery Personnel and Maintenance
Technician profiles; protected profile photos; same-area driver availability
controls with outstanding-assignment safeguards; optional in-app message
notification preferences; existing Admin complaint/escalation alerts; automated
synthetic demo preparation; the reported automated security, model, concurrency,
persistence, browser and regression results; English and Tamil documentation.

**Human manual acceptance remains NOT RUN. M2 remains BLOCKED. Draft PR #27
remains NOT MERGE-READY and must remain a draft.** This is conditional review
approval, not human acceptance or activation approval. Existing implementation,
test evidence and security restrictions remain unchanged. No tests were rerun for
this documentation-only decision; no new test pass is claimed.

All blockers remain: technician availability ownership/scheduling; damage-dispute
and new-delivery-request event/recipient contracts; Week 6 return-delivery
assignment and failed-delivery lifecycle dependencies; unverified completion
deadline and alert-recipient mappings; missing rental prerequisites; migration
number collisions with `origin/dev` at `776ed64`; maintenance workflows,
complaint-area ownership, document aggregation, password-reset deployment
readiness, database deployment compatibility, and every other previously
documented Week 1-6 limitation. No blocked functionality or mapping is activated.

Handoffs remain unchanged: the maintenance workflow/schema owner must supply
area/schedule/hold rules (sole owner unconfirmed); Trimasha's schema needs a
unified migration manifest and rental prerequisites; Vidmantha/Pasindu supply
return/delivery/rental intake contracts; Rangajeewa/Peiris supply claim/dispute/
mediation event boundaries; Rangajeewa owns rental overdue work;
Vidmantha/Rangajeewa retain extension/early-return/review responsibilities;
Peiris retains freelancer payment/invoice and financial workflows. Dishanthan
integrates only approved manager/notification boundaries. Exact contracts and
unresolved ownership remain documented below, in the Week 6 audit and proposals.

Only this report and the integration documentation change to record approval.
No original database changes, production migrations, unapproved migration
reconciliation, deployment or merge into dev/main are authorized.
**Stop after recording approval; await the user's instruction before Week 8.**

## Requirements, Git checkpoint and ownership

The user's attached Week 7 request supplies the page-17 allocation below; the
original 10-Week Completion Plan PDF is not present, so it was not independently
verified. Started clean at `2b95e3a` on existing `feature/admin-ui-updates`, equal
to `origin/feature/admin-ui-updates`. Refreshed origin: `origin/dev` remains
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`, already an ancestor at the starting
checkpoint. The final fetch advanced dev to `776ed64`; the schema-only integration
blocker is detailed below. Existing Draft PR #27 into dev is the sole destination.

Read the existing staff models/controllers, shared roster detail utility, profile
photo pipeline, delivery assignment/area locks, notifications/messages/complaints,
routes and migrations; reviewed integration, Week 4–6, manual and database notes.
The requested `docs/dishanthan-week1-5-review.md` does not exist; the actual
`docs/week1-5-github-review.md` was used. Existing detail APIs already supplied
same-area staff fields and View opened a minimal dialog. This work replaces that
staff View interaction with a full profile page; unrelated coming-soon sections
remain unchanged. No duplicate staff model/controller or notification framework.

| Assigned task | Status | Actual result |
| --- | --- | --- |
| Delivery Personnel View Profile | COMPLETE for supported data | Full same-area page, protected photo, contact/licence/account/availability/registration fields, real bounded delivery list, assignment vehicles and stored delivery history counts |
| Maintenance Technician View Profile | COMPLETE for supported profile | Same-area page, photo/contact/account/availability, real bio/experience/specialization and category mappings; qualifications and assignment/history sections explicitly unavailable |
| Replace corresponding coming-soon interfaces | COMPLETE | Both roster View buttons navigate to the shared full Staff Profile page with fixed roster Back links; no profile editing permission |
| Staff availability toggles | PARTIAL | Approved driver policy implemented; technician writes remain blocked on authoritative maintenance holds/policy |
| Admin system/dispute alerts | PARTIAL | Existing real new-complaint/escalation notices retained, exercised and populated; damage disputes and other undefined system event categories unavailable |
| Area Manager new delivery request alerts | BLOCKED | No durable intake event or approved area recipient policy; no assigned_by inference or synthetic success |
| Notification preferences | COMPLETE for approved minimal scope | All seven existing notification roles can save their own optional in-app new-message preference; no other categories/channels are configurable |

Dishanthan's new contributions: full staff profile UI, safe scoped photo adapters,
role-consistency fixes, real profile activity/category reads, approved driver
availability API, preference persistence/UI and message-event filter, isolated
preparation, tests and documentation. Prior authentication, registration, staff
reads, photo storage, assignment lifecycle, message transactions, complaint event
alerts, bell/inbox and previous test harnesses were reused, not claimed as new.

## Approved policy and schema boundary

The user explicitly approved both proposals on 7 December:

- “Approve driver policy; keep technician writes blocked.” Active Area Managers
  may switch active same-area drivers between existing `available`/`unavailable`
  values only with no `pending`/`assigned`/`in_transit` holds. No busy override,
  staff self-edit, suspension/banning or assignment cancellation is granted.
- “Approve minimal message preference proposal.” Only optional `message` notices
  on `in_app`, default enabled, for the seven existing notification roles. Other
  alerts/history/unread state and all authentication/sanction behavior are unchanged.

See approved proposals D/E in [database-change-proposals.md](database-change-proposals.md).
The namespaced [extension](../schema/week7_notification_preferences.sql)
was applied **only to disposable isolated databases**. It creates
`notification_preferences(user_id,category,channel,enabled,version,updated_at)`;
composite primary key `(user_id,category,channel)`, user FK (preference-only
ON DELETE CASCADE), allowlisted category/channel/enabled checks. It adds no
columns to users, deliveries or notifications and does not backfill history.

Missing row returns enabled, version 0, source `default`; first saved row has
version 1. Existing saved no-op with current version retains its version. Stale
versions return 409. Missing/partial extension reports preferences unsupported;
existing message notices continue with their prior behavior. Fresh/legacy
installation and incomplete-primary-key behavior were tested. Production target
inventory/migration ledger, backup and rollout remain a separate approval.
Rollback first disables filtering and archives preference settings; never delete
notifications, messages or accounts to roll back this feature.

## Profile and availability implementation

Existing GET `/area-manager/delivery-personnel/{id}` and
`/area-manager/technicians/{id}` remain the profile APIs. Both validate identifiers,
require a current active Area Manager with a current active assigned area, and
query that area rather than registration owner or request-supplied area. Model
queries now also reject stale subtype rows whose user/actor role changed.

Returned staff data is allowlisted SQL: IDs, name/contact/area, licence or real
technical fields, account/availability and `users.created_at`. The latter is
labelled account registration time, not an invented appointment date. NIC,
address, password hash, reset token, restriction reason, private documents and
stored filesystem photo path are not returned. `has_profile_photo` is a boolean.

New scoped photo GETs reuse `ProfileController::streamAuthorizedPhoto()` after
the staff controller authorizes the exact user. Existing upload validation,
stored-path allowlist, realpath containment, symlink/MIME checks, private no-store,
sandbox and nosniff headers remain shared with own-profile photos. Missing/invalid
photos return 404 and the UI displays its neutral placeholder. Same-area read
permission does not grant photo upload or profile editing.

`DeliveryModel::staffActivity()` queries only the staff member's current manager
area: actual delivered/cancelled counts, current pending/assigned/in-transit count,
and the first ten current records with real reference/schedule/vehicle plate.
The UI labels the limit and links to the full delivery board. Vehicles are
assignment vehicles, not a permanent staff-to-vehicle relationship. Counts are
logistics history, not ratings/earnings/rental completion or Week 8 analytics.
No equipment/rental FK is invented. Technician service categories use the existing
mapping table, including a label for inactive catalogue mappings.

The driver availability transaction locks the active area first, then revalidates
the manager, locks target user/subtype, checks the expected previous state, and
checks **all** outstanding delivery holds for that driver, including future
reservations and unresolved trips. It then writes only `availability_status`.
Area serialization and target user locks coordinate with assignments and sanctions.
Failed/nested writes roll back; conflicts return 409. `busy` stays untouched.
The profile button is disabled for known holds, inactive accounts or busy status;
the server independently repeats every check. Successful labels appear after
server confirmation; network/conflict errors retain the prior state and offer
profile refresh. Roster reload/back navigation reads the same stored status.

## API and authorization changes

| Method | Endpoint | Access and behavior |
| --- | --- | --- |
| GET | `/area-manager/delivery-personnel/{id}/photo` | Current active Area Manager, exact same-area driver, protected read only |
| GET | `/area-manager/technicians/{id}/photo` | Same checks for technician |
| PUT | `/area-manager/delivery-personnel/{id}/availability` | Approved manager policy; JSON `{availability_status,expected_status}`; only available/unavailable |
| GET | `/notification-preferences` | Current active session user, seven existing notification roles; own message/in_app preference only |
| PUT | `/notification-preferences` | JSON `{category:"message",channel:"in_app",enabled:boolean,expected_version:integer}`; session user only; extra fields rejected |

These are five reviewed route additions. Two are scoped adapters for the already
authorized staff profile read; the driver write and preference policy were
explicitly approved above. No technician availability, messaging role expansion,
Admin restoration bypass or extra alert category was registered.

`frontend/Area Manager/Staff Profile/` reuses the existing shell/navigation/session
guard and API helper. Every returned field uses `textContent`. It provides loading,
no current assignments, missing fields/photo, invalid ID, not-found/denied and
retry/error states. API session versions, request generations, hidden-page cleanup,
pagehide and back/forward reload guard prevent delayed data being shown after
logout/account switching. Notification preference UI is shared by real full inbox
pages, with loading/unavailable/retry/save/error feedback and no localStorage
preference database. Checkbox state is committed in the UI only after server
success, and prior state is restored on failure.

## Notification event contracts

Existing `ComplaintModel::insert()` emits `complaint:{id}:submitted` to current
active Admins. `ComplaintActionModel` escalation emits
`complaint:{id}:version:{version}:escalation` to those Admins. Both remain in their
source transaction, using existing unique `(user_id,event_key)` deduplication,
generic preview and authorized complaint-page link. Recipient-only reads/counts,
mark-one/mark-all, replay, rollback and role revocation remain in force. These
complaint escalations are **not** rental damage disputes or overdue-rental events.
No document/security/operational-error notification was invented from an audit
candidate. Inbox subtitles were corrected to stop claiming absent producers.

For actual messages, `MessageModel::insert()` already locks all participant users
in numeric order, validates current membership/roles and locks the thread. New
`NotificationService::messageSent()` reads that recipient's preference with a
current lock inside the same transaction, then emits or suppresses only the new
`message:{message_id}:sent` notice. Preference writes lock the user then preference,
so message/preference races serialize. Opt-out never deletes a message, old notice,
read marker or unread conversation. Retrying an already committed message does
not retroactively create a suppressed notice. Failure of an enabled notice still
rolls back the new message. Admin/Area Manager may save the preference as approved,
but they do not gain messaging participation beyond the existing role policy.

## External dependencies and M2

| Dependency | Required authoritative handoff | Responsible member / boundary |
| --- | --- | --- |
| Technician availability/assignments/history | Durable maintenance request, technician/current-area ownership, schedule/active holds, legal states and override/release rules | Maintenance workflow/schema owner must supply the contract; no sole owner identified in the supplied Week 7 allocation. Dishanthan integrates manager controls after approval |
| Damage dispute Admin alert | Latest dev defines `damage_claims.claim_id` and a `disputed` state, but its rental FK parent, runtime event/service/version, eligible Admin/mediator policy, authorized detail link and rollback contract are still missing | Trimasha supplied schema; Rangajeewa's return/inspection/claim source and Peiris's mediation/financial boundary must provide the actual committed event |
| New delivery request manager alert | Durable request/delivery link, verified area/destinations, request kind, committed creation event, explicit multiple/no-active-manager recipient/handover rules | Vidmantha's return/customer/driver source; Pasindu's rental IDs/intake; Dishanthan consumes approved logistics event. `assigned_by` is not substituted for current ownership |
| Rental overdue/reminder/escalation alert | Actual rental/extension/early-return/overdue transitions, worker event identity and approved recipient/action links | Rangajeewa; separate from delivery grace policy |
| M2 extension/payment/refund/reviews | Real durable extension/early-return responses and payment/refund boundaries | Vidmantha and Rangajeewa; no local substitute states or formulas |
| M2 freelance completion/payment/invoice | Real job/payment/commission/invoice contracts and removal of freelancer mocks | Peiris; not taken over here |

For dispute notification integration, the proposed service handoff is a committed
`disputeCreated(dispute_id,event_id)` / `disputeEscalated(dispute_id,event_id)`
operation (names illustrative, **not implemented APIs**) inside the source PDO
transaction, with current authoritative recipient authorization. The producer must
provide durable FK-compatible identity, event deduplication key, authorized local
route and generic preview fields; private evidence/financial values must stay out
of previews. Delivery intake has the exact missing API/field/rule checklist in
[the Week 6 audit](dishanthan-week6-review.md). No runtime source arrived in dev; the final refresh added schema definitions only.

Remaining Week 1–6 blockers are preserved: returns/failure lifecycle, completion
deadline and current delivery alert owner, maintenance ownership/schedules,
complaint-area ownership, document aggregation, password-reset deployment readiness,
target database compatibility and human acceptance. The 30-minute delivery grace
is still implemented/tested; both unverified mappings stay disabled.

**M2 is BLOCKED and has not passed.** No complete authoritative rental state path,
extension, overdue late fee and damage dispute workflow is integrated for the
required scripted milestone. Passing this staff/notification work does not prove
the group milestone. No Week 8–10 analytics or other members' logic was started.

## Isolated preparation and manual review

Run `& backend/tests/run_week7.ps1` to prepare/reuse the environment, or add
`-Test` for model/race/HTTP tests. `-Fresh` creates a new disposable fixture without
dropping old databases. A workspace-owned MySQL on loopback **13307** is required;
this session reused and verified it. PHP server **18107** readiness and fixture
marker are checked. It stops only its recorded matching PHP fixture server and
refuses an unknown service. Mail is disabled. The original database is untouched.

The existing Week 6 seeder supports an allowlisted `--week7` metadata destination
to reuse logistics preparation without overwriting the Week 6 demo. The Week 7
seeder verifies database name, port and datadir, then adds only supported staff,
approved preferences and real complaint workflow events. The review environment
contains two areas, three managers, six drivers, four actual technicians, 42
standalone delivery records, two synthetic avatar PNGs, three complaints with
one actual escalation, read/unread Admin notices and different saved/default
preferences. Profile photos live only in ignored per-fixture `tmp/week7-storage`.
No real person/photo, rental, damage dispute, payment or intake event is fabricated.
Reuse preserves the synthetic accounts/settings and does not recreate notices.

| Review location | URL |
| --- | --- |
| Admin login | http://127.0.0.1:18107/frontend/Admin/Login/index.html |
| Area Manager login | http://127.0.0.1:18107/frontend/Area%20Manager/Login/index.html |
| Drivers | http://127.0.0.1:18107/frontend/Area%20Manager/Delivery%20Personnel/index.html |
| Technicians | http://127.0.0.1:18107/frontend/Area%20Manager/Maintenance%20Technicians/index.html |
| Driver profile | http://127.0.0.1:18107/frontend/Area%20Manager/Staff%20Profile/index.html?type=delivery-personnel&id=6 |
| Free driver toggle | http://127.0.0.1:18107/frontend/Area%20Manager/Staff%20Profile/index.html?type=delivery-personnel&id=13 |
| Technician profile | http://127.0.0.1:18107/frontend/Area%20Manager/Staff%20Profile/index.html?type=technicians&id=15 |
| Admin inbox/preferences | http://127.0.0.1:18107/frontend/Admin/Notifications/index.html |
| Manager inbox/preferences | http://127.0.0.1:18107/frontend/Area%20Manager/Notifications/index.html |

IDs above are checked against `tmp/week7-fixture.json` for this fixture; the View
buttons always use actual returned IDs. Synthetic logins (only disposable data):
`admin@week4.test`, `area_manager@week4.test`, `manager_foreign@week4.test`,
`delivery_personnel@week4.test`, `tech_local@week7.test`.
Password for each: `Week4-Test-Only!42`. Select the matching portal.

Five-minute checklist; user records the result, **all human results NOT RUN**:

| Minute | Action and expected result | PASS / FAIL / BLOCKED |
| --- | --- | --- |
| 1 | Log in as local Area Manager; open Drivers, search a name and filter availability; click View. Expect real contact/licence/area/photo and current trip/history, Back returns to roster. Active driver's toggle disabled. | NOT RUN |
| 2 | Open free driver #13; toggle availability, refresh, Back/reopen. Expect persisted value; account/licence/assignments unchanged. No outstanding driver can be made unavailable. | NOT RUN |
| 3 | Open technician #15 from the roster. Expect real technical fields/category/photo; assignments/history/qualifications unavailable, no technician write toggle. Try literal-text peer technician. | NOT RUN |
| 4 | Open Manager Notifications; change new-message preference and refresh. Expect persisted checkbox; existing notices unchanged. Log in as Admin and open Notifications: real new/escalated complaint notices, safe links and read controls. | NOT RUN |
| 5 | Log out and log in as foreign manager. Expect only foreign-area staff. Open local profile URL and use browser Back/Forward: no prior-area profile/details. | NOT RUN |

Unsupported damage-dispute, new-intake and technician-write demos are **BLOCKED**,
not successful manual cases. Automated screenshots are ignored local artifacts
under `tmp/week7-browser-*`; no human result is inferred from them.

## Automated evidence and changed files

Commands and actual results are recorded here; overlapping suites must not be
summed. Tests use only synthetic isolated data; rollback-trigger errors are
intentional. No application assertion was removed to conceal a defect.

| Command / suite | Actual result |
| --- | --- |
| `php backend/tests/week7_model_test.php` with isolated port | 33 passed: legacy default/migration/partial-schema behavior, message filtering/replay, operational notice preservation, read state, outer rollback, notification failure rollback, driver state/hold/eligibility/role cases |
| `node backend/tests/week7_race_test.js` after model suite | 4 real multi-process races + 5 persisted assertions passed: competing availability writes, assignment versus toggle, competing preference versions and preference versus message |
| `php backend/tests/week7_http_test.php` | 320 passed: both profiles, authorized photos, path rejection, roles/areas/IDs, fields, driver writes/holds, seven-role preference persistence/validation, notices/counts and account revocation |
| `node backend/tests/week7_browser_test.js` | 38 passed: real View navigation, protected photos/fallback, four widths, server-confirmed toggle persistence/failure recovery, technician unavailable sections, literal XSS, preference saves/reload/failure recovery, Admin notices, delayed logout/account switching and Back/Forward |
| Existing Week 6 runner | 216 API/model/security + 21 contract-evidence checks passed; mappings remain disabled |
| Existing Week 6 grace/database/races | 39 policy + 33 database + 3 process + 3 persisted checks passed |
| Existing Week 4 runner | 89 backend / 41 vehicle / 14 process-race / 162 HTTP / 116 vehicle HTTP / 63 fixture-safety passed |
| Existing Week 1 runner | 37 fresh migrations and legacy upgrade; 132 complaint / 39 controller / 52 integration / 67 Apache/API checks passed |
| Week 3, offline mail and shared session/dashboard | 129 / 55 / 8 / 12 / 8 passed |
| Existing lightweight notification/session suite | 73 passed after supplying the DOM adapter's missing standard URLSearchParams, location.search and interval primitives; no application assertions changed |

Week 5 runner, final Chrome regression and final syntax/whitespace/secret-scan
results are appended at the final checkpoint after they finish.

Initial failures were investigated: the new profile SQL had unescaped empty-string
quotes (fixed before the passing runs); the model harness needed explicit model
imports and a temporary user FK index before its partial-PK simulation; the HTTP
revocation expectation was corrected to 401 after the preceding 403 had deliberately
cleared that session; the browser toggle assertion now waits for the real mutation
response before checking the confirmed value. The old lightweight suite's missing
browser primitives were fixed in its adapter, not in production code.

Production changes: existing staff/profile/notification controllers and models,
DeliveryModel staff activity, MessageModel event call, NotificationService,
five route adapters, shared notification UI/CSS, staff View handlers and new
Staff Profile page. Tooling: reused Week 6 seed destination, Week 7 preparation
and runner, model/HTTP/worker/race/browser tests. Schema: one approved namespaced
preference extension. Docs: this report, integration/manual/database/security/route
notes. No temp storage, logs, database files, sessions or private credentials belong
in the commit.

## Learning notes — English and தமிழ்

Staff View navigates with a staff ID/type. The page sends GET through
`EquipifyApi`; the Router checks role/current account. The controller gets the
manager's area from the session and asks the model for that exact staff member.
The model runs parameterized SQL and returns only allowed fields. The controller
sends `{success:true,data:...}` JSON. The page renders text safely; it cannot
grant access by changing the ID or area in the URL.

தமிழ்: View அழுத்தும்போது staff ID உடன் profile பக்கம் திறக்கும். GET request-ஐ
controller பெறுகிறது. Login செய்த manager-ன் area-வை server சரிபார்க்கிறது.
Model database-இல் அந்த area-க்குரிய staff தகவலை மட்டும் எடுக்கிறது. JSON பதிலை
JavaScript `textContent` மூலம் காட்டுகிறது. URL ID மாற்றினாலும் வேறு area தகவல்
கிடைக்காது. Password, reset token, private document போன்றவை அனுப்பப்படுவதில்லை.

Driver toggle sends PUT with the requested status and previously read status.
The model checks active account/area/holds again while holding transaction locks.
A transaction commits all intended writes or rolls them back. A competing change
causes a conflict rather than silently overwriting the newer state. The UI waits
for success before changing the displayed value; refresh reads the database.

தமிழ்: Toggle என்பது account suspension அல்ல. `available` அல்லது `unavailable`
மட்டும் மாற்றலாம். Delivery reservation இருந்தால் server மாற்றத்தை மறுக்கும்.
Transaction மற்றும் locks இரண்டு requests ஒரே நேரத்தில் வந்தாலும் assignment-ஐ
பாதுகாக்கின்றன. Save தோல்வியுற்றால் பழைய நிலையே இருக்கும். Refresh செய்த பிறகும்
நிலை நீடிப்பது database persistence; browser localStorage சேமிப்பு அல்ல.

Notification preferences belong to the session user. Only future optional message
notices are filtered. The actual message, mandatory existing alerts and history
remain. Event-driven notifications run at the source transaction, not on page
polling. An event key gives the same event a stable identity: idempotent retries
do not create duplicate notices. Numeric user lock order and version checks make
concurrent preference/message operations deterministic in their commit order.

தமிழ்: Preference என்பது தற்போதைய user-க்கே உரியது. Message notification-ஐ off
செய்தாலும் message அழியாது; complaint/delivery alerts மற்றும் பழைய notification
history மாறாது. Event key ஒரே நிகழ்வை மீண்டும் அனுப்பும்போது duplicate உருவாகாமல்
தடுக்கிறது. Automated tests code/API/browser நடத்தையைச் சோதிக்கின்றன. நீங்கள்
நேரடியாகச் செய்து உறுதி செய்வதே human manual acceptance; அது இன்னும் NOT RUN.

## Final dev refresh and migration-integration blocker

The required final fetch found new `origin/dev` **776ed642ef17e8a8e5b6e87ca140b84058942329**, PR #25 merging Trimasha's b63a1ae/ce0ec08. Reviewed all nine schema additions against the starting dev and current branch: equipment blackouts, maintenance requests/photos, rental agreements, handover codes, inspections/media, damage claims and rental change requests. There are no new controllers, services, workers, routes or runtime notification producers in this merge.

The new maintenance definition supplies request_id, assigned_to, assigned_by and lifecycle timestamps, but still lacks authoritative operational area and start/end scheduling. Its assigned_by comment explicitly means latest assignment actor, not verified current area ownership. It does not define a safe availability override or hold policy. Technician writes therefore remain blocked; no staff-area inference was added.

The damage-claim definition now supplies **claim_id**, rental_id, statuses submitted/accepted/disputed/settled, dispute_reason, settled_by and timestamps. This advances the schema proposal; it does not provide a committed dispute event, retry/version contract, active-recipient rule or authorized working detail API. Agreements, codes, inspections, claims and change requests reference **rentals**, which is still absent from integrated dev. Rental change request schema is not a return-delivery intake contract. None establishes delivery completion deadline/current manager or failed-delivery events.

A blind merge would add conflicting numbered migrations (029/030/034/035/036/037 already have different meanings on this branch); existing glob-based fresh installers would attempt teammate FK-dependent tables before the missing rental schema. This is a significant shared-schema/migration-ledger integration, not a safe Week 7 profile fix. The nine originals remain intact on origin/dev; none was overwritten, renumbered, imported to the runnable migration sequence or executed. All independent Week 7 source work remains on feature/admin-ui-updates. **Dev integration is deferred pending an owner-approved unified manifest, authoritative rental prerequisite and isolated fresh/legacy upgrade proof.** Draft PR #27 is not merge-ready and no claim of testing a combined latest-dev schema is made. See proposal F in database-change-proposals.md. No production rollout is authorized.

## Final automated checkpoint

- Week 7 final `run_week7.ps1 -Test`: **33 model**, **4 process races + 5 persisted assertions**, **320 HTTP/security** passed; idempotent preparation reused accounts/settings/photos/notices.
- Week 7 actual Chrome: **38 passed**, zero uncaught errors; artifacts `tmp/week7-browser-1796633813048/` and `tmp/week7-browser-results.json`. Desktop/mobile profile screenshots were visually inspected; local SVG shell icons were added for the new page's offline header.
- Week 6 Chrome: **30 passed**; Week 4 Chrome: **47 passed**; all five Week 5 Chrome suites: **35 + 24 + 29 + 26 + 39 = 153 passed**. Each used real isolated PHP APIs; only the disposable debug-port string and cosmetic external CDN blocking were selected for the browser harness.
- Week 5 complete runner passed **74/120/19/415/30/198** backend groups, legacy upgrade, all notification/sanction/version/actor races, and **137/98/113/514/86/66** HTTP/security groups.
- Syntax: **176 PHP**, **118 JavaScript** and Week 7 PowerShell runner passed. `git diff --check`, source conflict-marker and private-key/provider-token pattern scans passed. These counts describe this feature branch's supported schema, not a reconciled latest-dev migration set.
- The runner's first combined attempt treated the model test's intentional notification-error stderr as a PowerShell error; expected test errors now go to an ignored dedicated log while exit-code failures still stop the runner. The final combined run passed.

No application assertion was disabled or changed into a pass. Human acceptance, deployment compatibility, unsupported module tests and full M2 remain **NOT RUN/BLOCKED**, not successful or skipped application assertions.


## Local schema layout refactor - 7 December 2026

The user authorized local-only relocation of the seven existing unnumbered SQL additions into the original schema root. Filenames, SQL bytes, dependency order and pending/isolated approval status are preserved; no migration number is assigned. Existing tests/tools now explicitly load schema/week*.sql. Normal setup still selects only [0-9][0-9][0-9]_*.sql and must never scan all root SQL. See [schema loading rules](../schema/README.md) and [relocation evidence](schema-consolidation-review.md). All previous Week 1-7 approval boundaries, security restrictions, human acceptance NOT RUN, M2 BLOCKED and PR #27 NOT MERGE-READY remain unchanged. This relocation is local and uncommitted; no original database/production work, push, PR update or Week 8 work is authorized.
