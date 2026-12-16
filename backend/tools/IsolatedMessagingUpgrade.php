<?php
declare(strict_types=1);
require_once __DIR__.'/MessagingSchemaReview.php';

/** Approved A validation utility. Refuses original/review/production DB targets. */
final class IsolatedMessagingUpgrade
{
    public static function inventory(PDO $db): array
    {
        $out=[];
        foreach([
            'tables'=>"SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE()",
            'columns'=>"SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()",
            'indexes'=>"SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX",
            'foreign_keys'=>"SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE()",
            'checks'=>"SELECT TABLE_NAME,CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=DATABASE()",
        ] as $key=>$sql)$out[$key]=$db->query($sql)->fetchAll();
        return $out;
    }
    public static function run(PDO $db,bool $writersStopped,?callable $afterBackfill=null): array
    {
        $name=(string)$db->query('SELECT DATABASE()')->fetchColumn();
        if((int)getenv('EQUIPIFY_DB_PORT')!==13307 || !preg_match('/\Aequipify_messaging_upgrade_test_[a-z0-9_]+\z/',$name))throw new RuntimeException('Only dedicated isolated messaging upgrade clones are allowed.');
        $tmp=realpath(__DIR__.'/../../tmp');$dir=realpath((string)$db->query('SELECT @@datadir')->fetchColumn());
        if(!$dir || !str_starts_with(strtolower(str_replace('\\','/',$dir)),strtolower(str_replace('\\','/',$tmp)).'/'))throw new RuntimeException('Wrong isolated datadir.');
        if(!$writersStopped || $db->inTransaction())throw new RuntimeException('DDL needs stopped writers and no caller transaction.');
        $review=MessagingSchemaReview::inspect(self::inventory($db));
        if($review['status']==='metadata_compatible')return ['changed'=>false,'status'=>'already_compatible'];
        $allowed=['Missing column: messages.request_key','Missing complete unique key: messages(request_key)'];
        if(array_diff($review['blockers'],$allowed) || count($review['blockers'])!==2)throw new DomainException('Legacy schema is not the approved missing-key shape; compatibility review required.',409);
        $invalid=(int)$db->query('SELECT COUNT(*) FROM conversation_participants p WHERE p.last_read_message_id<>0 AND NOT EXISTS(SELECT 1 FROM messages m WHERE m.message_id=p.last_read_message_id AND m.conversation_id=p.conversation_id)')->fetchColumn();
        if($invalid)throw new DomainException('Legacy read markers need explicit data review.',409);
        $q=$db->query('SELECT body FROM messages');$count=0;
        while($row=$q->fetch()){
            $body=$row['body'];$trim=trim($body);
            if(!mb_check_encoding($body,'UTF-8') || mb_strlen($trim)<1 || mb_strlen($trim)>2000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$body))throw new DomainException('Legacy message content needs explicit data review; no history changed.',409);
            $count++;
        }
        $db->exec('ALTER TABLE messages ADD request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL');
        $db->exec("UPDATE messages SET request_key=SHA2(CONCAT('equipify:legacy-message:v1:',message_id),256) WHERE request_key IS NULL");
        if($afterBackfill)$afterBackfill();
        $row=$db->query('SELECT COUNT(*) AS total,COUNT(DISTINCT request_key) AS distinct_keys FROM messages')->fetch();
        if((int)$row['total']!==(int)$row['distinct_keys'])throw new RuntimeException('Partial upgrade requires explicit review; request-key backfill is not unique.');
        $db->exec('ALTER TABLE messages MODIFY request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL, ADD UNIQUE INDEX uq_messages_request_key(request_key)');
        if(MessagingSchemaReview::inspect(self::inventory($db))['status']!=='metadata_compatible')throw new RuntimeException('Upgrade metadata verification failed; stop for review.');
        return ['changed'=>true,'status'=>'validated_isolated_upgrade','legacy_messages_preserved'=>$count];
    }
}
