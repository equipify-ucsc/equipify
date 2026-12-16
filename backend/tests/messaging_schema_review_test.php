<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/../tools/MessagingSchemaReview.php';
$source=json_decode(file_get_contents(__DIR__.'/../../tmp/master-schema-inventory.json'),true,512,JSON_THROW_ON_ERROR);
$checks=0;
function check(bool $ok,string $label):void{global $checks;if(!$ok)throw new RuntimeException('FAILED: '.$label);$checks++;}
function rejected(array $inventory,string $label):void{check(MessagingSchemaReview::inspect($inventory)['status']==='requires_schema_review',$label);}
check(MessagingSchemaReview::inspect($source)['status']==='metadata_compatible','Existing approved fresh schema metadata is compatible');
check(!MessagingSchemaReview::inspect($source)['original_data_validated'],'Metadata never claims existing history was validated');
$x=$source;$x['columns']=array_values(array_filter($x['columns'],static fn($r)=>!($r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='request_key')));rejected($x,'Legacy missing request key requires migration review');
$x=$source;$x['indexes']=array_values(array_filter($x['indexes'],static fn($r)=>!($r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='request_key')));rejected($x,'Partial install without unique request key fails closed');
$x=$source;foreach($x['indexes'] as &$r)if($r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='request_key')$r['SUB_PART']=16;unset($r);rejected($x,'Prefix index is not a complete request-key constraint');
$x=$source;foreach($x['columns'] as &$r)if($r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='sender_id')$r['COLUMN_TYPE']='int(11)';unset($r);rejected($x,'Legacy signed or narrow IDs require inventory/upgrade review');
$x=$source;foreach($x['columns'] as &$r)if($r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='request_key')$r['IS_NULLABLE']='YES';unset($r);rejected($x,'Nullable backfill stage is not ready');
$x=$source;foreach($x['columns'] as &$r)if($r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='request_key')$r['COLLATION_NAME']='utf8mb4_unicode_ci';unset($r);rejected($x,'Case-insensitive request keys require review');
$x=$source;$x['foreign_keys']=array_values(array_filter($x['foreign_keys'],static fn($r)=>$r['TABLE_NAME']!=='messages'));rejected($x,'Missing sender membership FK requires review');
$x=$source;foreach($x['tables'] as &$r)if($r['TABLE_NAME']==='messages')$r['ENGINE']='MyISAM';unset($r);rejected($x,'Nontransactional legacy messaging cannot satisfy rollback contract');
$x=$source;$x['tables']=array_values(array_filter($x['tables'],static fn($r)=>$r['TABLE_NAME']!=='conversation_participants'));rejected($x,'Incomplete table set is not a fresh-install success');
$x=$source;foreach($x['foreign_keys'] as &$r)if($r['TABLE_NAME']==='messages')$r['DELETE_RULE']='CASCADE';unset($r);rejected($x,'Cascade deletion cannot silently replace the approved history policy');
$x=$source;foreach($x['columns'] as &$r)if($r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='message_id')$r['EXTRA']='';unset($r);rejected($x,'Non-generated message identity is incompatible');
$x=$source;$x['checks']=array_values(array_filter($x['checks'],static fn($r)=>$r['TABLE_NAME']!=='messages'));rejected($x,'Missing message content constraint requires review');
$x=$source;foreach($x['columns'] as &$r)if($r['TABLE_NAME']==='messages'&&$r['COLUMN_NAME']==='body')$r['IS_NULLABLE']='YES';unset($r);rejected($x,'Nullable legacy message content requires review');
echo "PASS: $checks metadata compatibility cases; no legacy migrations or business data mutations executed.\n";
