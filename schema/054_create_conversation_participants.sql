-- 054_create_conversation_participants.sql
-- ERD entity: CONVERSATION_PARTICIPANT
-- ERD relationships: CONVERSATION ||--|{ CONVERSATION_PARTICIPANT "includes"
--                    USER ||--o{ CONVERSATION_PARTICIPANT "takes part as"
--
-- Who is in a conversation, and how far each of them has read.
--
--   last_read_message_id  The newest message this person has seen; 0 = none.
--                         Unread = messages in the thread with a higher id
--                         that somebody else sent. It is not a foreign key,
--                         because 0 is not a message.

CREATE TABLE conversation_participants (
    conversation_id      BIGINT UNSIGNED NOT NULL,
    user_id              BIGINT UNSIGNED NOT NULL,
    last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
    joined_at            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_conversation_participants PRIMARY KEY (conversation_id, user_id),
    CONSTRAINT fk_conversation_participants_conversation_id FOREIGN KEY (conversation_id)
        REFERENCES conversations (conversation_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_conversation_participants_user_id FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    INDEX idx_conversation_participants_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
