-- Approved for isolated implementation on 7 December 2026; NOT a production rollout.
-- Apply once after users. Missing rows retain the existing enabled behavior.
CREATE TABLE notification_preferences (
    user_id BIGINT UNSIGNED NOT NULL,
    category VARCHAR(80) NOT NULL,
    channel VARCHAR(20) NOT NULL,
    enabled TINYINT(1) NOT NULL DEFAULT 1,
    version INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT pk_notification_preferences PRIMARY KEY (user_id, category, channel),
    CONSTRAINT fk_notification_preferences_user FOREIGN KEY (user_id) REFERENCES users(user_id) ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT chk_notification_preferences_category CHECK (category = 'message'),
    CONSTRAINT chk_notification_preferences_channel CHECK (channel = 'in_app'),
    CONSTRAINT chk_notification_preferences_enabled CHECK (enabled IN (0,1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
