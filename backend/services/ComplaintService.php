<?php
/**
 * Filing a complaint and everything an admin does with it. Each change runs in a
 * transaction that also writes the complaint_actions row and tells whoever needs
 * to know.
 *
 *   submit()         -> submitted, and the admins are told
 *   changeStatus()   along TRANSITIONS, and the complainant is told. Escalating
 *                    it also tells the other admins.
 *   assess()         priority and severity, seen by admins only
 *   actOnAccount()   suspends or bans the person complained about
 *
 * RULES and CATEGORIES are the ones of the project brief. The Complaints pages
 * hold a copy to build their form from (frontend/shared/complaints-api.js).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/ComplaintModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/../models/JobModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/NotificationService.php';

final class ComplaintService
{
    /** Who each role may complain about. */
    public const RULES = [
        'customer'           => ['renting_party', 'freelance_worker', 'delivery_personnel'],
        'renting_party'      => ['customer', 'freelance_worker', 'delivery_personnel'],
        'freelance_worker'   => ['customer'],
        'maintenance_tech'   => ['renting_party'],
        'delivery_personnel' => ['customer'],
    ];

    /** category => the roles it can be about. */
    public const CATEGORIES = [
        'equipment_condition' => ['renting_party'],
        'damage_loss'         => ['customer', 'freelance_worker', 'delivery_personnel'],
        'payment'             => ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel'],
        'late_no_show'        => ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel'],
        'unsafe_conditions'   => ['customer', 'renting_party'],
        'conduct'             => ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel'],
        'policy_fraud'        => ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel'],
        'other'               => ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel'],
    ];

    /** What an admin can move a complaint to. A closed one can only be opened again. */
    public const TRANSITIONS = [
        'submitted'    => ['under_review', 'escalated', 'resolved', 'dismissed'],
        'under_review' => ['escalated', 'resolved', 'dismissed'],
        'escalated'    => ['under_review', 'resolved', 'dismissed'],
        'resolved'     => ['under_review'],
        'dismissed'    => ['under_review'],
    ];

    /** Statuses that close a complaint. Their note is the outcome the complainant reads. */
    public const CLOSED = ['resolved', 'dismissed'];

    /** Statuses in which an admin can act on the account: somebody has to be looking at the case. */
    private const INVESTIGATING = ['under_review', 'escalated'];

    /** Account status => what an admin can still make it from a case. Lifting it is done on the user list. */
    private const SANCTIONS = [
        'active'      => ['suspended', 'banned'],
        'suspended'   => ['banned'],
        'deactivated' => ['suspended', 'banned'],
    ];

    /**
     * The rental, delivery or job a typed reference stands for, and who on the
     * other side of it has the role complained about.
     *
     * A reference that looks like one of ours has to be this user's own work, and
     * the answer is the same whether it belongs to somebody else or does not exist.
     * Anything else (an invoice number, a site name) is kept as typed.
     *
     * @return array{related_ref:?string,rental_id:?int,job_id:?int,delivery_id:?int,against_user_id:?int}|null
     *         null when it is not theirs
     */
    public static function match(int $userId, string $role, string $againstRole, string $reference): ?array
    {
        $none = ['related_ref' => null, 'rental_id' => null, 'job_id' => null, 'delivery_id' => null, 'against_user_id' => null];
        if (preg_match('/\A(RQ|DL|JOB)[-\s]?0*([1-9]\d{0,17})\z/i', $reference, $m) !== 1) {
            return ['related_ref' => $reference === '' ? null : $reference] + $none;
        }
        $id = (int) $m[2];
        switch (strtoupper($m[1])) {
            case 'RQ':
                return self::matchRental($userId, $role, $againstRole, $id, $none);
            case 'DL':
                return self::matchDelivery($userId, $role, $againstRole, $id, $none);
            default:
                return self::matchJob($userId, $role, $againstRole, $id, $none);
        }
    }

    /**
     * @param array<string,mixed> $complaint the columns ComplaintModel::insert takes
     * @return int the new complaint_id
     */
    public static function submit(int $complainantId, array $complaint): int
    {
        return self::inTransaction(static function () use ($complainantId, $complaint): int {
            $complaintId = ComplaintModel::insert($complainantId, $complaint);
            ComplaintModel::logAction($complaintId, $complainantId, 'submitted', null, null, null);

            $row = (array) ComplaintModel::find($complaintId);
            NotificationService::notifyAdmins(
                'complaint',
                'New complaint',
                $row['complaint_ref'] . ': ' . $row['complainant_name'] . ' complained about ' . $row['against_name']
                    . '. "' . $row['subject'] . '"',
                self::adminLink($complaintId)
            );
            return $complaintId;
        });
    }

    /**
     * @param string|null $note the outcome for a closing status, else a remark for the admins
     * @return bool false when it can no longer move there
     */
    public static function changeStatus(int $complaintId, int $adminId, string $to, ?string $note): bool
    {
        return self::inTransaction(static function () use ($complaintId, $adminId, $to, $note): bool {
            ComplaintModel::lock($complaintId);
            $row  = (array) ComplaintModel::find($complaintId);
            $from = (string) $row['status'];
            if (!in_array($to, self::TRANSITIONS[$from], true)) {
                return false;
            }
            $closes = in_array($to, self::CLOSED, true);
            ComplaintModel::setStatus($complaintId, $to, $adminId, $closes ? $note : null);
            ComplaintModel::logAction($complaintId, $adminId, 'status_changed', $from, $to, $note);

            [$title, $what] = self::news($from, $to);
            NotificationService::notify(
                (int) $row['complainant_id'],
                'complaint',
                $title,
                $row['complaint_ref'] . ' ("' . $row['subject'] . '") ' . $what . ($closes ? ' ' . $note : ''),
                '../Complaints/index.html'
            );
            if ($to === 'escalated') {
                self::tellOtherAdmins($row, $adminId, (string) $note);
            }
            return true;
        });
    }

    /** Stores the priority and severity. Nothing is written when neither changes. */
    public static function assess(int $complaintId, int $adminId, string $priority, ?string $severity): void
    {
        self::inTransaction(static function () use ($complaintId, $adminId, $priority, $severity): void {
            ComplaintModel::lock($complaintId);
            $row     = (array) ComplaintModel::find($complaintId);
            $changes = [];
            if ($row['priority'] !== $priority) {
                $changes[] = 'Priority: ' . $row['priority'] . ' to ' . $priority . '.';
            }
            if ($row['severity'] !== $severity) {
                $changes[] = 'Severity: ' . ($row['severity'] ?? 'not assessed') . ' to ' . ($severity ?? 'not assessed') . '.';
            }
            if ($changes === []) {
                return;
            }
            ComplaintModel::setAssessment($complaintId, $priority, $severity);
            ComplaintModel::logAction($complaintId, $adminId, 'assessed', null, null, implode(' ', $changes));
        });
    }

    /**
     * What an admin can make the account of the person complained about, if the
     * complaint was matched to one and is being looked at.
     *
     * @param array<string,mixed> $complaint a ComplaintModel::find row
     * @return string[]
     */
    public static function sanctions(array $complaint): array
    {
        return $complaint['against_user_id'] !== null && in_array($complaint['status'], self::INVESTIGATING, true)
            ? self::SANCTIONS[$complaint['target_status']] ?? []
            : [];
    }

    /**
     * @param int $targetId the account the complaint was matched to
     * @return bool false when the case or the account no longer allows it
     */
    public static function actOnAccount(
        int $complaintId,
        int $targetId,
        int $adminId,
        string $accountStatus,
        string $reason
    ): bool {
        return self::inTransaction(static function () use ($complaintId, $targetId, $adminId, $accountStatus, $reason): bool {
            // Both before the first read, so that it sees what another admin has just done.
            ComplaintModel::lock($complaintId);
            UserModel::lock($targetId);
            $row = (array) ComplaintModel::find($complaintId);
            if (!in_array($accountStatus, self::sanctions($row), true)) {
                return false;
            }
            UserModel::setAccountStatus($targetId, $accountStatus, $reason, $adminId);
            ComplaintModel::logAction(
                $complaintId,
                $adminId,
                'account_actioned',
                null,
                null,
                $row['target_name'] . ' was ' . $accountStatus . '. Reason: ' . $reason
            );
            return true;
        });
    }

    // ------------------------------------------------------------- matching

    /** @param array<string,mixed> $none @return array<string,mixed>|null */
    private static function matchRental(int $userId, string $role, string $againstRole, int $id, array $none): ?array
    {
        $rental = null;
        if ($role === 'customer') {
            $rental = RentalModel::findForCustomer($id, $userId);
        } elseif ($role === 'renting_party') {
            $rental = RentalModel::findForOwner($id, $userId);
        }
        if ($rental === null) {
            return null;
        }
        $people = ['customer' => (int) $rental['customer_id'], 'renting_party' => (int) $rental['owner_id']];

        // The delivery person, unless two different people made the trips: then
        // the reference alone does not say which one is meant.
        $drivers = [];
        foreach (['delivery_id', 'return_id'] as $column) {
            $trip = $rental[$column] === null ? null : DeliveryModel::find((int) $rental[$column]);
            if ($trip !== null && $trip['delivery_personnel_id'] !== null) {
                $drivers[(int) $trip['delivery_personnel_id']] = true;
            }
        }
        if (count($drivers) === 1) {
            $people['delivery_personnel'] = (int) array_key_first($drivers);
        }
        return [
            'related_ref'     => $rental['rental_ref'],
            'rental_id'       => $id,
            'against_user_id' => $people[$againstRole] ?? null,
        ] + $none;
    }

    /** @param array<string,mixed> $none @return array<string,mixed>|null */
    private static function matchDelivery(int $userId, string $role, string $againstRole, int $id, array $none): ?array
    {
        $trip = DeliveryModel::find($id);
        if ($trip === null) {
            return null;
        }
        $people = [
            'customer'           => (int) $trip['customer_id'],
            'renting_party'      => (int) $trip['owner_id'],
            'delivery_personnel' => $trip['delivery_personnel_id'] === null ? null : (int) $trip['delivery_personnel_id'],
        ];
        if (($people[$role] ?? null) !== $userId) {
            return null;
        }
        return [
            'related_ref'     => $trip['delivery_ref'],
            'rental_id'       => (int) $trip['rental_id'],
            'delivery_id'     => $id,
            'against_user_id' => $people[$againstRole] ?? null,
        ] + $none;
    }

    /** @param array<string,mixed> $none @return array<string,mixed>|null */
    private static function matchJob(int $userId, string $role, string $againstRole, int $id, array $none): ?array
    {
        $job = null;
        if ($role === 'customer') {
            $job = JobModel::findForCustomer($id, $userId);
        } elseif ($role === 'freelance_worker') {
            $job = JobModel::findForWorker($id, $userId);
        }
        if ($job === null) {
            return null;
        }
        $people = [
            'customer'         => (int) $job['customer_id'],
            'freelance_worker' => $job['hired_worker_id'] === null ? null : (int) $job['hired_worker_id'],
        ];
        return [
            'related_ref'     => 'JOB-' . $id,
            'job_id'          => $id,
            'against_user_id' => $people[$againstRole] ?? null,
        ] + $none;
    }

    // ------------------------------------------------------------- helpers

    /** @return array{0:string,1:string} what the complainant is told: a title, and the end of the sentence */
    private static function news(string $from, string $to): array
    {
        switch ($to) {
            case 'escalated':
                return ['Complaint escalated', 'was passed on for a senior decision.'];
            case 'resolved':
                return ['Complaint resolved', 'is resolved.'];
            case 'dismissed':
                return ['Complaint dismissed', 'was closed without action.'];
        }
        return in_array($from, self::CLOSED, true)
            ? ['Complaint reopened', 'is open again. An admin is looking into it.']
            : ['Complaint under review', 'is being looked into by an admin.'];
    }

    /** @param array<string,mixed> $row */
    private static function tellOtherAdmins(array $row, int $adminId, string $note): void
    {
        foreach (UserModel::activeAdminIds() as $otherId) {
            if ($otherId === $adminId) {
                continue;
            }
            NotificationService::notify(
                $otherId,
                'complaint',
                'Complaint escalated',
                $row['complaint_ref'] . ' ("' . $row['subject'] . '") needs a senior decision. ' . $note,
                self::adminLink((int) $row['complaint_id'])
            );
        }
    }

    private static function adminLink(int $complaintId): string
    {
        return '../Complaints & Users/index.html?complaint=' . $complaintId;
    }

    /** @return mixed what $work returns */
    private static function inTransaction(callable $work)
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            $result = $work();
            $db->commit();
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
