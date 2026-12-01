# SRMS System Audit Report

**Latest takeover check (2026-11-30):** See the final re-verification section for current database counts and test results. It supersedes earlier counts where they differ; earlier end-to-end results are historical.

**Audit date:** 2026-11-29  
**Project root:** `/Users/bibeksarkar/Desktop/SRMS`  
**Stage:** Initial baseline, before application fixes

## Executive summary

The current project’s primary runnable application is the plain HTML/CSS/JavaScript frontend under `SRMS/`, served by the root PHP router and backed by PHP APIs and MySQL. The live service responds on `127.0.0.1:8000`; the MySQL 9.6 database `srms_hostel_management` is reachable. The primary login exposes four portal families, and backend middleware enforces role, department, hostel, and parent scope.

The baseline backend suite passes **257 checks across 18 standalone PHP test files**. The live database has 58 base tables and 9 views. A mode-0600 database backup was created before any state-changing authentication or workflow tests. No application source or live database records have been changed in this audit phase.

Critical workflow gaps and environmental limits remain: the Warden admissions API has no final reject action despite the database supporting a `REJECTED` hostel-application status; only PNGBCN-C has recorded room inventory (5 rooms/9 beds), while the other 17 active hostels have no recorded rooms; the live application has no pending admission case for an end-to-end decision test; and Parent/HOD records for the staged population are not sufficient to exercise those full workflows.

## 1. Architecture and source control

- **Active web application:** `SRMS/` plain HTML/CSS/JavaScript.
- **HTTP/API routing:** root `router.php`; API requests resolve only to PHP files under `backend/api/`, static files resolve under `SRMS/`, and `/react-app` serves the bundled React application in `SRMS/react-app/`.
- **Backend:** PHP 8.5, PDO MySQL, session middleware in `backend/middleware/session.php`, endpoint code under `backend/api/`.
- **Database:** MySQL 9.6, database `srms_hostel_management`, 58 base tables, 9 views, 116 foreign-key column references.
- **Other frontend material:** `dibrugarh-university-srms-main/` is a separate Vite prototype with its own package and dependencies. It is not the root PHP router’s primary frontend. The PHP-served `/react-app` bundle is a separate built interface.
- **Source control:** this project directory is not a Git repository. There is no current branch, commit history, or Git status available; existing files and backup directories were preserved.
- **Dependencies and tests:** the active PHP application has no Composer/PHPUnit setup. Its 18 tests are standalone PHP scripts in `backend/tests/`. The nested Vite prototype has npm build/lint scripts but is not the primary entry point.

## 2. Runtime and API smoke checks

- `GET /` and `GET /login.html`: HTTP 200.
- `GET /api/health.php`: HTTP 200.
- Public department and hostel APIs: HTTP 200.
- Unauthenticated `GET /api/auth/session.php`, room inventory, VC dashboard, and Parent dashboard: HTTP 401.
- Direct request to `/backend/config/database.php`: HTTP 404; backend configuration is not served as a static file.
- The active PHP router was responding on port 8000. Ports 8001 and 8787 were not serving this project during the audit.

No browser automation was used in this baseline phase; HTML and API source paths were inspected, and HTTP responses were checked directly.

## 3. Authentication and authorization

The public login families are `VC_PORTAL`, `HOD_PORTAL`, `WARDEN_PORTAL`, and `PARENT_PORTAL`. The server maps VC to Vice Chancellor/Registrar, HOD to HOD/Faculty, Warden to Warden/Chief/Associate Chief Warden, and Parent only to Parent. Raw legacy role names do not resolve to public portals. Session roles and selected department/hostel context are revalidated by the backend; scope tests cover manipulated department and hostel selection.

Session middleware enables strict mode, cookie-only sessions, HttpOnly cookies, SameSite=Lax, and Secure when the request is HTTPS. State-changing APIs use a session CSRF token. Passwords are stored as hashes. The development router denies unknown files and rejects requests that escape its frontend/API roots.

CORS allowlists several localhost development ports and the backend is configured for local HTTP use. This is suitable only for the local development configuration; production deployment must use HTTPS and an environment-appropriate origin list.

Entries for all four portal families in the existing mode-0600 local credential file matched active database account hashes during the offline baseline check. Credential values are not reproduced here. Later role and workflow tests used existing accounts; they changed normal login metadata, and the intentional failed DEMO Warden login was followed by a successful login that reset its failed-attempt counter. The separate DEMO Warden handover file is also mode 0600.

## 4. Database structure and integrity baseline

The live schema contains 40 departments (39 active, 1 inactive), 42 programs, 181 student rows, 177 staging rows, 18 active hostels, 3 blocks, 4 floors, 5 rooms, 6 room-allocation history rows, 7 Warden-assignment history rows, 1 operational admission, 1 hostel application, 1 parent account, and 2 parent/student relationships.

Read-only integrity checks found no duplicate student email or registration numbers, invalid student-program/department references, invalid admission or hostel references, invalid room/block/floor/hostel relationships, duplicate current bed occupancy, students with multiple current allocations, active room capacity overflows, orphaned Warden/Parent relationships, duplicate Parent/student links, or active allocations to a gender-ineligible hostel. Two currently allocated students have no `student_admissions` record; these appear to be legacy boarders, so they were not changed.

The existing operational admission is confirmed/verified/allocated and its application is approved. There is no pending admission for a Warden action test. Three active room allocations are within room capacity. Current room inventory exists only at PNGBCN-C. The hostels table records capacity for all hostels, but those values do not provide actual room/bed rows: 17 active hostels have zero recorded rooms, including PNGBCN-A, PNGBCN-B, and MAHCN. Their existing capacity values were not changed or treated as allocation-ready inventory.

The database records three currently active allocations at PNGBCN-C, all for CCSA students; this is consistent with the CCSA/PNGBCN quota reservation count of three. The database keeps PNGBCN-A, PNGBCN-B, and PNGBCN-C as distinct hostel records.

The current `staff_profiles.department_id` column and foreign key for migration 011 are present, but `schema_migrations` contains entries only through migration 010. The migration file 011 is not recorded as applied in that table. This drift should be corrected after this baseline report and backup are in place.

## 5. Features found

- Four public login portal families with backend role-family selection.
- HOD department context, department-scoped dashboard access, provisional admission creation, hostel quota checks, document upload, Parent profile/link setup, and automatic room allocation or an allocation exception.
- Warden-scoped admissions, document review, return, verification, allocation-exception resolution, room allocations, room changes, leave and complaint operations.
- Parent setup links that store token hashes, force password setup, and activate access only after Warden admission verification; the Parent dashboard reads linked students and relevant residence, fee, attendance, gate, leave, and complaint data.
- VC dashboard APIs for departments/HOD readiness, hostels, operational admissions, Parent-link status, and Warden appointments.
- Separate gate-entry/exit APIs and views; the live gate table has five rows (one INSIDE, one OUTSIDE, three COMPLETED).
- Audit log storage and writes from workflow actions.

## 6. Verified gaps and integration blockers

1. **No final Warden rejection action:** `hostel_applications.status` supports `REJECTED`, but `backend/api/admissions/warden.php` accepts document review, return, verify, and allocation-exception resolution only. Its dashboard offers return/verify, not reject. There is no tested rejection path that releases the quota reservation and any provisional room allocation.
2. **No separate student request portal:** a student does not submit a self-service hostel request. The HOD admission submission creates the provisional student, admission, hostel application, and quota reservation together. The existing flow is retained; no new student-facing functionality is assumed.
3. **Room/bed inventory is incomplete:** only five rooms (nine recorded beds) exist, all at PNGBCN-C. Actual room allocation at PNGBCN-A, PNGBCN-B, or MAHCN cannot be verified until authoritative room records exist. No capacity or room data was fabricated.
4. **No pending Warden case:** the only operational admission is already confirmed and verified. Mutating it would alter a live student record; it was not used as a test fixture.
5. **Staged students have no Parent links:** all 177 staging rows match existing students by email, but none has a Parent relationship or operational admission. The staging schema contains no parent/guardian fields needed to create eligible Parent profiles.
6. **HOD identity readiness:** one active department has an HOD account; 38 active departments have no active HOD account and lack verified identities/official email mappings. No HOD identities were fabricated.
7. **VC oversight gaps:** the VC dashboard API reports departments, admissions, hostels and Warden assignments, but the VC dashboard does not display `gate_entry_exit` check-in/check-out records or audit-log changes made by HODs/Wardens.
8. **Migration-history drift:** the schema change for migration 011 exists, but the applied-migration ledger stops at 010.
9. **End-to-end workflow is data-blocked:** no safe new student test fixture is present in live MySQL, no pending admission can be acted on, and physical room inventory is missing for most hostels. Full HOD-to-Warden-to-room-to-Parent flow cannot be exercised against current live records without creating test data or changing real records.

## 7. Baseline automated tests

All 18 current backend test files passed: **257 checks, 0 failures**. This includes admission workflow/helper, allocation scope, SQLite allocation scope, Warden-hostel scope, portal policy, Parent scope, HOD scope, hostel eligibility, and student lifecycle tests. PHP lint passed for 106 PHP files including `router.php`.

These tests are primarily unit/policy tests. They do not replace live login for every role or an end-to-end database workflow with a pending admission and real room inventory.

## 8. Safety and backup

Before any state-changing sign-in or workflow test, a mode-0600 dump was saved at:

`database/backups/srms_pre_audit_20261129.sql`

It contains the 58 base-table schemas/data and 9 view definitions. No triggers or routines exist in the live schema. The application database account lacks RELOAD/FLUSH privileges, so the dump was created without table locking or a transactional snapshot; restore was not tested. The project database has not been changed by this baseline audit. Only read-only queries and GET smoke checks have been performed.

No student data, official Warden/HOD details, hostel capacities, or live application records were invented or modified during the baseline phase.

## 9. Final follow-up and implementation status

This section supersedes the baseline gap list where it reports implementation or verification completed on 2026-11-30. The earlier sections remain a record of what the initial inspection found before changes.

### Changes completed

- Added a Warden REJECT_ADMISSION action that requires a reason and uses the selected Warden’s assigned physical-hostel scope. It rejects only a pending provisional admission, marks its hostel application REJECTED, records a distinct ADMISSION_REJECTED history event and audit entry, cancels pending allocation exceptions and provisional room allocations, and releases the one reserved department quota seat.
- Added the safe enum extensions in database migration 012_warden_admission_rejection.sql. Added the missing 011_staff_department_link entry to the migration ledger because the staff department column and foreign key already existed. Both migrations are tracked in schema_migrations.
- Added a Warden profile section showing name, designation, full department name, active assigned hostel codes, and a DEMO badge where applicable.
- Added recent gate activity and a bounded recent workflow audit feed to the VC dashboard. The audit feed exposes action metadata only; it does not return raw old/new JSON values.
- Displayed the confirmed full faculty department names in VC and Warden views. CSWS and CSPES remain visible as abbreviations on the VC appointment table where useful. The Assamese and Social Work display names follow the user-confirmed values; department master records were not renamed.

### Final database and record state

Final counts returned to the baseline: 181 students, 177 staging rows, 18 active hostels, 5 rooms, 6 room-allocation rows, 7 Warden-assignment rows, 1 operational admission, 1 hostel application, 1 admission document, 1 admission-history row, 1 Parent account, 2 Parent/student links, and 26 audit rows. The CCSA/PNGBCN quota returned to 3 reserved seats, and the 2026 BCA admission sequence returned to serial 1. No audit fixture student, Parent account, admission document, or room allocation remains.

The four confirmed Warden appointments remain scoped to PNGBCN-A and PNGBCN-C for Dr. Jitu Borah, PNGBCN-B for Dr. Manoj Dutta, and MAHCN for Pranjit Baruah. MBCN has no active Warden. Existing appointment history and account credentials were not replaced. The three synthetic staff IDs and the appointment dates already in the database remain clearly labelled DEMO values; no official employee IDs, contact details, or appointment dates were created in this follow-up.

Database migrations 011 and 012 are now recorded. Migration 012 only extended the history enums; it did not alter student, Warden, room, quota, or capacity data. Successful and failed login tests updated expected login metadata on the accounts used for testing. No passwords were changed.

All four public portal families were live-tested and are in use, so none was removed. Legacy role identifiers are not selectable through the public login portal and default-deny scope tests passed. No individual account or role was classified as safely disposable from its status alone; deleting those rows could remove historical access or appointment context.

### Final test results and remaining limits

- All 18 backend test files passed: 257 checks, 0 failures.
- PHP syntax validation passed for 106 PHP files. Node syntax validation passed for the inline scripts in the VC and Warden dashboards.
- Live role/API checks passed: 46 checks, 0 failures.
- HOD-to-Warden-to-Parent and Warden rejection end-to-end checks passed: 23 checks, 0 failures. Two clearly labelled temporary fixtures were removed, and quota and sequence counters were restored to their pretest values.
- Live authorization checks confirmed the four exact Warden hostel scopes, rejected cross-hostel Warden actions, denied HOD department tampering, prevented Parent student-ID widening, verified logout invalidation, and confirmed VC read-only behavior for Warden actions.
- Actual elapsed idle/absolute session expiry was not tested. The code has no application-level timeout check; PHP garbage collection alone is nondeterministic. The existing logout and session-refresh behavior was tested.
- Physical room inventory still exists only at PNGBCN-C. No rooms, beds, or capacity were invented or added for other hostels.
- The initial E2E harness run revealed a duplicate PDO placeholder in its cleanup step after the temporary records had already been removed. The quota and admission-sequence values were checked against the pretest backup and restored to their baseline values. The harness was corrected and its final rerun passed with all fixture rows removed.

See TEST_EXECUTION_REPORT.md, BUG_FIX_REPORT.md, and MANUAL_TESTING_GUIDE.md for details.

## Current takeover re-verification — 2026-11-30

This section is the latest snapshot and supersedes the earlier row counts and readiness notes above where they differ. All database checks in this pass were read-only. No migration or application database change was made.

### Runtime and project routing

- PHP 8.5.6 and MySQL 9.6.0 are installed; the configured database is `srms_hostel_management` and connects successfully.
- A PHP server was already listening on `127.0.0.1:8000`, so no second server was started. The browser loaded the primary landing page, HOD login page, Parent setup page, and `/api/health.php`; the health response confirmed MySQL connectivity.
- The active frontend is `SRMS/` under the root `router.php`. The root route serves `SRMS/index.html`; `/react-app/` serves a distinct bundled app. `dibrugarh-university-srms-main/` is a separate retained Vite project and is not selected by the root route.
- The root is not a Git repository. `git status` is unavailable; existing files and backups were left in place.

### Current database state

The database has 67 table/view objects. It records 12 migrations; 011 and 012 are present in the ledger. The `staff_profiles.department_id` column and its foreign key exist, and the rejection-related enum values from 012 are present.

Current aggregate counts are:

| Record group | Current count |
| --- | ---: |
| Students | 182 |
| Student admissions | 2 |
| Hostel applications | 2 |
| Admission documents | 2 |
| Admission history rows | 2 |
| Parent profiles | 2 |
| Parent/student links | 3 |
| Parent setup tokens | 1 |
| Room allocation rows | 7 |
| Active current allocations | 4 |
| Audit rows | 27 |
| Gate rows | 5 |

There is one `PROVISIONAL / PENDING / ALLOCATED` admission and one `CONFIRMED / VERIFIED / ALLOCATED` admission. The provisional case has a matching application, document, history row, inactive Parent account, Parent/student link, unused unexpired setup token, and active room allocation. Compared with the previous report snapshot, students, admissions, applications, documents, history, parents, links, allocations, and audit rows each increased by one. This is consistent with the Safari submission having committed before the client error. The attempted student's identifiers were not provided, so that attribution cannot be proven from this audit; the HOD must check the existing record before any retry. No duplicate registration was submitted.

The existing room rows remain limited to PNGBCN-C: five rooms with nine recorded bed places. MAHCN, MBCN, PNGBCN-A, and PNGBCN-B have no room rows. Four active allocations are within PNGBCN-C's recorded inventory; there are no duplicate active beds or room-capacity overflows. No rooms or capacities were created.

Quota reconciliation passed when the check included active allocated students and pending unallocated admissions, consistent with how the workflow reserves seats. Admission sequence counters are not behind the admission rows and no sequence row is missing. Workflow status and Parent activation state match their admission states.

Read-only integrity queries found zero duplicate student email groups, duplicate registration-number groups, duplicate admissions per student, orphan admissions, orphan applications, orphan admission documents/history, orphan Parent links/setup tokens, duplicate Parent/student links, duplicate active beds, or active room over-capacity groups. Additional relationship checks found zero orphan students, allocations, Warden assignments, gate rows, or allocation exceptions, and no duplicate department/hostel quota groups.

### Current feature status

- **HOD form reset:** the handler captures `event.currentTarget` before its first `await`, uses the captured form, disables duplicate submissions, validates the server success payload, and resets only after confirmation. Failures preserve entered details and show the API message. The current browser error was not reproduced in Safari. Two source guard tests were added.
- **Warden rejection:** source inspection confirmed a required reason, selected-hostel authorization, pending-provisional validation, transaction, allocation/exception cancellation, quota release, history entry, audit entry, and the Warden dashboard action. It was not exercised against the live pending admission.
- **VC dashboard:** source inspection confirmed database-backed admission/hostel/gate data and recent action metadata without raw audit JSON. The unauthenticated university endpoint returned an authentication-required response. An authenticated dashboard refresh was not performed.
- **Wardens:** current active in-date assignments match the confirmed mapping: Dr. Jitu Borah — Assamese Department — PNGBCN-A and PNGBCN-C; Dr. Manoj Dutta — Centre for Social Work and Studies (CSWS) — PNGBCN-B; Pranjit Baruah — Centre for Studies in Physical Education and Sports (CSPES) — MAHCN. MBCN has no active Warden assignment. Authenticated sign-in and live queue actions were not retested.
- **Parent:** HOD admission success returns the setup link to the authenticated HOD result; the application does not send email. The current database contains one 32-byte SHA-256 token hash that is unused and unexpired. The new Parent account is inactive while its admission is provisional. The setup endpoint validates the one-time token, hashes the chosen password, consumes the token, and Warden verification activates the linked Parent after document and allocation checks. A live password setup or Parent sign-in was not performed because that would change the live guardian account.

### Tests, access, and limits

- All 20 standalone PHP test files passed: 276 checks, 0 failures. This includes two new source guard tests for the HOD form-reset and Parent setup flows.
- PHP syntax passed for 108 files. JavaScript syntax passed for 7 shared scripts and 4 inline scripts.
- Browser checks confirmed the landing page, HOD sign-in selection, Parent setup page, and backend health page. The unauthenticated VC dashboard API denied access as expected.
- Role-specific authenticated workflows and a new HOD-to-Warden-to-Parent end-to-end run were not performed. The configured database account did not expose CREATE DATABASE privilege, and the live database already contains a pending provisional admission with an inactive Parent and a valid setup token. That record was treated as potentially genuine and left untouched.
- No new database backup was made because no live database writes or schema changes were performed in this pass. No migrations were applied.

### Local credential-file paths

The following existing files are mode 0600. Their contents were not printed or included in this report:

- `/Users/bibeksarkar/Desktop/SRMS/backend/.env`
- `/Users/bibeksarkar/Desktop/SRMS/SRMS_LOGIN_CREDENTIALS.txt`
- `/Users/bibeksarkar/Desktop/SRMS/database/private/srms_demo_credentials.txt`
- `/Users/bibeksarkar/Documents/Codex/2026-11-29/files-pasted-by-the-user-codex/outputs/SRMS_DEMO_WARDEN_CREDENTIALS_2026-11-29.txt`
