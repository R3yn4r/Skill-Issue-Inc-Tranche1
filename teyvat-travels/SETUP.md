# Teyvat Travels — Laragon setup

## 1. Place the project

For the requested URL, put the project contents in:

```text
C:\laragon\www\teyvat-travels\
```

The root `index.html` should then be at `C:\laragon\www\teyvat-travels\index.html`.
If you keep this repository nested under another folder, use its corresponding longer
URL instead (for example, `http://localhost/Skill-Issue-Inc-Tranche1/teyvat-travels/`).

## 2. Start the local services

Open Laragon and select **Start All**. Apache and MySQL/MariaDB must be running.

## 3. Create and seed the database

Open Laragon's database client (for example, **Menu → Database → HeidiSQL**) and connect
to the local MySQL/MariaDB server. Open and execute `database/schema.sql` first, then
execute `database/seed.sql`. The schema creates and selects the `teyvat_travels` database.

## 4. Configure PHP

Copy `api/config.example.php` to `api/config.local.php`, then set the local host,
database name, user and password. The local file is ignored by Git and must not be
committed. The app reads it on the server; optional `TT_DB_HOST`, `TT_DB_NAME`,
`TT_DB_USER` and `TT_DB_PASSWORD` environment variables override its values.

Use a dedicated account rather than MySQL `root`. In HeidiSQL, connected as a MySQL
administrator, create the runtime and test accounts (replace each password placeholder
with a different random password before running the SQL):

```sql
CREATE USER 'teyvat_app'@'127.0.0.1' IDENTIFIED BY '<unique-random-app-password>';
GRANT SELECT, INSERT, UPDATE, DELETE ON teyvat_travels.* TO 'teyvat_app'@'127.0.0.1';

CREATE DATABASE IF NOT EXISTS teyvat_travels_test
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'teyvat_test'@'127.0.0.1' IDENTIFIED BY '<different-random-test-password>';
GRANT ALL PRIVILEGES ON teyvat_travels_test.* TO 'teyvat_test'@'127.0.0.1';

ALTER USER 'root'@'localhost' IDENTIFIED BY '<different-random-root-password>';
```

Changing the root password may require updating Laragon's saved database connection.
Do not use the test user for the app database or the app user for tests. The API blocks
direct access to configuration files. For deployment, keep configuration outside the
web root when possible and use HTTPS.

## 4a. Isolated test database

The app uses the database named in `api/config.local.php` unless `TT_ENV=test` is set.
In test mode, `api/config.php` reads only `tests/config.test.local.php` and refuses any
database name other than `teyvat_travels_test`. Create that ignored local file with the
test account settings:

```php
<?php
return [
    'host' => '127.0.0.1',
    'name' => 'teyvat_travels_test',
    'user' => 'teyvat_test',
    'password' => '<the-random-test-password>',
    'charset' => 'utf8mb4',
];
```

The test user has privileges only on `teyvat_travels_test.*`. The test runner drops and
recreates tables only inside that existing database; it never creates or drops a
database. It creates fresh random test passwords each run.

Run the test suite from PowerShell in the repository root:

```powershell
& 'C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' .\teyvat-travels\tests\run-all.php
```

To switch the Apache-served app to the test database manually, temporarily add this line
to `teyvat-travels\.htaccess`:

```apache
SetEnv TT_ENV test
```

Remove that line to switch back to the normal `teyvat_travels` database. For PHP CLI,
use `$env:TT_ENV='test'`; remove it with `Remove-Item Env:TT_ENV` when done. Do not point
the test runner at a non-local URL or rename the test database.

## 4b. Create the first admin

The seed file no longer creates demo users. After configuring `api/config.local.php` and
importing the normal schema and package seed, create the first administrator from a
PowerShell terminal in the repository root:

```powershell
php .\teyvat-travels\database\create-admin.php
```

The CLI asks for an email and a password of at least 12 characters, confirms the
password, hashes it with `password_hash()`, and refuses duplicate emails. Password input
is hidden in supported terminals; if a terminal cannot hide it, enter it only in a
private local console.

## 5. Open and verify

Open **http://localhost/teyvat-travels/** through Apache. The homepage and nation booking
dialogs request active packages and departure dates from `api/packages.php`.

Do not use VS Code Live Server for this project: it does not execute PHP endpoints.
Use `html/signin.html` for the protected admin sign-in and `html/customer-signin.html` for
customer registration and sign-in. Admin booking, availability, inquiry, dashboard and
payment views require a server-side admin session. Customer account pages require a
server-side customer session.

Booking requests are stored by `api/bookings.php`; the server calculates prices and locks
departure rows while checking capacity. Admin mutations require a CSRF token from the
authenticated session and are authorized by server-side role checks.

## 6. Phase 4 smoke checks

1. Sign in as an admin, then open the Bookings, Availability, Inquiries, Payments and
   Dashboard views; each should load records from MySQL/MariaDB.
2. In Availability, create a future departure. Edit its capacity and mark/unmark it as
   unavailable; a capacity below its Pending plus Confirmed guest count must be rejected.
3. On a nation page, submit a guest booking for an available date. Confirm it appears in
   the admin Bookings view with a server-generated reference and a `Guest` label.
4. Sign in as a customer and submit another booking; the admin view should label it
   `Registered customer`.
5. Confirm a Pending booking, then try to confirm another booking when capacity is full.
   The server must reject the change. Cancel or reject a booking and verify its held seats
   become available again.
6. Record payment for a Confirmed or Completed booking and verify its recorded date and
   status in the Payments view.
7. Save a reply draft, mark an inquiry Responded, close it, and reopen it. The site stores
   the reply; opening the mail link is still a separate manual action and does not send email.
8. For the last available seat, submit two booking requests at nearly the same time. Only
   one may succeed.

The automated write-flow and security checks are in `tests\run-all.php`. They reset only
the test database and leave the normal database selection unchanged.
