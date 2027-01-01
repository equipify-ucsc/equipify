-- 065_place_staff_and_vehicles_in_areas.sql
-- ERD relationship: AREA |o--o{ VEHICLE "has"
--
-- Delivery personnel, technicians and vehicles belong to an area, and every
-- manager of that area works with them. Until now a manager only saw the ones
-- they had added themselves (registered_by, managed_by), which stay as a record
-- of who did.
--
--   area_id  NULL = not placed yet: only the manager who added them sees them.
--            They are placed when that manager is given an area
--            (AreaService::assignManager). After that they stay in the area, also
--            when the manager moves to another one.

ALTER TABLE vehicles
    ADD COLUMN area_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER managed_by,
    ADD INDEX idx_vehicles_area_id (area_id),
    ADD CONSTRAINT fk_vehicles_area_id FOREIGN KEY (area_id)
        REFERENCES areas (area_id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

-- Everything there is starts in the area of the manager who added it.
UPDATE vehicles v
  JOIN area_managers am ON am.user_id = v.managed_by
   SET v.area_id = am.area_id;
UPDATE delivery_personnel dp
  JOIN area_managers am ON am.user_id = dp.registered_by
   SET dp.area_id = am.area_id
 WHERE dp.area_id IS NULL;
UPDATE maintenance_techs mt
  JOIN area_managers am ON am.user_id = mt.registered_by
   SET mt.area_id = am.area_id
 WHERE mt.area_id IS NULL;
