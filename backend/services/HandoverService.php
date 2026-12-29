<?php
/**
 * The two moments the equipment changes hands (docs/rental-api-contract.md, B.3),
 * each proved by a one-time code of the customer's:
 *
 *   recordConditionCheck()  the renting party's check before the equipment leaves
 *   acknowledge()           the customer confirms it, which issues the HANDOVER code
 *   issueReturnCode()       the customer chose how to return it (ReturnService)
 *   renewCode()             a new code when the old one is locked or has run out
 *   useCode()               the code is typed in: HANDOVER makes the rental
 *                           active, RETURN makes it returned
 *   enterCode()             useCode() for a renting party, who has no trip to update
 *
 * useCode() is the only way a rental becomes active or returned, whoever is there:
 * the delivery person (DeliveryService) or the renting party.
 */

declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../core/Crypto.php';
require_once __DIR__ . '/../core/Mailer.php';
require_once __DIR__ . '/../models/HandoverCodeModel.php';
require_once __DIR__ . '/../models/InspectionModel.php';
require_once __DIR__ . '/../models/RentalModel.php';
require_once __DIR__ . '/../models/UserModel.php';
require_once __DIR__ . '/EmailTemplates.php';
require_once __DIR__ . '/NotificationService.php';
require_once __DIR__ . '/RentalService.php';

final class HandoverService
{
    /** What a code is for. */
    public const HANDOVER = 'handover';
    public const RETURN   = 'return';

    /** Wrong entries before a code stops working and the customer has to get a new one. */
    public const MAX_ATTEMPTS = 5;

    /** Results of useCode(). */
    public const CODE_OK     = 'code_ok';
    public const CODE_WRONG  = 'code_wrong';
    public const CODE_LOCKED = 'code_locked';
    public const CODE_NONE   = 'code_none';

    /** What codeState() says about a code. */
    public const STATE_READY   = 'ready';
    public const STATE_LOCKED  = 'locked';
    public const STATE_EXPIRED = 'expired';
    public const STATE_USED    = 'used';

    /** How long a return code works after the rental was due to end: people are late. */
    private const RETURN_CODE_DAYS = 7;

    /**
     * Stores the renting party's check of a paid rental and asks the customer to
     * confirm it. The caller validates the input and stores the photo files.
     *
     * @param array<string,mixed>                               $rental    a RentalModel row, status paid
     * @param array<int,array{item:string,ok:bool,note:string}> $checklist
     * @param array<int,array{path:string,caption:?string}>     $photos    paths from Upload::store()
     * @return bool false when this rental already has one, or is not waiting for a handover
     */
    public static function recordConditionCheck(
        array $rental,
        array $checklist,
        bool $damageNoted,
        ?string $notes,
        array $photos
    ): bool {
        $rentalId = (int) $rental['rental_id'];
        if ($rental['status'] !== 'paid') {
            return false;
        }

        return self::inTransaction(static function () use ($rental, $rentalId, $checklist, $damageNoted, $notes, $photos): bool {
            // Lock first, then look: a form sent twice is stored once.
            RentalModel::lock($rentalId);
            if (InspectionModel::findByRental($rentalId, InspectionModel::PRE_HANDOVER) !== null) {
                return false;
            }
            $inspectionId = InspectionModel::insert(
                $rentalId,
                InspectionModel::PRE_HANDOVER,
                (int) $rental['owner_id'],
                $checklist,
                $damageNoted,
                $notes
            );
            foreach ($photos as $i => $photo) {
                InspectionModel::insertPhoto($inspectionId, $photo['path'], $photo['caption'], $i);
            }
            NotificationService::notify(
                (int) $rental['customer_id'],
                'rental',
                'Confirm the condition check',
                $rental['rental_ref'] . ': ' . $rental['business_name'] . ' recorded the condition of ' . $rental['title']
                    . ' before the handover. Read it and confirm it to get your handover code.',
                '../Inspection/index.html?rental=' . $rentalId
            );
            return true;
        });
    }

    /**
     * The customer confirms the condition check. Issues their handover code and
     * emails it to them.
     *
     * @param array<string,mixed> $rental     a RentalModel::findForCustomer row, status paid
     * @param array<string,mixed> $inspection its pre-handover InspectionModel row
     * @return bool false when it was already confirmed (nothing is changed)
     */
    public static function acknowledge(array $rental, array $inspection): bool
    {
        $code = '';
        $done = self::inTransaction(static function () use ($rental, $inspection, &$code): bool {
            if (!InspectionModel::acknowledge((int) $inspection['inspection_id'])) {
                return false;
            }
            $code = self::issue($rental, self::HANDOVER);
            NotificationService::notify(
                (int) $rental['owner_id'],
                'rental',
                'Condition check confirmed',
                $rental['rental_ref'] . ': ' . ($rental['company_name'] ?? $rental['customer_name'])
                    . ' confirmed the condition check of ' . $rental['title'] . ' and now has a handover code.',
                '../Rental Requests/index.html?rental=' . (int) $rental['rental_id']
            );
            return true;
        });
        if ($done) {
            self::emailCode($rental, self::HANDOVER, $code);
        }
        return $done;
    }

    /**
     * Gives the customer the code that ends the rental, unless they have one
     * already. Call it in the transaction that stores how they return it, and
     * emailCode() after that.
     *
     * @param array<string,mixed> $rental a RentalModel::findForCustomer row, active or overdue
     * @return string|null the new code, or null when there already is one
     */
    public static function issueReturnCode(array $rental): ?string
    {
        return HandoverCodeModel::lock((int) $rental['rental_id'], self::RETURN) === null
            ? self::issue($rental, self::RETURN)
            : null;
    }

    /**
     * Replaces a code that no longer works, and emails the new one.
     *
     * @param array<string,mixed> $rental  a RentalModel::findForCustomer row that still waits for this code
     * @param string              $purpose HANDOVER or RETURN
     * @return bool false when there is no code yet, or it still works, or it was used
     */
    public static function renewCode(array $rental, string $purpose): bool
    {
        $code = '';
        $done = self::inTransaction(static function () use ($rental, $purpose, &$code): bool {
            $row = HandoverCodeModel::lock((int) $rental['rental_id'], $purpose);
            if ($row === null || !in_array(self::codeState($row), [self::STATE_LOCKED, self::STATE_EXPIRED], true)) {
                return false;
            }
            $code = self::issue($rental, $purpose);
            return true;
        });
        if ($done) {
            self::emailCode($rental, $purpose, $code);
        }
        return $done;
    }

    /**
     * useCode() for a renting party who is with the customer: a self pickup or a
     * self return.
     *
     * @param array<string,mixed> $rental a RentalModel::findForOwner row that waits for this code
     * @return string one of the CODE_ constants
     */
    public static function enterCode(array $rental, string $purpose, string $code, int $actorId): string
    {
        $result = self::CODE_NONE;
        self::inTransaction(static function () use ($rental, $purpose, $code, $actorId, &$result): bool {
            $result = self::useCode($rental, $purpose, $code, $actorId);
            return true; // a wrong entry has to stay counted
        });
        return $result;
    }

    /**
     * Checks the code the customer read out and, when it is right, moves the
     * rental on and tells both parties. Call it in a transaction and commit
     * whatever the result is: a wrong entry has to be counted.
     *
     * @param array<string,mixed> $rental  a RentalModel row: paid for HANDOVER, active or overdue for RETURN
     * @param string              $purpose HANDOVER or RETURN
     * @param int                 $actorId who typed it in
     * @return string one of the CODE_ constants
     */
    public static function useCode(array $rental, string $purpose, string $code, int $actorId): string
    {
        if (!getDbConnection()->inTransaction()) {
            throw new LogicException('Use a handover code in the transaction of the handover it confirms.');
        }
        $rentalId = (int) $rental['rental_id'];
        // The rental first, like ReturnService::choose(), so the two never wait for each other.
        RentalModel::lock($rentalId);
        $row      = HandoverCodeModel::lock($rentalId, $purpose);
        $state    = $row === null ? null : self::codeState($row);
        if ($state === self::STATE_LOCKED) {
            return self::CODE_LOCKED;
        }
        if ($state !== self::STATE_READY) {
            return self::CODE_NONE;
        }

        if (!hash_equals(self::decrypt($row), $code)) {
            HandoverCodeModel::countWrongEntry((int) $row['handover_code_id']);
            if ((int) $row['failed_attempts'] + 1 < self::MAX_ATTEMPTS) {
                return self::CODE_WRONG;
            }
            NotificationService::notify(
                (int) $rental['customer_id'],
                'rental',
                ucfirst($purpose) . ' code locked',
                $rental['rental_ref'] . ': a wrong ' . $purpose . ' code was entered ' . self::MAX_ATTEMPTS
                    . ' times, so your code no longer works. Get a new one before you '
                    . ($purpose === self::HANDOVER ? 'take ' : 'give back ') . $rental['title'] . '.',
                ($purpose === self::HANDOVER ? '../Inspection' : '../Return') . '/index.html?rental=' . $rentalId
            );
            return self::CODE_LOCKED;
        }

        $moved = $purpose === self::HANDOVER
            ? RentalService::markActive($rental, $actorId)
            : RentalService::markReturned($rental, $actorId);
        if (!$moved) {
            throw new RuntimeException('Rental ' . $rentalId . ' has an unused ' . $purpose . ' code but is not waiting for it.');
        }
        HandoverCodeModel::markUsed((int) $row['handover_code_id'], $actorId);
        return self::CODE_OK;
    }

    /**
     * The customer's code, or null when none has been issued. 'code' is only
     * filled in while it works.
     *
     * @return array{status:string,code:?string,expires_at:string,used_at:?string}|null
     */
    public static function codeFor(int $rentalId, string $purpose): ?array
    {
        $row = HandoverCodeModel::find($rentalId, $purpose);
        if ($row === null) {
            return null;
        }
        $state = self::codeState($row);
        return [
            'status'     => $state,
            'code'       => $state === self::STATE_READY ? self::decrypt($row) : null,
            'expires_at' => (string) $row['expires_at'],
            'used_at'    => $row['used_at'],
        ];
    }

    // ------------------------------------------------------------- helpers

    /** @param array<string,mixed> $row a HandoverCodeModel row */
    private static function codeState(array $row): string
    {
        if ($row['used_at'] !== null) {
            return self::STATE_USED;
        }
        if ((int) $row['failed_attempts'] >= self::MAX_ATTEMPTS) {
            return self::STATE_LOCKED;
        }
        return new DateTimeImmutable((string) $row['expires_at']) > new DateTimeImmutable()
            ? self::STATE_READY
            : self::STATE_EXPIRED;
    }

    /**
     * Stores a new 6-digit code. A handover code works until the rental was due
     * to end, so a late handover needs no new one, and for a day at least. A
     * return code works for RETURN_CODE_DAYS longer.
     *
     * @param array<string,mixed> $rental
     */
    private static function issue(array $rental, string $purpose): string
    {
        $rentalId = (int) $rental['rental_id'];
        $code     = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $lastDay  = max((string) $rental['end_date'], (new DateTimeImmutable('tomorrow'))->format('Y-m-d'));
        if ($purpose === self::RETURN) {
            $lastDay = (new DateTimeImmutable($lastDay))->modify('+' . self::RETURN_CODE_DAYS . ' days')->format('Y-m-d');
        }
        HandoverCodeModel::save(
            $rentalId,
            $purpose,
            Crypto::encrypt(['code' => $code], self::context($rentalId, $purpose)),
            $lastDay . ' 23:59:59'
        );
        return $code;
    }

    /** @param array<string,mixed> $row a HandoverCodeModel row */
    private static function decrypt(array $row): string
    {
        $data = Crypto::decrypt(
            (string) $row['code_cipher'],
            self::context((int) $row['rental_id'], (string) $row['purpose'])
        );
        if ($data === null) {
            throw new RuntimeException('Handover code ' . $row['handover_code_id'] . ' cannot be decrypted. Has app_key.php changed?');
        }
        return (string) $data['code'];
    }

    private static function context(int $rentalId, string $purpose): string
    {
        return 'handover_code:' . $rentalId . ':' . $purpose;
    }

    /**
     * Sent by itself rather than through notify(), which would keep the code in
     * the notifications table in plain text.
     *
     * @param array<string,mixed> $rental for RETURN, read after return_logistics was stored
     */
    public static function emailCode(array $rental, string $purpose, string $code): void
    {
        $email      = (string) (UserModel::findById((int) $rental['customer_id'])['email'] ?? '');
        $isHandover = $purpose === self::HANDOVER;
        $byEquipify = $isHandover
            ? $rental['logistics'] === 'platform_delivery'
            : $rental['return_logistics'] === 'platform_return';
        $details    = [
            (string) $rental['rental_ref'],
            (string) $rental['title'],
            $code,
            $byEquipify ? 'the Equipify delivery person' : (string) $rental['business_name'],
        ];
        Mailer::send(
            $email,
            'Your ' . $purpose . ' code for ' . $rental['rental_ref'],
            $isHandover ? EmailTemplates::handoverCode(...$details) : EmailTemplates::returnCode(...$details)
        );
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
