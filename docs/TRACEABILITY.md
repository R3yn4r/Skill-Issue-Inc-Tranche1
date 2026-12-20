# Requirement traceability

Every listed requirement is linked to a story, a page/API/source, and a test or explicit verification record. `NOT VERIFIED` means evidence is unavailable; it is not a pass.

| Requirement | Story | Page or endpoint | Source file | Test ID | Status |
|---|---|---|---|---|---|
| T4-1 | US-SUB-02 | Schema/data model and submission docs | `teyvat-travels/database/schema.sql`; `docs/ERD.md`; `docs/BACKLOG.md`; `docs/REQUIREMENTS.md`; `docs/TEST-CASES.md` | T01, ERD-COMPARE-01 | PARTIAL: supplied ERD and docs are compared; three cardinality deviations remain, and the original Tranche 3 source is unavailable for historical comparison. |
| T4-2a | US-CUST-01 | Customer sign-in/session | `teyvat-travels/api/auth/login.php`; `teyvat-travels/api/auth/me.php`; `teyvat-travels/api/helpers.php` | T04, T06, T24, T26, SEC-SESSION-01, SEC-THROTTLE-01 | PASS in tested routes. |
| T4-2b | US-CUST-02 | Catalog and package API | `teyvat-travels/js/public-packages.js`; `teyvat-travels/api/packages.php` | T08, T27, DEMO-SEED-01 | PASS for tested filter/availability paths. |
| T4-2c | US-CUST-03 | Booking form and booking API | `teyvat-travels/js/booking.js`; `teyvat-travels/api/bookings.php` | T11–T14, DEMO-SEED-01 | PARTIAL: API/post-submit verified; pre-submit rendered summary not verified. |
| T4-2d | US-CUST-04 | My Bookings/customer account | `teyvat-travels/api/customer.php`; `teyvat-travels/js/customer-account.js` | T17, T18, T20, T21, T27, T29, SEC-IDOR-01 | PARTIAL: data/update pass; rendered countdown not browser-verified. |
| T4-3a | US-DIR-01 | Director sign-in/session | `teyvat-travels/api/auth/admin-login.php`; `teyvat-travels/api/auth/me.php` | T03, T23, T24, SEC-SESSION-01, SEC-THROTTLE-01 | PASS for tested logins. |
| T4-3b | US-DIR-01 | Dashboard API/cards | `teyvat-travels/api/dashboard.php` | T28, LIVE-KPI-01 | PASS: five values matched direct SQL during audit. |
| T4-3c | US-DIR-02 | Booking queue, status, payment | `teyvat-travels/api/bookings.php`; Director booking page scripts | T13–T16, T27, LIVE-QUEUE-01, LIVE-DIRECTOR-01 | PASS for tested API flows. |
| T4-3d | US-DIR-03 | Package/departure inventory | `teyvat-travels/api/packages.php`; `teyvat-travels/api/departures.php` | T09, T10, T14, LIVE-INVENTORY-01, SEC-RACE-01, LIVE-DIRECTOR-01 | PASS for tested CRUD and race paths. |
| T4-3e | US-DIR-04 | Passenger details and management | `teyvat-travels/api/bookings.php` | T18, T22, LIVE-PASSENGER-01, LIVE-DIRECTOR-01 | PASS for tested read/update/delete cases. |
| T4-4a | US-SEC-01 | All PHP SQL call sites | `teyvat-travels/api/*.php`; `teyvat-travels/tests/run-all.php` | T27, T28, SEC-SQLI-01, SQL-ERROR-01, SQLI-REPORT.md | PARTIAL: prepared values and allowlists; dynamic SQL inventory required. |
| T4-4b | US-SEC-01 | Write APIs and rendered customer/admin data | `teyvat-travels/api/helpers.php`; `teyvat-travels/js/*.js` | T05, T07, T29, SEC-CSRF-01, SEC-XSS-01, SEC-FILE-01, SEC-ERROR-01 | PARTIAL: targeted validation/escaping/security checks pass; not exhaustive. |
| T5-5 | US-SUB-01 | Repository setup, SQL imports, tests | `README.md`; `teyvat-travels/database/*.sql`; `teyvat-travels/tests/run-all.php`; `.gitignore` | T01, T02, T25, FRESH-CLONE-01, DEMO-SEED-01 | PARTIAL: test-only fresh clone/import/login passed; regular application-account setup remains isolated from real DB. |
| T5-6 | US-SUB-02 | Recorded presentation | Submitted separately; not stored in the repository | PRESENTATION-01 | Submitted separately by email as PDFs and a video link (not stored in the repo). |
| T5-7 | US-CUST-03, US-DIR-02 | Customer and Director portals/APIs | Customer and Director source files listed above | LIVE-CUSTOMER-01, LIVE-DIRECTOR-01, LIVE-KPI-01, LIVE-QUEUE-01, LIVE-INVENTORY-01, LIVE-PASSENGER-01, T12–T22, T27–T29 | PARTIAL: APIs passed; two rendered customer states not verified. |
| T5-8 | US-SUB-02 | ERD/schema | `docs/ERD.md`; `teyvat-travels/database/schema.sql` | T01, ERD-COMPARE-01 | PASS: comparison complete; three cardinality deviations and schema-only details are explicitly listed, with `login_attempts` as the sole allowed extra table. |
| T5-9 | US-SUB-02 | Submission documentation | `README.md`; `docs/*.md`; `teyvat-travels/DATABASE.txt`; separate email submission | PRESENTATION-01, ERD-COMPARE-01 | Architecture paper, presentation script, slides, and video: Submitted separately by email as PDFs and a video link (not stored in the repo). |

## Gaps and evidence boundaries

- `ERD-COMPARE-01` is complete against the supplied Draw.io file. The three minimum-cardinality deviations are the booking-to-invoice, invoice-to-items, and booking-to-passengers relationships. The Tranche 3 source remains unavailable, so the historical comparison cannot be verified.
- Architecture paper, presentation script, slides, and video: Submitted separately by email as PDFs and a video link (not stored in the repo).
- `LIVE-CUSTOMER-01` records successful API flow and the outstanding browser-only summary/countdown checks. `LIVE-DIRECTOR-01` records tested Director API operations; browser presentation checks remain separate from API evidence.
- The full automated test suite result is **29 passed, 0 failed**.
- KPI figures are test-database values from the audit moment, not stable expected constants.
- A security probe result is limited to its stated payload/routes; it does not assert universal immunity.
