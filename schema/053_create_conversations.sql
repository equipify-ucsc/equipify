-- 053_create_conversations.sql
-- ERD entity: CONVERSATION
-- ERD relationships: USER ||--o{ CONVERSATION "starts"
--                    CONVERSATION ||--|{ CONVERSATION_PARTICIPANT "includes"
--                    CONVERSATION ||--o{ MESSAGE "contains"
--
-- A message thread. Normally two people, and starting one with somebody you
-- already talk to reuses the thread. An admin contacting both parties of a
-- complaint opens a thread with three. Who may start a conversation with whom
-- (RULES in frontend/shared/inbox-mock.js) is checked in PHP; replying in a
-- thread you are part of is always allowed.
--
--   context_ref   The label shown on the thread, e.g. RQ-000042.
--   equipment_id / rental_id / complaint_id
--                 What the thread was opened about, if anything: the listing
--                 behind the Detailed page's Message button, the rental whose
--                 evidence pack includes it, or the complaint case.
--   last_message_at
--                 Copy of the newest messages.sent_at, set with each message,
--                 so the list can be sorted without reading every message.

CREATE TABLE conversations (
    conversation_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    created_by      BIGINT UNSIGNED NOT NULL,
    context_ref     VARCHAR(30)     NULL DEFAULT NULL,
    equipment_id    BIGINT UNSIGNED NULL DEFAULT NULL,
    rental_id       BIGINT UNSIGNED NULL DEFAULT NULL,
    complaint_id    BIGINT UNSIGNED NULL DEFAULT NULL,
    last_message_at TIMESTAMP       NULL DEFAULT NULL,
    created_at      TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_conversations PRIMARY KEY (conversation_id),
    CONSTRAINT fk_conversations_created_by FOREIGN KEY (created_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    -- A deleted listing (one that was never rented) leaves its threads behind.
    CONSTRAINT fk_conversations_equipment_id FOREIGN KEY (equipment_id)
        REFERENCES equipment (equipment_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_conversations_rental_id FOREIGN KEY (rental_id)
        REFERENCES rentals (rental_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_conversations_complaint_id FOREIGN KEY (complaint_id)
        REFERENCES complaints (complaint_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    INDEX idx_conversations_created_by (created_by),
    INDEX idx_conversations_equipment_id (equipment_id),
    INDEX idx_conversations_rental_id (rental_id),
    INDEX idx_conversations_complaint_id (complaint_id),
    INDEX idx_conversations_last_message_at (last_message_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
