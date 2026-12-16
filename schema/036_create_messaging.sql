-- Stage 6 authoritative messaging schema, derived from the existing DB model.
-- Additive fresh install only; fail on pre-existing unknown tables rather than
-- silently accepting an incompatible schema. Never imports demo/fixture messages.
CREATE TABLE conversations (
 conversation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(conversation_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE conversation_participants (
 conversation_id BIGINT UNSIGNED NOT NULL,
 user_id BIGINT UNSIGNED NOT NULL,
 last_read_message_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
 PRIMARY KEY(conversation_id,user_id),
 INDEX idx_message_participant_user(user_id,conversation_id),
 CONSTRAINT fk_message_participant_conversation FOREIGN KEY(conversation_id) REFERENCES conversations(conversation_id) ON DELETE RESTRICT,
 CONSTRAINT fk_message_participant_user FOREIGN KEY(user_id) REFERENCES users(user_id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE messages (
 message_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 conversation_id BIGINT UNSIGNED NOT NULL,
 sender_id BIGINT UNSIGNED NOT NULL,
 body TEXT NOT NULL,
 request_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
 sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(message_id),
 UNIQUE INDEX uq_messages_request_key(request_key),
 INDEX idx_messages_thread(conversation_id,message_id),
 CONSTRAINT fk_message_sender_membership FOREIGN KEY(conversation_id,sender_id) REFERENCES conversation_participants(conversation_id,user_id) ON DELETE RESTRICT,
 CONSTRAINT chk_message_length CHECK(CHAR_LENGTH(TRIM(body)) BETWEEN 1 AND 2000)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
