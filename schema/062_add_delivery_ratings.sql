-- 062_add_delivery_ratings.sql
-- Customers and delivery personnel rate each other after a delivery (055,
-- context 'delivery'), but neither subtype table had a place for the average.
--
--   delivery_personnel  like renting_parties (005) and freelance_workers (006)
--   customers           a third source next to the two from 004
--
-- ReviewService keeps them in step with `reviews`.

ALTER TABLE delivery_personnel
    ADD COLUMN avg_rating   DECIMAL(3,2) NOT NULL DEFAULT 0.00 AFTER vehicle_type,
    ADD COLUMN rating_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER avg_rating,
    ADD CONSTRAINT chk_delivery_personnel_avg_rating CHECK (avg_rating BETWEEN 0 AND 5);

ALTER TABLE customers
    ADD COLUMN delivery_avg_rating   DECIMAL(3,2) NOT NULL DEFAULT 0.00 AFTER renting_party_rating_count,
    ADD COLUMN delivery_rating_count INT UNSIGNED NOT NULL DEFAULT 0 AFTER delivery_avg_rating,
    ADD CONSTRAINT chk_customers_delivery_avg_rating CHECK (delivery_avg_rating BETWEEN 0 AND 5);
