<?php
/**
 * SQL for the `reviews` table (schema/055). A review is written once and never
 * changed. Who may write one is decided by ReviewService.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';

final class ReviewModel
{
    /** context => the column that holds the item it is about. */
    private const ITEM_COLUMNS = ['rental' => 'rental_id', 'job' => 'job_id', 'delivery' => 'delivery_id'];

    /**
     * @param string $context rental, job or delivery
     * @return int the new review_id
     * @throws PDOException SQLSTATE 23000 when this reviewer has already rated it
     */
    public static function insert(
        int $reviewerId,
        int $revieweeId,
        string $context,
        int $itemId,
        int $rating,
        ?string $comment
    ): int {
        $db = getDbConnection();
        $db->prepare(
            'INSERT INTO reviews (reviewer_id, reviewee_id, context, ' . self::ITEM_COLUMNS[$context] . ', rating, comment)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$reviewerId, $revieweeId, $context, $itemId, $rating, $comment]);
        return (int) $db->lastInsertId();
    }

    /** @return array{average:string,count:int} of every rating this user has for this kind of work */
    public static function summary(int $revieweeId, string $context): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT COALESCE(ROUND(AVG(rating), 2), 0) AS average, COUNT(*) AS n
               FROM reviews WHERE reviewee_id = ? AND context = ?'
        );
        $stmt->execute([$revieweeId, $context]);
        $row = (array) $stmt->fetch();
        return ['average' => (string) $row['average'], 'count' => (int) $row['n']];
    }

    /**
     * The reviews a user has received, newest first, with who wrote each and what
     * it was about.
     *
     * @param string $context '' = every kind of work
     * @return array<int,array<string,mixed>>
     */
    public static function pageFor(int $revieweeId, string $context, int $limit, int $offset): array
    {
        $stmt = getDbConnection()->prepare(
            'SELECT v.review_id, v.context, v.rating, v.comment, v.created_at, u.role AS reviewer_role,
                    COALESCE(rp.business_name, cu.company_name, u.full_name) AS reviewer_name,
                    COALESCE(e.title, j.title) AS about
               FROM reviews v
               JOIN users u                 ON u.user_id = v.reviewer_id
               LEFT JOIN renting_parties rp ON rp.user_id = v.reviewer_id
               LEFT JOIN customers cu       ON cu.user_id = v.reviewer_id
               LEFT JOIN deliveries d       ON d.delivery_id = v.delivery_id
               LEFT JOIN rentals r          ON r.rental_id = COALESCE(v.rental_id, d.rental_id)
               LEFT JOIN equipment e        ON e.equipment_id = r.equipment_id
               LEFT JOIN jobs j             ON j.job_id = v.job_id
              WHERE v.reviewee_id = ?' . ($context === '' ? '' : ' AND v.context = ?') . '
              ORDER BY v.created_at DESC, v.review_id DESC
              LIMIT ' . $limit . ' OFFSET ' . $offset
        );
        $stmt->execute($context === '' ? [$revieweeId] : [$revieweeId, $context]);
        return $stmt->fetchAll();
    }
}
