# Equipify தனி XAMPP சோதனை வழிகாட்டி

தேதி: 6 டிசம்பர் 2026. **இது இறுதி ஏற்றுக்கொள்ளும் சோதனை அல்ல.**
Rental History-க்கான backend/schema மற்றும் authoritative rental விதிகள் இன்னும் இல்லை.
அது `Unavailable` என்று காட்டுவது சரியான தற்போதைய நிலை. Wishlist proposal B-க்கு
நீங்கள் கொடுத்த ஒப்புதலின் அடிப்படையில் தனி சூழலில் database-backed Wishlist உள்ளது.
இது முழு application அல்லது rental/payment workflow acceptance அல்ல.

## 1. இந்தச் சூழல் என்ன?

- இணைய முகவரி: **http://localhost:18099/**
- தனி MariaDB: `127.0.0.1:13307`.
- சோதனை database: `equipify_review_test_20261206_032039_64f4ae18`.
- இது workspace-இன் `tmp/master-review-db-*` கோப்புறையில் உள்ளது.
- அசல் `equipify` database அல்லது XAMPP-இன் பொதுவான configuration மாற்றப்படவில்லை.
- வெளிப்புற email அனுப்புதல் முடக்கப்பட்டுள்ளது. இங்குள்ள கணக்குகள் அனைத்தும்
  `.test` முகவரிகளைக் கொண்ட செயற்கையான சோதனைக் கணக்குகள்.

இயங்கும் XAMPP-இன் port 80/3306 தளத்துடன் இதைக் குழப்ப வேண்டாம்.
இந்தச் சோதனைக்கு URL-இல் **`:18099`** கட்டாயம் இருக்க வேண்டும்.

## 2. ஏழு சோதனைக் கணக்குகள்

அனைத்து கணக்குகளுக்கும் password: **`Equipify-Test-Only!2026`**.
இது இந்தத் தனி localhost சோதனைக்கான password மட்டும்.

| பங்கு | Email | நேரடி Login URL |
| --- | --- | --- |
| Admin | `admin@equipify.test` | [Admin Login](http://localhost:18099/frontend/Admin/Login/index.html) |
| Area Manager | `area_manager@equipify.test` | [Area Manager Login](http://localhost:18099/frontend/Area%20Manager/Login/index.html) |
| Customer | `customer@equipify.test` | [Customer Login](http://localhost:18099/frontend/Customer/Login%20%26%20Register%20Page/login.html) |
| Renting Party | `renting_party@equipify.test` | [Renting Party Login](http://localhost:18099/frontend/Renting%20Party/Login%20%26%20Register%20Page/login.html) |
| Freelance Worker | `freelance_worker@equipify.test` | [Freelance Worker Login](http://localhost:18099/frontend/Freelance%20Worker/Login%20%26%20Register%20Page/login.html) |
| Delivery Personnel | `delivery_personnel@equipify.test` | [Delivery Personnel Login](http://localhost:18099/frontend/Delivery%20Personnel/Login/index.html) |
| Maintenance Technician | `maintenance_tech@equipify.test` | [Technician Login](http://localhost:18099/frontend/Technician/Login/index.html) |

Freelance Worker கணக்கு சோதனைக்காக `verified` ஆக உருவாக்கப்பட்டுள்ளது.
அது உண்மையான நபரின் ஆவணங்கள் சரிபார்க்கப்பட்டதாகக் கூறுவதில்லை.
கணக்குகளும் role-specific database rows-மும் உண்மையான தனி சோதனை database-இல் உள்ளன;
போலியான login response பயன்படுத்தப்படவில்லை.

## 3. உள்நுழைந்து முதலில் பார்க்க வேண்டியது

1. மேலுள்ள சரியான role-இன் Login URL-ஐ திறக்கவும்.
2. அந்த role-க்கான email மற்றும் password-ஐ உள்ளிடவும்.
3. Sign In / Log In-ஐ அழுத்தவும்.
4. Profile-க்கு சென்று `SYNTHETIC REVIEW ...` கணக்கின் தகவல் காட்டப்படுகிறதா பார்க்கவும்.
5. Logout செய்து அதே protected பக்கத்தை மீண்டும் திறக்கவும். மீண்டும் login
   கேட்க வேண்டும்; பழைய தனிப்பட்ட தகவல் மீண்டும் தோன்றக்கூடாது.

ஒரே browser profile-இல் இரண்டு tabs வேறு இரண்டு தனித்தனி users அல்ல;
அவை ஒரே session cookie-ஐ பகிரலாம். Customer மற்றும் Renting Party-ஐ ஒரே நேரத்தில்
சோதிக்க இரண்டு வேறு browser profiles அல்லது வேறு browsers பயன்படுத்தவும்.
ஒரே browser-இல் user மாற்றும்போது முதலில் Logout செய்யவும்.

## 4. தற்போது உள்ள அம்சங்களுக்கான ஆரம்ப சோதனைகள்

| பங்கு | சோதிக்கலாம் | இன்னும் முடிந்ததாகக் கருதக்கூடாதது |
| --- | --- | --- |
| Customer | Profile; equipment browsing; சொந்த Job History; job draft/publish; Wishlist save/remove/view; complaints; அனுமதிக்கப்பட்ட messaging | Rental History, rental booking/payment |
| Renting Party | Profile; சொந்த equipment பட்டியல்; customer உடன் அனுமதிக்கப்பட்ட messaging | UI rental request cards அல்லது browser-only deadline/payment செயல்கள் |
| Freelance Worker | Profile; திறந்த job offers; bid; notifications; customer messaging | உண்மையான payment settlement/invoice ஆதாரம் இல்லாத திரைகள் |
| Area Manager | Profile; area-scoped personnel/vehicles; ஏற்கெனவே ஆதரிக்கப்படும் delivery பட்டியல் | Maintenance request assignment; புதிய rental-to-delivery இணைப்பு |
| Delivery Personnel | Profile; ஏற்கெனவே ஆதரிக்கப்படும் notifications/complaints; அனுமதிக்கப்பட்ட messaging | புதிய paid rental-இலிருந்து delivery தானாக உருவானது என்ற கூற்று |
| Technician | Profile; notifications/complaints; Renting Party உடன் அனுமதிக்கப்பட்ட messaging | Maintenance request workflow முழுமையாக முடிந்தது என்ற கூற்று |
| Admin | Profile; users; areas/catalogue; complaint/sanction கட்டுப்பாடுகள் | Admin messaging அல்லது நிரூபிக்கப்படாத dashboard எண்ணிக்கைகள் |

எந்த dashboard எண்ணிக்கையும் database ஆதாரமின்றி சரியானதாக எடுத்துக்கொள்ள வேண்டாம்.
Project-wide audit மற்றும் முழுமையான workflow acceptance இன்னும் நிலுவையில் உள்ளன.
இந்த வழிகாட்டி கிடைக்காத அம்சங்களை முடிந்ததாகச் சான்றளிக்காது.

### Customer Job History உதாரணம்

1. Customer-ஆக login செய்யவும்.
2. [Job History](http://localhost:18099/frontend/Customer/Job%20History/index.html) திறக்கவும்.
3. `SYNTHETIC REVIEW OPEN JOB` இருப்பதைப் பார்க்கவும்.
4. புதிதாக ஒரு செயற்கையான draft job உருவாக்கவும்; அதன் தேதியை எதிர்காலமாகத் தேர்ந்தெடுக்கவும்.
5. Refresh செய்தபிறகும் draft இருப்பதை உறுதிசெய்யவும்.
6. Search, status filter, sort ஆகியவற்றைச் சோதிக்கவும். எட்டு records-ஐ விட அதிகமாக
   இருந்தால் pagination-ஐச் சோதிக்கவும்.
7. Logout செய்து மீண்டும் login செய்தபிறகும் சொந்த records இருப்பதைப் பார்க்கவும்.

Budget மற்றும் bid தொகைகள் payment முடிந்ததற்கான ஆதாரம் அல்ல.
மற்ற customer-இன் job ID-ஐ மாற்றி அனுமதி கிடைக்கக் கூடாது; முழுமையான
ownership சோதனைக்கு தனி synthetic இரண்டாவது customer பின்னர் உருவாக்கப்படும்.

### Messaging அனுமதி

Customer ↔ Renting Party, Customer ↔ Freelance Worker,
Customer ↔ Delivery Personnel, Renting Party ↔ Delivery Personnel,
Renting Party ↔ Technician என்ற ஏற்கெனவே அனுமதிக்கப்பட்ட ஜோடிகளை மட்டுமே சோதிக்கவும்.
Admin மற்றும் Area Manager messaging தற்போது அனுமதிக்கப்படவில்லை.
சோதனைச் செய்திகளையே எழுதவும்; உண்மையான தனிப்பட்ட தகவல்களைப் பயன்படுத்த வேண்டாம்.

### புதிய Wishlist சோதனை

1. Customer-ஆக login செய்து equipment browsing பக்கத்தைத் திறக்கவும்.
2. Equipment card-இன் heart பொத்தானை அழுத்தவும். Server save முடிந்தபிறகே
   saved நிலை காட்டப்பட வேண்டும்.
3. [Wishlist](http://localhost:18099/frontend/Customer/Wishlist/index.html) பக்கத்தில்
   அதே equipment இருப்பதைச் சரிபார்க்கவும்.
4. Refresh, Logout, மீண்டும் Login செய்தபிறகும் saved item இருக்க வேண்டும்.
5. Remove அழுத்தி server பதிலுக்குப் பிறகு பட்டியல் மாறுகிறதா பார்க்கவும்.
6. வேகமாக இரண்டு clicks செய்தாலும் duplicate relation உருவாகக்கூடாது.
7. Search, தினசரி rate sort, எட்டு items-க்கு மேல் இருந்தால் pagination சோதிக்கவும்.

`Recently listed` என்பது equipment listing உருவாக்கப்பட்ட வரிசை; saved நேரத்தின்
வரிசை என்று பொருள் அல்ல. Listing retire செய்யப்பட்டால் காட்சியிலிருந்து மறையும்;
saved relation தானாக அழிக்கப்படாது. Wishlist save செய்வது rental booking,
payment அல்லது பிறருக்கான notification உருவாக்குவதில்லை. Customer அல்லாத
roles-க்கு Wishlist மாற்ற உரிமை இல்லை.

### இன்னும் unavailable: Rental History

[Rental History](http://localhost:18099/frontend/Customer/Rental%20History/index.html)
தற்போது unavailable என்று காட்ட வேண்டும். போலியான records அல்லது உண்மையில்லாத
cancel/payment success காட்டப்பட்டால் defect ஆக பதிவு செய்யவும். Unavailable
நிலையைச் சரிபார்த்தது அந்த அம்சம் செயல்படுகிறது என்று பொருள் அல்ல.

## 5. சூழலை நிறுத்துதல் / மீண்டும் தொடங்குதல்

PowerShell-இல்:

```powershell
Set-Location -LiteralPath 'C:\Users\Cyborg\Downloads\New folder\equipify'

# இந்தத் தனி சோதனைச் சூழலை மட்டும் நிறுத்த:
powershell -NoProfile -ExecutionPolicy Bypass -File backend/tools/stop_isolated_review.ps1

# நிறுத்தப்பட்ட அதே தனி database-ஐ மீண்டும் தொடங்க:
powershell -NoProfile -ExecutionPolicy Bypass -File backend/tools/start_isolated_review.ps1 -Resume
```

இந்தத் தளத்துக்கு தனியான `EQUIPIFY_REVIEW_SESSION` cookie மற்றும் session folder
உள்ளன; மற்ற localhost தளங்களின் session cookie-ஐ மாற்றாது.

இவை அசல் XAMPP configuration-ஐ மாற்றாது. Stop script process identity மற்றும்
workspace datadir-ஐச் சரிபார்த்தே தனி processes-ஐ நிறுத்தும்; database-ஐ அழிக்காது.
Port ஏற்கெனவே பயன்பாட்டில் இருந்தால் start script அதைத் தானாக நிறுத்தாது.
மற்ற XAMPP/MySQL processes-ஐ Task Manager மூலம் ஊகித்து நிறுத்த வேண்டாம்.

`-Resume` இல்லாமல் start செய்தால் புதிய தனி database உருவாகும்; அது பழைய
சோதனை records-ஐ அழிப்பதில்லை. புதிய database பெயரை
`tmp/master-review-environment.json`-இல் பார்க்கவும். மேலுள்ள தற்போதைய database
பெயர் அப்போது மாறலாம்; localhost port மற்றும் login URLs மாறாது.

## 6. Defect பதிவு செய்யும் முறை

ஒவ்வொரு பிரச்சினைக்கும் இதை எழுதவும்:

- Role மற்றும் திறந்த localhost URL.
- செய்த படிகள் மற்றும் பயன்படுத்திய synthetic record பெயர்/ID.
- எதிர்பார்த்த முடிவு; உண்மையில் நடந்த முடிவு.
- Screenshot; browser Console/Network error இருந்தால் அதையும் குறிப்பிடவும்.
- Password, session cookie, reset token அல்லது உண்மையான நபரின் தகவலைப் பகிர வேண்டாம்.

புதிய schema மற்றும் rental விதிகளுக்கான ஒப்புதல் கிடைத்த பிறகே முழு cross-role
workflow, security/regression மற்றும் இறுதி human acceptance சோதனைகளை முடிக்கலாம்.
