<?php
/** Serialize bids and declines with job edits/hire/cancel; retain existing rules. */
declare(strict_types=1);
require_once __DIR__.'/../config/db_config.php';
final class JobOfferMutationService
{
    public static function write(int $jobId,int $workerId,bool $bid,callable $write)
    {
        $db=getDbConnection();$owns=!$db->inTransaction();if($owns)$db->beginTransaction();
        try{
            $s=$db->prepare('SELECT status,start_date<CURDATE() AS expired FROM jobs WHERE job_id=? FOR UPDATE');
            $s->execute([$jobId]);$job=$s->fetch();
            if(!$job || $job['status']!=='open' || ($bid && (int)$job['expired']===1))throw new DomainException('This job is no longer taking this action.',409);
            $s=$db->prepare('SELECT u.role,u.account_status,fw.verification_status FROM users u JOIN freelance_workers fw ON fw.user_id=u.user_id WHERE u.user_id=? FOR UPDATE');
            $s->execute([$workerId]);$worker=$s->fetch();
            if(!$worker || $worker['role']!=='freelance_worker' || $worker['account_status']!=='active' || ($bid && $worker['verification_status']!=='verified'))throw new DomainException('An active authorized operator is required.',403);
            $table=$bid?'job_declines':'job_bids'; // Closed identifiers, never request input.
            $s=$db->prepare("SELECT 1 FROM $table WHERE job_id=? AND worker_id=? LIMIT 1 FOR UPDATE");$s->execute([$jobId,$workerId]);
            if($s->fetchColumn()!==false)throw new DomainException($bid?'You declined this job, so you cannot bid on it.':'You have already bid on this job, so it cannot be declined.',409);
            $result=$write($db);if($owns)$db->commit();return $result;
        }catch(Throwable $e){if($owns && $db->inTransaction())$db->rollBack();throw $e;}
    }
}
