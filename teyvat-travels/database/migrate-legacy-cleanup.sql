-- Run only after verifying the migrated ERD tables and row counts.
USE teyvat_travels;
SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE legacy_inquiries;
DROP TABLE legacy_bookings;
DROP TABLE legacy_departures;
DROP TABLE legacy_packages;
DROP TABLE legacy_auth_login_attempts;
DROP TABLE legacy_users;
SET FOREIGN_KEY_CHECKS = 1;
