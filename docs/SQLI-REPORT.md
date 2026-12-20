# SQL construction and injection review

## Result

- Production PHP has **103 PDO `prepare()` call sites** across API endpoints and `database/create-admin.php`.
- No production PHP `PDO::query()` or `PDO::exec()` call sites were found.
- Prepared values include IDs, names, search patterns, statuses, and pagination values. `LIKE` patterns are bound as complete values. `LIMIT` and `OFFSET` are bound as integer parameters.
- SQL syntax fragments that cannot be bound (identifiers, sort direction, date operators, fixed filter expressions) are selected from code-defined lookup arrays or assembled only from fixed source-code literals. No request value is concatenated into SQL.
- The test runner now uses one fixed `DROP TABLE` statement for its known tables and a bound passenger lookup ID; it no longer interpolates table names or a numeric ID.
- This is a source review plus the stated payload probe, not proof against every possible injection or database behavior.

## Dynamic SQL fragments

| File and lines | Dynamic fragment | Why it cannot be bound | Allowlist / value handling |
|---|---|---|---|
| `teyvat-travels/api/bookings.php:64-71` | Invoice lookup column | SQL parameters represent values, not column identifiers. | `invoice_no` and `reference_no` keys map to complete literal query strings; unsupported keys throw. Generated value uses `:value`. |
| `teyvat-travels/api/bookings.php:281-300` | Date comparison predicates and filter `WHERE` | Operators and predicate shape are SQL syntax. | `date_from`/`date_to` map to literal `>=`/`<=` predicates; validated dates are bound. Other status/package/search predicates are fixed literals; corresponding request values go in `$params`. |
| `teyvat-travels/api/bookings.php:310-358` | `ORDER BY` column/direction and assembled filters | Identifiers and sort keywords are SQL syntax. | Sort keys map to six literal column names; `asc`/`desc` map to literal `ASC`/`DESC`. Request text only selects a known key. Pagination uses bound integers. |
| `teyvat-travels/api/customer.php:40-49` | Customer-owned booking/inquiry lookup | Table and column identifiers cannot be value parameters. | `booking` and `inquiry` map to complete fixed query strings; IDs and owner ID are bound. |
| `teyvat-travels/api/customer.php:122-148` | My Bookings filter predicate | Predicate shape is SQL syntax. | `all`, `upcoming`, `past`, and `cancelled` map to fixed SQL predicates after filter validation; customer ID is bound. Status `IN` values are fixed literals. |
| `teyvat-travels/api/departures.php:59-83` | Departure date-range predicates and assembled `WHERE` | Comparison operator is SQL syntax. | `from`/`to` select literal `>=`/`<=` predicates; validated dates and package IDs are bound. Remaining predicates are fixed source literals. |
| `teyvat-travels/api/dashboard.php:19-39` | Dashboard date-range predicates and assembled `WHERE` | Comparison operator is SQL syntax. | `from`/`to` select complete literal predicates; date values are validated and bound. |
| `teyvat-travels/api/inquiries.php:38-56` | Optional status/search `WHERE` composition | Optional predicates alter query shape. | Each predicate is a fixed source-code string; status and complete `LIKE` pattern are bound values. Search text is never inserted into SQL. |
| `teyvat-travels/tests/run-all.php:59, 860-881` | Test-table reset and passenger lookup | DDL identifiers are not bindable; passenger ID is a value. | Reset names are now a fixed literal list. Passenger ID uses `:booking_id`; no dynamic SQL is needed. |

`IN` clauses in application SQL use fixed enum values such as booking and payment statuses; no request-provided list is interpolated. The `LIKE` wildcard characters added around the user's search are part of the bound value. `%` and `_` retain their normal wildcard meaning, which can broaden search matches but does not add SQL syntax.

## Prepared statement call-site inventory

These are all 103 production PHP `prepare()` locations, grouped by file. Locations are one-based source lines.

| File | Count | Lines |
|---|---:|---|
| `teyvat-travels/api/bookings.php` | 30 | 71, 107, 136, 166, 179, 197, 211, 220, 331, 343, 388, 406, 411, 442, 460, 483, 514, 550, 552, 559, 567, 578, 585, 620, 644, 660, 673, 690, 722, 741 |
| `teyvat-travels/api/customer.php` | 24 | 49, 131, 155, 159, 192, 203, 228, 251, 274, 283, 308, 318, 323, 337, 343, 350, 353, 384, 407, 409, 427, 449, 457, 465 |
| `teyvat-travels/api/dashboard.php` | 3 | 40, 53, 82 |
| `teyvat-travels/api/departures.php` | 13 | 31, 75, 122, 130, 143, 159, 171, 215, 223, 236, 269, 277, 285 |
| `teyvat-travels/api/inquiries.php` | 7 | 50, 61, 88, 116, 125, 154, 159 |
| `teyvat-travels/api/packages.php` | 13 | 23, 172, 175, 198, 202, 215, 231, 242, 263, 279, 290, 295, 309 |
| `teyvat-travels/api/auth/admin-login.php` | 1 | 30 |
| `teyvat-travels/api/auth/login.php` | 1 | 29 |
| `teyvat-travels/api/auth/login_helpers.php` | 5 | 14, 19, 25, 38, 51 |
| `teyvat-travels/api/auth/me.php` | 2 | 31, 55 |
| `teyvat-travels/api/auth/register.php` | 2 | 36, 42 |
| `teyvat-travels/database/create-admin.php` | 2 | 111, 137 |
| **Total** | **103** | |

The test runner has 7 `prepare()` sites (lines 96, 111, 123, 181, 189, 860, 881), 2 static `query()` sites (388, 398), and 9 static `exec()` sites (54, 55, 59, 79, 108, 110, 482, 497, 511). The direct `query()` calls read fixed metadata/test SQL; `exec()` calls perform fixed test setup, DDL import, or fixed test cleanup statements. None receives request data.

## Static SQL files and statement inventory

The statements below are static SQL script statements, not runtime SQL assembled from HTTP input:

- `teyvat-travels/database/schema.sql`: ten `CREATE TABLE IF NOT EXISTS` statements at lines 3, 16, 27, 54, 70, 98, 113, 139, 157, and 181.
- `teyvat-travels/database/seed.sql`: three inserts/upserts at lines 2, 11, and 58.
- `teyvat-travels/database/seed-demo.sql`: two idempotent account upserts at lines 1 and 10.
- `teyvat-travels/database/seed-demo-bookings.sql`: four guarded inserts at lines 1, 27, 66, and 84.
- `teyvat-travels/database/migrate-legacy-prepare.sql`: database selection and one static `RENAME TABLE` statement beginning at lines 4 and 6.
- `teyvat-travels/database/migrate-legacy-copy.sql`: database selection and ten fixed `INSERT ... SELECT` migrations beginning at lines 3, 6, 12, 19, 29, 43, 49, 68, 84, 91, and 101.
- `teyvat-travels/database/migrate-legacy-cleanup.sql`: database selection and six static `DROP TABLE` statements beginning at lines 2, 4, 5, 6, 7, 8, and 9.

The `CONCAT()` calls in the legacy migration transform stored legacy rows; they do not construct SQL text.

## Payload evidence

- Read-only search payload containing a quote/boolean/comment sequence returned HTTP 200 and zero results; no SQL error or expanded result set was observed.
- A catalog XSS payload was also tested in-browser and rendered as text; see `TEST-CASES.md`.
- The full suite result was 29 passed, 0 failed, including the last-seat concurrency test, ownership/IDOR case, CSRF route sweep, and login throttling.

## Likely professor questions

1. **Why not bind a column name or `ASC`/`DESC`?** Prepared parameters represent data values, not SQL identifiers or keywords, so the code maps validated keys to fixed literals.
2. **How is the booking sort protected?** The request can select only a known column key and one of two direction keys; neither raw string is inserted into the query.
3. **Is search safe with `LIKE`?** The entire wildcard pattern is a bound parameter. `%` and `_` still act as search wildcards, which affects matching breadth, not SQL parsing.
4. **How are date comparisons built?** The `from` and `to` keys select literal comparison predicates; strict date parsing happens before the date value is bound.
5. **How does the race test relate to SQL safety?** It is a separate transaction/capacity invariant: concurrent requests for the last seat yielded one winner and one conflict. It is not evidence that every SQL statement is safe.
6. **Does one SQLi payload prove there are no injection vulnerabilities?** No. It is one targeted probe. The stronger evidence is code inspection of all runtime SQL sites, bound request values, fixed lookup arrays, and the limited suite; exhaustive proof is not claimed.
