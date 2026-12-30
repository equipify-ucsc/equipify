-- Apply once after the numbered migrations and week4_delivery_personnel_assignment.
ALTER TABLE maintenance_requests ADD assignment_version INT UNSIGNED NOT NULL DEFAULT 0;
ALTER TABLE deliveries
    ADD return_rental_id BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY uq_return_rental (return_rental_id),
    ADD FOREIGN KEY (return_rental_id) REFERENCES rentals(rental_id),
    MODIFY status ENUM('pending','assigned','in_transit','delivered','cancelled','failed') NOT NULL DEFAULT 'pending';
ALTER TABLE delivery_actions
    MODIFY previous_status ENUM('pending','assigned','in_transit','delivered','cancelled','failed') NULL,
    MODIFY new_status ENUM('pending','assigned','in_transit','delivered','cancelled','failed') NOT NULL;
ALTER TABLE complaints
    ADD review_area_id BIGINT UNSIGNED NULL,
    ADD FOREIGN KEY (review_area_id) REFERENCES areas(area_id);
