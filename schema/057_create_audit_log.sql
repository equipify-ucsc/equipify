-- 057_create_audit_log.sql
-- ERD entity: AUDIT_LOG_ENTRY
-- ERD relationship: USER ||--o{ AUDIT_LOG_ENTRY "is responsible for"
--
-- Who changed something that involves money or rules: fee and commission
-- settings, deposit splits, partial captures and fee overrides. Written in the
-- same transaction as the change. Rows are only ever added.
--
--   action       What was done, e.g. settings.update, deposit.capture,
--                rental.fee_override.
--   entity_type / entity_id
--                What it was done to, e.g. rental / 42. No foreign key, because
--                it can be any table. entity_id is text, because
--                platform_settings and delivery_fee_rates have text keys.
--   old_value / new_value
--                JSON of the fields that changed. Never put a password, token
--                or payout detail in here.
--   reason       Why; PHP requires it for every override.

CREATE TABLE audit_log (
    audit_id    BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id    BIGINT UNSIGNED NOT NULL,
    action      VARCHAR(80)     NOT NULL,
    entity_type VARCHAR(50)     NOT NULL,
    entity_id   VARCHAR(50)     NOT NULL,
    old_value   TEXT            NULL,
    new_value   TEXT            NULL,
    reason      VARCHAR(500)    NULL DEFAULT NULL,
    ip_address  VARCHAR(45)     NULL DEFAULT NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_audit_log PRIMARY KEY (audit_id),
    CONSTRAINT fk_audit_log_actor_id FOREIGN KEY (actor_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    INDEX idx_audit_log_entity (entity_type, entity_id, created_at),
    INDEX idx_audit_log_actor_created (actor_id, created_at),
    INDEX idx_audit_log_created_at (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
