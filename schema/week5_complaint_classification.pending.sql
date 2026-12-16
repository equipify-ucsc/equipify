-- PENDING: no production migration number assigned. Requires an agreed manifest.
-- Apply ONCE after 031/032, ONLY to isolated test databases during Prompt 2.
-- DDL auto-commits. No historical classification is inferred or backfilled.
ALTER TABLE complaints
    ADD COLUMN severity ENUM('low','medium','high','critical') NULL DEFAULT NULL,
    ADD COLUMN priority ENUM('P1','P2','P3','P4') NULL DEFAULT NULL,
    ADD COLUMN complaint_version INT UNSIGNED NOT NULL DEFAULT 0,
    ADD INDEX idx_complaints_priority_created (priority, created_at, complaint_id),
    ADD INDEX idx_complaints_severity_created (severity, created_at, complaint_id);

ALTER TABLE complaint_actions
    ADD COLUMN previous_severity ENUM('low','medium','high','critical') NULL DEFAULT NULL,
    ADD COLUMN new_severity ENUM('low','medium','high','critical') NULL DEFAULT NULL,
    ADD COLUMN previous_priority ENUM('P1','P2','P3','P4') NULL DEFAULT NULL,
    ADD COLUMN new_priority ENUM('P1','P2','P3','P4') NULL DEFAULT NULL;
