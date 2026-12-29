-- 050_create_payments.sql
-- ERD entity: PAYMENT
-- ERD relationships: RENTAL |o--o{ PAYMENT "is paid by"
--                    JOB |o--o{ PAYMENT "is paid by"
--                    RENTAL_CHANGE_REQUEST |o--o{ PAYMENT "is paid by"
--                    USER ||--o{ PAYMENT "pays" / "earns"
--
-- One PayHere checkout. The row is created as pending when the checkout form
-- is built, and only the signed notify callback moves it on. The return page
-- never does. A new try after a failed or cancelled payment is a new row.
--
--   order_id            Sent to PayHere, e.g. PAY-000123. Set from payment_id
--                       right after the INSERT, like rentals.rental_ref.
--   purpose             rental     rental fee + delivery fee + deposit
--                       extension  the extra days of an approved extension
--                       late_fee   what built up while overdue
--                       job        a completed freelancer job
--   payer_id/payee_id   The customer, and the renting party or freelancer.
--   base_amount_lkr     The part the payee earns from (rental fee, extra days,
--                       late fee or job price). Commission applies to this only.
--   amount_lkr          What the customer is charged:
--                       base_amount_lkr + delivery_fee_lkr + deposit_lkr.
--   commission_pct      Copied from platform_settings, so a later change does
--                       not rewrite old payments.
--   payee_earning_lkr   base_amount_lkr - commission_lkr.
--   status              pending / paid / failed / cancelled / charged_back:
--                       PayHere status codes 0 / 2 / -2 / -1 / -3.
--   payhere_payment_id  PayHere's own id. UNIQUE, so one PayHere payment can
--                       never be recorded on two orders.
--
-- No card data is stored, not even the masked number PayHere sends.
--
-- The three item FKs are RESTRICT on update as well, because MariaDB refuses a
-- CHECK on a column whose foreign key cascades.

CREATE TABLE payments (
    payment_id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id            VARCHAR(20)     NULL DEFAULT NULL,
    purpose             ENUM(
                            'rental',
                            'extension',
                            'late_fee',
                            'job'
                        )               NOT NULL,
    rental_id           BIGINT UNSIGNED NULL DEFAULT NULL,
    change_request_id   BIGINT UNSIGNED NULL DEFAULT NULL,
    job_id              BIGINT UNSIGNED NULL DEFAULT NULL,
    payer_id            BIGINT UNSIGNED NOT NULL,
    payee_id            BIGINT UNSIGNED NOT NULL,
    base_amount_lkr     DECIMAL(10,2)   NOT NULL,
    delivery_fee_lkr    DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    deposit_lkr         DECIMAL(10,2)   NOT NULL DEFAULT 0.00,
    amount_lkr          DECIMAL(10,2)   NOT NULL,
    commission_pct      DECIMAL(5,2)    NOT NULL,
    commission_lkr      DECIMAL(10,2)   NOT NULL,
    payee_earning_lkr   DECIMAL(10,2)   NOT NULL,
    status              ENUM(
                            'pending',
                            'paid',
                            'failed',
                            'cancelled',
                            'charged_back'
                        )               NOT NULL DEFAULT 'pending',
    payhere_payment_id  VARCHAR(50)     NULL DEFAULT NULL,
    payhere_method      VARCHAR(20)     NULL DEFAULT NULL,
    payhere_status_code TINYINT         NULL DEFAULT NULL,
    payhere_message     VARCHAR(255)    NULL DEFAULT NULL,
    paid_at             TIMESTAMP       NULL DEFAULT NULL,
    created_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                        ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT pk_payments PRIMARY KEY (payment_id),
    CONSTRAINT uq_payments_order_id UNIQUE (order_id),
    CONSTRAINT uq_payments_payhere_payment_id UNIQUE (payhere_payment_id),
    CONSTRAINT fk_payments_rental_id FOREIGN KEY (rental_id)
        REFERENCES rentals (rental_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_payments_change_request_id FOREIGN KEY (change_request_id)
        REFERENCES rental_change_requests (change_request_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_payments_job_id FOREIGN KEY (job_id)
        REFERENCES jobs (job_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_payments_payer_id FOREIGN KEY (payer_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_payments_payee_id FOREIGN KEY (payee_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_payments_item CHECK (
           (purpose IN ('rental', 'late_fee') AND rental_id IS NOT NULL
                                              AND change_request_id IS NULL AND job_id IS NULL)
        OR (purpose = 'extension'             AND rental_id IS NOT NULL
                                              AND change_request_id IS NOT NULL AND job_id IS NULL)
        OR (purpose = 'job'                   AND job_id IS NOT NULL
                                              AND rental_id IS NULL AND change_request_id IS NULL)
    ),
    CONSTRAINT chk_payments_parts CHECK (
        base_amount_lkr >= 0 AND delivery_fee_lkr >= 0 AND deposit_lkr >= 0
        AND (purpose = 'rental' OR (delivery_fee_lkr = 0 AND deposit_lkr = 0))
    ),
    CONSTRAINT chk_payments_amount_lkr CHECK (
        amount_lkr > 0 AND amount_lkr = base_amount_lkr + delivery_fee_lkr + deposit_lkr
    ),
    CONSTRAINT chk_payments_commission CHECK (
        commission_pct BETWEEN 0 AND 100
        AND commission_lkr BETWEEN 0 AND base_amount_lkr
        AND payee_earning_lkr = base_amount_lkr - commission_lkr
    ),
    -- A paid row always records when, and PayHere's id for it.
    CONSTRAINT chk_payments_paid CHECK (
        status <> 'paid' OR (paid_at IS NOT NULL AND payhere_payment_id IS NOT NULL)
    ),

    INDEX idx_payments_rental_id (rental_id),
    INDEX idx_payments_change_request_id (change_request_id),
    INDEX idx_payments_job_id (job_id),
    INDEX idx_payments_payer_created (payer_id, created_at),
    INDEX idx_payments_payee_created (payee_id, created_at),
    INDEX idx_payments_status_paid_at (status, paid_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
