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
