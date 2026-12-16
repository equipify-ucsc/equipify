<?php
declare(strict_types=1);
require_once __DIR__.'/EquipmentModel.php';
require_once __DIR__.'/../services/ProfileMutationService.php';

final class WishlistModel
{
    /** Missing/partial installs remain unavailable rather than simulating success. */
    public static function schemaSupported(): bool
    {
        $db=getDbConnection();
        $q=$db->query("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='wishlist_items'");
        if(strtolower((string)$q->fetchColumn())!=='innodb')return false;
        $rows=$db->query("SELECT COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='wishlist_items'")->fetchAll();
        $columns=[];foreach($rows as $r)$columns[$r['COLUMN_NAME']]=$r;
        foreach(['customer_id','equipment_id'] as $name){$c=$columns[$name]??null;if(!$c || preg_replace('/\(\d+\)/','',strtolower($c['COLUMN_TYPE']))!=='bigint unsigned' || $c['IS_NULLABLE']!=='NO')return false;}
        $created=$columns['created_at']??null;
        if(!$created || !preg_match('/\Atimestamp(?:\(\d+\))?\z/',strtolower($created['COLUMN_TYPE'])) || $created['IS_NULLABLE']!=='NO'
            || !preg_match('/\Acurrent_timestamp(?:\(\d*\))?\z/',strtolower((string)$created['COLUMN_DEFAULT'])) || str_contains(strtolower($created['EXTRA']),'on update'))return false;
        $rows=$db->query("SELECT INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='wishlist_items' ORDER BY INDEX_NAME,SEQ_IN_INDEX")->fetchAll();
        $groups=[];foreach($rows as $r)$groups[$r['INDEX_NAME']][]=$r;$unique=false;
        foreach($groups as $rows)if((int)$rows[0]['NON_UNIQUE']===0 && array_column($rows,'COLUMN_NAME')===['customer_id','equipment_id'] && !array_filter($rows,static fn($r)=>$r['SUB_PART']!==null))$unique=true;
        if(!$unique)return false;
        $rows=$db->query("SELECT k.COLUMN_NAME,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.CONSTRAINT_SCHEMA=DATABASE() AND k.TABLE_NAME='wishlist_items'")->fetchAll();
        $refs=[];foreach($rows as $r)if(in_array($r['DELETE_RULE'],['RESTRICT','NO ACTION'],true) && in_array($r['UPDATE_RULE'],['RESTRICT','NO ACTION'],true))$refs[$r['COLUMN_NAME']]=$r['REFERENCED_TABLE_NAME'].'.'.$r['REFERENCED_COLUMN_NAME'];
        return ($refs['customer_id']??'')==='customers.user_id' && ($refs['equipment_id']??'')==='equipment.equipment_id';
    }
    private static function asCustomer(int $id,callable $operation)
    {
        return ProfileMutationService::run($id,'customer',static function()use($id,$operation){
            if(!self::schemaSupported())throw new DomainException('Wishlist schema installation or compatibility review is pending.',409);
            $q=getDbConnection()->prepare('SELECT 1 FROM customers WHERE user_id=?');$q->execute([$id]);
            if(!$q->fetchColumn())throw new DomainException('Your customer profile is unavailable.',403);
            return $operation(getDbConnection());
        });
    }
    public static function listing(int $id,string $search,string $sort,int $page,int $perPage,array $equipmentIds=[]): array
    {
        return self::asCustomer($id,static function(PDO $db)use($id,$search,$sort,$page,$perPage,$equipmentIds){
            $filters=['q'=>mb_substr($search,0,150),'_wishlist_customer'=>$id,'_wishlist_equipment_ids'=>$equipmentIds];
            $total=EquipmentModel::publicCount($filters);$perPage=max(1,min(50,$perPage));$page=max(1,min($page,max(1,(int)ceil($total/$perPage))));
            return ['items'=>EquipmentModel::publicPage($filters,$sort,$perPage,($page-1)*$perPage),'page'=>$page,'per_page'=>$perPage,'total'=>$total,'total_pages'=>$total===0?0:(int)ceil($total/$perPage)];
        });
    }
    public static function add(int $id,int $equipmentId): array
    {
        if($equipmentId<1)throw new DomainException('A valid equipment_id is required.',422);
        return self::asCustomer($id,static function(PDO $db)use($id,$equipmentId){
            if(!EquipmentModel::isPublic($equipmentId,true))throw new DomainException('This listing is not available.',404);
            $q=$db->prepare('INSERT INTO wishlist_items(customer_id,equipment_id) VALUES(?,?) ON DUPLICATE KEY UPDATE customer_id=VALUES(customer_id)');$q->execute([$id,$equipmentId]);
            return ['equipment_id'=>(string)$equipmentId,'saved'=>true,'created'=>$q->rowCount()===1];
        });
    }
    public static function remove(int $id,int $equipmentId): array
    {
        if($equipmentId<1)throw new DomainException('A valid equipment_id is required.',422);
        return self::asCustomer($id,static function(PDO $db)use($id,$equipmentId){
            $q=$db->prepare('DELETE FROM wishlist_items WHERE customer_id=? AND equipment_id=?');$q->execute([$id,$equipmentId]);
            return ['equipment_id'=>(string)$equipmentId,'saved'=>false,'removed'=>$q->rowCount()===1];
        });
    }
}
