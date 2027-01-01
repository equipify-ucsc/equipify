<?php
/**
 * Complaints raised by the signed-in user: filing one and following it. What the
 * admins do with them is in AdminComplaintController.
 */

declare(strict_types=1);

require_once __DIR__ . '/../core/Upload.php';
require_once __DIR__ . '/../models/ComplaintModel.php';
require_once __DIR__ . '/../services/ComplaintService.php';

final class ComplaintController
{
    private const LIMITS = [
        'against_name' => 150,
        'reference'    => 30,
        'subject'      => 150,
        'details'      => 2000,
    ];

    private const MAX_EVIDENCE_BYTES = 5 * 1024 * 1024;

    /** GET /complaints?q=&status=&category=&page=&per_page= */
    public static function index(array $params = []): void
    {
        $userId  = (int) Auth::userId();
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage();
        $filters = [
            'q'        => ListQuery::search(),
            'status'   => ListQuery::enum('status', ComplaintModel::STATUSES),
            'category' => ListQuery::enum('category', array_keys(ComplaintService::CATEGORIES)),
        ];
        Response::ok(ListQuery::envelope(
            array_map(
                [self::class, 'present'],
                ComplaintModel::pageForComplainant($userId, $filters, $perPage, ($page - 1) * $perPage)
            ),
            $page,
            $perPage,
            ComplaintModel::countForComplainant($userId, $filters)
        ));
    }

    /**
     * POST /complaints
     *   {against_role, against_name, category, reference?, subject, details, evidence?: {name, data}}
     */
    public static function store(array $params = []): void
    {
        $in     = Router::jsonBody();
        $userId = (int) Auth::userId();
        $role   = (string) Auth::role();

        $againstRole = self::str($in, 'against_role');
        $againstName = self::str($in, 'against_name');
        $category    = self::str($in, 'category');
        $reference   = self::str($in, 'reference');
        $subject     = self::str($in, 'subject');
        $details     = self::str($in, 'details');

        $errors = array_filter([
            'against_role' => Validator::oneOf($againstRole, ComplaintService::RULES[$role], 'party'),
            'against_name' => Validator::required($againstName, 'Name')
                ?? Validator::maxLength($againstName, self::LIMITS['against_name'], 'Name'),
            'category'     => in_array($againstRole, ComplaintService::CATEGORIES[$category] ?? [], true)
                ? null
                : 'Select a valid category.',
            'reference'    => Validator::maxLength($reference, self::LIMITS['reference'], 'Reference'),
            'subject'      => Validator::required($subject, 'Subject')
                ?? Validator::maxLength($subject, self::LIMITS['subject'], 'Subject'),
            'details'      => Validator::required($details, 'Details')
                ?? Validator::maxLength($details, self::LIMITS['details'], 'Details'),
        ]);

        $match = null;
        if (!isset($errors['against_role']) && !isset($errors['reference'])) {
            $match = ComplaintService::match($userId, $role, $againstRole, $reference);
            if ($match === null) {
                $errors['reference'] = 'We could not find this in your own work. Check it, or leave it empty.';
            }
        }

        $evidence = null;
        if (($in['evidence'] ?? null) !== null) {
            $evidence = Upload::prepare($in['evidence'], Upload::DOCUMENTS, self::MAX_EVIDENCE_BYTES, 'Evidence');
            if (is_string($evidence)) {
                $errors['evidence'] = $evidence;
            }
        }
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        $path = $evidence === null ? null : Upload::store($evidence);
        try {
            $complaintId = ComplaintService::submit($userId, $match + [
                'against_role' => $againstRole,
                'against_name' => $againstName,
                'category'     => $category,
                'subject'      => $subject,
                'details'      => $details,
                'evidence_url' => $path,
            ]);
        } catch (Throwable $e) {
            if ($path !== null) {
                Upload::discard($path);
            }
            throw $e;
        }
        Response::ok(self::present((array) ComplaintModel::find($complaintId)), 201);
    }

    /** GET /complaints/{id}/evidence */
    public static function evidence(array $params = []): void
    {
        $id  = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $row = ($id === false || $id < 1) ? null : ComplaintModel::findForComplainant($id, (int) Auth::userId());
        if ($row === null) {
            Response::error('Complaint not found.', 404);
        }
        Upload::sendDocument($row['evidence_url'], (string) $row['complaint_ref']);
    }

    /**
     * What the complainant sees. How the admins rate the case, and whether it led
     * to an account, stays with them.
     *
     * @param array<string,mixed> $row @return array<string,mixed>
     */
    private static function present(array $row): array
    {
        return [
            'complaint_id' => (int) $row['complaint_id'],
            'reference'    => $row['complaint_ref'],
            'against_role' => $row['against_role'],
            'against_name' => $row['against_name'],
            'related_ref'  => $row['related_ref'],
            'category'     => $row['category'],
            'subject'      => $row['subject'],
            'details'      => $row['details'],
            'has_evidence' => $row['evidence_url'] !== null,
            'status'       => $row['status'],
            'resolution'   => $row['resolution'],
            'submitted_at' => $row['created_at'],
            'closed_at'    => $row['closed_at'],
        ];
    }

    /** Trimmed string input, or '' when missing / not a string. */
    private static function str(array $in, string $key): string
    {
        return is_string($in[$key] ?? null) ? trim($in[$key]) : '';
    }
}
