-- 056_create_messages.sql
-- ERD entity: MESSAGE
-- ERD relationships: CONVERSATION ||--o{ MESSAGE "contains"
--                    CONVERSATION_PARTICIPANT ||--o{ MESSAGE "sends"
--
-- One message in a conversation. Messages are never edited or deleted: they
-- are part of complaint investigations and the evidence pack.
--
-- The composite foreign key means only a participant of that conversation can
-- be the sender, whatever the PHP code does. body is limited to 2000
-- characters, like MAX_MESSAGE_LENGTH on the pages.

CREATE TABLE messages (
    message_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    conversation_id BIGINT UNSIGNED NOT NULL,
    sender_id       BIGINT UNSIGNED NOT NULL,
    body            VARCHAR(2000)   NOT NULL,
    sent_at         TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_messages PRIMARY KEY (message_id),
    CONSTRAINT fk_messages_sender FOREIGN KEY (conversation_id, sender_id)
        REFERENCES conversation_participants (conversation_id, user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_messages_body CHECK (CHAR_LENGTH(TRIM(body)) >= 1),

    INDEX idx_messages_conversation_message (conversation_id, message_id),
    INDEX idx_messages_sender_id (sender_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
