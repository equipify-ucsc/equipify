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
