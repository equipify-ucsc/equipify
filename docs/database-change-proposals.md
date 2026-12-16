# Database and rental-contract approval proposal

Date: 6 December 2026 (Asia/Colombo). **Proposals A and B approved for isolated work by explicit user reply. Rental contract C remains pending.**

The proposal text below records what was approved. Conditional message-key changes
were validated only in canonical synthetic legacy clones; 037 Wishlist was installed
only in the isolated review/test databases. No original or production migration is
approved. See the continuation checkpoint for actual implementation/test results.
Existing Stages 1-7, role matrices and unavailable states are preserved. The user
requires approval before significant schema changes, new business rules or
permission expansion. The following work reaches that boundary.

## A. Existing messaging compatibility

The fresh approved 036 schema passes the metadata review. An existing installation
cannot safely receive 036 again: its CREATE TABLE statements correctly fail if
tables already exist. The configured original metadata connection is unavailable,
so no claim about its actual tables/data is made.

`backend/tools/MessagingSchemaReview.php` checks engines, required columns, unsigned
identities/read markers, generated IDs, request-key type/collation/nullability,
complete unique indexes, membership foreign keys with restrictive history retention,
and the message-content bound. Its 15 metadata cases include missing/partial schema,
prefix indexes, incompatible types/collations, nullable keys, missing membership,
cascade deletion and nontransactional tables. It never executes SQL. Compatibility
is not data validation, deployment approval or a permission grant.

### Proposed upgrade, conditional on target inventory and approval

1. Obtain a schema-only target inventory and migration ledger. Verify current
   conversations, memberships, IDs, timestamps, message bodies and read markers.
2. Validate duplicate memberships/keys, orphan senders, invalid bodies/encodings,
   unsupported lengths and out-of-thread read markers. Stop on ambiguity; do not
   erase history, invent participants, truncate content or mark messages read.
3. For the exact legacy shape missing only request_key, propose an additive nullable
   key, deterministic synthetic legacy keys, complete uniqueness and then NOT NULL.
   Preserve every message ID/body/sender/time, participant, read marker and existing
   notification event identity. Send no retroactive notifications.
4. If existing identifiers/engines/FKs differ, prepare a separate reviewed plan.
   Do not silently widen signed IDs, replace tables or change cascade behavior.
5. Validate the approved upgrade only in a schema-only isolated clone with synthetic
   history first; test retry deduplication, concurrent submissions, rollback,
   participant permissions and read persistence before any future rollout review.

Illustrative SQL for **one reviewed shape only**, with writers stopped and a
reviewed backup/maintenance plan. It is not an idempotent or atomic deployment:

```sql
-- PROPOSAL ONLY: do not execute against any database without approval.
ALTER TABLE messages
  ADD request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL;

UPDATE messages
SET request_key = SHA2(CONCAT('equipify:legacy-message:v1:', message_id), 256)
WHERE request_key IS NULL;

-- Verify no NULL/invalid/duplicate keys before this final step.
ALTER TABLE messages
  MODIFY request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  ADD UNIQUE INDEX uq_messages_request_key(request_key);
```

Any existing request_key column/index requires a different path. MySQL/MariaDB DDL
implicitly commits; a transaction does not make these steps reversible. A legacy
backfill or new integrity constraint remains approval-gated even in an upgrade
test clone. None has been run in this session.

## B. Approved customer Wishlist schema and API contract

The requested wishlist feature needs a new persistent customer/equipment relation.
At the approval boundary no persistent implementation existed. The approved minimal
table is now in schema/037_create_wishlist_items.sql and installed only in isolated
review/test databases. Original design:

```sql
-- PROPOSAL ONLY: not a numbered migration or installed table.
CREATE TABLE wishlist_items (
  customer_id BIGINT UNSIGNED NOT NULL,
  equipment_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id, equipment_id),
  INDEX idx_wishlist_equipment (equipment_id),
  CONSTRAINT fk_wishlist_customer FOREIGN KEY (customer_id)
    REFERENCES customers(user_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
  CONSTRAINT fk_wishlist_equipment FOREIGN KEY (equipment_id)
    REFERENCES equipment(equipment_id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
```

Proposed behavior for approval:

- Customer-only GET/POST `/customer/wishlist` and DELETE
  `/customer/wishlist/{equipment_id}`. No Admin/Area Manager/other-role grant.
- Actor ID comes from the current active session; SQL always scopes by customer.
  Writes recheck/lock the actor using the established sanction serialization pattern.
- Add only real equipment currently eligible under the approved public catalogue
  visibility policy. Client-supplied owner/customer/price fields cannot override it.
- The composite primary key prevents duplicates across tabs/processes. Repeated
  adds return the persisted existing relation; repeated removal is idempotent.
  Never return a successful save before persistence succeeds.
- View returns only currently public eligible equipment; a retired/hidden listing
  is hidden without silently deleting the saved relation. This visibility choice
  requires confirmation. Removal of an owned saved relation remains possible by ID.
- Proposed RESTRICT relationships preserve references. This may cause a listing's
  existing deletion fallback to retire it, and may block a future account deletion.
  Confirm retention/deletion policy before installing these constraints.
- No notification, email, rental request, payment or inventory reservation occurs
  merely because a private item is wishlisted.
- After approval, test refresh/logout/login durability, ownership, sanctions,
  duplicate races, rollback, retired-item visibility and session-scoped UI cleanup.

The approved implementation now enables real customer save/remove/view controls
when the complete isolated schema is present. Missing/partial installations fail
closed. This remains isolated implementation/testing approval only, not production
migrations or deployment.

## C. Rental History requires an authoritative rental contract

This checkout has neither a rental schema nor its creation/payment/logistics source
of truth. A history page cannot be made real by importing UI cards or inferring
rentals from unrelated deliveries. The self-contained Complete Master Prompt is now available. Its rental lists are
candidates for investigation, not approved lifecycle or financial rules. These
decisions still require explicit approval:

| Decision | Existing source evidence | Approval needed |
| --- | --- | --- |
| Rental lifecycle | UI examples include response, payment, active/completed/cancelled states | Exact canonical statuses, allowed transitions, actor for each transition, cancellation/expiry policy |
| Date calculation | rental-timing.js uses end minus start; jobs use inclusive days | Authoritative rental interval, timezone, lead time and inventory overlap rule |
| Deadlines | UI suggests end of next calendar day and four-day lead time | Whether these become server rules; expiry execution and race semantics |
| Price | Daily equipment rate, quantity and hardcoded UI delivery estimate | Server total formula, deposits/fees/taxes, immutable pricing snapshot policy |
| Payment | UI payment screens; no provider/settlement schema | Test-only versus provider-backed flow; successful payment evidence, retry/rollback/refund rules; never store PAN/CVV |
| Ownership | Customer and equipment owner exist; areas are explicit | Rental/customer/owner relations, manager-area selection and logistics eligibility |
| Inventory | Equipment.quantity and listing status exist | Reservation timing, partial quantities, concurrent overlap prevention and release policy |
| Delivery/collection | DeliveryModel::createFromRental() intentionally fails | When a paid rental creates delivery/return records; self-collection behavior; actor permissions |
| Completion/maintenance | No maintenance request schema | Return/completion actors and any approved maintenance/condition workflow |
| History retention | No rental agreements/audit schema | Required snapshots, audit events, agreement evidence and retention/deletion policy |

After these decisions, prepare reviewable rentals/items, event/audit and any
payment/agreement schema with ownership FKs, monetary DECIMAL fields, versioning,
unique idempotency keys and appropriate indexes. Do not predeclare those tables
or price/status rules approved. The current safe unavailable Rental History state remains. Wishlist B has its own approved implementation.

## Required decision before continuing dependent work

A and B are already approved for isolated work and must not be requested again.
Please confirm the authoritative rental rules in contract C before rental persistence or new rental operations are implemented. Approval does not authorize changing the original database,
production migrations, real communications, deployment, commit or push.

The remaining full functionality/security/workflow/regression/final acceptance
phases remain pending. The isolated environment can review existing approved
features; it is not a complete application ready for final human acceptance.

## D. Week 7 availability authorization proposal — pending approval

No delivery-personnel/technician availability-write route or approved override rule exists. The existing `available`, `busy`, `unavailable` ENUMs alone do not grant permission. Proposed bounded policy: active Area Managers may switch active staff in their current active area between `available` and `unavailable`; no staff self-edit or `busy` override. Reject changes while any pending/assigned/in-transit delivery references the driver, preserving future reservations as well as current trips. Technician changes remain unavailable until authoritative maintenance holds can be checked. Use area-first locking, lock/revalidate actor and staff, compare the expected previous availability, and leave assignments/account state untouched. No schema is needed for the driver proposal. Technician scope needs the maintenance owner's persistence/hold contract. User approved this bounded driver policy on 7 December 2026: ?Approve driver policy; keep technician writes blocked?. Implemented with area-first locks, current-user checks and optimistic expected_status; no technician write route or busy override was added.

## E. Week 7 notification preference proposal — pending approval

There is no preference table or existing category/channel/default/mandatory policy. Minimal proposed scope: all seven currently notification-authorized roles may manage only their own in-app new-message notice preference. Existing `message` is the sole optional category; message contents/conversations remain available. All other existing events continue unchanged; no security/complaint/delivery notice suppression, email, SMS or push is introduced. Default enabled preserves existing behavior. Filtering would affect future message-notification creation only; persisted history/unread/read state remains intact.

Proposed table `notification_preferences`: `user_id BIGINT UNSIGNED NOT NULL` FK to users(user_id), `category VARCHAR(80) NOT NULL`, `channel VARCHAR(20) NOT NULL`, `enabled TINYINT(1) NOT NULL DEFAULT 1`, `version INT UNSIGNED NOT NULL DEFAULT 0`, `updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`; composite PK `(user_id,category,channel)`; checks restrict category to `message`, channel to `in_app`, enabled to 0/1. FK deletion/retention policy must be approved (proposal: ON DELETE CASCADE for preferences only). Only server allowlisted values and session user are accepted. Proposed GET/PUT `/notification-preferences`; PUT requires expected version with insert/replay races serialized via the user's existing mutation lock. Missing row means enabled; missing table preserves prior delivery without silently claiming saved settings.

After policy/schema approval, add a separately reviewed namespaced extension, first apply only to isolated fresh and legacy fixtures; no original DB migration. No backfill required. Rollback disables preference filtering before archiving/removing the isolated extension; do not delete notifications or user records. Test owner isolation, invalid values, all roles/account revocation, version races, creation rollback, refresh/login durability, optional message filtering and unchanged mandatory notices. No migration or route is introduced before approval. Existing MessageModel writes messages and their notices atomically; preference reads must share that transaction and a documented lock order to avoid deadlocks.

Approval checkpoint, 7 December 2026: user explicitly selected ?Approve minimal message preference proposal?. The additive `schema/week7_notification_preferences.sql` and GET/PUT `/notification-preferences` are implemented for isolated review only. Only message/in_app/enabled is writable; missing preference row means enabled, missing/incomplete extension reports unavailable and existing message notices continue. MessageModel already locks all participant users in numeric order; optional notice filtering reads the recipient preference with a current lock inside that same transaction. Preference writes lock the acting user's row before the preference, serializing with message creation and account sanctions. No other event type is preference-filtered. The Admin and Area Manager roles may save the setting as approved, but their messaging participation remains unavailable under the existing messaging role policy; this does not grant messaging permissions. No original DB or production migration was run.

## F. Newly merged team migrations — integration deferred, approval required

Final Week 7 refresh found origin/dev 776ed64 (PR #25), adding nine unchanged Trimasha DDL files: 029 equipment_blackouts; 030 maintenance_requests; 034 maintenance_request_photos; 035 rental_agreements; 036 handover_codes; 037 inspections; 038 inspection_media; 039 damage_claims; 040 rental_change_requests. They are preserved on origin/dev and were reviewed read-only. There is no new runtime event/API implementation in that merge. Several depend on absent rentals; six numeric prefixes collide with this branch's existing additive migration ledger. Applying all files through the current glob-based installers is unsafe.

Required group decision before integration: approve one manifest identifying every immutable old migration and each new object's real prerequisite; provide/approve the authoritative rentals schema; select deployment-specific baseline and legacy-upgrade mapping; reconcile numeric collisions without reinterpreting already-applied IDs or losing group content; verify FK types, retention and upgrade/backfill policy. Preserve all nine originals and existing records, apply only to disposable fresh and schema-only legacy clones first, then test full regression/rollback. No original DB/production migration is authorized. No blind merge, numbered migration renaming or unsupported runtime state/owner inference is performed in this Week 7 change. This is a shared-schema owner handoff, not approval of another member's business logic or a reason to stop independent profile/driver/preference work.


## Functional SQL consolidation review - 8 December 2026

See [the complete local consolidation review](schema-consolidation-review.md). No SQL definition was safely foldable into an already applied numbered file under the existing pending/isolated policy. The seven byte-identical additions remain explicit root-level upgrade files; normal numbered selection and all upgrade paths are preserved. The locally available origin/dev is now 4bcc186 (PR #28), adding rental/wishlist/review schema and a rental API contract document but no runtime PHP in that merge. Rental DDL is now available remotely, yet remains unintegrated locally; numbering collisions now cover 029-037. Earlier dated absence statements are historical, not a claim that the new rental DDL is missing from origin. A combined manifest, target-ledger review and approved fresh-baseline/legacy strategy remain required before further consolidation. No migration history or execution policy was rewritten. Work stays local/unstaged at HEAD 2d83e40; no PR update, production migration, merge or Week 8.
