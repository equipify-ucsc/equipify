<?php
/**
 * The job decisions that somebody else has to hear about, each in one
 * transaction with the bids they change, so a job can never end up hired with
 * its bids still pending:
 *
 *   bid()       a worker bids on an open job
 *   hire()      open -> hired; the chosen bid wins, every other bid loses
 *   cancel()    open -> cancelled; every pending bid loses
 *   complete()  hired -> completed
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../models/JobModel.php';
require_once __DIR__ . '/../models/JobBidModel.php';
require_once __DIR__ . '/NotificationService.php';

final class JobHiringService
{
    /**
     * @param array<string,mixed> $job a JobModel row
     * @return int the new bid_id
     * @throws PDOException SQLSTATE 23000 when this worker has already bid
     */
    public static function bid(array $job, int $workerId, string $amount, ?string $message): int
    {
        $bidId = 0;
        self::inTransaction(static function () use ($job, $workerId, $amount, $message, &$bidId): bool {
            $bidId = JobBidModel::insert((int) $job['job_id'], $workerId, $amount, $message);
            NotificationService::notify(
                (int) $job['customer_id'],
                'job',
                'New bid on your job',
                'A worker bid LKR ' . number_format((float) $amount, 2) . ' on "' . $job['title'] . '".',
                '../Job History/index.html'
            );
            return true;
        });
        return $bidId;
    }

    /**
     * @param array<string,mixed> $job a JobModel row
     * @param array{bid_id:int|string,worker_id:int|string} $bid a bid already
     *        confirmed to be on this job
     * @return bool false when the job is no longer open or the bid was already
     *         decided (nothing is changed)
     */
    public static function hire(array $job, int $customerId, array $bid): bool
    {
        $jobId    = (int) $job['job_id'];
        $bidId    = (int) $bid['bid_id'];
        $workerId = (int) $bid['worker_id'];

        return self::inTransaction(static function () use ($job, $jobId, $customerId, $bidId, $workerId): bool {
            if (!JobModel::markHired($jobId, $customerId, $workerId)
                || !JobBidModel::markWon($bidId, $jobId)) {
                return false;
            }
            self::tellWorker($workerId, 'You got the job', 'Your bid on "' . $job['title'] . '" was accepted.');
            self::tellLosers($jobId, 'Your bid on "' . $job['title'] . '" was not chosen this time.');
            JobBidModel::markLost($jobId, $bidId);
            return true;
        });
    }

    /** @return bool false when the job is no longer open (nothing is changed) */
    public static function cancel(array $job, int $customerId): bool
    {
        return self::inTransaction(static function () use ($job, $customerId): bool {
            $jobId = (int) $job['job_id'];
            if (!JobModel::cancel($jobId, $customerId)) {
                return false;
            }
            self::tellLosers($jobId, 'The customer cancelled "' . $job['title'] . '", so your bid is closed.');
            JobBidModel::markLost($jobId);
            return true;
        });
    }

    /** @return bool false when no worker is hired for it (nothing is changed) */
    public static function complete(array $job, int $customerId): bool
    {
        return self::inTransaction(static function () use ($job, $customerId): bool {
            if (!JobModel::complete((int) $job['job_id'], $customerId)) {
                return false;
            }
            NotificationService::notify(
                (int) $job['hired_worker_id'],
                'job',
                'Job completed',
                'The customer marked "' . $job['title'] . '" as completed.',
                '../Job History/index.html'
            );
            return true;
        });
    }

    private static function tellWorker(int $workerId, string $title, string $body): void
    {
        NotificationService::notify($workerId, 'bid', $title, $body, '../Job Offers/index.html');
    }

    /** Everyone whose bid is still undecided. Call it before markLost(). */
    private static function tellLosers(int $jobId, string $body): void
    {
        foreach (JobBidModel::undecidedWorkers($jobId) as $workerId) {
            self::tellWorker($workerId, 'Bid closed', $body);
        }
    }

    /** Commits when $work returns true, rolls back when it returns false or throws. */
    private static function inTransaction(callable $work): bool
    {
        $db = getDbConnection();
        $db->beginTransaction();
        try {
            if ($work() !== true) {
                $db->rollBack();
                return false;
            }
            $db->commit();
            return true;
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                $db->rollBack();
            }
            throw $e;
        }
    }
}
