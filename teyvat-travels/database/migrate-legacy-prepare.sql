-- Back up teyvat_travels before proceeding. Run once against the old schema.
-- Then run schema.sql, followed by migrate-legacy-copy.sql.
-- This only renames the old tables; it does not delete or transform any rows.
USE teyvat_travels;

RENAME TABLE
  users TO legacy_users,
  packages TO legacy_packages,
  departures TO legacy_departures,
  bookings TO legacy_bookings,
  inquiries TO legacy_inquiries,
  auth_login_attempts TO legacy_auth_login_attempts;
