# SRMS CURRENT PROJECT AUDIT REPORT
## Dibrugarh University — Student Residential Management System

---

| Field | Value |
|---|---|
| **Audit Date** | 2026-11-23 (Sunday) |
| **Audit Time** | 07:45–08:00 IST |
| **Submission Deadline** | 2026-11-25 (Tuesday) |
| **Time Remaining** | ≈ 44 hours |
| **Auditor** | Antigravity AI (automated inspection + API smoke tests) |
| **Project Root** | `/Users/bibeksarkar/Desktop/SRMS` |

---

## 1. Project Directory Structure

```
/Users/bibeksarkar/Desktop/SRMS/
├── SRMS/                          ← ACTIVE FRONTEND (Vanilla HTML/CSS/JS)
│   ├── index.html                 ← Landing / redirect page
│   ├── login.html                 ← Login portal
│   ├── change-password.html       ← Forced password-change page
│   ├── dashboards/                ← 12 role dashboards
│   │   ├── system-admin.html
│   │   ├── chief-warden.html
│   │   ├── warden.html
│   │   ├── associate-warden.html
│   │   ├── vc.html
│   │   ├── registrar.html
│   │   ├── prefect.html
│   │   ├── floor-secretary.html
│   │   ├── student.html
│   │   ├── parent.html
│   │   ├── library-staff.html
│   │   └── portal.html
│   ├── pages/                     ← 11 operational module pages
│   │   ├── allocations.html
│   │   ├── attendance.html
│   │   ├── attendance-report.html
│   │   ├── complaints.html
│   │   ├── fees.html
│   │   ├── gate-management.html
│   │   ├── hostels.html
│   │   ├── leave-requests.html
│   │   ├── notices.html
│   │   ├── student-import.html
│   │   └── users.html
│   └── assets/
│       ├── js/  (config.js, api.js, auth.js, shell.js, interactions.js, demo-data.js)
│       └── css/ (style.css — 999 lines)
│
├── backend/
│   ├── api/                       ← 44 PHP API endpoint files
│   │   ├── auth/      (login, session, logout, change-password)
│   │   ├── admin/     (overview, users)
│   │   ├── academic/  (index)
│   │   ├── applications/ (index)
│   │   ├── attendance/   (6 endpoints)
│   │   ├── complaints/   (index)
│   │   ├── dashboard/    (7 specialized APIs)
│   │   ├── fees/         (index)
│   │   ├── gate/         (index, log)
│   │   ├── hostel/       (complaints, fees, leave-requests, my-allocation, my-ward, warden-info)
│   │   ├── hostels/      (index ❌BROKEN, occupancy ❌HARDCODED, rooms ❌HARDCODED)
│   │   ├── leave/        (index)
│   │   ├── library/      (log)
│   │   ├── notices/      (index, notices)
│   │   └── students/     (index, import-staging)
│   ├── bin/   (bootstrap, provisioning, reset scripts)
│   ├── config/database.php
│   ├── middleware/session.php
│   └── logs/  (empty — no log files present)
│
├── database/
│   ├── migrations/  (001_authentication_security.sql, 002_academic_attendance.sql, 003_seed_demo_data.sql)
│   ├── backups/     (12 snapshot directories + demo_provisioning_credentials.json)
│   └── diagrams/    (schema dump)
│
├── docs/            ← Existing docs + this audit
├── dibrugarh-university-srms-main/   ← INACTIVE (early React prototype)
├── frontend/                         ← INACTIVE (Vite/React, disconnected)
└── router.php                        ← PHP built-in server router
```

---

## 2. Active Frontend Identification

**Active frontend: `/Users/bibeksarkar/Desktop/SRMS/SRMS/`** — Vanilla HTML/CSS/JS

Evidence:
- `router.php` explicitly routes all non-API requests to `SRMS/`
- `config.js`: `API_BASE_URL = http://127.0.0.1:8000/api`
- PHP server: `php -S 127.0.0.1:8000 -t /SRMS /SRMS/router.php`

**Inactive frontends:**

| Frontend | Reason |
|---|---|
| `frontend/` (React/Vite) | name=`react-example`, not connected to PHP backend |
| `dibrugarh-university-srms-main/` | Early prototype, no backend integration |

---

## 3. Backend Architecture

| Component | File | Status |
|---|---|---|
| PHP Router | `router.php` | ✅ Working |
| DB Config | `backend/config/database.php` | ✅ PDO → `srms_hostel_management` |
| Session Middleware | `backend/middleware/session.php` | ✅ Working — `requireAnySrmsRole()`, CSRF, session |
| Health Endpoint | `backend/api/health.php` | ✅ Returns MySQL 9.6.0 |

---

## 4. Database Status

| Property | Value |
|---|---|
| Database | `srms_hostel_management` |
| Engine | MySQL 9.6.0 |
| Connection | ✅ PDO, `srms_app` user (DML), `root` (DDL) |
| Total Tables | **50** (49 BASE TABLEs + 9 VIEWs) |
| Total Foreign Keys | **~88** constraints |
| Triggers | **2** (room capacity check, student duplicate allocation check) |
| Migrations Applied | **3** |

### 4.1 Key Table Row Counts (Verified 2026-11-23)

| Table | Rows | Status |
|---|---|---|
| `users` | 15 | All roles active |
| `roles` | 14 | All 14 roles defined |
| `students` | 3 | Demo only |
| `student_import_staging` | **177** | Full CSV dataset |
| `hostels` | **18** | All official DU hostels |
| `rooms` | 5 | Very limited |
| `room_allocations` | 3 | Students 1,2,3 |
| `departments` | 29 | Full |
| `programs` | 42 | Full |
| `staff_profiles` | 4 | Warden + faculty |
| `warden_assignments` | 2 | Hostel 1 only |
| `teaching_assignments` | 4 | Demo |
| `class_sessions` | 5 | Demo |
| `class_attendance` | 12 | Demo |
| `hostel_attendance` | 21 | Demo |
| `leave_requests` | 3 | Demo |
| `complaints` | 4 | Demo |
| `fees` | 12 | Demo |
| `notices` | 5 | Demo |
| `gate_entry_exit` | 5 | Demo |
| `library_visit_logs` | 5 | Demo |
| `parents` | 1 | Mr. Rajiv Das |
| `parent_student_relationships` | 1 | Linked to Arjun Das |
| `audit_logs` | **0** | ❌ NOT POPULATED |
| `hostel_applications` | **0** | No applications |
| `guard_assignments` | **0** | No guards assigned |
| `prefect_assignments` | **0** | No prefects assigned |
| `receipts` | **0** | No receipts |
| `security_deposits` | **0** | No deposits |
| `student_academic_results` | **0** | No results |

### 4.2 Official Hostel Directory in DB (All 18)

| Code | Name | Type | Capacity |
|---|---|---|---|
| H001 | Maffijuddin Ahmed Hazarika Chatra Nivas (Block A) | BOYS | 200 |
| H002 | Jyotiprasad Agarwala Chatra Griha | GIRLS | 180 |
| H003 | Bharat Ratna Dr. Bhupen Hazarika Chatra Nivas | BOYS | 160 |
| MAHCN | Maffijuddin Ahmed Hazarika Chatra Nivas | BOYS | 320 |
| MDCN | Maniram Dewan Chatra Nivas | BOYS | 240 |
| MBCN | Miles Bronson Chatra Nivas | BOYS | 200 |
| PNGBCN-A | Padmanath Gohain Baruah Chatra Nivas - A Block | BOYS | 150 |
| PNGBCN-B | Padmanath Gohain Baruah Chatra Nivas - B Block | BOYS | 150 |
| SCBCN | Sarat Chandra Bargohain Chatra Nivas | BOYS | 120 |
| LACN | Lachit Asom Chatra Nivas | BOYS | 100 |
| GPMBCN | Gopinath Phukan Memorial Chatra Nivas | BOYS | 80 |
| MBCG | Maniram Dewan Chatra Griha (Girls) | GIRLS | 200 |
| JCBCG | Jyoti Chitralekha Bordoloi Chatra Griha | GIRLS | 180 |
| SCBCG | Srimanta Chandragupta Chatra Griha | GIRLS | 150 |
| NABCG | Nilmani Asom Chatra Griha | GIRLS | 120 |
| PRBCG | Prafulla Rabi Chatra Griha | GIRLS | 100 |
| RCBCG | Rumi Chandra Chatra Griha | GIRLS | 80 |
| INTLHST | International Students Hostel | MIXED | 60 |

**Total official capacity: 2,840 beds across 18 hostels**

### 4.3 Database Views

| View | Purpose |
|---|---|
| `v_current_student_allocations` | Active room allocations |
| `v_library_study_summary` | Library analytics |
| `v_room_occupancy` | Room occupancy per hostel |
| `v_student_academic_overview` | Academic overview |
| `v_student_fee_balance` | Fee balance |
| `v_student_residential_status` | Residential status |
| `v_students_currently_inside` | Gate — inside |
| `v_students_currently_outside` | Gate — outside |
| `v_students_on_leave` | Students on leave |

---

## 5. Authentication — All 14 Accounts (Verified 2026-11-23)

| # | Portal | Email | Login | Notes |
|---|---|---|---|---|
| 1 | SYSTEM_ADMIN | bibek2385@gmail.com | ✅ PASS | Also has CHIEF_WARDEN role |
| 2 | VICE_CHANCELLOR | vc@dibru.ac.in | ✅ PASS | |
| 3 | REGISTRAR | registrar@dibru.ac.in | ✅ PASS | |
| 4 | CHIEF_WARDEN | chiefwarden@dibru.ac.in | ✅ PASS | |
| 5 | ASSOCIATE_CHIEF_WARDEN | associatewarden@dibru.ac.in | ✅ PASS | Password fixed this session |
| 6 | HOSTEL_WARDEN | warden@dibru.ac.in | ✅ PASS | |
| 7 | PREFECT | prefect@dibru.ac.in | ✅ PASS | Password fixed this session |
| 8 | FLOOR_SECRETARY | floorsecretary@dibru.ac.in | ✅ PASS | Password fixed this session |
| 9 | STUDENT | student.demo@dibru.ac.in | ✅ PASS | |
| 10 | PARENT | parent.demo@dibru.ac.in | ✅ PASS | |
| 11 | SECURITY_GUARD | security@dibru.ac.in | ✅ PASS | |
| 12 | LIBRARY_STAFF | librarystaff@dibru.ac.in | ✅ PASS | Password fixed this session |
| 13 | FACULTY | faculty.demo@dibru.ac.in | ✅ PASS | |
| 14 | HOD | hod.demo@dibru.ac.in | ✅ PASS | |

**Result: 14/14 PASS**

---

## 6. Backend API Inventory

### Authentication APIs — All Working ✅

| Endpoint | Method | Status |
|---|---|---|
| `/api/auth/login.php` | POST | ✅ |
| `/api/auth/session.php` | GET | ✅ |
| `/api/auth/logout.php` | POST | ✅ |
| `/api/auth/change-password.php` | POST | ✅ |

### Admin APIs

| Endpoint | Status | Notes |
|---|---|---|
| `/api/admin/overview.php` | ✅ Working | DB-driven, all stats |
| `/api/admin/users.php` | ✅ Working (READ ONLY) | No create/edit/delete |

### Hostel APIs — 3 BROKEN

| Endpoint | Status | Root Cause |
|---|---|---|
| `/api/hostels/index.php` | ❌ 503 BROKEN | SQL uses `wa.warden_user_id` + `wa.assignment_status` but actual columns are `wa.staff_id` + `wa.status` |
| `/api/hostels/rooms.php` | ❌ HARDCODED | Static PHP array of 10 fictional rooms |
| `/api/hostels/occupancy.php` | ❌ HARDCODED | Static PHP array of 8 fictional hostels |
| `/api/hostel/complaints.php` | ✅ Working | |
| `/api/hostel/fees.php` | ✅ Working | |
| `/api/hostel/leave-requests.php` | ✅ Working | |
| `/api/hostel/warden-info.php` | ✅ Working | |
| `/api/hostel/my-allocation.php` | ✅ Working | NEW — STUDENT role |
| `/api/hostel/my-ward.php` | ✅ Working | NEW — PARENT role |

### Student APIs

| Endpoint | Status | Notes |
|---|---|---|
| `/api/students/index.php` | ✅ Working | 3 students |
| `/api/students/import-staging.php` | ✅ Working | 177 records, pagination |

### Attendance APIs

| Endpoint | Status | Notes |
|---|---|---|
| `/api/attendance/teaching-assignments.php` | ✅ Working | FACULTY role only |
| `/api/attendance/enrolled-students.php` | ✅ Working | |
| `/api/attendance/class-sessions.php` | ✅ Working | |
| `/api/attendance/record.php` | ✅ Working | FACULTY POST |
| `/api/attendance/report.php` | ✅ Working | |
| `/api/attendance/hod-report.php` | ✅ Working | HOD role |
| `/api/attendance/departments.php` | ✅ Working | |

### Operational APIs — All Working ✅

| Endpoint | Status |
|---|---|
| `/api/notices/notices.php` | ✅ |
| `/api/gate/log.php` | ✅ |
| `/api/library/log.php` | ✅ |

### APIs Not Connected to Frontend (but exist)

`/api/academic/index.php`, `/api/applications/index.php`, `/api/complaints/index.php`, `/api/fees/index.php`, `/api/gate/index.php`, `/api/leave/index.php`, `/api/notices/index.php` — these duplicate the phase-6 hostel/ endpoints and are not referenced in `api.js`.

---

## 7. Frontend Page Inventory

### Dashboards

| Dashboard | Role | DB-Connected | Status |
|---|---|---|---|
| `system-admin.html` | SYSTEM_ADMIN | ✅ | ✅ Functional |
| `chief-warden.html` | CHIEF_WARDEN | ✅ | ✅ Functional |
| `warden.html` | HOSTEL_WARDEN | ✅ | ✅ Functional |
| `associate-warden.html` | ASSOCIATE_CHIEF_WARDEN | ✅ Partial | ✅ Functional |
| `vc.html` | VICE_CHANCELLOR | ⚠️ | ⚠️ Limited |
| `registrar.html` | REGISTRAR | ⚠️ | ⚠️ Limited |
| `prefect.html` | PREFECT | ⚠️ | ⚠️ Minimal |
| `floor-secretary.html` | FLOOR_SECRETARY | ⚠️ | ⚠️ Minimal |
| `student.html` | STUDENT | ✅ | ✅ Functional — room allocation shown |
| `parent.html` | PARENT | ✅ | ✅ Functional — ward-scoped |
| `library-staff.html` | LIBRARY_STAFF | ✅ | ✅ Functional |
| (no dedicated dash) | HOD/FACULTY | — | ✅ Redirected to pages |

### Pages

| Page | API | Mock Data? | Status |
|---|---|---|---|
| `student-import.html` | `studentImportStaging` ✅ | No | ✅ **Fully functional** |
| `hostels.html` | `hostels` ❌ (503) | Yes (fallback) | ⚠️ **Broken API — fallback to mock** |
| `allocations.html` | `occupancy`, `rooms` ❌ | Yes | ⚠️ **Mock data** |
| `attendance.html` | Attendance APIs ✅ | No | ✅ Functional (FACULTY) |
| `attendance-report.html` | HOD APIs ✅ | No | ✅ Functional (HOD) |
| `complaints.html` | `complaints` ✅ | No | ✅ Working |
| `fees.html` | `fees` ✅ | No | ✅ Working |
| `gate-management.html` | `gateLog` ✅ | No | ✅ Working |
| `leave-requests.html` | `leaveRequests` ✅ | No | ✅ Working |
| `notices.html` | `notices` ✅ | No | ✅ Working |
| `users.html` | `adminUsers` ✅ | No | ⚠️ Read-only — no CRUD |
| `students.html` | — | — | ❌ **FILE MISSING — 404** |

---

## 8. Role-Wise Completion Matrix

| # | Role | Login | Dashboard | API Auth | Data Isolation | Overall |
|---|---|---|---|---|---|---|
| 1 | SYSTEM_ADMIN | ✅ | ✅ | ✅ | N/A | ✅ **Good** |
| 2 | VICE_CHANCELLOR | ✅ | ✅ | ✅ | NOT VERIFIED | ⚠️ **Partial** |
| 3 | REGISTRAR | ✅ | ✅ | ✅ | NOT VERIFIED | ⚠️ **Partial** |
| 4 | CHIEF_WARDEN | ✅ | ✅ | ✅ | NOT VERIFIED | ✅ **Good** |
| 5 | ASSOCIATE_CHIEF_WARDEN | ✅ | ✅ | ✅ | NOT VERIFIED | ✅ **Good** |
| 6 | HOSTEL_WARDEN | ✅ | ✅ | ✅ | NOT ENFORCED | ⚠️ **Partial** |
| 7 | PREFECT | ✅ | ✅ | ✅ | NOT VERIFIED | ⚠️ **Minimal** |
| 8 | FLOOR_SECRETARY | ✅ | ✅ | ✅ | NOT VERIFIED | ⚠️ **Minimal** |
| 9 | STUDENT | ✅ | ✅ | ✅ | ✅ Scoped | ✅ **Good** |
| 10 | PARENT | ✅ | ✅ | ✅ | ✅ Ward-scoped | ✅ **Good** |
| 11 | SECURITY_GUARD | ✅ | Redirects | ✅ | N/A | ✅ **Good** |
| 12 | LIBRARY_STAFF | ✅ | ✅ | ✅ | N/A | ✅ **Good** |
| 13 | FACULTY | ✅ | Redirects | ✅ | ⚠️ Paper-scoped | ✅ **Good** |
| 14 | HOD | ✅ | Redirects | ✅ | NOT VERIFIED | ✅ **Good** |

---

## 9. Module-Wise Implementation Status

### A. Authentication & User Management

| Feature | Status |
|---|---|
| Login (14 roles) | ✅ IMPLEMENTED AND VERIFIED |
| Session verification | ✅ IMPLEMENTED AND VERIFIED |
| Logout | ✅ IMPLEMENTED |
| Password change | ✅ IMPLEMENTED |
| Self-service password reset | ❌ NOT IMPLEMENTED |
| User directory (read) | ✅ IMPLEMENTED |
| User creation from frontend | ❌ NOT IMPLEMENTED |
| Role assignment from frontend | ❌ NOT IMPLEMENTED |
| Account deactivation from frontend | ❌ NOT IMPLEMENTED |

### B. System Administration

| Feature | Status |
|---|---|
| System Admin dashboard | ✅ IMPLEMENTED |
| Operational stats | ✅ IMPLEMENTED |
| User list view | ✅ IMPLEMENTED |
| User CRUD from frontend | ❌ NOT IMPLEMENTED (Proposed) |
| Role management UI | ❌ NOT IMPLEMENTED (Proposed) |
| Audit logs | ❌ BROKEN — table exists, never written to |

### C. University Structure

| Feature | Status |
|---|---|
| Departments (DB) | ✅ 29 departments |
| Programmes (DB) | ✅ 42 programmes |
| Academic semesters (DB) | ✅ 4 semesters |
| Faculties (DB) | ✅ 10 faculties |
| Frontend management UI | ❌ NOT IMPLEMENTED |

### D. Student Management

| Feature | Status |
|---|---|
| Student directory | ✅ IMPLEMENTED (3 students) |
| Student import staging | ✅ FULLY IMPLEMENTED AND VERIFIED (177 records) |
| Student profile view page | ❌ MISSING — `students.html` does not exist |
| Student account creation | ❌ NOT IMPLEMENTED |
| Student account lifecycle | ❌ NOT IMPLEMENTED |

### E. Hostel Management

| Feature | Status |
|---|---|
| Hostel master data (DB) | ✅ 18 official hostels |
| Hostel list API | ❌ BROKEN (503 — wrong column names) |
| Rooms API | ❌ HARDCODED (fictional data) |
| Occupancy API | ❌ HARDCODED (fictional data) |
| Room allocation form | ⚠️ PARTIAL (UI exists; falls back to mock data) |
| Warden assignments | ⚠️ PARTIAL (only Hostel 1) |
| Hostel applications | ❌ NOT IMPLEMENTED |

### F. Academic Management

| Feature | Status |
|---|---|
| Faculty attendance marking | ✅ IMPLEMENTED AND VERIFIED |
| HOD attendance report + shortage flagging | ✅ IMPLEMENTED AND VERIFIED |
| Teaching assignments (DB) | ✅ 4 assignments |
| Paper enrolments (DB) | ✅ 9 enrolments |
| Timetable management UI | ❌ NOT IMPLEMENTED |
| Academic results | ❌ NOT IMPLEMENTED |

### G. Residential Services

| Feature | Status |
|---|---|
| Leave requests (student) | ✅ IMPLEMENTED |
| Leave approval (warden) | ✅ IMPLEMENTED |
| Complaints filing | ✅ IMPLEMENTED |
| Complaints resolution | ✅ IMPLEMENTED |
| Gate entry/exit log | ✅ IMPLEMENTED |
| Parent portal (ward view) | ✅ IMPLEMENTED |
| Student room allocation view | ✅ IMPLEMENTED |
| Hostel attendance UI | ❌ NOT IMPLEMENTED (data exists in DB) |
| Prefect/floor secretary assignments | ❌ NOT IMPLEMENTED |

### H. Fees & Finance

| Feature | Status |
|---|---|
| Fee records view | ✅ IMPLEMENTED |
| Fee payments (DB) | ✅ 8 payments |
| Receipts | ❌ NOT IMPLEMENTED |
| Security deposits | ❌ NOT IMPLEMENTED |
| Fee collection management UI | ❌ NOT IMPLEMENTED |

### I. Library & Security

| Feature | Status |
|---|---|
| Library visit log (view) | ✅ IMPLEMENTED |
| Gate security log | ✅ IMPLEMENTED |
| Guard assignments | ❌ NOT IMPLEMENTED |
| Library entry form | ❌ NOT IMPLEMENTED |

---

## 10. Security Audit Findings

| Finding | Severity | Status |
|---|---|---|
| SQL injection protection | Low risk | ✅ PDO prepared statements throughout |
| Session-based auth enforcement | Good | ✅ All protected endpoints call `requireAnySrmsRole()` |
| CSRF protection | Good | ✅ `requireSrmsCsrfToken()` on POST endpoints |
| Password hashing | Good | ✅ Bcrypt, cost=12 |
| Backend role enforcement | Good | ✅ PHP middleware; not trusting frontend |
| Student data isolation | Good | ✅ Scoped to own student_id |
| Parent data isolation | Good | ✅ Scoped via parent_student_relationships |
| Warden isolation by hostel | NOT VERIFIED | ⚠️ All complaints shown, not hostel-filtered |
| HOD/Faculty isolation | PARTIAL | ⚠️ Faculty scoped by user_id; HOD not verified |
| Audit logging | BROKEN | ❌ audit_logs always empty |
| CORS on hardcoded APIs | Wide open | ⚠️ `rooms.php`, `occupancy.php` have `Allow-Origin: *` without session guard |

---

## 11. Broken Items Summary

| # | Item | Symptom | Root Cause |
|---|---|---|---|
| 1 | `hostels/index.php` | 503 | Wrong column names: `warden_user_id` → should be `staff_id`; `assignment_status` → should be `status` |
| 2 | `hostels/rooms.php` | Fictional data | No DB query — 10-row PHP array |
| 3 | `hostels/occupancy.php` | Fictional data | No DB query — 8-row PHP array |
| 4 | `pages/students.html` | 404 | File does not exist |
| 5 | Audit logs | Never populated | No trigger/code writes to `audit_logs` |

---

## 12. API Response Consistency Issues

| Issue | Affected Endpoints |
|---|---|
| Dual keys (`data` + domain key) | `hostel/complaints.php`, `hostel/fees.php`, `hostel/leave-requests.php`, `notices/notices.php` |
| Unused duplicate endpoints | `complaints/index.php`, `fees/index.php`, `leave/index.php`, `notices/index.php` |
| `page_size` param (not `limit`) | `students/import-staging.php` |

---

## 13. Overall Submission Readiness

### Completion Count

| Category | Total | Implemented | Partial | Missing |
|---|---|---|---|---|
| Authentication | 8 | 5 | 1 | 2 |
| System Admin | 7 | 3 | 0 | 4 |
| University Structure | 5 | 4 | 0 | 1 |
| Student Management | 5 | 2 | 1 | 2 |
| Hostel Management | 7 | 2 | 2 | 3 |
| Academic Management | 6 | 3 | 0 | 3 |
| Residential Services | 8 | 5 | 1 | 2 |
| Fees & Finance | 5 | 2 | 0 | 3 |
| Library & Security | 4 | 2 | 1 | 1 |
| **TOTAL** | **55** | **28 (51%)** | **6 (11%)** | **21 (38%)** |

> Method: 55 discrete features enumerated in module-wise audit. Implemented = fully functional with DB connection. Partial = UI exists or DB table populated but incomplete. Missing = not started or file absent.

### What is Safe to Demonstrate

✅ Login for all 14 roles  
✅ Student import staging — 177 records with search and pagination  
✅ Faculty attendance marking  
✅ HOD shortage report  
✅ Student portal with room allocation card  
✅ Parent portal with ward-linked data  
✅ Leave requests and complaint management  
✅ Gate management log  
✅ Library visit log  
✅ Fees view  
✅ Notices  
✅ User list (read-only, 15 accounts)  
✅ System admin dashboard with operational stats  
✅ All 18 official hostels in database (even if API is broken)

### What Must NOT Be Demonstrated (or disclosed as incomplete)

❌ Hostels page → will show mock/fallback data (API broken)  
❌ Rooms and allocations → mock data  
❌ Student directory page → 404  
❌ User creation/management → no functionality  
❌ Hostel applications → empty  
❌ Audit trail → non-functional  
❌ Receipts and financial documents  
