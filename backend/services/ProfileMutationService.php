<?php
declare(strict_types=1);
require_once __DIR__.'/../config/db_config.php';

/** Serialize self-service writes with sanctions and revalidate the current actor. */
final class ProfileMutationService
{
    public static function run(int $id, string $role, callable $write)
    {
        $db = getDbConnection(); $owns = !$db->inTransaction();
        if ($owns) $db->beginTransaction(); else $db->exec('SAVEPOINT profile_mutation');
        try {
            $stmt=$db->prepare('SELECT * FROM users WHERE user_id=? FOR UPDATE');
            $stmt->execute([$id]); $account=$stmt->fetch();
            if (!$account || $account['role']!==$role || $account['account_status']!=='active')
                throw new DomainException('Your account or role changed. Please sign in again.',403);
            $result=$write($account);
            if ($owns) $db->commit(); else $db->exec('RELEASE SAVEPOINT profile_mutation');
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                if ($owns) $db->rollBack();
                else { $db->exec('ROLLBACK TO SAVEPOINT profile_mutation'); $db->exec('RELEASE SAVEPOINT profile_mutation'); }
            }
            throw $e;
        }
    }
}
