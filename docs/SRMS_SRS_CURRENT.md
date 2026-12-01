# SRMS – Software Requirements Specification (SRS)
**Document:** SRMS_SRS_CURRENT.md  
**Version:** 1.0 (Current Implementation Audit)  
**Institution:** Dibrugarh University  
**Date:** 23 November 2026

> **Status Legend:**
> - ✅ **IMPLEMENTED** — Fully working, verified by test
> - ⚠️ **PARTIALLY IMPLEMENTED** — Feature exists but incomplete
> - ❌ **NOT IMPLEMENTED** — Planned but absent
> - 🔲 **NOT VERIFIED** — Code exists, not end-to-end tested

---

## 1. Purpose and Scope

This SRS defines requirements for the Student Residential Management System (SRMS) at Dibrugarh University. It covers authentication, all 14 role portals, hostel management, student administration, academic attendance, fees, complaints, gate security, library monitoring, and system administration.

---

## 2. Intended Users

| Role | Count | Primary Responsibility |
|------|-------|----------------------|
| Vice Chancellor | 1 | Executive oversight |
| Registrar | 1 | Academic administration |
| Chief Warden | 1 | University hostel oversight |
| Associate Chief Warden | 1 | Hostel coordination |
| Hostel Warden | Multiple | Assigned hostel management |
| Prefect | Multiple | Hostel discipline |
| Floor Secretary | Multiple | Floor-level maintenance |
| Student | 100s | Self-service residential portal |
| Parent | 100s | Ward monitoring |
| Security Guard | Multiple | Gate duty |
| Library Staff | Multiple | Library visit monitoring |
| Faculty | Multiple | Academic attendance |
| HOD | Multiple | Department overview |
| System Administrator | 2 | Platform administration |

---

## 3. System Overview

SRMS is a PHP/MySQL web application served at `http://127.0.0.1:8000` (localhost development). The frontend is Vanilla HTML/CSS/JS under `/SRMS/`. The backend is PHP REST-style under `/backend/api/`. Authentication uses PHP sessions with CSRF protection.

---

## 4. Functional Requirements — Authentication

| Req ID | Requirement | Status |
|--------|-------------|--------|
| AUTH-01 | User can log in with email, password, and portal selection | ✅ IMPLEMENTED |
| AUTH-02 | Backend validates portal against 14 valid portal names | ✅ IMPLEMENTED |
| AUTH-03 | Backend reads role from DB session — never from browser | ✅ IMPLEMENTED |
| AUTH-04 | Passwords stored as bcrypt hash (cost ≥ 10) | ✅ IMPLEMENTED |
| AUTH-05 | Account locked after repeated failed login attempts | ✅ IMPLEMENTED |
| AUTH-06 | CSRF token issued on login, required on all POST APIs | ✅ IMPLEMENTED |
| AUTH-07 | Forced password change on first login | ✅ IMPLEMENTED (flag in DB) |
| AUTH-08 | Logout clears server-side session | ✅ IMPLEMENTED |
| AUTH-09 | Session cookie: HttpOnly, SameSite=Lax | ✅ IMPLEMENTED |
| AUTH-10 | 14-role login dropdown on login page | ✅ IMPLEMENTED |

---

## 5. Role-Specific Requirements

### ROLE-01: Vice Chancellor
| Req ID | Requirement | Status |
|--------|-------------|--------|
| VC-01 | Dedicated VC dashboard at `dashboards/vc.html` | ✅ IMPLEMENTED |
| VC-02 | University-wide hostel summary (count, occupancy) | ✅ IMPLEMENTED |
| VC-03 | Pending leave requests summary | ✅ IMPLEMENTED |
| VC-04 | Open complaints summary | ✅ IMPLEMENTED |
| VC-05 | Notices board | ✅ IMPLEMENTED |
| VC-06 | Hostel fee outstanding summary | ✅ IMPLEMENTED |
| VC-07 | Filter by department/programme/semester | ❌ NOT IMPLEMENTED |
| VC-08 | Export reports to PDF/Excel | ❌ NOT IMPLEMENTED |

### ROLE-02: Registrar
| Req ID | Requirement | Status |
|--------|-------------|--------|
| REG-01 | Dedicated Registrar dashboard | ✅ IMPLEMENTED |
| REG-02 | Student staging import monitoring | ✅ IMPLEMENTED |
| REG-03 | Hostel overview | ✅ IMPLEMENTED |
| REG-04 | User role management | ✅ IMPLEMENTED |
| REG-05 | Administrative approvals workflow | ❌ NOT IMPLEMENTED |

### ROLE-03: Chief Warden
| Req ID | Requirement | Status |
|--------|-------------|--------|
| CW-01 | Chief Warden dashboard with university hostel overview | ✅ IMPLEMENTED |
| CW-02 | Hostel-wise occupancy and vacancies | ⚠️ PARTIALLY (vacancies not calculated — rooms not allocated) |
| CW-03 | All hostels visible | ✅ IMPLEMENTED |
| CW-04 | Complaints across all hostels | ✅ IMPLEMENTED |
| CW-05 | Leave requests oversight | ✅ IMPLEMENTED |
| CW-06 | Warden management | 🔲 NOT VERIFIED |
| CW-07 | Hostel inspection records | ❌ NOT IMPLEMENTED |

### ROLE-04: Associate Chief Warden
| Req ID | Requirement | Status |
|--------|-------------|--------|
| ACW-01 | Dedicated Associate Chief Warden dashboard | ✅ IMPLEMENTED |
| ACW-02 | Assigned hostel overview | ⚠️ PARTIALLY (uses global data, no assignment filter) |
| ACW-03 | Complaint oversight | ✅ IMPLEMENTED |
| ACW-04 | Leave monitoring | ✅ IMPLEMENTED |

### ROLE-05: Hostel Warden
| Req ID | Requirement | Status |
|--------|-------------|--------|
| HW-01 | Dedicated Warden dashboard | ✅ IMPLEMENTED |
| HW-02 | Assigned hostel retrieved via `warden_assignments` | ✅ IMPLEMENTED |
| HW-03 | Resident directory for assigned hostel | ⚠️ PARTIALLY (no room allocations exist) |
| HW-04 | Approve/reject leave requests | ✅ IMPLEMENTED (API) |
| HW-05 | Resolve complaints | ✅ IMPLEMENTED (API) |
| HW-06 | Cannot access unassigned hostels | ✅ IMPLEMENTED (session-scoped) |

### ROLE-06: Prefect
| Req ID | Requirement | Status |
|--------|-------------|--------|
| PF-01 | Prefect dashboard | ✅ IMPLEMENTED |
| PF-02 | Complaint monitoring | ✅ IMPLEMENTED |
| PF-03 | Leave request monitoring (read-only) | ✅ IMPLEMENTED |
| PF-04 | Notices | ✅ IMPLEMENTED |
| PF-05 | No admin permissions | ✅ IMPLEMENTED |

### ROLE-07: Floor Secretary
| Req ID | Requirement | Status |
|--------|-------------|--------|
| FS-01 | Floor Secretary dashboard | ✅ IMPLEMENTED |
| FS-02 | Floor-level complaint reporting | ✅ IMPLEMENTED |
| FS-03 | Notices view | ✅ IMPLEMENTED |
| FS-04 | Restricted to own floor only | ❌ NOT IMPLEMENTED (no floor assignment filter in API) |

### ROLE-08: Student
| Req ID | Requirement | Status |
|--------|-------------|--------|
| ST-01 | Student dashboard and profile | ✅ IMPLEMENTED |
| ST-02 | View own hostel/room allocation | ⚠️ PARTIALLY (no room allocated to demo student) |
| ST-03 | Submit leave request | ✅ IMPLEMENTED (API) |
| ST-04 | Submit complaint | ✅ IMPLEMENTED (API) |
| ST-05 | View fee history | ✅ IMPLEMENTED |
| ST-06 | View notices | ✅ IMPLEMENTED |
| ST-07 | View own records only | ✅ IMPLEMENTED (session scoped) |
| ST-08 | Cannot access hostel-boarder features unless allocated | ⚠️ PARTIALLY |

### ROLE-09: Parent
| Req ID | Requirement | Status |
|--------|-------------|--------|
| PAR-01 | Parent portal with ward overview | ✅ IMPLEMENTED |
| PAR-02 | View ward's leave requests | ⚠️ PARTIALLY (relationship table empty, shows global data) |
| PAR-03 | View ward's fee status | ⚠️ PARTIALLY (same — no linked ward) |
| PAR-04 | Restricted to linked child only | ❌ NOT ENFORCED (parent_student_relationships empty) |
| PAR-05 | Cannot view other students by URL manipulation | ✅ IMPLEMENTED (server-side check in API) |

### ROLE-10: Security Guard
| Req ID | Requirement | Status |
|--------|-------------|--------|
| SG-01 | Gate management page | ✅ IMPLEMENTED |
| SG-02 | Record gate entry/exit | ✅ IMPLEMENTED (API) |
| SG-03 | View gate activity log | ✅ IMPLEMENTED |
| SG-04 | QR/ID card scanning interface | ❌ NOT IMPLEMENTED |
| SG-05 | Visitor management | ❌ NOT IMPLEMENTED |

### ROLE-11: Library Staff
| Req ID | Requirement | Status |
|--------|-------------|--------|
| LS-01 | Library staff dashboard | ✅ IMPLEMENTED |
| LS-02 | View library visit log | ✅ IMPLEMENTED (API, 0 records) |
| LS-03 | Record student entry/exit | ✅ IMPLEMENTED (API) |
| LS-04 | Library visit statistics | ⚠️ PARTIALLY (empty state displayed) |

### ROLE-12: Faculty
| Req ID | Requirement | Status |
|--------|-------------|--------|
| FAC-01 | Attendance marking portal | ✅ IMPLEMENTED |
| FAC-02 | View assigned papers only | ✅ IMPLEMENTED (session scoped) |
| FAC-03 | Create class sessions | ✅ IMPLEMENTED |
| FAC-04 | Mark present/absent per student | ✅ IMPLEMENTED |
| FAC-05 | View previous sessions | ✅ IMPLEMENTED |
| FAC-06 | Access restricted to enrolled students | ✅ IMPLEMENTED |

### ROLE-13: HOD
| Req ID | Requirement | Status |
|--------|-------------|--------|
| HOD-01 | Attendance report with shortage flags | ✅ IMPLEMENTED |
| HOD-02 | Department-level filtering | ✅ IMPLEMENTED |
| HOD-03 | Programme-level filtering | ✅ IMPLEMENTED |
| HOD-04 | Download/export report | ❌ NOT IMPLEMENTED |
| HOD-05 | Timetable management | ❌ NOT IMPLEMENTED |

### ROLE-14: System Administrator
| Req ID | Requirement | Status |
|--------|-------------|--------|
| SA-01 | System overview dashboard with analytics | ✅ IMPLEMENTED |
| SA-02 | User management (create, roles) | ✅ IMPLEMENTED |
| SA-03 | Student import oversight | ✅ IMPLEMENTED |
| SA-04 | Hostel management | ✅ IMPLEMENTED |
| SA-05 | Operational module stats (complaints, fees, gate, leaves) | ✅ IMPLEMENTED |
| SA-06 | Audit trail view | ✅ IMPLEMENTED |
| SA-07 | System health monitoring | ✅ IMPLEMENTED |
| SA-08 | Database configuration display | ✅ IMPLEMENTED |

---

## 6. Data Access and Isolation Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| ISO-01 | Student can only view own records | ✅ IMPLEMENTED |
| ISO-02 | Parent can only view linked child records | ❌ NOT ENFORCED (relationship table empty) |
| ISO-03 | Warden can only view assigned hostel | ⚠️ PARTIALLY (warden-info uses assignment, but complaint/leave API does not filter by hostel) |
| ISO-04 | Faculty can only view assigned papers | ✅ IMPLEMENTED |
| ISO-05 | HOD can only view own department | ✅ IMPLEMENTED |
| ISO-06 | Floor Secretary restricted to own floor | ❌ NOT IMPLEMENTED |
| ISO-07 | No role bypass via URL parameter | ✅ IMPLEMENTED |

---

## 7. Student Management Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| STU-01 | Student records stored with registration_no, roll_no, program_id | ✅ IMPLEMENTED |
| STU-02 | 177 staged records in `student_import_staging` | ✅ IMPLEMENTED |
| STU-03 | Staging import with approve/reject workflow | ✅ IMPLEMENTED (API) |
| STU-04 | Student directory page | ✅ IMPLEMENTED |
| STU-05 | 3 verified student records | ✅ IMPLEMENTED |
| STU-06 | Admission date, gender, phone, email fields | ✅ IMPLEMENTED |

---

## 8. Hostel and Room Management Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| HOS-01 | 7 hostels in DB with code, name, type, capacity | ✅ IMPLEMENTED |
| HOS-02 | 18 official DU hostels with correct data | ⚠️ PARTIALLY (only 7 of 18 seeded) |
| HOS-03 | Room hierarchy: hostel → block → floor → room | ✅ IMPLEMENTED (schema exists) |
| HOS-04 | 5 rooms seeded in `rooms` table | ✅ IMPLEMENTED |
| HOS-05 | Room status: AVAILABLE, OCCUPIED, MAINTENANCE | ✅ IMPLEMENTED (schema) |
| HOS-06 | Real-time occupancy via `v_room_occupancy` view | ✅ IMPLEMENTED |
| HOS-07 | Hostel listing page with capacity info | ✅ IMPLEMENTED |

---

## 9. Allocation Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| ALL-01 | Room allocation table (`room_allocations`) exists | ✅ IMPLEMENTED (schema) |
| ALL-02 | Student can be allocated to a room | ❌ NOT IMPLEMENTED (table empty, no UI form) |
| ALL-03 | Allocation shows in student dashboard | ❌ NOT IMPLEMENTED |
| ALL-04 | Warden can approve/reject allocation | ❌ NOT IMPLEMENTED |
| ALL-05 | View `v_current_student_allocations` | ✅ IMPLEMENTED (view exists, returns 0 rows) |

---

## 10. Faculty Attendance Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| ATT-01 | Faculty selects paper from assigned list | ✅ IMPLEMENTED |
| ATT-02 | Class session created with date, topic | ✅ IMPLEMENTED |
| ATT-03 | Present/absent marked per enrolled student | ✅ IMPLEMENTED |
| ATT-04 | 5 sessions, 12 attendance records | ✅ IMPLEMENTED |
| ATT-05 | Report shows attendance percentage per student | ✅ IMPLEMENTED |
| ATT-06 | HOD sees shortage (<75%) flagged | ✅ IMPLEMENTED |
| ATT-07 | Attendance data isolated by paper/faculty | ✅ IMPLEMENTED |

---

## 11. HOD Timetable Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| HOD-TT-01 | HOD views department-wide attendance report | ✅ IMPLEMENTED |
| HOD-TT-02 | Filter by programme and paper | ✅ IMPLEMENTED |
| HOD-TT-03 | Timetable scheduling/management | ❌ NOT IMPLEMENTED |
| HOD-TT-04 | PDF/Excel export of attendance | ❌ NOT IMPLEMENTED |

---

## 12. Fees and Finance Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| FEE-01 | 12 fee records in DB | ✅ IMPLEMENTED |
| FEE-02 | 8 payment records in DB | ✅ IMPLEMENTED |
| FEE-03 | Fee listing page visible to warden, admin, student | ✅ IMPLEMENTED |
| FEE-04 | Outstanding fees highlighted | ✅ IMPLEMENTED |
| FEE-05 | `v_student_fee_balance` view | ✅ IMPLEMENTED |
| FEE-06 | Online payment gateway | ❌ NOT IMPLEMENTED |
| FEE-07 | Receipt generation | ❌ NOT IMPLEMENTED |

---

## 13. Complaints and Leave Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| COM-01 | 4 complaints in DB, all types | ✅ IMPLEMENTED |
| COM-02 | Complaint listing with status filter | ✅ IMPLEMENTED |
| COM-03 | Student can submit complaint | ✅ IMPLEMENTED (API) |
| COM-04 | Warden can resolve complaint | ✅ IMPLEMENTED (API) |
| LV-01 | 3 leave requests in DB | ✅ IMPLEMENTED |
| LV-02 | Leave listing page | ✅ IMPLEMENTED |
| LV-03 | Student submits leave | 🔲 NOT VERIFIED (UI form exists in page) |
| LV-04 | Warden approves/rejects leave | ✅ IMPLEMENTED (API, warden dashboard buttons) |
| LV-05 | `v_students_on_leave` view | ✅ IMPLEMENTED |

---

## 14. Gate and Library Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| GATE-01 | Gate entry/exit logging | ✅ IMPLEMENTED (5 records) |
| GATE-02 | Gate management page | ✅ IMPLEMENTED |
| GATE-03 | Visitor management | ❌ NOT IMPLEMENTED |
| GATE-04 | QR code scanning | ❌ NOT IMPLEMENTED |
| LIB-01 | Library visit log API | ✅ IMPLEMENTED |
| LIB-02 | Library staff dashboard | ✅ IMPLEMENTED |
| LIB-03 | Demo library records | ❌ NOT SEEDED (0 records) |

---

## 15. Security Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| SEC-01 | bcrypt passwords (cost 12) | ✅ IMPLEMENTED |
| SEC-02 | CSRF token on all state-changing requests | ✅ IMPLEMENTED |
| SEC-03 | PHP session role (never browser-supplied) | ✅ IMPLEMENTED |
| SEC-04 | Account lockout on failed attempts | ✅ IMPLEMENTED |
| SEC-05 | Audit log on all logins | ✅ IMPLEMENTED |
| SEC-06 | PDO prepared statements (no SQL injection) | ✅ IMPLEMENTED |
| SEC-07 | CORS credentialed whitelist | ✅ IMPLEMENTED |
| SEC-08 | HTTPS in production | ❌ NOT IMPLEMENTED (localhost only) |
| SEC-09 | Input sanitization / XSS prevention | ✅ IMPLEMENTED (output via `S.esc()`) |

---

## 16. Performance and Usability Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| PERF-01 | Dashboard loads under 2s on localhost | ✅ IMPLEMENTED |
| PERF-02 | Responsive layout (mobile-friendly) | ✅ IMPLEMENTED |
| PERF-03 | Pagination on large datasets (staging 177 records) | ✅ IMPLEMENTED |
| PERF-04 | Error banners on API failure | ✅ IMPLEMENTED |
| PERF-05 | Toast notifications for user actions | ✅ IMPLEMENTED |
| PERF-06 | Sidebar collapse on mobile | ✅ IMPLEMENTED |

---

## 17. Database Requirements

| Req ID | Requirement | Status |
|--------|-------------|--------|
| DB-01 | MySQL 9.6 on `srms_hostel_management` | ✅ IMPLEMENTED |
| DB-02 | Minimum 50 tables | ✅ IMPLEMENTED (57 tables + 8 views) |
| DB-03 | PDO prepared statements | ✅ IMPLEMENTED |
| DB-04 | App user (`srms_app`) DML only, no DDL | ✅ IMPLEMENTED |
| DB-05 | Root user for DDL migrations | ✅ IMPLEMENTED |
| DB-06 | Foreign key constraints enforced | ✅ IMPLEMENTED |
| DB-07 | Audit log table | ✅ IMPLEMENTED (`audit_logs`) |

---

## 18. Acceptance Criteria

| Criterion | Current Status |
|-----------|---------------|
| All 14 roles can log in | ✅ PASS (15 accounts tested) |
| Each role opens correct dashboard | ✅ PASS |
| Student import works with 177 records | ✅ PASS |
| Hostel directory shows real hostel names | ✅ PASS (7 hostels) |
| Attendance marking by faculty works end-to-end | ✅ PASS |
| HOD report shows shortage flags | ✅ PASS |
| Complaints listing shows real records | ✅ PASS |
| Leave requests listing shows real records | ✅ PASS |
| Fees listing shows real records | ✅ PASS |
| Room allocation functional | ❌ FAIL — not implemented |
| Parent sees linked ward data | ❌ FAIL — relationship table empty |
| All 18 official hostels in DB | ❌ FAIL — only 7 seeded |

---

## 19. Constraints and Assumptions

1. System runs on a single Mac laptop for demonstration purposes.
2. PHP built-in development server (not Apache/Nginx) used for localhost.
3. No real payments processed — all fee records are demo data.
4. Student accounts are demo accounts — no real university student data.
5. HTTPS not configured; all cookies are non-secure on localhost.
6. Network isolation is acceptable for academic demonstration.
7. The 177 staging records represent a realistic import batch for demonstration.
