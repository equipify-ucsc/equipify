-- 044_create_delivery_status_log.sql
-- ERD entity: DELIVERY_STATUS_LOG
-- ERD relationships: DELIVERY ||--o{ DELIVERY_STATUS_LOG "has history"
--                    USER |o--o{ DELIVERY_STATUS_LOG "changes"
--
-- One row for every status change of a delivery, written in the same
-- transaction as the change. Same pattern as rental_status_log (033): rows are
-- only ever added.
--
--   from_status  NULL on the first row (the trip being created). Equal to
--                to_status when an assigned trip is given to someone else.
--   changed_by   NULL = the system (created by the payment callback).
--   note         The failure or cancel reason, or who it was reassigned from.
--
-- The two ENUMs must list exactly the same values as deliveries.status (043).

CREATE TABLE delivery_status_log (
    log_id      BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    delivery_id BIGINT UNSIGNED NOT NULL,
    from_status ENUM(
                    'pending',
                    'assigned',
                    'picked_up',
                    'in_transit',
                    'delivered',
                    'failed',
                    'cancelled'
                )               NULL DEFAULT NULL,
    to_status   ENUM(
                    'pending',
                    'assigned',
                    'picked_up',
                    'in_transit',
                    'delivered',
                    'failed',
                    'cancelled'
                )               NOT NULL,
    changed_by  BIGINT UNSIGNED NULL DEFAULT NULL,
    note        VARCHAR(255)    NULL DEFAULT NULL,
    created_at  TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    CONSTRAINT pk_delivery_status_log PRIMARY KEY (log_id),
    CONSTRAINT fk_delivery_status_log_delivery_id FOREIGN KEY (delivery_id)
        REFERENCES deliveries (delivery_id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_delivery_status_log_changed_by FOREIGN KEY (changed_by)
        REFERENCES users (user_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,

    INDEX idx_delivery_status_log_delivery_created (delivery_id, created_at),
    INDEX idx_delivery_status_log_changed_by (changed_by)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
