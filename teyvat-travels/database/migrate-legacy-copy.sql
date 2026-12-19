-- Run only after migrate-legacy-prepare.sql and schema.sql.
-- This one-time migration expects empty ERD tables and at least one legacy admin.
USE teyvat_travels;
START TRANSACTION;

INSERT INTO users_admins
  (admin_id, username, password_hash, email, role, created_at)
SELECT id, CONCAT('admin_', id), password_hash, LEFT(email, 100), 'Admin', created_at
FROM legacy_users
WHERE role = 'admin';

INSERT INTO customers
  (customer_id, full_name, email, contact_number, password_hash, created_at)
SELECT id, LEFT(full_name, 60), LEFT(email, 100), LEFT(COALESCE(phone, ''), 15),
       password_hash, created_at
FROM legacy_users
WHERE role = 'customer';

INSERT INTO tour_packages
  (package_id, package_code, created_by, nation, package_name, description,
   featured_stops, duration_days, duration_nights, base_price, max_group_size, status)
SELECT p.id, p.code,
       (SELECT admin_id FROM users_admins ORDER BY admin_id LIMIT 1),
       LEFT(p.nation, 20), p.name, p.description,
       REPLACE(REPLACE(REPLACE(CAST(p.stops AS CHAR), '[', ''), ']', ''), '"', ''),
       p.days, p.nights, p.base_price, p.max_group, p.status
FROM legacy_packages p;

INSERT INTO departures (departure_id, package_id, departure_date, total_slots, status)
SELECT d.id, d.package_id, d.travel_date, d.capacity,
       CASE
         WHEN d.is_unavailable = 1 THEN 'Closed'
         WHEN COALESCE((
           SELECT SUM(b.guests) FROM legacy_bookings b
           WHERE b.departure_id = d.id
             AND b.booking_status IN ('Pending', 'Confirmed')
             AND b.user_id IS NOT NULL
         ), 0) >= d.capacity THEN 'Full'
         ELSE 'Open'
       END
FROM legacy_departures d;

INSERT INTO bookings_reservations
  (booking_id, customer_id, departure_id, reviewed_by, num_guests, booking_status, reviewed_at, created_at)
SELECT b.id, b.user_id, b.departure_id, NULL, b.guests, b.booking_status, NULL, b.created_at
FROM legacy_bookings b
JOIN legacy_users u ON u.id = b.user_id AND u.role = 'customer';

INSERT INTO passengers (booking_id, full_name, age, contact_number, notes)
SELECT b.id, CONCAT('Passenger ', numbers.passenger_number), 0,
       LEFT(COALESCE(b.phone, ''), 15),
       'Synthetic passenger label; individual legacy passenger details were not stored.'
FROM legacy_bookings b
JOIN legacy_users u ON u.id = b.user_id AND u.role = 'customer'
CROSS JOIN (
  SELECT tens.n * 10 + units.n + 1 AS passenger_number
  FROM (
    SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
    UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
  ) AS tens
  CROSS JOIN (
    SELECT 0 AS n UNION ALL SELECT 1 UNION ALL SELECT 2 UNION ALL SELECT 3 UNION ALL SELECT 4
    UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7 UNION ALL SELECT 8 UNION ALL SELECT 9
  ) AS units
) AS numbers
WHERE numbers.passenger_number <= b.guests;

INSERT INTO invoices
  (booking_id, invoice_no, issue_date, due_date, total_amount, amount_paid,
   payment_status, reference_no, created_at)
SELECT b.id, CONCAT('LEG-', LPAD(b.id, 12, '0')), DATE(b.created_at),
       LEAST(DATE_ADD(DATE(b.created_at), INTERVAL 3 DAY),
             DATE_SUB(d.travel_date, INTERVAL 14 DAY)),
       b.total_price,
       CASE WHEN b.payment_status = 'Paid' THEN b.total_price ELSE 0.00 END,
       CASE WHEN b.payment_status = 'Paid' THEN 'Paid' ELSE 'Unpaid' END,
       CASE WHEN CHAR_LENGTH(b.reference) <= 20 THEN b.reference
            ELSE CONCAT('TT-', b.id) END,
       b.created_at
FROM legacy_bookings b
JOIN legacy_users u ON u.id = b.user_id AND u.role = 'customer'
JOIN legacy_departures d ON d.id = b.departure_id;

INSERT INTO invoice_items (invoice_id, description, quantity, unit_price, line_total)
SELECT i.invoice_id, LEFT(p.name, 150), b.guests, p.base_price, b.total_price
FROM legacy_bookings b
JOIN legacy_users u ON u.id = b.user_id AND u.role = 'customer'
JOIN legacy_packages p ON p.id = b.package_id
JOIN invoices i ON i.booking_id = b.id;

INSERT INTO clients_inquiries
  (customer_id, package_id, full_name, email, contact_number, message, inquiry_status, submitted_at)
SELECT CASE WHEN u.role = 'customer' THEN i.user_id ELSE NULL END,
       p.id, LEFT(i.name, 60), LEFT(i.email, 100), LEFT(COALESCE(u.phone, ''), 15),
       i.message, i.status, i.created_at
FROM legacy_inquiries i
LEFT JOIN legacy_users u ON u.id = i.user_id
LEFT JOIN legacy_bookings b ON b.reference = i.booking_reference
LEFT JOIN legacy_packages p ON p.id = b.package_id;

INSERT INTO login_attempts (identifier, ip_address, attempted_at)
SELECT LEFT(email, 100), ip_address, attempted_at
FROM legacy_auth_login_attempts;

COMMIT;
