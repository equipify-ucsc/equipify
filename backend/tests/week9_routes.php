<?php
/** CLI-only inventory of the actual route registry; no connection is opened. */
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
require_once __DIR__.'/../models/ComplaintModel.php';
final class Router {
    public array $routes=[];
    public function add(string $method,string $path,array $handler,?array $roles=null): void {
        $this->routes[]=['method'=>$method,'path'=>$path,'controller'=>$handler[0],
            'handler'=>$handler[1],'roles'=>$roles];
    }
}
$router=new Router();require __DIR__.'/../routes.php';
echo json_encode($router->routes,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
