-- 048_create_delivery_fee_rates.sql
-- ERD entity: DELIVERY_FEE_RATE
-- ERD relationship: ADMIN |o--o{ DELIVERY_FEE_RATE "sets"
--
-- What Equipify charges to deliver a rental, by the district it goes to. The
-- admin edits these on the Fees & Commission page (Week 3). PricingService
-- copies the fee onto the rental when it is requested, so a change here never
-- touches an existing booking.
--
--   same_district_fee_lkr   the equipment is already in that district
--   other_district_fee_lkr  it comes from any other district
--
-- The seeded amounts are PROPOSALS for the team to confirm: 15,000 is what the
-- Detailed and Confirm Request pages hard-code today, and 10,000 is a starting
-- point for a trip within one district.

CREATE TABLE delivery_fee_rates (
    district               VARCHAR(50)     NOT NULL,
    same_district_fee_lkr  DECIMAL(10,2)   NOT NULL,
    other_district_fee_lkr DECIMAL(10,2)   NOT NULL,
    updated_by             BIGINT UNSIGNED NULL DEFAULT NULL,
    updated_at             TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                           ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT pk_delivery_fee_rates PRIMARY KEY (district),
    CONSTRAINT fk_delivery_fee_rates_updated_by FOREIGN KEY (updated_by)
        REFERENCES admins (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_delivery_fee_rates_same CHECK (same_district_fee_lkr >= 0),
    CONSTRAINT chk_delivery_fee_rates_other CHECK (other_district_fee_lkr >= 0),

    INDEX idx_delivery_fee_rates_updated_by (updated_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO delivery_fee_rates (district, same_district_fee_lkr, other_district_fee_lkr) VALUES
    ('Ampara',       10000.00, 15000.00),
    ('Anuradhapura', 10000.00, 15000.00),
    ('Badulla',      10000.00, 15000.00),
    ('Batticaloa',   10000.00, 15000.00),
    ('Colombo',      10000.00, 15000.00),
    ('Galle',        10000.00, 15000.00),
    ('Gampaha',      10000.00, 15000.00),
    ('Hambantota',   10000.00, 15000.00),
    ('Jaffna',       10000.00, 15000.00),
    ('Kalutara',     10000.00, 15000.00),
    ('Kandy',        10000.00, 15000.00),
    ('Kegalle',      10000.00, 15000.00),
    ('Kilinochchi',  10000.00, 15000.00),
    ('Kurunegala',   10000.00, 15000.00),
    ('Mannar',       10000.00, 15000.00),
    ('Matale',       10000.00, 15000.00),
    ('Matara',       10000.00, 15000.00),
    ('Moneragala',   10000.00, 15000.00),
    ('Mullaitivu',   10000.00, 15000.00),
    ('Nuwara Eliya', 10000.00, 15000.00),
    ('Polonnaruwa',  10000.00, 15000.00),
    ('Puttalam',     10000.00, 15000.00),
    ('Ratnapura',    10000.00, 15000.00),
    ('Trincomalee',  10000.00, 15000.00),
    ('Vavuniya',     10000.00, 15000.00);
