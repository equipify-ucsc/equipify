<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/week4_fixture.php'; week4Safety();
$name=$argv[1]??'';
if(!preg_match('/\Aequipify_week4_test_[a-z0-9_]+\z/',$name))throw new RuntimeException('Synthetic DB required.');
putenv('EQUIPIFY_DB_NAME='.$name);
require __DIR__.'/../models/ComplaintActionModel.php';
$job=json_decode(base64_decode($argv[2]),true,512,JSON_THROW_ON_ERROR);
echo "READY\n";flush();
if(trim(fgets(STDIN))!=='GO')exit(2);
try {
    if ($job['action'] === 'notification_replay') {
        $db=getDbConnection();$db->beginTransaction();NotificationService::complaintSubmitted($job['id']);$db->commit();$row=ComplaintModel::find($job['id']);
    } elseif (str_starts_with($job['action'], 'sanction_')) {
        require_once __DIR__.'/../models/UserModel.php';
        $status = str_contains($job['action'], 'ban') ? 'banned' : 'suspended';
        UserModel::sanction($job['target'] ?? 0,$job['actor'],$status,'Synthetic race sanction',str_contains($job['action'],'standalone') ? null : $job['id'],str_contains($job['action'],'standalone') ? null : 0);
        $row=ComplaintModel::find($job['id']);
    } elseif (in_array($job['action'], ['resolved','dismissed','escalated'],true)) {
        $row=ComplaintActionModel::changeStatus($job['id'],$job['action'],$job['actor'],0,'Synthetic race decision');
    } else $row=$job['action']==='status' ? ComplaintActionModel::changeStatus($job['id'],'under_review',$job['actor'],0)
        : ComplaintActionModel::classify($job['id'],$job['actor'],0,'high','P1');
    echo json_encode(['status'=>200,'version'=>(int)$row['complaint_version']])."\n";
} catch(DomainException $e){echo json_encode(['status'=>$e->getCode()])."\n";}
catch (PDOException $e) { if(in_array((int)($e->errorInfo[1]??0),[1020,1205,1213],true)) echo json_encode(['status'=>409])."\n"; else throw $e; }
