-- schema/dump/demo_full.sql
-- Demo data for the whole platform: one ready-to-use account for every role
-- plus a few equipment listings and rentals in most states. Every
-- week adds the rows its module needs (rentals in each state, deliveries,
-- reviews, ...) so that by Week 10 a fresh database shows every page with
-- something on it.
--
-- Like jobs_and_bids.sql this is DEMO data, not schema and not reference
-- data: nothing in the application depends on it, it is not part of the
-- numbered build, and a clean deployment skips it. Run it by hand after the
-- migrations:
--
--     "/c/xampp/mysql/bin/mysql.exe" -u root equipify < schema/dump/demo_full.sql
--
-- It needs every migration up to 065_place_staff_and_vehicles_in_areas.sql applied.
--
-- Every account below uses the same password: Demo2026
--
--     Admin               demo.admin@equipify.test
--     Area manager        demo.areamanager@equipify.test   (registered by the demo admin)
--     Delivery personnel  demo.delivery@equipify.test      (registered by the demo area manager)
--     Technician          demo.technician@equipify.test    (registered by the demo area manager)
--     Customer            demo.customer@equipify.test
--     Renting party       demo.rentingparty@equipify.test  (verified, owns the listings below)
--     Freelance worker    demo.freelancer@equipify.test    (verified, so it can bid)
--
-- Re-running the file is safe: section 0 deletes exactly these accounts, the
-- listings the demo renting party owns and every rental that involves either,
-- before creating them again. No other account is read or written. The deletes
-- run in foreign-key order, because several FKs are ON DELETE RESTRICT:
-- complaints before the work they are about, ledger entries and invoices before their payment, reviews before their work,
-- payments before their change request, damage claims, agreements, deliveries, condition checks and codes before their rental, rentals
-- before their listing and customer, listings before their owner, staff and
-- vehicles before the area manager who registered them, the area manager before
-- the admin.
--
-- The area manager and the staff belong to one demo area, 'Demo Western Area'.

SET NAMES utf8mb4;

-- ----------------------------------------------------------------------
-- 0. Clean up a previous run of this file.

SET @old_rp = (SELECT user_id FROM users WHERE email = 'demo.rentingparty@equipify.test');
SET @old_cust = (SELECT user_id FROM users WHERE email = 'demo.customer@equipify.test');

-- Complaints they filed or are named in, with their history (ON DELETE CASCADE).
-- One between two other people stays, without what the demo admin did to it.
DELETE c FROM complaints c
  JOIN users u ON u.user_id IN (c.complainant_id, c.against_user_id)
 WHERE u.email LIKE 'demo.%@equipify.test';
DELETE a FROM complaint_actions a
  JOIN users u ON u.user_id = a.actor_id
 WHERE u.email = 'demo.admin@equipify.test';
UPDATE complaints SET handled_by = NULL
 WHERE handled_by = (SELECT user_id FROM users WHERE email = 'demo.admin@equipify.test');

-- Everything they paid or earned: ledger entries and invoices point at their payment.
DELETE l FROM deposit_ledger l
  JOIN rentals r   ON r.rental_id = l.rental_id
  JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @old_cust OR e.owner_id = @old_rp;
DELETE i FROM invoices i
  JOIN payments p ON p.payment_id = i.payment_id
 WHERE p.payer_id = @old_cust OR p.payee_id = @old_rp;
DELETE FROM payments WHERE payer_id = @old_cust OR payee_id = @old_rp;

-- Everything they were rated for, and the customer's jobs with their bids.
DELETE v FROM reviews v
  LEFT JOIN deliveries d ON d.delivery_id = v.delivery_id
  LEFT JOIN rentals r    ON r.rental_id = COALESCE(v.rental_id, d.rental_id)
  LEFT JOIN equipment e  ON e.equipment_id = r.equipment_id
  LEFT JOIN jobs j       ON j.job_id = v.job_id
 WHERE r.customer_id = @old_cust OR e.owner_id = @old_rp OR j.customer_id = @old_cust;
DELETE FROM jobs WHERE customer_id = @old_cust;

DELETE c FROM rental_change_requests c
  JOIN rentals r   ON r.rental_id = c.rental_id
  JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @old_cust OR e.owner_id = @old_rp;

DELETE c FROM damage_claims c
  JOIN rentals r   ON r.rental_id = c.rental_id
  JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @old_cust OR e.owner_id = @old_rp;

DELETE d FROM deliveries d
  JOIN rentals r   ON r.rental_id = d.rental_id
  JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @old_cust OR e.owner_id = @old_rp;

-- The photos of a condition check go with it (ON DELETE CASCADE).
DELETE i FROM inspections i
  JOIN rentals r   ON r.rental_id = i.rental_id
  JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @old_cust OR e.owner_id = @old_rp;
DELETE h FROM handover_codes h
  JOIN rentals r   ON r.rental_id = h.rental_id
  JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @old_cust OR e.owner_id = @old_rp;

DELETE a FROM rental_agreements a
  JOIN rentals r   ON r.rental_id = a.rental_id
  JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @old_cust OR e.owner_id = @old_rp;

-- Their status log goes with them (ON DELETE CASCADE).
DELETE FROM rentals
 WHERE customer_id = @old_cust
    OR equipment_id IN (SELECT equipment_id FROM equipment WHERE owner_id = @old_rp);
DELETE FROM wishlists WHERE equipment_id IN (SELECT equipment_id FROM equipment WHERE owner_id = @old_rp);
DELETE FROM equipment WHERE owner_id = @old_rp;

DELETE FROM users WHERE email IN ('demo.delivery@equipify.test', 'demo.technician@equipify.test');
DELETE FROM vehicles WHERE managed_by = (SELECT user_id FROM users WHERE email = 'demo.areamanager@equipify.test');
DELETE FROM users WHERE email = 'demo.areamanager@equipify.test';
DELETE FROM users
 WHERE email IN (
     'demo.admin@equipify.test',
     'demo.customer@equipify.test',
     'demo.rentingparty@equipify.test',
     'demo.freelancer@equipify.test'
 );
DELETE FROM areas WHERE name = 'Demo Western Area';

-- bcrypt of "Demo2026", shared by every account below.
SET @pw = '$2y$10$p9GqmEpd8U.KKvHdxZhHGus1Nq6fpMomxXggsr4BmbH75EneCW7d6';

-- ----------------------------------------------------------------------
-- 1. Admin

INSERT INTO users (email, password_hash, role, full_name, phone, district) VALUES
    ('demo.admin@equipify.test', @pw, 'admin', 'Demo Admin', '+94709000001', 'Colombo');
SET @admin = LAST_INSERT_ID();
INSERT INTO admins (user_id) VALUES (@admin);

-- ----------------------------------------------------------------------
-- 2. One area, its manager, and the field staff and vehicles they registered

INSERT INTO areas (name, description) VALUES
    ('Demo Western Area', 'Colombo, Gampaha and Kalutara districts.');
SET @area = LAST_INSERT_ID();
-- IGNORE leaves a district alone when one of your own areas already covers it.
INSERT IGNORE INTO area_districts (district, area_id) VALUES
    ('Colombo', @area), ('Gampaha', @area), ('Kalutara', @area);

INSERT INTO users (email, password_hash, role, full_name, phone, nic_number, address_line, district) VALUES
    ('demo.areamanager@equipify.test', @pw, 'area_manager', 'Chamara Wickramasinghe', '+94709000002', '198812300002', '18 Galle Road', 'Colombo');
SET @am = LAST_INSERT_ID();
INSERT INTO area_managers (user_id, area_id, registered_by) VALUES (@am, @area, @admin);

INSERT INTO users (email, password_hash, role, full_name, phone, nic_number, address_line, district) VALUES
    ('demo.delivery@equipify.test', @pw, 'delivery_personnel', 'Sunil Ranasinghe', '+94709000003', '199011200003', '7 High Level Road', 'Colombo');
SET @dp = LAST_INSERT_ID();
INSERT INTO delivery_personnel (user_id, area_id, registered_by, driving_license_no, license_class, license_expiry,
                                bio, years_experience, vehicle_type) VALUES
    (@dp, @area, @am, 'DEMO000003', 'CE', DATE_ADD(CURDATE(), INTERVAL 3 YEAR),
     'Moves heavy equipment to construction and industrial sites across the Western Province.', 5, '6-wheeler flatbed truck');

INSERT INTO vehicles (managed_by, area_id, plate_number, vehicle_type, max_load_kg, cargo_length_m, cargo_width_m) VALUES
    (@am, @area, 'WP-DEM-0001', 'low_bed_trailer', 25000, 9.00, 2.80),
    (@am, @area, 'WP-DEM-0002', 'flatbed', 8000, 6.00, 2.40);
SET @vehicle = (SELECT vehicle_id FROM vehicles WHERE managed_by = @am AND plate_number = 'WP-DEM-0002');

INSERT INTO users (email, password_hash, role, full_name, phone, nic_number, address_line, district) VALUES
    ('demo.technician@equipify.test', @pw, 'maintenance_tech', 'Pradeep Kumara', '+94709000004', '198705600004', '22 Kandy Road', 'Gampaha');
SET @tech = LAST_INSERT_ID();
INSERT INTO maintenance_techs (user_id, area_id, registered_by, bio, years_experience, specialization) VALUES
    (@tech, @area, @am, 'Diesel engines and hydraulics on earthmoving plant and generators.', 9, 'Hydraulics and diesel engines');
INSERT INTO maintenance_tech_categories (user_id, category_id)
SELECT @tech, category_id FROM equipment_categories
 WHERE slug IN ('earthmoving-road-works', 'power-air-lighting');

-- ----------------------------------------------------------------------
-- 3. Customer

INSERT INTO users (email, password_hash, role, full_name, phone, nic_number, address_line, district) VALUES
    ('demo.customer@equipify.test', @pw, 'customer', 'Nimal Perera', '+94709000005', '198523400005', '42 Temple Road, Maharagama', 'Colombo');
SET @cust = LAST_INSERT_ID();
INSERT INTO customers (user_id, company_name, billing_address) VALUES
    (@cust, 'Perera Builders (Pvt) Ltd', '42 Temple Road, Maharagama');

-- ----------------------------------------------------------------------
-- 4. Renting party (verified) and its listings

INSERT INTO users (email, password_hash, role, full_name, phone, nic_number, address_line, district) VALUES
    ('demo.rentingparty@equipify.test', @pw, 'renting_party', 'Kasun Jayawardena', '+94709000006', '198067800006', '120 Negombo Road, Wattala', 'Gampaha');
SET @rp = LAST_INSERT_ID();
INSERT INTO renting_parties (user_id, business_name, business_reg_no, business_address, district, description, verification_status) VALUES
    (@rp, 'Lanka Earthmovers', 'PV-DEMO-0006', '120 Negombo Road, Wattala', 'Gampaha',
     'Earthmoving, lifting and power equipment for contractors in the Western Province.', 'verified');

INSERT INTO equipment (owner_id, type_id, title, brand, model, year_made, serial_no, condition_grade, district, address, daily_rate_lkr, deposit_lkr, quantity, description)
SELECT @rp, type_id, 'CAT 320 Hydraulic Excavator', 'Caterpillar', '320', 2019, 'CAT0320DEMO01', 'good', 'Gampaha', '120 Negombo Road, Wattala',
       28000.00, 50000.00, 1, '20-tonne class excavator with a 1.0 m3 bucket. Operator not included.'
  FROM equipment_types WHERE slug = 'excavator';

INSERT INTO equipment (owner_id, type_id, title, brand, model, year_made, serial_no, condition_grade, district, address, daily_rate_lkr, deposit_lkr, quantity, description)
SELECT @rp, type_id, 'Bobcat S650 Skid-Steer Loader', 'Bobcat', 'S650', 2021, 'B3ZT11234', 'excellent', 'Gampaha', '120 Negombo Road, Wattala',
       12000.00, 25000.00, 2, 'Compact loader with bucket and pallet forks. Two identical units.'
  FROM equipment_types WHERE slug = 'skid-steer-loader';

INSERT INTO equipment (owner_id, type_id, title, brand, model, year_made, serial_no, condition_grade, district, address, daily_rate_lkr, deposit_lkr, quantity, description)
SELECT @rp, type_id, 'Perkins 100 kVA Diesel Generator', 'Perkins', '1104C-44TAG2', 2020, 'PK100DEMO03', 'good', 'Gampaha', '120 Negombo Road, Wattala',
       18000.00, 30000.00, 1, 'Silent canopy, 8 hours on a full tank at 75% load.'
  FROM equipment_types WHERE slug = 'diesel-generator';

INSERT INTO equipment (owner_id, type_id, title, brand, model, year_made, serial_no, condition_grade, district, address, daily_rate_lkr, deposit_lkr, quantity, description)
SELECT @rp, type_id, 'Genie GS-1930 Scissor Lift (19 ft)', 'Genie', 'GS-1930', 2018, 'GS30DEMO04', 'fair', 'Gampaha', '120 Negombo Road, Wattala',
       7500.00, 20000.00, 3, 'Electric scissor lift for indoor work, 227 kg platform capacity.'
  FROM equipment_types WHERE slug = 'scissor-lift';

-- ----------------------------------------------------------------------
-- 5. Freelance worker (verified)

INSERT INTO users (email, password_hash, role, full_name, phone, nic_number, address_line, district) VALUES
    ('demo.freelancer@equipify.test', @pw, 'freelance_worker', 'Ruwan Fernando', '+94709000007', '199234500007', '5 Station Road, Kelaniya', 'Gampaha');
SET @fw = LAST_INSERT_ID();
INSERT INTO freelance_workers (user_id, bio, years_experience, verification_status) VALUES
    (@fw, 'Licensed excavator and backhoe operator, mostly road and foundation work.', 7, 'verified');

-- ----------------------------------------------------------------------
-- 6. The demo customer has saved two of the listings.

INSERT INTO wishlists (customer_id, equipment_id)
SELECT @cust, equipment_id FROM equipment
 WHERE owner_id = @rp AND title IN ('CAT 320 Hydraulic Excavator', 'Perkins 100 kVA Diesel Generator');

-- ----------------------------------------------------------------------
-- 7. The demo customer's rental requests, one for each way a request can stand
--    before it is accepted. Dates are relative to the day this file is run; the
--    waiting request expires by itself at the end of the next day. Accept it as
--    the demo renting party to get an agreement to sign: PHP writes that text.

INSERT INTO rentals (customer_id, equipment_id, units, start_date, end_date, logistics, delivery_address, delivery_district,
                     onsite_contact_name, onsite_contact_phone, notes, daily_rate_lkr, rental_fee_lkr, delivery_fee_lkr,
                     deposit_lkr, total_lkr, status, respond_by, created_at)
SELECT @cust, equipment_id, 1, CURDATE() + INTERVAL 6 DAY, CURDATE() + INTERVAL 13 DAY, 'platform_delivery',
       'No. 42, Temple Road, Maharagama', 'Colombo', 'Nimal Perera', '+94709000005', 'Site access is through the north gate.',
       12000.00, 84000.00, 15000.00, 25000.00, 124000.00, 'requested', TIMESTAMP(CURDATE() + INTERVAL 1 DAY, '23:59:59'), NOW()
  FROM equipment WHERE owner_id = @rp AND title = 'Bobcat S650 Skid-Steer Loader';

INSERT INTO rentals (customer_id, equipment_id, units, start_date, end_date, logistics, onsite_contact_name, onsite_contact_phone,
                     daily_rate_lkr, rental_fee_lkr, deposit_lkr, total_lkr, status, respond_by, reject_reason, rejected_at, created_at)
SELECT @cust, equipment_id, 1, CURDATE() + INTERVAL 1 DAY, CURDATE() + INTERVAL 4 DAY, 'self_pickup', 'Nimal Perera', '+94709000005',
       28000.00, 84000.00, 50000.00, 134000.00, 'rejected', TIMESTAMP(CURDATE() - INTERVAL 4 DAY, '23:59:59'),
       'Under maintenance', NOW() - INTERVAL 4 DAY, NOW() - INTERVAL 5 DAY
  FROM equipment WHERE owner_id = @rp AND title = 'CAT 320 Hydraulic Excavator';

INSERT INTO rentals (customer_id, equipment_id, units, start_date, end_date, logistics, onsite_contact_name, onsite_contact_phone,
                     daily_rate_lkr, rental_fee_lkr, deposit_lkr, total_lkr, status, respond_by, cancel_reason, cancelled_at, created_at)
SELECT @cust, equipment_id, 1, CURDATE() - INTERVAL 3 DAY, CURDATE() - INTERVAL 1 DAY, 'self_pickup', 'Nimal Perera', '+94709000005',
       18000.00, 36000.00, 30000.00, 66000.00, 'cancelled', TIMESTAMP(CURDATE() - INTERVAL 9 DAY, '23:59:59'),
       'Our power connection was restored', NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 10 DAY
  FROM equipment WHERE owner_id = @rp AND title = 'Perkins 100 kVA Diesel Generator';

INSERT INTO rentals (customer_id, equipment_id, units, start_date, end_date, logistics, onsite_contact_name, onsite_contact_phone,
                     daily_rate_lkr, rental_fee_lkr, deposit_lkr, total_lkr, status, respond_by, expired_at, created_at)
SELECT @cust, equipment_id, 2, CURDATE() - INTERVAL 14 DAY, CURDATE() - INTERVAL 10 DAY, 'self_pickup', 'Nimal Perera', '+94709000005',
       7500.00, 60000.00, 40000.00, 100000.00, 'expired', TIMESTAMP(CURDATE() - INTERVAL 19 DAY, '23:59:59'),
       TIMESTAMP(CURDATE() - INTERVAL 18 DAY, '08:00:00'), TIMESTAMP(CURDATE() - INTERVAL 20 DAY, '09:00:00')
  FROM equipment WHERE owner_id = @rp AND title = 'Genie GS-1930 Scissor Lift (19 ft)';

UPDATE rentals SET rental_ref = CONCAT('RQ-', LPAD(rental_id, 6, '0')) WHERE customer_id = @cust;

INSERT INTO rental_status_log (rental_id, from_status, to_status, changed_by, note, created_at)
SELECT rental_id, NULL, 'requested', @cust, NULL, created_at FROM rentals WHERE customer_id = @cust;
INSERT INTO rental_status_log (rental_id, from_status, to_status, changed_by, note, created_at)
SELECT rental_id, 'requested', status,
       CASE status WHEN 'rejected' THEN @rp WHEN 'cancelled' THEN @cust END,
       COALESCE(reject_reason, cancel_reason, 'No response by the deadline'),
       COALESCE(rejected_at, cancelled_at, expired_at)
  FROM rentals WHERE customer_id = @cust AND status <> 'requested';

-- ----------------------------------------------------------------------
-- 8. The notifications the app sent along the way, so the feeds are not empty.

INSERT INTO notifications (user_id, type, title, body, link, is_read, read_at, created_at)
SELECT @rp, 'rental', 'New rental request',
       CONCAT(r.rental_ref, ': Perera Builders (Pvt) Ltd wants to rent ', e.title, '.'),
       CONCAT('../Rental Requests/index.html?rental=', r.rental_id),
       r.status <> 'requested', IF(r.status <> 'requested', r.created_at, NULL), r.created_at
  FROM rentals r JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @cust;

INSERT INTO notifications (user_id, type, title, body, link, created_at)
SELECT IF(r.status = 'cancelled', @rp, @cust), 'rental', CONCAT('Request ', r.status),
       CONCAT(r.rental_ref, ' for ', e.title, ': ', COALESCE(r.reject_reason, r.cancel_reason, 'no response by the deadline'), '.'),
       CONCAT(IF(r.status = 'cancelled', '../Rental Requests', '../Rental History'), '/index.html?rental=', r.rental_id),
       COALESCE(r.rejected_at, r.cancelled_at, r.expired_at)
  FROM rentals r JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.customer_id = @cust AND r.status <> 'requested';

-- ----------------------------------------------------------------------
-- 9. Four rentals further on, to try an extension or a return without going
--    through all the steps before it:
--      active    due back today: choose how to return it
--      active    five days to go: ask for an extension or an early return
--      returned  with a damage claim to accept or dispute
--      closed    no damage, the deposit released
--    There are no photos (files are not part of a dump) and no return code yet
--    (it is encrypted with your own key when the customer chooses).

SET @paid_from = (SELECT COALESCE(MAX(rental_id), 0) FROM rentals);

INSERT INTO rentals (customer_id, equipment_id, units, start_date, end_date, logistics, delivery_address, delivery_district,
                     onsite_contact_name, onsite_contact_phone, daily_rate_lkr, rental_fee_lkr, delivery_fee_lkr,
                     deposit_lkr, total_lkr, status)
SELECT @cust, equipment_id, 1, CURDATE() - INTERVAL 5 DAY, CURDATE(), 'platform_delivery',
       'No. 42, Temple Road, Maharagama', 'Colombo', 'Nimal Perera', '+94709000005',
       7500.00, 37500.00, 15000.00, 20000.00, 72500.00, 'active'
  FROM equipment WHERE owner_id = @rp AND title = 'Genie GS-1930 Scissor Lift (19 ft)';

INSERT INTO rentals (customer_id, equipment_id, units, start_date, end_date, logistics, onsite_contact_name,
                     onsite_contact_phone, daily_rate_lkr, rental_fee_lkr, deposit_lkr, total_lkr, status)
SELECT @cust, equipment_id, 1, CURDATE() - INTERVAL 3 DAY, CURDATE() + INTERVAL 5 DAY, 'self_pickup', 'Nimal Perera',
       '+94709000005', 28000.00, 224000.00, 50000.00, 274000.00, 'active'
  FROM equipment WHERE owner_id = @rp AND title = 'CAT 320 Hydraulic Excavator';

INSERT INTO rentals (customer_id, equipment_id, units, start_date, end_date, logistics, return_logistics, onsite_contact_name,
                     onsite_contact_phone, daily_rate_lkr, rental_fee_lkr, deposit_lkr, total_lkr, status)
SELECT @cust, equipment_id, 1, CURDATE() - INTERVAL 9 DAY, CURDATE() - INTERVAL 2 DAY, 'self_pickup', 'self_return', 'Nimal Perera',
       '+94709000005', 18000.00, 126000.00, 30000.00, 156000.00, 'returned'
  FROM equipment WHERE owner_id = @rp AND title = 'Perkins 100 kVA Diesel Generator';

INSERT INTO rentals (customer_id, equipment_id, units, start_date, end_date, logistics, return_logistics, onsite_contact_name,
                     onsite_contact_phone, daily_rate_lkr, rental_fee_lkr, deposit_lkr, total_lkr, status)
SELECT @cust, equipment_id, 1, CURDATE() - INTERVAL 30 DAY, CURDATE() - INTERVAL 25 DAY, 'self_pickup', 'self_return', 'Nimal Perera',
       '+94709000005', 12000.00, 60000.00, 25000.00, 85000.00, 'closed'
  FROM equipment WHERE owner_id = @rp AND title = 'Bobcat S650 Skid-Steer Loader';

UPDATE rentals
   SET rental_ref          = CONCAT('RQ-', LPAD(rental_id, 6, '0')),
       created_at          = TIMESTAMP(start_date - INTERVAL 6 DAY, '09:00:00'),
       respond_by          = TIMESTAMP(start_date - INTERVAL 5 DAY, '23:59:59'),
       accepted_at         = TIMESTAMP(start_date - INTERVAL 6 DAY, '15:00:00'),
       pay_by              = TIMESTAMP(start_date - INTERVAL 5 DAY, '23:59:59'),
       agreement_signed_at = TIMESTAMP(start_date - INTERVAL 5 DAY, '10:00:00'),
       paid_at             = TIMESTAMP(start_date - INTERVAL 5 DAY, '10:15:00'),
       active_at           = TIMESTAMP(start_date - INTERVAL 1 DAY, '11:00:00'),
       returned_at         = IF(status = 'active', NULL, TIMESTAMP(end_date, '10:00:00')),
       closed_at           = IF(status = 'closed', TIMESTAMP(end_date, '14:00:00'), NULL)
 WHERE rental_id > @paid_from AND customer_id = @cust;

INSERT INTO rental_status_log (rental_id, from_status, to_status, changed_by, note, created_at)
SELECT * FROM (
    SELECT rental_id, NULL AS from_status, 'requested' AS to_status, @cust AS changed_by, NULL AS note, created_at AS at FROM rentals
    UNION ALL SELECT rental_id, 'requested', 'accepted', @rp, NULL, accepted_at FROM rentals
    UNION ALL SELECT rental_id, 'accepted', 'agreement_signed', @cust, NULL, agreement_signed_at FROM rentals
    UNION ALL SELECT rental_id, 'agreement_signed', 'paid', NULL, NULL, paid_at FROM rentals
    UNION ALL SELECT rental_id, 'paid', 'active', IF(logistics = 'self_pickup', @rp, @dp), NULL, active_at FROM rentals
    UNION ALL SELECT rental_id, 'active', 'returned', @rp, NULL, returned_at FROM rentals
    UNION ALL SELECT rental_id, 'returned', 'closed', @rp, 'No new damage', closed_at FROM rentals
) AS steps
 WHERE rental_id > @paid_from AND at IS NOT NULL
 ORDER BY rental_id, at;

-- Not the real template (AgreementService writes that), but signed and intact.
INSERT INTO rental_agreements (rental_id, template_version, body, body_sha256, status, signed_at, signed_by, signed_ip, created_at)
SELECT rental_id, 'demo', body, SHA2(body, 256), 'signed', agreement_signed_at, @cust, '127.0.0.1', accepted_at
  FROM (SELECT r.*, CONCAT('EQUIPMENT RENTAL AGREEMENT (DEMO DATA)\nReference: ', r.rental_ref,
                           '\n\nLanka Earthmovers rents ', e.title, ' to Perera Builders (Pvt) Ltd from ',
                           r.start_date, ' to ', r.end_date, '.') AS body
          FROM rentals r JOIN equipment e ON e.equipment_id = r.equipment_id
         WHERE r.rental_id > @paid_from AND r.customer_id = @cust) AS signed;

INSERT INTO payments (purpose, rental_id, payer_id, payee_id, base_amount_lkr, delivery_fee_lkr, deposit_lkr, amount_lkr,
                      commission_pct, commission_lkr, payee_earning_lkr, status, payhere_payment_id, payhere_method,
                      payhere_status_code, paid_at, created_at)
SELECT 'rental', rental_id, @cust, @rp, rental_fee_lkr, delivery_fee_lkr, deposit_lkr, total_lkr,
       8.00, ROUND(rental_fee_lkr * 0.08, 2), rental_fee_lkr - ROUND(rental_fee_lkr * 0.08, 2), 'paid',
       CONCAT('DEMO-', rental_id), 'VISA', 2, paid_at, paid_at
  FROM rentals WHERE rental_id > @paid_from AND customer_id = @cust;
UPDATE payments SET order_id = CONCAT('PAY-', LPAD(payment_id, 6, '0')) WHERE payer_id = @cust AND order_id IS NULL;

INSERT INTO invoices (payment_id, audience, issued_to, total_lkr, issued_at)
SELECT payment_id, 'payer', payer_id, amount_lkr, paid_at FROM payments WHERE payer_id = @cust
UNION ALL
SELECT payment_id, 'payee', payee_id, payee_earning_lkr, paid_at FROM payments WHERE payer_id = @cust;
UPDATE invoices SET invoice_no = CONCAT('INV-', LPAD(invoice_id, 6, '0'))
 WHERE issued_to IN (@cust, @rp) AND invoice_no IS NULL;

INSERT INTO deposit_ledger (rental_id, payment_id, entry_type, amount_lkr, created_at)
SELECT rental_id, payment_id, 'hold', deposit_lkr, paid_at FROM payments WHERE payer_id = @cust;
INSERT INTO deposit_ledger (rental_id, entry_type, amount_lkr, recipient_id, note, created_at)
SELECT rental_id, 'release', deposit_lkr, @cust, 'No new damage after the return', closed_at
  FROM rentals WHERE rental_id > @paid_from AND customer_id = @cust AND status = 'closed';

-- The trip that brought the active one to the customer.
INSERT INTO deliveries (rental_id, trip_type, area_id, pickup_address, pickup_district, dropoff_address, dropoff_district,
                        contact_name, contact_phone, scheduled_at, scheduled_end_at, vehicle_id, delivery_personnel_id,
                        assigned_by, status, assigned_at, picked_up_at, in_transit_at, delivered_at, created_at)
SELECT r.rental_id, 'outbound', @area, e.address, e.district, r.delivery_address, r.delivery_district,
       r.onsite_contact_name, r.onsite_contact_phone, TIMESTAMP(DATE(r.active_at), '08:00:00'),
       TIMESTAMP(DATE(r.active_at), '12:00:00'), @vehicle, @dp, @am, 'delivered', r.paid_at + INTERVAL 1 HOUR,
       r.active_at - INTERVAL 2 HOUR, r.active_at - INTERVAL 1 HOUR, r.active_at, r.paid_at
  FROM rentals r JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.rental_id > @paid_from AND r.customer_id = @cust AND r.logistics = 'platform_delivery';
UPDATE deliveries SET delivery_ref = CONCAT('DL-', LPAD(delivery_id, 6, '0')) WHERE delivery_personnel_id = @dp;
INSERT INTO delivery_status_log (delivery_id, from_status, to_status, changed_by, created_at)
SELECT * FROM (
    SELECT delivery_id, NULL AS from_status, 'pending' AS to_status, NULL AS changed_by, created_at AS at FROM deliveries WHERE delivery_personnel_id = @dp
    UNION ALL SELECT delivery_id, 'pending', 'assigned', @am, assigned_at FROM deliveries WHERE delivery_personnel_id = @dp
    UNION ALL SELECT delivery_id, 'assigned', 'picked_up', @dp, picked_up_at FROM deliveries WHERE delivery_personnel_id = @dp
    UNION ALL SELECT delivery_id, 'picked_up', 'in_transit', @dp, in_transit_at FROM deliveries WHERE delivery_personnel_id = @dp
    UNION ALL SELECT delivery_id, 'in_transit', 'delivered', @dp, delivered_at FROM deliveries WHERE delivery_personnel_id = @dp
) AS steps
 ORDER BY at;

INSERT INTO inspections (rental_id, inspection_type, inspected_by, checklist, damage_noted, notes, acknowledged_at, created_at)
SELECT rental_id, 'pre_handover', @rp,
       '[{"item":"Body and paint","ok":false,"note":"Light scratches on the left side"},{"item":"Engine and fluids","ok":true,"note":""},{"item":"Controls and safety devices","ok":true,"note":""}]',
       1, 'Handed over clean.', active_at - INTERVAL 3 HOUR, active_at - INTERVAL 5 HOUR
  FROM rentals WHERE rental_id > @paid_from AND customer_id = @cust;
INSERT INTO inspections (rental_id, inspection_type, inspected_by, checklist, damage_noted, notes, created_at)
SELECT rental_id, 'post_return', @rp,
       IF(status = 'closed',
          '[{"item":"Body and paint","ok":true,"note":"Same scratches as before"},{"item":"Engine and fluids","ok":true,"note":""},{"item":"Controls and safety devices","ok":true,"note":""}]',
          '[{"item":"Body and paint","ok":true,"note":"Same scratches as before"},{"item":"Engine and fluids","ok":true,"note":""},{"item":"Controls and safety devices","ok":false,"note":"Control panel cover is cracked"}]'),
       status <> 'closed', NULL, returned_at + INTERVAL 3 HOUR
  FROM rentals WHERE rental_id > @paid_from AND customer_id = @cust AND status IN ('returned', 'closed');

INSERT INTO damage_claims (rental_id, description, estimated_cost_lkr, created_at)
SELECT rental_id, 'The cover of the control panel is cracked and has to be replaced.', 18500.00, returned_at + INTERVAL 3 HOUR
  FROM rentals WHERE rental_id > @paid_from AND customer_id = @cust AND status = 'returned';

INSERT INTO notifications (user_id, type, title, body, link, created_at)
SELECT @cust, 'rental',
       CASE r.status WHEN 'active' THEN 'Rental started' WHEN 'returned' THEN 'Damage claim: please answer' ELSE 'Rental completed' END,
       CONCAT(r.rental_ref, ': ', CASE r.status
           WHEN 'active'   THEN CONCAT('you have received ', e.title, '. Choose how you return it.')
           WHEN 'returned' THEN CONCAT('Lanka Earthmovers found damage on ', e.title, ' and estimates LKR 18,500.00 to repair it.')
           ELSE CONCAT('no new damage was found on ', e.title, '. Your deposit of LKR 25,000.00 is released to you.') END),
       CONCAT('../Return/index.html?rental=', r.rental_id),
       COALESCE(r.closed_at, r.returned_at + INTERVAL 3 HOUR, r.active_at)
  FROM rentals r JOIN equipment e ON e.equipment_id = r.equipment_id
 WHERE r.rental_id > @paid_from AND r.customer_id = @cust;

-- ----------------------------------------------------------------------
-- 10. A finished job, and what three people said about the demo customer. The
--     customer has not rated anybody yet: that is there to try.

INSERT INTO jobs (customer_id, title, equipment, description, district, site, start_date, end_date, budget_lkr, status,
                  hired_worker_id, published_at, hired_at, completed_at, created_at) VALUES
    (@cust, 'Excavator operator for drainage trench', 'CAT 320 Hydraulic Excavator', '120 m of trench, 1.5 m deep. Soil stays on site.',
     'Colombo', 'Maharagama, Temple Road', CURDATE() - INTERVAL 12 DAY, CURDATE() - INTERVAL 10 DAY, 45000.00, 'completed',
     @fw, NOW() - INTERVAL 18 DAY, NOW() - INTERVAL 16 DAY, NOW() - INTERVAL 9 DAY, NOW() - INTERVAL 18 DAY);
SET @job = LAST_INSERT_ID();
INSERT INTO job_bids (job_id, worker_id, bid_amount_lkr, message, status, submitted_at) VALUES
    (@job, @fw, 45000.00, 'I have done many trenches like this and can start on the first day.', 'won', NOW() - INTERVAL 17 DAY);

INSERT INTO reviews (reviewer_id, reviewee_id, context, rental_id, rating, comment, created_at)
SELECT @rp, @cust, 'rental', rental_id, 5, 'Returned on time and clean. Happy to rent to them again.', closed_at + INTERVAL 1 HOUR
  FROM rentals WHERE rental_id > @paid_from AND customer_id = @cust AND status = 'closed';
INSERT INTO reviews (reviewer_id, reviewee_id, context, job_id, rating, comment, created_at) VALUES
    (@fw, @cust, 'job', @job, 4, 'Clear instructions and a safe site. The fuel came a little late.', NOW() - INTERVAL 8 DAY);
INSERT INTO reviews (reviewer_id, reviewee_id, context, delivery_id, rating, comment, created_at)
SELECT @dp, @cust, 'delivery', delivery_id, 5, 'Gate was open and somebody was there to unload.', delivered_at + INTERVAL 1 HOUR
  FROM deliveries WHERE delivery_personnel_id = @dp AND status = 'delivered';
UPDATE customers
   SET renting_party_avg_rating = 5.00, renting_party_rating_count = 1,
       freelancer_avg_rating = 4.00, freelancer_rating_count = 1,
       delivery_avg_rating = 5.00, delivery_rating_count = 1
 WHERE user_id = @cust;

-- ----------------------------------------------------------------------
-- 11. Complaints: one nobody has looked at, one under review, one resolved.

SET @returned = (SELECT MAX(rental_id) FROM rentals WHERE customer_id = @cust AND status = 'returned');
INSERT INTO complaints (complainant_id, against_role, against_name, against_user_id, category, related_ref, rental_id,
                        job_id, subject, details, priority, severity, status, handled_by, resolution, closed_at, created_at)
SELECT @cust, 'renting_party', business_name, @rp, 'payment', CONCAT('RQ-', LPAD(@returned, 6, '0')), @returned,
       NULL, 'Charged for a scratch that was already there',
       'The claim is about a scratch on the left panel. It is in the photos from before the handover.',
       'medium', NULL, 'submitted', NULL, NULL, NULL, NOW() - INTERVAL 5 HOUR
  FROM renting_parties WHERE user_id = @rp;
INSERT INTO complaints (complainant_id, against_role, against_name, against_user_id, category, related_ref,
                        job_id, subject, details, priority, severity, status, handled_by, resolution, closed_at, created_at) VALUES
    (@fw, 'customer', 'Perera Builders (Pvt) Ltd', @cust, 'payment', CONCAT('JOB-', @job), @job, 'Extra hours not paid',
     'The trench took three hours longer than agreed because the ground was not cleared.',
     'high', 'medium', 'under_review', @admin, NULL, NULL, NOW() - INTERVAL 2 DAY),
    (@dp, 'customer', 'Perera Builders (Pvt) Ltd', @cust, 'unsafe_conditions', NULL, NULL, 'No firm ground to unload on',
     'The truck nearly tipped at the gate. There was nobody to guide me in.',
     'high', 'high', 'resolved', @admin, 'The customer has put down a gravel pad and will have somebody at the gate.',
     NOW() - INTERVAL 3 DAY, NOW() - INTERVAL 6 DAY);
UPDATE complaints SET complaint_ref = CONCAT('CP-', LPAD(complaint_id, 6, '0')) WHERE complaint_ref IS NULL;

INSERT INTO complaint_actions (complaint_id, actor_id, action_type, created_at)
SELECT complaint_id, complainant_id, 'submitted', created_at FROM complaints WHERE complainant_id IN (@cust, @fw, @dp);
INSERT INTO complaint_actions (complaint_id, actor_id, action_type, from_status, to_status, created_at)
SELECT complaint_id, @admin, 'status_changed', 'submitted', 'under_review', created_at + INTERVAL 4 HOUR
  FROM complaints WHERE complainant_id IN (@fw, @dp);
INSERT INTO complaint_actions (complaint_id, actor_id, action_type, from_status, to_status, note, created_at)
SELECT complaint_id, @admin, 'status_changed', 'under_review', 'resolved', resolution, closed_at
  FROM complaints WHERE complainant_id = @dp;
