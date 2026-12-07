<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db_config.php';
require_once __DIR__ . '/../services/NotificationService.php';

final class MessageModel
{
    // Discovery follows rentals, customer jobs, delivery handoffs and owner maintenance.
    // Existing conversation access remains participant-based, independent of discovery.
    public const COUNTERPARTS = [
        'customer' => ['renting_party', 'freelance_worker', 'delivery_personnel'],
        'renting_party' => ['customer', 'delivery_personnel', 'maintenance_tech'],
        'freelance_worker' => ['customer'],
        'delivery_personnel' => ['customer', 'renting_party'],
        'maintenance_tech' => ['renting_party'],
    ];

    private static function searchRows(int $userId, string $role, string $search): array
    {
        $roles = self::COUNTERPARTS[$role] ?? [];
        $search = trim($search);
        if (!$roles || $search === '') return [];
        $slots = implode(',', array_fill(0, count($roles), '?'));
        // Names only: email and other private profile fields are not exposed.
        $term = '%' . strtr(mb_substr($search, 0, 150), ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $stmt = getDbConnection()->prepare("SELECT user_id, full_name AS name, role FROM users
            WHERE user_id <> ? AND account_status = 'active' AND role IN ($slots)
            AND LOWER(full_name) LIKE LOWER(?) ESCAPE '!' ORDER BY full_name, user_id LIMIT 20");
        $stmt->execute(array_merge([$userId], $roles, [$term]));
        $rows = $stmt->fetchAll();
        foreach ($rows as &$row) $row['user_id'] = (string) $row['user_id'];
        return $rows;
    }

    public static function searchUsers(int $userId,string $role,string $search): array
    {
        return self::transaction(static function(PDO $db)use($userId,$role,$search){
            self::actor($db,$userId,$role);return self::searchRows($userId,$role,$search);
        });
    }

    public static function startConversation(int $userId, string $role, int $targetId): array
    {
        if ($userId === $targetId) throw new DomainException('Choose another person.');
        $db = getDbConnection();
        $ownsTransaction = !$db->inTransaction();
        if ($ownsTransaction) $db->beginTransaction();
        else $db->exec('SAVEPOINT message_start');
        try {
            // Serialize all starts involving this pair, including starts in the reverse direction.
            // Lock real user rows (which always exist), not a possibly absent conversation.
            $ids = [$userId, $targetId];
            sort($ids, SORT_NUMERIC);
            $users = [];
            $stmt = $db->prepare('SELECT user_id, full_name, role, account_status FROM users WHERE user_id = ? FOR UPDATE');
            foreach ($ids as $id) {
                $stmt->execute([$id]);
                $row = $stmt->fetch();
                if ($row) $users[$id] = $row;
            }
            $self = $users[$userId] ?? null;
            $target = $users[$targetId] ?? null;
            if (!$self || !$target || $self['role'] !== $role || $self['account_status'] !== 'active'
                || $target['account_status'] !== 'active'
                || !in_array($target['role'], self::COUNTERPARTS[$role] ?? [], true)
                || !in_array($role, self::COUNTERPARTS[$target['role']] ?? [], true)) {
                throw new DomainException('This person is not available for a new conversation.');
            }
            // A group containing both users is not a direct conversation. A locking/current
            // read sees a start committed while we were waiting for the user locks.
            $stmt = $db->prepare('SELECT a.conversation_id FROM conversation_participants a
                JOIN conversation_participants b ON b.conversation_id = a.conversation_id AND b.user_id = ?
                LEFT JOIN conversation_participants extra ON extra.conversation_id = a.conversation_id
                    AND extra.user_id <> a.user_id AND extra.user_id <> b.user_id
                WHERE a.user_id = ? AND extra.user_id IS NULL ORDER BY a.conversation_id LIMIT 1 FOR UPDATE');
            $stmt->execute([$targetId, $userId]);
            $id = $stmt->fetchColumn();
            $created = $id === false;
            if ($created) {
                $db->exec('INSERT INTO conversations () VALUES ()');
                $id = $db->lastInsertId();
                $stmt = $db->prepare('INSERT INTO conversation_participants (conversation_id, user_id) VALUES (?, ?), (?, ?)');
                $stmt->execute([$id, $userId, $id, $targetId]);
            }
            if ($ownsTransaction) $db->commit();
            else $db->exec('RELEASE SAVEPOINT message_start');
            return ['conversation_id' => (string) $id, 'party_name' => $target['full_name'],
                'party_role' => $target['role'], 'created' => $created];
        } catch (Throwable $e) {
            if ($db->inTransaction()) {
                if ($ownsTransaction) $db->rollBack();
                else { $db->exec('ROLLBACK TO SAVEPOINT message_start'); $db->exec('RELEASE SAVEPOINT message_start'); }
            }
            throw $e;
        }
    }

    public static function isParticipant(int $userId, int $conversationId): bool
    {
        $stmt = getDbConnection()->prepare('SELECT 1 FROM conversation_participants WHERE conversation_id = ? AND user_id = ?');
        $stmt->execute([$conversationId, $userId]);
        return $stmt->fetchColumn() !== false;
    }

    private static function conversationRows(int $userId, string $search, int $page, int $perPage, ?int $conversationId): array
    {
        $from = ' FROM conversation_participants cp JOIN conversations c ON c.conversation_id = cp.conversation_id
            LEFT JOIN messages latest ON latest.message_id = (SELECT MAX(m.message_id) FROM messages m WHERE m.conversation_id = c.conversation_id)
            WHERE cp.user_id = ?';
        $bind = [$userId];
        $page=max(1,$page);$perPage=max(1,min(50,$perPage));
        if($conversationId!==null){$from.=' AND c.conversation_id=?';$bind[]=$conversationId;}
        if ($search !== '') {
            $from .= ' AND (latest.body LIKE ? OR EXISTS (SELECT 1 FROM conversation_participants p JOIN users u ON u.user_id = p.user_id
                WHERE p.conversation_id = c.conversation_id AND p.user_id <> cp.user_id AND (u.full_name LIKE ? OR u.role LIKE ?)))';
            $bind = array_merge($bind, array_fill(0, 3, '%' . $search . '%'));
        }
        $db = getDbConnection();
        $stmt = $db->prepare('SELECT COUNT(*)' . $from);
        $stmt->execute($bind);
        $total = (int) $stmt->fetchColumn();
        $page = min($page, max(1, (int) ceil($total / $perPage)));
        $stmt = $db->prepare('SELECT c.conversation_id, latest.body AS last_message, latest.sent_at AS last_message_at,
            (SELECT COUNT(*) FROM messages unread WHERE unread.conversation_id = c.conversation_id
                AND unread.message_id > cp.last_read_message_id AND unread.sender_id <> cp.user_id) AS unread_count'
            . $from . ' ORDER BY COALESCE(latest.sent_at, c.created_at) DESC, c.conversation_id DESC LIMIT '
            . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
        $stmt->execute($bind);
        $rows = $stmt->fetchAll();
        $participants = $db->prepare('SELECT u.full_name, u.role FROM conversation_participants p JOIN users u ON u.user_id = p.user_id
            WHERE p.conversation_id = ? AND p.user_id <> ? ORDER BY u.user_id');
        foreach ($rows as &$row) {
            $participants->execute([$row['conversation_id'], $userId]);
            $others = $participants->fetchAll();
            $row['party_name'] = implode(', ', array_column($others, 'full_name'));
            $row['party_role'] = implode(', ', array_unique(array_column($others, 'role')));
            $row['unread_count'] = (int) $row['unread_count'];
            $row['conversation_id'] = (string) $row['conversation_id'];
        }
        return ListQuery::envelope($rows, $page, $perPage, $total);
    }

    private static function messageRows(int $userId, int $conversationId, int $page, int $perPage, ?int $snapshot): array
    {
        if (!self::isParticipant($userId, $conversationId)) throw new DomainException('Conversation not found.');
        $db = getDbConnection();
        $page=max(1,$page);$perPage=max(1,min(50,$perPage));
        // Cap a client boundary to the current thread, never mark a later arrival read.
        $max=$db->prepare('SELECT COALESCE(MAX(message_id),0) FROM messages WHERE conversation_id=?');$max->execute([$conversationId]);$maximum=(int)$max->fetchColumn();
        if($snapshot!==null)$snapshot=min($snapshot,$maximum);
        if ($snapshot === null) {
            $stmt = $db->prepare('SELECT COALESCE(MAX(message_id), 0) FROM messages WHERE conversation_id = ?');
            $stmt->execute([$conversationId]);
            $snapshot = (int) $stmt->fetchColumn();
        }
        $where = ' FROM messages m WHERE m.conversation_id = ? AND m.message_id <= ?
            AND EXISTS (SELECT 1 FROM conversation_participants cp WHERE cp.conversation_id = m.conversation_id AND cp.user_id = ?)';
        $bind = [$conversationId, $snapshot, $userId];
        $stmt = $db->prepare('SELECT COUNT(*)' . $where);
        $stmt->execute($bind);
        $total = (int) $stmt->fetchColumn();
        $stmt = $db->prepare('SELECT m.message_id, m.conversation_id, m.sender_id, m.body, m.sent_at' . $where
            . ' ORDER BY m.message_id DESC LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage));
        $stmt->execute($bind);
        $items = array_map(static fn(array $row): array => self::present($row, $userId), $stmt->fetchAll());
        // Advance only through messages actually returned, never a newer arrival.
        if ($items) self::markRead($userId, $conversationId, (int) $items[0]['message_id']);
        return ListQuery::envelope($items, $page, $perPage, $total) + ['snapshot_id' => (string) $snapshot];
    }

    public static function markRead(int $userId, int $conversationId, int $messageId): void
    {
        $stmt = getDbConnection()->prepare('UPDATE conversation_participants cp
            JOIN messages m ON m.conversation_id = cp.conversation_id AND m.message_id = ?
            SET cp.last_read_message_id = GREATEST(cp.last_read_message_id, m.message_id)
            WHERE cp.conversation_id = ? AND cp.user_id = ?');
        $stmt->execute([$messageId, $conversationId, $userId]);
    }

    /** Preserve source transactions and restore our work on failure. */
    private static function transaction(callable $operation)
    {
        $db=getDbConnection();$owns=!$db->inTransaction();
        if($owns)$db->beginTransaction();else $db->exec('SAVEPOINT messaging_operation');
        try{$result=$operation($db);if($owns)$db->commit();else $db->exec('RELEASE SAVEPOINT messaging_operation');return $result;}
        catch(Throwable $e){if($db->inTransaction()){if($owns)$db->rollBack();else{$db->exec('ROLLBACK TO SAVEPOINT messaging_operation');$db->exec('RELEASE SAVEPOINT messaging_operation');}}throw $e;}
    }

    private static function actor(PDO $db,int $id,?string $role): array
    {
        $q=$db->prepare('SELECT user_id,role,account_status FROM users WHERE user_id=? FOR UPDATE');$q->execute([$id]);$u=$q->fetch();
        if(!$u || $u['account_status']!=='active' || ($role!==null && $u['role']!==$role) || !isset(self::COUNTERPARTS[$u['role']]))
            throw new DomainException('Your account or role changed. Please sign in again.',403);
        return $u;
    }

    private static function lockThread(PDO $db,int $id,int $userId): void
    {
        $q=$db->prepare('SELECT conversation_id FROM conversations WHERE conversation_id=? FOR UPDATE');$q->execute([$id]);
        if(!$q->fetchColumn())throw new DomainException('Conversation not found.');
        $q=$db->prepare('SELECT user_id FROM conversation_participants WHERE conversation_id=? AND user_id=? FOR UPDATE');$q->execute([$id,$userId]);if(!$q->fetchColumn())throw new DomainException('Conversation not found.');
    }

    public static function conversations(int $userId,string $search,int $page,int $perPage,?string $role=null,?int $conversationId=null): array
    {
        return self::transaction(static function(PDO $db)use($userId,$search,$page,$perPage,$role,$conversationId){
            self::actor($db,$userId,$role);
            return self::conversationRows($userId,$search,$page,$perPage,$conversationId)+['unread_total'=>self::unreadTotal($userId)];
        });
    }

    public static function unreadTotal(int $userId): int
    {
        $q=getDbConnection()->prepare('SELECT COUNT(*) FROM conversation_participants p JOIN messages m ON m.conversation_id=p.conversation_id WHERE p.user_id=? AND m.sender_id<>p.user_id AND m.message_id>p.last_read_message_id');$q->execute([$userId]);return (int)$q->fetchColumn();
    }

    public static function messages(int $userId,int $conversationId,int $page,int $perPage,?int $snapshot,?string $role=null): array
    {
        return self::transaction(static function(PDO $db)use($userId,$conversationId,$page,$perPage,$snapshot,$role){
            self::actor($db,$userId,$role);self::lockThread($db,$conversationId,$userId);
            return self::messageRows($userId,$conversationId,$page,$perPage,$snapshot);
        });
    }

    public static function insert(int $userId,int $conversationId,string $body,?string $role=null,?string $key=null): array
    {
        $body=trim($body);
        if(!mb_check_encoding($body,'UTF-8') || mb_strlen($body)<1 || mb_strlen($body)>2000 || preg_match('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/',$body))throw new DomainException('Invalid message.',422);
        $key=$key??bin2hex(random_bytes(32));
        if(!preg_match('/\A[a-f0-9]{64}\z/',$key))throw new DomainException('Invalid request key.',422);
        return self::transaction(static function(PDO $db)use($userId,$conversationId,$body,$role,$key){
            if(!self::isParticipant($userId,$conversationId))throw new DomainException('Conversation not found.');
            // Match sanctions and reverse-direction starts: lock all users in numeric order.
            $q=$db->prepare('SELECT user_id FROM conversation_participants WHERE conversation_id=? ORDER BY user_id');$q->execute([$conversationId]);$ids=$q->fetchAll(PDO::FETCH_COLUMN);
            $users=[];foreach($ids as $id){$users[(int)$id]=self::actor($db,(int)$id,(int)$id===$userId?$role:null);}
            $self=$users[$userId]??null;if(!$self)throw new DomainException('Conversation not found.');
            self::lockThread($db,$conversationId,$userId);
            $q=$db->prepare('SELECT user_id FROM conversation_participants WHERE conversation_id=? ORDER BY user_id FOR UPDATE');$q->execute([$conversationId]);
            if(array_map('intval',$ids)!==array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)))throw new DomainException('Conversation membership changed. Please retry.',409);
            foreach($users as $id=>$target)if($id!==$userId && (!in_array($target['role'],self::COUNTERPARTS[$self['role']],true) || !in_array($self['role'],self::COUNTERPARTS[$target['role']],true)))throw new DomainException('This recipient is not eligible for messaging.',403);
            if(count($users)<2)throw new DomainException('This recipient is not available.',403);
            $q=$db->prepare('SELECT message_id,conversation_id,sender_id,body,sent_at FROM messages WHERE request_key=? FOR UPDATE');$q->execute([$key]);$existing=$q->fetch();
            if($existing){if((int)$existing['sender_id']!==$userId || (int)$existing['conversation_id']!==$conversationId || $existing['body']!==$body)throw new DomainException('Request key already used.',409);return self::present($existing,$userId);}
            $q=$db->prepare('INSERT INTO messages(conversation_id,sender_id,body,request_key) VALUES(?,?,?,?)');$q->execute([$conversationId,$userId,$body,$key]);$id=(int)$db->lastInsertId();
            // Generic previews keep private message content out of bells and notifications.
            $paths=['customer'=>'Customer','renting_party'=>'Renting%20Party','freelance_worker'=>'Freelance%20Worker','delivery_personnel'=>'Delivery%20Personnel','maintenance_tech'=>'Technician'];
            foreach($users as $recipient=>$target)if($recipient!==$userId)NotificationService::notify($recipient,'message','New message','You have a new message in a conversation.','/frontend/'.$paths[$target['role']].'/Messages/index.html?conversation_id='.$conversationId,'message:'.$id.':sent');
            $q=$db->prepare('SELECT message_id,conversation_id,sender_id,body,sent_at FROM messages WHERE message_id=?');$q->execute([$id]);return self::present($q->fetch(),$userId);
        });
    }

    private static function present(array $row, int $userId): array
    {
        $row['sender'] = (int) $row['sender_id'] === $userId ? 'me' : 'them';
        foreach (['message_id', 'conversation_id', 'sender_id'] as $key) $row[$key] = (string) $row[$key];
        return $row;
    }
}
