# Tranche 4 and 5 requirements

Statuses describe current evidence; `NOT VERIFIED` is used where evidence has not been verified.

| ID | Type | Requirement |
|---|---|---|
| T4-1 | Documentation/data model | Update ERD for roles, invoice-tracked bookings, and passenger manifests; update backlog, requirements, and verification cases; keep each aligned with implementation and ERD. |
| T4-2a | Functional/security | Customer authentication and isolated customer session. |
| T4-2b | Functional | Read/filter package catalog and departure availability. |
| T4-2c | Functional | Submit itemized booking; show line items before and after submission; return invoice reference and due date. |
| T4-2d | Functional | Read My Bookings with deadline/countdown; read and update passenger records. |
| T4-3a | Functional/security | Director/Admin authentication and protected session. |
| T4-3b | Functional | KPI overview for total, pending, confirmed, active packages, and revenue; metrics agree with direct SQL. |
| T4-3c | Functional | Read/search/filter/update the booking queue. |
| T4-3d | Functional | Create/read/update/delete tour packages and departure/slot inventory. |
| T4-3e | Functional | Read/update/delete passenger records subject to booking/payment rules. |
| T4-4a | Non-functional/security | Use prepared statements for SQL; identify and constrain every dynamic SQL fragment, including identifiers, ORDER BY, LIMIT, LIKE, and IN. |
| T4-4b | Non-functional/security | Validate every input server-side and escape user-controlled output in PHP and JavaScript. |
| T5-5 | Repository/workflow | Provide full-stack source, ordered schema/seed imports, a usable README with local setup/config/demo accounts, and credible Git workflow/hygiene. Verify setup in a fresh clone and empty database. |
| T5-6 | Presentation | Provide a 5–8 minute presentation that accurately shows ERD changes, test cases/results, and demo flows. |
| T5-7 | Functional/demo | Run the listed customer and Director journeys end-to-end against the isolated test database. |
| T5-8 | Data model | Compare live schema with the supplied ERD by table, column, type, key, nullability, relationship, and cardinality; only `login_attempts` is an allowed addition. |
| T5-9 | Submission documents | Check for a System Design and Architecture draft, presentation outline/script, and related docs. |

## Status notes

- The full test suite currently reports **29 passed, 0 failed** in the isolated test setup.
- Demo seed/import and login steps passed against `teyvat_travels_test`.
- Browser verification of the pre-submit booking summary and rendered payment countdown is still outstanding.
- The supplied Draw.io ERD has been compared with the live test schema in `docs/ERD.md`; three minimum-cardinality deviations are documented, and `login_attempts` is the allowed addition.
- The Tranche 3 source was not supplied, so historical-change claims cannot be verified against a prior model.
- Architecture paper, presentation script, slides, and video: Submitted separately by email as PDFs and a video link (not stored in the repo).
- See [TRACEABILITY.md](./TRACEABILITY.md) for implementation/test links and remaining gaps.
