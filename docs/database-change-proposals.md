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
