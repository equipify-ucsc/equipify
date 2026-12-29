-- 060_add_profile_to_delivery_personnel.sql
-- The three things a delivery person tells about themselves on their Profile
-- page. They came from backend/fixtures/profile-extras.json until now. The
-- first two match maintenance_techs (008).
--
--   vehicle_type  What they usually drive, in their own words. Free text, not
--                 vehicles.vehicle_type: the vehicle of a trip is chosen by the
--                 area manager for each delivery.
--
-- NULL = not filled in yet, which is how every existing row starts.

ALTER TABLE delivery_personnel
    ADD COLUMN bio              TEXT         NULL DEFAULT NULL AFTER license_expiry,
    ADD COLUMN years_experience INT UNSIGNED NULL DEFAULT NULL AFTER bio,
    ADD COLUMN vehicle_type     VARCHAR(100) NULL DEFAULT NULL AFTER years_experience;
