# Phase 2 database schema audit

Date: 6 December 2026 (Asia/Colombo). Scope: repository schema, its existing approved
installation chain, isolated live structure, model table references and legacy
messaging compatibility. This is not approval to change an existing database.

## Evidence and boundaries

The approved integration checkpoint remains branch `integration/admin-dev-week5`,
HEAD `2a362958281c97ff7630701c6737bcac902ebc2e`, MERGE_HEAD
`3baa19750000f2ad9a9314912dbc5ab70ebc78ec`, initially 230 staged paths and zero
conflicts/unstaged changes. Approved application implementations are unchanged.

The Complete Master Prompt is not available in the visible conversation or local
repository. Its rental/payment rules were requested; until supplied, the user's
current phase list and explicit approval requirements govern this work.

Original target schema: **not verified**. A SELECT-only information_schema metadata
connection to configured `127.0.0.1:3306` was unavailable (connection code 2002).
No original business records were selected and no original database was modified.
The audit below is a complete inventory of the current repository installation,
not a claim that an unknown original database already matches it.

A new isolated MariaDB datadir lives under workspace `tmp/master-review-db-*`,
bound to `127.0.0.1:13307`. Database: `equipify_review_test_20261206_032039_64f4ae18`.
All existing numbered scripts 001-036 and the six existing extensions were applied
only there. `000` was skipped to avoid its literal original `equipify` target;
a uniquely named test database was created instead. The optional demo account
script was not imported. No new feature schema or legacy backfill was executed.

## Installation manifest

There are 44 SQL files: 37 numbered files (000-036), six extensions and one optional
demo dump. The effective clean-install chain is 36 numbered scripts plus six
separately applied extensions (42 scripts). SHA-256 source identities and script
operations are in `tmp/master-schema-source-audit.json`; the setup records the
exact applied manifest in `tmp/master-review-environment.json`.

| Order | Existing extension | Dependency / purpose |
| --- | --- | --- |
| After 035 | week4_delivery_personnel_assignment.sql | Delivery end time, assignment version and personnel-window index |
| After 031/032 | week5_complaint_classification.pending.sql | Severity/priority, complaint version and audit snapshots |
| After classification | week5_complaint_workflow.pending.sql | Additional statuses and nullable workflow outcome/actor/time snapshots |
| After complaint workflow | week5_account_sanctions.pending.sql | Append-only sanction history and linked audit records |
| After account sanctions | week5_sanction_status_compatibility.pending.sql | Preserve deactivated-status history compatibility |
| After 033 | week5_notification_events.pending.sql | Recipient/event unique constraint for notification deduplication |

These are one-time DDL, with implicit commits; they are not an atomic transaction
or idempotent startup migration. Pending extension deployment gates remain open.
Historical 017/027 removals were applied only as part of this already-approved
empty isolated install. No destructive changes were made to existing user data.

### Merge-parent comparison

Current HEAD has 41 schema paths, including 029-035 and the existing extensions.
MERGE_HEAD has 30 schema paths, with its numbered sequence ending at 028 plus the
demo dump. No conflicting shared number/content pair exists between these actual
merge parents. The merged worktree includes 028 and 036. Older notes about numeric
collisions refer to a different external snapshot; that snapshot is not available.
This finding does not waive a target database's migration-ledger review.

## Live isolated structure

- 35 tables, all InnoDB and utf8mb4 table collations.
- 311 columns; 126 distinct indexes (168 indexed column positions).
- 53 primary/unique indexes; 58 foreign-key constraints (59 linked column pairs).
- 26 CHECK constraints and two append-only sanction triggers.
- All inspected FK parent/child column types match; no orphan references across
  the 58 checked FK groups in the synthetic database.
- Existing delivery-assignment, notification event-key and sanction-history
  capability checks return available.

Metadata and SHOW CREATE TABLE definitions for every table are retained in
`tmp/master-schema-inventory.json`. The table/column/FK inventory below is complete
for that isolated install. It contains schema metadata, not original user records.

| Table | Columns | Indexes | Primary/unique indexes | FK constraints |
| --- | ---: | ---: | ---: | ---: |
| account_sanctions | 9 | 4 | 1 | 3 |
| admins | 1 | 1 | 1 | 1 |
| areas | 6 | 2 | 2 | 0 |
| area_managers | 3 | 3 | 1 | 3 |
| complaints | 23 | 6 | 1 | 2 |
| complaint_actions | 16 | 4 | 2 | 3 |
| conversations | 2 | 1 | 1 | 0 |
| conversation_participants | 3 | 2 | 1 | 2 |
| credential_docs | 9 | 4 | 1 | 2 |
| customers | 7 | 1 | 1 | 1 |
| deliveries | 14 | 6 | 1 | 4 |
| delivery_actions | 7 | 3 | 1 | 2 |
| delivery_personnel | 7 | 5 | 2 | 3 |
| equipment | 19 | 6 | 1 | 2 |
| equipment_categories | 8 | 3 | 3 | 0 |
| equipment_photos | 6 | 2 | 1 | 1 |
| equipment_spec_fields | 12 | 2 | 2 | 1 |
| equipment_spec_values | 4 | 3 | 1 | 2 |
| equipment_types | 9 | 4 | 3 | 1 |
| equipment_type_requests | 12 | 6 | 1 | 4 |
| freelance_workers | 7 | 3 | 1 | 1 |
| jobs | 18 | 5 | 1 | 2 |
| job_bids | 8 | 4 | 2 | 2 |
| job_declines | 3 | 2 | 1 | 2 |
| login_attempts | 7 | 4 | 1 | 1 |
| maintenance_techs | 7 | 4 | 1 | 3 |
| maintenance_tech_categories | 2 | 2 | 1 | 2 |
| messages | 6 | 4 | 2 | 1 |
| notifications | 10 | 4 | 2 | 1 |
| password_resets | 7 | 4 | 2 | 1 |
| payout_methods | 11 | 4 | 2 | 1 |
| portfolio_items | 9 | 3 | 1 | 1 |
| renting_parties | 10 | 4 | 2 | 1 |
| users | 18 | 7 | 4 | 1 |
| vehicles | 11 | 4 | 2 | 1 |

## Integrity, ownership and compatibility findings

- Users have seven fixed roles. Role subtypes use the same unsigned BIGINT user ID.
  FK relationships do not replace Auth/role checks or model ownership predicates.
- Customer job ownership is jobs.customer_id -> customers.user_id. Worker history
  references freelance_workers; job/worker bid and decline pairs are unique.
  Deleting a customer currently cascades jobs. That existing retention policy is
  preserved, not silently rewritten by this audit.
- Equipment points to a renting party and active catalogue type/category. Restrict
  relationships preserve referenced listings/types. Equipment deletion already
  falls back to retiring a row when a relationship blocks hard deletion.
- Areas are explicit personnel facts; district text is not an area ownership grant.
  Delivery assignment is versioned, with explicit resource windows and action rows.
- Complaints preserve author/target identity and versioned audit snapshots.
  The workflow extension's resolved_by, dismissed_by and escalated_by are nullable
  identifiers without new FKs; their historical integrity needs target-data review
  before adding constraints. This audit does not infer or repair historical actors.
- Sanction history is append-only through two database triggers. Four-value status
  compatibility requires the separate extension; base three-value audit enums alone
  cannot represent deactivated history. Existing rules are unchanged.
- Notifications belong to one user; event keys are nullable for legacy notices and
  unique per recipient for deduplication. Do not backfill invented events or reset
  historical read states during an upgrade.
- Messaging has conversations, participant read watermarks and messages. The
  composite message sender FK enforces thread membership. request_key is CHAR(64),
  ASCII/binary, NOT NULL and unique; body length is checked at 1-2000 characters.
  Existing role pairs remain unchanged; Admin/Area Manager messaging is not enabled.
- Password-reset tokens are hashed; payout data uses the existing encrypted model.
  These schemas are not a rental payment/settlement implementation.
- users.email and users.phone are unique. Primary/unique index definitions and
  FK delete/update rules are listed below for operator review.

### Runtime/model reference cross-check

Static SQL table candidates were extracted from all application controllers,
models and services and compared with the created-table set. All actual static
business-table references resolve in this installation. Two extracted candidates
were manually rejected as parser false positives: `notification_id` from ON
DUPLICATE KEY UPDATE and `the` from prose. Dynamic SQL and runtime behavior still
need their integration/security suites; static reference coverage is not proof
of complete functionality. Evidence: `tmp/master-model-table-candidates.json`.

### Baseline missing schemas and genuine blockers (before A/B approval)

The install has no rentals, rental_items, rental payments, rental agreements,
wishlist_items or maintenance_requests tables. There is no rental/wishlist model,
controller or authorized route. DeliveryModel::createFromRental() deliberately
fails because payment/logistics contracts are absent. Payout methods are worker
bank settings, not payment transactions. Mock rental dates/deadlines, payment forms
and invoice layouts are not authoritative business rules or persisted records.

The proposed scope and required decisions are in
[database-change-proposals.md](database-change-proposals.md). No unavailable
feature is classified as completed. Original-schema compatibility, migration
manifest/backup/rollback planning, missing contracts and all earlier deployment
blockers remain open. No deployment or final acceptance is performed.

## Current verification

- 42 existing scripts installed successfully in a new isolated database.
- Structural/type/orphan checks passed for the inventory described above.
- 15 metadata messaging compatibility cases passed; no legacy migration executed.
- 301 isolated Apache/PHP/MariaDB seven-role/session/path-access smoke checks passed.
- Full seven-role workflows, full security audit and full regression acceptance
  remain pending the missing schema/business approvals. Prior Stage 1-7 reported
  results are historical evidence and are not relabelled as fresh tests here.

## Complete column and relationship inventory

Defaults below come from information_schema. Indexes include database-created
supporting indexes, so their count may exceed explicit INDEX statements in source.

### account_sanctions

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| sanction_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| target_user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| complaint_id | `bigint(20) unsigned` | YES | `NULL` | - |
| actor_user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| action_type | `enum('suspend','ban')` | NO | `NULL` | - |
| previous_status | `enum('active','suspended','banned','deactivated')` | NO | `NULL` | - |
| new_status | `enum('active','suspended','banned','deactivated')` | NO | `NULL` | - |
| reason | `varchar(255)` | NO | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |

Indexes:

- `fk_sanctions_actor` (nonunique): `actor_user_id`.
- `idx_sanctions_complaint_created` (nonunique): `complaint_id, created_at, sanction_id`.
- `idx_sanctions_target_created` (nonunique): `target_user_id, created_at, sanction_id`.
- `PRIMARY` (unique): `sanction_id`.

Foreign keys:

- `fk_sanctions_actor`: `actor_user_id` -> `users.user_id`; delete RESTRICT, update RESTRICT.
- `fk_sanctions_complaint`: `complaint_id` -> `complaints.complaint_id`; delete RESTRICT, update RESTRICT.
- `fk_sanctions_target`: `target_user_id` -> `users.user_id`; delete RESTRICT, update RESTRICT.

### admins

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |

Indexes:

- `PRIMARY` (unique): `user_id`.

Foreign keys:

- `fk_admins_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### areas

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| area_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| name | `varchar(100)` | NO | `NULL` | - |
| description | `text` | YES | `NULL` | - |
| is_active | `tinyint(1)` | NO | `1` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `PRIMARY` (unique): `area_id`.
- `uq_areas_name` (unique): `name`.

### area_managers

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| area_id | `bigint(20) unsigned` | YES | `NULL` | - |
| registered_by | `bigint(20) unsigned` | NO | `NULL` | - |

Indexes:

- `idx_area_managers_area_id` (nonunique): `area_id`.
- `idx_area_managers_registered_by` (nonunique): `registered_by`.
- `PRIMARY` (unique): `user_id`.

Foreign keys:

- `fk_area_managers_area_id`: `area_id` -> `areas.area_id`; delete RESTRICT, update CASCADE.
- `fk_area_managers_registered_by`: `registered_by` -> `admins.user_id`; delete RESTRICT, update CASCADE.
- `fk_area_managers_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### complaints

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| complaint_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| complainant_id | `bigint(20) unsigned` | NO | `NULL` | - |
| complainant_role | `enum('customer','renting_party','freelance_worker','maintenance_tech','delivery_personnel')` | NO | `NULL` | - |
| against_role | `enum('customer','renting_party','freelance_worker','maintenance_tech','delivery_personnel')` | NO | `NULL` | - |
| against_user_id | `bigint(20) unsigned` | YES | `NULL` | - |
| category | `varchar(80)` | NO | `NULL` | - |
| subject | `varchar(150)` | NO | `NULL` | - |
| description | `text` | NO | `NULL` | - |
| attachment_url | `varchar(500)` | YES | `NULL` | - |
| status | `enum('open','under_review','resolved','dismissed','escalated')` | NO | `'open'` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| severity | `enum('low','medium','high','critical')` | YES | `NULL` | - |
| priority | `enum('P1','P2','P3','P4')` | YES | `NULL` | - |
| complaint_version | `int(10) unsigned` | NO | `0` | - |
| resolution_outcome | `text` | YES | `NULL` | - |
| resolved_by | `bigint(20) unsigned` | YES | `NULL` | - |
| resolved_at | `timestamp` | YES | `NULL` | - |
| dismissal_reason | `text` | YES | `NULL` | - |
| dismissed_by | `bigint(20) unsigned` | YES | `NULL` | - |
| dismissed_at | `timestamp` | YES | `NULL` | - |
| escalation_reason | `text` | YES | `NULL` | - |
| escalated_by | `bigint(20) unsigned` | YES | `NULL` | - |
| escalated_at | `timestamp` | YES | `NULL` | - |

Indexes:

- `fk_complaints_against_user_id` (nonunique): `against_user_id`.
- `idx_complaints_complainant_created` (nonunique): `complainant_id, created_at`.
- `idx_complaints_priority_created` (nonunique): `priority, created_at, complaint_id`.
- `idx_complaints_severity_created` (nonunique): `severity, created_at, complaint_id`.
- `idx_complaints_status_created` (nonunique): `status, created_at`.
- `PRIMARY` (unique): `complaint_id`.

Foreign keys:

- `fk_complaints_against_user_id`: `against_user_id` -> `users.user_id`; delete SET NULL, update CASCADE.
- `fk_complaints_complainant_id`: `complainant_id` -> `users.user_id`; delete RESTRICT, update CASCADE.

### complaint_actions

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| action_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| complaint_id | `bigint(20) unsigned` | NO | `NULL` | - |
| actor_user_id | `bigint(20) unsigned` | YES | `NULL` | - |
| action_type | `varchar(50)` | NO | `NULL` | - |
| description | `text` | NO | `NULL` | - |
| previous_status | `enum('open','under_review','resolved','dismissed','escalated')` | YES | `NULL` | - |
| new_status | `enum('open','under_review','resolved','dismissed','escalated')` | YES | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| previous_severity | `enum('low','medium','high','critical')` | YES | `NULL` | - |
| new_severity | `enum('low','medium','high','critical')` | YES | `NULL` | - |
| previous_priority | `enum('P1','P2','P3','P4')` | YES | `NULL` | - |
| new_priority | `enum('P1','P2','P3','P4')` | YES | `NULL` | - |
| workflow_reason | `text` | YES | `NULL` | - |
| sanction_id | `bigint(20) unsigned` | YES | `NULL` | - |
| previous_account_status | `enum('active','suspended','banned','deactivated')` | YES | `NULL` | - |
| new_account_status | `enum('active','suspended','banned','deactivated')` | YES | `NULL` | - |

Indexes:

- `idx_complaint_actions_actor_user_id` (nonunique): `actor_user_id`.
- `idx_complaint_actions_complaint_created` (nonunique): `complaint_id, created_at, action_id`.
- `PRIMARY` (unique): `action_id`.
- `uq_complaint_action_sanction` (unique): `sanction_id`.

Foreign keys:

- `fk_complaint_actions_actor_user_id`: `actor_user_id` -> `users.user_id`; delete SET NULL, update CASCADE.
- `fk_complaint_actions_complaint_id`: `complaint_id` -> `complaints.complaint_id`; delete CASCADE, update CASCADE.
- `fk_complaint_action_sanction`: `sanction_id` -> `account_sanctions.sanction_id`; delete RESTRICT, update RESTRICT.

### conversations

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| conversation_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| created_at | `timestamp` | NO | `current_timestamp()` | - |

Indexes:

- `PRIMARY` (unique): `conversation_id`.

### conversation_participants

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| conversation_id | `bigint(20) unsigned` | NO | `NULL` | - |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| last_read_message_id | `bigint(20) unsigned` | NO | `0` | - |

Indexes:

- `idx_message_participant_user` (nonunique): `user_id, conversation_id`.
- `PRIMARY` (unique): `conversation_id, user_id`.

Foreign keys:

- `fk_message_participant_conversation`: `conversation_id` -> `conversations.conversation_id`; delete RESTRICT, update RESTRICT.
- `fk_message_participant_user`: `user_id` -> `users.user_id`; delete RESTRICT, update RESTRICT.

### credential_docs

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| credential_doc_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| doc_type | `enum('nic','driving_license','business_registration','professional_certificate','other')` | NO | `NULL` | - |
| file_url | `varchar(500)` | NO | `NULL` | - |
| verification_status | `enum('pending','verified','rejected')` | NO | `'pending'` | - |
| verified_by | `bigint(20) unsigned` | YES | `NULL` | - |
| rejection_reason | `varchar(255)` | YES | `NULL` | - |
| submitted_at | `timestamp` | NO | `current_timestamp()` | - |
| verified_at | `timestamp` | YES | `NULL` | - |

Indexes:

- `idx_credential_docs_user_id` (nonunique): `user_id`.
- `idx_credential_docs_verification_status` (nonunique): `verification_status`.
- `idx_credential_docs_verified_by` (nonunique): `verified_by`.
- `PRIMARY` (unique): `credential_doc_id`.

Foreign keys:

- `fk_credential_docs_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.
- `fk_credential_docs_verified_by`: `verified_by` -> `admins.user_id`; delete SET NULL, update CASCADE.

### customers

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| company_name | `varchar(150)` | YES | `NULL` | - |
| billing_address | `varchar(255)` | NO | `NULL` | - |
| freelancer_avg_rating | `decimal(3,2)` | NO | `0.00` | - |
| freelancer_rating_count | `int(10) unsigned` | NO | `0` | - |
| renting_party_avg_rating | `decimal(3,2)` | NO | `0.00` | - |
| renting_party_rating_count | `int(10) unsigned` | NO | `0` | - |

Indexes:

- `PRIMARY` (unique): `user_id`.

Foreign keys:

- `fk_customers_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### deliveries

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| delivery_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| area_id | `bigint(20) unsigned` | NO | `NULL` | - |
| assigned_by | `bigint(20) unsigned` | NO | `NULL` | - |
| delivery_personnel_id | `bigint(20) unsigned` | YES | `NULL` | - |
| vehicle_id | `bigint(20) unsigned` | YES | `NULL` | - |
| related_reference | `varchar(100)` | YES | `NULL` | - |
| pickup_address | `varchar(500)` | NO | `NULL` | - |
| delivery_address | `varchar(500)` | NO | `NULL` | - |
| scheduled_at | `datetime` | YES | `NULL` | - |
| scheduled_end_at | `datetime` | YES | `NULL` | - |
| status | `enum('pending','assigned','in_transit','delivered','cancelled')` | NO | `'pending'` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |
| assignment_version | `int(10) unsigned` | NO | `0` | - |

Indexes:

- `fk_deliveries_assigned_by` (nonunique): `assigned_by`.
- `fk_deliveries_vehicle_id` (nonunique): `vehicle_id`.
- `idx_deliveries_area_status` (nonunique): `area_id, status, scheduled_at`.
- `idx_deliveries_driver_status` (nonunique): `delivery_personnel_id, status`.
- `idx_deliveries_personnel_window` (nonunique): `delivery_personnel_id, status, scheduled_at, scheduled_end_at`.
- `PRIMARY` (unique): `delivery_id`.

Foreign keys:

- `fk_deliveries_area_id`: `area_id` -> `areas.area_id`; delete RESTRICT, update CASCADE.
- `fk_deliveries_assigned_by`: `assigned_by` -> `area_managers.user_id`; delete RESTRICT, update CASCADE.
- `fk_deliveries_personnel`: `delivery_personnel_id` -> `delivery_personnel.user_id`; delete RESTRICT, update CASCADE.
- `fk_deliveries_vehicle_id`: `vehicle_id` -> `vehicles.vehicle_id`; delete RESTRICT, update CASCADE.

### delivery_actions

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| action_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| delivery_id | `bigint(20) unsigned` | NO | `NULL` | - |
| actor_user_id | `bigint(20) unsigned` | YES | `NULL` | - |
| previous_status | `enum('pending','assigned','in_transit','delivered','cancelled')` | YES | `NULL` | - |
| new_status | `enum('pending','assigned','in_transit','delivered','cancelled')` | NO | `NULL` | - |
| description | `text` | NO | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |

Indexes:

- `fk_delivery_actions_actor` (nonunique): `actor_user_id`.
- `idx_delivery_actions_created` (nonunique): `delivery_id, created_at, action_id`.
- `PRIMARY` (unique): `action_id`.

Foreign keys:

- `fk_delivery_actions_actor`: `actor_user_id` -> `users.user_id`; delete SET NULL, update CASCADE.
- `fk_delivery_actions_delivery`: `delivery_id` -> `deliveries.delivery_id`; delete RESTRICT, update CASCADE.

### delivery_personnel

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| area_id | `bigint(20) unsigned` | YES | `NULL` | - |
| registered_by | `bigint(20) unsigned` | NO | `NULL` | - |
| driving_license_no | `varchar(20)` | NO | `NULL` | - |
| license_class | `varchar(20)` | NO | `NULL` | - |
| license_expiry | `date` | NO | `NULL` | - |
| availability_status | `enum('available','busy','unavailable')` | NO | `'available'` | - |

Indexes:

- `idx_delivery_personnel_area_id` (nonunique): `area_id`.
- `idx_delivery_personnel_availability_status` (nonunique): `availability_status`.
- `idx_delivery_personnel_registered_by` (nonunique): `registered_by`.
- `PRIMARY` (unique): `user_id`.
- `uq_delivery_personnel_driving_license_no` (unique): `driving_license_no`.

Foreign keys:

- `fk_delivery_personnel_area_id`: `area_id` -> `areas.area_id`; delete RESTRICT, update CASCADE.
- `fk_delivery_personnel_registered_by`: `registered_by` -> `area_managers.user_id`; delete RESTRICT, update CASCADE.
- `fk_delivery_personnel_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### equipment

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| equipment_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| owner_id | `bigint(20) unsigned` | NO | `NULL` | - |
| type_id | `bigint(20) unsigned` | NO | `NULL` | - |
| title | `varchar(150)` | NO | `NULL` | - |
| brand | `varchar(80)` | YES | `NULL` | - |
| model | `varchar(80)` | YES | `NULL` | - |
| year_made | `smallint(5) unsigned` | YES | `NULL` | - |
| serial_no | `varchar(80)` | YES | `NULL` | - |
| condition_grade | `enum('excellent','good','fair')` | NO | `NULL` | - |
| district | `varchar(50)` | NO | `NULL` | - |
| address | `varchar(255)` | NO | `NULL` | - |
| daily_rate_lkr | `decimal(10,2)` | NO | `NULL` | - |
| deposit_lkr | `decimal(10,2)` | NO | `0.00` | - |
| quantity | `int(10) unsigned` | NO | `1` | - |
| description | `varchar(2000)` | YES | `NULL` | - |
| extra_specs | `varchar(1000)` | YES | `NULL` | - |
| status | `enum('available','on_rent','maintenance','retired')` | NO | `'available'` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `idx_equipment_daily_rate_lkr` (nonunique): `daily_rate_lkr`.
- `idx_equipment_district` (nonunique): `district`.
- `idx_equipment_owner_id` (nonunique): `owner_id`.
- `idx_equipment_status` (nonunique): `status`.
- `idx_equipment_type_id` (nonunique): `type_id`.
- `PRIMARY` (unique): `equipment_id`.

Foreign keys:

- `fk_equipment_owner_id`: `owner_id` -> `renting_parties.user_id`; delete RESTRICT, update CASCADE.
- `fk_equipment_type_id`: `type_id` -> `equipment_types.type_id`; delete RESTRICT, update CASCADE.

### equipment_categories

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| category_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| slug | `varchar(60)` | NO | `NULL` | - |
| name | `varchar(80)` | NO | `NULL` | - |
| icon | `varchar(40)` | NO | `'category'` | - |
| sort_order | `smallint(5) unsigned` | NO | `0` | - |
| is_active | `tinyint(1)` | NO | `1` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `PRIMARY` (unique): `category_id`.
- `uq_equipment_categories_name` (unique): `name`.
- `uq_equipment_categories_slug` (unique): `slug`.

### equipment_photos

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| photo_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| equipment_id | `bigint(20) unsigned` | NO | `NULL` | - |
| file_path | `varchar(500)` | NO | `NULL` | - |
| is_cover | `tinyint(1)` | NO | `0` | - |
| sort_order | `smallint(5) unsigned` | NO | `0` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |

Indexes:

- `idx_equipment_photos_equipment_id` (nonunique): `equipment_id`.
- `PRIMARY` (unique): `photo_id`.

Foreign keys:

- `fk_equipment_photos_equipment_id`: `equipment_id` -> `equipment.equipment_id`; delete CASCADE, update CASCADE.

### equipment_spec_fields

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| spec_field_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| type_id | `bigint(20) unsigned` | NO | `NULL` | - |
| field_key | `varchar(50)` | NO | `NULL` | - |
| label | `varchar(80)` | NO | `NULL` | - |
| data_type | `enum('number','text','boolean','select','multiselect')` | NO | `NULL` | - |
| unit | `varchar(20)` | YES | `NULL` | - |
| options | `varchar(1000)` | YES | `NULL` | - |
| is_required | `tinyint(1)` | NO | `0` | - |
| is_filterable | `tinyint(1)` | NO | `0` | - |
| sort_order | `smallint(5) unsigned` | NO | `0` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `PRIMARY` (unique): `spec_field_id`.
- `uq_equipment_spec_fields_type_key` (unique): `type_id, field_key`.

Foreign keys:

- `fk_equipment_spec_fields_type_id`: `type_id` -> `equipment_types.type_id`; delete CASCADE, update CASCADE.

### equipment_spec_values

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| equipment_id | `bigint(20) unsigned` | NO | `NULL` | - |
| spec_field_id | `bigint(20) unsigned` | NO | `NULL` | - |
| value_text | `varchar(255)` | YES | `NULL` | - |
| value_number | `decimal(12,3)` | YES | `NULL` | - |

Indexes:

- `idx_equipment_spec_values_field_number` (nonunique): `spec_field_id, value_number`.
- `idx_equipment_spec_values_field_text` (nonunique): `spec_field_id, value_text`.
- `PRIMARY` (unique): `equipment_id, spec_field_id`.

Foreign keys:

- `fk_equipment_spec_values_equipment_id`: `equipment_id` -> `equipment.equipment_id`; delete CASCADE, update CASCADE.
- `fk_equipment_spec_values_spec_field_id`: `spec_field_id` -> `equipment_spec_fields.spec_field_id`; delete RESTRICT, update CASCADE.

### equipment_types

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| type_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| category_id | `bigint(20) unsigned` | NO | `NULL` | - |
| slug | `varchar(80)` | NO | `NULL` | - |
| name | `varchar(80)` | NO | `NULL` | - |
| is_other | `tinyint(1)` | NO | `0` | - |
| sort_order | `smallint(5) unsigned` | NO | `0` | - |
| is_active | `tinyint(1)` | NO | `1` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `idx_equipment_types_category_id` (nonunique): `category_id`.
- `PRIMARY` (unique): `type_id`.
- `uq_equipment_types_category_name` (unique): `category_id, name`.
- `uq_equipment_types_slug` (unique): `slug`.

Foreign keys:

- `fk_equipment_types_category_id`: `category_id` -> `equipment_categories.category_id`; delete RESTRICT, update CASCADE.

### equipment_type_requests

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| request_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| requested_by | `bigint(20) unsigned` | NO | `NULL` | - |
| category_id | `bigint(20) unsigned` | NO | `NULL` | - |
| proposed_name | `varchar(80)` | NO | `NULL` | - |
| reason | `varchar(500)` | YES | `NULL` | - |
| status | `enum('pending','approved','rejected')` | NO | `'pending'` | - |
| resolved_type_id | `bigint(20) unsigned` | YES | `NULL` | - |
| reviewed_by | `bigint(20) unsigned` | YES | `NULL` | - |
| admin_note | `varchar(500)` | YES | `NULL` | - |
| reviewed_at | `timestamp` | YES | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `fk_equipment_type_requests_category_id` (nonunique): `category_id`.
- `fk_equipment_type_requests_resolved_type_id` (nonunique): `resolved_type_id`.
- `fk_equipment_type_requests_reviewed_by` (nonunique): `reviewed_by`.
- `idx_equipment_type_requests_requested_by` (nonunique): `requested_by`.
- `idx_equipment_type_requests_status` (nonunique): `status`.
- `PRIMARY` (unique): `request_id`.

Foreign keys:

- `fk_equipment_type_requests_category_id`: `category_id` -> `equipment_categories.category_id`; delete RESTRICT, update CASCADE.
- `fk_equipment_type_requests_requested_by`: `requested_by` -> `renting_parties.user_id`; delete CASCADE, update CASCADE.
- `fk_equipment_type_requests_resolved_type_id`: `resolved_type_id` -> `equipment_types.type_id`; delete SET NULL, update CASCADE.
- `fk_equipment_type_requests_reviewed_by`: `reviewed_by` -> `users.user_id`; delete SET NULL, update CASCADE.

### freelance_workers

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| bio | `text` | YES | `NULL` | - |
| years_experience | `int(10) unsigned` | YES | `NULL` | - |
| availability_status | `enum('available','busy','unavailable')` | NO | `'available'` | - |
| verification_status | `enum('pending','verified','rejected')` | NO | `'pending'` | - |
| avg_rating | `decimal(3,2)` | NO | `0.00` | - |
| rating_count | `int(10) unsigned` | NO | `0` | - |

Indexes:

- `idx_freelance_workers_availability_status` (nonunique): `availability_status`.
- `idx_freelance_workers_verification_status` (nonunique): `verification_status`.
- `PRIMARY` (unique): `user_id`.

Foreign keys:

- `fk_freelance_workers_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### jobs

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| job_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| customer_id | `bigint(20) unsigned` | NO | `NULL` | - |
| title | `varchar(150)` | NO | `NULL` | - |
| equipment | `varchar(100)` | NO | `NULL` | - |
| description | `text` | YES | `NULL` | - |
| district | `varchar(50)` | NO | `NULL` | - |
| site | `varchar(150)` | NO | `NULL` | - |
| start_date | `date` | NO | `NULL` | - |
| end_date | `date` | NO | `NULL` | - |
| budget_lkr | `decimal(10,2)` | NO | `NULL` | - |
| status | `enum('draft','open','hired','completed','cancelled')` | NO | `'draft'` | - |
| hired_worker_id | `bigint(20) unsigned` | YES | `NULL` | - |
| published_at | `timestamp` | YES | `NULL` | - |
| hired_at | `timestamp` | YES | `NULL` | - |
| completed_at | `timestamp` | YES | `NULL` | - |
| cancelled_at | `timestamp` | YES | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `idx_jobs_customer_id` (nonunique): `customer_id`.
- `idx_jobs_district` (nonunique): `district`.
- `idx_jobs_hired_worker_id` (nonunique): `hired_worker_id`.
- `idx_jobs_status` (nonunique): `status`.
- `PRIMARY` (unique): `job_id`.

Foreign keys:

- `fk_jobs_customer_id`: `customer_id` -> `customers.user_id`; delete CASCADE, update CASCADE.
- `fk_jobs_hired_worker_id`: `hired_worker_id` -> `freelance_workers.user_id`; delete RESTRICT, update CASCADE.

### job_bids

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| bid_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| job_id | `bigint(20) unsigned` | NO | `NULL` | - |
| worker_id | `bigint(20) unsigned` | NO | `NULL` | - |
| bid_amount_lkr | `decimal(10,2)` | NO | `NULL` | - |
| message | `varchar(1000)` | YES | `NULL` | - |
| status | `enum('submitted','shortlisted','won','lost')` | NO | `'submitted'` | - |
| submitted_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `idx_job_bids_status` (nonunique): `status`.
- `idx_job_bids_worker_id` (nonunique): `worker_id`.
- `PRIMARY` (unique): `bid_id`.
- `uq_job_bids_job_worker` (unique): `job_id, worker_id`.

Foreign keys:

- `fk_job_bids_job_id`: `job_id` -> `jobs.job_id`; delete CASCADE, update CASCADE.
- `fk_job_bids_worker_id`: `worker_id` -> `freelance_workers.user_id`; delete CASCADE, update CASCADE.

### job_declines

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| job_id | `bigint(20) unsigned` | NO | `NULL` | - |
| worker_id | `bigint(20) unsigned` | NO | `NULL` | - |
| declined_at | `timestamp` | NO | `current_timestamp()` | - |

Indexes:

- `idx_job_declines_worker_id` (nonunique): `worker_id`.
- `PRIMARY` (unique): `job_id, worker_id`.

Foreign keys:

- `fk_job_declines_job_id`: `job_id` -> `jobs.job_id`; delete CASCADE, update CASCADE.
- `fk_job_declines_worker_id`: `worker_id` -> `freelance_workers.user_id`; delete CASCADE, update CASCADE.

### login_attempts

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| login_attempt_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| user_id | `bigint(20) unsigned` | YES | `NULL` | - |
| identifier | `varchar(255)` | NO | `NULL` | - |
| succeeded | `tinyint(1)` | NO | `NULL` | - |
| attempted_at | `timestamp` | NO | `current_timestamp()` | - |
| request_ip | `varchar(45)` | YES | `NULL` | - |
| failure_reason | `varchar(80)` | YES | `NULL` | - |

Indexes:

- `idx_login_attempts_identifier_recent` (nonunique): `identifier, attempted_at`.
- `idx_login_attempts_outcome_recent` (nonunique): `succeeded, attempted_at`.
- `idx_login_attempts_user_recent` (nonunique): `user_id, attempted_at`.
- `PRIMARY` (unique): `login_attempt_id`.

Foreign keys:

- `fk_login_attempts_user_id`: `user_id` -> `users.user_id`; delete SET NULL, update CASCADE.

### maintenance_techs

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| area_id | `bigint(20) unsigned` | YES | `NULL` | - |
| registered_by | `bigint(20) unsigned` | NO | `NULL` | - |
| bio | `text` | YES | `NULL` | - |
| years_experience | `int(10) unsigned` | YES | `NULL` | - |
| specialization | `varchar(150)` | YES | `NULL` | - |
| availability_status | `enum('available','busy','unavailable')` | NO | `'available'` | - |

Indexes:

- `idx_maintenance_techs_area_id` (nonunique): `area_id`.
- `idx_maintenance_techs_availability_status` (nonunique): `availability_status`.
- `idx_maintenance_techs_registered_by` (nonunique): `registered_by`.
- `PRIMARY` (unique): `user_id`.

Foreign keys:

- `fk_maintenance_techs_area_id`: `area_id` -> `areas.area_id`; delete RESTRICT, update CASCADE.
- `fk_maintenance_techs_registered_by`: `registered_by` -> `area_managers.user_id`; delete RESTRICT, update CASCADE.
- `fk_maintenance_techs_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### maintenance_tech_categories

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| category_id | `bigint(20) unsigned` | NO | `NULL` | - |

Indexes:

- `idx_maintenance_tech_categories_category_id` (nonunique): `category_id`.
- `PRIMARY` (unique): `user_id, category_id`.

Foreign keys:

- `fk_maintenance_tech_categories_category_id`: `category_id` -> `equipment_categories.category_id`; delete RESTRICT, update CASCADE.
- `fk_maintenance_tech_categories_user_id`: `user_id` -> `maintenance_techs.user_id`; delete CASCADE, update CASCADE.

### messages

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| message_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| conversation_id | `bigint(20) unsigned` | NO | `NULL` | - |
| sender_id | `bigint(20) unsigned` | NO | `NULL` | - |
| body | `text` | NO | `NULL` | - |
| request_key | `char(64)` | NO | `NULL` | - |
| sent_at | `timestamp` | NO | `current_timestamp()` | - |

Indexes:

- `fk_message_sender_membership` (nonunique): `conversation_id, sender_id`.
- `idx_messages_thread` (nonunique): `conversation_id, message_id`.
- `PRIMARY` (unique): `message_id`.
- `uq_messages_request_key` (unique): `request_key`.

Foreign keys:

- `fk_message_sender_membership`: `conversation_id` -> `conversation_participants.conversation_id`; delete RESTRICT, update RESTRICT.
- `fk_message_sender_membership`: `sender_id` -> `conversation_participants.user_id`; delete RESTRICT, update RESTRICT.

### notifications

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| notification_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| type | `varchar(80)` | NO | `NULL` | - |
| title | `varchar(150)` | NO | `NULL` | - |
| body | `text` | NO | `NULL` | - |
| link | `varchar(500)` | YES | `NULL` | - |
| is_read | `tinyint(1)` | NO | `0` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| read_at | `timestamp` | YES | `NULL` | - |
| event_key | `varchar(120)` | YES | `NULL` | - |

Indexes:

- `idx_notifications_user_created` (nonunique): `user_id, created_at, notification_id`.
- `idx_notifications_user_unread_created` (nonunique): `user_id, is_read, created_at, notification_id`.
- `PRIMARY` (unique): `notification_id`.
- `uq_notifications_user_event` (unique): `user_id, event_key`.

Foreign keys:

- `fk_notifications_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### password_resets

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| reset_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| token_hash | `char(64)` | NO | `NULL` | - |
| expires_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |
| used_at | `timestamp` | YES | `NULL` | - |
| requested_ip | `varchar(45)` | YES | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |

Indexes:

- `idx_password_resets_expires_at` (nonunique): `expires_at`.
- `idx_password_resets_user_id` (nonunique): `user_id`.
- `PRIMARY` (unique): `reset_id`.
- `uq_password_resets_token_hash` (unique): `token_hash`.

Foreign keys:

- `fk_password_resets_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### payout_methods

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| payout_method_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| label | `varchar(60)` | NO | `NULL` | - |
| category | `enum('bank_account','mobile_wallet','digital_wallet')` | NO | `NULL` | - |
| provider | `varchar(40)` | NO | `NULL` | - |
| details_cipher | `varchar(1024)` | NO | `NULL` | - |
| details_fingerprint | `char(64)` | NO | `NULL` | - |
| key_version | `tinyint(3) unsigned` | NO | `1` | - |
| is_default | `tinyint(1)` | NO | `0` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `idx_payout_methods_category` (nonunique): `category`.
- `idx_payout_methods_user_id` (nonunique): `user_id`.
- `PRIMARY` (unique): `payout_method_id`.
- `uq_payout_methods_user_fingerprint` (unique): `user_id, details_fingerprint`.

Foreign keys:

- `fk_payout_methods_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### portfolio_items

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| portfolio_item_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| title | `varchar(150)` | NO | `NULL` | - |
| equipment | `varchar(100)` | NO | `NULL` | - |
| description | `varchar(1000)` | YES | `NULL` | - |
| image_url | `varchar(500)` | YES | `NULL` | - |
| completed_on | `date` | YES | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `idx_portfolio_items_completed_on` (nonunique): `completed_on`.
- `idx_portfolio_items_user_id` (nonunique): `user_id`.
- `PRIMARY` (unique): `portfolio_item_id`.

Foreign keys:

- `fk_portfolio_items_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### renting_parties

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | - |
| business_name | `varchar(150)` | NO | `NULL` | - |
| business_reg_no | `varchar(50)` | NO | `NULL` | - |
| business_address | `varchar(255)` | NO | `NULL` | - |
| district | `varchar(50)` | NO | `NULL` | - |
| description | `text` | YES | `NULL` | - |
| logo_url | `varchar(500)` | YES | `NULL` | - |
| verification_status | `enum('pending','verified','rejected')` | NO | `'pending'` | - |
| avg_rating | `decimal(3,2)` | NO | `0.00` | - |
| rating_count | `int(10) unsigned` | NO | `0` | - |

Indexes:

- `idx_renting_parties_district` (nonunique): `district`.
- `idx_renting_parties_verification_status` (nonunique): `verification_status`.
- `PRIMARY` (unique): `user_id`.
- `uq_renting_parties_business_reg_no` (unique): `business_reg_no`.

Foreign keys:

- `fk_renting_parties_user_id`: `user_id` -> `users.user_id`; delete CASCADE, update CASCADE.

### users

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| user_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| email | `varchar(255)` | NO | `NULL` | - |
| password_hash | `varchar(255)` | NO | `NULL` | - |
| role | `enum('customer','renting_party','freelance_worker','maintenance_tech','delivery_personnel','area_manager','admin')` | NO | `NULL` | - |
| full_name | `varchar(150)` | NO | `NULL` | - |
| phone | `varchar(20)` | NO | `NULL` | - |
| nic_number | `varchar(12)` | YES | `NULL` | - |
| profile_photo_url | `varchar(500)` | YES | `NULL` | - |
| address_line | `varchar(255)` | YES | `NULL` | - |
| district | `varchar(50)` | YES | `NULL` | - |
| account_status | `enum('active','suspended','banned','deactivated')` | NO | `'active'` | - |
| status_reason | `varchar(255)` | YES | `NULL` | - |
| status_changed_by | `bigint(20) unsigned` | YES | `NULL` | - |
| status_changed_at | `timestamp` | YES | `NULL` | - |
| email_verified_at | `timestamp` | YES | `NULL` | - |
| last_login_at | `timestamp` | YES | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `idx_users_account_status` (nonunique): `account_status`.
- `idx_users_role` (nonunique): `role`.
- `idx_users_status_changed_by` (nonunique): `status_changed_by`.
- `PRIMARY` (unique): `user_id`.
- `uq_users_email` (unique): `email`.
- `uq_users_nic_number` (unique): `nic_number`.
- `uq_users_phone` (unique): `phone`.

Foreign keys:

- `fk_users_status_changed_by`: `status_changed_by` -> `admins.user_id`; delete SET NULL, update CASCADE.

### vehicles

| Column | Type | Nullable | Default | Extra |
| --- | --- | --- | --- | --- |
| vehicle_id | `bigint(20) unsigned` | NO | `NULL` | auto_increment |
| managed_by | `bigint(20) unsigned` | NO | `NULL` | - |
| plate_number | `varchar(15)` | NO | `NULL` | - |
| vehicle_type | `enum('van','pickup','lorry','truck','flatbed','low_bed_trailer')` | NO | `NULL` | - |
| max_load_kg | `int(10) unsigned` | NO | `NULL` | - |
| cargo_length_m | `decimal(5,2)` | NO | `NULL` | - |
| cargo_width_m | `decimal(4,2)` | NO | `NULL` | - |
| status | `enum('available','in_use','maintenance')` | NO | `'available'` | - |
| retired_at | `timestamp` | YES | `NULL` | - |
| created_at | `timestamp` | NO | `current_timestamp()` | - |
| updated_at | `timestamp` | NO | `current_timestamp()` | on update current_timestamp() |

Indexes:

- `idx_vehicles_managed_by` (nonunique): `managed_by`.
- `idx_vehicles_status` (nonunique): `status`.
- `PRIMARY` (unique): `vehicle_id`.
- `uq_vehicles_plate_number` (unique): `plate_number`.

Foreign keys:

- `fk_vehicles_managed_by`: `managed_by` -> `area_managers.user_id`; delete RESTRICT, update CASCADE.



## Approved A/B update after the baseline audit

The user explicitly approved A and B for isolated work. 037_create_wishlist_items.sql
adds three columns, two indexes (including the composite ownership PK), and two
RESTRICT foreign keys. Current isolated structure is 36 tables, 314 columns,
128 distinct indexes (171 column positions), 54 primary/unique indexes, 60 FK
constraints (61 linked column pairs), 26 CHECK constraints and two triggers.
No synthetic FK orphans/type mismatches were found. Current inventory is
`tmp/master-schema-inventory.json`; the complete pre-A/B inventory is retained in
`tmp/master-schema-inventory-before-ab.json`. The current source has 45 SQL files;
fresh approved isolated installs use 001-037 plus six existing extensions (43
scripts). This does not authorize a production rollout or migration-number change
on an unknown target ledger.

Wishlist now has an actual customer-only controller/model, SQL ownership and
uniqueness, catalogue-consistent visibility, protected mutations and a real UI.
Its former missing-feature finding above is historical. Rentals, rental payments,
agreements and maintenance requests remain missing/unapproved. Canonical legacy
messaging upgrade validation passed 15 preservation/concurrency/rollback checks;
the actual original installed schema remains unavailable and unverified.

### wishlist_items (approved isolated addition)

| Column | Type | Nullable | Default |
| --- | --- | --- | --- |
| customer_id | BIGINT UNSIGNED | NO | none |
| equipment_id | BIGINT UNSIGNED | NO | none |
| created_at | TIMESTAMP | NO | CURRENT_TIMESTAMP |

- PRIMARY KEY: (customer_id, equipment_id); prevents duplicate saves in the DB.
- idx_wishlist_equipment: equipment_id.
- fk_wishlist_customer: customer_id -> customers.user_id, RESTRICT delete/update.
- fk_wishlist_equipment: equipment_id -> equipment.equipment_id, RESTRICT delete/update.
- Creation timestamps have no automatic update clause; repeat saves retain them.
- Installing a partial/incompatible table does not enable the feature.


## Local schema layout refactor - 7 December 2026

The user authorized local-only relocation of the seven existing unnumbered SQL additions into the original schema root. Filenames, SQL bytes, dependency order and pending/isolated approval status are preserved; no migration number is assigned. Existing tests/tools now explicitly load schema/week*.sql. Normal setup still selects only [0-9][0-9][0-9]_*.sql and must never scan all root SQL. See [schema loading rules](../schema/README.md) and [relocation evidence](schema-consolidation-review.md). All previous Week 1-7 approval boundaries, security restrictions, human acceptance NOT RUN, M2 BLOCKED and PR #27 NOT MERGE-READY remain unchanged. This relocation is local and uncommitted; no original database/production work, push, PR update or Week 8 work is authorized.


## Functional SQL consolidation review - 8 December 2026

See [the complete local consolidation review](schema-consolidation-review.md). No SQL definition was safely foldable into an already applied numbered file under the existing pending/isolated policy. The seven byte-identical additions remain explicit root-level upgrade files; normal numbered selection and all upgrade paths are preserved. The locally available origin/dev is now 4bcc186 (PR #28), adding rental/wishlist/review schema and a rental API contract document but no runtime PHP in that merge. Rental DDL is now available remotely, yet remains unintegrated locally; numbering collisions now cover 029-037. Earlier dated absence statements are historical, not a claim that the new rental DDL is missing from origin. A combined manifest, target-ledger review and approved fresh-baseline/legacy strategy remain required before further consolidation. No migration history or execution policy was rewritten. Work stays local/unstaged at HEAD 2d83e40; no PR update, production migration, merge or Week 8.
