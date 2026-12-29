-- 049_create_platform_settings.sql
-- ERD entity: PLATFORM_SETTING
-- ERD relationship: ADMIN |o--o{ PLATFORM_SETTING "sets"
--
-- The numbers an admin can change without a code change, one row each. All of
-- them are plain numbers, so setting_value is a DECIMAL and PHP casts it. The
-- keys are fixed by the code: the admin edits values, never adds rows.
--
--   rental_commission_pct       Taken from the renting party's rental fee.
--   job_commission_pct          Taken from the freelance worker's job price.
--   late_fee_pct_of_daily_rate  Charged per unit for each day overdue; 150
--                               means one and a half times the daily rate.
--   min_lead_days               start_date >= today + this.
--   return_grace_hours          active -> overdue this long after end_date.
--   overdue_block_days          Days overdue before the customer cannot place
--                               new rentals.
--   overdue_capture_days        Days overdue before an admin may capture the
--                               deposit and suspend the customer.
--
-- 8% is the fee the freelancer invoice page already shows. The rental
-- commission and the late fee are PROPOSALS for the team to confirm; the rest
-- come from the plan and docs/rental-api-contract.md.

CREATE TABLE platform_settings (
    setting_key   VARCHAR(50)     NOT NULL,
    setting_value DECIMAL(10,2)   NOT NULL,
    description   VARCHAR(255)    NOT NULL,
    updated_by    BIGINT UNSIGNED NULL DEFAULT NULL,
    updated_at    TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                  ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT pk_platform_settings PRIMARY KEY (setting_key),
    CONSTRAINT fk_platform_settings_updated_by FOREIGN KEY (updated_by)
        REFERENCES admins (user_id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_platform_settings_setting_value CHECK (setting_value >= 0),
    CONSTRAINT chk_platform_settings_commission CHECK (
        setting_key NOT IN ('rental_commission_pct', 'job_commission_pct')
        OR setting_value <= 100
    ),

    INDEX idx_platform_settings_updated_by (updated_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO platform_settings (setting_key, setting_value, description) VALUES
    ('rental_commission_pct',        8.00, 'Commission on the rental fee, % (paid by the renting party)'),
    ('job_commission_pct',           8.00, 'Commission on a job price, % (paid by the freelance worker)'),
    ('late_fee_pct_of_daily_rate', 150.00, 'Late fee per unit per day overdue, % of the daily rate'),
    ('min_lead_days',                4.00, 'Earliest start date, days from today'),
    ('return_grace_hours',          24.00, 'Hours after the end date before a rental is overdue'),
    ('overdue_block_days',           3.00, 'Days overdue before new rentals are blocked'),
    ('overdue_capture_days',         7.00, 'Days overdue before the deposit can be captured');
