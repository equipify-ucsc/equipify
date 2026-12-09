<?php
declare(strict_types=1);

/** Metadata-only compatibility review. Never executes SQL or changes schema. */
final class MessagingSchemaReview
{
    public static function inspect(array $inventory): array
    {
        $blockers=[]; $tables=[]; $columns=[]; $indexes=[]; $foreign=[];
        foreach($inventory['tables']??[] as $row)$tables[$row['TABLE_NAME']]=$row;
        foreach($inventory['columns']??[] as $row)$columns[$row['TABLE_NAME']][$row['COLUMN_NAME']]=$row;
        foreach($inventory['indexes']??[] as $row)$indexes[$row['TABLE_NAME']][$row['INDEX_NAME']][]=$row;
        foreach($inventory['foreign_keys']??[] as $row)$foreign[$row['TABLE_NAME']][$row['CONSTRAINT_NAME']][]=$row;
        $required=[
            'conversations'=>['conversation_id','created_at'],
            'conversation_participants'=>['conversation_id','user_id','last_read_message_id'],
            'messages'=>['message_id','conversation_id','sender_id','body','sent_at','request_key'],
        ];
        foreach($required as $table=>$names){
            if(!isset($tables[$table])){$blockers[]='Missing table: '.$table;continue;}
            if(strtolower((string)$tables[$table]['ENGINE'])!=='innodb')$blockers[]='Transactional engine required: '.$table;
            foreach($names as $name)if(!isset($columns[$table][$name]))$blockers[]='Missing column: '.$table.'.'.$name;
        }
        foreach(['users'=>['user_id'],'conversations'=>['conversation_id'],'conversation_participants'=>['conversation_id','user_id','last_read_message_id'],'messages'=>['message_id','conversation_id','sender_id']] as $table=>$names){
            foreach($names as $name){
                $c=$columns[$table][$name]??null;
                if(!$c){if($table==='users')$blockers[]='Missing parent identity column: users.user_id';continue;}
                $type=preg_replace('/\(\d+\)/','',strtolower((string)$c['COLUMN_TYPE']));
                if($type!=='bigint unsigned' || $c['IS_NULLABLE']!=='NO')$blockers[]='Review identifier/read-marker type or nullability: '.$table.'.'.$name;
            }
        }
        $key=$columns['messages']['request_key']??null;
        if($key && (strtolower($key['COLUMN_TYPE'])!=='char(64)' || $key['IS_NULLABLE']!=='NO' || $key['COLLATION_NAME']!=='ascii_bin'))$blockers[]='Request-key type/nullability/collation is incompatible';
        foreach([['messages','body','text'],['messages','sent_at','timestamp'],['conversations','created_at','timestamp']] as [$table,$name,$type]){
            $c=$columns[$table][$name]??null;
            if($c && (strtolower($c['COLUMN_TYPE'])!==$type || $c['IS_NULLABLE']!=='NO'))$blockers[]='Review value type or nullability: '.$table.'.'.$name;
        }
        foreach([['messages','message_id'],['conversations','conversation_id']] as [$table,$name]){
            $c=$columns[$table][$name]??null;
            if($c && !str_contains(strtolower((string)($c['EXTRA']??'')),'auto_increment'))$blockers[]='Generated identity required: '.$table.'.'.$name;
        }
        $marker=$columns['conversation_participants']['last_read_message_id']??null;
        if($marker && (string)$marker['COLUMN_DEFAULT']!=='0')$blockers[]='Read-marker default must preserve unread semantics';
        foreach([['messages',['request_key']],['messages',['message_id']],['conversations',['conversation_id']],['conversation_participants',['conversation_id','user_id']]] as [$table,$keys]){
            $found=false;
            foreach($indexes[$table]??[] as $rows){
                usort($rows,static fn($a,$b)=>(int)$a['SEQ_IN_INDEX']<=>(int)$b['SEQ_IN_INDEX']);
                if((int)$rows[0]['NON_UNIQUE']===0 && array_column($rows,'COLUMN_NAME')===$keys && !array_filter($rows,static fn($r)=>($r['SUB_PART']??null)!==null))$found=true;
            }
            if(!$found)$blockers[]='Missing complete unique key: '.$table.'('.implode(',',$keys).')';
        }
        foreach([
            ['conversation_participants',['conversation_id'], 'conversations',['conversation_id']],
            ['conversation_participants',['user_id'], 'users',['user_id']],
            ['messages',['conversation_id','sender_id'], 'conversation_participants',['conversation_id','user_id']],
        ] as [$table,$child,$parent,$parentKeys]){
            $found=false;
            foreach($foreign[$table]??[] as $rows){
                $map=[];foreach($rows as $r)if($r['REFERENCED_TABLE_NAME']===$parent)$map[$r['COLUMN_NAME']]=$r['REFERENCED_COLUMN_NAME'];
                $want=array_combine($child,$parentKeys);ksort($map);ksort($want);
                $preserves=true;
                foreach($rows as $r)if(!in_array(strtoupper((string)($r['DELETE_RULE']??'')),['RESTRICT','NO ACTION'],true)
                    || !in_array(strtoupper((string)($r['UPDATE_RULE']??'')),['RESTRICT','NO ACTION'],true))$preserves=false;
                if($map===$want && $preserves)$found=true;
            }
            if(!$found)$blockers[]='Missing ownership/membership foreign key: '.$table.'('.implode(',',$child).')';
        }
        $bounded=false;
        foreach($inventory['checks']??[] as $row){
            $clause=preg_replace('/[\s`]+/','',strtolower((string)$row['CHECK_CLAUSE']));
            if($row['TABLE_NAME']==='messages' && $clause==='char_length(trim(body))between1and2000')$bounded=true;
        }
        if(!$bounded)$blockers[]='Message content bound requires schema/legacy-data review';
        $unique=array_values(array_unique($blockers));
        return [
            'status'=>$unique?'requires_schema_review':'metadata_compatible',
            'blockers'=>$unique,
            'original_data_validated'=>false,
            'remaining_data_checks'=>['orphan memberships/senders','invalid UTF-8 or message length','duplicate or invalid request keys','invalid read markers','existing event identities and recipient privacy'],
            'authorization'=>'Existing five-role messaging policy unchanged. Metadata compatibility is not permission or deployment approval.',
        ];
    }
}
