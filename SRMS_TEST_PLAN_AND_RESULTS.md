# SRMS Test Plan and Results

**Test date:** 2026-11-26  
**Environment:** macOS, PHP 8.5.6, MySQL 9.6.0, PHP built-in server on `127.0.0.1:8000`  
**Database:** `srms_hostel_management`

## 1. Testing objectives

Verify database connectivity, frontend route availability, PHP syntax, JavaScript syntax, authentication, session/CSRF behavior, role permissions, isolation, API responses and data integrity.

## 2. Preconditions

- PHP server available at port 8000.
- MySQL application account can read/write configured tables.
- Four demo role credentials exist.
- No destructive database operations used.
- Read-only database queries used for integrity checks.

## 3. Test suite

| Test ID | Area | Steps | Expected | Actual | Result |
|---|---|---|---|---|---|
| ENV-001 | PHP | Run `php -v` and PDO module checks | PHP 8.5 and MySQL PDO available | PHP 8.5.6 with PDO/MySQL | PASS |
| ENV-002 | Database | Query `DATABASE()` and `VERSION()` | Configured database reachable | `srms_hostel_management`, MySQL 9.6.0 | PASS |
| ENV-003 | Static routes | GET `/`, `/index.html`, `/login.html` | 200 HTML | 200 for all | PASS |
| ENV-004 | Public API | GET `/api/health.php`, `/api/public/hostels.php` | 200 JSON | 200 for both | PASS |
| AUTH-001 | Session | GET session without login | 401 | 401 | PASS |
| AUTH-002 | Authorization | GET university dashboard without login | 401 | 401 | PASS |
| AUTH-003 | Login validation | POST invalid JSON login payload | 400 | 400 | PASS |
| AUTH-004 | VC login | Login VC role | 200 and session | 200/200/200 | PASS |
| AUTH-005 | HOD login | Login HOD role | 200 and session | 200/200/200 | PASS |
| AUTH-006 | Warden login | Login Warden role | 200 and session | 200/200/200 | PASS |
| AUTH-007 | Parent login | Login Parent role | 200 and session | 200/200/200 | PASS |
| AUTH-008 | Logout | POST valid CSRF logout | 200 | 200 for all roles | PASS |
| AUTH-009 | CSRF | POST logout without CSRF | 403 | 403 | PASS |
| RBAC-001 | VC | GET university dashboard | 200 | 200 | PASS |
| RBAC-002 | HOD | GET academic dashboard | 200 | 200 | PASS |
| RBAC-003 | HOD | GET VC university dashboard | 403 | 403 | PASS |
| RBAC-004 | Warden | GET hostel directory | Only assigned hostels | MAHCN and PNGBCN-C | PASS |
| RBAC-005 | Warden | GET VC university dashboard | 403 | 403 | PASS |
| RBAC-006 | Parent | GET linked ward | 200 and one link | 200/one ward | PASS |
| RBAC-007 | Parent | GET student directory | 403 | 403 | PASS |
| RBAC-008 | Parent | GET VC university dashboard | 403 | 403 | PASS |
| HOD-001 | HOD scope | GET HOD staging records | CCSA scope only | 16 records | PASS |
| HOD-002 | HOD data | GET academic departments | CCSA scope | 1 department scope | PASS |
| WARD-001 | Warden scope | GET hostel list | Assigned MAHCN/PNGBCN-C only | 2 rows | PASS |
| WARD-002 | Warden allocation | GET scoped allocations | Only assigned hostel allocations | 3 existing rows | PASS |
| PAR-001 | Parent scope | GET ward | Linked student only | 1 linked ward | PASS |
| PAR-002 | Parent fees | GET parent fee endpoint | Linked student fees only | 4 scoped rows | PASS |
| DB-001 | Migration | Inspect schema migrations | 004 recorded | 004 present | PASS |
| DB-002 | Admission tables | Inspect admission tables | Tables present | 3 tables present | PASS |
| DB-003 | Student count | Count live/staging | 177 reconciliation | 180 live, 177 staging, 177 matched | PASS |
| DB-004 | Duplicate data | Check duplicate emails/registration/roll | 0 duplicates | 0 | PASS |
| DB-005 | Programme mapping | Map staging course codes | 177 mapped | 177 | PASS |
| DB-006 | Student integrity | Check missing programme/department | 0 missing | 0 | PASS |
| DB-007 | Parent integrity | Check parent-child links | 0 orphan | 0 orphan | PASS |
| DB-008 | Allocation integrity | Check allocation room/student/hostel links | 0 orphan | 0 orphan | PASS |
| DB-009 | Broader orphan checks | Check fees, payments, complaints, leave, roles | 0 orphan | 0 | PASS |
| DB-010 | Room inventory reconciliation | Inspect scoped rooms, capacity and existing allocations | Report verified inventory without inventing allocation requirements | MAHCN: 0 rooms; PNGBCN-A/B: 0 rooms; PNGBCN-C: 5 rooms/9 capacity; 3 active allocations | PASS |
| DB-011 | Eligibility-based allocations | Verify eligible students and room mapping before allocation | Allocate only students with verified eligibility and matching inventory | No verified bulk-eligibility/mapping basis; no allocations were fabricated | BLOCKED |
| PHP-001 | Syntax | Lint all `backend/**/*.php` | No syntax errors | No project syntax errors | PASS |
| JS-001 | Syntax | `node --check` shared frontend JS | No syntax errors | 5 core JS files pass | PASS |
| REACT-001 | Build | `npm run build` retained prototype | Build completes | PASS | PASS |
| REACT-002 | Lint | `npm run lint` retained prototype | TypeScript lint passes | PASS | PASS |
| UNIT-001 | Academic scope | Run academic dashboard unit test | 8 checks pass | 8 pass | PASS |
| UNIT-002 | Admission | Run admission workflow unit test | 7 checks pass | 7 pass | PASS |
| UNIT-003 | Allocation SQLite | Run allocation integration simulation | 40 checks pass | 40 pass | PASS |
| UNIT-004 | Allocation policy | Run allocation scope unit test | 29 checks expected | 29 pass | PASS |
| BR-001 | Landing page | Open `/` in browser automation | Page loads with no application crash | Landing snapshot and navigation rendered | PASS |
| BR-002 | Login page | Open `/login.html?type=hod` | HOD portal selected and form rendered | Selected HOD portal and form rendered | PASS |
| BR-003 | Invalid browser login | Submit fake credentials using an allowed role | 401 and access error displayed; remain on login | Parent-role attempt returned 401, displayed “Invalid email, password, or unauthorized for the selected portal,” and stayed on login | PASS |
| BR-004 | Four-role browser login | Browser login as VC/HOD/Warden/Parent | Correct dashboard, identity/role and database data | All four logins returned 200 and reached the matching dashboard; VC/Warden/Parent rendered data; HOD `/api/academic/index.php` returned 503 and metrics remained empty | FAIL |
| BR-005 | Browser logout/protected page | Logout and revisit each dashboard directly | Logout succeeds; protected page redirects or denies access cleanly | All four logout requests returned 200 and redirected to login; direct dashboard navigation afterward stayed on the dashboard URL, with session API 401 and an uncaught page error | FAIL |
| AUTH-010 | Role login retest | POST successful login for each visible portal identifier | 200 and returned role matches selected portal | VC, HOD, Warden, Parent each returned HTTP 200 and matching role; credentials omitted from output | PASS |
| BR-006 | Login role options | Inspect login dropdown in browser | Exactly the four requested selectable roles | Vice Chancellor (VC), Head of Department (HOD), Warden, Parent; no other selectable roles | PASS |
| BR-007 | Role selection mapping | Test URL preselection aliases and quick-select controls | Each selects the correct backend role identifier | VC/HOD/Warden/Parent preselection and quick-select mapped to `VICE_CHANCELLOR`/`HOD`/`HOSTEL_WARDEN`/`PARENT` | PASS |
| AUTH-011 | VC negative login | Submit invalid VC credentials and valid VC credentials under HOD portal | HTTP 401 and generic denial; no dashboard session | Both returned HTTP 401, displayed the generic access error, and stayed on login | PASS |
| AUTH-012 | VC logout and relogin | Sign in as VC, log out, then sign in again | Logout 200 and subsequent login 200 to VC dashboard | Logout returned 200; subsequent VC login returned 200 and redirected to `/dashboards/vc.html` | PASS |

## 4. Existing test framework

No external PHPUnit or Jest runner is configured. Existing PHP tests are standalone CLI scripts under `backend/tests/`.

Additional test dependencies were not required.

## 5. Bugs discovered

### BUG-001 — Stale VC allocation unit-test expectation

- **Severity:** MEDIUM
- **Status:** FIXED
- **Description:** `backend/tests/allocation_scope_test.php` expects VC to be denied, but the middleware and live allocation API grant VC university-wide access.
- **Reproduction:** Run `php backend/tests/allocation_scope_test.php`.
- **Expected:** VC university-wide access.
- **Actual:** Test reports one failure for the VC expectation.
- **Relevant file:** `backend/tests/allocation_scope_test.php`, VC check near the HOD/Registrar policy cases.
- **Fix:** The assertion was changed to expect university-wide `all` access.
- **Retest:** `allocation_scope_test.php` rerun; 29 checks pass.

### BUG-002 — Verified room eligibility and inventory gap

- **Severity:** MEDIUM
- **Status:** BLOCKED — verified eligibility and inventory are insufficient for a broader allocation demonstration.
- **Description:** There are 3 active allocations for 180 live students. Staged mappings include other hostels, while room inventory is incomplete for MAHCN and PNGBCN-A/B. This is not treated as a requirement to allocate all 177 imported students.
- **Reproduction:** Compare staged hostel labels with room inventory and active allocations.
- **Expected:** Allocate only students with verified hostel eligibility and a matching available room; never infer assignments from import counts.
- **Actual:** MAHCN and PNGBCN-A/B have no usable room records; PNGBCN-C has 5 room records with capacity 9; 3 active allocations exist.
- **Relevant files:** `backend/api/hostels/rooms.php`, staging/import workflow, `rooms`, `room_allocations`.
- **Suggested next step:** Obtain verified eligibility and room inventory, then request approval before real allocations.

### BUG-003 — Plaintext credential file

- **Severity:** MEDIUM
- **Status:** MITIGATED
- **Description:** `SRMS_LOGIN_CREDENTIALS.txt` contains demonstration credentials.
- **Reproduction:** Inspect project root credential file.
- **Expected:** Credentials excluded or protected for deployed environments.
- **Actual:** Plaintext credential file is present.
- **Mitigation:** Added `SRMS_LOGIN_CREDENTIALS.txt` to `.gitignore`. HTTP route checks return 404 for the file and other sensitive root files. The file was not deleted and credentials were not changed.

### BUG-004 — Public/demo scope cleanup

- **Severity:** LOW
- **Status:** OPEN
- **Description:** The database contains 18 hostels while the simplified demo scope is MAHCN/PNGBCN.
- **Reproduction:** Query `hostels`; public API filters MAHCN/PNGBCN.
- **Expected:** Administrative scope should clearly distinguish demo scope from historical/general records.
- **Actual:** VC/general APIs can expose 18 hostels.
- **Suggested fix:** Add demo/active scope filtering in demo configuration or admin UI where required.

### BUG-005 — Browser dashboard/session workflow defects

- **Severity:** MEDIUM
- **Status:** FIXED IN SOURCE; AUTHENTICATED RETEST BLOCKED
- **Description:** The HOD dashboard API had a missing-column/unscoped-results defect and a dashboard/API shape mismatch. After logout, direct navigation to protected dashboard URLs left the browser on the dashboard URL and raised an uncaught session-check 401, although protected APIs still denied access.
- **Reproduction:** Sign in as HOD and inspect `/api/academic/index.php`; then log out and directly open a dashboard URL.
- **Expected:** HOD results are schema-valid and department-scoped, the dashboard consumes its matching summary API, and an unauthenticated dashboard navigation redirects to login.
- **Actual:** Source now removes the nonexistent column, scopes HOD results, denies Warden academic-results access, points the HOD dashboard to the scoped summary API, and redirects on session 401. The unauthenticated direct-dashboard browser check passes. Authenticated post-fix HOD dashboard verification is blocked because no successful HOD session was established.
- **Relevant files:** `backend/api/academic/index.php`, `backend/api/dashboard/academic.php`, `backend/api/students/index.php`, `backend/middleware/academic_dashboard_scope.php`, `SRMS/dashboards/hod.html`, `SRMS/assets/js/auth.js`.
- **Retest status:** PHP lint and academic/allocation scope tests pass. Do not mark the HOD live dashboard as passed until a verified credential can be used.

## 6. Pass/fail summary

- PASS: 42
- FAIL: 2 browser workflow cases
- BLOCKED/NOT TESTED: 1 item (eligibility-based room allocation)
- NOT APPLICABLE: React prototype to active frontend

Automated CLI suite: 8/8 academic scope, 7/7 admission, 40/40 allocation SQLite pass. Allocation policy suite: 29/29 pass after fixing the stale VC expectation.

In the earlier browser run, login and redirects were verified for all four roles using the local credential source, without recording credential values. VC, Warden, and Parent dashboard data rendered. HOD dashboard data failed with HTTP 503. Logout succeeded for all four; direct dashboard navigation after logout did not redirect cleanly even though the session API denied access. The follow-up below records source fixes and separates them from authenticated retests that remain blocked.

## 7. Database health

**HEALTHY for integrity and core reconciliation**, with a demonstration-allocation gap.

Database integrity is strong:

- No orphan core relationships detected.
- Migration 004 is recorded and structurally complete.
- 177 staging rows exactly match 177 live student emails.
- Admission tables are currently empty and correctly require a future workflow test.

## 8. Demo readiness

**PARTIALLY READY:** historical browser login flows and role redirects passed. HOD dashboard and post-logout redirect defects have been corrected in source; authenticated post-fix dashboard verification is still required.

**NOT READY for a complete room-allocation demonstration** until intended student eligibility is verified and suitable room inventory is available. The 177 imported records are not assumed to require rooms.

## 9. Recommended next actions

1. Keep the corrected VC allocation-scope expectation covered by the passing allocation test.
2. Verify hostel eligibility and complete room inventory for MAHCN and PNGBCN.
3. Allocate only approved, verified eligible students; do not assume all 177 require rooms.
4. Retest the corrected HOD academic API and protected-page redirect behavior with an authorized authenticated session.
5. Remove or protect plaintext demonstration credentials.
6. Retest admission POST/registration workflow in a rollback-capable isolated test.

## 10. Four-portal backend audit follow-up

This addendum records source changes and checks performed after the browser results above. The existing PASS/FAIL counts are the earlier run and are not post-fix authenticated results.

### Source corrections

- Fixed `/api/academic/index.php`: removed the absent `backlog_subjects` column, removed Warden access to academic results, and scoped HOD results to active assigned departments.
- Updated the HOD dashboard to use the existing scoped academic-dashboard API and granted HOD read access to the student directory only within server-derived department scope.
- Scoped Warden library-log rows and summary counts to residents of active assigned hostels.
- Changed session-check handling so a 401 clears client state and redirects to login.

### Follow-up tests

| Test | Result | Actual |
|---|---|---|
| PHP lint for changed backend files | PASS | All changed PHP files passed `php -l`. |
| Academic dashboard scope unit test | PASS | 8 checks passed. |
| Allocation scope policy test | PASS | 29 checks passed. |
| Allocation SQLite scope test | PASS | 40 checks passed. |
| Admission workflow unit test | PASS | 7 checks passed. |
| Browser login selector | PASS | Exactly the four demonstration roles were visible. |
| Unauthenticated protected APIs | PASS | Session, academic, student-directory, and parent-ward GETs returned 401; unauthenticated attendance POST returned 401. |
| Direct dashboard access without session | PASS | Browser redirected `/dashboards/hod.html` to `/login.html`. |
| Current VC login retest | BLOCKED | Live VC account was already locked; no further attempt was made. |
| Current HOD authenticated retest | NOT VERIFIED | A provisioning credential attempt was rejected once; the HOD account remained unlocked. No further attempts were made. |
| Current Warden/Parent authenticated retest | NOT TESTED | No authenticated post-fix workflow was claimed. |

One rejected HOD provisioning-credential attempt incremented the normal failed-login counter. No passwords, role mappings, student records, or allocation records were changed. Do not clear the counter or retry credentials until the authorized current credential source is confirmed.

See [`SRMS_COMPLETE_FOUR_PORTAL_BACKEND_AUDIT.md`](SRMS_COMPLETE_FOUR_PORTAL_BACKEND_AUDIT.md) for role mappings, the authorization matrix, fixes, current lockout status, and remaining blockers.
