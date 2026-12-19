CREATE DATABASE IF NOT EXISTS teyvat_travels
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE teyvat_travels;

-- Delete rules preserve booking and invoice history. Optional inquiry/admin links
-- are set to NULL; dependent passenger and invoice-item rows are deleted with parents.
CREATE TABLE IF NOT EXISTS users_admins (
  admin_id INT NOT NULL AUTO_INCREMENT,
  username VARCHAR(50) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  email VARCHAR(100) NOT NULL,
  role VARCHAR(50) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (admin_id),
  UNIQUE KEY uq_users_admins_username (username),
  UNIQUE KEY uq_users_admins_email (email),
  CONSTRAINT chk_users_admins_role CHECK (role IN ('Director', 'Admin'))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS customers (
  customer_id INT NOT NULL AUTO_INCREMENT,
  full_name VARCHAR(60) NOT NULL,
  email VARCHAR(100) NOT NULL,
  contact_number VARCHAR(15) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (customer_id),
  UNIQUE KEY uq_customers_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tour_packages (
  package_id INT NOT NULL AUTO_INCREMENT,
  package_code VARCHAR(10) NOT NULL,
  created_by INT NOT NULL,
  nation VARCHAR(20) NOT NULL,
  package_name VARCHAR(100) NOT NULL,
  description TEXT NOT NULL,
  featured_stops TEXT NOT NULL,
  duration_days INT NOT NULL,
  duration_nights INT NOT NULL,
  base_price DECIMAL(10,2) NOT NULL,
  max_group_size INT NOT NULL,
  status VARCHAR(10) NOT NULL DEFAULT 'Active',
  PRIMARY KEY (package_id),
  UNIQUE KEY uq_tour_packages_code (package_code),
  KEY idx_tour_packages_created_by (created_by),
  KEY idx_tour_packages_status_nation (status, nation),
  CONSTRAINT chk_tour_packages_status CHECK (status IN ('Active', 'Inactive')),
  CONSTRAINT chk_tour_packages_days CHECK (duration_days > 0),
  CONSTRAINT chk_tour_packages_nights CHECK (duration_nights >= 0 AND duration_nights <= duration_days),
  CONSTRAINT chk_tour_packages_price CHECK (base_price >= 0),
  CONSTRAINT chk_tour_packages_group CHECK (max_group_size > 0),
  CONSTRAINT fk_tour_packages_admin
    FOREIGN KEY (created_by) REFERENCES users_admins (admin_id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS departures (
  departure_id INT NOT NULL AUTO_INCREMENT,
  package_id INT NOT NULL,
  departure_date DATE NOT NULL,
  total_slots INT NOT NULL,
  status VARCHAR(15) NOT NULL DEFAULT 'Open',
  PRIMARY KEY (departure_id),
  KEY idx_departures_package_date (package_id, departure_date),
  KEY idx_departures_status_date (status, departure_date),
  CONSTRAINT chk_departures_slots CHECK (total_slots > 0),
  CONSTRAINT chk_departures_status CHECK (status IN ('Open', 'Full', 'Closed')),
  CONSTRAINT fk_erd_departures_package
    FOREIGN KEY (package_id) REFERENCES tour_packages (package_id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings_reservations (
  booking_id INT NOT NULL AUTO_INCREMENT,
  customer_id INT NOT NULL,
  departure_id INT NOT NULL,
  reviewed_by INT NULL,
  num_guests INT NOT NULL,
  booking_status VARCHAR(15) NOT NULL DEFAULT 'Pending',
  reviewed_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (booking_id),
  KEY idx_bookings_customer_created (customer_id, created_at),
  KEY idx_bookings_departure_status (departure_id, booking_status),
  KEY idx_bookings_reviewed_by (reviewed_by),
  KEY idx_bookings_status_created (booking_status, created_at),
  CONSTRAINT chk_bookings_num_guests CHECK (num_guests > 0),
  CONSTRAINT chk_bookings_status
    CHECK (booking_status IN ('Pending', 'Confirmed', 'Cancelled', 'Completed', 'Rejected')),
  CONSTRAINT fk_bookings_customer
    FOREIGN KEY (customer_id) REFERENCES customers (customer_id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_departure
    FOREIGN KEY (departure_id) REFERENCES departures (departure_id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_reviewed_by
    FOREIGN KEY (reviewed_by) REFERENCES users_admins (admin_id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS passengers (
  passenger_id INT NOT NULL AUTO_INCREMENT,
  booking_id INT NOT NULL,
  full_name VARCHAR(60) NOT NULL,
  age INT NOT NULL,
  contact_number VARCHAR(15) NOT NULL,
  notes VARCHAR(255) NULL,
  PRIMARY KEY (passenger_id),
  KEY idx_passengers_booking (booking_id),
  CONSTRAINT chk_passengers_age CHECK (age >= 0),
  CONSTRAINT fk_passengers_booking
    FOREIGN KEY (booking_id) REFERENCES bookings_reservations (booking_id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoices (
  invoice_id INT NOT NULL AUTO_INCREMENT,
  booking_id INT NOT NULL,
  invoice_no VARCHAR(20) NOT NULL,
  issue_date DATE NOT NULL,
  due_date DATE NOT NULL,
  total_amount DECIMAL(10,2) NOT NULL,
  amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  payment_status VARCHAR(15) NOT NULL DEFAULT 'Unpaid',
  reference_no VARCHAR(20) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (invoice_id),
  UNIQUE KEY uq_invoices_booking (booking_id),
  UNIQUE KEY uq_invoices_invoice_no (invoice_no),
  UNIQUE KEY uq_invoices_reference_no (reference_no),
  KEY idx_invoices_due_status (due_date, payment_status),
  CONSTRAINT chk_invoices_amounts CHECK (
    total_amount >= 0 AND amount_paid >= 0 AND amount_paid <= total_amount
  ),
  CONSTRAINT chk_invoices_payment_status
    CHECK (payment_status IN ('Unpaid', 'Partially Paid', 'Paid', 'Overdue')),
  CONSTRAINT fk_invoices_booking
    FOREIGN KEY (booking_id) REFERENCES bookings_reservations (booking_id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS invoice_items (
  item_id INT NOT NULL AUTO_INCREMENT,
  invoice_id INT NOT NULL,
  description VARCHAR(150) NOT NULL,
  quantity INT NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL,
  line_total DECIMAL(10,2) NOT NULL,
  PRIMARY KEY (item_id),
  KEY idx_invoice_items_invoice (invoice_id),
  CONSTRAINT chk_invoice_items_quantity CHECK (quantity > 0),
  CONSTRAINT chk_invoice_items_amounts CHECK (
    unit_price >= 0 AND line_total >= 0
  ),
  CONSTRAINT fk_invoice_items_invoice
    FOREIGN KEY (invoice_id) REFERENCES invoices (invoice_id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clients_inquiries (
  client_id INT NOT NULL AUTO_INCREMENT,
  customer_id INT NULL,
  package_id INT NULL,
  full_name VARCHAR(60) NOT NULL,
  email VARCHAR(100) NOT NULL,
  contact_number VARCHAR(15) NOT NULL,
  message TEXT NOT NULL,
  inquiry_status VARCHAR(15) NOT NULL DEFAULT 'New',
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (client_id),
  KEY idx_clients_inquiries_customer_submitted (customer_id, submitted_at),
  KEY idx_clients_inquiries_package (package_id),
  KEY idx_clients_inquiries_status_submitted (inquiry_status, submitted_at),
  CONSTRAINT chk_clients_inquiries_status
    CHECK (inquiry_status IN ('New', 'Responded', 'Closed')),
  CONSTRAINT fk_clients_inquiries_customer
    FOREIGN KEY (customer_id) REFERENCES customers (customer_id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_clients_inquiries_package
    FOREIGN KEY (package_id) REFERENCES tour_packages (package_id)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  id INT NOT NULL AUTO_INCREMENT,
  identifier VARCHAR(100) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_login_attempts_identifier_ip_time (identifier, ip_address, attempted_at),
  KEY idx_login_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
