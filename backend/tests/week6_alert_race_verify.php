<?php
declare(strict_types=1);
// Explicit test contract; does not enable these mappings in application processes.
putenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE=scheduled_end_at');
putenv('EQUIPIFY_DELIVERY_MANAGER_SOURCE=assigned_by');
require __DIR__.'/../services/DeliveryLateAlertService.php';
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week6-alert-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))exit(2);
putenv('EQUIPIFY_DB_PORT=13307');putenv('EQUIPIFY_DB_NAME='.$f['database']);$db=getDbConnection();
if(realpath($db->query('SELECT @@datadir')->fetchColumn())!==realpath($f['datadir']))exit(2);
$s=$db->prepare('SELECT COUNT(*) FROM notifications WHERE event_key LIKE ?');$s->execute(['delivery:'.$f['races'][0].':late:%']);if((int)$s->fetchColumn()!==1)throw new RuntimeException('Duplicate concurrent event');
$s->execute(['delivery:'.$f['races'][1].':late:%']);if((int)$s->fetchColumn()>1)throw new RuntimeException('Duplicate cancellation race event');
if(DeliveryLateAlertService::check($f['races'][1])['status']!=='not_late')throw new RuntimeException('Cancelled delivery generated a later notice');
echo "PASS: 3 persisted race/dedup/terminal checks; an alert committed before cancellation may remain historical.\n";
