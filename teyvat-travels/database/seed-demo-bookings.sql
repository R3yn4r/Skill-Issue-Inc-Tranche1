INSERT INTO bookings_reservations
  (customer_id, departure_id, reviewed_by, num_guests, booking_status, reviewed_at)
SELECT customer.customer_id, departure.departure_id,
       CASE WHEN sample.booking_status = 'Pending' THEN NULL ELSE director.admin_id END,
       sample.num_guests, sample.booking_status,
       CASE WHEN sample.booking_status = 'Pending' THEN NULL ELSE CURRENT_TIMESTAMP END
FROM (
  SELECT 'MOND-01' AS package_code, '2027-01-15' AS departure_date,
         2 AS num_guests, 'Pending' AS booking_status
  UNION ALL SELECT 'LIYU-02', '2027-01-22', 2, 'Confirmed'
  UNION ALL SELECT 'INAZ-03', '2027-01-29', 2, 'Confirmed'
  UNION ALL SELECT 'SUME-04', '2027-02-05', 2, 'Cancelled'
) AS sample
JOIN customers customer ON customer.email = 'customer@teyvat.test'
JOIN tour_packages package ON package.package_code = sample.package_code
JOIN departures departure
  ON departure.package_id = package.package_id
 AND departure.departure_date = sample.departure_date
JOIN users_admins director ON director.username = 'director'
WHERE NOT EXISTS (
  SELECT 1
  FROM bookings_reservations existing
  WHERE existing.customer_id = customer.customer_id
    AND existing.departure_id = departure.departure_id
);

INSERT INTO invoices
  (booking_id, invoice_no, issue_date, due_date, total_amount, amount_paid,
   payment_status, reference_no)
SELECT booking.booking_id, sample.invoice_no, CURRENT_DATE,
       DATE_ADD(CURRENT_DATE, INTERVAL 3 DAY),
       package.base_price * booking.num_guests,
       CASE sample.payment_status
         WHEN 'Partially Paid' THEN (package.base_price * booking.num_guests) / 2
         WHEN 'Paid' THEN package.base_price * booking.num_guests
         ELSE 0
       END,
       sample.payment_status, sample.reference_no
FROM (
  SELECT 'MOND-01' AS package_code, '2027-01-15' AS departure_date,
         'DEMO-202701-01' AS invoice_no, 'TT-DEMO-20270101' AS reference_no,
         'Unpaid' AS payment_status
  UNION ALL SELECT 'LIYU-02', '2027-01-22', 'DEMO-202701-02',
         'TT-DEMO-20270102', 'Partially Paid'
  UNION ALL SELECT 'INAZ-03', '2027-01-29', 'DEMO-202701-03',
         'TT-DEMO-20270103', 'Paid'
  UNION ALL SELECT 'SUME-04', '2027-02-05', 'DEMO-202702-04',
         'TT-DEMO-20270204', 'Unpaid'
) AS sample
JOIN customers customer ON customer.email = 'customer@teyvat.test'
JOIN tour_packages package ON package.package_code = sample.package_code
JOIN departures departure
  ON departure.package_id = package.package_id
 AND departure.departure_date = sample.departure_date
JOIN bookings_reservations booking
  ON booking.customer_id = customer.customer_id
 AND booking.departure_id = departure.departure_id
WHERE NOT EXISTS (
  SELECT 1
  FROM invoices existing
  WHERE existing.booking_id = booking.booking_id
     OR existing.invoice_no = sample.invoice_no
     OR existing.reference_no = sample.reference_no
);

INSERT INTO invoice_items
  (invoice_id, description, quantity, unit_price, line_total)
SELECT invoice.invoice_id, CONCAT('Package fare: ', package.package_name),
       booking.num_guests, package.base_price,
       package.base_price * booking.num_guests
FROM invoices invoice
JOIN bookings_reservations booking ON booking.booking_id = invoice.booking_id
JOIN departures departure ON departure.departure_id = booking.departure_id
JOIN tour_packages package ON package.package_id = departure.package_id
WHERE invoice.invoice_no IN (
  'DEMO-202701-01', 'DEMO-202701-02', 'DEMO-202701-03', 'DEMO-202702-04'
)
  AND NOT EXISTS (
    SELECT 1
    FROM invoice_items existing
    WHERE existing.invoice_id = invoice.invoice_id
  );

INSERT INTO passengers
  (booking_id, full_name, age, contact_number, notes)
SELECT booking.booking_id, sample.full_name, sample.age,
       sample.contact_number, 'Sample passenger for the recorded demo.'
FROM (
  SELECT 'DEMO-202701-01' AS invoice_no, 'Demo Passenger One' AS full_name,
         29 AS age, '+15555550101' AS contact_number
  UNION ALL SELECT 'DEMO-202701-01', 'Demo Passenger Two', 31, '+15555550102'
  UNION ALL SELECT 'DEMO-202701-02', 'Demo Passenger Three', 35, '+15555550103'
  UNION ALL SELECT 'DEMO-202701-02', 'Demo Passenger Four', 28, '+15555550104'
  UNION ALL SELECT 'DEMO-202701-03', 'Demo Passenger Five', 42, '+15555550105'
  UNION ALL SELECT 'DEMO-202701-03', 'Demo Passenger Six', 37, '+15555550106'
  UNION ALL SELECT 'DEMO-202702-04', 'Demo Passenger Seven', 24, '+15555550107'
  UNION ALL SELECT 'DEMO-202702-04', 'Demo Passenger Eight', 33, '+15555550108'
) AS sample
JOIN invoices invoice ON invoice.invoice_no = sample.invoice_no
JOIN bookings_reservations booking ON booking.booking_id = invoice.booking_id
WHERE NOT EXISTS (
  SELECT 1
  FROM passengers existing
  WHERE existing.booking_id = booking.booking_id
    AND existing.full_name = sample.full_name
);
