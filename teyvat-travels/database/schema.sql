CREATE DATABASE IF NOT EXISTS teyvat_travels
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;
USE teyvat_travels;

-- ERD:
-- users 1---* bookings; users 1---* inquiries
-- packages 1---* departures; packages 1---* bookings
-- departures 1---* bookings; bookings 1---* inquiries (optional reference)
-- Deleting a user unlinks bookings/inquiries; packages and departures referenced by
-- bookings are restricted from deletion so booking history remains intact.

CREATE TABLE IF NOT EXISTS users (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  role ENUM('customer', 'admin') NOT NULL DEFAULT 'customer',
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(254) NOT NULL,
  phone VARCHAR(24) NULL,
  password_hash VARCHAR(255) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  KEY idx_users_role_created (role, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS packages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  code VARCHAR(10) NOT NULL,
  nation VARCHAR(32) NOT NULL,
  name VARCHAR(100) NOT NULL,
  description TEXT NOT NULL,
  stops JSON NOT NULL,
  days TINYINT UNSIGNED NOT NULL,
  nights TINYINT UNSIGNED NOT NULL,
  base_price DECIMAL(10,2) UNSIGNED NOT NULL,
  max_group SMALLINT UNSIGNED NOT NULL,
  image VARCHAR(255) NOT NULL,
  image_alt VARCHAR(255) NOT NULL,
  accent CHAR(7) NOT NULL,
  nation_link VARCHAR(255) NOT NULL,
  badge VARCHAR(80) NOT NULL,
  status ENUM('Active', 'Inactive') NOT NULL DEFAULT 'Active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_packages_code (code),
  KEY idx_packages_status_nation (status, nation),
  CONSTRAINT chk_packages_days CHECK (days > 0),
  CONSTRAINT chk_packages_nights CHECK (nights <= days),
  CONSTRAINT chk_packages_group CHECK (max_group > 0),
  CONSTRAINT chk_packages_accent CHECK (accent REGEXP '^#[0-9A-Fa-f]{6}$')
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS departures (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  package_id BIGINT UNSIGNED NOT NULL,
  travel_date DATE NOT NULL,
  capacity SMALLINT UNSIGNED NOT NULL,
  is_unavailable BOOLEAN NOT NULL DEFAULT FALSE,
  PRIMARY KEY (id),
  UNIQUE KEY uq_departures_package_date (package_id, travel_date),
  UNIQUE KEY uq_departures_package_id_id (package_id, id),
  KEY idx_departures_date_available (travel_date, is_unavailable),
  CONSTRAINT chk_departures_capacity CHECK (capacity > 0),
  CONSTRAINT fk_departures_package
    FOREIGN KEY (package_id) REFERENCES packages (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference VARCHAR(32) NOT NULL,
  user_id BIGINT UNSIGNED NULL,
  guest_name VARCHAR(120) NOT NULL,
  email VARCHAR(254) NOT NULL,
  phone VARCHAR(24) NOT NULL,
  package_id BIGINT UNSIGNED NOT NULL,
  departure_id BIGINT UNSIGNED NOT NULL,
  guests SMALLINT UNSIGNED NOT NULL,
  total_price DECIMAL(12,2) UNSIGNED NOT NULL,
  booking_status ENUM('Pending', 'Confirmed', 'Cancelled', 'Completed', 'Rejected')
    NOT NULL DEFAULT 'Pending',
  payment_status ENUM('Pending', 'Paid') NOT NULL DEFAULT 'Pending',
  payment_recorded_at DATETIME NULL,
  notes VARCHAR(1000) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_bookings_reference (reference),
  KEY idx_bookings_user_created (user_id, created_at),
  KEY idx_bookings_email_reference (email, reference),
  KEY idx_bookings_departure_status (departure_id, booking_status),
  KEY idx_bookings_package_date (package_id, departure_id),
  KEY idx_bookings_status_created (booking_status, created_at),
  CONSTRAINT chk_bookings_guests CHECK (guests > 0),
  CONSTRAINT fk_bookings_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_bookings_package
    FOREIGN KEY (package_id) REFERENCES packages (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_bookings_departure_package
    FOREIGN KEY (package_id, departure_id) REFERENCES departures (package_id, id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS inquiries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id BIGINT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(254) NOT NULL,
  subject VARCHAR(160) NOT NULL,
  message TEXT NOT NULL,
  booking_reference VARCHAR(32) NULL,
  status ENUM('New', 'Responded', 'Closed') NOT NULL DEFAULT 'New',
  admin_reply TEXT NULL,
  replied_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_inquiries_status_created (status, created_at),
  KEY idx_inquiries_user_created (user_id, created_at),
  KEY idx_inquiries_email (email),
  CONSTRAINT fk_inquiries_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE SET NULL,
  CONSTRAINT fk_inquiries_booking
    FOREIGN KEY (booking_reference) REFERENCES bookings (reference)
    ON UPDATE CASCADE ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS auth_login_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  email VARCHAR(254) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_login_attempts_email_ip_time (email, ip_address, attempted_at),
  KEY idx_login_attempts_time (attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
