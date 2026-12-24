-- 042_add_area_id_to_staff.sql
-- Links area managers, delivery personnel and technicians to one area each
-- (the column 009_create_delivery_personnel.sql left for later).
--
-- NULL = not assigned yet. Every existing row starts that way, and so does
-- everyone registered before the area screens exist (Week 2): no area is
-- guessed from a person's district. Until then the lists stay scoped by
-- registered_by, exactly as they are now.

ALTER TABLE area_managers
    ADD COLUMN area_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER user_id,
    ADD INDEX idx_area_managers_area_id (area_id),
    ADD CONSTRAINT fk_area_managers_area_id FOREIGN KEY (area_id)
        REFERENCES areas (area_id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE delivery_personnel
    ADD COLUMN area_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER user_id,
    ADD INDEX idx_delivery_personnel_area_id (area_id),
    ADD CONSTRAINT fk_delivery_personnel_area_id FOREIGN KEY (area_id)
        REFERENCES areas (area_id)
        ON DELETE RESTRICT ON UPDATE CASCADE;

ALTER TABLE maintenance_techs
    ADD COLUMN area_id BIGINT UNSIGNED NULL DEFAULT NULL AFTER user_id,
    ADD INDEX idx_maintenance_techs_area_id (area_id),
    ADD CONSTRAINT fk_maintenance_techs_area_id FOREIGN KEY (area_id)
        REFERENCES areas (area_id)
        ON DELETE RESTRICT ON UPDATE CASCADE;
