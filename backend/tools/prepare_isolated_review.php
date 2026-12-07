<?php
/** CLI-only install of existing approved schema into a NEW isolated review DB. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/db_config.php';

if ((int)getenv('EQUIPIFY_DB_PORT') !== 13307
    || in_array(strtolower((string)getenv('APP_ENV')), ['prod', 'production'], true)
    || in_array(strtolower((string)getenv('EQUIPIFY_ENV')), ['prod', 'production'], true)) {
    throw new RuntimeException('Use isolated port 13307 in a non-production process.');
}
putenv('EQUIPIFY_MAIL_ENABLE_SEND=0');
putenv('EQUIPIFY_SENDMAIL_EXE=');
$root = realpath(__DIR__ . '/../..');
$server = new PDO('mysql:host=127.0.0.1;port=13307;charset=utf8mb4', DB_USER, DB_PASS, [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$datadir = realpath((string)$server->query('SELECT @@datadir')->fetchColumn());
$tmp = realpath($root . '/tmp');
if (!$datadir || !$tmp || !str_starts_with(strtolower(str_replace('\\','/',$datadir)), strtolower(str_replace('\\','/',$tmp)) . '/')) {
    throw new RuntimeException('Server datadir must be inside this workspace tmp directory.');
}
$name = 'equipify_review_test_' . gmdate('Ymd_His') . '_' . bin2hex(random_bytes(4));
$server->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
putenv('EQUIPIFY_DB_NAME=' . $name);
$db = getDbConnection();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $name) throw new RuntimeException('Wrong isolated database.');
$manifest = [];
foreach (glob($root . '/schema/[0-9][0-9][0-9]_*.sql') as $file) {
    if (str_starts_with(basename($file), '000_')) continue;
    $db->exec(file_get_contents($file));
    $manifest[] = ['file'=>'schema/' . basename($file), 'sha256'=>hash_file('sha256',$file)];
}
$extensions = [
    'week4_delivery_personnel_assignment.sql',
    'week5_complaint_classification.pending.sql',
    'week5_complaint_workflow.pending.sql',
    'week5_account_sanctions.pending.sql',
    'week5_sanction_status_compatibility.pending.sql',
    'week5_notification_events.pending.sql',
];
foreach ($extensions as $filename) {
    $file = $root . '/schema/extensions/' . $filename;
    $db->exec(file_get_contents($file));
    $manifest[] = ['file'=>'schema/extensions/' . $filename, 'sha256'=>hash_file('sha256',$file)];
}

// These are labelled synthetic records, not production accounts or fixtures
// pretending to represent completed rental/payment/wishlist functionality.
$password = 'Equipify-Test-Only!2026';
$hash = password_hash($password, PASSWORD_DEFAULT);
$ids = []; $accounts = [];
$db->beginTransaction();
foreach (['admin','area_manager','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'] as $index=>$role) {
    $email = $role . '@equipify.test';
    $db->prepare('INSERT INTO users(email,password_hash,role,full_name,phone,district) VALUES(?,?,?,?,?,?)')
        ->execute([$email,$hash,$role,'SYNTHETIC REVIEW ' . $role,'07788000' . str_pad((string)$index,2,'0',STR_PAD_LEFT),'Colombo']);
    $ids[$role] = (int)$db->lastInsertId();
    $accounts[] = ['role'=>$role,'email'=>$email,'password'=>$password];
}
$db->prepare('INSERT INTO admins(user_id) VALUES(?)')->execute([$ids['admin']]);
$db->exec("INSERT INTO areas(name) VALUES('SYNTHETIC REVIEW AREA')");
$area = (int)$db->lastInsertId();
$db->prepare('INSERT INTO area_managers(user_id,registered_by,area_id) VALUES(?,?,?)')->execute([$ids['area_manager'],$ids['admin'],$area]);
$db->prepare('INSERT INTO customers(user_id,company_name,billing_address) VALUES(?,?,?)')->execute([$ids['customer'],'SYNTHETIC REVIEW CUSTOMER','Synthetic review address']);
$db->prepare('INSERT INTO renting_parties(user_id,business_name,business_reg_no,business_address,district) VALUES(?,?,?,?,?)')->execute([$ids['renting_party'],'SYNTHETIC REVIEW OWNER','REVIEW-ONLY-001','Synthetic review address','Colombo']);
$db->prepare('INSERT INTO freelance_workers(user_id,bio,years_experience,verification_status) VALUES(?,?,?,?)')->execute([$ids['freelance_worker'],'Synthetic account for existing job workflow testing',2,'verified']);
$db->prepare('INSERT INTO maintenance_techs(user_id,registered_by,area_id) VALUES(?,?,?)')->execute([$ids['maintenance_tech'],$ids['area_manager'],$area]);
$db->prepare('INSERT INTO delivery_personnel(user_id,registered_by,area_id,driving_license_no,license_class,license_expiry) VALUES(?,?,?,?,?,?)')->execute([$ids['delivery_personnel'],$ids['area_manager'],$area,'REVIEW-LIC001','B','2099-12-31']);
$db->prepare('INSERT INTO vehicles(managed_by,plate_number,vehicle_type,max_load_kg,cargo_length_m,cargo_width_m) VALUES(?,?,?,?,?,?)')->execute([$ids['area_manager'],'REVIEW-ONLY-001','van',3000,4,2]);
$type = (int)$db->query('SELECT type_id FROM equipment_types WHERE is_active=1 ORDER BY type_id LIMIT 1')->fetchColumn();
$db->prepare('INSERT INTO equipment(owner_id,type_id,title,condition_grade,district,address,daily_rate_lkr,quantity) VALUES(?,?,?,?,?,?,?,?)')->execute([$ids['renting_party'],$type,'SYNTHETIC REVIEW EQUIPMENT','good','Colombo','Synthetic collection address',1000,2]);
$equipment = (int)$db->lastInsertId();
$start = (new DateTimeImmutable('today',new DateTimeZone('Asia/Colombo')))->modify('+30 days')->format('Y-m-d');
$end = (new DateTimeImmutable($start))->modify('+2 days')->format('Y-m-d');
$db->prepare('INSERT INTO jobs(customer_id,title,equipment,description,district,site,start_date,end_date,budget_lkr,status,published_at) VALUES(?,?,?,?,?,?,?,?,?,?,CURRENT_TIMESTAMP)')->execute([$ids['customer'],'SYNTHETIC REVIEW OPEN JOB','Synthetic equipment','Synthetic job for manual bid/hire tests','Colombo','Synthetic site',$start,$end,5000,'open']);
$job = (int)$db->lastInsertId();
$db->commit();
$metadata = ['database'=>$name,'port'=>13307,'datadir'=>$datadir,'ids'=>$ids,'area_id'=>$area,'equipment_id'=>$equipment,'job_id'=>$job,'accounts'=>$accounts,'manifest'=>$manifest,'mail_enabled'=>false,'outstanding'=>['rental backend/schema and contract missing','original messaging target compatibility unverified','not final manual acceptance readiness']];
file_put_contents($root . '/tmp/master-review-environment.json',json_encode($metadata,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo 'DATABASE=' . $name . "\n";
echo 'PASS: installed ' . count($manifest) . " existing schema scripts into a new isolated database; seeded seven synthetic role accounts.\n";
