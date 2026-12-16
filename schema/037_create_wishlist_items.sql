-- Approved proposal B. One-time install; isolated validation is not deployment approval.
CREATE TABLE wishlist_items (
 customer_id BIGINT UNSIGNED NOT NULL,
 equipment_id BIGINT UNSIGNED NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY(customer_id,equipment_id),
 INDEX idx_wishlist_equipment(equipment_id),
 CONSTRAINT fk_wishlist_customer FOREIGN KEY(customer_id) REFERENCES customers(user_id) ON DELETE RESTRICT ON UPDATE RESTRICT,
 CONSTRAINT fk_wishlist_equipment FOREIGN KEY(equipment_id) REFERENCES equipment(equipment_id) ON DELETE RESTRICT ON UPDATE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
