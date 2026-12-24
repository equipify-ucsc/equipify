-- 041_create_areas.sql
-- ERD entity: AREA
-- ERD relationships: AREA ||--o{ AREA_MANAGER "is run by"
--                    AREA ||--o{ DELIVERY_PERSONNEL "is served by"
--                    AREA ||--o{ MAINTENANCE_TECH "is served by"
--
-- An operational region that an admin defines and gives a manager to. An area
-- is not the same thing as a district: one area can cover several.
--
--   is_active  0 hides the area from new assignments. Areas are deactivated,
--              never deleted, because staff and deliveries point at them.

CREATE TABLE areas (
    area_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name         VARCHAR(100)    NOT NULL,
    description  TEXT            NULL DEFAULT NULL,
    is_active    TINYINT(1)      NOT NULL DEFAULT 1,
    created_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                 ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT pk_areas PRIMARY KEY (area_id),
    CONSTRAINT uq_areas_name UNIQUE (name),
    CONSTRAINT chk_areas_is_active CHECK (is_active IN (0, 1))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
