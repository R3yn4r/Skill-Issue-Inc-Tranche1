# Tranche 4/5 backlog

Priority: P0 = submission-critical, P1 = important, P2 = polish. Status reflects observed evidence, not comments or planned work.

| Story | User story | Acceptance criteria | Priority | Status |
|---|---|---|---|---|
| US-CUST-01 | As a customer, I want to register and sign in so my bookings belong to my account. | Separate customer session; required fields validated; cross-role access denied. | P0 | Done; suite cases 4–6, 23–24 and fresh-clone login passed. |
| US-CUST-02 | As a customer, I want to filter packages and see open future departures so I can choose a trip. | Catalog filters work; only valid active packages/departures are offered. | P0 | Done for exercised filters; browser showed 7 of 9 packages. |
| US-CUST-03 | As a customer, I want to submit a booking with passengers and review its itemized invoice. | Server calculates totals; one passenger per guest; invoice reference, lines, and due date returned. | P0 | Partial: API and post-submit data pass; pre-submit browser summary not verified. |
| US-CUST-04 | As a customer, I want to track bookings and edit my passengers. | My Bookings shows invoice/deadline/countdown; ownership enforced; valid passenger edits persist. | P0 | Partial: API/read/update pass; rendered countdown not browser-verified. |
| US-CUST-05 | As a customer, I want to send an inquiry and update my profile. | Inquiry associates to customer; invalid contact data rejected. | P1 | Done; suite cases 19–20. |
| US-DIR-01 | As a Director, I want a protected admin session and accurate dashboard. | Login supports username/email; KPI values match direct SQL. | P0 | Done in tested paths; suite cases 3, 23–25 and live SQL comparison. |
| US-DIR-02 | As a Director, I want to search, filter, and review bookings. | Queue supports filters; status updates store reviewer metadata; payment status derives from payment. | P0 | Done; suite cases 15–16 and live queue/payment requests. |
| US-DIR-03 | As a Director, I want to manage packages and departure capacity. | Package/departure CRUD; validation; held seats cannot be removed by lowering capacity. | P0 | Done; suite cases 9–10, 14 and live CRUD. |
| US-DIR-04 | As a Director, I want to review and manage passenger manifests. | Read/update/delete permissions and payment/last-passenger safeguards are enforced. | P0 | Done for tested cases; suite cases 18 and 22. |
| US-DIR-05 | As a Director, I want to triage customer inquiries. | Guest/customer inquiries can be read and status updated. | P1 | Done; suite cases 19–20. |
| US-SUB-01 | As a grader, I want reproducible setup instructions and safe demo data. | README gives exact import order and credentials; optional demo data is idempotent and produces four invoice-backed bookings. | P0 | Done for test DB import and login; fresh clone tested with isolated test-mode configuration. |
| US-SUB-02 | As a reviewer, I want an ERD, traceability, tests, and architecture/presentation documents. | ERD comparison uses supplied drawing; docs link every requirement to code/tests; 5–8 minute presentation exists. | P0 | Partial: docs are being added; source ERD and qualifying presentation are still missing. |
| US-SEC-01 | As an operator, I want SQL, sessions, validation, and output handling to resist common abuse. | All dynamic SQL follows allowlists/bindings; CSRF, XSS, IDOR, throttling, and file-access checks pass. | P0 | Partial: runtime checks pass; dynamic SQL is being tightened and exhaustive sink coverage is not claimed. |
