# SRMS Bug Fix and Retest Report

**Date:** 2026-11-26

## 1. Scope

This report records the controlled fixes made after the initial audit. No existing database records, migrations or frontend layouts were deleted or redesigned. No room allocations or admission records were created.

## 2. Bug Fix BUG-001: stale VC allocation unit-test expectation

### Original bug ID

BUG-001

### Root cause

`backend/tests/allocation_scope_test.php` contained an assertion that VICE_CHANCELLOR should receive denied allocation scope. The implementation and SQLite integration test already treat VICE_CHANCELLOR as university-wide.

### File modified

- `backend/tests/allocation_scope_test.php`

### Fix implemented

Changed the VC assertion from denied access to `all` access.

### Before

- Allocation policy suite: 28 pass, 1 fail.
- Failure: VC was expected to be denied.

### After

- Allocation policy suite: 29 checks, 0 failed.
- Allocation SQLite suite: 40 checks, 0 failed.
- Academic dashboard suite: 8 checks, 0 failed.
- Admission workflow suite: 7 checks, 0 failed.

## 3. Bug Mitigation BUG-003: credential file repository exposure

### Original bug ID

BUG-003

### Root cause

The plaintext demonstration credential file was present in the project root and was not listed in `.gitignore`.

### Files modified

- `.gitignore`

### Fix implemented

Added `SRMS_LOGIN_CREDENTIALS.txt` to the ignore list. The file was not deleted and credentials were not changed.

### Retest

- HTTP route for `/SRMS_LOGIN_CREDENTIALS.txt`: 404
- HTTP route for `/backend/.env`: 404
- HTTP route for `/database/srms_schema_for_antigravity.sql`: 404
- `router.php` continues to deny files outside `SRMS/` and `backend/api/`.

## 4. Browser testing

Browser automation was available and executed against `http://127.0.0.1:8000`.

### Verified

- Landing page loaded.
- Login page loaded.
- HOD query parameter selected the HOD portal.
- Invalid browser login returned the access-error UI.
- Browser console showed the expected 401 response for invalid credentials.

### Blocked

- Browser login and dashboard rendering for the four real role accounts could not be performed with credential values in browser automation without exposing or injecting secrets.
- HTTP login/session/logout tests passed for all four roles outside the browser. A fresh local API login retest returned HTTP 200 and the matching role for each of the four demo identifiers; credentials were not included in output or this report.
- Browser logout and dashboard navigation were therefore recorded as blocked, not passed.

No testing framework was installed.

## 5. Four-role login dropdown requirement

### Change verified

`SRMS/login.html` now exposes only the four demonstration roles in the visible selector: Vice Chancellor (VC), Head of Department (HOD), Warden, and Parent. The quick-select controls and supported URL preselection aliases select those same roles. The existing layout and styling were preserved; backend role policies and other database roles were not changed.

### Retests

- Browser inspection: exactly four selectable roles; no additional role options.
- Browser URL aliases and quick-select controls: each selected the expected role identifier (`VICE_CHANCELLOR`, `HOD`, `HOSTEL_WARDEN`, or `PARENT`).
- Successful local API login: all four role identifiers returned HTTP 200 and the corresponding role.
- Invalid browser login: returned HTTP 401, displayed the access-error message, and remained on the login page.
- Successful browser-form login, dashboard redirection, authenticated dashboard rendering, and browser logout: BLOCKED / NOT TESTED. API login success is not being treated as proof of browser redirect behavior.

No backend authorization policy or database role/account was removed or weakened.

## 6. Admission and registration workflow

Source and unit testing passed:

- Admission code format, including `25MCA00002`.
- Academic-year/programme sequence design.
- Duplicate prevention source logic.
- MAHCN/PNGBCN option mapping.
- Existing student-record update logic is present.
- Admission code is stored separately and is not overwritten by registration updates.

Write testing was blocked because no isolated test database was available and real student/admission tables must not be modified for a read-only audit.

## 7. Room inventory and allocation report

### Verified room inventory

| Hostel | Available room rows | Available capacity |
|---|---:|---:|
| MAHCN | 0 | 0 |
| PNGBCN-A | 0 | 0 |
| PNGBCN-B | 0 | 0 |
| PNGBCN-C | 5 | 9 |

Verified active allocations:

- PNGBCN-C: 3 active allocations

### Staged hostel mappings

| Staging hostel label | Count |
|---|---:|
| MAHCN | 102 |
| PNGBCN-A | 12 |
| MDCN | 3 |
| MBCN | 60 |

The staged mapping includes 177 rows, but 63 rows map to MDCN/MBCN rather than the simplified MAHCN/PNGBCN scope. All 177 staging rows match a live student by email.

### Room-allocation limitation

No real room allocations were created. The 177 live records should not be assigned without verified hostel eligibility, block/floor/room inventory and approval.

## 8. Security retest

Passed:

- Unauthenticated session: 401
- Unauthenticated university and role-protected APIs: 401
- Invalid login payload: 400
- Invalid login credentials: 401
- Missing CSRF logout: 403
- HOD cannot access university dashboard: 403
- Warden cannot access university dashboard: 403
- Parent cannot access student directory or university dashboard: 403
- HOD manipulated department filter returns no cross-department records
- Parent `student_id` request parameters are ignored and linked ward scope remains enforced
- Warden `hostel_id` request parameters cannot widen the assigned-hostel scope

## 9. Essential API summary

All audited unauthenticated protected endpoints returned 401. Core four-role endpoint tests passed. HOD staging, Warden allocation and Parent fee endpoints returned scoped data.

The following groups were source-implemented but did not receive complete browser workflows:

- Attendance
- Complaints
- Leave
- Gate entry
- Notices
- Library records
- Admission write operations

## 10. Remaining limitations

1. Room inventory is missing for MAHCN and PNGBCN-A/B.
2. No bulk allocation should be performed without approval.
3. Admission write workflow is not isolated for real write testing.
4. Valid browser sessions were not injected for all four roles.
5. There is no Git repository for diff/history audit.
6. Plaintext credential file remains on disk but is ignored and denied by the router.

## 11. Final result

- BUG-001: FIXED
- BUG-003: MITIGATED
- Stale test suite: PASS
- Core security/API role tests: PASS
- Browser landing/login: PASS
- Browser four-role dashboards: BLOCKED
- Room allocation: BLOCKED pending verified inventory and approval
- Admission write workflow: BLOCKED pending isolated test database
