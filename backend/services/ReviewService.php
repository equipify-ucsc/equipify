<?php
/**
 * Rating the other party once the work is finished. The one place that says who
 * may rate whom (docs/rental-api-contract.md, B.8):
 *
 *   rental    customer and renting party, each other, once the rental is closed
 *   job       customer and freelance worker, each other, once it is completed
 *   delivery  customer and delivery person, each other, once it is delivered
 *
 * The person being rated follows from the work and is never taken from the
 * request. Renting parties rating maintenance work (schema/055) joins when the
 * maintenance module has a model to ask.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/CustomerModel.php';
require_once __DIR__ . '/../models/DeliveryModel.php';
require_once __DIR__ . '/../models/DeliveryPersonnelModel.php';
require_once __DIR__ . '/../models/FreelanceWorkerModel.php';
require_once __DIR__ . '/../models/JobModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../models/RentingPartyModel.php';
require_once __DIR__ . '/../models/ReviewModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/NotificationService.php';

final class ReviewService
{
    public const CONTEXTS = ['rental', 'job', 'delivery'];

    /**
     * The finished or unfinished work this user could be rating, or null when it
     * is not theirs (or their role has no part in it).
     *
     * @param string $context one of CONTEXTS
     * @return array{reviewee_id:int,finished:bool,about:string}|null
     */
    public static function subject(int $userId, string $role, string $context, int $itemId): ?array
    {
        $isCustomer = $role === 'customer';
        switch ($context . ':' . ($isCustomer ? 'customer' : $role)) {
            case 'rental:customer':
            case 'rental:renting_party':
                $row = $isCustomer ? RentalModel::findForCustomer($itemId, $userId) : RentalModel::findForOwner($itemId, $userId);
                return $row === null ? null : [
                    'reviewee_id' => (int) $row[$isCustomer ? 'owner_id' : 'customer_id'],
                    'finished'    => $row['status'] === 'closed',
                    'about'       => 'the rental of ' . $row['title'],
                ];
            case 'job:customer':
            case 'job:freelance_worker':
                $row = $isCustomer ? JobModel::findForCustomer($itemId, $userId) : JobModel::findForWorker($itemId, $userId);
                return $row === null ? null : [
                    'reviewee_id' => (int) $row[$isCustomer ? 'hired_worker_id' : 'customer_id'],
                    'finished'    => $row['status'] === 'completed',
                    'about'       => 'the job "' . $row['title'] . '"',
                ];
            case 'delivery:customer':
            case 'delivery:delivery_personnel':
                $row = $isCustomer ? DeliveryModel::findForCustomer($itemId, $userId) : DeliveryModel::findForPerson($itemId, $userId);
                return $row === null ? null : [
                    'reviewee_id' => (int) $row[$isCustomer ? 'delivery_personnel_id' : 'customer_id'],
                    'finished'    => $row['status'] === 'delivered',
                    'about'       => 'the delivery of ' . $row['equipment_title'],
                ];
        }
        return null;
    }

    /**
     * Stores the rating, brings the average on the profile up to date and tells
     * the person who was rated.
     *
     * @param array{reviewee_id:int,finished:bool,about:string} $subject from subject(), finished
     * @return bool false when this user has already rated it (nothing is changed)
     */
    public static function submit(int $reviewerId, array $subject, string $context, int $itemId, int $rating, ?string $comment): bool
    {
        $revieweeId = $subject['reviewee_id'];
        $db         = getDbConnection();
        $db->beginTransaction();
        try {
            // Two people rating the same person take turns, so that the average
            // of the second one counts the first.
            UserModel::lock($revieweeId);
            ReviewModel::insert($reviewerId, $revieweeId, $context, $itemId, $rating, $comment);
            self::refreshAverage($revieweeId, $context);
            NotificationService::notify(
                $revieweeId,
                'review',
                'New rating',
                'You were rated ' . $rating . ' out of 5 for ' . $subject['about'] . '.'
                    . ($comment === null ? '' : ' "' . $comment . '"'),
                '../Profile/index.html'
            );
            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            if ($e instanceof PDOException && $e->getCode() === '23000') {
                return false;
            }
            throw $e;
        }
    }

    private static function refreshAverage(int $revieweeId, string $context): void
    {
        ['average' => $average, 'count' => $count] = ReviewModel::summary($revieweeId, $context);
        switch ((string) UserModel::findById($revieweeId)['role']) {
            case 'customer':
                CustomerModel::setRating($revieweeId, $context, $average, $count);
                return;
            case 'renting_party':
                RentingPartyModel::setRating($revieweeId, $average, $count);
                return;
            case 'freelance_worker':
                FreelanceWorkerModel::setRating($revieweeId, $average, $count);
                return;
            case 'delivery_personnel':
                DeliveryPersonnelModel::setRating($revieweeId, $average, $count);
                return;
        }
        throw new LogicException('User ' . $revieweeId . ' has no rating to update.');
    }
}
