<?php
declare(strict_types=1);

require_once __DIR__ . '/../models/MessageModel.php';

final class MessageController
{
    public const ROLES = ['customer', 'renting_party', 'freelance_worker', 'delivery_personnel', 'maintenance_tech'];
    public static function users(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requireActiveAccount();
        try { $items=MessageModel::searchUsers((int) Auth::userId(), (string) Auth::role(), ListQuery::search('search')); }
        catch(DomainException $e){Response::error($e->getMessage(),403);}
        Response::ok(['items' => $items,
            'allowed_roles' => MessageModel::COUNTERPARTS[Auth::role()] ?? []]);
    }

    public static function startConversation(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requireActiveAccount();
        $input = Router::jsonBody();
        if (array_diff(array_keys($input), ['participant_user_id'])) Response::error('Invalid conversation fields.',422);
        $raw=$input['participant_user_id']??null;
        $target=(is_int($raw)||is_string($raw))?filter_var($raw,FILTER_VALIDATE_INT):false;
        if ($target === false || $target < 1) Response::error('Select a valid person.', 422);
        try {
            $conversation = MessageModel::startConversation((int) Auth::userId(), (string) Auth::role(), $target);
        } catch (DomainException $e) { Response::error($e->getMessage(), in_array($e->getCode(),[403,409],true)?$e->getCode():422); }
        Response::ok($conversation, $conversation['created'] ? 201 : 200);
    }

    public static function conversations(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requireActiveAccount();
        try { $data=MessageModel::conversations((int) Auth::userId(), ListQuery::search(), ListQuery::page(), ListQuery::perPage(8), (string)Auth::role(), isset($_GET['conversation_id']) ? self::conversationId($_GET['conversation_id']) : null); } catch (DomainException $e) { Response::error($e->getMessage(),403); }
        Response::ok($data);
    }

    public static function messages(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requireActiveAccount();
        $id = self::conversationId($_GET['conversation_id'] ?? null);
        $snapshot = null;
        if (isset($_GET['snapshot_id'])) {
            $snapshot = filter_var($_GET['snapshot_id'], FILTER_VALIDATE_INT);
            if ($snapshot === false || $snapshot < 0) Response::error('Invalid message boundary.', 422);
        }
        try {
            $data = MessageModel::messages((int) Auth::userId(), $id, ListQuery::page(), ListQuery::perPage(12), $snapshot, (string)Auth::role());
        } catch (DomainException $e) { Response::error($e->getMessage(), in_array($e->getCode(),[403,409],true)?$e->getCode():404); }
        Response::ok($data);
    }

    public static function sendMessage(array $params = []): void
    {
        Auth::requireRole(self::ROLES);
        Auth::requireActiveAccount();
        $input = Router::jsonBody();
        if (array_diff(array_keys($input), ['conversation_id','body','request_key'])) Response::error('Invalid message fields.',422);
        $id = self::conversationId($input['conversation_id'] ?? null);
        $key=$input['request_key']??null;
        if ($key!==null && (!is_string($key) || !preg_match('/\A[a-f0-9]{64}\z/',$key))) Response::error('Invalid request key.',422);
        $body = is_string($input['body'] ?? null) ? trim($input['body']) : '';
        if (!mb_check_encoding($body,'UTF-8') || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$body)) Response::error('Please check your message.',422);
        $error = Validator::required($body, 'Message') ?? Validator::maxLength($body, 2000, 'Message');
        if ($error !== null) Response::error('Please check your message.', 422, ['body' => $error]);
        try {
            $message = MessageModel::insert((int) Auth::userId(), $id, $body, (string)Auth::role(), $key);
        } catch (DomainException $e) { Response::error($e->getMessage(), in_array($e->getCode(),[403,409],true)?$e->getCode():404); }
        Response::ok($message, 201);
    }

    private static function conversationId($value): int
    {
        $id = (is_int($value)||is_string($value))?filter_var($value, FILTER_VALIDATE_INT):false;
        if ($id === false || $id < 1) Response::error('A valid conversation_id is required.', 422);
        return $id;
    }
}
