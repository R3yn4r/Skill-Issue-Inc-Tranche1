# Teyvat Travels

A PHP and MySQL travel-booking application for customers and Directors/Admins. This repository contains the application in `teyvat-travels/`.

## Tech stack

- PHP 8.3 (tested with PHP 8.3.33)
- MySQL 8.0 or later (tested with MySQL 8.4.3)
- Apache, HTML, CSS, and vanilla JavaScript
- PDO MySQL with native prepared statements

Laragon is the recommended Windows setup. XAMPP can also be used if it supplies the required PHP extensions and a compatible MySQL server; XAMPP itself was not used for this verification.

## Folder structure

```text
teyvat-travels/
  api/          PHP API endpoints and local configuration
  assets/       Static assets
  css/          Page stylesheets
  database/     Schema, seeds, and legacy migration SQL
  html/         Customer and Director pages
  images/       Site images
  js/           Browser-side behavior
  logs/         Local PHP error log
  tests/        Isolated test runner and local test configuration
  videos/       Local video assets
```

## Requirements

- Laragon or XAMPP with Apache and PHP 8.3
- MySQL 8.0+ (InnoDB, `utf8mb4`)
- PHP extensions `pdo_mysql`, `mbstring`, and `json`
- A MySQL account with database-administration permission for creating the database and limited application account

## Local setup

Run the imports in exactly this order. Use a new local database; do not import over a database containing data you need.

1. Start Apache and MySQL in Laragon/XAMPP. In the database client, create and select the database:

   ```sql
   CREATE DATABASE teyvat_travels
     CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   ```

2. With `teyvat_travels` selected, import `teyvat-travels/database/schema.sql`.
3. Import `teyvat-travels/database/seed.sql`.
4. Import `teyvat-travels/database/seed-demo.sql`.
5. Create the limited application account. Replace the placeholder locally with a unique random value; never commit that value:

   ```sql
   CREATE USER 'teyvat_app'@'127.0.0.1'
     IDENTIFIED BY 'REPLACE_LOCALLY_WITH_A_RANDOM_SECRET';
   GRANT SELECT, INSERT, UPDATE, DELETE
     ON teyvat_travels.* TO 'teyvat_app'@'127.0.0.1';
   ```

6. From the repository root, copy the example configuration:

   ```powershell
   Copy-Item .\teyvat-travels\api\config.example.php .\teyvat-travels\api\config.local.php
   ```

   Edit `teyvat-travels/api/config.local.php` locally to use host `127.0.0.1`, database `teyvat_travels`, user `teyvat_app`, and the random password chosen in step 5. This ignored file must not be committed. Environment variables `TT_DB_HOST`, `TT_DB_NAME`, `TT_DB_USER`, and `TT_DB_PASSWORD` can override its values.

7. Open `http://localhost/Skill-Issue-Inc-Tranche1/teyvat-travels/` when this checkout is directly under Laragon's `www` directory. For another clone folder, substitute that folder name in the URL. PHP pages must be served by Apache; VS Code Live Server does not run PHP.

The imports deliberately create the local-grading Director account from a bcrypt hash. `database/create-admin.php` remains available for adding an administrator from the CLI. Change the demo account passwords after grading; do not use them in a deployed environment.

### Optional: load for the recorded demo

After step 4, import `teyvat-travels/database/seed-demo-bookings.sql` into the selected database to add four sample bookings for the seeded demo customer: Pending/unpaid, Confirmed/partially paid, Confirmed/paid, and Cancelled. Each has an invoice, an itemized fare, and two passengers; departure dates are in January and February 2027. This is optional and is intended to give the KPI cards and booking queue demo data. The import is safe to rerun.

### Legacy database migration

These scripts are for a manually reviewed, backed-up legacy database, not for a fresh installation. Do not run them against `teyvat_travels_test`.

1. Back up the legacy database.
2. Run `database/migrate-legacy-prepare.sql` once to rename the old tables.
3. Run `database/schema.sql` with the target database selected.
4. Run `database/create-admin.php` if an administrator is not already present; migrated packages require a creator.
5. Run `database/migrate-legacy-copy.sql`.
6. Verify migrated row counts and relationships before running `database/migrate-legacy-cleanup.sql`.
7. Run `database/seed.sql` only if canonical packages or sample departures are still needed.

Guest bookings are intentionally not migrated because customer bookings require an account. Legacy bookings have no passenger-level details, so the migration creates placeholder passenger records with age `0` and a note describing the limitation. Existing admin usernames are migrated as `admin_<id>`.

## Database configuration

`api/config.example.php` is a template only. The application reads `api/config.local.php` in normal mode. Keep the app account limited to `SELECT`, `INSERT`, `UPDATE`, and `DELETE`; do not run the website as a database administrator.

For tests, create a separate database named `teyvat_travels_test` and a local-only `tests/config.test.local.php` returning this shape:

```sql
CREATE DATABASE teyvat_travels_test
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'teyvat_test'@'127.0.0.1'
  IDENTIFIED BY 'REPLACE_LOCALLY_WITH_A_RANDOM_TEST_SECRET';
GRANT ALL PRIVILEGES ON teyvat_travels_test.*
  TO 'teyvat_test'@'127.0.0.1';
```

Replace the test-secret placeholder locally. The test account is intentionally restricted to the disposable test database.

```php
<?php
return [
    'host' => '127.0.0.1',
    'name' => 'teyvat_travels_test',
    'user' => 'teyvat_test',
    'password' => '<local-test-account-secret>',
    'charset' => 'utf8mb4',
];
```

The test runner refuses other database names and only drops/recreates tables inside `teyvat_travels_test`. Keep this test configuration separate from `api/config.local.php`.

## How to run the tests

From PowerShell at the repository root, point the runner at the Apache URL for this checkout:

```powershell
$env:TT_ENV = 'test'
$env:TT_TEST_BASE_URL = 'http://localhost/Skill-Issue-Inc-Tranche1/teyvat-travels'
php .\teyvat-travels\tests\run-all.php
Remove-Item Env:TT_ENV
Remove-Item Env:TT_TEST_BASE_URL
```

The test account must have privileges only on `teyvat_travels_test`. The suite recreates its tables and inserts temporary test rows. It must not be pointed at the regular application database or a non-local URL.

Current test suite result: **29 passed, 0 failed**.

### Fresh-clone smoke test without the application database

For a safe clean-clone check, use a newly created `teyvat_travels_test` database instead of `teyvat_travels`. Select that test database and perform the same schema → seed → demo-seed import order above; then create the ignored `tests/config.test.local.php` shown in Database configuration. Start the clone with `TT_ENV=test` and open `http://127.0.0.1:8000/`:

```powershell
Set-Location .\teyvat-travels
$env:TT_ENV = 'test'
php -S 127.0.0.1:8000 -t .
```

In another PowerShell window, sign in at `html/signin.html` and `html/customer-signin.html`. This smoke-test mode reads only the test configuration and refuses any database name other than `teyvat_travels_test`; it does not use or modify the regular application database. Stop the local server with Ctrl+C.

## Features per role

### Customer

- Register and sign in with a separate customer session.
- Filter packages and view future departure availability.
- Submit a booking with passenger records and receive an invoice reference, itemized fare, and payment deadline.
- View bookings, invoice line items, payment status/countdown, and passenger records; update passenger details.
- Submit and review inquiries.

### Director/Admin

- Sign in with a separate role-protected session.
- View booking, package, revenue, and departure metrics.
- Search/filter and review the booking queue; confirm/cancel bookings and record payments.
- Create, edit, and delete packages and departures subject to booking-history and capacity rules.
- Read, update, and remove passenger records where the booking/payment state permits.
- Review inquiries and manage their status.

## Security measures

- PDO prepared queries with bound values; dynamic SQL identifiers and sort options are restricted to code-defined allowlists.
- Server-side validation, role checks, customer ownership checks, and CSRF tokens for writes.
- Session ID rotation after login; HttpOnly and SameSite cookie settings.
- Password hashes, generic login errors, and login-attempt throttling.
- HTML escaping for user-controlled content and server-level denial of direct access to private files.
- A separate test database and explicit test-mode database guard.

## Known limitations

- `docs/ERD.md` compares the supplied Draw.io model with the live test schema. It records three cardinality deviations: SQL permits a booking without an invoice, an invoice without line items, and a booking without passengers. It also documents schema-only constraints/indexes and the allowed `login_attempts` addition.
- The original Tranche 3 source was not supplied, so the historical change summary is not a file-to-file comparison.
- The demo credentials are for local grading only. Change them after grading.
- `teyvat_travels_test` is destructive test data: the test runner drops and recreates its tables.
- Architecture paper, presentation script, slides, and video: Submitted separately by email as PDFs and a video link (not stored in the repo).

## Sample credentials (local grading only)

| Account | Username | Email | Password |
|---|---|---|---|
| Director | `director` | `skillissueincteyvat@gmail.com` | `skillissue1234` |
| Customer | — | `customer@teyvat.test` | `TeyvatCustomer123!` |

The customer password is not stored in plaintext: the seed contains a bcrypt hash. This documented local-grading password was verified against that hash. Never use these credentials outside the grading environment.
