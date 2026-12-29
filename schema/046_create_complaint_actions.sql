-- 046_create_complaint_actions.sql
-- ERD entity: COMPLAINT_ACTION
-- ERD relationships: COMPLAINT ||--o{ COMPLAINT_ACTION "has history"
--                    USER ||--o{ COMPLAINT_ACTION "takes"
--
-- Everything that happened to a complaint, written in the same transaction as
-- the change it records. Rows are only ever added.
--
--   action_type  submitted          the complaint was filed
--                status_changed     from_status -> to_status
--                assessed           priority or severity was set
--                note               an internal remark by an admin
--                contacted          a conversation with the parties was opened
--                account_actioned   the other user was suspended or banned
--   note         The explanation: resolution, reason, or what was set.
--
-- The two status ENUMs must list the same values as complaints.status (045).

CREATE TABLE complaint_actions (
    action_id    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    complaint_id BIGINT UNSIGNED NOT NULL,
    actor_id     BIGINT UNSIGNED NOT NULL,
    action_type  ENUM(
                     'submitted',
                     'status_changed',
                     'assessed',
                     'note',
                     'contacted',
                     'account_actioned'
                 )               NOT NULL,
    from_status  ENUM(
                     'submitted',
                     'under_review',
                     'escalated',
                     'resolved',
                     'dismissed'
                 )               NULL DEFAULT NULL,
    to_status    ENUM(
                     'submitted',
                     'under_review',
                     'escalated',
                     'resolved',
                     'dismissed'
                 )               NULL DEFAULT NULL,
    note         VARCHAR(2000)   NULL DEFAULT NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_complaint_actions PRIMARY KEY (action_id),
    CONSTRAINT fk_complaint_actions_complaint_id FOREIGN KEY (complaint_id)
        REFERENCES complaints (complaint_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_complaint_actions_actor_id FOREIGN KEY (actor_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_complaint_actions_status CHECK (
        action_type <> 'status_changed'
        OR (from_status IS NOT NULL AND to_status IS NOT NULL)
    ),

    INDEX idx_complaint_actions_complaint_created (complaint_id, created_at),
    INDEX idx_complaint_actions_actor_id (actor_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
