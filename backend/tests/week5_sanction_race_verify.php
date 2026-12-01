<?php
declare(strict_types=1);
require __DIR__.'/week4_fixture.php';week4Safety();
$f=json_decode(file_get_contents(__DIR__.'/../../tmp/week5-fixture.json'),true,512,JSON_THROW_ON_ERROR);
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$f['database']))throw new RuntimeException('Synthetic required');putenv('EQUIPIFY_DB_NAME='.$f['database']);
require __DIR__.'/../models/ComplaintModel.php';require __DIR__.'/../models/UserModel.php';
foreach($f['sanction_races'] as $i=>$entry){$u=UserModel::findById($entry['target']);$c=ComplaintModel::find($entry['complaint']);$h=UserModel::sanctionHistory($entry['target']);$expected=$i===3?0:1;if((int)$c['complaint_version']!==$expected||$c['status']!=='under_review')throw new RuntimeException('Race complaint version/status');if(count(UserModel::sanctionHistory($entry['target'],$entry['complaint']))!==($i===3?0:1))throw new RuntimeException('Scoped history exposed unrelated sanctions');if($i!==1&&count($h)!==1)throw new RuntimeException('Duplicate audit');if($i===1&&(count($h)<1||count($h)>2))throw new RuntimeException('Invalid history');if(in_array($i,[1,3])&&$u['account_status']!=='banned')throw new RuntimeException('Ban overwritten');}
echo "PASS: 8 race persistence/version/history/privacy checks\n";
