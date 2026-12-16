<?php
/** Focused test server, NOT the application bootstrap or a deployable fallback.
 * Loads only resolved Stage 4 controllers against a fresh isolated fixture.
 * Uses the actual Stage 1 routes; unrelated APIs remain unavailable here.
 */
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server') exit;
$name = getenv('EQUIPIFY_DB_NAME') ?: '';
if ((int)getenv('EQUIPIFY_DB_PORT') !== 13307
    || !preg_match('/\Aequipify_(?:week4|areas)_test_[a-z0-9_]+\z/', $name)) {
    http_response_code(503); exit;
}
putenv('EQUIPIFY_MAIL_ENABLE_SEND=0');
putenv('EQUIPIFY_SENDMAIL_EXE=');
$sessions = __DIR__.'/../../tmp/integration-stage4-sessions/'.$name;
if (!is_dir($sessions)) mkdir($sessions, 0700, true);
session_save_path($sessions);
header('X-Equipify-Test-Database: '.$name);
header('X-Equipify-Test-Scope: integration-stage4-focused');
$path = rawurldecode((string)parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (!str_starts_with($path, '/backend/api/')) {
    // This focused harness does not execute the unresolved notification UI.
    // Return an explicit failure, never a successful stub or branch snapshot.
    if ($path === '/frontend/shared/notifications.js') { http_response_code(503); exit; }
    $root = realpath(__DIR__.'/../../frontend');
    $file = realpath(__DIR__.'/../..'.$path);
    $types = ['html'=>'text/html','js'=>'application/javascript','css'=>'text/css','png'=>'image/png','jpg'=>'image/jpeg','svg'=>'image/svg+xml','woff2'=>'font/woff2'];
    $ext = $file ? strtolower(pathinfo($file, PATHINFO_EXTENSION)) : '';
    if (!$file || !str_starts_with($file, $root.DIRECTORY_SEPARATOR) || !is_file($file) || !isset($types[$ext])) {
        http_response_code(403); exit;
    }
    header('Content-Type: '.$types[$ext]); readfile($file); exit;
}
require_once __DIR__.'/../core/Response.php';
try {
    session_set_cookie_params(['lifetime'=>0,'path'=>'/','httponly'=>true,'samesite'=>'Lax',
        'secure'=>isset($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off' && $_SERVER['HTTPS'] !== '']);
    session_start();
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if (!in_array($method, ['GET','HEAD','OPTIONS'], true)
        && strpos(strtolower($_SERVER['CONTENT_TYPE'] ?? ''), 'application/json') !== 0) {
        Response::error('Content-Type must be application/json.', 415);
    }
    // Never load branch snapshots or stub production controllers to hide conflicts.
    require_once __DIR__.'/../core/Auth.php';
    require_once __DIR__.'/../core/Validator.php';
    require_once __DIR__.'/../core/Router.php';
    require_once __DIR__.'/../core/ListQuery.php';
    require_once __DIR__.'/../controllers/AuthController.php';
    require_once __DIR__.'/../controllers/ComplaintController.php';
    require_once __DIR__.'/../controllers/AdminUserController.php';
    require_once __DIR__.'/../controllers/ProfileController.php';
    require_once __DIR__.'/../controllers/AdminDocumentController.php';
    require_once __DIR__.'/../controllers/FreelanceWorkerController.php';
    require_once __DIR__.'/../controllers/JobOfferController.php';
    require_once __DIR__.'/../controllers/AreaManagerController.php';
    require_once __DIR__.'/../controllers/AreaController.php';
    require_once __DIR__.'/../controllers/DeliveryController.php';
    require_once __DIR__.'/../controllers/VehicleController.php';
    require_once __DIR__.'/../controllers/DeliveryPersonnelController.php';
    require_once __DIR__.'/../controllers/MaintenanceTechController.php';
    $relative = substr($path, strlen('/backend/api'));
    if (!preg_match('#\A/(?:auth/(?:login|logout|me)|complaints(?:/|$)|freelancer/complaints(?:/|$)|admin/users(?:/|$)|admin/(?:areas|area-managers)(?:/|$)|area-manager/(?:area|deliveries|vehicles|delivery-personnel|maintenance-techs|technicians)(?:/|$)|profile(?:/|$)|admin/documents(?:/|$)|freelancer/(?:profile|availability|documents|portfolio|bids)(?:/|$))#', $relative)) {
        Response::error('Outside focused integration test scope.', 503);
    }
    $router = new Router();
    require __DIR__.'/../routes.php';
    $router->dispatch($method, $relative);
} catch (Throwable $e) {
    error_log('Stage 4 focused test error: '.$e);
    Response::error('Something went wrong. Please try again.', 500);
}
