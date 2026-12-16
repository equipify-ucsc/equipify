# Database schema compatibility review

The detailed table/column/index/foreign-key inventory is in [database-schema-audit.md](database-schema-audit.md). Approved isolated proposals and unresolved rental decisions are in [database-change-proposals.md](database-change-proposals.md).

| Feature | Expected/existing structure | Gap | Proposed solution | Risk / approval |
| --- | --- | --- | --- | --- |
| Messaging | conversations, conversation_members, messages; request-key uniqueness and persisted read markers | Existing deployment shape unknown | Metadata review; conditional exact legacy-shape upgrade validated on synthetic clone | A approved for isolated work only; interrupted/partial shapes require review; target upgrade unapproved |
| Wishlist | wishlist_items owner/equipment composite primary key and RESTRICT FKs | Absent before approved B | 037 plus customer-scoped API and real frontend | B approved for isolated work; account/equipment retention constraints require deployment review |
| Rental History | No authoritative rental/payment/agreement tables | Complete backend missing | Contract C before any schema or lifecycle implementation | Significant schema and business-rule approval required |
| Maintenance assignments | No persisted maintenance task workflow | Operational backend missing | Define approved workflow and schema separately | No new task schema or permissions approved |
| Complaints, sanctions, notifications, delivery | Existing approved migrations/extensions | Original target compatibility unknown | Compare read-only target metadata and migration ledger before deployment | Preserve privacy, area scope, append-only history and event uniqueness |

Current isolated inventory: 36 InnoDB tables, 314 columns, 128 distinct indexes, 60 foreign-key constraints, 26 CHECK constraints and two sanction triggers. These values describe the isolated schema, not the original database. Installation order includes 001–037 plus six reviewed extensions; 000 and demo account imports are excluded. DDL can implicitly commit; a successful clean installation does not prove a safe production upgrade.

Beginner example: WishlistModel scopes customer_id from the authenticated session; the FK requires that customer to exist, while the composite primary key prevents saving the same equipment twice. A foreign key establishes a valid relationship; it does not authorize the current user to read someone else's row. JobController and JobModel similarly select the authenticated customer's jobs. GET reads, POST creates, and DELETE removes a saved relation; the server confirms persistence before the browser displays success.

தமிழ்: வெளிச் சாவி (foreign key) இரண்டு அட்டவணைகளின் தொடர்பை உறுதி செய்கிறது. ஆனால் அது பயனாளரின் அனுமதியை உறுதி செய்யாது. WishlistModel உள்நுழைந்த வாடிக்கையாளரின் அடையாளத்தைப் பயன்படுத்துகிறது. ஒரே பொருளை இருமுறை சேமிக்க composite primary key தடுக்கிறது. அசல் தரவுத்தளத்திற்கான மாற்ற அனுமதி வழங்கப்படவில்லை.


## Local schema layout refactor - 7 December 2026

The user authorized local-only relocation of the seven existing unnumbered SQL additions into the original schema root. Filenames, SQL bytes, dependency order and pending/isolated approval status are preserved; no migration number is assigned. Existing tests/tools now explicitly load schema/week*.sql. Normal setup still selects only [0-9][0-9][0-9]_*.sql and must never scan all root SQL. See [schema loading rules](../schema/README.md) and [relocation evidence](schema-consolidation-review.md). All previous Week 1-7 approval boundaries, security restrictions, human acceptance NOT RUN, M2 BLOCKED and PR #27 NOT MERGE-READY remain unchanged. This relocation is local and uncommitted; no original database/production work, push, PR update or Week 8 work is authorized.


## Functional SQL consolidation review - 8 December 2026

See [the complete local consolidation review](schema-consolidation-review.md). No SQL definition was safely foldable into an already applied numbered file under the existing pending/isolated policy. The seven byte-identical additions remain explicit root-level upgrade files; normal numbered selection and all upgrade paths are preserved. The locally available origin/dev is now 4bcc186 (PR #28), adding rental/wishlist/review schema and a rental API contract document but no runtime PHP in that merge. Rental DDL is now available remotely, yet remains unintegrated locally; numbering collisions now cover 029-037. Earlier dated absence statements are historical, not a claim that the new rental DDL is missing from origin. A combined manifest, target-ledger review and approved fresh-baseline/legacy strategy remain required before further consolidation. No migration history or execution policy was rewritten. Work stays local/unstaged at HEAD 2d83e40; no PR update, production migration, merge or Week 8.
