-- 058_create_login_attempts.sql
-- ERD entity: LOGIN_ATTEMPT
-- ERD relationship: USER |o--o{ LOGIN_ATTEMPT "tries"
--
-- One row per login attempt that reached the password check. LoginAttemptModel
-- counts the failures: 5 for one email from one IP address lock that pair for
-- 15 minutes. Never put a password, hash, session id or token in here.
--
--   identifier      The email as typed, lower-cased. Kept even when no account
--                   has it, so unknown emails lock exactly like real ones.
--   user_id         The account it belongs to; NULL for an unknown email.
--   request_ip      Fits IPv6, like password_resets.requested_ip.
--   failure_reason  invalid_credentials or inactive_account; NULL on success.

CREATE TABLE login_attempts (
    login_attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id          BIGINT UNSIGNED NULL DEFAULT NULL,
    identifier       VARCHAR(255)    NOT NULL,
    succeeded        TINYINT(1)      NOT NULL,
    attempted_at     TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    request_ip       VARCHAR(45)     NULL DEFAULT NULL,
    failure_reason   VARCHAR(80)     NULL DEFAULT NULL,

    CONSTRAINT pk_login_attempts PRIMARY KEY (login_attempt_id),
    CONSTRAINT fk_login_attempts_user_id FOREIGN KEY (user_id)
        REFERENCES users (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_login_attempts_succeeded CHECK (succeeded IN (0, 1)),

    INDEX idx_login_attempts_identifier_ip (identifier, request_ip, login_attempt_id),
    INDEX idx_login_attempts_user_id (user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
