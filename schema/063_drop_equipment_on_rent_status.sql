-- 063_drop_equipment_on_rent_status.sql
-- "On rent" was a status the renting party set by hand, so it said nothing about
-- which dates a listing is free on, and a listing left on it counted as never
-- free. AvailabilityService now works it out from the rentals, and the status
-- only says what the owner decides:
--
--   available    customers can ask for it, on any dates with units free
--   maintenance  shown, but cannot be rented
--   retired      hidden everywhere, kept for history
--
-- A listing that was marked on_rent becomes available: its rentals already hold
-- the units they use.

UPDATE equipment SET status = 'available' WHERE status = 'on_rent';

ALTER TABLE equipment
    MODIFY COLUMN status ENUM(
                      'available',
                      'maintenance',
                      'retired'
                  )         NOT NULL DEFAULT 'available';
