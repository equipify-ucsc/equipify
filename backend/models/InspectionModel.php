<?php
/**
 * SQL for the `inspections` and `inspection_media` tables: the condition checks
 * of a rental, before the handover and after the return, with their photos.
 *
 * Nothing here checks who is asking. The controller first finds the rental for
 * the signed-in user, and only then asks for its inspections.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class InspectionModel
{
    public const PRE_HANDOVER = 'pre_handover';
    public const POST_RETURN  = 'post_return';

    /** @return array<string,mixed>|null */
    public static function findByRental(int $rentalId, string $type): ?array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT inspection_id, rental_id, inspection_type, inspected_by, checklist, damage_noted,
                    notes, acknowledged_at, created_at
               FROM inspections WHERE rental_id = ? AND inspection_type = ?'
        );
        $stmt->execute([$rentalId, $type]);
        $row = $stmt->fetch();
        return $row === false ? null : $row;
    }

    /** @return array<int,array<string,mixed>> in the order they were added */
    public static function photos(int $inspectionId): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT media_id, file_path, caption
               FROM inspection_media WHERE inspection_id = ? ORDER BY sort_order, media_id'
        );
        $stmt->execute([$inspectionId]);
        return $stmt->fetchAll();
    }

    /** Where a photo of this rental's inspection is stored, or null when it is not one of them. */
    public static function photoPath(int $mediaId, int $rentalId, string $type): ?string
    {
        $stmt = getDbConnection()->prepare(
            'SELECT m.file_path
               FROM inspection_media m
               JOIN inspections i ON i.inspection_id = m.inspection_id
              WHERE m.media_id = ? AND i.rental_id = ? AND i.inspection_type = ?'
        );
        $stmt->execute([$mediaId, $rentalId, $type]);
        $path = $stmt->fetchColumn();
        return $path === false ? null : (string) $path;
    }

    /**
     * @param array<int,array{item:string,ok:bool,note:string}> $checklist
     * @return int the new inspection_id
     */
    public static function insert(
        int $rentalId,
        string $type,
        int $inspectedBy,
        array $checklist,
        bool $damageNoted,
        ?string $notes
    ): int {
        $db = getDbConnection();
        $db->prepare(
            'INSERT INTO inspections (rental_id, inspection_type, inspected_by, checklist, damage_noted, notes)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([
            $rentalId,
            $type,
            $inspectedBy,
            json_encode($checklist, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            $damageNoted ? 1 : 0,
            $notes,
        ]);
        return (int) $db->lastInsertId();
    }

    /** @param string $path what Upload::store() returned */
    public static function insertPhoto(int $inspectionId, string $path, ?string $caption, int $sortOrder): void
    {
        getDbConnection()->prepare(
            'INSERT INTO inspection_media (inspection_id, file_path, caption, sort_order) VALUES (?, ?, ?, ?)'
        )->execute([$inspectionId, $path, $caption, $sortOrder]);
    }

    /** @return bool false when the customer had already confirmed it */
    public static function acknowledge(int $inspectionId): bool
    {
        $stmt = getDbConnection()->prepare(
            'UPDATE inspections SET acknowledged_at = CURRENT_TIMESTAMP
              WHERE inspection_id = ? AND acknowledged_at IS NULL'
        );
        $stmt->execute([$inspectionId]);
        return $stmt->rowCount() === 1;
    }
}
