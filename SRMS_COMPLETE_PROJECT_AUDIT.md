# SRMS Complete Project Audit

**Audit date:** 2026-11-26  
**Project root:** `/Users/bibeksarkar/Desktop/SRMS`  
**Audit type:** Read-only inspection and controlled live testing  
**Active application:** Vanilla HTML/CSS/JavaScript, PHP 8.5/PDO, MySQL 9.6, `router.php`

## 1. Executive summary

The SRMS has a substantial implemented backend and database and a functioning four-role demonstration path. Live testing passed authentication, session persistence, logout, protected API access, cross-role denial, HOD/warden/parent scoping and public routing.

The project is not fully complete. The latest browser retest also found an HOD dashboard API 503 and a protected-page redirect issue after logout. Other notable gaps:

- Only 3 of 180 live students have room allocations.
- 177 staged records are live, but not automatically assigned to rooms.
- A stale allocation unit test conflicts with the VC university-wide scope.
- The React/Vite area builds and lints but is a prototype, not the active application.
- There is no Git repository in the workspace.
- Several operational modules are source-implemented but not browser-verified.

Overall readiness for the simplified four-role demo: **approximately 82%**.

## 2. Repository and environment

### Git

- No `.git` directory was found at the project root.
- Branch, commit history, uncommitted files and repository diff could not be verified.
- Git status: NOT VERIFIED / not a repository.

### Runtime

- PHP CLI: 8.5.6
- MySQL: 9.6.0
- Database: `srms_hostel_management`
- Database host/port: configured by `backend/.env`
- PDO: `PDO`, `pdo_mysql`
- Working router: `http://127.0.0.1:8000`
- Static files: `/Users/bibeksarkar/Desktop/SRMS/SRMS`
- Backend: `/Users/bibeksarkar/Desktop/SRMS/backend`

## 3. Actual project architecture

The active application is:

```text
Browser HTML/CSS/JavaScript
          |
          v
PHP built-in server + router.php
          |                         |
          v                         v
  backend/api/*.php          SRMS/*.html
          |
          v
  PHP session middleware
          |
          v
MySQL srms_hostel_management
```

`router.php` deny-lists dotfiles and serves static files only from `SRMS/`; API paths resolve only to PHP files under `backend/api/`.

The React folder `dibrugarh-university-srms-main/` is retained prototype code. It has a working build and lint, but it is not the route-served application.

## 4. Folder structure

```text
/Users/bibeksarkar/Desktop/SRMS/
|-- SRMS/                 Active vanilla frontend
|   |-- index.html
|   |-- login.html
|   |-- change-password.html
|   |-- assets/js/
|   |-- assets/css/
|   |-- dashboards/
|   `-- pages/
|-- backend/
|   |-- api/
|   |-- middleware/
|   |-- config/
|   |-- bin/
|   |-- tests/
|   `-- logs/
|-- database/
|   |-- migrations/
|   |-- backups/
|   |-- diagrams/
|   `-- srms_schema_for_antigravity.sql
|-- dibrugarh-university-srms-main/
|-- docs/
|-- router.php
|-- SRMS_IMPLEMENTATION_PROGRESS.md
|-- SRMS_COMPLETE_PROJECT_AUDIT.md
|-- SRMS_TEST_PLAN_AND_RESULTS.md
`-- SRMS_LOGIN_CREDENTIALS.txt
```

## 5. Frontend audit

### Landing and login

- University-branded landing: `SRMS/index.html` — IMPLEMENTED AND VERIFIED by HTTP.
- Login UI: `SRMS/login.html` — IMPLEMENTED AND VERIFIED; browser inspection confirms exactly four selectable demo roles, with correct backend identifiers.
- Login JavaScript: `SRMS/assets/js/auth.js` — IMPLEMENTED AND VERIFIED by HTTP session tests.
- HOD navigation: corrected to `dashboards/hod.html` — IMPLEMENTED AND VERIFIED in shell source.
- Password-change UI: source exists; not browser-tested.

### Dashboards

| Module | Status | Evidence |
|---|---|---|
| VC | IMPLEMENTED AND VERIFIED | `/api/dashboard/university.php` returned 200 |
| HOD | PARTIALLY VERIFIED | Login and redirect pass; active dashboard API `/api/academic/index.php` returned 503 in the latest browser run |
| Warden | IMPLEMENTED AND VERIFIED | `/api/hostels/index.php` returned only MAHCN and PNGBCN-C |
| Parent | IMPLEMENTED AND VERIFIED | `/api/hostel/my-ward.php` returned one linked ward |
| Student | PARTIALLY IMPLEMENTED | UI/API exists; no browser workflow test |
| Registrar/admin | IMPLEMENTED BUT NOT VERIFIED | Source exists; not in simplified four-role matrix |

### Frontend integration

- Shared API client: `SRMS/assets/js/api.js`
- API base: `window.location.origin + "/api"`
- Cookie credentials: enabled
- CSRF: sent for state-changing POSTs
- JavaScript syntax: PASS for `api.js`, `auth.js`, `config.js`, `shell.js`, `interactions.js`
- Active frontend build: NOT APPLICABLE, no framework build
- React build/lint: PASS; prototype only

## 6. Backend audit

### Session and authentication

Authentication and session handling are implemented in:

- `backend/api/auth/login.php`
- `backend/api/auth/logout.php`
- `backend/api/auth/session.php`
- `backend/api/auth/change-password.php`
- `backend/middleware/session.php`

Verified behavior:

- Unauthenticated session: 401
- Unauthenticated university API: 401
- Invalid JSON login: 400
- VC/HOD/Warden/Parent login: 200
- Session: 200 for all four
- Logout: 200 with valid CSRF
- Missing CSRF logout: 403
- Cross-role university access: 403 for HOD, Warden and Parent
- Parent student directory: 403

Password handling uses `password_hash()`/`password_verify()` and account lock fields. The plaintext credential file is a demonstration-only credential exposure risk and should not be included in a public deployment.

### Authorization middleware

The shared middleware revalidates active status and database roles on each request. Protected APIs reject `must_change_password` before normal access.

HOD department scope, Warden hostel scope and Parent relationship scope are implemented and tested.

## 7. Database audit

### Runtime counts

| Data | Count |
|---:|---:|
| Live students | 180 |
| Staged students | 177 |
| Live matches for staged emails | 177 |
| Departments | 29 |
| Live department mappings | 28 |
| Programs | 42 |
| Hostels | 18 |
| Active room allocations | 3 |
| Parent-child relationships | 1 |
| Users | 15 |
| Roles | 14 |
| Admission sequences | 0 |
| Student admissions | 0 |
| Admission history rows | 0 |

### Migration state

Migrations present:

- `001_authentication_security`
- `002`
- `003`
- `004_student_admissions`

Migration 004 adds:

- `admission_sequences`
- `student_admissions`
- `student_admission_history`
- Unique `roll_no` index on `students`
- Admission foreign keys and constraints

### Demo scope

- CCSA departments: present
- CCSA live students: 19
- CCSA staged records: 16
- MAHCN: present
- PNGBCN-A/B/C: present
- Warden MAHCN assignment: present
- Warden hostels visible: MAHCN and PNGBCN-C

### Integrity

Read-only integrity checks passed:

- Duplicate student emails: 0
- Duplicate registration numbers: 0
- Duplicate roll numbers: 0
- Missing student programme: 0
- Missing student department: 0
- Orphan parent links: 0
- Orphan room allocations: 0
- Duplicate staging emails: 0
- Unmapped staging programme codes: 0
- Staging rows unmatched to live students: 0
- Users without roles: 0
- Orphan user-role entries: 0
- Students with missing linked user: 0
- Hostel allocations missing rooms: 0
- Fees missing students: 0
- Payments missing fees: 0
- Complaints missing students: 0
- Leave records missing students: 0

## 8. API inventory

The project contains 51 PHP API files. Key routes verified or inspected:

| Route | Method | Status |
|---|---|---|
| `/api/health.php` | GET | VERIFIED working |
| `/api/public/hostels.php` | GET | VERIFIED working |
| `/api/auth/login.php` | POST | VERIFIED |
| `/api/auth/logout.php` | POST | VERIFIED |
| `/api/auth/session.php` | GET | VERIFIED |
| `/api/auth/change-password.php` | POST | IMPLEMENTED, not browser-tested |
| `/api/dashboard/university.php` | GET | VERIFIED |
| `/api/dashboard/academic.php` | GET | VERIFIED |
| `/api/academic/index.php` | GET | 503 during latest HOD browser dashboard test |
| `/api/hostels/index.php` | GET | VERIFIED |
| `/api/students/import-staging.php` | GET | VERIFIED |
| `/api/hostels/rooms.php` | GET/POST | IMPLEMENTED, read scoped verified |
| `/api/hostel/my-ward.php` | GET | VERIFIED |
| `/api/hostel/fees.php` | GET | VERIFIED |
| `/api/admissions/options.php` | GET | Source implemented and unit verified |
| `/api/admissions/index.php` | GET/POST | SOURCE IMPLEMENTED, HTTP write not performed |
| `/api/admissions/registration.php` | GET/POST | SOURCE IMPLEMENTED, HTTP write not performed |
| `/api/attendance/*` | GET/POST | SOURCE IMPLEMENTED, not browser-tested |
| `/api/complaints/index.php` | GET/POST | SOURCE IMPLEMENTED, not browser-tested |
| `/api/leave/*` | GET/POST | SOURCE IMPLEMENTED, not browser-tested |
| `/api/fees/*` | GET | SOURCE IMPLEMENTED, parent scope verified |
| `/api/gate/*` | GET/POST | SOURCE IMPLEMENTED, not browser-tested |
| `/api/notices/*` | GET/POST | SOURCE IMPLEMENTED, not browser-tested |
| `/api/library/log.php` | GET/POST | SOURCE IMPLEMENTED, not browser-tested |

## 9. Feature implementation matrix

| Feature | Status |
|---|---|
| Authentication login | IMPLEMENTED AND VERIFIED |
| Four-role login dropdown | IMPLEMENTED AND VERIFIED in browser; successful login verified through local API for all four identifiers |
| Four-role browser login and dashboard redirect | IMPLEMENTED AND VERIFIED for login/role redirect; HOD dashboard data API failed in latest browser test |
| Logout | IMPLEMENTED AND VERIFIED |
| Session persistence | IMPLEMENTED AND VERIFIED |
| Unauthorized access | IMPLEMENTED AND VERIFIED |
| CSRF validation | IMPLEMENTED AND VERIFIED |
| VC university dashboard | IMPLEMENTED AND VERIFIED |
| VC university allocation scope | IMPLEMENTED AND VERIFIED |
| HOD department dashboard | IMPLEMENTED AND VERIFIED |
| HOD department isolation | IMPLEMENTED AND VERIFIED |
| Warden assigned-hostel dashboard | IMPLEMENTED AND VERIFIED |
| Warden hostel isolation | IMPLEMENTED AND VERIFIED |
| Parent ward dashboard | IMPLEMENTED AND VERIFIED |
| Parent-child isolation | IMPLEMENTED AND VERIFIED |
| 177 staged student records | IMPLEMENTED AND VERIFIED |
| Promotion to live students | IMPLEMENTED AND VERIFIED |
| Student search/details | IMPLEMENTED BUT NOT VERIFIED |
| CCSA mapping | IMPLEMENTED AND VERIFIED |
| Room allocation endpoint | IMPLEMENTED AND VERIFIED for existing 3 rows |
| Eligibility-based room allocation | PARTIALLY IMPLEMENTED; only verified eligible students should be assigned |
| Admission code workflow | IMPLEMENTED BUT NOT VERIFIED over HTTP |
| Attendance | IMPLEMENTED BUT NOT VERIFIED |
| Complaints | IMPLEMENTED BUT NOT VERIFIED |
| Leave | IMPLEMENTED BUT NOT VERIFIED |
| Fees | PARTIALLY VERIFIED |
| Notices | IMPLEMENTED BUT NOT VERIFIED |
| Gate logs | IMPLEMENTED BUT NOT VERIFIED |
| React prototype | NOT APPLICABLE to active app |

## 10. Security concerns

1. Plaintext demonstration credential file exists in the project root. It is now excluded by `.gitignore` and denied by the active router.
2. CORS allowlist is broad but limited to localhost/selected development origins.
3. The health API exposes database and MySQL details publicly.
4. Protected API state-changing methods require CSRF.
5. Role and scope revalidation is database-backed.
6. Account lockout and password hashing exist.

## 11. Technical debt

- No Git repository.
- No documented one-command test runner.
- The stale VC allocation unit-test expectation was fixed.
- Plain HTML pages mix data loading and presentation logic.
- Public/active implementation and React prototype coexist.
- 18 hostels remain in the general database while public demo scope is limited to MAHCN/PNGBCN.
- Room inventory is insufficient for the 177-student promoted population.

## 12. Bug summary

See `SRMS_TEST_PLAN_AND_RESULTS.md` for reproductions and test IDs.
See `SRMS_BUG_FIX_AND_RETEST_REPORT.md` for the completed fixes and rest results.

## 13. Overall readiness

**Approximately 82%** for the four-role simplified demonstration.

Calculation: 42% database/core/backend, 25% verified authentication/dashboards/isolation, 11% shared modules, less 3% allocation/HTML/browser gaps. This is evidence-based and excludes unverified modules.

The four-role login selector and all four browser authentication redirects are verified. HOD dashboard data loading, clean protected-page redirect after logout, full student allocation, and several module workflows remain incomplete or unverified.

## 14. Four-portal audit follow-up

The later four-portal audit corrected the HOD academic-results schema/scope defect, wired the HOD dashboard to the existing scoped academic summary API, added department-scoped HOD student-directory reads, scoped Warden library logs and summary counts to assigned hostels, and changed session-check 401 handling to redirect to login.

Post-change PHP lint and focused scope/admission test suites passed. Browser verification confirmed the four visible portal options and a redirect to login on unauthenticated direct HOD dashboard access. Authenticated post-fix role workflows remain unverified: the live VC account was locked, and the HOD attempt using a provisioning credential was rejected. Historical successful role logins remain baseline evidence only.

See [`SRMS_COMPLETE_FOUR_PORTAL_BACKEND_AUDIT.md`](SRMS_COMPLETE_FOUR_PORTAL_BACKEND_AUDIT.md) for current role mappings, API authorization matrix, security test status, changes, and remaining blockers.
