# Teyvat Travels — Laragon setup

## 1. Place the project

For the requested URL, put the project contents in:

```text
C:\laragon\www\teyvat-travels\
```

The root `index.html` should then be at `C:\laragon\www\teyvat-travels\index.html`.
If you keep this repository nested under another folder, use its corresponding longer
URL (for example, `http://localhost/Skill-Issue-Inc-Tranche1/teyvat-travels/`).

## 2. Start local services

Open Laragon and select **Start All**. Apache and MySQL/MariaDB must be running.

## 3. Create the ERD database

In Laragon's database client, execute `database/schema.sql`. It creates and selects
`teyvat_travels` using InnoDB and utf8mb4.

For a new installation, configure PHP as described below, create the first administrator
with `php database/create-admin.php`, and then execute `database/seed.sql` to add the
seven packages and sample departures. The seed requires at least one administrator
because every package has a required `created_by` foreign key.

### Migrating an existing installation

Back up the old `teyvat_travels` database before beginning. Do not run these migration
steps on a database you are not prepared to change:

1. Execute `database/migrate-legacy-prepare.sql` once to rename the old tables while
   preserving their rows.
2. Execute `database/schema.sql` to create the ERD tables.
   If the old database has no administrator account, configure PHP and create one with
   `database/create-admin.php` before running the copy step; every migrated package
   needs a required creator.
3. Execute `database/migrate-legacy-copy.sql` to migrate linked customers, packages,
   departures, customer bookings, invoices, inquiry data, and login-attempt history.
   Guest bookings are intentionally not migrated because the ERD requires a customer.
   Existing bookings have no passenger-level details, so the migration creates
   `Passenger N` placeholders with age `0` and a note explaining the legacy limitation.
   Existing admin accounts receive `admin_<id>` usernames.
4. Verify row counts and data in the new tables before executing
   `database/migrate-legacy-cleanup.sql` to remove the renamed legacy tables.
5. Execute `database/seed.sql` if the seven canonical packages or sample departures
   should be added.

The migration scripts are for a manually reviewed, backed-up database migration; they
are not run by the website. Do not run the migration against `teyvat_travels_test`.

## 4. Configure PHP and database users

Copy `api/config.example.php` to `api/config.local.php`, then configure the local host,
database name, user and password. The ignored local file must not be committed. Optional
`TT_DB_HOST`, `TT_DB_NAME`, `TT_DB_USER` and `TT_DB_PASSWORD` environment variables
override its values.

The website's PDO connection must use a dedicated, limited MySQL account, never `root`.
For example, connected as a MySQL administrator, create the app and test accounts
(replace placeholders locally with different random passwords):

```sql
CREATE USER 'teyvat_app'@'127.0.0.1' IDENTIFIED BY '<unique-random-app-password>';
GRANT SELECT, INSERT, UPDATE, DELETE ON teyvat_travels.* TO 'teyvat_app'@'127.0.0.1';

CREATE DATABASE IF NOT EXISTS teyvat_travels_test
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'teyvat_test'@'127.0.0.1' IDENTIFIED BY '<different-random-test-password>';
GRANT ALL PRIVILEGES ON teyvat_travels_test.* TO 'teyvat_test'@'127.0.0.1';
```

Changing the MySQL root password is a local server-administration task and is not
required by this application. The API blocks direct access to configuration files.
For deployment, keep configuration outside the web root where possible and use HTTPS.

### Isolated test database

The app uses the database named in `api/config.local.php` unless `TT_ENV=test` is set.
In test mode, `api/config.php` reads only `tests/config.test.local.php` and refuses any
database name other than `teyvat_travels_test`. Create that ignored local file using
the test account:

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

The test account has privileges only on `teyvat_travels_test.*`. The test runner drops
and recreates tables only inside that existing database; it never creates or drops a
database. It refuses non-local HTTP URLs. Keep the application database config separate.

Run the suite from PowerShell in the repository root:

```powershell
& 'C:\laragon\bin\php\php-8.3.33-Win32-vs16-x64\php.exe' .\teyvat-travels\tests\run-all.php
```

For PHP CLI, set `$env:TT_ENV='test'`; remove it with
`Remove-Item Env:TT_ENV` when done. Do not point the test runner at a non-local URL or
rename the test database.

## 5. Open and verify

Open **http://localhost/teyvat-travels/** through Apache. PHP must run through Apache;
VS Code Live Server does not execute PHP endpoints. Use `html/signin.html` for the
administrator sign-in and `html/customer-signin.html` for customer registration/sign-in.
Customer and admin sessions are separate; an account in one role cannot use the other
role's protected endpoints.
