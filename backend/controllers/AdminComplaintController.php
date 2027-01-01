<?php
/**
 * Complaint management: every complaint on the platform, one case in full, and
 * what an admin decides about it. routes.php restricts all of it to admins.
 */

declare(strict_types=1);

require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/../models/ComplaintModel.php';
require_once __DIR__ . '/../services/ComplaintService.php';

final class AdminComplaintController
{
    /** The outcome is also sent as a notification, which holds 2000 characters. */
    private const MAX_NOTE = 1000;

    /** users.status_reason */
    private const MAX_REASON = 255;

    /** GET /admin/complaints?q=&role=&category=&status=&priority=&severity=&sort=role|status&dir=&page=&per_page= */
    public static function index(array $params = []): void
    {
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage();
        $filters = [
            'q'        => ListQuery::search(),
            'role'     => ListQuery::enum('role', array_keys(ComplaintService::RULES)),
            'category' => ListQuery::enum('category', array_keys(ComplaintService::CATEGORIES)),
            'status'   => ListQuery::enum('status', ComplaintModel::STATUSES),
            'priority' => ListQuery::enum('priority', ComplaintModel::PRIORITIES),
            'severity' => ListQuery::enum('severity', ComplaintModel::SEVERITIES),
        ];
        $rows = ComplaintModel::pageForAdmin(
            $filters,
            ListQuery::enum('sort', ['role', 'status']),
            ListQuery::enum('dir', ['asc', 'desc']),
            $perPage,
            ($page - 1) * $perPage
        );
        Response::ok(ListQuery::envelope(
            array_map([self::class, 'present'], $rows),
            $page,
            $perPage,
            ComplaintModel::countForAdmin($filters)
        ));
    }

    /** GET /admin/complaints/{id} */
    public static function show(array $params = []): void
    {
        self::sendOne(self::findOr404($params));
    }

    /** GET /admin/complaints/{id}/evidence */
    public static function evidence(array $params = []): void
    {
        $row = self::findOr404($params);
        Upload::sendDocument($row['evidence_url'], (string) $row['complaint_ref']);
    }

    /** POST /admin/complaints/{id}/status  {status, note}: the note is optional for under_review */
    public static function updateStatus(array $params = []): void
    {
        $row  = self::findOr404($params);
        $in   = Router::jsonBody();
        $to   = is_string($in['status'] ?? null) ? $in['status'] : '';
        $note = is_string($in['note'] ?? null) ? trim($in['note']) : '';

        $errors = array_filter([
            'status' => Validator::oneOf($to, ComplaintModel::STATUSES, 'status'),
            'note'   => ($to === 'under_review' ? null : Validator::required($note, 'Note'))
                ?? Validator::maxLength($note, self::MAX_NOTE, 'Note'),
        ]);
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }
        $id = (int) $row['complaint_id'];
        if (!ComplaintService::changeStatus($id, (int) Auth::userId(), $to, $note === '' ? null : $note)) {
            Response::error('This complaint has moved on since you opened it. Open it again to see the latest.', 409);
        }
        self::sendOne((array) ComplaintModel::find($id));
    }

    /** PUT /admin/complaints/{id}/assessment  {priority, severity: null = not assessed} */
    public static function assess(array $params = []): void
    {
        $row      = self::findOr404($params);
        $in       = Router::jsonBody();
        $severity = $in['severity'] ?? null;
        $errors   = array_filter([
            'priority' => Validator::oneOf($in['priority'] ?? null, ComplaintModel::PRIORITIES, 'priority'),
            'severity' => $severity === null ? null : Validator::oneOf($severity, ComplaintModel::SEVERITIES, 'severity'),
        ]);
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }
        $id = (int) $row['complaint_id'];
        ComplaintService::assess($id, (int) Auth::userId(), $in['priority'], $severity);
        self::sendOne((array) ComplaintModel::find($id));
    }

    /** POST /admin/complaints/{id}/account  {status: suspended | banned, reason} */
    public static function actOnAccount(array $params = []): void
    {
        $row    = self::findOr404($params);
        $in     = Router::jsonBody();
        $status = is_string($in['status'] ?? null) ? $in['status'] : '';
        $reason = is_string($in['reason'] ?? null) ? trim($in['reason']) : '';
        $errors = array_filter([
            'status' => Validator::oneOf($status, ['suspended', 'banned'], 'status'),
            'reason' => Validator::required($reason, 'Reason') ?? Validator::maxLength($reason, self::MAX_REASON, 'Reason'),
        ]);
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }
        $id = (int) $row['complaint_id'];
        if ($row['against_user_id'] === null
            || !ComplaintService::actOnAccount($id, (int) $row['against_user_id'], (int) Auth::userId(), $status, $reason)
        ) {
            Response::error('That account can no longer be changed from this case. Open it again to see the latest.', 409);
        }
        self::sendOne((array) ComplaintModel::find($id));
    }

    // ------------------------------------------------------------- helpers

    /** @return array<string,mixed> */
    private static function findOr404(array $params): array
    {
        $id  = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $row = ($id === false || $id < 1) ? null : ComplaintModel::find($id);
        if ($row === null) {
            Response::error('Complaint not found.', 404);
        }
        return $row;
    }

    /** One case in full. @param array<string,mixed> $row */
    private static function sendOne(array $row): void
    {
        Response::ok(self::present($row) + [
            'details'       => $row['details'],
            'has_evidence'  => $row['evidence_url'] !== null,
            'resolution'    => $row['resolution'],
            'closed_at'     => $row['closed_at'],
            'handled_by'    => $row['handler_name'],
            'related'       => self::related($row),
            'target'        => $row['against_user_id'] === null ? null : [
                'user_id'        => (int) $row['against_user_id'],
                'name'           => $row['target_name'],
                'email'          => $row['target_email'],
                'role'           => $row['target_role'],
                'account_status' => $row['target_status'],
            ],
            'next_statuses' => ComplaintService::TRANSITIONS[$row['status']],
            'sanctions'     => ComplaintService::sanctions($row),
            'history'       => ComplaintModel::actions((int) $row['complaint_id']),
        ]);
    }

    /**
     * The work it is about, when the reference was matched to some.
     *
     * @param array<string,mixed> $row
     * @return array<int,array{reference:string,title:string,status:string}>
     */
    private static function related(array $row): array
    {
        $related = [];
        if ($row['rental_id'] !== null) {
            $related[] = ['reference' => $row['rental_ref'], 'title' => $row['rental_title'], 'status' => $row['rental_status']];
        }
        if ($row['delivery_id'] !== null) {
            $related[] = ['reference' => $row['delivery_ref'], 'title' => 'Delivery', 'status' => $row['delivery_status']];
        }
        if ($row['job_id'] !== null) {
            $related[] = ['reference' => 'JOB-' . $row['job_id'], 'title' => $row['job_title'], 'status' => $row['job_status']];
        }
        return $related;
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function present(array $row): array
    {
        return [
            'complaint_id'      => (int) $row['complaint_id'],
            'reference'         => $row['complaint_ref'],
            'complainant_name'  => $row['complainant_name'],
            'complainant_role'  => $row['complainant_role'],
            'complainant_email' => $row['complainant_email'],
            'against_role'      => $row['against_role'],
            'against_name'      => $row['against_name'],
            'related_ref'       => $row['related_ref'],
            'category'          => $row['category'],
            'subject'           => $row['subject'],
            'priority'          => $row['priority'],
            'severity'          => $row['severity'],
            'status'            => $row['status'],
            'submitted_at'      => $row['created_at'],
        ];
    }
}
