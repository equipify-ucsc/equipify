<?php
/** Newly approved Week 6 rules; field mappings are a separate explicit contract. */
declare(strict_types=1);

final class DeliveryAlertPolicy
{
    public const UNFINISHED = ['pending','assigned','in_transit'];

    public static function graceMinutes(): int
    {
        $value=getenv('EQUIPIFY_DELIVERY_GRACE_MINUTES');
        if($value===false || $value==='')return 30;
        // Bound configuration arithmetic, not a browser-controlled business rule.
        if(!preg_match('/\A(?:0|[1-9][0-9]{0,5})\z/D',$value) || (int)$value>525600) {
            throw new RuntimeException('Invalid delivery grace-period configuration.');
        }
        return (int)$value;
    }

    public static function localDate(?string $value): ?DateTimeImmutable
    {
        if($value===null || $value==='' || $value<'1000-01-01 00:00:00')return null;
        $date=DateTimeImmutable::createFromFormat('!Y-m-d H:i:s',$value,new DateTimeZone('Asia/Colombo'));
        return $date && $date->format('Y-m-d H:i:s')===$value ? $date : null;
    }

    /** Call only with an actual completion deadline, never a pickup timestamp. */
    public static function evaluate(?string $deadline,string $status,DateTimeImmutable $now,?int $grace=null): array
    {
        $grace??=self::graceMinutes();
        if($grace<0 || $grace>525600)throw new InvalidArgumentException('Invalid grace period.');
        $date=self::localDate($deadline);
        if(!$date)return ['completion_deadline'=>null,'late_at'=>null,'is_late'=>false,'deadline_label'=>'Deadline unavailable','grace_minutes'=>$grace];
        $late=$date->modify('+'.$grace.' minutes');
        return ['completion_deadline'=>$date->format('Y-m-d H:i:s'),'late_at'=>$late->format('Y-m-d H:i:s'),
            'is_late'=>in_array($status,self::UNFINISHED,true) && $now>=$late,
            'deadline_label'=>'Scheduled completion deadline','grace_minutes'=>$grace];
    }

    /** Enable only after the deadline and recipient contracts are approved. */
    public static function mappingsApproved(): bool
    {
        return getenv('EQUIPIFY_DELIVERY_DEADLINE_SOURCE')==='scheduled_end_at'
            && getenv('EQUIPIFY_DELIVERY_MANAGER_SOURCE')==='assigned_by';
    }

    public static function forRecord(array $delivery,DateTimeImmutable $now): array
    {
        $deadline=self::mappingsApproved() ? ($delivery['scheduled_end_at']??null) : null;
        // A corrupt/incomplete reservation is not a valid completion schedule.
        $start=self::localDate($delivery['scheduled_at']??null);$end=self::localDate($deadline);
        if(!$start || !$end || $end<=$start)$deadline=null;
        return self::evaluate($deadline,(string)$delivery['status'],$now);
    }

    public static function eventKey(int $deliveryId,string $deadline): string
    {
        $date=self::localDate($deadline);
        if($deliveryId<1 || !$date)throw new InvalidArgumentException('A real delivery and completion deadline are required.');
        // Same deadline occurrence stays deduplicated even if grace configuration changes.
        return 'delivery:'.$deliveryId.':late:'.hash('sha256',$date->format('Y-m-d H:i:s'));
    }
}
