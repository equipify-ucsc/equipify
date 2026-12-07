# Equipify — தனிமைப்படுத்தப்பட்ட உள்ளூர் சோதனை வழிகாட்டி

தயாரிப்பு தேதி: 7 December 2026 (Asia/Colombo).
**நிலை: உள்ளூர் சூழல் தயாராக உள்ளது; பயனரின் manual testing இன்னும் செய்யப்படவில்லை.**
Automated preparation checks are not human acceptance or proof that every feature works.

> **Populated demo update — 7 December 2026:** records are now prepared automatically.
> 50 users, 5 areas/managers, 10 drivers, 10 technicians, 14 vehicles (12 seeded + 2 browser cases),
> 20 equipment listings, 15 documents, 25 complaints, 91 investigation actions, 92 notifications,
> 5 conversations and 15 messages. Original seven logins/passwords are unchanged.
> நீங்கள் தனித்தனியாக records உருவாக்க வேண்டியதில்லை. 10-minute Tamil checklist மற்றும் முழு
> audit: [dishanthan-work-audit.md](dishanthan-work-audit.md).
> Delivery intake/returns மற்றும் maintenance workflow இன்னும் BLOCKED. Human results: NOT RUN.

## 1. பாதுகாப்பான சூழல்

இந்த URL-ஐ மட்டும் பயன்படுத்தவும்: **http://localhost:18099/**.
XAMPP Control Panel-இல் வழக்கமான Apache/MySQL-ஐ தொடங்க வேண்டிய அவசியமில்லை.
Port 80/443/3306 அல்லது வேறு localhost deployment-ஐ இந்தச் சோதனைக்குப் பயன்படுத்த வேண்டாம்.

- Apache: XAMPP `C:/xampp1`, loopback `127.0.0.1:18099`.
- PHP: 8.2.12; MariaDB (XAMPP MySQL): 10.4.32, loopback port **13307**.
- Database: `equipify_review_test_20261206_032039_64f4ae18`.
- Datadir: workspace `tmp/master-review-db-314d1d3dc3254f77a6fd8c20b5429076/mysql-data`.
- Uploads: அதே தனி folder-இன் `storage`; sessions: `sessions`.
- Cookie: `EQUIPIFY_REVIEW_SESSION`. Live email disabled; PHP `mail()` disabled.
- Apache `auto_prepend_file` guard ஒவ்வொரு PHP request-க்கும் முன்னால் test name,
  port, storage, email settings மற்றும் உண்மையான database/datadir identity-ஐச் சரிபார்க்கும்.
  தவறான configuration இருந்தால் 503 கொடுத்து application-ஐத் தடுத்து நிறுத்தும்.
- Test database சேவை நிறுத்தப்பட்டால் original database-க்கு fallback செய்யாது.
- இது port 18099 preview-க்கான பாதுகாப்பு. மற்ற server-களின் application defaults இன்னும்
  `equipify:3306`; அவற்றில் இந்தச் சோதனையை நடத்த வேண்டாம்.
- Original database, original XAMPP configuration மாற்றப்படவில்லை. Production migration,
  deployment, commit, push செய்யப்படவில்லை. Real email/உண்மையான நபரின் தகவலைப் பயன்படுத்த வேண்டாம்.

## 2. Login URL மற்றும் சோதனைக் கணக்குகள்

**அனைத்து ஏழு கணக்குகளுக்கும் password: `Equipify-Test-Only!2026`**.
இவை synthetic accounts; உண்மையான பயனர்கள் அல்ல.

| Role | Email | Exact login URL |
| --- | --- | --- |
| Admin | admin@equipify.test | http://localhost:18099/frontend/Admin/Login/index.html |
| Area Manager | area_manager@equipify.test | http://localhost:18099/frontend/Area%20Manager/Login/index.html |
| Customer | customer@equipify.test | http://localhost:18099/frontend/Customer/Login%20%26%20Register%20Page/login.html |
| Renting Party | renting_party@equipify.test | http://localhost:18099/frontend/Renting%20Party/Login%20%26%20Register%20Page/login.html |
| Freelance Worker | freelance_worker@equipify.test | http://localhost:18099/frontend/Freelance%20Worker/Login%20%26%20Register%20Page/login.html |
| Delivery Personnel | delivery_personnel@equipify.test | http://localhost:18099/frontend/Delivery%20Personnel/Login/index.html |
| Maintenance Technician | maintenance_tech@equipify.test | http://localhost:18099/frontend/Technician/Login/index.html |

## 3. முதலில் செய்ய வேண்டியது

1. Chrome அல்லது Edge-ஐத் திறக்கவும். மேலுள்ள Customer link-ஐ address bar-இல் திறக்கவும்.
2. Customer email மற்றும் password கொடுத்து Login அழுத்தவும்.
3. சரியான role, பெயர், Profile வருகிறதா பார்க்கவும். Error வந்தால் password-ஐ மாற்றாமல் பதிவு செய்யவும்.
4. வேறு role சோதனைக்கு முதலில் Logout செய்யவும். ஒரே browser-இன் tabs மற்றும் private windows
   session-ஐப் பகிரலாம். ஒரே நேரத்தில் இரண்டு roles வேண்டுமெனில் தனித்தனி browser profiles
   அல்லது Chrome + Edge பயன்படுத்தவும்.
5. உண்மையான ஆவணம், அடையாள அட்டை, bank/card number, email அல்லது தனிப்பட்ட தகவலை இட வேண்டாம்.
6. ஒவ்வொரு முடிவையும் கீழே பதிவு செய்யவும். நான் சூழலைத் தயாரித்தது உங்கள் manual PASS அல்ல.

## 4. இப்போது முயற்சிக்கக்கூடிய அம்சங்கள்

இவை manual review செய்யக்கூடிய scope; முழுமையாக ஏற்றுக்கொள்ளப்பட்ட functionality என்ற அறிவிப்பு அல்ல.

| ID | செய்ய வேண்டிய படிகள் | எதிர்பார்க்கும் முடிவு | உங்கள் Actual / Result |
| --- | --- | --- | --- |
| M01 | ஏழு roles-லும் login → Profile → Logout → browser Back → Refresh | சரியான role/profile; logout பிறகு private தகவல் தெரியக்கூடாது | Not run by human |
| M02 | Customer → Browsing page → equipment details; Wishlist save → Wishlist → Refresh → logout/login → Remove | ஒரு synthetic equipment; save/remove database-இல் நீடிக்க வேண்டும்; duplicate வரக்கூடாது | Not run by human |
| M03 | Customer → Job History; search/filter/sort; Refresh | ஒரு synthetic job; தனது records மட்டும்; இல்லாத payment/worker விவரம் உருவாகக்கூடாது | Not run by human |
| M04 | ஏழு roles → Profile; சிறிய test பெயர் மாற்றம் → Save → Refresh; synthetic PNG photo upload/delete | அனுமதிக்கப்பட்ட field மட்டும் நீடிக்க வேண்டும்; upload தனி review storage-இல் மட்டும் | Not run by human |
| M05 | Customer Messages → புதிய conversation → Renting Party test பெயர் தேடல் → சிறிய test message அனுப்புதல் | conversation/history நீடிக்க வேண்டும்; Admin/Area Manager operational messaging கிடைக்கக்கூடாது | Not run by human |
| M06 | வேறு browser-இல் Renting Party login → Messages → Customer conversation; Notifications திறக்கவும் → message வாசிக்கவும் → Refresh | message வந்து இருக்க வேண்டும்; unread/read state புதுப்பிக்க வேண்டும்; duplicate event வரக்கூடாது | Not run by human |
| M07 | test message ஆக `<img src=x onerror=alert(1)>` அனுப்பவும்; read → Logout → வேறு role login → Back/Refresh | literal text மட்டும்; popup வரக்கூடாது; முந்தைய account-இன் messages தெரியக்கூடாது | Not run by human |
| M08 | Customer Complaints → அனுமதிக்கப்பட்ட synthetic target இருந்தால் test complaint உருவாக்கவும்; Admin → Complaints & Users பார்க்கவும் | complaint நீடிக்க வேண்டும்; Admin private fields பிற roles-க்கு தெரியக்கூடாது | Not run by human; target இல்லாவிட்டால் BLOCKED என எழுதவும் |
| M09 | Admin → Area Managers / Equipment Catalogue; Area Manager → Personnel / Technicians / Vehicles | area-க்கு உரிய existing data அல்லது உண்மையான empty state; அனுமதியற்ற data தெரியக்கூடாது | Not run by human; mutation/workflow acceptance pending |
| M10 | Admin Document Verification பட்டியல்; test credential submission இருந்தால் மட்டும் review செய்யவும் | உண்மையான empty state அல்லது synthetic document; private document role gate | Not run by human; submission இல்லாவிட்டால் BLOCKED |

Messaging அனுமதிக்கப்பட்ட pairs: Customer ↔ Renting Party / Freelance Worker / Delivery Personnel;
Renting Party ↔ Delivery Personnel / Maintenance Technician. Same-role, Admin மற்றும் Area Manager
operational messages அனுமதிக்கப்படவில்லை. Existing permissions-ஐ மாற்ற வேண்டாம்.

தற்போதைய populated record counts மேலுள்ள update மற்றும் audit report-இல் உள்ளன. Messages,
complaints, documents மற்றும் notifications ஏற்கெனவே உள்ளன; புதிய records உருவாக்க வேண்டியதில்லை.
Delivery intake மற்றும் maintenance request backend இல்லை; அவற்றை completed workflow எனக் கருத வேண்டாம்.
Admin sanction சோதனை account-ஐ suspend செய்யலாம்;
முதலில் login/profile/messaging சோதனைகளை முடிக்கவும்; தானாக database reset செய்ய வேண்டாம்.

## 5. முடிக்கப்பட்ட அம்சமாகச் சோதிக்கக்கூடாதவை

- Rental booking / Confirm Request / Rental History: authoritative rental contract மற்றும் backend/schema இல்லை.
- Payment/card collection, rental approval/cancellation/expiry, deposits, agreements, invoices மற்றும் settlements: completed workflow அல்ல.
- Maintenance requests/assignments: தேவையான schema/workflow இல்லை; sample cards முடிவுக்கான ஆதாரம் அல்ல.
- Freelance Worker unsupported Job History, payment settlement/invoice/rating endpoints: unavailable; payout-method profile fields தனி scope.
- Dashboard sample metrics/activity, prototype buttons மற்றும் browser-local/demo data: completed database functionality அல்ல.
- Forgot/Reset Password live email delivery: routes/deployment readiness உறுதி செய்யப்படவில்லை; real email அனுப்ப வேண்டாம்.
- Original database compatibility, production schema upgrade மற்றும் complete end-to-end acceptance: இந்த preparation-இல் செய்யப்படவில்லை.

Unavailable message சரியாக வந்தாலும் underlying feature-க்கு PASS எழுத வேண்டாம்;
`BLOCKED / feature incomplete` என்று எழுதவும்.

## 6. சிக்கல் பதிவு

ஒவ்வொரு case-க்கும் ID, role, URL, எடுத்த படிகள், எதிர்பார்த்த முடிவு, உண்மையான முடிவு,
PASS/FAIL/BLOCKED, screenshot மற்றும் நேரம் பதிவு செய்யவும். Session cookie/token-ஐப் பகிர வேண்டாம்.
Unauthorized private data தெரிந்தால் அந்த case-ஐ FAIL எனப் பதிவு செய்யவும்.
**மேலுள்ள எல்லா manual cases-மும் பயனர் செய்யும் வரை Not run ஆகவே இருக்கும்.**

## 7. நிறுத்த / மீண்டும் தொடங்க

Workspace PowerShell-இல் (தேவைப்பட்டால் Windows அனுமதி உள்ள terminal):

```powershell
Set-Location -LiteralPath 'C:\Users\Cyborg\Downloads\New folder\equipify'
# இந்த isolated processes மட்டும் நிறுத்தும்; data அழிக்காது:
powershell -NoProfile -ExecutionPolicy Bypass -File backend/tools/stop_isolated_review.ps1
# அதே test data-ஐ மீண்டும் பயன்படுத்த:
powershell -NoProfile -ExecutionPolicy Bypass -File backend/tools/start_isolated_review.ps1 -Resume
```

`-Resume` இல்லாமல் தொடங்க வேண்டாம்: அது புதிய தனி database உருவாக்கும். Port busy என்றால்
வேறு process-ஐ ஊகித்து நிறுத்த வேண்டாம். `tmp/master-review-processes.json` ownership-ஐச் சரிபார்க்கவும்.
503 configuration rejected என்றால் original DB-க்கு மாற்றாமல் isolated settings-ஐச் சரிசெய்ய வேண்டும்.
Sandbox-இல் Apache directory access தோல்வியடைந்தது; approved native execution-இல் Syntax OK.

## 8. தயாரிப்பு சரிபார்ப்பு — automated evidence மட்டும்

- Git: branch `integration/admin-dev-week5`; HEAD `2a362958281c97ff7630701c6737bcac902ebc2e`;
  MERGE_HEAD `3baa19750000f2ad9a9314912dbc5ab70ebc78ec`; unresolved conflicts **0**.
- ஆரம்ப index: 250 staged paths; 19 unstaged tracked paths; 10 untracked paths.
  Existing approved/source work preserved; no staging/reset/branch change.
- Apache configuration syntax OK; API rewrite, PHP, seven logins, role/session restrictions,
  private-path blocking, Wishlist/notifications/profile reads: **385 automated smoke checks passed**.
- Combined HTTP + separate upload root/photo create/read/delete/original storage preservation:
  **408 automated checks passed**, including the 385 above (not 793 separate checks).
- Guard: valid settings accepted; missing port, original port, original database, enabled live mail,
  original storage rejected: **6 cases passed**. CLI harness initially mishandled child environment;
  explicit per-child settings fixed the harness. No guard permission was relaxed.
- Actual database/port/datadir verified; seven active accounts/password hashes verified.
- Isolated schema: 36 tables, 314 columns, 60 FK groups; no structural failures/orphan groups.
  Missing: rentals, rental_items, payments, agreements, maintenance_requests.
- Evidence: `tmp/manual-preparation-smoke.log`, `tmp/manual-environment-check.php`,
  `tmp/master-schema-audit.json` (if present), owned server logs under review run folder.
- Start helper PowerShell parse and scoped Git whitespace checks passed.
- Only preparation tooling and this guide changed in this task. No claim of human PASS,
  browser workflow acceptance, production readiness or completed rental functionality.
## Week 7 isolated review — current continuation

Use [dishanthan-week7-review.md](dishanthan-week7-review.md) for the current five-minute checklist, URLs, synthetic credentials and explicit expected outcomes. Run `& backend/tests/run_week7.ps1` to prepare/reuse all supported data automatically, or `-Test` to run the new model/race/API checks. The separate PHP demo is on http://127.0.0.1:18107 and verified isolated MySQL remains on 13307. Existing master-review and Week 6 environments are not the Week 7 fixture.

Human cases remain **NOT RUN** until you personally record PASS/FAIL/BLOCKED. The driver profile, technician profile, approved free-driver toggle, real Admin complaint notices and minimal message preference are reviewable. Technician writes, damage-dispute alerts, new delivery-request notices and M2 remain BLOCKED. Screenshots in ignored tmp/week7-browser-* are automated evidence only. தமிழில் விளக்கமும் சோதனை வழிமுறையும் Week 7 review-இல் உள்ளன. தனித்தனியாக test records உருவாக்கத் தேவையில்லை.
