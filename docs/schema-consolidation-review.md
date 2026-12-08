# SQL consolidation and local layout review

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

## Current-request verification checkpoint (8 December 2026)

The relocation and reference edits described below were already present when
this request started. This pass preserved them and independently rechecked the
SQL ownership, history, numbered-file identity and local `origin/dev` collisions
at `4bcc186`. No further SQL folding or file removal was safe or performed.
No numbered migration or pending execution policy was changed.

A new owned MariaDB instance was initialized under workspace
`tmp/master-review-db-*/mysql-data`, bound to loopback port 13307. Only synthetic
databases were used; `000_create_database.sql` and the original database were
not run or modified. Current logs use `tmp/schema-review-current-*` and are
separate from the earlier evidence below.

New results confirmed in this pass:

- Schema contracts including HTTP denial: **132 passed**, covering numbered
  identity/exclusion, fresh setup, legacy upgrade/data preservation, dependency
  order, columns, indexes, foreign keys, CHECKs, triggers and duplicate rejection.
- Week 1 database regression: **37 ordered migrations**, fresh and legacy
  installation, **132 complaint / 39 controller / 52 integration checks** passed.
- Week 3: **129 passed**; area model persistence/uniqueness/status checks passed.
- Week 4 supported runner: **89 backend / 41 vehicle / 14 process concurrency /
  162 HTTP / 116 vehicle HTTP / 63 isolation checks** passed.
- Week 5 standalone suites: **74 classification / 120 workflow / 19 sanction
  compatibility / 415 sanction / 30 notification upgrade / 198 event checks**
  passed; workflow legacy preservation also passed. The supported runner also
  passed notification/sanction/classification/actor process races and **137 /
  98 / 113 / 514 HTTP/security groups**. Its final notification HTTP and review
  security groups were not confirmed in this pass: the command session and
  temporary database process ended before a complete runner result was captured.
  Earlier full-run results below remain historical evidence only.
- Week 6 fresh runner: **216 model/HTTP and 21 contract checks** passed;
  separate grace policy **39**, late-event database **33**, and **3 process /
  3 persisted late-alert race checks** passed. Its default
  late-demo configuration remains blocked, as do return/failed integration.
- Week 7 fresh runner: **33 model / 4 process races / 5 persisted race /
  320 HTTP/security checks** passed.
- Messaging: **15 metadata cases and 15 specialized legacy upgrade checks**
  passed. This supersedes the earlier datadir-related BLOCKED result below:
  the new isolated instance satisfies the existing guard without changing it.
- `git diff --check` passed; all 38 numbered SQL files remain unchanged.

Initial setup attempts are retained in logs: the database service was initially
absent, Week 1 initially lacked an explicit isolated Week 3 source, and a direct
Week 7 race invocation initially referenced stale metadata. The fresh setup and
supported runners resolved those prerequisites. The current Week 1 Apache
runner remains **blocked at configuration validation** (`DocumentRoot must be
a directory`), despite the generated path matching the workspace. No guard or
assertion was weakened. Earlier Apache/browser results below are historical,
not newly reproduced results. No standalone Week 2 suite or new browser run is
claimed. Full combined-dev upgrade and human acceptance remain unverified.

Git at this checkpoint: branch `feature/admin-ui-updates`, HEAD `7b556db`,
31 modified tracked files, seven old-path deletions and ten untracked files;
all were already present at entry. This pass updates this existing report only.
No commit, push, merge, fetch, PR update or Week 8 work was performed.

Review completed: 8 December 2026, Asia/Colombo.
Branch: `feature/admin-ui-updates`; starting HEAD: `2d83e40`. Final observed HEAD: `7b556db` (a separate documentation-only commit, not created by this task).
Scope: the user's local relocation request followed by functional consolidation
review. **No commit, push, merge, PR update, production migration or Week 8 work.**

## Decision

**No SQL definitions were folded into previously applied numbered migrations.**
All seven separate upgrades are still required under the existing history and
pending/isolated execution policy. They are not duplicate CREATE definitions.
Rewriting old CREATE files would change fresh setup, fail to upgrade already
installed tables and conflict with existing ADD/CREATE scripts. The user has not
approved that history rewrite or a change to pending execution policy.

Safe local work completed: seven byte-identical files were relocated to the
original schema root, references were updated, numbered-only loading rules were
documented, and isolated fresh/legacy/constraint/regression checks were run.
No applied migration number, SQL statement, business rule or approval status changed.

## Before and after structure

At approved checkpoint `2d83e40`:

```text
schema/
  000_create_database.sql ... 037_create_wishlist_items.sql
  dump/jobs_and_bids.sql
  extensions/
    week4_delivery_personnel_assignment.sql
    week5_account_sanctions.pending.sql
    week5_complaint_classification.pending.sql
    week5_complaint_workflow.pending.sql
    week5_notification_events.pending.sql
    week5_sanction_status_compatibility.pending.sql
    week7_notification_preferences.sql
```

Current local result, already the starting layout for the consolidation follow-up:

```text
schema/
  000_create_database.sql ... 037_create_wishlist_items.sql   # unchanged
  week4_delivery_personnel_assignment.sql
  week5_account_sanctions.pending.sql
  week5_complaint_classification.pending.sql
  week5_complaint_workflow.pending.sql
  week5_notification_events.pending.sql
  week5_sanction_status_compatibility.pending.sql
  week7_notification_preferences.sql
  README.md                                                 # loading/ownership rules
  dump/jobs_and_bids.sql                                    # unchanged, optional
```

The only schema subdirectory is `dump`. No replacement extension folder was
created. No required SQL file was deleted: seven old paths became seven root
paths. There are still 38 numbered root SQL files including 000, seven explicitly
loaded root additions and one optional dump: **46 SQL files in total**.

| Old path | New path | Consolidation outcome |
| --- | --- | --- |
| `schema/extensions/week4_delivery_personnel_assignment.sql` | `schema/week4_delivery_personnel_assignment.sql` | Keep separate upgrade; do not rewrite 035 |
| `schema/extensions/week5_account_sanctions.pending.sql` | `schema/week5_account_sanctions.pending.sql` | Keep separate history table/audit/triggers |
| `schema/extensions/week5_complaint_classification.pending.sql` | `schema/week5_complaint_classification.pending.sql` | Keep upgrade affecting 031 and 032 |
| `schema/extensions/week5_complaint_workflow.pending.sql` | `schema/week5_complaint_workflow.pending.sql` | Keep upgrade affecting 031 and 032 |
| `schema/extensions/week5_notification_events.pending.sql` | `schema/week5_notification_events.pending.sql` | Keep event-key/index upgrade after 033 |
| `schema/extensions/week5_sanction_status_compatibility.pending.sql` | `schema/week5_sanction_status_compatibility.pending.sql` | Keep existing-history compatibility upgrade |
| `schema/extensions/week7_notification_preferences.sql` | `schema/week7_notification_preferences.sql` | Keep distinct preference table, explicitly isolated |

Old paths in this table are historical evidence, not runtime load references.
The empty old directory was removed using a non-recursive empty-directory removal.

## Migration history and normal execution

The original repository puts `NNN_verb_object.sql` directly in schema and optional
data under dump. It explicitly documents append-only migration history. `001`
originates in `fa4ba7a`; `031`–`035` have history in `872dacb` and `e1c2757`.
The isolated additions were committed/used at `ccf1299`, `2a36295` and `01571c3`.
No original target ledger was inspected or altered; source and isolated upgrade
evidence are sufficient to reject silently rewriting those identities.

Normal loaders continue selecting **only** `[0-9][0-9][0-9]_*.sql`, with 000
handled separately. Every `week*.sql` file is excluded, including the preference
file without `.pending` in its name. No `schema/*.sql` wildcard or recursive SQL
discovery was introduced. Root presence is not production authorization.
README now makes that distinction explicit. All seven SQL headers/restrictions
are unchanged. Default/partial-schema feature gates remain unchanged.

`prepare_isolated_review.php` retains its same six-file explicit list and order;
its paths and manifest entries now point directly into schema. It still does
not install Week 7 preferences automatically. Week 4/5/6/7 fixtures and the
Week 7 seeder retain their original explicit subsets/order. Existing legacy
tests still exercise absent/partial schemas rather than pretending every table
is already upgraded. No production runner was executed.

Folding into old files while keeping separate scripts would cause duplicate
column/table/index errors on fresh installs. Removing separate scripts instead
would strand old installations; editing fixtures to assume the new baseline
would conceal that loss of upgrade coverage. Even wrapping old numbered SQL in
new session-variable conditions would rewrite history and change policy.
None was done. Duplicate CREATE/ADD execution is tested as an error, not hidden
with broad IF NOT EXISTS or ignored exceptions.

## Statement-by-statement functional ownership

All 45 root SQL files were inventoried and instantiated in the existing isolated
install path: **37 CREATE TABLE, 15 ALTER TABLE, two CREATE TRIGGER and one database
creation definition**, plus separate reference-data setup. The existing 000
statement targeting equipify was never run; tests create randomly named disposable
databases instead. Optional dump INSERTs are not part of schema installation.
There are **no duplicate root CREATE TABLE object names**.

The effective complete isolated schema was inspected through information_schema:
**37 tables, 320 columns, 129 distinct indexes, 61 foreign keys, 29 CHECKs and two
triggers**. Metadata only is recorded in ignored
`tmp/schema-consolidation-inventory.json`; source-object inventory is in
`tmp/schema-consolidation-source-inventory.json`. These describe this branch's
reviewed schema, not a combined origin/dev schema or original database.

### Delivery assignment and 035

The single ALTER adds nullable `scheduled_end_at`, unsigned `assignment_version`
default 0, `idx_deliveries_personnel_window` on personnel/status/start/end and
`chk_deliveries_assignment_window` enforcing an end only after a non-null start.
These belong functionally to deliveries in 035, not to delivery_actions. Legacy
rows retain unknown end and version 0. The CREATE file is already used and the
addition is isolated-only: folding is blocked by both history and policy.

### Classification and 031/032

Two ALTER statements add severity (low/medium/high/critical), priority (P1–P4),
unsigned complaint_version default 0, priority/created/ID and severity/created/ID
indexes to complaints; previous/new severity and priority snapshots go to
complaint_actions. All classification values remain nullable for legacy rows.
Putting the entire file in 031 would also act on complaint_actions before 032
creates it. A fresh-baseline split is structurally possible but requires rewriting
both applied files and retaining an independent historical upgrade.

### Workflow and 031/032

Two ALTER statements widen current/previous/new complaint statuses to include
dismissed/escalated, add nullable resolution_outcome/resolved_by/resolved_at,
dismissal_reason/dismissed_by/dismissed_at, escalation_reason/escalated_by/
escalated_at, and nullable workflow_reason on actions. These are current outcome
versus historical action data, not redundant copies. No new FK exists on the
three *_by columns in this SQL; adding one speculatively would be a schema change.
The documented classification-before-workflow order remains, even though some
DDL operations could technically execute out of that semantic order.

### Notification events and 033

One ALTER adds nullable VARCHAR(120) `event_key`, ASCII/ascii_bin, and unique
`(user_id,event_key)`. It is not a duplicate of notification_id: event identity
deduplicates retries per recipient while notification_id identifies the row.
Legacy NULL keys and existing read/unread/history are preserved. Merging into
033 would install a pending writer prerequisite on every normal fresh database
and still leave old databases without an ALTER. Its independent dependency is
033, not complaint classification/workflow; explicit fixtures preserve that.

### Account sanctions and existing accounts

Four statements create account_sanctions, extend complaint_actions, and install
BEFORE UPDATE/DELETE rejection triggers. Sanction fields are ID, target user,
optional complaint, actor user, suspend/ban action, previous/new account status,
reason and timestamp. Three FKs use RESTRICT deletion/update; indexes serve target
and complaint timelines. Actions add sanction_id, previous/new account snapshots,
a unique sanction link and its RESTRICT FK. These are immutable history and links,
not replacements for users.account_status/status_reason/status_changed_by/time.
Collapsing history into users would lose multiple events, actors and audit links.

The separate compatibility file has two ALTER statements widening previous/new
status enums in both sanctions and actions to include deactivated, matching users.
This is a required upgrade for already populated sanction tables, not a second
table or useless duplicate. Folding it only into the sanction CREATE would not
repair existing rows/types. Its identical MODIFY operations can be repeated by
SQL, but it remains explicitly selected one-time upgrade work, not an automatic
discovery or blanket re-execution mechanism. No unban/restore permission is added.

The original 001/002/003 split itself demonstrates a necessary dependency: users
and admins refer to one another, so the users status-change FK is added only after
admins exists. Existing 017 and 027 drop superseded rate/delivery fields after
their earlier CREATEs; they are historical transitions, not permission to rewrite
006/021 or delete applied DROP steps.

### Preferences and notification history

One CREATE defines a distinct per-user/category/channel table: user FK with
CASCADE deletion/update, composite primary key, enabled default 1, unsigned
version default 0, updated timestamp with ON UPDATE, and three allowlist CHECKs.
This is persistent user configuration, not a notification-history row. Appending
it to old 033 would change an applied migration and automatically install an
isolated-approved feature. Combining the tables would also change cardinality,
ownership and history retention. No category/channel/security policy is expanded.

### Potential redundancies, deliberately not removed

- The base delivery driver/status index is a left prefix of the added
  driver/status/start/end index. This is a candidate for measured index review
  on fully upgraded installations, not proof that removing it is safe for the
  old baseline or every workload. No index DROP or old migration edit was made.
- Repeated status enums in live rows and audit snapshots are separate required
  contracts. Sanction compatibility widens both; it must not update only one.
- Notification chronological and unread indexes differ by the intervening
  is_read column; they are not identical. Preference and notice identities differ.
- Origin/dev wishlists and this branch's wishlist_items overlap functionally but
  have different table names and customer deletion/update rules. Picking one or
  silently aliasing/merging them would change another member's retention contract.

## Current origin/dev compatibility

The latest **locally available** origin/dev is `4bcc186b7e894fd16d85b56e9b21028706ceca2c`
(PR #28), after 776ed64. It adds rental DDL, a rental API contract document,
wishlists, rental_status_log, reviews and optional demo data. The change from
776ed64 contains no runtime PHP implementation. No fetch/remote mutation or merge
was performed for this local-only review.

| Number | This branch | Available origin/dev |
| --- | --- | --- |
| 029 | areas | equipment_blackouts |
| 030 | staff area IDs | maintenance_requests |
| 031 | complaints | wishlists |
| 032 | complaint_actions | rentals |
| 033 | notifications | rental_status_log |
| 034 | login_attempts | maintenance_request_photos |
| 035 | deliveries/delivery_actions | rental_agreements |
| 036 | messaging | handover_codes |
| 037 | wishlist_items | inspections |

Origin also has 038/039/040/055 objects not installed by this branch. Rental DDL
is no longer absent from origin, but remains unintegrated locally; its runtime,
owner rules and target upgrades are not certified. Older dated blocker statements
remain historical evidence. No new number was guessed and no applied number was
reused. An owner-approved combined manifest, target ledger and fresh/legacy proof
are still required. M2 and PR merge readiness remain blocked.

## Updated references and protected access

The local relocation updated 21 previously tracked files with actual old-path
references: 13 backend test/fixture files, three preparation tools, and five
review/proposal documents. It also clarified root README and deployment/schema/
security/Week 1–7 integration notes. The exact paths are visible in the local diff.
The full Week 7 report and earlier reviews link to the root additions, not old
paths. Only the old/new history table in this report uses the former paths.

Security HTTP cases now test root SQL paths. Apache root .htaccess and the
isolated PHP routers deny the whole schema tree, not just its old subdirectory.
All seven relocated files returned 403 without SQL contents on both isolated
PHP servers, and all seven were denied in the expanded Apache suite.

## Actual testing and limitations

Tests were run during this continuous local schema work begun 7 December; the
effective constraint checks and fresh Week 7 revalidation below were completed
8 December. Broader unchanged-source regression results from the relocation
phase are retained explicitly rather than represented as newly rerun today.
Only new disposable DBs under verified workspace datadir/port 13307 were used.

| Check | Actual result |
| --- | --- |
| `php backend/tests/schema_relocation_test.php --http` | **132 passed**: source identity, excluded normal discovery, fresh baseline, explicit upgrade/order, preserved data, all 41 added/modified column names, nine full index definitions, five FK rules, four CHECKs, two append-only triggers, ASCII event identity, six duplicate execution rejections and two-server SQL denials |
| Raw before/after SHA-256 comparison | **7 relocated + 38 numbered files byte-identical**; independent of test's LF/CRLF-normalized identity checks |
| Explicit isolated review installer | **43 existing scripts installed** from root paths, original six-file subset/order; previous review metadata restored afterward |
| Fresh Week 7 runner `-Fresh -Test` | **33 model/message/persistence/rollback**, **4 process races + 5 persisted**, **320 HTTP/security** passed; loads root additions |
| Week 6 relocated-path runner | **216 model/API/security + 21 contract evidence** passed; grace **39**, late DB **33**, races **3 + 3** passed |
| Week 5 relocated-path runner | **74/120/19/415/30/198** backend groups, fresh/legacy/partial upgrade, notification/sanction/version/actor races and **137/98/113/514/86/66** HTTP/security groups passed |
| Week 4 relocated-path runner | **89/41/14/162/116/63** backend/vehicle/process/API/security groups passed |
| Week 1 fresh/legacy/Apache runner | **37 numbered migrations**, legacy upgrade, **132/39/52** complaint/controller/integration, **74 Apache/API/security** passed (was 67 before adding seven SQL-denial cases) |
| Area/Admin regression | Existing area persistence/uniqueness/state checks and **168 API/validation/role/registration** passed; covers shared earlier Admin/Area workflows, no standalone Week 2 suite claimed |
| Week 3/mail/shared frontend | **129/55/8**, notification/session **73**, identity **12**, dashboard **8** passed |
| Real Chrome from relocation phase | Week 4 **47**, Week 6 **30**, Week 7 **38**, Week 5 **35 + 24 + 29 + 26 + 39 = 153** passed |
| Messaging metadata review | **15** compatibility cases passed; no original data validation claimed |
| Syntax/whitespace from relocation phase | **177 PHP / 118 JS** passed; final changed-test syntax and whitespace rechecked |

Counts overlap and must not be summed. Logs/artifacts are ignored
`tmp/schema-refactor-*`, `tmp/schema-consolidation-*` and browser directories.
The first Week 5 workflow Chrome run timed out in CDP; the unchanged workflow
rerun passed 24 and the remaining suites passed 29/26/39. No application assertion
was removed. A later HTTP audit found the Week 7 test server stopped; its owned
fresh runner restarted it and passed all tests. The initial metadata join was
slow across many disposable schemas; equivalent individually schema/table-scoped
metadata reads replaced it without weakening the FK assertions.

**BLOCKED test:** the specialized `messaging_upgrade_test.php` exits before any
upgrade because its unchanged guard requires a master-review-named datadir; the
current owned server uses the Week 4 review datadir. It was not bypassed or counted
as passing. Messaging fresh, preferences, persistence, rollback and process races
were exercised through the real Week 7 model. This limitation does not require
changing SQL or dropping its legacy upgrade path.

Human manual acceptance and production/combined-dev compatibility are NOT RUN.
No supported application assertion remains failed in the reported passing runs.
The original database was not selected or migrated. No migration approval was
inferred from test success.

## Approval boundary and final local checkpoint

Logical folding is blocked by applied history, separate legacy upgrades and
pending/isolated execution restrictions. Before changing that, the user/group
must approve an explicit versioned fresh-baseline strategy, the matching legacy
upgrade/ledger mapping and which pending capabilities may enter that baseline,
after reconciling all origin/dev numbering. No such rewrite is performed here.

All seven SQL files therefore remain separate with their current names. No SQL
functionality was deleted; only the now-empty old directory was removed under
the earlier explicit relocation authorization. Existing loader dependency order
and approval status are preserved. There is no safe further content consolidation
under the current restrictions, and work stops at that boundary.

During final verification HEAD advanced externally from `2d83e40` to `7b556db`,
adding a separate Week 6 report checkpoint (98 added lines). It was preserved,
not reset or amended. This task made no commit; the schema relocation and its
review/test/reference changes remain local and unstaged. Git shows old paths
deleted and new root files untracked until a
future authorized staging operation records the renames. No commit, push, merge
or PR #27 update was made. Week 7 stays reviewed/conditionally approved/partially
complete; human acceptance NOT RUN; M2 BLOCKED; PR #27 NOT MERGE-READY. All other
return/failure/deadline/recipient/maintenance/dispute/deployment blockers remain.
