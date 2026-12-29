-- 052_create_deposit_ledger.sql
-- ERD entity: DEPOSIT_LEDGER_ENTRY
-- ERD relationships: RENTAL ||--o{ DEPOSIT_LEDGER_ENTRY "holds money in"
--                    PAYMENT |o--o{ DEPOSIT_LEDGER_ENTRY "funds"
--                    DAMAGE_CLAIM |o--o{ DEPOSIT_LEDGER_ENTRY "is settled by"
--
-- Every movement of a rental's deposit. Rows are only ever added; a mistake is
-- corrected with another entry. What is still held for a rental is
--     SUM(hold) - SUM(release) - SUM(capture)
-- and must never go below zero. PHP checks that with the rental row locked.
--
--   entry_type    hold     the deposit came in with the rental payment
--                 release  given back to the customer
--                 capture  paid to the renting party (damage claim, or 7 days
--                          overdue)
--   amount_lkr    Always positive; entry_type gives the direction.
--   recipient_id  Who the money goes to: the customer for a release, the
--                 renting party for a capture. NULL for a hold.
--   claim_id      The damage claim a settlement belongs to, if any.
--   created_by    NULL = the system (payment callback, clean return).

CREATE TABLE deposit_ledger (
    entry_id     BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    rental_id    BIGINT UNSIGNED NOT NULL,
    payment_id   BIGINT UNSIGNED NULL DEFAULT NULL,
    claim_id     BIGINT UNSIGNED NULL DEFAULT NULL,
    entry_type   ENUM(
                     'hold',
                     'release',
                     'capture'
                 )               NOT NULL,
    amount_lkr   DECIMAL(10,2)   NOT NULL,
    recipient_id BIGINT UNSIGNED NULL DEFAULT NULL,
    note         VARCHAR(500)    NULL DEFAULT NULL,
    created_by   BIGINT UNSIGNED NULL DEFAULT NULL,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_deposit_ledger PRIMARY KEY (entry_id),
    CONSTRAINT fk_deposit_ledger_rental_id FOREIGN KEY (rental_id)
        REFERENCES rentals (rental_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_deposit_ledger_payment_id FOREIGN KEY (payment_id)
        REFERENCES payments (payment_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_deposit_ledger_claim_id FOREIGN KEY (claim_id)
        REFERENCES damage_claims (claim_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_deposit_ledger_recipient_id FOREIGN KEY (recipient_id)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE RESTRICT,
    CONSTRAINT fk_deposit_ledger_created_by FOREIGN KEY (created_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_deposit_ledger_amount_lkr CHECK (amount_lkr > 0),
    -- A hold names its payment; money going out names who gets it.
    CONSTRAINT chk_deposit_ledger_entry CHECK (
           (entry_type = 'hold' AND payment_id IS NOT NULL AND recipient_id IS NULL)
        OR (entry_type IN ('release', 'capture') AND recipient_id IS NOT NULL)
    ),

    INDEX idx_deposit_ledger_rental_created (rental_id, created_at),
    INDEX idx_deposit_ledger_payment_id (payment_id),
    INDEX idx_deposit_ledger_claim_id (claim_id),
    INDEX idx_deposit_ledger_recipient_id (recipient_id),
    INDEX idx_deposit_ledger_created_by (created_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
