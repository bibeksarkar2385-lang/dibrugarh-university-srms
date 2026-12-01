# SRMS Handover Audit — 2026-11-30

## Scope and current health

This audit continues the existing PHP/MySQL application in `/Users/bibeksarkar/Desktop/SRMS`. It does not replace the project or reset its database.

- The local app is responding at `http://127.0.0.1:8000`; `/api/health.php` returned HTTP 200 and confirmed a live connection to `srms_hostel_management`.
- Runtime versions: PHP 8.5.6 and MySQL 9.6.0.
- The live schema has 58 base tables and 9 views. The database is reachable through the application account `srms_app`.
- The application account has SELECT, INSERT, UPDATE, DELETE and EXECUTE privileges on the SRMS database. It cannot apply DDL migrations.
- The project directory has no Git metadata, so `git status` and a commit-based changed-file audit are unavailable.

## Existing workflow implementation

Source and automated-test inspection confirms that the existing application includes:

- VC, HOD, Warden and Parent role families with backend authorization and scope checks.
- HOD admission confirmation details, database-backed submission, physical hostel-unit selection, document upload, quota reservation and duplicate-submit protection.
- Warden admission queues filtered by physical hostel assignment, document review and admission decisions.
- Parent-child linkage and single-use setup-token flow. Parent activation is gated by the admission workflow.
- Five-second dashboard polling and manual refresh controls for HOD, Warden, VC and Parent views.
- A server-labelled, database-backed Demonstration Mode, which is currently enabled.
- The prior HOD form-reset fix: the handler captures the form before awaiting the upload and resets only after a confirmed successful response. Its source regression test passes.

These source checks do not substitute for a current authenticated browser walkthrough.

## Current admission and assignment state

The admission identified in the handover as `26MCA00002` exists once in the database. Its current records show:

- Admission: `PROVISIONAL`; verification: `PENDING`; hostel application: `PENDING`.
- Selected physical unit: `PNGBCN-A`.
- One uploaded document is marked `VERIFIED`.
- One Parent-child relationship exists. The Parent account is `INACTIVE`, with one unused, unexpired setup token.
- No room allocation exists for this admission.
- Dr. Jitu Borah has an active assignment to `PNGBCN-A`, so the assigned Warden matches the selected unit.

This appears to be an existing student admission, so it was not accepted, rejected, resubmitted or otherwise changed during the audit.

The requested active assignments are present: Dr. Jitu Borah at PNGBCN-A and PNGBCN-C; Dr. Manoj Dutta at PNGBCN-B; and Pranjit Baruah at MAHCN. MBCN has no active Warden assignment. There is also another active Warden assignment at PNGBCN-C beyond those three named records. It was left unchanged and should be confirmed as an authorized appointment before treating the named mapping as exclusive.

Recorded room inventory exists only in PNGBCN-C: 5 rooms with total capacity 9; 4 active allocations occupy 3 rooms. PNGBCN-A has no room records, so this admission cannot receive a real bed there until authoritative room inventory exists. No rooms, floors or beds were invented.

## `event_type` warning and migration

The live `student_admission_history.event_type` column is currently:

`ENUM('ADMISSION_CREATED','REGISTRATION_UPDATED','ADMISSION_REJECTED')`

The current Warden workflow also inserts `ADMISSION_ACCEPTED`, `ADMISSION_RETURNED` and `ROOM_ALLOCATED`. Those legal workflow values are absent from the live enum and explain the truncation warning. The most likely value for the warning shown during acceptance is `ADMISSION_ACCEPTED`, the literal inserted in the Warden acceptance branch. The retained runtime stderr is not available to independently confirm the specific request. The live database has only `ADMISSION_CREATED` history rows and no committed Warden decision for the pending case; return and allocation attempts would hit the same schema mismatch.

The already-authored `database/migrations/013_connected_admission_workflow.sql` adds those history values and the `REJECTED` admission and verification statuses used by current code. The live migration ledger currently ends at 012, so migration 013 is **not yet applied**. The existing app account cannot apply it. An interactive MySQL prompt was opened, but this Codex session could not receive keyboard input; no password was entered and no migration ran. The user will need to run the migration in their own macOS Terminal and report completion before schema verification and event-insertion testing can proceed.

## Backup and preservation

The recent backup `/Users/bibeksarkar/Desktop/SRMS/database/backups/srms_before_repair_20261130.sql` completed on 2026-11-30 at 17:41:18 and includes `26MCA00002`. It contains all 58 base tables and 9 views. Its mode was tightened to `0600` because it contains student data. Restore has not been tested. No student, admission, parent, hostel, room, bed, staff or schema records were changed during this audit. Successful API smoke logins updated normal user login/security metadata and their sessions were logged out.

## Checks run in this audit

- All 24 PHP test files passed: **348 checks, 0 failures**.
- PHP syntax: **195 files, 0 errors**.
- All 7 shared JavaScript files and 4 inline dashboard scripts passed syntax checks.
- Database consistency checks found no orphan admissions, orphan applications, orphan documents, duplicate admission codes, duplicate active student allocations, duplicate active beds, or rooms over capacity.
- Backend health check returned HTTP 200.
- Authenticated HTTP smoke tests succeeded for VC, HOD, Dr. Jitu Borah’s Warden account and an existing active demo Parent account. Each login, role API read and logout returned HTTP 200. The HOD application list and Jitu’s PNGBCN-A Warden queue both included the pending `26MCA00002` record. This verified API traffic, not a browser-rendered workflow; the active Parent account used for the smoke test is separate from the pending admission’s inactive Parent account.

## Remaining blockers and limits

1. Apply migration 013 with interactive root authentication, then verify the live column definitions, migration ledger and existing record counts. Test the newly supported history-event inserts inside a transaction and roll it back.
2. Do not perform Warden accept/reject or Parent activation against the existing pending admission. Use disposable fixture data for write-flow testing.
3. No physical room inventory exists at PNGBCN-A, so real bed allocation for the current application is not possible with the existing inventory.
4. The active second Warden assignment at PNGBCN-C needs confirmation; it was not modified.
5. Computer-use browser access was unavailable. Browser console errors and authenticated visual portal checks could not be inspected in this pass.
6. PHP `log_errors` is enabled, but no `error_log` file is configured; the running PHP server writes to its attached terminal. Historical server stderr was not available for inspection.

