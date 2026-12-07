<?php
/** Exercise every registered protected route/role pair with a revoked account. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require __DIR__.'/review_active_account_test.php';
require_once __DIR__.'/../models/ComplaintModel.php';
final class ReviewRouteInventory {
    public array $rows=[];
    public function add(string $method,string $path,$handler,?array $roles=null):void {
        if($roles!==null)$this->rows[]=[$method,$path,$roles];
    }
}
$router=new ReviewRouteInventory();require __DIR__.'/../routes.php';$pairs=0;
foreach($f['accounts'] as $account){
    $id=(int)$f['ids'][$account['role']];$cases=[];
    foreach($router->rows as [$method,$path,$roles])if(in_array($account['role'],$roles,true)){
        $cases[]=[$method,preg_replace('/\{\w+\}/','999999999',$path),loginReview($account)];
    }
    try{
        $pdo->prepare("UPDATE users SET account_status='suspended' WHERE user_id=?")->execute([$id]);
        foreach($cases as [$method,$path,$cookie]){
            $c=curl_init($base.'/backend/api'.$path);$headers=[];
            curl_setopt_array($c,[CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>10,CURLOPT_COOKIE=>$cookie,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_HEADERFUNCTION=>static function($c,$h)use(&$headers){$headers[]=trim($h);return strlen($h);}]);
            if($method!=='GET')curl_setopt($c,CURLOPT_POSTFIELDS,'{}');
            $raw=curl_exec($c);$status=curl_getinfo($c,CURLINFO_RESPONSE_CODE);curl_close($c);
            check(in_array('X-Equipify-Test-Database: '.$f['database'],$headers,true),'Isolated full-route state check');
            check($status===403,$account['role'].' '.$method.' '.$path.' denies suspended account: '.$raw);$pairs++;
        }
    }finally{$pdo->prepare("UPDATE users SET account_status='active' WHERE user_id=?")->execute([$id]);}
}
echo "PASS: $checks combined checks; $pairs protected route/role pairs deny suspended existing sessions.\n";
