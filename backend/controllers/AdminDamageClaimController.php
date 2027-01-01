<?php
/**
 * Damage mediation: every claim, the condition checks from before the handover
 * and after the return next to each other, and the decision how the deposit is
 * divided. JSON shapes: docs/rental-api-contract.md, B.9.
 *
 * Owner: T.S.I. Peiris (Admin finance).
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/DamageClaimModel.php';
require_once __DIR__ . '/../models/DepositLedgerModel.php';
require_once __DIR__ . '/../models/InspectionModel.php';
require_once __DIR__ . '/../services/ReturnService.php';
require_once __DIR__ . '/RentalHandoverController.php';

final class AdminDamageClaimController
{
    private const STATUSES = ['submitted', 'accepted', 'disputed', 'settled'];
    private const MAX_NOTE = 1000;

    /** GET /admin/damage-claims?status=&page=&per_page= */
    public static function index(array $params = []): void
    {
        $status  = ListQuery::enum('status', self::STATUSES);
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage();
        $counts  = array_merge(array_fill_keys(self::STATUSES, 0), DamageClaimModel::statusCounts());
        $all     = array_sum($counts);

        $data = ListQuery::envelope(
            array_map([self::class, 'present'], DamageClaimModel::page($status, $perPage, ($page - 1) * $perPage)),
            $page,
            $perPage,
            $status === '' ? $all : $counts[$status]
        );
        $data['counts'] = ['all' => $all] + $counts;
        Response::ok($data);
    }

    /** GET /admin/damage-claims/{id} */
    public static function show(array $params = []): void
    {
        self::sendOne(self::findOr404($params));
    }

    /** GET /admin/damage-claims/{id}/before/{photoId} */
    public static function photoBefore(array $params = []): void
    {
        RentalHandoverController::sendPhoto(self::findOr404($params), $params, InspectionModel::PRE_HANDOVER);
    }

    /** GET /admin/damage-claims/{id}/after/{photoId} */
    public static function photoAfter(array $params = []): void
    {
        RentalHandoverController::sendPhoto(self::findOr404($params), $params, InspectionModel::POST_RETURN);
    }

    /** POST /admin/damage-claims/{id}/settle  {awarded_lkr, note}: 0 gives the whole deposit back */
    public static function settle(array $params = []): void
    {
        $claim = self::findOr404($params);
        if ($claim['status'] === 'submitted') {
            Response::error('The customer has not answered this claim yet.', 409);
        }
        if ($claim['status'] === 'settled') {
            Response::error('This claim is already settled.', 409);
        }

        $in    = Router::jsonBody();
        $award = $in['awarded_lkr'] ?? null;
        $award = is_int($award) || is_float($award) || is_string($award) ? trim((string) $award) : '';
        $note  = is_string($in['note'] ?? null) ? trim($in['note']) : '';
        $held  = (float) DepositLedgerModel::held((int) $claim['rental_id']);
        $errors = array_filter([
            'awarded_lkr' => Validator::required($award, 'Amount') ?? Validator::decimalRange($award, 0, $held, 2, 'The amount'),
            'note'        => Validator::required($note, 'Explanation') ?? Validator::maxLength($note, self::MAX_NOTE, 'Explanation'),
        ]);
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        if (!ReturnService::settleClaim($claim, (int) Auth::userId(), number_format((float) $award, 2, '.', ''), $note)) {
            Response::error('This claim has just been settled. Refresh to see the latest.', 409);
        }
        self::sendOne((array) DamageClaimModel::find((int) $claim['claim_id']));
    }

    // ------------------------------------------------------------- helpers

    /** @return array<string,mixed> */
    private static function findOr404(array $params): array
    {
        $id  = filter_var($params['id'] ?? null, FILTER_VALIDATE_INT);
        $row = ($id === false || $id < 1) ? null : DamageClaimModel::find($id);
        if ($row === null) {
            Response::error('Damage claim not found.', 404);
        }
        return $row;
    }

    /** One claim with both condition checks. @param array<string,mixed> $claim */
    private static function sendOne(array $claim): void
    {
        $check = static function (string $type, string $name) use ($claim): ?array {
            $row = InspectionModel::findByRental((int) $claim['rental_id'], $type);
            return $row === null ? null : RentalHandoverController::presentInspection(
                $row,
                '/admin/damage-claims/' . (int) $claim['claim_id'] . '/' . $name . '/'
            );
        };
        Response::ok(self::present($claim) + [
            'description'      => $claim['description'],
            'deposit_held_lkr' => (float) DepositLedgerModel::held((int) $claim['rental_id']),
            'dispute_reason'   => $claim['dispute_reason'],
            'settlement_note'  => $claim['settlement_note'],
            'settled_at'       => $claim['settled_at'],
            'can_settle'       => in_array($claim['status'], ['accepted', 'disputed'], true),
            'before'           => $check(InspectionModel::PRE_HANDOVER, 'before'),
            'after'            => $check(InspectionModel::POST_RETURN, 'after'),
        ]);
    }

    /** @param array<string,mixed> $row a DamageClaimModel::find row @return array<string,mixed> */
    private static function present(array $row): array
    {
        return [
            'claim_id'           => (int) $row['claim_id'],
            'status'             => $row['status'],
            'rental_ref'         => $row['rental_ref'],
            'title'              => $row['title'],
            'customer_name'      => $row['customer_name'],
            'business_name'      => $row['business_name'],
            'start_date'         => $row['start_date'],
            'end_date'           => $row['end_date'],
            'estimated_cost_lkr' => (float) $row['estimated_cost_lkr'],
            'deposit_lkr'        => (float) $row['deposit_lkr'],
            'awarded_lkr'        => $row['awarded_lkr'] === null ? null : (float) $row['awarded_lkr'],
            'raised_at'          => $row['created_at'],
            'answered_at'        => $row['customer_responded_at'],
        ];
    }
}
