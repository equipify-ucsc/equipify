<?php
/**
 * SQL for the `delivery_personnel` subtype table (1:0..1 on users.user_id).
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/AreaManagerModel.php';

final class DeliveryPersonnelModel
{
    /** Approved manager-only policy: no busy override and no outstanding reservations. */
    public static function updateAvailability(int $managerId,int $userId,string $next,string $expected): array
    {
        if(!in_array($next,['available','unavailable'],true) || !in_array($expected,['available','unavailable'],true))throw new DomainException('Choose available or unavailable.',422);
        $db=getDbConnection();$owns=!$db->inTransaction();if($owns)$db->beginTransaction();else $db->exec('SAVEPOINT staff_availability');
        try{
            $area=AreaManagerModel::operationalArea($managerId,true);
            $u=$db->prepare('SELECT role,account_status FROM users WHERE user_id=? FOR UPDATE');$u->execute([$userId]);$user=$u->fetch();
            $s=$db->prepare('SELECT availability_status FROM delivery_personnel WHERE user_id=? AND area_id=? FOR UPDATE');$s->execute([$userId,$area['area_id']]);$current=$s->fetchColumn();
            if(!$user || $user['role']!=='delivery_personnel' || $current===false)throw new DomainException('Delivery personnel not found.',404);
            if($user['account_status']!=='active')throw new DomainException('Availability cannot be changed for an inactive account.',409);
            if($current==='busy')throw new DomainException('Busy status cannot be overridden.',409);
            if($current!==$expected)throw new DomainException('Availability changed. Refresh before saving.',409);
            $holds=$db->prepare("SELECT delivery_id FROM deliveries WHERE delivery_personnel_id=? AND status IN ('pending','assigned','in_transit') LIMIT 1 FOR UPDATE");$holds->execute([$userId]);
            if($holds->fetchColumn()!==false)throw new DomainException('This driver has an outstanding delivery reservation or trip. Availability cannot be changed.',409);
            if($current!==$next){$s=$db->prepare('UPDATE delivery_personnel SET availability_status=? WHERE user_id=?');$s->execute([$next,$userId]);}
            $result=['user_id'=>$userId,'availability_status'=>$next,'changed'=>$current!==$next];
            if($owns)$db->commit();else $db->exec('RELEASE SAVEPOINT staff_availability');return $result;
        }catch(Throwable $e){if($db->inTransaction()){if($owns)$db->rollBack();else{$db->exec('ROLLBACK TO SAVEPOINT staff_availability');$db->exec('RELEASE SAVEPOINT staff_availability');}}throw $e;}
    }

    /**
     * Inserts the subtype row. Does not manage a transaction: the caller (a
     * service) wraps this with the `users` insert.
     *
     * @param array{driving_license_no:string,license_class:string,license_expiry:string} $d
     */
    public static function insert(int $userId, int $registeredBy, array $d): void
    {
        $stmt = getDbConnection()->prepare(
            'INSERT INTO delivery_personnel
                 (user_id, registered_by, area_id, driving_license_no, license_class, license_expiry)
             SELECT :user_id, am.user_id, a.area_id, :license_no, :license_class, :license_expiry
             FROM area_managers am JOIN areas a ON a.area_id = am.area_id AND a.is_active = 1
             JOIN users actor ON actor.user_id = am.user_id AND actor.account_status = \'active\' AND actor.role = \'area_manager\'
             WHERE am.user_id = :registered_by'
        );
        $stmt->execute([
            ':user_id'        => $userId,
            ':registered_by'  => $registeredBy,
            ':license_no'     => $d['driving_license_no'],
            ':license_class'  => $d['license_class'],
            ':license_expiry' => $d['license_expiry'],
        ]);
        if ($stmt->rowCount() !== 1) throw new DomainException('An active assigned area is required.', 409);
    }

    public static function licenseExists(string $licenseNo): bool
    {
        $stmt = getDbConnection()->prepare(
            'SELECT 1 FROM delivery_personnel WHERE driving_license_no = :no LIMIT 1'
        );
        $stmt->execute([':no' => $licenseNo]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Shared roster for the manager's current active area; unassigned staff
     * are excluded without falling back to registration ownership.
     *
     * @return array<int,array<string,mixed>>
     */
    public static function findForManager(int $userId, int $managerId): ?array
    {
        return self::allForManager($managerId, $userId)[0] ?? null;
    }

    public static function allForManager(int $areaManagerId, ?int $userId = null): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT u.user_id, u.full_name, u.email, u.phone, u.district, a.area_id, a.name AS area_name,
                    dp.driving_license_no, dp.license_class, dp.license_expiry,
                    dp.availability_status, u.account_status, u.created_at,
                    (u.profile_photo_url IS NOT NULL AND u.profile_photo_url <> \'\') AS has_profile_photo
               FROM delivery_personnel dp
               JOIN users u ON u.user_id = dp.user_id
               JOIN areas a ON a.area_id = dp.area_id AND a.is_active = 1
               JOIN area_managers am ON am.area_id = a.area_id
               JOIN users actor ON actor.user_id = am.user_id AND actor.account_status = \'active\'
              WHERE actor.role = \'area_manager\' AND u.role = \'delivery_personnel\'
                AND am.user_id = :manager_id' . ($userId === null ? '' : ' AND dp.user_id = :user_id') . '
              ORDER BY u.created_at DESC, u.user_id DESC'
        );
        $stmt->execute($userId === null ? [':manager_id' => $areaManagerId] : [':manager_id' => $areaManagerId, ':user_id' => $userId]);
        return $stmt->fetchAll();
    }

    /** The subtype row for a profile page (the `users` part comes from UserModel::findAccount). */
    public static function findDetails(int $userId): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT driving_license_no, license_class, license_expiry, availability_status
               FROM delivery_personnel WHERE user_id = :id LIMIT 1'
        );
        $stmt->execute([':id' => $userId]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }
}
