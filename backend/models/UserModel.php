<?php
/**
 * SQL for the `users` table. Only place that reads/writes it.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class UserModel
{
    /** @return array<string,mixed>|null */
    public static function findByEmail(string $email): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT user_id, email, password_hash, role, full_name, account_status
               FROM users WHERE email = :email LIMIT 1'
        );
        $stmt->execute([':email' => $email]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<string,mixed>|null */
    public static function findById(int $userId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT user_id, email, role, full_name, phone, district, account_status
               FROM users WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    public static function emailExists(string $email): bool
    {
        $stmt = getDbConnection()->prepare('SELECT 1 FROM users WHERE email = :email LIMIT 1');
        $stmt->execute([':email' => $email]);
        return $stmt->fetchColumn() !== false;
    }

    public static function phoneExists(string $phone): bool
    {
        $stmt = getDbConnection()->prepare('SELECT 1 FROM users WHERE phone = :phone LIMIT 1');
        $stmt->execute([':phone' => $phone]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Inserts a base account row and returns the new user_id. Does not manage a
     * transaction: the caller (a service) wraps this with the subtype insert.
     *
     * @param array{email:string,password_hash:string,role:string,full_name:string,phone:string,address_line:?string,district:?string,nic_number?:?string} $u
     *        nic_number is optional; roles whose sign-up does not ask for it omit the key.
     */
    public static function insert(array $u): int
    {
        $db = getDbConnection();
        $stmt = $db->prepare(
            'INSERT INTO users (email, password_hash, role, full_name, phone, address_line, district, nic_number)
             VALUES (:email, :password_hash, :role, :full_name, :phone, :address_line, :district, :nic_number)'
        );
        $stmt->execute([
            ':email'         => $u['email'],
            ':password_hash' => $u['password_hash'],
            ':role'          => $u['role'],
            ':full_name'     => $u['full_name'],
            ':phone'         => $u['phone'],
            ':address_line'  => $u['address_line'],
            ':district'      => $u['district'],
            ':nic_number'    => $u['nic_number'] ?? null,
        ]);
        return (int) $db->lastInsertId();
    }

    public static function touchLastLogin(int $userId): void
    {
        $stmt = getDbConnection()->prepare('UPDATE users SET last_login_at = NOW() WHERE user_id = :id');
        $stmt->execute([':id' => $userId]);
    }

    public static function nicExists(string $nic): bool
    {
        $stmt = getDbConnection()->prepare('SELECT 1 FROM users WHERE nic_number = :nic LIMIT 1');
        $stmt->execute([':nic' => $nic]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * The account fields a signed-in user may edit about themselves. Role,
     * email and account_status are not here on purpose: changing those is not
     * a self-service action.
     *
     * @param array{full_name:string,phone:string,nic_number:?string,address_line:?string,district:?string} $u
     */
    public static function updateProfile(int $userId, array $u): void
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE users
                SET full_name    = :full_name,
                    phone        = :phone,
                    nic_number   = :nic_number,
                    address_line = :address_line,
                    district     = :district
              WHERE user_id = :id'
        );
        $stmt->execute([
            ':full_name'    => $u['full_name'],
            ':phone'        => $u['phone'],
            ':nic_number'   => $u['nic_number'],
            ':address_line' => $u['address_line'],
            ':district'     => $u['district'],
            ':id'           => $userId,
        ]);
    }

    /** True when another account already uses this phone number. */
    public static function phoneTakenByOther(string $phone, int $userId): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM users WHERE phone = :phone AND user_id <> :id LIMIT 1'
        );
        $stmt->execute([':phone' => $phone, ':id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    /** True when another account already uses this NIC number. */
    public static function nicTakenByOther(string $nic, int $userId): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM users WHERE nic_number = :nic AND user_id <> :id LIMIT 1'
        );
        $stmt->execute([':nic' => $nic, ':id' => $userId]);
        return $stmt->fetchColumn() !== false;
    }

    public static function updatePasswordHash(int $userId, string $hash): void
    {
        $stmt = getDbConnection()->prepare('UPDATE users SET password_hash = :h WHERE user_id = :id');
        $stmt->execute([':h' => $hash, ':id' => $userId]);
    }
    public const OPERATIONAL_ROLES = ['customer', 'renting_party', 'freelance_worker', 'maintenance_tech', 'delivery_personnel'];

    public static function operationalUsers(): array {
        // Preserve the established array response and operational-role policy.
        // Incoming business/contact presentation adds read-only fields only.
        return getDbConnection()->query("SELECT u.user_id, u.full_name, u.email, u.role, u.account_status,
            u.status_reason, u.status_changed_by, u.status_changed_at, u.created_at, rp.business_name
            FROM users u LEFT JOIN renting_parties rp ON rp.user_id=u.user_id
            WHERE u.role IN ('customer','renting_party','freelance_worker','maintenance_tech','delivery_personnel')
            ORDER BY u.user_id")->fetchAll();
    }

    public static function sanctionHistorySupported(): bool {
        static $cached = null;
        if (PHP_SAPI !== 'cli' && $cached !== null) return $cached;
        $db = getDbConnection();
        $stmt = $db->prepare('SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=?');
        $stmt->execute(['account_sanctions']); $history = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $stmt->execute(['complaint_actions']); $actions = $stmt->fetchAll(PDO::FETCH_COLUMN);
        $triggers = (int)$db->query("SELECT COUNT(*) FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE() AND TRIGGER_NAME IN ('account_sanctions_no_update','account_sanctions_no_delete')")->fetchColumn();
        $types = $db->query("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND ((TABLE_NAME='account_sanctions' AND COLUMN_NAME IN ('previous_status','new_status')) OR (TABLE_NAME='complaint_actions' AND COLUMN_NAME IN ('previous_account_status','new_account_status')))")->fetchAll();
        $compatible = count($types) === 4;
        foreach ($types as $type) $compatible = $compatible && str_contains($type['COLUMN_TYPE'], "'deactivated'");
        return $cached = $compatible && $triggers === 2 && !array_diff(['sanction_id','target_user_id','complaint_id','actor_user_id','action_type','previous_status','new_status','reason','created_at'], $history)
            && !array_diff(['sanction_id','previous_account_status','new_account_status'], $actions);
    }

    public static function sanctionHistory(int $id, ?int $complaintId = null): array {
        if (!self::sanctionHistorySupported()) throw new DomainException('Sanction history migration is pending or incomplete.', 409);
        $stmt = getDbConnection()->prepare('SELECT * FROM account_sanctions WHERE target_user_id=?' . ($complaintId === null ? '' : ' AND complaint_id=?') . ' ORDER BY created_at, sanction_id');
        $stmt->execute($complaintId === null ? [$id] : [$id, $complaintId]);
        return $stmt->fetchAll();
    }

    public static function sanction(int $id, int $actorId, string $status, string $reason, ?int $complaintId = null, ?int $expectedVersion = null): array {
        $db = getDbConnection();
        if (!self::sanctionHistorySupported()) throw new DomainException('Sanction history migration is pending or incomplete.', 409);
        if ($complaintId !== null) {
            require_once __DIR__ . '/ComplaintModel.php';
            if (!ComplaintModel::workflowSupported()) throw new DomainException('Complaint workflow migration is pending or incomplete.', 409);
            if ($expectedVersion === null || $expectedVersion < 0 || $expectedVersion > 4294967295) throw new DomainException('A nonnegative expected_version is required.', 422);
            // Discover the target, then recheck it under the complaint lock after user locks.
            $stmt = $db->prepare('SELECT against_user_id FROM complaints WHERE complaint_id=?');
            $stmt->execute([$complaintId]); $discovered = $stmt->fetch();
            if (!$discovered) throw new DomainException('Complaint not found.', 404);
            if ($discovered['against_user_id'] === null) throw new DomainException('Complaint target is unavailable.', 409);
            $id = (int)$discovered['against_user_id'];
        }
        $owns = !$db->inTransaction();
        if ($owns) $db->beginTransaction(); else $db->exec('SAVEPOINT account_sanction');
        try {
            // Shared order for standalone and linked sanctions: ascending user IDs, then complaint.
            $rows = [];
            $userIds = array_unique([$id, $actorId]); sort($userIds, SORT_NUMERIC);
            $stmt = $db->prepare('SELECT user_id, role, account_status FROM users WHERE user_id=? FOR UPDATE');
            foreach ($userIds as $userId) { $stmt->execute([$userId]); if ($row=$stmt->fetch()) $rows[(int)$row['user_id']]=$row; }
            $actor = $rows[$actorId] ?? null;
            if (!$actor || $actor['role'] !== 'admin' || $actor['account_status'] !== 'active') throw new DomainException('Active Admin required.', 403);
            $target = $rows[$id] ?? null;
            if (!$target) throw new DomainException('User not found.', 404);
            if ($id === $actorId || !in_array($target['role'], self::OPERATIONAL_ROLES, true)) throw new DomainException('This account cannot be sanctioned.', 403);
            if (!in_array($status, ['suspended', 'banned'], true) || trim($reason) === '' || mb_strlen($reason, 'UTF-8') > 255) throw new DomainException('Invalid sanction or reason.', 422);
            $reason = trim($reason);
            $complaint = null;
            if ($complaintId !== null) {
                $stmt = $db->prepare('SELECT * FROM complaints WHERE complaint_id=? FOR UPDATE'); $stmt->execute([$complaintId]); $complaint=$stmt->fetch();
                if (!$complaint) throw new DomainException('Complaint not found.', 404);
                if ((int)$complaint['against_user_id'] !== $id) throw new DomainException('Complaint target changed. Reload details.', 409);
                if ((int)$complaint['complaint_version'] !== $expectedVersion) throw new DomainException('This complaint changed. Reload its details before saving again.', 409);
                if (!in_array($complaint['status'], ['under_review','escalated'], true)) throw new DomainException('Sanctions require an Under Review or Escalated complaint.', 422);
            }
            if ($target['account_status'] === 'banned' && $status === 'suspended') throw new DomainException('A banned account cannot be suspended.', 409);
            if ($target['account_status'] !== $status) {
                $stmt = $db->prepare('UPDATE users SET account_status = ?, status_reason = ?, status_changed_by = ?, status_changed_at = NOW() WHERE user_id = ?');
                $stmt->execute([$status, $reason, $actorId, $id]);
                $stmt = $db->prepare('INSERT INTO account_sanctions(target_user_id,complaint_id,actor_user_id,action_type,previous_status,new_status,reason) VALUES(?,?,?,?,?,?,?)');
                $stmt->execute([$id,$complaintId,$actorId,$status === 'suspended' ? 'suspend' : 'ban',$target['account_status'],$status,$reason]);
                $sanctionId = (int)$db->lastInsertId();
                require_once __DIR__.'/../services/NotificationService.php';
                NotificationService::accountSanction($sanctionId,$id,$status);
                if ($complaint !== null) {
                    $stmt=$db->prepare('UPDATE complaints SET complaint_version=complaint_version+1 WHERE complaint_id=?'); $stmt->execute([$complaintId]);
                    $stmt=$db->prepare('INSERT INTO complaint_actions(complaint_id,actor_user_id,action_type,description,previous_status,new_status,previous_severity,new_severity,previous_priority,new_priority,workflow_reason,sanction_id,previous_account_status,new_account_status) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    $stmt->execute([$complaintId,$actorId,'account_'.$status,'Target account '.$status,$complaint['status'],$complaint['status'],$complaint['severity'],$complaint['severity'],$complaint['priority'],$complaint['priority'],$reason,$sanctionId,$target['account_status'],$status]);
                }
            }
            $stmt = $db->prepare('SELECT user_id, full_name, email, role, account_status, status_reason, status_changed_by, status_changed_at FROM users WHERE user_id = ?');
            $stmt->execute([$id]); $result = $stmt->fetch();
            if ($owns) $db->commit(); else $db->exec('RELEASE SAVEPOINT account_sanction');
            return $result;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                if ($owns) $db->rollBack();
                else { $db->exec('ROLLBACK TO SAVEPOINT account_sanction'); $db->exec('RELEASE SAVEPOINT account_sanction'); }
            }
            throw $e;
        }
    }
    /**
     * Every `users` column a profile page shows about its own account.
     *
     * @return array<string,mixed>|null
     */
    public static function findAccount(int $userId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT user_id, email, role, full_name, phone, nic_number,
                    address_line, district, profile_photo_url, account_status,
                    last_login_at, created_at
               FROM users WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** The stored profile photo path (relative to storage/), or null when there is none. */
    public static function profilePhotoPath(int $userId): ?string
    {
        $stmt = getDbConnection()->prepare('SELECT profile_photo_url FROM users WHERE user_id = :id LIMIT 1');
        $stmt->execute([':id' => $userId]);
        $path = $stmt->fetchColumn();
        return $path === false || $path === null || $path === '' ? null : (string) $path;
    }

    /** Sets (or with null clears) the profile photo path. */
    public static function setProfilePhoto(int $userId, ?string $path): void
    {
        $stmt = getDbConnection()->prepare('UPDATE users SET profile_photo_url = :p WHERE user_id = :id');
        $stmt->execute([':p' => $path, ':id' => $userId]);
    }

}
