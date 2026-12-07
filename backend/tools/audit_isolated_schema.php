<?php
/** Read-only schema inventory. Fails before connecting to any original database. */
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__ . '/../config/db_config.php';
$name=(string)getenv('EQUIPIFY_DB_NAME');
if ((int)getenv('EQUIPIFY_DB_PORT')!==13307 || !preg_match('/\Aequipify_review_test_[a-z0-9_]+\z/',$name)) throw new RuntimeException('Explicit isolated review database required.');
$db=getDbConnection();
$root=realpath(__DIR__.'/../..');$tmp=realpath($root.'/tmp');$datadir=realpath((string)$db->query('SELECT @@datadir')->fetchColumn());
if(!$datadir || !str_starts_with(strtolower(str_replace('\\','/',$datadir)),strtolower(str_replace('\\','/',$tmp)).'/'))throw new RuntimeException('Wrong datadir.');
$queries=[
    'tables'=>'SELECT TABLE_NAME,ENGINE,TABLE_COLLATION FROM information_schema.TABLES WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME',
    'columns'=>'SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,ORDINAL_POSITION',
    'indexes'=>'SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=? ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX',
    'foreign_keys'=>'SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.UPDATE_RULE,r.DELETE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.CONSTRAINT_SCHEMA=? AND k.REFERENCED_TABLE_NAME IS NOT NULL ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION',
    'checks'=>'SELECT TABLE_NAME,CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA=? ORDER BY TABLE_NAME,CONSTRAINT_NAME',
    'triggers'=>'SELECT EVENT_OBJECT_TABLE,TRIGGER_NAME,ACTION_TIMING,EVENT_MANIPULATION,ACTION_STATEMENT FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=? ORDER BY TRIGGER_NAME',
];
$inventory=['database'=>$name,'server_version'=>$db->query('SELECT VERSION()')->fetchColumn(),'datadir'=>$datadir];
foreach($queries as $key=>$sql){$q=$db->prepare($sql);$q->execute([$name]);$inventory[$key]=$q->fetchAll();}
$columns=[];foreach($inventory['columns'] as $c)$columns[$c['TABLE_NAME'].'.'.$c['COLUMN_NAME']]=$c;
$failures=[];
foreach($inventory['tables'] as $table){if($table['ENGINE']!=='InnoDB')$failures[]='Nontransactional table '.$table['TABLE_NAME'];}
foreach($inventory['foreign_keys'] as $fk){
    $child=$columns[$fk['TABLE_NAME'].'.'.$fk['COLUMN_NAME']]['COLUMN_TYPE']??null;
    $parent=$columns[$fk['REFERENCED_TABLE_NAME'].'.'.$fk['REFERENCED_COLUMN_NAME']]['COLUMN_TYPE']??null;
    if(!$child || $child!==$parent)$failures[]='Foreign-key type mismatch '.$fk['CONSTRAINT_NAME'];
}
$groups=[];foreach($inventory['foreign_keys'] as $fk)$groups[$fk['TABLE_NAME'].'.'.$fk['CONSTRAINT_NAME']][]=$fk;
$orphans=[];
foreach($groups as $label=>$rows){
    $child=$rows[0]['TABLE_NAME'];$parent=$rows[0]['REFERENCED_TABLE_NAME'];$join=[];$nonnull=[];
    foreach($rows as $row){
        foreach([$row['TABLE_NAME'],$row['REFERENCED_TABLE_NAME'],$row['COLUMN_NAME'],$row['REFERENCED_COLUMN_NAME']] as $identifier)if(!preg_match('/\A[a-z_]+\z/',$identifier))throw new RuntimeException('Unexpected schema identifier');
        $join[]='c.`'.$row['COLUMN_NAME'].'`=p.`'.$row['REFERENCED_COLUMN_NAME'].'`';
        $nonnull[]='c.`'.$row['COLUMN_NAME'].'` IS NOT NULL';
    }
    $sql='SELECT COUNT(*) FROM `'.$child.'` c LEFT JOIN `'.$parent.'` p ON '.implode(' AND ',$join).' WHERE '.implode(' AND ',$nonnull).' AND p.`'.$rows[0]['REFERENCED_COLUMN_NAME'].'` IS NULL';
    $count=(int)$db->query($sql)->fetchColumn();if($count)$orphans[$label]=$count;
}
$inventory['foreign_key_groups_checked']=count($groups);
$inventory['orphan_foreign_key_groups']=$orphans;
foreach($orphans as $label=>$count)$failures[]='Orphan synthetic records: '.$label;
$inventory['structural_failures']=$failures;
$inventory['missing_features']=array_values(array_diff(['rentals','rental_items','payments','agreements','wishlist_items','maintenance_requests'],array_column($inventory['tables'],'TABLE_NAME')));
require_once __DIR__.'/../models/DeliveryModel.php';
require_once __DIR__.'/../models/ComplaintModel.php';
require_once __DIR__.'/../models/UserModel.php';
require_once __DIR__.'/../models/NotificationModel.php';
require_once __DIR__.'/../models/WishlistModel.php';
$inventory['runtime_capabilities']=['delivery_assignment'=>DeliveryModel::assignmentSupported(),'notification_event_keys'=>NotificationModel::eventKeysSupported(),'sanction_history'=>UserModel::sanctionHistorySupported(),'wishlist'=>WishlistModel::schemaSupported()];
$inventory['create_table']=[];
foreach($inventory['tables'] as $table){$tableName=$table['TABLE_NAME'];if(!preg_match('/\A[a-z_]+\z/',$tableName))throw new RuntimeException('Unexpected table identifier');$inventory['create_table'][$tableName]=$db->query('SHOW CREATE TABLE `'.$tableName.'`')->fetch(PDO::FETCH_NUM)[1];}
file_put_contents($root.'/tmp/master-schema-inventory.json',json_encode($inventory,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));
echo json_encode(['database'=>$name,'tables'=>count($inventory['tables']),'columns'=>count($inventory['columns']),'index_columns'=>count($inventory['indexes']),'foreign_key_columns'=>count($inventory['foreign_keys']),'foreign_key_groups_checked'=>count($groups),'orphan_foreign_key_groups'=>$orphans,'checks'=>count($inventory['checks']),'triggers'=>count($inventory['triggers']),'structural_failures'=>$failures,'runtime_capabilities'=>$inventory['runtime_capabilities'],'missing_features'=>$inventory['missing_features']],JSON_PRETTY_PRINT)."\n";
if($failures)exit(1);
