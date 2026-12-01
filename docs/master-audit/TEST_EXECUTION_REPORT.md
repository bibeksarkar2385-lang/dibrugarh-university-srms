# SRMS Test Execution Report

**Latest takeover retest:** Current results are summarized above and detailed in the final section. The earlier role and end-to-end runs remain historical, not current evidence.

**Execution date:** 2026-11-30  
**Project:** /Users/bibeksarkar/Desktop/SRMS  
**Environment:** Local PHP app at 127.0.0.1:8000 with live MySQL database srms_hostel_management

## Latest retest summary — 2026-11-30

| Test group | Result |
| --- | --- |
| Backend test files | PASS — 20 files, 276 checks, 0 failures |
| PHP syntax | PASS — 108 files, 0 errors |
| Shared JavaScript syntax | PASS — 7 files |
| Inline JavaScript syntax | PASS — 4 scripts |
| Live authenticated portals and API | NOT TESTED in this retest |
| Full HOD → Warden → Parent workflow | BLOCKED — live pending record and no disposable database privilege |

The 46 live checks and 23 end-to-end checks described later in this report are the earlier execution record. They were not rerun in the latest takeover pass.

## Previously reported backend and live tests (historical)

All 18 standalone PHP test files in backend/tests passed. Coverage included HOD/VC department access, attendance scope, admission workflow helpers, allocation scope including SQLite scope checks, portal-role policy, demo hostel scope, directory access, Parent/student visibility, hostel eligibility, and student account lifecycle.

## Live portal and authorization checks

The checks used existing accounts and the secure local credential files. Passwords and tokens were not copied into test output.

- VC login, session refresh, university dashboard, gate-log endpoint, workflow-audit feed, logout, and Warden-action denial passed.
- The VC appointment feed matched all four confirmed assignments with full department names: Dr. Jitu Borah at PNGBCN-A and PNGBCN-C; Dr. Manoj Dutta at PNGBCN-B; and Pranjit Baruah at MAHCN. The VC view retained CSWS and CSPES labels where useful. MBCN remained pending and unassigned.
- CCSA HOD login, admission options, application list, denied unrelated department selection, CSRF enforcement, and denial of VC access passed.
- Jitu’s PNGBCN-A and PNGBCN-C sessions each returned the corresponding Warden profile and queue. Manoj’s PNGBCN-B and Pranjit’s MAHCN sessions returned the confirmed full department name and exact assigned hostel list.
- All three Wardens were denied an unassigned hostel selection. Tampered hostel query parameters did not change the selected Warden hostel.
- Parent login and dashboard returned only linked eligible students. A changed student_id query did not expose an unrelated student. Parent access to Warden management was denied.
- Successful logout invalidated VC, HOD, Parent, and all tested Warden sessions. An incorrect password was denied for a DEMO Warden, and the next valid login succeeded with the failed-attempt counter reset.

## End-to-end workflow checks

Two temporary, clearly labelled fixture admissions were submitted through the HOD API using a synthetic PDF and .invalid contact addresses. They were not real student records.

The acceptance fixture received an existing PNGBCN-C bed. Its Parent setup link was exercised; Parent login was denied before Warden verification and allowed after the assigned Warden verified the document and admission. The Parent dashboard showed only that fixture student. PNGBCN-A could not see the PNGBCN-C fixture.

The second fixture was rejected by the assigned PNGBCN-C Warden. A Warden assigned only to PNGBCN-A could not reject it. The successful rejection required a reason, marked the application REJECTED, cancelled the provisional allocation, released the department quota reservation, added the rejection history event, and removed the record from the Warden action queue. The VC dashboard exposed the rejection action metadata.

All 23 end-to-end assertions passed in the final run. Cleanup removed both fixture students and admissions, Parent fixture accounts and links, test documents, allocation rows, history rows, setup tokens, and workflow audit entries. The CCSA/PNGBCN quota returned to 3 reserved seats, the 2026 BCA sequence returned to serial 1, and final row counts matched the initial baseline. No fixture student, Parent account, or document remained.

### First-run cleanup note

The first end-to-end run found a duplicate named PDO placeholder in the temporary test runner’s cleanup step. The fixture rows had already been removed, but the runner stopped before restoring quota and admission-sequence counters. I checked the remaining table counts against the pretest backup, restored those two counters to their exact baseline values, corrected the cleanup statement, and reran the full end-to-end workflow. The final run passed and restored both counters automatically.

## Final live database checks

| Table or value | Final result |
| --- | ---: |
| Students | 181 |
| Staging rows | 177 |
| Active hostels | 18 |
| Rooms | 5 |
| Room-allocation history rows | 6 |
| Warden-assignment history rows | 7 |
| Operational admissions | 1 |
| Hostel applications | 1 |
| Admission documents | 1 |
| Admission history rows | 1 |
| Parent accounts | 1 |
| Parent/student links | 2 |
| Audit rows | 26 |
| CCSA / PNGBCN reserved seats | 3 |
| 2026 BCA admission serial | 1 |
| Remaining audit fixture students/accounts/documents | 0 |
| Active MBCN Wardens | 0 |

Migration 011 is recorded in schema_migrations. Migration 012 is applied and recorded.

## Confirmed DEMO Warden records

These were existing user-authorized DEMO records verified during this audit; they were not recreated:

| Staff record | Login ID | Active hostel appointments | Appointment date |
| --- | --- | --- | --- |
| DEMO-STAFF-001 — Dr. Jitu Borah | demo.warden.jitu.borah | PNGBCN-A, PNGBCN-C | 2026-11-29, DEMO date |
| DEMO-STAFF-002 — Dr. Manoj Dutta | demo.warden.manoj.dutta | PNGBCN-B | 2026-11-29, DEMO date |
| DEMO-STAFF-003 — Pranjit Baruah | demo.warden.pranjit.baruah | MAHCN | 2026-11-29, DEMO date |

The local handover file is /Users/bibeksarkar/Documents/Codex/2026-11-29/files-pasted-by-the-user-codex/outputs/SRMS_DEMO_WARDEN_CREDENTIALS_2026-11-29.txt and has mode 0600. Passwords are intentionally not included in this report. MBCN remains unassigned.

## Not tested

- Elapsed idle or absolute session expiry was not tested. The application does not currently enforce an application-level timeout; PHP garbage collection is nondeterministic. Session refresh and explicit logout invalidation were tested.
- Physical room allocation could only be exercised at PNGBCN-C because the other 17 active hostels have no recorded rooms. No room or capacity values were invented.
- HOD accounts were tested only for the existing active CCSA assignment. No missing HOD identities or accounts were fabricated.

## Backup

Before applying schema changes, a mode-0600 backup was saved at:

database/backups/srms_pre_rejection_migration_20261129.sql

The dump contains the live base-table data and view definitions. Restore was not tested.

## Latest takeover retest — 2026-11-30

This retest supersedes the current summary counts above for automated tests and syntax checks. The earlier 46 live portal/API checks and 23 end-to-end checks are historical results; they were not rerun during this pass.

| Test group | Latest result |
| --- | --- |
| PHP test files | PASS — 20 files, 276 checks, 0 failures |
| PHP syntax | PASS — 108 files, 0 errors |
| Shared JavaScript syntax | PASS — 7 files |
| Inline JavaScript syntax | PASS — 4 scripts in HOD, Warden, VC, and Parent setup pages |
| Browser route check | PASS — root landing page, HOD login page, Parent setup page, and backend health page loaded |
| Unauthenticated VC dashboard API | PASS — returned an authentication-required response |
| Database connectivity | PASS — MySQL 9.6.0, `srms_hostel_management` |
| Database integrity checks | PASS — zero checked duplicates/orphans/duplicate beds/over-capacity rooms; quota and sequence checks reconciled |
| HOD-to-Warden-to-Parent live write flow | BLOCKED — no disposable database privilege; a potentially genuine pending admission already exists |

The 18 existing PHP tests all passed. The added `hod_form_reset_source_test.php` passed 8 source-contract checks. The added `parent_setup_source_test.php` passed 11 source-contract checks. These two tests guard source behavior and do not claim an executed database workflow.

The first normal-sandbox attempt to run the MySQL-backed admission helper test could not reach local MySQL. It was rerun with local database access and passed all 8 checks. The test only reads configured hostel options; no database writes were performed.

The current database contains one provisional/pending/allocated admission, one confirmed/verified/allocated admission, and one unused, unexpired Parent setup token. No new registration, Warden decision, password setup, login attempt, or logout was issued. This avoided altering a potentially genuine student or guardian record. The exact Safari submission identity was not supplied, so the pending record was not assumed to be a test fixture.

The full authenticated role isolation matrix and live dashboard refresh remain NOT TESTED in this retest. The only live authorization check was an unauthenticated request to the VC dashboard API, which was denied. No credentials or tokens were read into test output.

No database migration was applied. No live database backup was created because the retest made no live database changes.
