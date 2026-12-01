# SRMS Bug Fix Report

**Completion date:** 2026-11-30

## Warden admission rejection

The Warden endpoint and dashboard had no final rejection action even though hostel applications support a REJECTED status. The Warden dashboard exposed only Return and Verify.

The Warden API now accepts REJECT_ADMISSION with a required reason. It locks the pending provisional admission, verifies that it belongs to the Warden’s selected physical hostel, and rejects only a still-pending hostel application. In one transaction it:

- Sets the hostel application to REJECTED and retains the Warden reason.
- Marks the provisional admission CANCELLED and stores the decision metadata.
- Cancels any active provisional room allocation and pending allocation exception.
- Releases one reserved department quota seat.
- Writes an ADMISSION_REJECTED history event and an audit entry.

The Warden dashboard displays a Reject admission action only for a pending provisional record and asks for confirmation before submission. The rejection reason is required.

The end-to-end tests verified a valid rejection, a cross-hostel denial, quota release, cancelled provisional allocation, retained history, and removal from the Warden action queue.

## Faculty department and assignment display

VC and Warden dashboards now show the confirmed Warden name, designation, full department name, and assigned hostel codes. Demo profiles are labelled DEMO. CSWS and CSPES remain available as concise labels on the VC appointment table.

The database department master was not renamed. The dashboard display uses the names confirmed by the user for Assamese Department and Centre for Social Work and Studies. Existing DEMO staff and appointment records were preserved.

## VC oversight

The VC dashboard now includes recent gate activity through the existing VC-authorized gate-log API. The university dashboard API now also returns up to 25 recent admissions, hostels, or gate audit events with actor, action, module, record reference, and time. It omits the old/new JSON payloads to avoid displaying unrelated personal details.

## Migration ledger and schema

The live staff_profiles department column and foreign key from migration 011 already existed, but the schema_migrations table had not recorded migration 011. The ledger entry was added.

Migration 012 extends admission history with ADMISSION_REJECTED and allocation-exception status with CANCELLED. Both migrations are recorded in schema_migrations. No room, hostel capacity, student, account credential, or Warden appointment data was altered by the schema changes.

## Existing data and scope

The three confirmed demo Wardens retain exactly their confirmed scopes: Jitu Borah at PNGBCN-A and PNGBCN-C, Manoj Dutta at PNGBCN-B, and Pranjit Baruah at MAHCN. MBCN remains unassigned. Appointment history was preserved, and no official staff ID, email, phone number, appointment order, or appointment date was fabricated in this follow-up.

Temporary E2E student, Parent, document, allocation, history, and audit rows were removed. Final student, admission, Parent, room-allocation, audit, quota, and admission-sequence values returned to the initial baseline.

## Files updated

- backend/api/admissions/warden.php
- backend/api/dashboard/university.php
- SRMS/dashboards/warden.html
- SRMS/dashboards/vc.html
- database/migrations/012_warden_admission_rejection.sql


## Takeover verification update — 2026-11-30

### HOD Safari form-reset error

The reported error occurs when code reads `event.currentTarget` after an `await`: the browser clears `currentTarget` when event dispatch ends. The current HOD handler captures the form synchronously, uses that reference for `FormData` and reset, blocks duplicate submissions, and calls reset only after the server response includes valid student, admission, and admission-code fields. The catch path preserves field values and displays the API's error message. CSRF and multipart upload remain routed through the shared API client.

No further application-code change was needed. A source guard test was added and passed. A Safari live registration was not attempted because the database already contains a recent provisional admission and there is no isolated database available; current counts suggest the earlier POST may already have committed.

### Parent setup flow

Setup delivery is through the authenticated HOD admission result, which displays the Parent Login ID and one-time link. The app does not send email. Source inspection and the new Parent setup source test confirmed a random 256-bit token, SHA-256-only storage, a 48-hour expiry, one-use consumption, password hashing, inactive account creation, and activation only after Warden document and allocation checks. The Parent dashboard is scoped to linked eligible students.

The live database currently has one inactive Parent linked to the provisional admission and one unused, unexpired setup token. The token was not consumed and no password was set. Parent password creation/login remains NOT TESTED against a disposable database.

### Warden rejection and VC oversight

The current Warden API/dashboard source includes the rejection path and transactional quota/history/audit handling described above. The VC source returns admission/hostel and gate data, and action metadata without raw old/new audit JSON. Migrations 011 and 012 are already recorded and their schema changes are present. Neither feature was rewritten or reapplied during this retest.

### Changes made during this retest

Only two CLI source guard tests and the requested audit/guide updates were added. No production PHP/JavaScript source, live records, password, migration, or database setting was changed.
