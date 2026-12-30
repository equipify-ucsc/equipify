# Schema layout and explicit loading rules

The original Equipify structure is retained: SQL files directly in `schema/`,
with optional demo dumps in `schema/dump/`. There is no separate extension folder.

## Normal numbered selection

Normal setup selects **only** `[0-9][0-9][0-9]_*.sql` in numeric order. `000` is
the database-creation script and is handled separately. Migration 055 restricts user ID changes to keep the self-review check valid on MariaDB.
For district coverage and the Week 6 extension, see [operations setup](../docs/admin-operations.md). Never use `schema/*.sql`, recursive SQL discovery,
or alphabetical ordering of all SQL files as a production migration manifest.

The unnumbered `week*.sql` files below do **not** match the normal numbered
selector, even where a filename does not contain `.pending`. Their presence at
the root does not change approval status or authorize execution. They remain
one-time, explicitly selected, isolated/review-only additions. Do not run them
against the original database or production without separate target/manifest and
rollout approval. SQL DDL can implicitly commit; do not assume transaction rollback.

## Preserved isolated/review additions

| File in this directory | Required dependencies | Existing status |
| --- | --- | --- |
| `week4_delivery_personnel_assignment.sql` | Base `035_create_deliveries.sql` and its parent tables | Existing reviewed isolated Week 4 assignment addition; no production number |
| `week5_complaint_classification.pending.sql` | Base `031_create_complaints.sql` and `032_create_complaint_actions.sql` | Pending, one-time, isolated only |
| `week5_complaint_workflow.pending.sql` | Base complaints/actions and classification above | Pending, one-time, isolated only |
| `week5_account_sanctions.pending.sql` | Base users/complaints/actions, classification and workflow above | Pending, one-time, isolated only; append-only sanction history |
| `week5_sanction_status_compatibility.pending.sql` | Account sanctions and its complaint-action fields above | Pending, one-time isolated compatibility addition; no unban/restore permission |
| `week5_notification_events.pending.sql` | Base `033_create_notifications.sql`; install before event-key writers | Pending isolated event identity/deduplication addition, independently orderable after its base |
| `week7_notification_preferences.sql` | Base users | Explicitly approved minimal message/in_app preference for isolated implementation; not production rollout |

`backend/tools/prepare_isolated_review.php` keeps its existing explicit six-file
list and order (assignment, classification, workflow, sanctions, compatibility,
notification events), now loading from this directory. It does not automatically
add Week 7 preferences. Week 4/5/6/7 fixtures and upgrade tests explicitly select
the files they already used; the Week 7 tool separately installs the approved
preference table. No normal setup runner discovers these files automatically.

## Numbering and deployment blocker

The locally available `origin/dev` ref is now `4bcc186` (reviewed 8 December 2026).
It contains different objects at every number from 029 through 037. Rental DDL
has arrived in that snapshot, but is not integrated into this branch; its runtime
workflows and the combined target migration ledger remain unverified. This
relocation assigns no numbers, renumbers no applied migration, imports no teammate
DDL and changes no business rules. A unified,
owner-approved migration manifest and isolated fresh/legacy upgrade proof remain
required before numbered integration or deployment. Week 7 stays conditionally
approved/partially complete; M2 stays blocked; PR #27 stays not merge-ready.

## HTTP protection and verification

The repository root `.htaccess` and isolated test routers
deny the entire schema tree and SQL files. Relocation does not depend on the old
directory for access protection. Use a supported router/Apache configuration;
do not expose the repository through an unprotected static server.

See [the local consolidation review](../docs/schema-consolidation-review.md) for the
old/new paths, byte-identity evidence, commands and actual results. No SQL
functionality or approval restriction is removed by this filesystem refactor.

## Why the remaining files cannot be folded into old numbered migrations

The seven additions have already been used as independent isolated upgrades.
The related numbered CREATE files have also been committed and used. Folding
their fields into those old files would change the existing fresh baseline,
silently include isolated-only functionality in normal setup, leave existing
installations without an upgrade, and make retained ADD/CREATE scripts fail on
duplicates. No migration-history rewrite or execution-policy change is approved.

Functional ownership is deliveries (`035`); complaints plus their audit (`031`
and `032`); notification events (`033`); distinct account-sanction history and
its complaint audit relationship; and distinct per-user notification preferences.
Those are review mappings, not new automatic loaders. The separate sanction enum
compatibility upgrade remains necessary for existing sanction rows. No required
SQL file is redundant merely because a fresh baseline could be regenerated.
