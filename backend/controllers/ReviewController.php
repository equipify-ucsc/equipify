<?php
/**
 * Ratings between the parties of finished work: giving one, and the ones the
 * signed-in user has received. JSON shapes: docs/rental-api-contract.md, B.8.
 */

declare(strict_types=1);

require_once __DIR__ . '/../models/ReviewModel.php';
require_once __DIR__ . '/../services/ReviewService.php';

final class ReviewController
{
    private const MAX_COMMENT = 1000;

    /** GET /reviews?context=&page=&per_page=: what others said about the signed-in user */
    public static function index(array $params = []): void
    {
        $userId  = (int) Auth::userId();
        $context = ListQuery::enum('context', ReviewService::CONTEXTS);
        $page    = ListQuery::page();
        $perPage = ListQuery::perPage();

        $summary = [];
        $total   = 0;
        foreach (ReviewService::CONTEXTS as $kind) {
            $of = ReviewModel::summary($userId, $kind);
            $summary[$kind] = ['average' => (float) $of['average'], 'count' => $of['count']];
            $total += $context === '' || $context === $kind ? $of['count'] : 0;
        }

        $data = ListQuery::envelope(
            array_map([self::class, 'present'], ReviewModel::pageFor($userId, $context, $perPage, ($page - 1) * $perPage)),
            $page,
            $perPage,
            $total
        );
        $data['summary'] = $summary;
        Response::ok($data);
    }

    /** POST /reviews  {context: rental | job | delivery, item_id, rating: 1-5, comment?} */
    public static function store(array $params = []): void
    {
        $userId  = (int) Auth::userId();
        $in      = Router::jsonBody();
        $context = is_string($in['context'] ?? null) ? $in['context'] : '';
        if ($m = Validator::oneOf($context, ReviewService::CONTEXTS, 'kind of work')) {
            Response::error('Please fix the highlighted fields.', 422, ['context' => $m]);
        }
        $itemId  = filter_var($in['item_id'] ?? null, FILTER_VALIDATE_INT);
        $subject = ($itemId === false || $itemId < 1)
            ? null
            : ReviewService::subject($userId, (string) Auth::role(), $context, $itemId);
        if ($subject === null) {
            Response::error('There is nothing here for you to rate.', 404);
        }
        if (!$subject['finished']) {
            Response::error('You can rate this once it is finished.', 409);
        }

        $rating  = is_int($in['rating'] ?? null) ? $in['rating'] : 0;
        $comment = is_string($in['comment'] ?? null) ? trim($in['comment']) : '';
        $errors  = array_filter([
            'rating'  => $rating < 1 || $rating > 5 ? 'Choose 1 to 5 stars.' : null,
            'comment' => Validator::maxLength($comment, self::MAX_COMMENT, 'Comment'),
        ]);
        if ($errors !== []) {
            Response::error('Please fix the highlighted fields.', 422, $errors);
        }

        if (!ReviewService::submit($userId, $subject, $context, (int) $itemId, $rating, $comment === '' ? null : $comment)) {
            Response::error('You have already rated this.', 409);
        }
        Response::ok(['context' => $context, 'item_id' => $itemId, 'rating' => $rating], 201);
    }

    /** @param array<string,mixed> $row @return array<string,mixed> */
    private static function present(array $row): array
    {
        return [
            'review_id'  => (int) $row['review_id'],
            'context'    => $row['context'],
            'rating'     => (int) $row['rating'],
            'comment'    => $row['comment'],
            'reviewer'   => ['name' => $row['reviewer_name'], 'role' => $row['reviewer_role']],
            'about'      => $row['about'],
            'created_at' => $row['created_at'],
        ];
    }
}
