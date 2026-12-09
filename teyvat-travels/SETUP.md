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

Edit `api/config.php` to match your local database server:

- Host: `127.0.0.1`
- Database: `teyvat_travels`
- User/password: the account configured in Laragon (a default local install commonly uses
  `root` with an empty password)
- Charset: `utf8mb4`

Keep database credentials in this PHP file only; do not copy them into JavaScript or HTML.
The `api/.htaccess` file blocks direct web access to the config and shared PHP files.
For a deployed site, move configuration outside the web root and load it from a protected
server-side path.

## 5. Open and verify

Open **http://localhost/teyvat-travels/** through Apache. The homepage and nation booking
dialogs request active packages and departure dates from `api/packages.php`.

Do not use VS Code Live Server for this project: it does not execute PHP endpoints.
The Phase 1 admin package list and mutations require an admin session; real admin login and
authorization are being added in Phase 2, so those operations are not usable from the
current demo sign-in yet.
