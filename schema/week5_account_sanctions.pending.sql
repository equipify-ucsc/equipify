-- PENDING one-time extension. Requires base users/complaints/actions and Prompt 2,
-- then Prompt 3 extensions. No production numbering until manifest conflicts resolved.
-- Isolated test databases only. DDL implicitly commits. No historical backfill.
CREATE TABLE account_sanctions (
    sanction_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    target_user_id BIGINT UNSIGNED NOT NULL,
    complaint_id BIGINT UNSIGNED NULL,
    actor_user_id BIGINT UNSIGNED NOT NULL,
    action_type ENUM('suspend','ban') NOT NULL,
    previous_status ENUM('active','suspended','banned') NOT NULL,
    new_status ENUM('active','suspended','banned') NOT NULL,
    reason VARCHAR(255) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_sanctions_target FOREIGN KEY(target_user_id) REFERENCES users(user_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_sanctions_actor FOREIGN KEY(actor_user_id) REFERENCES users(user_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_sanctions_complaint FOREIGN KEY(complaint_id) REFERENCES complaints(complaint_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
    INDEX idx_sanctions_target_created(target_user_id,created_at,sanction_id),
    INDEX idx_sanctions_complaint_created(complaint_id,created_at,sanction_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE complaint_actions
    ADD sanction_id BIGINT UNSIGNED NULL,
    ADD previous_account_status ENUM('active','suspended','banned') NULL,
    ADD new_account_status ENUM('active','suspended','banned') NULL,
    ADD UNIQUE INDEX uq_complaint_action_sanction(sanction_id),
    ADD CONSTRAINT fk_complaint_action_sanction FOREIGN KEY(sanction_id) REFERENCES account_sanctions(sanction_id) ON DELETE RESTRICT ON UPDATE RESTRICT;

-- Application exposes inserts/reads only; database rejects history rewrites as well.
CREATE TRIGGER account_sanctions_no_update BEFORE UPDATE ON account_sanctions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sanction history is append-only';
CREATE TRIGGER account_sanctions_no_delete BEFORE DELETE ON account_sanctions FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT='Sanction history is append-only';
