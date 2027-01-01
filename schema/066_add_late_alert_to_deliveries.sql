-- 066_add_late_alert_to_deliveries.sql
-- The area managers are told once when a trip is not finished by the end of its
-- time window (DeliveryService::alertLate).
--
--   late_alerted_at  When they were told. NULL = not late, or nobody has been
--                    told yet. Planning the trip again gives it a new window, so
--                    that clears it.

ALTER TABLE deliveries
    ADD COLUMN late_alerted_at TIMESTAMP NULL DEFAULT NULL AFTER scheduled_end_at;
