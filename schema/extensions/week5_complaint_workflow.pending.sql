-- PENDING, unnumbered, one-time. Apply AFTER week5_complaint_classification.pending.sql
-- and base 031/032. Isolated tests only until migration manifest/rollout approval.
-- DDL implicitly commits; preserve historical rows and NULL unknown outcomes.
ALTER TABLE complaints
    MODIFY status ENUM('open','under_review','resolved','dismissed','escalated') NOT NULL DEFAULT 'open',
    ADD resolution_outcome TEXT NULL,
    ADD resolved_by BIGINT UNSIGNED NULL,
    ADD resolved_at TIMESTAMP NULL DEFAULT NULL,
    ADD dismissal_reason TEXT NULL,
    ADD dismissed_by BIGINT UNSIGNED NULL,
    ADD dismissed_at TIMESTAMP NULL DEFAULT NULL,
    ADD escalation_reason TEXT NULL,
    ADD escalated_by BIGINT UNSIGNED NULL,
    ADD escalated_at TIMESTAMP NULL DEFAULT NULL;

ALTER TABLE complaint_actions
    MODIFY previous_status ENUM('open','under_review','resolved','dismissed','escalated') NULL DEFAULT NULL,
    MODIFY new_status ENUM('open','under_review','resolved','dismissed','escalated') NULL DEFAULT NULL,
    ADD workflow_reason TEXT NULL;
