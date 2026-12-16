> 7 December 2026 GitHub preparation update: see [Week 1?5 integration review](week1-5-github-review.md) for current supported-feature/security evidence, fixes and remaining dependencies. Earlier no-push statements are historical; the current request authorizes a reviewed integration-branch push and draft PR, subject to passing checks. No production deployment or full Week 1?5 acceptance is claimed.

# Deployment blockers — no deployment authorized

- [ ] Complete feature inventory and controller/model ownership/area/status audit.
- [ ] Obtain authoritative rental lifecycle, price/payment, reservation and logistics rules; review resulting schema before implementation.
- [ ] Define and approve any maintenance workflow/schema still required.
- [ ] Read-only comparison of the original target schema and migration ledger; no original records required.
- [ ] Review messaging compatibility on an authorized target clone; isolate interrupted upgrade recovery.
- [ ] Review Wishlist retention constraints before any target installation.
- [ ] Configure isolated upload storage and verify private upload paths before upload manual tests.
- [ ] Finish supported cross-role workflows, security audit and complete regression; record failures/skips honestly.
- [ ] Review legacy source encodings and environment compatibility.
- [ ] Complete human manual testing and explicit application acceptance.
- [ ] Obtain separate merge/commit/push and deployment approval.

The formerly documented Renting Party Dashboard trailing blank line has now been removed under the master prompt's explicit safe-cleanup scope. This resolves that whitespace defect only; it does not close the blockers above.

தமிழ்: மேலுள்ள தடைகள் திறந்த நிலையில் உள்ளன. அசல் தரவுத்தளத்தில் migration செய்யக்கூடாது. மனிதச் சோதனை மற்றும் இறுதி அனுமதிக்கு முன் commit, push அல்லது deployment செய்யக்கூடாது.


## Local schema layout refactor - 7 December 2026

The user authorized local-only relocation of the seven existing unnumbered SQL additions into the original schema root. Filenames, SQL bytes, dependency order and pending/isolated approval status are preserved; no migration number is assigned. Existing tests/tools now explicitly load schema/week*.sql. Normal setup still selects only [0-9][0-9][0-9]_*.sql and must never scan all root SQL. See [schema loading rules](../schema/README.md) and [relocation evidence](schema-consolidation-review.md). All previous Week 1-7 approval boundaries, security restrictions, human acceptance NOT RUN, M2 BLOCKED and PR #27 NOT MERGE-READY remain unchanged. This relocation is local and uncommitted; no original database/production work, push, PR update or Week 8 work is authorized.


## Functional SQL consolidation review - 8 December 2026

See [the complete local consolidation review](schema-consolidation-review.md). No SQL definition was safely foldable into an already applied numbered file under the existing pending/isolated policy. The seven byte-identical additions remain explicit root-level upgrade files; normal numbered selection and all upgrade paths are preserved. The locally available origin/dev is now 4bcc186 (PR #28), adding rental/wishlist/review schema and a rental API contract document but no runtime PHP in that merge. Rental DDL is now available remotely, yet remains unintegrated locally; numbering collisions now cover 029-037. Earlier dated absence statements are historical, not a claim that the new rental DDL is missing from origin. A combined manifest, target-ledger review and approved fresh-baseline/legacy strategy remain required before further consolidation. No migration history or execution policy was rewritten. Work stays local/unstaged at HEAD 2d83e40; no PR update, production migration, merge or Week 8.
