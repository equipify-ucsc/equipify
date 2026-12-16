<?php
declare(strict_types=1);
require_once __DIR__.'/../models/WishlistModel.php';
require_once __DIR__.'/RentingPartyEquipmentController.php';
final class WishlistController
{
    private static function customer(): int
    {Auth::requireRole(['customer']);Auth::requireActiveAccount();return (int)Auth::userId();}
    private static function id($raw): int
    {
        $id=(is_int($raw)||is_string($raw))?filter_var($raw,FILTER_VALIDATE_INT):false;
        if($id===false || $id<1)Response::error('A valid equipment_id is required.',422);return $id;
    }
    private static function execute(callable $operation)
    {try{return $operation();}catch(DomainException $e){Response::error($e->getMessage(),in_array($e->getCode(),[403,404,409,422],true)?$e->getCode():409);}}
    public static function index(array $params=[]): void
    {
        $id=self::customer();$ids=[];
        if(isset($_GET['equipment_ids'])){
            $raw=$_GET['equipment_ids'];
            if(!is_string($raw) || strlen($raw)>1000 || !preg_match('/\A[1-9][0-9]*(?:,[1-9][0-9]*){0,49}\z/',$raw))Response::error('Invalid equipment selection.',422);
            foreach(explode(',',$raw) as $value)$ids[]=self::id($value);$ids=array_values(array_unique($ids));
        }
        $data=self::execute(static fn()=>WishlistModel::listing($id,ListQuery::search(),ListQuery::enum('sort',array_keys(EquipmentModel::PUBLIC_SORTS)),ListQuery::page(),ListQuery::perPage(8),$ids));
        $data['items']=array_map([RentingPartyEquipmentController::class,'presentSummary'],$data['items']);Response::ok($data);
    }
    public static function store(array $params=[]): void
    {
        $id=self::customer();$body=Router::jsonBody();if(array_diff(array_keys($body),['equipment_id']))Response::error('Invalid wishlist fields.',422);
        $equipment=self::id($body['equipment_id']??null);$data=self::execute(static fn()=>WishlistModel::add($id,$equipment));Response::ok($data,$data['created']?201:200);
    }
    public static function destroy(array $params=[]): void
    {
        $id=self::customer();if(Router::jsonBody()!==[])Response::error('Invalid wishlist fields.',422);
        $equipment=self::id($params['equipment_id']??null);Response::ok(self::execute(static fn()=>WishlistModel::remove($id,$equipment)));
    }
}
