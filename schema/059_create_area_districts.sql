-- 059_create_area_districts.sql
-- ERD entity: AREA_DISTRICT
-- ERD relationship: AREA ||--o{ AREA_DISTRICT "covers"
--
-- Which districts an area covers, set by an admin. It is what routes a new
-- delivery to an area manager: the area that covers the pickup district
-- dispatches the trip (deliveries.area_id, 043).
--
-- district is the primary key, so a district belongs to one area at most and a
-- delivery can never have two. A district without a row is not served yet:
-- its deliveries wait with area_id NULL until an admin adds it to an area.
-- Deactivating an area removes its rows, so another area can take them over.

CREATE TABLE area_districts (
    district VARCHAR(50)     NOT NULL,
    area_id  BIGINT UNSIGNED NOT NULL,

    CONSTRAINT pk_area_districts PRIMARY KEY (district),
    CONSTRAINT fk_area_districts_area_id FOREIGN KEY (area_id)
        REFERENCES areas (area_id)
        ON DELETE CASCADE ON UPDATE CASCADE,

    INDEX idx_area_districts_area_id (area_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
