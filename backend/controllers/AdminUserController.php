<?php
declare(strict_types=1);
require_once __DIR__ . '/../models/UserModel.php';
final class AdminUserController
{
    private static function actor(): array {
        $actor = Auth::requireActiveAccount();
        if ($actor['role'] !== 'admin') Response::error('Admin access required.', 403);
        return $actor;
    }
    public static function index(array $params = []): void {
        self::actor();
        Response::ok(UserModel::operationalUsers());
    }
    public static function suspend(array $params): void { self::change($params, 'suspended'); }
    public static function ban(array $params): void { self::change($params, 'banned'); }
    public static function history(array $params): void {
        self::actor();
        $id = filter_var($params['id'] ?? '', FILTER_VALIDATE_INT, ['options'=>['min_range'=>1]]);
        if ($id === false) Response::error('Invalid user ID.', 422);
        if (!UserModel::findById($id)) Response::error('User not found.', 404);
        try { $history = UserModel::sanctionHistory($id); }
        catch (DomainException $e) { Response::error($e->getMessage(), $e->getCode()); }
        Response::ok($history);
    }
    private static function change(array $params, string $status): void {
        $actor = self::actor();
        $id = filter_var($params['id'] ?? '', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if ($id === false) Response::error('Invalid user ID.', 422);
        $input = Router::jsonBody();
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > 255) Response::error('Reason must contain 1 to 255 characters.', 422);
        try { $user = UserModel::sanction($id, (int)$actor['user_id'], $status, $reason); }
        catch (DomainException $e) { Response::error($e->getMessage(), (int)$e->getCode()); }
        catch (PDOException $e) {
            if (in_array((int)($e->errorInfo[1] ?? 0), [1020,1205,1213],true)) Response::error('Concurrent update. Reload and retry.',409);
            throw $e;
        }
        Response::ok($user);
    }
}
