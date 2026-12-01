# SRMS Manual Testing Guide

## Current safety state

The live database already contains one provisional, pending admission with an allocated bed, an inactive Parent account, and an unused, unexpired setup token. The latest Safari submit may have created this record. Check it using the authorized HOD admission list and match the intended student before attempting another registration. Do not use this live record for a Warden decision or Parent password test unless it is confirmed to be the intended genuine admission.

Write-flow testing must use a disposable database. The configured application database account did not expose CREATE DATABASE privilege during the latest audit, so the live write workflow remains blocked until an isolated test database is provisioned.

## Check services and start the app

Check MySQL first:

    /usr/local/mysql-9.6.0-macos15-arm64/bin/mysqladmin --host=127.0.0.1 --port=3306 ping

If MySQL is stopped, start the installed service:

    sudo /usr/local/mysql/support-files/mysql.server start

The PHP server was already listening on port 8000 during the latest audit. Check before starting another instance:

    lsof -nP -iTCP:8000 -sTCP:LISTEN

If nothing is listening on port 8000, start the backend and root router from the project directory:

    cd /Users/bibeksarkar/Desktop/SRMS
    php -S 127.0.0.1:8000 router.php

The primary frontend is served by this router from SRMS/. Open it with:

    open http://127.0.0.1:8000/

Do not use the retained React prototype or the separate Vite project as the primary manual-test interface.

## Check backend health

Open the health endpoint in a browser:

    open http://127.0.0.1:8000/api/health.php

Or from Terminal:

    curl -fsS http://127.0.0.1:8000/api/health.php

A healthy response says the backend is connected to MySQL and reports database `srms_hostel_management`.

## Existing account files

Use the local files without copying their contents into screenshots, reports, chats, or browser logs:

- Portal accounts: `/Users/bibeksarkar/Desktop/SRMS/SRMS_LOGIN_CREDENTIALS.txt`
- Local demo provisioning accounts: `/Users/bibeksarkar/Desktop/SRMS/database/private/srms_demo_credentials.txt`
- DEMO Warden handover: `/Users/bibeksarkar/Documents/Codex/2026-11-29/files-pasted-by-the-user-codex/outputs/SRMS_DEMO_WARDEN_CREDENTIALS_2026-11-29.txt`
- Database connection settings: `/Users/bibeksarkar/Desktop/SRMS/backend/.env`

The files are mode 0600. No credentials or default Parent password are included in this guide.

## Sign in to each portal

Open `http://127.0.0.1:8000/login.html` and choose the matching portal. Use the existing local account file; do not reset passwords for testing.

- VC: select Vice Chancellor (VC); review admissions, hostel occupancy, Warden appointments, recent gate activity, and recent workflow changes.
- HOD: select Head of Department (HOD) and the department actually assigned to that account. Confirm the program and hostel options follow that department.
- Warden: select Hostel Warden and the assigned hostel. Dr. Jitu Borah is assigned PNGBCN-A and PNGBCN-C; Dr. Manoj Dutta is assigned PNGBCN-B; Pranjit Baruah is assigned MAHCN. MBCN is unassigned.
- Parent: select Parent and sign in with the Parent Login ID and the password set through the one-time link.

Log out after each role. A role must not be able to widen its scope by changing a query parameter or choosing another portal.

## Run an end-to-end test safely

Run new write-flow checks only after an administrator provides a disposable database with the current schema and a cleanup plan. Do not run registration, rejection, verification, room allocation, or Parent password setup against the live database.

In the disposable database:

1. Sign in as the assigned HOD and confirm only its department/programs and configured quotas are available.
2. Submit one clearly labelled test fixture with a synthetic document. Confirm one student, admission, application, history record, quota reservation, admission sequence, Parent link, and either an actual inventory-backed provisional allocation or an allocation exception.
3. Sign in as the Warden assigned to that exact hostel. Review the uploaded document. Test a return or rejection using a test-only record; rejection requires a reason and must release its reservation and cancel any provisional allocation/exception.
4. For the acceptance fixture, verify every document and confirm there is an actual eligible room/bed before Warden verification. Only the assigned Warden can act.
5. Open the Parent setup link from the HOD success result. Set a unique password of at least 12 characters. Confirm the account cannot sign in before Warden verification and can sign in after the verified admission activates the account.
6. Confirm the Parent dashboard shows only linked eligible student records, including multiple linked children where the fixture supports that case.
7. Refresh the VC dashboard and confirm its admission, hostel, occupancy, gate, and workflow data reflects the database. Confirm VC cannot call Warden write actions.
8. Log out each role and confirm the session no longer grants protected access.
9. Remove only the explicitly disposable test fixture rows and verify quota, sequence, room occupancy, and related records return to their starting values.

Room inventory currently exists only at PNGBCN-C: five room rows and nine recorded beds. MAHCN, PNGBCN-A, PNGBCN-B, and MBCN have no room rows. Do not invent rooms, beds, or capacities. A room-allocation demonstration for those hostels is blocked until authoritative inventory exists.

## Check the final database state

From the project root, run this aggregate-only check. It prints no student names, email addresses, passwords, or setup tokens:

    cd /Users/bibeksarkar/Desktop/SRMS
    php -r 'require "backend/config/database.php"; $pdo = getDatabaseConnection(); foreach (["students", "student_admissions", "hostel_applications", "admission_documents", "student_admission_history", "parents", "parent_student_relationships", "parent_account_setup_tokens", "room_allocations", "audit_logs", "gate_entry_exit"] as $table) { $count = $pdo->query("SELECT COUNT(*) FROM `" . $table . "`")->fetchColumn(); printf("%s=%d\n", $table, $count); } foreach ($pdo->query("SELECT admission_status, verification_status, allocation_status, COUNT(*) AS records FROM student_admissions GROUP BY 1,2,3") as $row) { printf("%s/%s/%s=%d\n", $row["admission_status"], $row["verification_status"], $row["allocation_status"], $row["records"]); }'

Before any database write, make a fresh backup and use a disposable database for fixtures. Never restore an older backup over current live data as test cleanup.
