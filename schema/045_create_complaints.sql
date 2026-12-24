-- 045_create_complaints.sql
-- ERD entity: COMPLAINT
-- ERD relationships: USER ||--o{ COMPLAINT "submits"
--                    USER |o--o{ COMPLAINT "is named in"
--                    ADMIN |o--o{ COMPLAINT "handles"
--
-- A complaint by one user about another. The columns match what the Complaints
-- pages already send and show (frontend/shared/complaints-mock.js), so Week 2
-- only swaps the data source. Who may complain about whom (RULES) and which
-- category fits which party (CATEGORIES) is checked in PHP.
--
--   complaint_ref    Shown to people, e.g. CP-000097. Set from complaint_id
--                    right after the INSERT, like rentals.rental_ref.
--   against_name     What the complainant typed. The form asks for a name, not
--                    an account, so it is always kept.
--   against_user_id  The account it was matched to; NULL until it is known. An
--                    admin can only suspend from a case once this is set.
--   related_ref      The reference as typed, e.g. RQ-000042.
--   rental_id ... maintenance_request_id
--                    The record related_ref was matched to, if any. They give
--                    the admin the related history, and the area manager the
--                    delivery and maintenance complaints of their area.
--   severity         Set by the admin; NULL = not assessed yet.
--   status           submitted     waiting for an admin
--                    under_review  being investigated
--                    escalated     needs a senior decision
--                    resolved      closed with an outcome (resolution)
--                    dismissed     closed without action (resolution says why)
--   handled_by       The admin who took the case.
--
-- Every change is also a row in complaint_actions (046).

CREATE TABLE complaints (
    complaint_id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    complaint_ref          VARCHAR(12)     NULL DEFAULT NULL,
    complainant_id         BIGINT UNSIGNED NOT NULL,
    against_role           ENUM(
                               'customer',
                               'renting_party',
                               'freelance_worker',
                               'maintenance_tech',
                               'delivery_personnel'
                           )               NOT NULL,
    against_name           VARCHAR(150)    NOT NULL,
    against_user_id        BIGINT UNSIGNED NULL DEFAULT NULL,
    category               ENUM(
                               'equipment_condition',
                               'damage_loss',
                               'payment',
                               'late_no_show',
                               'unsafe_conditions',
                               'conduct',
                               'policy_fraud',
                               'other'
                           )               NOT NULL,
    related_ref            VARCHAR(30)     NULL DEFAULT NULL,
    rental_id              BIGINT UNSIGNED NULL DEFAULT NULL,
    job_id                 BIGINT UNSIGNED NULL DEFAULT NULL,
    delivery_id            BIGINT UNSIGNED NULL DEFAULT NULL,
    maintenance_request_id BIGINT UNSIGNED NULL DEFAULT NULL,
    subject                VARCHAR(150)    NOT NULL,
    details                VARCHAR(2000)   NOT NULL,
    priority               ENUM(
                               'low',
                               'medium',
                               'high'
                           )               NOT NULL DEFAULT 'medium',
    severity               ENUM(
                               'low',
                               'medium',
                               'high',
                               'critical'
                           )               NULL DEFAULT NULL,
    status                 ENUM(
                               'submitted',
                               'under_review',
                               'escalated',
                               'resolved',
                               'dismissed'
                           )               NOT NULL DEFAULT 'submitted',
    handled_by             BIGINT UNSIGNED NULL DEFAULT NULL,
    resolution             VARCHAR(2000)   NULL DEFAULT NULL,
    closed_at              TIMESTAMP       NULL DEFAULT NULL,
    created_at             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                           ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT pk_complaints PRIMARY KEY (complaint_id),
    CONSTRAINT uq_complaints_complaint_ref UNIQUE (complaint_ref),
    CONSTRAINT fk_complaints_complainant_id FOREIGN KEY (complainant_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_complaints_against_user_id FOREIGN KEY (against_user_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_complaints_rental_id FOREIGN KEY (rental_id)
        REFERENCES rentals (rental_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_complaints_job_id FOREIGN KEY (job_id)
        REFERENCES jobs (job_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_complaints_delivery_id FOREIGN KEY (delivery_id)
        REFERENCES deliveries (delivery_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_complaints_maintenance_request_id FOREIGN KEY (maintenance_request_id)
        REFERENCES maintenance_requests (request_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_complaints_handled_by FOREIGN KEY (handled_by)
        REFERENCES admins (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    -- A closed case always records its outcome.
    CONSTRAINT chk_complaints_closed CHECK (
        status NOT IN ('resolved', 'dismissed')
        OR (resolution IS NOT NULL AND closed_at IS NOT NULL)
    ),

    INDEX idx_complaints_complainant_created (complainant_id, created_at),
    INDEX idx_complaints_against_user_id (against_user_id),
    INDEX idx_complaints_status_created (status, created_at),
    INDEX idx_complaints_rental_id (rental_id),
    INDEX idx_complaints_job_id (job_id),
    INDEX idx_complaints_delivery_id (delivery_id),
    INDEX idx_complaints_maintenance_request_id (maintenance_request_id),
    INDEX idx_complaints_handled_by (handled_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
