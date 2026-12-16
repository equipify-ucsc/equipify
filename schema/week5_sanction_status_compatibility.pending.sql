-- PENDING additive review fix. Apply AFTER week5_account_sanctions.pending.sql.
-- Preserve all prior pending/numbered files and all historical audit values.
-- Match existing users.account_status; no restoration/unban policy is added.
-- One-time DDL, implicit commits. Verified isolated tests only pending approval.
ALTER TABLE account_sanctions
    MODIFY previous_status ENUM('active','suspended','banned','deactivated') NOT NULL,
    MODIFY new_status ENUM('active','suspended','banned','deactivated') NOT NULL;
ALTER TABLE complaint_actions
    MODIFY previous_account_status ENUM('active','suspended','banned','deactivated') NULL,
    MODIFY new_account_status ENUM('active','suspended','banned','deactivated') NULL;
