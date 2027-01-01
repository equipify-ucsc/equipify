<?php
/**
 * SQL for the `complaints` and `complaint_actions` tables. Only place that
 * reads/writes them.
 *
 * The complainant's own queries (…ForComplainant) always filter on who filed the
 * complaint, so a guessed complaint_id never reaches somebody else's. The rest is
 * for admins, who may see every complaint. Changes go through ComplaintService,
 * which writes the history row and the notifications with them.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class ComplaintModel
{
    /** In the order of the column, which is also the order they sort in. */
    public const STATUSES   = ['submitted', 'under_review', 'escalated', 'resolved', 'dismissed'];
    public const PRIORITIES = ['low', 'medium', 'high'];
    public const SEVERITIES = ['low', 'medium', 'high', 'critical'];

    /** Sortable columns of the admin list, keyed by the ?sort= value. */
    private const ADMIN_SORTS = ['role' => 'u.role', 'status' => 'c.status'];

    /** A complaint with who filed it, the account it was matched to, and the work it is about. */
    private const SELECT =
        'SELECT c.*, u.role AS complainant_role, u.email AS complainant_email,
                COALESCE(rp.business_name, cu.company_name, u.full_name) AS complainant_name,
                COALESCE(trp.business_name, tcu.company_name, t.full_name) AS target_name,
                t.email AS target_email, t.role AS target_role, t.account_status AS target_status,
                h.full_name AS handler_name,
                r.rental_ref, r.status AS rental_status, e.title AS rental_title,
                d.delivery_ref, d.status AS delivery_status,
                j.title AS job_title, j.status AS job_status';

    private const FROM =
        ' FROM complaints c
          JOIN users u             ON u.user_id = c.complainant_id
     LEFT JOIN renting_parties rp  ON rp.user_id = c.complainant_id
     LEFT JOIN customers cu        ON cu.user_id = c.complainant_id
     LEFT JOIN users t             ON t.user_id = c.against_user_id
     LEFT JOIN renting_parties trp ON trp.user_id = c.against_user_id
     LEFT JOIN customers tcu       ON tcu.user_id = c.against_user_id
     LEFT JOIN users h             ON h.user_id = c.handled_by
     LEFT JOIN rentals r           ON r.rental_id = c.rental_id
     LEFT JOIN equipment e         ON e.equipment_id = r.equipment_id
     LEFT JOIN deliveries d        ON d.delivery_id = c.delivery_id
     LEFT JOIN jobs j              ON j.job_id = c.job_id';

    // --------------------------------------------------------------- writes

    /**
     * Adds a complaint with its reference. Needs a transaction: the reference is
     * built from the new id.
     *
     * @param array{against_role:string,against_name:string,against_user_id:?int,category:string,
     *              related_ref:?string,rental_id:?int,job_id:?int,delivery_id:?int,
     *              subject:string,details:string,evidence_url:?string} $c
     * @return int the new complaint_id
     */
    public static function insert(int $complainantId, array $c): int
    {
        $db = getDbConnection();
        $db->prepare(
            'INSERT INTO complaints (complainant_id, against_role, against_name, against_user_id, category,
                                     related_ref, rental_id, job_id, delivery_id, subject, details, evidence_url)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $complainantId, $c['against_role'], $c['against_name'], $c['against_user_id'], $c['category'],
            $c['related_ref'], $c['rental_id'], $c['job_id'], $c['delivery_id'],
            $c['subject'], $c['details'], $c['evidence_url'],
        ]);
        $complaintId = (int) $db->lastInsertId();
        $db->prepare("UPDATE complaints SET complaint_ref = CONCAT('CP-', LPAD(complaint_id, 6, '0')) WHERE complaint_id = ?")
            ->execute([$complaintId]);
        return $complaintId;
    }

    /**
     * Moves a locked complaint to another status. Only a closed one has an outcome
     * and a closing time, so opening it again clears both.
     *
     * @param string|null $resolution the outcome, for resolved and dismissed
     */
    public static function setStatus(int $complaintId, string $status, int $adminId, ?string $resolution): void
    {
        getDbConnection()->prepare(
            'UPDATE complaints
                SET status = ?, handled_by = ?, resolution = ?, closed_at = IF(? = 1, CURRENT_TIMESTAMP, NULL)
              WHERE complaint_id = ?'
        )->execute([$status, $adminId, $resolution, $resolution === null ? 0 : 1, $complaintId]);
    }

    public static function setAssessment(int $complaintId, string $priority, ?string $severity): void
    {
        getDbConnection()->prepare('UPDATE complaints SET priority = ?, severity = ? WHERE complaint_id = ?')
            ->execute([$priority, $severity, $complaintId]);
    }

    /** One line of its history. $from and $to only for a change of status. */
    public static function logAction(
        int $complaintId,
        int $actorId,
        string $type,
        ?string $from,
        ?string $to,
        ?string $note
    ): void {
        getDbConnection()->prepare(
            'INSERT INTO complaint_actions (complaint_id, actor_id, action_type, from_status, to_status, note)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$complaintId, $actorId, $type, $from, $to, $note]);
    }

    /** Holds the complaint until the transaction ends. Read it again after this. */
    public static function lock(int $complaintId): void
    {
        getDbConnection()->prepare('SELECT complaint_id FROM complaints WHERE complaint_id = ? FOR UPDATE')
            ->execute([$complaintId]);
    }

    // --------------------------------------------------------------- reads

    /** @return array<string,mixed>|null */
    public static function find(int $complaintId): ?array
    {
        $stmt = getDbConnection()->prepare(self::SELECT . self::FROM . ' WHERE c.complaint_id = ?');
        $stmt->execute([$complaintId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** find(), but only one this user filed. @return array<string,mixed>|null */
    public static function findForComplainant(int $complaintId, int $userId): ?array
    {
        $row = self::find($complaintId);
        return $row !== null && (int) $row['complainant_id'] === $userId ? $row : null;
    }

    /** @return array<int,array<string,mixed>> what happened to it, oldest first */
    public static function actions(int $complaintId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT a.action_type, a.from_status, a.to_status, a.note, a.created_at, u.full_name AS actor_name
               FROM complaint_actions a
               JOIN users u ON u.user_id = a.actor_id
              WHERE a.complaint_id = ?
              ORDER BY a.created_at, a.action_id'
        );
        $stmt->execute([$complaintId]);
        return $stmt->fetchAll();
    }

    /**
     * @param array{q:string,status:string,category:string} $filters '' = any
     * @return array<int,array<string,mixed>> newest first
     */
    public static function pageForComplainant(int $userId, array $filters, int $limit, int $offset): array
    {
        return self::page(['complainant_id' => $userId] + $filters, '', '', $limit, $offset);
    }

    /** @param array{q:string,status:string,category:string} $filters */
    public static function countForComplainant(int $userId, array $filters): int
    {
        return self::count(['complainant_id' => $userId] + $filters);
    }

    /**
     * @param array{q:string,role:string,status:string,category:string,priority:string,severity:string} $filters '' = any
     * @param string $sort a key of ADMIN_SORTS, or '' for newest first
     * @return array<int,array<string,mixed>>
     */
    public static function pageForAdmin(array $filters, string $sort, string $dir, int $limit, int $offset): array
    {
        return self::page($filters, $sort, $dir, $limit, $offset);
    }

    /** @param array<string,string> $filters as for pageForAdmin() */
    public static function countForAdmin(array $filters): int
    {
        return self::count($filters);
    }

    /** @param array<string,mixed> $filters @return array<int,array<string,mixed>> */
    private static function page(array $filters, string $sort, string $dir, int $limit, int $offset): array
    {
        [$where, $bind] = self::conditions($filters);
        $order = isset(self::ADMIN_SORTS[$sort])
            ? self::ADMIN_SORTS[$sort] . ($dir === 'desc' ? ' DESC' : ' ASC') . ', '
            : '';
        $stmt = getDbConnection()->prepare(
            self::SELECT . self::FROM . $where . ' ORDER BY ' . $order . 'c.created_at DESC, c.complaint_id DESC
             LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute($bind);
        return $stmt->fetchAll();
    }

    /** @param array<string,mixed> $filters */
    private static function count(array $filters): int
    {
        [$where, $bind] = self::conditions($filters);
        $stmt = getDbConnection()->prepare('SELECT COUNT(*)' . self::FROM . $where);
        $stmt->execute($bind);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Shared WHERE clause, so a page and its count never drift.
     *
     * @param array<string,mixed> $filters
     * @return array{0:string,1:array<int,mixed>}
     */
    private static function conditions(array $filters): array
    {
        $columns = [
            'complainant_id' => 'c.complainant_id',
            'role'           => 'u.role',
            'status'         => 'c.status',
            'category'       => 'c.category',
            'priority'       => 'c.priority',
            'severity'       => 'c.severity',
        ];
        $where = [];
        $bind  = [];
        foreach ($columns as $key => $column) {
            if (($filters[$key] ?? '') !== '') {
                $where[] = $column . ' = ?';
                $bind[]  = $filters[$key];
            }
        }
        if (($filters['q'] ?? '') !== '') {
            $where[] = "CONCAT_WS(' ', c.complaint_ref, c.subject, c.details, c.against_name, c.related_ref,
                                       rp.business_name, cu.company_name, u.full_name) LIKE ?";
            $bind[]  = '%' . $filters['q'] . '%';
        }
        return [$where === [] ? '' : ' WHERE ' . implode(' AND ', $where), $bind];
    }
}
