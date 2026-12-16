<?php
/** Read-only dashboard aggregates. No inferred rental, finance or maintenance contracts. */
declare(strict_types=1);
require_once __DIR__.'/../config/db_config.php';
require_once __DIR__.'/AreaManagerModel.php';
require_once __DIR__.'/CredentialDocModel.php';

final class AnalyticsModel
{
    public const TIMEZONE = 'Asia/Colombo';
    public const MAX_DAYS = 92;
    public const ROLES = ['admin','area_manager','customer','renting_party','freelance_worker','delivery_personnel','maintenance_tech'];

    /** Inclusive dates; bounded daily series. Filters affect trends, never snapshot totals. */
    public static function dateRange(array $input, string $today): array
    {
        if (array_diff(array_keys($input), ['from','to'])) throw new DomainException('Unsupported dashboard filter.',422);
        $zone = new DateTimeZone(self::TIMEZONE);
        $end = new DateTimeImmutable($today,$zone);
        $from = $input['from'] ?? $end->modify('-29 days')->format('Y-m-d');
        $to = $input['to'] ?? $today;
        foreach ([$from,$to] as $value) {
            if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}\z/D',$value)) throw new DomainException('Use dates in YYYY-MM-DD format.',422);
            $date = DateTimeImmutable::createFromFormat('!Y-m-d',$value,$zone);
            if (!$date || $date->format('Y-m-d') !== $value || $value < '1000-01-01' || $value > '9998-12-31') throw new DomainException('Use valid calendar dates.',422);
        }
        $start = new DateTimeImmutable($from,$zone); $end = new DateTimeImmutable($to,$zone);
        if ($start > $end || (int)$start->diff($end)->days >= self::MAX_DAYS) throw new DomainException('Choose an ordered date range of at most 92 days.',422);
        return ['from'=>$from,'to'=>$to,'exclusive_end'=>$end->modify('+1 day')->format('Y-m-d'),'timezone'=>self::TIMEZONE];
    }

    private static function unavailable(string $reason): array
    {
        return ['available'=>false,'value'=>null,'reason'=>$reason];
    }

    /** One consistent snapshot, including current authorization. Never commits a caller transaction. */
    private static function snapshot(int $actorId, string $role, callable $read): array
    {
        $db = getDbConnection(); $owns = !$db->inTransaction();
        if ($owns) { $db->exec('SET TRANSACTION ISOLATION LEVEL REPEATABLE READ, READ ONLY'); $db->beginTransaction(); }
        try {
            $actor = $db->prepare('SELECT role,account_status FROM users WHERE user_id=?');
            $actor->execute([$actorId]); $user = $actor->fetch();
            if (!$user || $user['role'] !== $role || $user['account_status'] !== 'active') throw new DomainException('An active authorized account is required.',403);
            $now = (string)$db->query('SELECT NOW()')->fetchColumn();
            $data = $read($db,$now);
            if ($owns) $db->commit();
            return $data + ['generated_at'=>$now,'timezone'=>self::TIMEZONE];
        } catch (Throwable $e) { if ($owns && $db->inTransaction()) $db->rollBack(); throw $e; }
    }

    public static function admin(int $actorId, array $filters=[]): array
    {
        return self::snapshot($actorId,'admin',static function(PDO $db,string $now) use($filters): array {
            $range = self::dateRange($filters,substr($now,0,10));
            $roles = array_fill_keys(self::ROLES,0);
            foreach ($db->query('SELECT role,COUNT(*) AS total FROM users GROUP BY role')->fetchAll() as $row) $roles[$row['role']] = (int)$row['total'];
            $complaints = [];
            foreach ($db->query('SELECT status,COUNT(*) AS total FROM complaints GROUP BY status')->fetchAll() as $row) $complaints[$row['status']] = (int)$row['total'];
            $documents = CredentialDocModel::summary();
            $trends = [];
            // Fixed source identifiers only; request values are bound and ranges remain index-friendly.
            foreach (['registrations'=>['users','created_at'],'complaints'=>['complaints','created_at'],'documents'=>['credential_docs','submitted_at']] as $key=>[$table,$field]) {
                $stmt = $db->prepare("SELECT DATE($field) AS day,COUNT(*) AS total FROM $table WHERE $field>=? AND $field<? GROUP BY DATE($field) ORDER BY day");
                $stmt->execute([$range['from'].' 00:00:00',$range['exclusive_end'].' 00:00:00']);
                $stored = []; foreach ($stmt->fetchAll() as $row) $stored[$row['day']] = (int)$row['total'];
                $series = [];
                for ($day = new DateTimeImmutable($range['from'],new DateTimeZone(self::TIMEZONE)); $day->format('Y-m-d') <= $range['to']; $day=$day->modify('+1 day')) {
                    $date=$day->format('Y-m-d'); $series[]=['date'=>$date,'count'=>$stored[$date]??0];
                }
                $trends[$key]=$series;
            }
            return ['total_users'=>array_sum($roles),'users_by_role'=>$roles,
                'open_complaints'=>$complaints['open']??0,
                'unresolved_complaints'=>($complaints['open']??0)+($complaints['under_review']??0)+($complaints['escalated']??0),
                'documents'=>$documents,'range'=>$range,'trends'=>$trends,
                // Legacy keys retained for existing dashboard consumers.
                'active_rentals'=>null,'rental_activity'=>null,
                'rentals'=>self::unavailable('Approved rental analytics data is not available.'),
                'revenue'=>self::unavailable('Awaiting approved finance ledger data from Peiris.'),
                'commission'=>self::unavailable('Awaiting approved commission records from Peiris.'),
                'verification_accounts'=>self::unavailable('An account-level document aggregation policy has not been approved.')];
        });
    }

    public static function area(int $actorId, array $filters=[]): array
    {
        if ($filters) throw new DomainException('Area dashboard does not accept area or date overrides.',422);
        return self::snapshot($actorId,'area_manager',static function(PDO $db,string $now) use($actorId): array {
            $area=AreaManagerModel::operationalArea($actorId);
            $today=substr($now,0,10); $tomorrow=(new DateTimeImmutable($today,new DateTimeZone(self::TIMEZONE)))->modify('+1 day')->format('Y-m-d');
            $stmt=$db->prepare("SELECT status,COUNT(*) AS total FROM deliveries WHERE area_id=? GROUP BY status");
            $stmt->execute([$area['area_id']]); $states=array_fill_keys(['pending','assigned','in_transit','delivered','cancelled'],0);
            foreach($stmt->fetchAll() as $row) $states[$row['status']]=(int)$row['total'];
            $stmt=$db->prepare('SELECT COUNT(*) FROM deliveries WHERE area_id=? AND scheduled_at>=? AND scheduled_at<?');
            $stmt->execute([$area['area_id'],$today.' 00:00:00',$tomorrow.' 00:00:00']); $scheduled=(int)$stmt->fetchColumn();
            // Free means no outstanding hold at all (including future/unknown windows), not availability for a requested future job.
            $stmt=$db->prepare("SELECT COUNT(*) AS active_drivers,COALESCE(SUM(dp.availability_status='available' AND dp.license_expiry>=?
                AND NOT EXISTS(SELECT 1 FROM deliveries d WHERE d.delivery_personnel_id=dp.user_id AND d.status IN ('pending','assigned','in_transit'))),0) AS free_drivers
                FROM delivery_personnel dp JOIN users u ON u.user_id=dp.user_id AND u.role='delivery_personnel' AND u.account_status='active' WHERE dp.area_id=?");
            $stmt->execute([$today,$area['area_id']]); $drivers=array_map('intval',$stmt->fetch());
            $stmt=$db->prepare("SELECT COUNT(*) AS total,COALESCE(SUM(v.retired_at IS NULL AND v.status='available'
                AND NOT EXISTS(SELECT 1 FROM deliveries d WHERE d.vehicle_id=v.vehicle_id AND d.status IN ('pending','assigned','in_transit'))),0) AS free
                FROM vehicles v JOIN area_managers owner ON owner.user_id=v.managed_by WHERE owner.area_id=?");
            $stmt->execute([$area['area_id']]); $vehicles=array_map('intval',$stmt->fetch());
            return ['area'=>$area,'today'=>$today,'deliveries_today'=>$scheduled,'delivery_statuses'=>$states,
                'active_deliveries'=>$states['assigned']+$states['in_transit'],
                'drivers'=>$drivers,'vehicles'=>$vehicles,
                'delayed_deliveries'=>self::unavailable('Completion deadline and alert-owner mappings await approval; the 30-minute grace policy is unchanged.'),
                'technician_availability'=>self::unavailable('Authoritative technician scheduling and availability rules are pending.'),
                'maintenance_queue'=>self::unavailable('Authoritative maintenance queue ownership and workflow are pending.')];
        });
    }
}
