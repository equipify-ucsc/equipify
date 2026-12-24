-- 043_create_deliveries.sql
-- ERD entity: DELIVERY
-- ERD relationships: RENTAL ||--o{ DELIVERY "is moved by"
--                    AREA |o--o{ DELIVERY "handles"
--                    VEHICLE |o--o{ DELIVERY "carries"
--                    DELIVERY_PERSONNEL |o--o{ DELIVERY "drives"
--                    AREA_MANAGER |o--o{ DELIVERY "assigns"
--
-- One trip Equipify makes for a rental. DeliveryModel::createFromRental() adds
-- the outbound trip when a platform_delivery rental is paid; choosing
-- platform_return adds the return trip.
--
--   delivery_ref     Shown to people, e.g. DL-000123. Set from delivery_id
--                    right after the INSERT, like rentals.rental_ref.
--   trip_type        outbound  renting party -> customer
--                    return    customer -> renting party
--                    One of each per rental (uq_deliveries_rental_trip), so a
--                    payment callback received twice cannot dispatch twice. A
--                    failed or cancelled trip is reopened, not duplicated.
--   area_id          The area that dispatches it. NULL = not routed to an area
--                    yet; an admin has to pick one.
--   *_address / *_district / contact_*
--                    Copied from the rental and the listing when the trip is
--                    created, so later edits do not move a booked delivery.
--   scheduled_at / scheduled_end_at
--                    The time window. A vehicle or person is free when none of
--                    their assigned, picked_up or in_transit trips overlaps it.
--   status           pending     waiting for the area manager
--                    assigned    vehicle and person chosen
--                    picked_up   loaded
--                    in_transit  on the road
--                    delivered   handed over with the customer's code
--                    failed      could not be completed (failure_reason)
--                    cancelled   called off (cancel_reason)
--                    "Late" is worked out from scheduled_end_at, not a status.
--   assigned_by      The area manager who made the latest assignment.
--   *_at             When the trip entered that status, NULL until it does.
--
-- Rule the PHP layer enforces, not the schema (see 030 for why): a trip that
-- is assigned or later has both vehicle_id and delivery_personnel_id.
--
-- vehicle_id is ON DELETE RESTRICT, as 013_create_vehicles.sql requires, so
-- VehicleController::destroy() retires a vehicle that has delivery history.

CREATE TABLE deliveries (
    delivery_id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    delivery_ref          VARCHAR(12)     NULL DEFAULT NULL,
    rental_id             BIGINT UNSIGNED NOT NULL,
    trip_type             ENUM(
                              'outbound',
                              'return'
                          )               NOT NULL,
    area_id               BIGINT UNSIGNED NULL DEFAULT NULL,
    pickup_address        VARCHAR(255)    NOT NULL,
    pickup_district       VARCHAR(50)     NOT NULL,
    dropoff_address       VARCHAR(255)    NOT NULL,
    dropoff_district      VARCHAR(50)     NOT NULL,
    contact_name          VARCHAR(150)    NOT NULL,
    contact_phone         VARCHAR(20)     NOT NULL,
    scheduled_at          DATETIME        NULL DEFAULT NULL,
    scheduled_end_at      DATETIME        NULL DEFAULT NULL,
    vehicle_id            BIGINT UNSIGNED NULL DEFAULT NULL,
    delivery_personnel_id BIGINT UNSIGNED NULL DEFAULT NULL,
    assigned_by           BIGINT UNSIGNED NULL DEFAULT NULL,
    status                ENUM(
                              'pending',
                              'assigned',
                              'picked_up',
                              'in_transit',
                              'delivered',
                              'failed',
                              'cancelled'
                          )               NOT NULL DEFAULT 'pending',
    failure_reason        VARCHAR(255)    NULL DEFAULT NULL,
    cancel_reason         VARCHAR(255)    NULL DEFAULT NULL,
    assigned_at           TIMESTAMP       NULL DEFAULT NULL,
    picked_up_at          TIMESTAMP       NULL DEFAULT NULL,
    in_transit_at         TIMESTAMP       NULL DEFAULT NULL,
    delivered_at          TIMESTAMP       NULL DEFAULT NULL,
    failed_at             TIMESTAMP       NULL DEFAULT NULL,
    cancelled_at          TIMESTAMP       NULL DEFAULT NULL,
    created_at            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at            TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP
                                          ON UPDATE CURRENT_TIMESTAMP,

    CONSTRAINT pk_deliveries PRIMARY KEY (delivery_id),
    CONSTRAINT uq_deliveries_delivery_ref UNIQUE (delivery_ref),
    CONSTRAINT uq_deliveries_rental_trip UNIQUE (rental_id, trip_type),
    CONSTRAINT fk_deliveries_rental_id FOREIGN KEY (rental_id)
        REFERENCES rentals (rental_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_deliveries_area_id FOREIGN KEY (area_id)
        REFERENCES areas (area_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_deliveries_vehicle_id FOREIGN KEY (vehicle_id)
        REFERENCES vehicles (vehicle_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_deliveries_delivery_personnel_id FOREIGN KEY (delivery_personnel_id)
        REFERENCES delivery_personnel (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_deliveries_assigned_by FOREIGN KEY (assigned_by)
        REFERENCES area_managers (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_deliveries_window CHECK (
        scheduled_end_at IS NULL
        OR (scheduled_at IS NOT NULL AND scheduled_end_at > scheduled_at)
    ),

    INDEX idx_deliveries_area_status (area_id, status, scheduled_at),
    INDEX idx_deliveries_vehicle_window (vehicle_id, scheduled_at, scheduled_end_at),
    INDEX idx_deliveries_personnel_window (delivery_personnel_id, scheduled_at, scheduled_end_at),
    INDEX idx_deliveries_assigned_by (assigned_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
