<?php
/** Atomic, current-actor credential decisions. Individual freelancer documents
 * do not establish aggregate worker verification: that policy is unresolved.
 */
declare(strict_types=1);
require_once __DIR__.'/../config/db_config.php';
require_once __DIR__.'/../models/CredentialDocModel.php';
require_once __DIR__.'/../models/RentingPartyModel.php';
final class DocumentVerificationService
{
    public static function decide(array $doc, string $status, int $adminId, ?string $reason): bool
    {
        if (!in_array($status,['verified','rejected'],true)
            || ($status==='rejected' && ($reason===null || trim($reason)==='' || mb_strlen($reason,'UTF-8')>255)))
            throw new DomainException('A valid decision and rejection reason are required.',422);
        $db = getDbConnection();
        $owns = !$db->inTransaction();
        try {
            return self::review($db, $owns, $doc, $status, $adminId, $reason);
        } catch (PDOException $e) {
            // Refresh the actor and decision after a MariaDB snapshot conflict.
            if (!$owns || $db->inTransaction() || (int)($e->errorInfo[1] ?? 0) !== 1020) throw $e;
            return self::review($db, true, $doc, $status, $adminId, $reason);
        }
    }

    private static function review(PDO $db, bool $owns, array $doc, string $status, int $adminId, ?string $reason): bool
    {
        if($owns)$db->beginTransaction();else $db->exec('SAVEPOINT document_review');
        try {
            $probe=$db->prepare('SELECT user_id FROM credential_docs WHERE credential_doc_id=?');
            $probe->execute([(int)$doc['credential_doc_id']]);$owner=$probe->fetchColumn();
            if(!$owner)throw new DomainException('Document not found.',404);
            $ids=array_unique([$adminId,(int)$owner]);sort($ids,SORT_NUMERIC);$users=[];
            $lock=$db->prepare('SELECT user_id,role,account_status FROM users WHERE user_id=? FOR UPDATE');
            foreach($ids as $id){$lock->execute([$id]);if($u=$lock->fetch())$users[(int)$u['user_id']]=$u;}
            $actor=$users[$adminId]??null;
            $admin=$db->prepare('SELECT user_id FROM admins WHERE user_id=?');$admin->execute([$adminId]);
            if(!$actor || $actor['role']!=='admin' || $actor['account_status']!=='active' || !$admin->fetchColumn())
                throw new DomainException('Active Admin required.',403);
            $stmt=$db->prepare('SELECT * FROM credential_docs WHERE credential_doc_id=? FOR UPDATE');
            $stmt->execute([(int)$doc['credential_doc_id']]);$current=$stmt->fetch();
            if(!$current || (int)$current['user_id']!==(int)$owner)throw new DomainException('Document changed. Reload.',409);
            $changed=CredentialDocModel::decide((int)$current['credential_doc_id'],$status,$adminId,$reason===null?null:trim($reason));
            if($changed && ($users[(int)$owner]['role']??null)==='renting_party' && $current['doc_type']==='business_registration') {
                // Preserve the established business-registration rule, but an older
                // document cannot overwrite the decision on a newer submission.
                $business=$db->prepare('SELECT user_id FROM renting_parties WHERE user_id=? FOR UPDATE');$business->execute([$owner]);
                if(!$business->fetchColumn())throw new DomainException('Business profile is incomplete. Contact support.',409);
                $latest=$db->prepare("SELECT credential_doc_id FROM credential_docs WHERE user_id=? AND doc_type='business_registration' ORDER BY submitted_at DESC,credential_doc_id DESC LIMIT 1 FOR UPDATE");
                $latest->execute([$owner]);
                if((int)$latest->fetchColumn()===(int)$current['credential_doc_id']) RentingPartyModel::setVerificationStatus((int)$owner,$status);
            }
            // No freelancer verification propagation without an agreed required-
            // document/expiry/rejection aggregation policy. Existing eligibility stays restricted.
            if($owns)$db->commit();else $db->exec('RELEASE SAVEPOINT document_review');
            return $changed;
        } catch(Throwable $e) {
            if($db->inTransaction()){if($owns)$db->rollBack();else{$db->exec('ROLLBACK TO SAVEPOINT document_review');$db->exec('RELEASE SAVEPOINT document_review');}}
            throw $e;
        }
    }
}
