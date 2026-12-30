<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/ComplaintModel.php';
require_once __DIR__ . '/../models/ComplaintActionModel.php';
require_once __DIR__ . '/../core/Upload.php';

final class ComplaintController
{
    public const MAX_ATTACHMENT_BYTES = 5242880;

    public static function metadata(array $params = []): void
    {
        self::requireReader();
        Response::ok(['categories' => ComplaintModel::CATEGORIES, 'statuses' => ComplaintModel::STATUSES,
            'severities' => ComplaintModel::SEVERITIES, 'priorities' => ComplaintModel::PRIORITIES,
            'classification_supported' => ComplaintModel::classificationSupported(),
            'workflow_supported' => ComplaintModel::workflowSupported(),
            'target_roles' => ComplaintModel::TARGET_ROLES[Auth::role()] ?? [],
            'max_attachment_bytes' => self::MAX_ATTACHMENT_BYTES]);
    }

    public static function targets(array $params = []): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(array_keys(ComplaintModel::TARGET_ROLES));
        Response::ok(ComplaintModel::targets((int) Auth::userId(), (string) Auth::role()));
    }

    public static function index(array $params = []): void
    {
        self::requireReader();
        $owner = in_array(Auth::role(), ComplaintModel::REVIEWERS, true) ? null : (int) Auth::userId();
        $severity = self::classificationFilter('severity', ComplaintModel::SEVERITIES);
        $priority = self::classificationFilter('priority', ComplaintModel::PRIORITIES);
        try { $data = ComplaintModel::listing($owner, ListQuery::search(),
            ListQuery::enum('status', ComplaintModel::STATUSES), ListQuery::search('category'),
            ListQuery::search('sort'), ListQuery::search('direction'), ListQuery::page(), ListQuery::perPage(), $severity, $priority);
        } catch (DomainException $e) { Response::error($e->getMessage(), $e->getCode()); }
        $data['items'] = array_map([self::class, 'present'], $data['items']);
        Response::ok($data);
    }

    public static function store(array $params = []): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(array_keys(ComplaintModel::TARGET_ROLES));
        $in = Router::jsonBody();
        $id = filter_var($in['against_user_id'] ?? null, FILTER_VALIDATE_INT);
        $target = ($id === false || $id < 1) ? null : ComplaintModel::target($id);
        $errors = [];
        if ($target === null || $target['account_status'] !== 'active' ||
            !ComplaintModel::canTarget((int) Auth::userId(), (string) Auth::role(), (int) $id, $target['role'])) {
            $errors['against_user_id'] = 'Select an authorized user to complain against. You cannot select yourself.';
        }
        $input = [];
        foreach (['category' => 80, 'subject' => 150, 'description' => 2000] as $field => $limit) {
            $input[$field] = is_string($in[$field] ?? null) ? trim($in[$field]) : '';
            $message = Validator::required($input[$field], ucfirst($field)) ??
                Validator::maxLength($input[$field], $limit, ucfirst($field));
            if ($message !== null) $errors[$field] = $message;
        }
        if (!in_array($input['category'], ComplaintModel::CATEGORIES, true)) $errors['category'] = 'Select a valid category.';
        $prepared = null;
        if (isset($in['attachment'])) {
            $prepared = Upload::prepare($in['attachment'], Upload::DOCUMENTS, self::MAX_ATTACHMENT_BYTES, 'Supporting evidence');
            if (is_string($prepared)) $errors['attachment'] = $prepared;
        }
        if ($errors) Response::error('Please fix the highlighted fields.', 422, $errors);

        $path = null;
        try {
            if ($prepared !== null) $path = Upload::store($prepared);
            $complaintId = ComplaintModel::insert((int) Auth::userId(), (string) Auth::role(), (int) $id, $input, $path);
        } catch (Throwable $e) {
            if ($path !== null) Upload::discard($path);
            if ($e instanceof DomainException) Response::error($e->getMessage(), $e->getCode() === 409 ? 409 : 422);
            if ($e instanceof PDOException) self::databaseConflict($e);
            throw $e;
        }
        Response::ok(self::present((array) ComplaintModel::find($complaintId)), 201);
    }

    public static function show(array $params = []): void
    {
        Response::ok(self::present(self::authorized($params)));
    }

    public static function updateStatus(array $params = []): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(['admin']);
        $row = self::authorized($params);
        $in = Router::jsonBody();
        $target = $params['workflow_status'] ?? null;
        $allowed = $target === null ? ['status','reason','expected_version'] : ['reason','expected_version'];
        if (array_diff(array_keys($in), $allowed)) Response::error('Unexpected workflow fields.', 422);
        $status = $target ?? ($in['status'] ?? null);
        if (isset($in['reason']) && !is_string($in['reason'])) Response::error('Reason must be text.', 422);
        if (!in_array($status, ComplaintModel::STATUSES, true)) Response::error('Select a valid status.', 422);
        $version = self::expectedVersion($in, true);
        try { $result = ComplaintActionModel::changeStatus((int) $row['complaint_id'], $status, (int) Auth::userId(), $version, $in['reason'] ?? null); }
        catch (DomainException $e) { Response::error($e->getMessage(), $e->getCode()); }
        catch (PDOException $e) { self::databaseConflict($e); }
        Response::ok(self::present($result));
    }

    public static function resolve(array $params = []): void { $params['workflow_status'] = 'resolved'; self::updateStatus($params); }
    public static function dismiss(array $params = []): void { $params['workflow_status'] = 'dismissed'; self::updateStatus($params); }
    public static function escalate(array $params = []): void { $params['workflow_status'] = 'escalated'; self::updateStatus($params); }

    public static function history(array $params = []): void
    {
        $row = self::authorized($params);
        // Full investigation history is Admin-only. Owners see the public outcome in details.
        Auth::requireRole(['admin']);
        $stmt = getDbConnection()->prepare('SELECT * FROM complaint_actions WHERE complaint_id = ? ORDER BY created_at ASC, action_id ASC');
        $stmt->execute([$row['complaint_id']]);
        Response::ok($stmt->fetchAll());
    }

    public static function suspendTarget(array $params = []): void { self::sanctionTarget($params, 'suspended'); }
    public static function banTarget(array $params = []): void { self::sanctionTarget($params, 'banned'); }

    private static function sanctionTarget(array $params, string $status): void
    {
        Auth::requireActiveAccount(); Auth::requireRole(['admin']);
        $row = self::authorized($params); $in = Router::jsonBody();
        if (array_diff(array_keys($in), ['reason','confirmed','expected_version']) || ($in['confirmed'] ?? null) !== true) Response::error('Explicit confirmation and only reason, confirmed and expected_version are required.', 422);
        $reason = is_string($in['reason'] ?? null) ? trim($in['reason']) : '';
        if ($reason === '' || mb_strlen($reason, 'UTF-8') > 255) Response::error('Reason must contain 1 to 255 characters.', 422);
        $version = self::expectedVersion($in, true);
        try { UserModel::sanction(0, (int)Auth::userId(), $status, $reason, (int)$row['complaint_id'], $version); }
        catch (DomainException $e) { Response::error($e->getMessage(), $e->getCode()); }
        catch (PDOException $e) { self::databaseConflict($e); }
        Response::ok(self::present((array)ComplaintModel::find((int)$row['complaint_id'])));
    }

    public static function sanctionHistory(array $params = []): void
    {
        Auth::requireActiveAccount(); Auth::requireRole(['admin']);
        $row = self::authorized($params);
        try { $history = empty($row['against_user_id']) ? [] : UserModel::sanctionHistory((int)$row['against_user_id'], (int)$row['complaint_id']); }
        catch (DomainException $e) { Response::error($e->getMessage(), $e->getCode()); }
        Response::ok($history);
    }

    public static function classify(array $params = []): void
    {
        Auth::requireActiveAccount();
        Auth::requireRole(['admin']);
        $row = self::authorized($params);
        $in = Router::jsonBody();
        if (array_diff(array_keys($in), ['severity','priority','expected_version'])
            || !array_key_exists('severity', $in) || !array_key_exists('priority', $in)) {
            Response::error('Provide only severity, priority and expected_version. Use null for unclassified.', 422);
        }
        foreach (['severity' => ComplaintModel::SEVERITIES, 'priority' => ComplaintModel::PRIORITIES] as $key => $allowed) {
            if ($in[$key] !== null && !in_array($in[$key], $allowed, true)) Response::error('Select a valid ' . $key . '.', 422);
        }
        $version = self::expectedVersion($in, true);
        try { $result = ComplaintActionModel::classify((int) $row['complaint_id'], (int) Auth::userId(), $version, $in['severity'], $in['priority']); }
        catch (DomainException $e) { Response::error($e->getMessage(), $e->getCode()); }
        catch (PDOException $e) { self::databaseConflict($e); }
        Response::ok(self::present($result));
    }

    private static function expectedVersion(array $in, bool $required = false): ?int
    {
        if (!$required && !ComplaintModel::classificationSupported()) return null;
        $value = $in['expected_version'] ?? null;
        if (!is_int($value) || $value < 0 || $value > 4294967295) Response::error('A nonnegative integer expected_version is required.', 422);
        return $value;
    }

    private static function classificationFilter(string $key, array $allowed): string
    {
        $value = $_GET[$key] ?? '';
        if (!is_string($value) || ($value !== '' && $value !== 'unclassified' && !in_array($value, $allowed, true))) Response::error('Invalid ' . $key . ' filter.', 422);
        return $value;
    }

    private static function databaseConflict(PDOException $e): void
    {
        if (in_array((int) ($e->errorInfo[1] ?? 0), [1020,1205,1213], true)) Response::error('Concurrent update. Reload and retry.', 409);
        throw $e;
    }

    public static function attachment(array $params = []): void
    {
        $row = self::authorized($params);
        $path = $row['attachment_url'] ?? '';
        // Only files managed by Upload may be streamed; never redirect to a supplied URL.
        if (!preg_match('#^uploads/[a-f0-9]{32}\.(pdf|jpg|png|webp)$#D', $path, $match)) {
            Response::error('Evidence not found.', 404);
        }
        $full = Upload::root() . '/' . $path;
        $mimes = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];
        if (!is_file($full) || is_link($full)
            || !str_starts_with((string) realpath($full), (string) realpath(Upload::root() . '/uploads') . DIRECTORY_SEPARATOR)
            || (new finfo(FILEINFO_MIME_TYPE))->file($full) !== $mimes[$match[1]]) {
            Response::error('Evidence not found.', 404);
        }
        header('Content-Type: ' . $mimes[$match[1]]);
        header('Content-Disposition: inline; filename="evidence.' . $match[1] . '"');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header("Content-Security-Policy: sandbox");
        header('Content-Length: ' . filesize($full));
        readfile($full);
        exit;
    }

    private static function authorized(array $params): array
    {
        self::requireReader();
        $id = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $row = ($id === false || $id < 1) ? null : ComplaintModel::find($id);
        if ($row === null || !ComplaintModel::canView($row, (int) Auth::userId(), (string) Auth::role())) {
            Response::error('Complaint not found.', 404);
        }
        return $row;
    }

    private static function requireReader(): void
    {
        Auth::requireActiveAccount();
        if (Auth::role() === 'area_manager') Response::error('Complaint access is unavailable until complaint-area ownership is defined.', 403);
        Auth::requireRole(array_merge(array_keys(ComplaintModel::TARGET_ROLES), ComplaintModel::REVIEWERS));
    }

    private static function present(array $row): array
    {
        if (Auth::role() === 'admin') {
            $target = empty($row['against_user_id']) ? null : UserModel::findById((int)$row['against_user_id']);
            $row['target_account_status'] = $target['account_status'] ?? null;
            $row['sanctions_supported'] = UserModel::sanctionHistorySupported();
            $eligible = $row['sanctions_supported'] && ComplaintModel::workflowSupported() && $target
                && (int)$target['user_id'] !== (int)Auth::userId() && in_array($target['role'], UserModel::OPERATIONAL_ROLES, true)
                && in_array($row['status'], ['under_review','escalated'], true);
            $row['sanction_actions'] = !$eligible ? [] : (in_array($target['account_status'], ['active','deactivated'],true) ? ['suspend','ban'] : ($target['account_status'] === 'suspended' ? ['ban'] : []));
        }
        $row['workflow_supported'] = ComplaintModel::workflowSupported();
        if (Auth::role() !== 'admin') {
            foreach (['resolved_by','dismissal_reason','dismissed_by','dismissed_at','escalation_reason','escalated_by','escalated_at'] as $private) unset($row[$private]);
        }
        $row['complaint_id'] = (int) $row['complaint_id'];
        $row['classification_supported'] = ComplaintModel::classificationSupported();
        $row['severity'] = $row['severity'] ?? null;
        $row['priority'] = $row['priority'] ?? null;
        $row['complaint_version'] = isset($row['complaint_version']) ? (int) $row['complaint_version'] : null;
        $row['attachment_url'] = empty($row['attachment_url']) ? null : '/complaints/' . $row['complaint_id'] . '/attachment';
        return $row;
    }
}
