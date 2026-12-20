# Verification test cases

The automated suite in `teyvat-travels/tests/run-all.php` ran against `teyvat_travels_test`: **29 passed, 0 failed**. “Actual” records that run; manual probe scope is stated rather than generalized.

| ID | Requirement | Steps | Expected result | Actual result |
|---:|---|---|---|---|
| T01 | T4-1, T5-8 | Rebuild schema; enumerate base tables. | Nine application tables plus allowed `login_attempts`; no unsupported table. | PASS: ten expected tables. |
| T02 | T5-5 | Import canonical seed; query package codes. | Seven canonical packages. | PASS: all seven codes present. |
| T03 | T4-3a | Sign in as Director with username; query session. | Director session recognized. | PASS. |
| T04 | T4-2a | Sign in as customer with email; query session. | Customer session recognized. | PASS. |
| T05 | T4-4b | Register without contact number. | HTTP 422; no account created. | PASS. |
| T06 | T4-2a, T4-3a | Use customer session on admin API and admin session on customer API. | Cross-role access denied. | PASS. |
| T07 | T4-4b | Call each write route without CSRF token. | Every write is rejected with HTTP 403. | PASS: 23/23 routes. |
| T08 | T4-2b | Read nation map and package catalog. | Seven presentation entries; package presentation fields included. | PASS. |
| T09 | T4-3d | Create package, try duplicate code, delete unreferenced package. | Creator recorded; duplicate rejected; unused package removable. | PASS. |
| T10 | T4-3d | Create departure; update status and try zero slots. | Status persists; invalid capacity rejected. | PASS. |
| T11 | T4-2a, T4-2c | Submit booking without customer session. | HTTP 401; no guest booking. | PASS. |
| T12 | T4-2c | Submit valid two-guest booking; inspect booking/invoice/items/passengers/due date. | Atomic rows, server-calculated total, two passengers, correct due rule. | PASS. |
| T13 | T4-2c, T4-3c | Submit tampered total/payment/status fields. | Server ignores client totals and status. | PASS. |
| T14 | T4-2c, T4-3d | Hold final slot, reject booking, retry; issue five concurrent attempts. | Pending holds capacity, rejection releases it, exactly one concurrent winner. | PASS in suite; a separate two-server race also returned one HTTP 201 and one HTTP 409. |
| T15 | T4-3c | Confirm booking as Director. | Status and reviewer metadata persist. | PASS. |
| T16 | T4-3c | Record partial payment and attempt overpayment. | Partial state derives correctly; overpayment rejected. | PASS. |
| T17 | T4-2d | Read another customer's booking ID; cancel own Pending booking. | Foreign ID hidden; own cancellation allowed. | PASS. |
| T18 | T4-2d, T4-3e | Replace passenger list with wrong then correct count. | Wrong count rejected; valid update persists. | PASS. |
| T19 | T4-3e | Submit guest inquiry; update it as Director. | Nullable customer link; status update persists. | PASS. |
| T20 | T4-2d | Submit customer inquiry; update profile with invalid then valid contact. | Inquiry links to customer; invalid data rejected. | PASS. |
| T21 | T4-2d | Read an unpaid invoice after due date. | Payment status reports Overdue on read. | PASS. |
| T22 | T4-3e | Read Director invoice/passenger details; edit/delete passengers under allowed and blocked states. | Updates persist; paid/last-passenger deletion safeguards apply. | PASS. |
| T23 | T4-3a | Sign in as Director by username and email. | Both identifiers establish admin session. | PASS. |
| T24 | T4-2a, T4-3a | Compare unknown/wrong login responses; exceed login attempt limit. | Generic errors and throttling for both roles. | PASS. |
| T25 | T5-5 | Inspect demo seed identity/hash and role-protect Director HTML. | Demo identities seeded; customer cannot load Director HTML. | PASS. |
| T26 | T4-2a | Inspect both sign-in tabs and existing-session redirects. | Correct tab URL/state; correct role redirects. | PASS. |
| T27 | T4-2b, T4-2d, T4-3c | Exercise catalog and booking filters across status, sort, search, and paging combinations. | Requests return valid JSON without HTTP 500 for supported filters and invalid edge cases. | PASS: 135 catalog/booking/customer-booking requests. |
| T28 | T4-3b, T4-4a | Exercise inquiry, departure, and dashboard filters across statuses, date ranges, empty and invalid inputs. | Requests return valid JSON without HTTP 500; filter parameters do not break query handling. | PASS: 38 inquiry, departure, and dashboard requests. |
| T29 | T4-2d, T4-4b | Read passenger-bearing customer/admin responses and request private files directly. | Passenger responses are valid JSON; private files are denied. | PASS: `.git/config`, local config, seed SQL, test runner, and logs returned 403/404. |
| SEC-RACE-01 | T4-2c, T4-3d | Send two actual booking requests simultaneously for one remaining slot via separate test servers. | Exactly one succeeds; one conflicts; no overbooking. | PASS: HTTP 201 and HTTP 409; one seat held. |
| SEC-CSRF-01 | T4-4b | Repeat requests for every write route without token. | All writes rejected. | PASS: 23/23 HTTP 403; also T07. |
| SEC-XSS-01 | T4-4b | Store a catalog name containing an image/event-handler payload; render catalog. | Payload is text, no active element/event handler. | PASS for this probe: zero injected image nodes; not an exhaustive sink audit. |
| SEC-SQLI-01 | T4-4a | Send quote/boolean/comment payload to read-only search. | Query stays parameterized; no unintended records or SQL error. | PASS for this payload: HTTP 200, zero results; does not establish exhaustive injection immunity. |
| SEC-IDOR-01 | T4-4b | Read a booking belonging to a second customer. | Foreign record concealed. | PASS: test T17 returned HTTP 404. |
| SEC-FILE-01 | T4-4b | Request `.git/config`, API config, schema, test runner, and log paths. | Private files denied. | PASS: all six probed paths returned HTTP 403. |
| SEC-SESSION-01 | T4-2a, T4-3a | Compare session ID before/after login and inspect cookie flags over local HTTP. | ID rotates; HttpOnly/SameSite set. | PASS for rotation, HttpOnly, SameSite=Lax; `Secure` is absent on HTTP and HTTPS behavior is not verified. |
| SEC-THROTTLE-01 | T4-2a, T4-3a | Send repeated invalid login attempts, then valid credentials. | Limit reached with HTTP 429; generic errors. | PASS for both roles; automated test T24. |
| SEC-ERROR-01 | T4-4b | Send malformed JSON; inspect response content type/body. | JSON error envelope, no HTML/PHP warning. | PASS: HTTP 400 JSON envelope. |
| FRESH-CLONE-01 | T5-5 | Clone repository; create empty test DB; import schema, seed, demo seed; sign in with both demo accounts. | Imports work in order and both roles authenticate without accessing the real database. | PASS: test DB only; both logins succeeded using the isolated test configuration. |
| DEMO-SEED-01 | T5-5, T5-7 | Import demo bookings; re-import seed files; count bookings/invoices/items/passengers and inspect states/dates. | Four unique 2027 bookings, four invoices/items, eight passengers; repeat import is safe. | PASS: all counts and four requested states verified. |
| LIVE-CUSTOMER-01 | T4-2a, T4-2b, T4-2c, T4-2d, T5-7 | Sign in; filter catalog; choose open departure; submit passengers; read invoice and My Bookings; edit passenger. | Customer flow completes; invoice, lines, and passenger update persist. | PASS for live API requests; pre-submit browser summary and rendered countdown remain NOT VERIFIED. |
| LIVE-KPI-01 | T4-3b, T5-7 | Read Director dashboard; query each metric directly in the test database. | Total, pending, confirmed, active-package, and revenue values agree. | PASS at audit time: 15, 11, 2, 9, 102. |
| LIVE-QUEUE-01 | T4-3c, T5-7 | Search/filter Pending queue; confirm a test booking; record partial payment. | Queue reflects status and payment updates. | PASS in live test API flow. |
| LIVE-INVENTORY-01 | T4-3d, T5-7 | Create/update/delete package and departure; change a package price and reread public catalog. | CRUD succeeds; catalog reflects price immediately; capacity rules hold. | PASS in live test API flow. |
| LIVE-PASSENGER-01 | T4-3e, T5-7 | Read Director booking details; edit then delete a passenger on an unpaid test booking. | Details and edits persist; deletion is permitted only under stated rules. | PASS in live test API flow. |
| LIVE-DIRECTOR-01 | T4-3a, T4-3b, T4-3c, T4-3d, T4-3e, T5-7 | Sign in; read KPIs; search queue; update booking/payment; CRUD inventory; edit/delete passenger. | Director journey completes with persisted changes. | PASS for the exercised live API steps. |
| ERD-COMPARE-01 | T4-1, T5-8 | Compare supplied Draw.io tables, fields, keys, nullability, and ten relationships to live schema. | Every difference classified, only `login_attempts` allowed as an additional table. | PASS for the comparison: `docs/ERD.md` records three cardinality deviations (invoice, invoice items, passengers), the unmarked invoice booking UK, unspecified attribute nullability, and SQL-only constraints/indexes; no other table/column/type/key mismatch found. |
| PRESENTATION-01 | T5-6, T5-9 | Verify submission of the architecture paper, presentation script, slides, and video. | Required materials are submitted and available for review. | Submitted separately by email as PDFs and a video link (not stored in the repo); duration was not verified from repository files. |
| SQL-ERROR-01 | T4-4a, T5-7 | Reproduce logged HY093 through Director username/email login on test DB. | No parameter-count error; both login forms work. | NOT VERIFIED for the historical trigger; current username/email logins pass in the fresh clone, and no new clone log error was recorded. |
