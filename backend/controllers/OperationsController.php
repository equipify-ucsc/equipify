<?php
declare(strict_types=1);

require_once __DIR__ . '/AreaManagerController.php';

require_once __DIR__.'/../models/OperationsModel.php';

final class OperationsController
{
    public static function complaints(array $params=[]): void
    {
        self::authorize();
        self::respond(static fn()=>OperationsModel::complaints((int)Auth::userId()));
    }

    public static function routing(array $params): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(['admin']);
        self::respond(static fn()=>OperationsModel::routing(self::id($params['id'])));
    }

    public static function routeComplaint(array $params): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(['admin']);
        $body = Router::jsonBody();
        self::fields($body,['previous','area_id']);
        self::respond(static fn()=>OperationsModel::routeComplaint(self::id($params['id']),
            self::id($body['previous'] ?? null,true),self::id($body['area_id'] ?? null,true)));
    }

    public static function coverage(array $params=[]): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(['admin']);
        self::respond(static fn()=>OperationsModel::coverage());
    }

    public static function mapDistrict(array $params): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(['admin']);
        $body = Router::jsonBody();
        self::fields($body,['district','remove']);
        if (!is_bool($body['remove'] ?? null)) Response::error('Choose a district action.',422);
        self::respond(static fn()=>OperationsModel::mapDistrict(self::id($params['id']),
            self::text($body,'district'),$body['remove']));
    }

    public static function maintenance(array $params=[]): void
    {
        self::authorize();
        self::respond(static fn()=>OperationsModel::maintenance((int)Auth::userId()));
    }

    public static function assignTech(array $params): void
    {
        self::authorize();
        $body = Router::jsonBody();
        self::fields($body,['technician_id','expected_version']);
        self::respond(static fn()=>OperationsModel::assign((int)Auth::userId(),self::id($params['id']),
            self::id($body['technician_id'] ?? null),self::id($body['expected_version'] ?? null,true)));
    }

    public static function returns(array $params=[]): void
    {
        self::authorize();
        self::respond(static fn()=>OperationsModel::returns((int)Auth::userId()));
    }

    public static function dispatch(array $params): void
    {
        self::authorize();
        self::fields(Router::jsonBody(), []);
        self::respond(static fn()=>OperationsModel::dispatch((int)Auth::userId(),self::id($params['id'])));
    }

    private static function authorize(): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(['area_manager']);
        AreaManagerController::requireOperationalArea();
    }

    private static function id($value, bool $zero = false): int
    {
        if ((!is_int($value) && !is_string($value)) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/', (string) $value)
            || strlen((string) $value) > 10 || (float) $value > 2147483647 || (int) $value < ($zero ? 0 : 1)) {
            throw new DomainException('Provide valid integer identifiers and expected_version.', 422);
        }
        return (int) $value;
    }

    private static function text(array $data, string $key): string
    {
        if (!isset($data[$key]) || !is_string($data[$key])) throw new DomainException('Provide ' . $key . ' as text.', 422);
        return $data[$key];
    }

    private static function fields(array $body, array $allowed): void
    {
        if (array_diff(array_keys($body), $allowed)) Response::error('Unexpected assignment fields.', 422);
    }

    private static function respond(callable $operation): void
    {
        try { $result = $operation(); }
        catch (DomainException $e) { Response::error($e->getMessage(), in_array($e->getCode(), [404, 409, 422], true) ? $e->getCode() : 409); }
        catch (PDOException $e) {
            $code = (int)($e->errorInfo[1] ?? 0);
            if ($code === 1062) Response::error('Already registered. Refresh and check the current assignment.',409);
            if (in_array($code,[1054,1146],true)) Response::error('Database upgrade required for this operation.',409);
            if (in_array((int) ($e->errorInfo[1] ?? 0), [1020,1205, 1213], true)) Response::error('Another assignment is being updated. Refresh and try again.', 409);
            throw $e;
        }
        Response::ok($result);
    }
}
