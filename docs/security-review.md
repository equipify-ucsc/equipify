> 7 December 2026 GitHub preparation update: see [Week 1?5 integration review](week1-5-github-review.md) for current supported-feature/security evidence, fixes and remaining dependencies. Earlier no-push statements are historical; the current request authorizes a reviewed integration-branch push and draft PR, subject to passing checks. No production deployment or full Week 1?5 acceptance is claimed.

# Security review — work in progress

6 December 2026. This is an evidence checkpoint, not a complete security certification.

| Finding | Severity | Reproduction/source | Remediation and evidence | Status |
| --- | --- | --- | --- | --- |
| Rental request falsely reports success | High integrity | Customer/Confirm Request previously called showSuccess without persistence | Replaced simulation with unavailable state; browser checks hide forms and success | Fixed in working integration |
| Mock rental payment falsely reports paid | High integrity | Customer/Payment accepted RQ-2041 from MOCK_REQUESTS | Removed mock lookup, financial calculations and paid simulation; no visible card form | Fixed in working integration |
| Generated freelancer history, payments and invoices; nonpersistent rating success | High integrity | Registered jobs/payments/invoice/rating methods in FreelanceWorkerMockController | Active-account and existing worker role checks, explicit 409; 385-check seven-role HTTP suite covers these denials | Fixed in working integration |
| Customer Profile samples resemble real records | Medium integrity | Profile showed 42 rentals, spending, reviews and saved counts | Removed samples; retained actual profile and customer jobs; browser verification | Fixed in working integration |
| Original database compatibility unknown | Deployment blocker | Original metadata connection unavailable | Isolated schema audit only; target metadata and upgrade review still required | Open |
| Upload storage not isolated from workspace application storage | Test isolation concern | Upload::store and private file controllers use backend/storage | Do not run upload-changing manual cases until separate storage configuration and regression are reviewed | Open |
| Complete per-method authorization audit pending | Audit limitation | Router::requireRole checks session role; current-account checks are controller/model responsibilities | Route inventory is evidence of declared roles only; ownership, active status and transactions require further review | Open |

Existing evidence includes participant-scoped messaging, generic notification previews, event deduplication, sanction serialization, complaint privacy, owner-scoped wishlist and session-version response cleanup. Historical passing tests are recorded in integration-admin-dev.md. These do not establish every endpoint's security.

Response::send sets no-store and an identity header. api/index.php requires JSON on writes; session cookies use HttpOnly and SameSite=Lax. This is source evidence, not proof of exhaustive CSRF resistance. Deployment origin/TLS/CORS configuration remains part of the pending review. SQL parameters, uploads, path access, XSS sinks, rate limits, session revocation and all seven-role ownership/area paths still need complete audit evidence.

தமிழ்: இது முழுமையான பாதுகாப்புச் சான்று அல்ல. போலியான வெற்றி தகவல்கள் நீக்கப்பட்டுள்ளன. ஒவ்வொரு API-யின் உரிமை மற்றும் கணக்கு நிலைச் சோதனையும் இன்னும் முழுமையாக முடிக்கப்பட வேண்டும். உண்மையான பயனாளர் தரவையோ அசல் தரவுத்தளத்தையோ பயன்படுத்த வேண்டாம்.

## Week 7 profile, availability and preference security checkpoint

User explicitly approved manager changes to active same-area free drivers (available/unavailable only), and own optional in-app message preferences for existing notification roles. Technician availability remains unavailable. Staff model queries now also require matching current user/actor roles, preventing stale subtype rows from appearing in an area roster. Profile photos reuse stored-path/containment/MIME/no-store protection after exact same-area staff authorization; no raw storage path or private documents are exposed.

Availability uses area-first manager/target/hold locking and expected previous state; future/active holds reject changes. Preferences use current active-user locking, a per-user composite primary key and expected version. Message creation already locks participant users in numeric order; preference reads/filtering stay inside that source transaction. No optional preference suppresses other alerts, removes history, changes account restrictions or grants messaging access. Missing/partial preference schema preserves prior message delivery and reports settings unavailable.

Tests cover real profile/photo permissions, foreign areas, path traversal, sensitive-field exclusions, seven-role preference ownership/validation/persistence, driver state/assignment eligibility, outer rollback, message/notice rollback, process races, literal XSS, delayed logout and browser Back/Forward. Initial failures and exact counts are recorded in [Week 7 review](dishanthan-week7-review.md). The isolated extension is not a production migration approval; deployment compatibility and human acceptance remain pending.


## Local schema layout refactor - 7 December 2026

The user authorized local-only relocation of the seven existing unnumbered SQL additions into the original schema root. Filenames, SQL bytes, dependency order and pending/isolated approval status are preserved; no migration number is assigned. Existing tests/tools now explicitly load schema/week*.sql. Normal setup still selects only [0-9][0-9][0-9]_*.sql and must never scan all root SQL. See [schema loading rules](../schema/README.md) and [relocation evidence](schema-consolidation-review.md). All previous Week 1-7 approval boundaries, security restrictions, human acceptance NOT RUN, M2 BLOCKED and PR #27 NOT MERGE-READY remain unchanged. This relocation is local and uncommitted; no original database/production work, push, PR update or Week 8 work is authorized.
