-- 051_create_invoices.sql
-- ERD entity: INVOICE
-- ERD relationships: PAYMENT ||--o{ INVOICE "is documented by"
--                    USER ||--o{ INVOICE "receives"
--
-- The numbered document for a paid payment, created in the same transaction
-- that marks it paid. Each payment has up to two, because the two sides see
-- different amounts:
--
--   audience  payer  the customer's invoice: what they were charged
--             payee  the renting party's or freelancer's statement: the base
--                    amount, less commission
--
--   invoice_no  e.g. INV-000123. Set from invoice_id right after the INSERT,
--               like rentals.rental_ref.
--   total_lkr   The bottom line for that audience (payments.amount_lkr or
--               payments.payee_earning_lkr). The lines above it are read from
--               the payment, whose amounts never change.
--
-- uq_invoices_payment_audience also makes a repeated PayHere callback safe:
-- the second INSERT cannot create another invoice.

CREATE TABLE invoices (
    invoice_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    invoice_no VARCHAR(12)     NULL DEFAULT NULL,
    payment_id BIGINT UNSIGNED NOT NULL,
    audience   ENUM(
                   'payer',
                   'payee'
               )               NOT NULL,
    issued_to  BIGINT UNSIGNED NOT NULL,
    total_lkr  DECIMAL(10,2)   NOT NULL,
    issued_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_invoices PRIMARY KEY (invoice_id),
    CONSTRAINT uq_invoices_invoice_no UNIQUE (invoice_no),
    CONSTRAINT uq_invoices_payment_audience UNIQUE (payment_id, audience),
    CONSTRAINT fk_invoices_payment_id FOREIGN KEY (payment_id)
        REFERENCES payments (payment_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_invoices_issued_to FOREIGN KEY (issued_to)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_invoices_total_lkr CHECK (total_lkr >= 0),

    INDEX idx_invoices_issued_to_issued_at (issued_to, issued_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
