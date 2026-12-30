<?php
declare(strict_types=1);
require_once __DIR__.'/AreaManagerModel.php';
require_once __DIR__.'/../services/NotificationService.php';
require_once __DIR__.'/../services/Mailer.php';

final class OperationsModel
{
    private static function query(string $sql, array $args = []): PDOStatement
    {
        $stmt = getDbConnection()->prepare($sql);
        $stmt->execute($args);
        return $stmt;
    }

    public static function complaints(int $manager): array
    {
        $area = AreaManagerModel::operationalArea($manager)['area_id'];
        return self::query('SELECT complaint_id,category,subject,status,created_at FROM complaints
            WHERE review_area_id=? ORDER BY complaint_id DESC', [$area])->fetchAll();
    }

    public static function routing(int $id): array
    {
        $row = self::query('SELECT review_area_id FROM complaints WHERE complaint_id=?',[$id])->fetch();
        if (!$row) throw new DomainException('Complaint unavailable.',404);
        return $row;
    }

    public static function routeComplaint(int $id, int $previous, int $area): array
    {
        if ($previous === $area) throw new DomainException('Select a different area.',422);
        $stmt = self::query('UPDATE complaints SET review_area_id=NULLIF(?,0)
            WHERE complaint_id=? AND COALESCE(review_area_id,0)=?
            AND (?=0 OR EXISTS (SELECT 1 FROM areas WHERE area_id=? AND is_active=1))',
            [$area,$id,$previous,$area,$area]);
        if (!$stmt->rowCount()) throw new DomainException('Routing changed or area unavailable.',409);
        return ['review_area_id'=>$area ?: null];
    }

    public static function coverage(): array
    {
        return self::query('SELECT district, area_id FROM area_districts ORDER BY district')->fetchAll();
    }

    public static function mapDistrict(int $area, string $district, bool $remove): array
    {
        $district = trim($district);
        if (!preg_match("/^[\\p{L} .'-]{2,50}$/uD", $district)) throw new DomainException('Invalid district.',422);
        if ($remove) {
            self::query('DELETE FROM area_districts WHERE district=? AND area_id=?', [$district,$area]);
        } else {
            // Keep legacy spellings removable, but only create routable mappings.
            if (!in_array($district, AreaManagerModel::DISTRICTS, true)) {
                throw new DomainException('Choose a listed district.', 422);
            }
            $stmt = self::query('INSERT INTO area_districts (district,area_id)
                SELECT ?,area_id FROM areas WHERE area_id=? AND is_active=1', [$district,$area]);
            if (!$stmt->rowCount()) throw new DomainException('Choose an active area.',409);
        }
        return self::coverage();
    }

    private const MAINTENANCE = " FROM maintenance_requests m
        JOIN equipment e ON e.equipment_id=m.equipment_id AND e.owner_id=m.requested_by
        JOIN equipment_types t ON t.type_id=e.type_id
        JOIN area_districts a ON a.district=e.district
        WHERE a.area_id=? AND m.status IN ('pending','assigned')";

    private const TECHS = "SELECT u.user_id,u.full_name,c.category_id,u.email FROM maintenance_techs mt
        JOIN users u ON u.user_id=mt.user_id
        JOIN maintenance_tech_categories c ON c.user_id=mt.user_id
        WHERE mt.area_id=? AND u.account_status='active' AND u.role='maintenance_tech'
        AND mt.availability_status='available'";

    public static function maintenance(int $manager): array
    {
        $area = AreaManagerModel::operationalArea($manager)['area_id'];
        $items = self::query('SELECT m.request_id,m.title,m.status,m.preferred_date,m.assigned_to,
            m.assignment_version,t.category_id,e.title AS equipment'.self::MAINTENANCE.' ORDER BY m.request_id DESC', [$area])->fetchAll();
        $techs = self::query(self::TECHS.' ORDER BY u.full_name', [$area])->fetchAll();
        foreach ($techs as &$tech) unset($tech['email']);
        return compact('items','techs');
    }

    public static function assign(int $manager, int $id, int $tech, int $version): array
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            $area = AreaManagerModel::operationalArea($manager,true)['area_id'];
            $row = self::query('SELECT m.assigned_to,m.assignment_version,t.category_id'.self::MAINTENANCE.
                ' AND m.request_id=? FOR UPDATE', [$area,$id])->fetch();
            if (!$row) throw new DomainException('Request unavailable.',404);
            if ((int)$row['assignment_version'] !== $version || (int)$row['assigned_to'] === $tech)
                throw new DomainException('Refresh and choose a different technician.',409);
            $recipient = self::query(self::TECHS.' AND mt.user_id=? AND c.category_id=? FOR UPDATE',
                [$area,$tech,$row['category_id']])->fetch();
            if (!$recipient) throw new DomainException('Technician is no longer eligible.',409);
            self::query("UPDATE maintenance_requests SET assigned_by=?,assigned_to=?,assigned_at=NOW(),
                status='assigned',assignment_version=assignment_version+1 WHERE request_id=?", [$manager,$tech,$id]);
            if ($row['assigned_to']) NotificationService::notify((int)$row['assigned_to'],'maintenance',
                'Assignment removed',"Maintenance request #$id was reassigned.");
            NotificationService::notify($tech,'maintenance','Maintenance assigned',"You were assigned request #$id.");
            $db->commit();
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
        // A transport failure must never cause a client to repeat a committed assignment.
        try {
            $accepted = Mailer::send($recipient['email'],'Maintenance assignment',"<p>Check Equipify for maintenance request #$id.</p>");
        } catch (Throwable $e) {
            $accepted = false;
        }
        return ['assigned'=>true,'mail_accepted'=>$accepted];
    }

    private const RETURNS = " FROM rentals r JOIN equipment e ON e.equipment_id=r.equipment_id
        JOIN area_districts a ON a.district=r.delivery_district
        WHERE a.area_id=? AND r.return_logistics='platform_return' AND r.status IN ('active','overdue')
        AND TRIM(r.delivery_address)<>'' AND TRIM(e.address)<>''
        AND NOT EXISTS (SELECT 1 FROM deliveries d WHERE d.return_rental_id=r.rental_id)";

    public static function returns(int $manager): array
    {
        $area = AreaManagerModel::operationalArea($manager)['area_id'];
        return self::query('SELECT r.rental_id,e.title,r.delivery_district,r.end_date'.self::RETURNS.
            ' ORDER BY r.end_date,r.rental_id', [$area])->fetchAll();
    }

    public static function dispatch(int $manager, int $id): array
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            $area = AreaManagerModel::operationalArea($manager,true)['area_id'];
            $row = self::query('SELECT r.delivery_address,e.address'.self::RETURNS.
                ' AND r.rental_id=? FOR UPDATE', [$area,$id])->fetch();
            if (!$row) throw new DomainException('Return unavailable or already dispatched.',409);
            self::query('INSERT INTO deliveries(area_id,assigned_by,return_rental_id,related_reference,pickup_address,delivery_address)
                VALUES (?,?,?,?,?,?)', [$area,$manager,$id,"Return #$id",$row['delivery_address'],$row['address']]);
            $delivery = (int)$db->lastInsertId();
            self::query("INSERT INTO delivery_actions(delivery_id,actor_user_id,new_status,description)
                VALUES (?,?,'pending','Platform return created')", [$delivery,$manager]);
            $db->commit();
            return ['delivery_id'=>$delivery];
        } catch (Throwable $e) {
            if ($db->inTransaction()) $db->rollBack();
            throw $e;
        }
    }
}
