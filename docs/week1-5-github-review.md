# Week 1–5 integration review

## Existing Admin feature branch continuation

7 December 2026: `feature/admin-ui-updates` was verified locally and on GitHub at
`2a362958281c97ff7630701c6737bcac902ebc2e`, then fast-forwarded to the reviewed
integration commit `a5b0b15f052723ad0edac3d29e1bd5a73534cde2`. This preserves the
complete Admin and group history, including both merge parents, without source
changes, conflict resolution, cherry-picking or history rewriting.

Post-commit regression exposed test assumptions about the old uncommitted
checkpoint and reused demo records. The bootstrap test now pins its preserved
pre-integration route baseline instead of comparing with moving `HEAD`. The
browser classification test creates its own low/P1 complaint on each run. Native
document pagination compares with persisted pending totals, including an empty
queue, and still checks all-document pagination and authorized file streaming.
These changes affect tests only; no production behavior changed in this continuation.

Fresh checks passed: 472 offline bootstrap checks; all five Week 5 browser suites
(35 base, 24 workflow, 29 sanction, 26 notification and 39 area checks); 686
combined native HTTP/demo checks; 419 combined upload/evidence isolation checks;
29 rate-limit/privacy/reset-origin/file-mail checks; 12 registration identity and
8 dashboard state/race checks. Combined counts overlap. Original databases and
production migrations remain untouched. All dependency blockers below remain.

The replacement draft PR targets `dev` from `feature/admin-ui-updates`. After
verifying the remote branch and replacement PR, PR #26 is to be closed; the
`integration/admin-dev-week5` branch is retained at the user's explicit request.
The original integration checkpoint evidence below is historical.

7 December 2026 (Asia/Colombo). Scope: Dishanthan's existing Admin Operations,
Area Manager, complaints, notifications, email and security work, plus the pending
integration of group contributions. This is a partial implementation checkpoint
for a **draft** PR to `dev`, not a claim that all Week 1–5 requirements are complete.
No Week 6–10 implementation was started. Integration stage numbers are not weeks.

## Git and contribution preservation

The pending merge joins `2a362958281c97ff7630701c6737bcac902ebc2e` and
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec` on
`integration/admin-dev-week5`. Both parents and their author attribution are
preserved. No reset, merge abort, wholesale ours/theirs resolution, force push or
direct push to `dev`/`main` is part of this review. Existing teammate source,
fixtures and UI remain in the integration. Unsafe placeholder workflows remain
explicitly unavailable; their presence is not functional acceptance.

Historical documents describing no commit/push authorization refer to earlier
checkpoints. The current request authorizes this reviewed merge and feature-branch
push once supported-feature and security checks pass. Production deployment,
production migrations and merging the PR are not authorized.

## Fixes made during preparation

- Hardened complaint evidence streaming against symlinks, paths outside managed
  upload storage and content whose MIME type does not match its stored extension.
  Isolated HTTP regression verifies valid bytes, rejection of corrupt content and
  successful reading after restoring valid synthetic content.
- Treat registration endpoints as intentional identity changes in the shared API
  helper. Successful registrations no longer appear stale after an anonymous or
  previous identity has been observed; old in-flight responses remain discarded.
- Corrected the isolated launcher's resumed path normalization; Apache configuration
  syntax and actual startup verified. Restricted Windows execution also required
  permission to start the local Apache/Chrome processes.
- Fixed a missing ComplaintModel dependency in the full route-state test.
- Browser tests block cosmetic external fonts/images so CDN availability cannot
  stall local API checks. Populated browser tests use fresh mutable records and
  valid random vehicle plates instead of reopening old complaints or reactivating
  sanctioned demo accounts.

## Verification

Tests use synthetic databases on loopback port 13307 in a datadir under ignored
workspace `tmp/`. The original `equipify` database was not modified. SQL migration
tests applied migrations only to disposable synthetic schemas. Mail sending was
disabled; mail tests wrote only synthetic local files. Native upload tests used a
separate ignored review storage root and verified workspace storage unchanged.

| Check | Result |
| --- | --- |
| PHP / JavaScript syntax | All 160 PHP and 113 JavaScript files passed |
| Offline bootstrap/route ownership | 472 checks, 156 registered routes; no backend conflict files |
| Week 1 | 37 ordered migrations on fresh synthetic schema; upgrade test; 132 complaint, 39 controller, 52 integration/security checks |
| Week 3 | 129 backend checks; 55 offline email formatting and 8 disabled-send fallback checks |
| Week 4 runner | 89 backend, 41 vehicle, 14 process concurrency, 162 HTTP, 116 vehicle HTTP, 63 fixture safety checks |
| Week 5 runner | 74 backend, 120 workflow, legacy upgrade, 19 sanction compatibility, 415 sanction/atomicity, 30 notification migration, 198 event/privacy/rollback checks; process race and actor revocation checks; 137 base HTTP, 98 workflow HTTP, 113 sanction HTTP, 514 area fail-closed, 86 notification HTTP, 66 security checks |
| Five Week 5 browser suites | 32 base, 24 workflow, 29 sanctions, 26 notifications, 39 area fail-closed checks; all five passed on rebuilt fixture |
| Native seven-role smoke | 385 HTTP/session/private-path checks |
| Full revoked-account route audit | 1469 combined checks; 229 protected route/role combinations rejected suspended sessions |
| Admin/dashboard native regression | 667 combined HTTP/demo/security checks; 8 delayed-response/error-state/literal-text checks |
| Review upload isolation | 419 combined HTTP/upload checks, including corrupt evidence denial |
| Rate limit/privacy/reset-origin/mail safety | 29 checks, rolled-back security writes and file-only mail |
| Messaging compatibility | 15 metadata compatibility and 15 legacy preservation/concurrency/rollback/partial-upgrade checks |
| Wishlist integration | 225 ownership/persistence/visibility/sanction/rollback/process-race checks |
| Seven-role browser smoke | 28 real form-login/profile/logout checks |
| Populated Admin/Area Manager browser | 44 checks |
| Additional repeatable workflow browser | 44 checks: fresh complaint classification/review/escalation/resolution, fresh-target suspend/ban, staff detail and five-role complaint/message flows |
| Registration identity regression | 12 checks across all three registration endpoints |

Counts from combined harnesses overlap and must not be summed. Early failed runs
were retained in ignored logs: absent services, cosmetic CDN navigation timeout,
missing test import, reused synthetic vehicle plate, stale fixture versions and
the registration identity defect. These are not represented as passing runs;
their corrected runs are the evidence above. Human manual acceptance is NOT RUN.

## Precommit security review

Review covers merge-owned role/ownership boundaries, active-account enforcement,
complaint/history/evidence privacy, document decisions, self-profile updates,
notification recipients, prepared queries/allowlisted sort fields, JSON mutation
barrier, no-store identity handling, upload paths and MIME checks, trusted reset
URL building, rate limits, disabled-send mail and sensitive-file exclusions.
The route audit verifies all protected routes reject suspended existing sessions;
it is not a substitute for ownership checks, which have separate focused coverage.

The candidate source scan found no private keys or GitHub/AWS/OpenAI credentials.
Generic password/token matches were reviewed: synthetic-only test credentials,
test token construction, validation messages and configuration templates. The
tracked database configuration contains only the pre-existing XAMPP defaults
(empty password), unchanged. No local credentials were added.

Ignored temporary data, database datadirs, sessions, logs, mail, encryption keys,
environment files and uploaded files must stay out of the index. Synthetic JSON
fixtures, guarded test tooling and the incoming opt-in `schema/dump/jobs_and_bids.sql`
are source/demo assets, not exports of the user's databases. The SQL demo is not
run by application startup or the ordered migration runner. No sensitive-file
exclusion is waived for the merge. Final index/conflict-marker/whitespace/remote
checks are required immediately before the commit.

No unresolved vulnerability was identified in the reviewed supported scope.
This is a bounded precommit review, not a whole-project security certification or
approval to enable currently unavailable routes.

## Remaining dependencies for group review

| Dependency | Current behavior | Group decision needed |
| --- | --- | --- |
| Maintenance workflow | Request intake, assignment/reassignment, overlap and lifecycle unavailable; technician registration/rosters remain supported | Authoritative maintenance request schema, equipment/incident linkage, status transitions, category eligibility and scheduling rules |
| Delivery intake and returns | Assignment/resource/version/lifecycle code tested on synthetic existing deliveries; no fabricated rental-derived deliveries | Approved rental/payment/agreement events, reservation and return lifecycle, durable references and creation ownership |
| Complaint-area ownership | Area Manager complaint access deliberately returns 403; Admin/owner flows work | Authoritative incident-to-area relationship and reassignment/history visibility policy; district is not a substitute |
| Document aggregation | Individual decisions work; freelancer aggregate verification is not inferred | Required document types, expiry/rejection aggregation and eligibility policy |
| Password reset | Incoming source retained; self-service reset routes remain unregistered | Atomic issue/redeem, trusted delivery policy, abuse controls and session revocation review |
| Rental/payment/history | Unsupported flows explicitly unavailable; no simulated success | Authoritative rental/financial lifecycle and persistence contracts |
| Deployment schema | Isolated fresh/upgrade checks only; pending extensions are not production migrations | Group migration manifest, original target metadata/ledger, reviewed compatibility and deployment plan |
| Acceptance | Automated evidence only | Human testing, authoritative week plan (exact Week 2 attribution unavailable), review and acceptance |

Reactivation, scheduled late/failed alerts and complete event coverage remain
unproven/unimplemented where documented in `dishanthan-work-audit.md`. These limits
must remain explicit in the draft PR. Do not merge or deploy this branch merely
because supported isolated checks pass.


## Local schema layout refactor - 7 December 2026

The user authorized local-only relocation of the seven existing unnumbered SQL additions into the original schema root. Filenames, SQL bytes, dependency order and pending/isolated approval status are preserved; no migration number is assigned. Existing tests/tools now explicitly load schema/week*.sql. Normal setup still selects only [0-9][0-9][0-9]_*.sql and must never scan all root SQL. See [schema loading rules](../schema/README.md) and [relocation evidence](schema-consolidation-review.md). All previous Week 1-7 approval boundaries, security restrictions, human acceptance NOT RUN, M2 BLOCKED and PR #27 NOT MERGE-READY remain unchanged. This relocation is local and uncommitted; no original database/production work, push, PR update or Week 8 work is authorized.
