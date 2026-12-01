# SRMS Complete Four-Portal Backend Audit

**Audit date:** 2026-11-26  
**Project:** Dibrugarh University Student Residential Management System  
**Application:** `http://127.0.0.1:8000`  
**Database:** `srms_hostel_management` (MySQL 9.6)  
**Backend:** PHP 8.5, PDO  
**Frontend:** Vanilla HTML, CSS, and JavaScript  
**Audit mode:** Read-only source/database inspection plus safe browser/API checks. No student, role, or permission records were changed.

## 1. Executive summary

The authentication implementation uses database-backed roles, active-account and lockout checks, password verification, PHP file sessions, and CSRF tokens. The login page currently exposes exactly four portal choices, mapped to `VICE_CHANCELLOR`, `HOD`, `HOSTEL_WARDEN`, and `PARENT`. Database roles outside that demonstration selector remain intact.

Three authorization/functionality defects were confirmed and corrected:

1. The HOD academic-results API queried a column absent from the live schema, allowed Warden access to academic results, and returned unscoped results to HODs.
2. The HOD dashboard called the results-list API while expecting the shape of the existing academic-dashboard API.
3. Warden accounts could read all library visit logs and global summary counts, including while filtering for an arbitrary student.

The client also previously left unauthenticated users on a dashboard route after a session-check 401. It now clears client session state and redirects to login; this redirect was verified in the browser.

The current browser session could not safely complete post-fix login tests for all roles. The live VC account is active but currently locked after failed attempts. A single HOD attempt using a provisioning credential was rejected; the HOD account remains unlocked, but no successful post-fix authentication was established. No further login attempts were made. Previous recorded browser tests reported successful login and role redirects for all four portals, but those are historical pre-fix results, not post-fix verification.

**Overall status: PARTIALLY VERIFIED.** Source checks, unit tests, unauthenticated API denials, the four-option selector, and unauthenticated dashboard redirection passed. Authenticated scope tests and all four post-fix dashboard workflows remain incomplete.

## 2. Current backend architecture

```text
SRMS/login.html and shared JavaScript
        |
        | JSON: email, password, portal
        v
POST /api/auth/login.php
        |
        +-- users + user_roles + roles
        +-- password verification, active/lockout checks
        +-- PHP session regeneration + CSRF token
        |
        v
Role-specific static dashboard and protected JSON APIs
        |
        v
MySQL srms_hostel_management
```

Relevant implementation:

- Login page and role selector: [`SRMS/login.html`](SRMS/login.html)
- Frontend auth/API clients: [`SRMS/assets/js/auth.js`](SRMS/assets/js/auth.js), [`SRMS/assets/js/api.js`](SRMS/assets/js/api.js)
- Login/session/logout endpoints: [`backend/api/auth/login.php`](backend/api/auth/login.php), [`backend/api/auth/session.php`](backend/api/auth/session.php), [`backend/api/auth/logout.php`](backend/api/auth/logout.php)
- Session and authorization middleware: [`backend/middleware/session.php`](backend/middleware/session.php)
- PHP session handler: files; no dedicated database session table was identified.
- No table with `permission` in its name was found. Endpoint role gates and scope middleware implement authorization in PHP.

## 3. Authentication workflow

1. `login.html` submits `email`, `password`, and selected `portal` as JSON to `/api/auth/login.php`.
2. The backend accepts only its configured role identifiers, loads the account, and checks active status and lockout.
3. Password verification uses `password_verify()`. A failed password increments the failed-login counter; after the configured threshold the account is temporarily locked.
4. The selected portal must exactly match a role in `user_roles` joined to `roles`.
5. On success, the PHP session ID is regenerated. The session stores the user ID, assigned roles, selected portal, and authentication time. A CSRF token is returned.
6. Later requests revalidate active status and role membership through `getCurrentSrmsUser()`. Mutating endpoints require the session CSRF token.
7. Frontend role normalization maps `VICE_CHANCELLOR` to `vc`, `HOD` to `hod`, `HOSTEL_WARDEN` to `warden`, and `PARENT` to `parent`; role routing selects the matching dashboard.
8. Logout requires POST and a valid CSRF token, clears the session, expires the cookie, and destroys the PHP session.

The backend still recognizes other roles (including Registrar and administrative roles). They were not removed or renamed to limit the visible demonstration dropdown.

## 4. Live database role and relationship mapping

Read-only queries found one assigned, active account for each portal. Account names, email addresses, password hashes, and session identifiers are intentionally omitted.

| Portal | Exact database role | Role ID | Assigned / active accounts | Current mapping / status |
|---|---|---:|---:|---|
| VC | `VICE_CHANCELLOR` | 1 | 1 / 1 | Role mapping is valid. The account is currently locked after four failed attempts; it was not retried. |
| HOD | `HOD` | 12 | 1 / 1 | Active teaching assignment to Centre for Computer Science and Applications (CCSA). One failed attempt is currently recorded; account is not locked. |
| Warden | `HOSTEL_WARDEN` | 4 | 1 / 1 | Active assignments to hostels `MAHCN` and `PNGBCN-C`. |
| Parent | `PARENT` | 8 | 1 / 1 | One active parent profile and one linked child. |

Authentication and scope relationships:

- `users` → `user_roles` → `roles`
- HOD: `users` → active `staff_profiles` → active `teaching_assignments` → `departments`
- Warden: `users` → active `staff_profiles` → active `warden_assignments` → `hostels`
- Parent: `users` → active `parents` → `parent_student_relationships` → `students`
- Student academic information: `students` → `programs` → `departments`, with results in `student_academic_results` and semester data in `academic_semesters`

The current `student_academic_results` table does **not** contain `backlog_subjects`. No role, permission, student, parent-child, or allocation records were changed. One rejected HOD authentication attempt using a provisioning credential caused the expected failed-login counter update; the counter was not reset. No password or password hash was changed.

## 5. Portal inspection

### Vice Chancellor

- Role and active account mapping exist and match `VICE_CHANCELLOR`.
- `/api/dashboard/university.php` is VC-only and provides university-level metrics.
- `/api/dashboard/academic.php` gives VC university-wide academic summaries.
- Student profile and allocation policies include university-wide VC access.
- The general student-directory endpoint does not grant VC directory listing; VC access is through authorized dashboards and profile APIs.
- Current successful login was **not retested** because the live account was already locked. Historical pre-fix tests recorded a successful VC login, dashboard redirect, data load, logout, and login after logout.

### Head of Department

- Role and active account mapping exist; active assignments resolve to CCSA.
- The academic dashboard and student directory now derive scope from active teaching assignments, not request-supplied department IDs.
- Attendance endpoints enforce assignment ownership or derive the HOD department for department reports.
- HOD is denied the VC university dashboard and hostel-administration operations.
- The post-fix authenticated dashboard and directory were not verified because the available credential attempt did not authenticate. No further attempt was made.

### Warden

- Role and active account mapping exist; active hostel assignments resolve to `MAHCN` and `PNGBCN-C`.
- Hostel, room/allocation, operational dashboard, fees, complaints, leave, gate, and library read scopes are derived from active assignments.
- Warden access to academic results was removed; it was not a permitted academic-results role.
- Library-log read results and summary counts now use the same assigned-hostel student scope. Library writes remain limited to `LIBRARY_STAFF` and `SYSTEM_ADMIN`.
- Historical pre-fix browser testing recorded Warden login and dashboard success. No authenticated post-fix browser retest was completed.

### Parent

- Role, active profile, and one parent-child relationship exist.
- Parent dashboard and `/api/hostel/my-ward.php` derive the parent profile from the authenticated user and fetch only linked children; query-supplied parent/student identifiers do not define that scope.
- Fees, complaints, and leave endpoints use the authenticated parent-child relationship.
- Parent access to the general student directory, Warden operations, and VC dashboard is denied.
- Historical pre-fix browser testing recorded Parent login and dashboard data success. No authenticated post-fix browser retest was completed.

## 6. API authorization matrix

This is a route-family/source-policy matrix, not a claim that every route or write operation was exercised live. “Allowed” and “scoped” describe the corresponding API behavior; feature-specific write restrictions are noted below.

| API / module | VC | HOD | Warden | Parent |
|---|---|---|---|---|
| Authentication | ALLOWED (exact role must be assigned) | ALLOWED (exact role must be assigned) | ALLOWED (exact role must be assigned) | ALLOWED (exact role must be assigned) |
| Own dashboard | ALLOWED | RESTRICTED / SCOPED | RESTRICTED / SCOPED | RESTRICTED / SCOPED |
| University overview | ALLOWED | DENIED | DENIED | DENIED |
| Department records | ALLOWED (academic summaries) | RESTRICTED / SCOPED (assigned departments) | NOT IMPLEMENTED as a department-data API | NOT IMPLEMENTED as a department-data API |
| Hostel records | ALLOWED | ALLOWED (hostel directory metadata) | RESTRICTED / SCOPED (active assignments) | ALLOWED (directory metadata); own allocation is scoped |
| Student directory | DENIED (directory listing; profile API is separately allowed) | RESTRICTED / SCOPED (assigned department) | RESTRICTED / SCOPED (assigned hostel residents) | DENIED (linked-child APIs are separately available) |
| Student details | ALLOWED (authorized profile) | RESTRICTED / SCOPED (department) | RESTRICTED / SCOPED through hostel operations | RESTRICTED / SCOPED (linked child only) |
| Room allocation | ALLOWED | DENIED | RESTRICTED / SCOPED (assigned hostels; authorized operations only) | RESTRICTED / SCOPED (linked child only) |
| Attendance | ALLOWED (university academic summary) | RESTRICTED / SCOPED (department / owned teaching assignments) | RESTRICTED / SCOPED (hostel operational attendance) | RESTRICTED / SCOPED (linked-child attendance) |
| Fees | ALLOWED | DENIED | RESTRICTED / SCOPED (assigned-hostel students) | RESTRICTED / SCOPED (linked children) |
| Complaints | ALLOWED | DENIED | RESTRICTED / SCOPED (assigned hostels) | RESTRICTED / SCOPED (linked children) |
| Leave | ALLOWED | DENIED | RESTRICTED / SCOPED (assigned hostels) | RESTRICTED / SCOPED (linked children) |
| Gate entry | ALLOWED | DENIED | RESTRICTED / SCOPED (assigned hostels) | DENIED |
| Notices | ALLOWED (read all statuses; publishing is permitted) | ALLOWED (published read only) | ALLOWED (published read; publishing permitted) | ALLOWED (published read only) |
| Library records | ALLOWED (read) | DENIED | RESTRICTED / SCOPED (assigned-hostel residents; read only) | DENIED |
| Reports | RESTRICTED / SCOPED (university summaries) | RESTRICTED / SCOPED (academic/attendance department scope) | RESTRICTED / SCOPED (hostel operations) | RESTRICTED / SCOPED (linked-child dashboard data) |
| User management | DENIED (`SYSTEM_ADMIN` only) | DENIED | DENIED | DENIED |

**Write-operation notes:** The HOD attendance endpoints verify authenticated staff/assignment ownership and require CSRF for writes. Hostel room allocation writes are restricted to authorized administrative/Warden roles and enforce the Warden’s assignment scope. Parent endpoints are read-only for the modules audited. User-management access is System Administrator-only. Authenticated write attempts were not sent during this audit.

## 7. Security and browser/API test results

| Test | Result | Evidence / limitation |
|---|---|---|
| Login dropdown contents | PASS | Browser showed exactly VC, HOD, Warden, Parent. |
| Role identifier mapping | PASS (source) | Values are `VICE_CHANCELLOR`, `HOD`, `HOSTEL_WARDEN`, `PARENT`; backend checks exact database role names. |
| Unauthenticated session and protected APIs | PASS | Session, academic-results, academic-dashboard, student-directory, and parent-ward GETs returned HTTP 401. |
| Unauthenticated attendance POST | PASS | POST without an authenticated session returned HTTP 401; no write occurred. |
| Direct dashboard access without session | PASS | Browser redirected `/dashboards/hod.html` to `/login.html` after the session API returned 401. |
| Valid VC login after current code changes | BLOCKED | VC account was already locked. No retry or password change was attempted. |
| Valid HOD login after current code changes | NOT VERIFIED | A provisioning credential was rejected once. HOD remains unlocked; no further attempts were made. |
| Valid Warden and Parent login after current code changes | NOT TESTED | No current authenticated browser session was available; further credential trials were avoided. |
| Historical four-role login/dashboard run | PASS (historical baseline only) | Earlier recorded browser run reported HTTP 200 and matching dashboards for all four; HOD dashboard data API then failed with 503. This does not verify the current fixes. |
| Invalid credentials and wrong portal | PASS (historical baseline only) | Earlier VC tests recorded generic HTTP 401 rejection. Not repeated during this audit. |
| Logout and session invalidation | PASS (historical baseline only) | Earlier tests recorded logout HTTP 200 with CSRF and session denial afterwards. Current direct unauthenticated route redirect was separately verified. |
| Missing CSRF with authenticated session | NOT TESTED | No authenticated mutation was made. |
| Session expiration/inactivity timeout | NOT TESTED | No controlled expiry test was performed. |
| Cross-department student-ID manipulation | NOT TESTED live | Source derives HOD scope from active assignments. An authenticated foreign-student target was not submitted. |
| Cross-hostel ID manipulation | NOT TESTED live | Source checks active Warden assignments; no authenticated target request was sent. |
| Parent-child ID manipulation | NOT TESTED live | Source derives parent and child IDs from the session relationship; no authenticated browser test was available. |
| Authenticated POST/PUT/PATCH/DELETE authorization | NOT TESTED | No mutating test requests were sent. |

The only browser console/API failure observed during the unauthenticated checks was the expected HTTP 401 from session-protected routes. No browser screenshots were saved; this avoids capturing account identity or student details.

## 8. Defects and corrections

### FIXED — Academic results schema and scope

[`backend/api/academic/index.php`](backend/api/academic/index.php) selected `student_academic_results.backlog_subjects`, which does not exist in the live schema. It also allowed `HOSTEL_WARDEN` and returned results without department scoping.

Correction:

- Removed the missing column from the query and response conversion.
- Removed Warden from the academic-results role allowlist.
- Derived HOD department IDs from active staff/teaching assignments and bound them into the results query.
- Kept university-wide result access for authorized VC, Registrar, and System Administrator roles.

### FIXED — HOD dashboard endpoint/response mismatch

[`SRMS/dashboards/hod.html`](SRMS/dashboards/hod.html) expected `summary` and `departments`, but the `academic` client key pointed to the raw results list. The frontend now calls the existing scoped `/api/dashboard/academic.php`. The department-assignment loader was extracted to [`backend/middleware/academic_dashboard_scope.php`](backend/middleware/academic_dashboard_scope.php) and reused by the dashboard and HOD student directory.

### FIXED — HOD student directory missing

[`backend/api/students/index.php`](backend/api/students/index.php) did not allow HOD directory access despite a scoped student-profile policy. HOD read access is now granted only with server-derived active department assignments. The allocation-eligibility route remains unchanged and does not grant HOD allocation access.

### FIXED — Warden library-log scope

[`backend/api/library/log.php`](backend/api/library/log.php) allowed Wardens to read all library logs and global counts. Rows and summary counts are now constrained to students currently resident in the Warden’s active assigned hostels. Library-log writes remain restricted to Library Staff and System Administrator.

### FIXED — Clean redirect after session 401

[`SRMS/assets/js/auth.js`](SRMS/assets/js/auth.js) now clears client session data and redirects to login when `checkSession()` receives 401. The unauthenticated direct-dashboard browser check passed after this change.

## 9. Files modified

- [`backend/middleware/academic_dashboard_scope.php`](backend/middleware/academic_dashboard_scope.php)
- [`backend/api/dashboard/academic.php`](backend/api/dashboard/academic.php)
- [`backend/api/academic/index.php`](backend/api/academic/index.php)
- [`backend/api/students/index.php`](backend/api/students/index.php)
- [`backend/api/library/log.php`](backend/api/library/log.php)
- [`SRMS/assets/js/api.js`](SRMS/assets/js/api.js)
- [`SRMS/dashboards/hod.html`](SRMS/dashboards/hod.html)
- [`SRMS/assets/js/auth.js`](SRMS/assets/js/auth.js)
- [`SRMS_TEST_PLAN_AND_RESULTS.md`](SRMS_TEST_PLAN_AND_RESULTS.md)

No schema, credential, role, permission, student, parent-child, or allocation records were changed.

## 10. Tests executed

- PHP syntax checks: all five changed PHP files passed.
- `php backend/tests/academic_dashboard_scope_test.php`: 8 checks passed.
- `php backend/tests/allocation_scope_test.php`: 29 checks passed.
- `php backend/tests/allocation_scope_sqlite_test.php`: 40 checks passed.
- `php backend/tests/admission_workflow_test.php`: 7 checks passed.
- Browser: four visible portal choices verified; unauthenticated direct HOD dashboard access redirected to login.
- Browser API checks: five unauthenticated protected GET routes and one unauthenticated attendance POST returned 401.
- PHP Language Server diagnostics: no problems reported in the changed PHP API files.

These are not a substitute for post-fix authenticated browser tests.

## 11. Blocked and untested functionality

- Complete authenticated post-fix login, dashboard, identity, and data checks for all four roles.
- HOD post-fix live academic dashboard and department student-directory response.
- Authenticated Warden/Parent scope-manipulation requests.
- Authenticated CSRF rejection and state-changing request authorization.
- Session expiry, inactive-account, and account lockout expiry workflows.
- Full role-by-role API testing across all 51 PHP API files.
- Database isolation, admission write/registration workflow, and other synthetic-data module write tests.
- Secure successful-login retests after an authorized credential source is confirmed and the VC account is unlocked through normal policy. A plaintext local demonstration credential file remains present; it is ignored by Git and denied by the current static-file router, but is not appropriate for deployment.

## 12. Readiness assessment

**PARTIALLY READY for the four-portal demonstration.** Role identifiers and mappings are correct, core authorization scopes are present, and the confirmed HOD/library scope defects and post-logout redirect issue are corrected in source. Unit/static and unauthenticated browser checks pass.

Do not claim all four current browser workflows as passed until a verified credential source is available and the VC lockout has expired through normal policy. Do not reset passwords or clear lockout counters as part of this audit. Then repeat the four role logins, dashboard/API scope checks, logout, and direct protected-page checks.
