# Teyvat Travels ERD and schema comparison

## Source and verification status

The supplied source is [`Tranche4_Erd.drawio`](./Tranche4_Erd.drawio), titled “Teyvat Travel Services - Tranche 4 ERD (Crow's Foot).” Its nine entities and ten edges were parsed and compared with `teyvat-travels/database/schema.sql` and the imported `teyvat_travels_test` metadata. The test database's columns, types, nullability, keys, and foreign keys were queried from `information_schema`.

The SQL schema includes `login_attempts`, which is absent from the source ERD and is the one **allowed addition**. Three minimum-cardinality differences remain: the ERD requires at least one invoice per booking, at least one invoice item per invoice, and at least one passenger per booking, while the SQL constraints allow zero in each child set.

## Mermaid ERD from the source drawing, with allowed addition

```mermaid
erDiagram
    users_admins {
        int admin_id PK
        varchar(50) username UK
        varchar(255) password_hash
        varchar(100) email UK
        varchar(50) role
        timestamp created_at
    }
    customers {
        int customer_id PK
        varchar(60) full_name
        varchar(100) email UK
        varchar(15) contact_number
        varchar(255) password_hash
        timestamp created_at
    }
    tour_packages {
        int package_id PK
        varchar(10) package_code UK
        int created_by FK
        varchar(20) nation
        varchar(100) package_name
        text description
        text featured_stops
        int duration_days
        int duration_nights
        decimal(10,2) base_price
        int max_group_size
        varchar(10) status
    }
    departures {
        int departure_id PK
        int package_id FK
        date departure_date
        int total_slots
        varchar(15) status
    }
    bookings_reservations {
        int booking_id PK
        int customer_id FK
        int departure_id FK
        int reviewed_by FK
        int num_guests
        varchar(15) booking_status
        timestamp reviewed_at
        timestamp created_at
    }
    passengers {
        int passenger_id PK
        int booking_id FK
        varchar(60) full_name
        int age
        varchar(15) contact_number
        varchar(255) notes
    }
    invoices {
        int invoice_id PK
        int booking_id FK, UK
        varchar(20) invoice_no UK
        date issue_date
        date due_date
        decimal(10,2) total_amount
        decimal(10,2) amount_paid
        varchar(15) payment_status
        varchar(20) reference_no UK
        timestamp created_at
    }
    invoice_items {
        int item_id PK
        int invoice_id FK
        varchar(150) description
        int quantity
        decimal(10,2) unit_price
        decimal(10,2) line_total
    }
    clients_inquiries {
        int client_id PK
        int customer_id FK
        int package_id FK
        varchar(60) full_name
        varchar(100) email
        varchar(15) contact_number
        text message
        varchar(15) inquiry_status
        timestamp submitted_at
    }
    login_attempts {
        int id PK
        varchar(100) identifier
        varchar(45) ip_address
        timestamp attempted_at
    }

    users_admins ||--o{ tour_packages : creates
    users_admins o|--o{ bookings_reservations : reviews
    customers ||--o{ bookings_reservations : makes
    customers o|--o{ clients_inquiries : submits
    tour_packages ||--o{ departures : schedules
    tour_packages o|--o{ clients_inquiries : concerns
    departures ||--o{ bookings_reservations : receives
    bookings_reservations ||--|{ passengers : lists
    bookings_reservations ||--|| invoices : billed_by
    invoices ||--|{ invoice_items : itemizes
```

The nine ERD entities and its ten edges are shown above. The `login_attempts` entity is included as the separately identified allowed SQL addition. The source ERD's `||--||` means exactly one-to-one and `||--|{` means one-to-one-or-many; those source cardinalities are preserved here.

## Table-by-table comparison

| Table | Columns/types and primary/foreign keys | Unique keys, nullability, and differences | Classification |
|---|---|---|---|
| `users_admins` | Names/types and PK `admin_id` match. | Username/email uniqueness matches. ERD does not show field nullability; SQL adds a role CHECK. | CHECK is a schema-only deviation; no column/key mismatch. |
| `customers` | Names/types and PK `customer_id` match. | Unique email matches. ERD does not show field nullability. | No name/type/PK/UK deviation. |
| `tour_packages` | Names/types, PK, package-code UK, creator FK match. | ERD does not show field nullability; SQL adds five CHECK constraints and supporting indexes. | CHECK/index details are schema-only deviations; no column/key mismatch. |
| `departures` | Names/types, PK, package FK match. | ERD does not show field nullability; SQL adds slot/status CHECK constraints and supporting indexes. | CHECK/index details are schema-only deviations; no column/key mismatch. |
| `bookings_reservations` | Names/types, PK, customer/departure/reviewer FKs match. | Optional reviewer relationship agrees with nullable `reviewed_by`; SQL `reviewed_at` is also nullable but the ERD does not specify that field's nullability. SQL adds CHECK constraints and indexes. | `reviewed_at` nullability is not stated by ERD; CHECK/index details are schema-only deviations. |
| `passengers` | Names/types, PK and booking FK match. | SQL `notes` is nullable but the ERD does not specify column nullability. The minimum child count differs; see edge 8. SQL adds an age CHECK and index. | Minimum cardinality is a deviation; notes nullability is not specified in ERD; CHECK/index details are schema-only deviations. |
| `invoices` | Names/types, PK, invoice-number/reference-number UK, and booking FK match. | SQL also makes `booking_id` UNIQUE; the field label in the ERD does not mark UK, although the 1:1 edge implies it. SQL does not require every booking to have an invoice. | Missing explicit UK annotation and minimum-cardinality difference are deviations. |
| `invoice_items` | Names/types, PK and invoice FK match. | SQL allows zero items, while the ERD requires one or more. SQL adds quantity/amount CHECK constraints and an index. | Minimum cardinality is a deviation; CHECK/index details are schema-only deviations. |
| `clients_inquiries` | Names/types, PK and customer/package FKs match. | Optional ERD edges agree with nullable SQL customer/package FKs. SQL adds a status CHECK and supporting indexes. | CHECK/index details are schema-only deviations; no column/key mismatch. |
| `login_attempts` | SQL-only table; no source-ERD entity or relationship. | Used for login throttling. | **Allowed addition** per requirement. |

Across the nine shared tables, column names and declared SQL types match the ERD. The source ERD does not encode `NOT NULL`/`NULL` on every attribute; the nullable `reviewed_at` and `passengers.notes` fields therefore cannot be called mismatches from this drawing alone. Nullable reviewer/customer/package foreign keys do agree with the optional relationship ends.

The SQL adds secondary indexes that are not drawn: package creator/status-nation; departure package-date/status-date; booking customer-created/departure-status/reviewer/status-created; passenger booking; invoice due-status; invoice-item invoice; and inquiry customer-submitted/package/status-submitted. These are implementation-level indexing deviations, not extra entities or relationships. The allowed-extra-table exception applies only to `login_attempts`.

## Relationship-by-relationship comparison

| # | Draw.io relationship | Draw.io cardinality | Live SQL cardinality | Difference / classification |
|---:|---|---|---|---|
| 1 | `users_admins.admin_id` → `tour_packages.created_by` | One admin per package; an admin has zero or many packages. | Same. | Match. |
| 2 | `users_admins.admin_id` → `bookings_reservations.reviewed_by` | Zero or one reviewer per booking; an admin reviews zero or many bookings. | Same. | Match. |
| 3 | `tour_packages.package_id` → `departures.package_id` | One package per departure; a package has zero or many departures. | Same. | Match. |
| 4 | `departures.departure_id` → `bookings_reservations.departure_id` | One departure per booking; a departure has zero or many bookings. | Same. | Match. |
| 5 | `customers.customer_id` → `bookings_reservations.customer_id` | One customer per booking; a customer has zero or many bookings. | Same. | Match. |
| 6 | `bookings_reservations.booking_id` → `invoices.booking_id` | Exactly one invoice per booking, and each invoice has one booking. | Each invoice has one booking; each booking has zero or one invoice. | **Deviation:** SQL cannot enforce the ERD's minimum of one invoice per booking. |
| 7 | `invoices.invoice_id` → `invoice_items.invoice_id` | One or more items per invoice; each item has one invoice. | Zero or many items per invoice; each item has one invoice. | **Deviation:** SQL permits invoices with no items. |
| 8 | `bookings_reservations.booking_id` → `passengers.booking_id` | One or more passengers per booking; each passenger has one booking. | Zero or many passengers per booking; each passenger has one booking. | **Deviation:** SQL permits bookings with no passengers. |
| 9 | `tour_packages.package_id` → `clients_inquiries.package_id` | Zero or one package per inquiry; a package has zero or many inquiries. | Same. | Match. |
| 10 | `customers.customer_id` → `clients_inquiries.customer_id` | Zero or one customer per inquiry; a customer has zero or many inquiries. | Same. | Match. |

SQL delete actions: core customer/package/departure/booking/invoice history is restricted where defined; reviewer and inquiry links use SET NULL; passengers and invoice items cascade with their parent. These actions are not expressed by the source ERD.

## What changed since Tranche 3 and why

This section describes the Tranche 4 model shown in the supplied ERD and corresponding application code. The original Tranche 3 source was not supplied, so historical changes are summarized from the requested scope rather than a file-to-file diff.

- **Roles and sessions:** `users_admins.role` distinguishes `Director` and `Admin`; customer accounts remain separate. Role-specific sessions and route guards prevent cross-portal access.
- **Departures and slots:** package inventory is separated from dated departures, each with a total slot count and Open/Full/Closed status. This allows availability and last-seat capacity checks per date.
- **Invoice-tracked bookings:** each booking can have at most one invoice, with unique invoice/reference numbers, itemized fare lines, payment totals/status, and a due date. The customer portal derives a payment countdown from the due date.
- **Passenger manifests:** passenger details are stored per booking so customers and Directors can read/update the manifest under ownership and payment-state rules.
- **Login throttling:** `login_attempts` records identifier/IP/time for throttling; it is absent from the source nine-table ERD and is the stated permitted supporting-table addition.
