# SRMS REMAINING WORK PRIORITY REPORT
## Dibrugarh University — Student Residential Management System
### Submission Deadline: 25 November 2026 | Generated: 2026-11-23

---

## Priority Legend

| Priority | Meaning |
|---|---|
| **P0** | CRITICAL — System will not demonstrate correctly without this |
| **P1** | IMPORTANT — Major feature gap visible during demo |
| **P2** | SHOULD COMPLETE — Improves completeness if time permits |
| **P3** | FUTURE ENHANCEMENT — Not needed for submission |

---

## P0 — CRITICAL FOR SUBMISSION

### TASK-01 · Fix `hostels/index.php` — Wrong Column Names (503 Error)

| Field | Detail |
|---|---|
| **Task ID** | TASK-01 |
| **Priority** | P0 |
| **Effort** | 10 minutes |
| **Risk** | LOW — isolated column name fix |
| **Status** | BROKEN |

**Problem:**  
`/api/hostels/index.php` returns 503 because the SQL query uses:
- `wa.warden_user_id` → actual column is `wa.staff_id`
- `wa.assignment_status` → actual column is `wa.status`
- `sp.user_id` in JOIN → correct, but JOIN must be `staff_profiles sp ON sp.staff_id = wa.staff_id`

**File:** `/Users/bibeksarkar/Desktop/SRMS/backend/api/hostels/index.php`

**Fix Required:**
```php
// Replace in SQL query:
LEFT JOIN warden_assignments wa
    ON wa.hostel_id = h.hostel_id AND wa.assignment_status = 'ACTIVE'
LEFT JOIN staff_profiles sp
    ON sp.user_id = wa.warden_user_id

// With:
LEFT JOIN warden_assignments wa
    ON wa.hostel_id = h.hostel_id AND wa.status = 'ACTIVE'
LEFT JOIN staff_profiles sp
    ON sp.staff_id = wa.staff_id
```

**Acceptance Criteria:**  
`curl http://127.0.0.1:8000/api/hostels/index.php` returns 18 hostels with correct names.

**Verification:**
```bash
curl -s -b /tmp/cookies.txt -H "X-CSRF-Token: $CSRF" \
  http://127.0.0.1:8000/api/hostels/index.php | python3 -c \
  "import sys,json; d=json.load(sys.stdin); print(d['total'], 'hostels')"
# Expected: 18 hostels
```

---

### TASK-02 · Create Missing `pages/students.html` Page

| Field | Detail |
|---|---|
| **Task ID** | TASK-02 |
| **Priority** | P0 |
| **Effort** | 20 minutes |
| **Risk** | LOW |
| **Status** | FILE MISSING |

**Problem:**  
`shell.js` navigation item `st` links to `pages/students.html`. This file does not exist. Any role with the Students Directory nav item in their sidebar will get a 404 when clicking it.

Affected roles: SYSTEM_ADMIN, CHIEF_WARDEN, REGISTRAR, VC (all have `st` in their nav items via shell.js).

**File to create:** `/Users/bibeksarkar/Desktop/SRMS/SRMS/pages/students.html`

**Minimum Content Required:**
- Load `students/index.php` API
- Display table with student name, roll no, registration no, department, programme
- Show total count
- Link back to dashboard

**Acceptance Criteria:**  
Navigating to `http://127.0.0.1:8000/SRMS/pages/students.html` shows 3 student records from the database.

---

### TASK-03 · Fix `hostels/rooms.php` — Remove Hardcoded Data

| Field | Detail |
|---|---|
| **Task ID** | TASK-03 |
| **Priority** | P0 |
| **Effort** | 25 minutes |
| **Risk** | LOW |
| **Status** | HARDCODED (fictional data) |

**Problem:**  
`/api/hostels/rooms.php` returns a static PHP array of 10 fictional rooms with fake hostel names. The DB has 5 real rooms seeded. The allocations page falls back to hardcoded room data.

**File:** `/Users/bibeksarkar/Desktop/SRMS/backend/api/hostels/rooms.php`

**Fix Required:**
```sql
SELECT r.room_id, r.room_number, r.room_type, r.capacity,
       f.floor_name, b.block_name, b.block_id,
       h.hostel_id, h.hostel_name, h.hostel_code,
       (SELECT COUNT(*) FROM room_allocations ra
        WHERE ra.room_id = r.room_id AND ra.allocation_status = 'ACTIVE') AS occupied_count,
       (r.capacity - (SELECT COUNT(*) FROM room_allocations ra
        WHERE ra.room_id = r.room_id AND ra.allocation_status = 'ACTIVE')) AS available_capacity,
       r.status
FROM rooms r
JOIN floors f ON f.floor_id = r.floor_id
JOIN blocks b ON b.block_id = f.block_id
JOIN hostels h ON h.hostel_id = b.hostel_id
WHERE h.status = 'ACTIVE'
ORDER BY h.hostel_id, b.block_name, f.floor_name, r.room_number
```

Must require authentication (not `Allow-Origin: *` without session).

**Acceptance Criteria:**  
Returns 5 rooms from DB; no hardcoded array in the file.

---

### TASK-04 · Fix `hostels/occupancy.php` — Remove Hardcoded Data

| Field | Detail |
|---|---|
| **Task ID** | TASK-04 |
| **Priority** | P0 |
| **Effort** | 20 minutes |
| **Risk** | LOW |
| **Status** | HARDCODED (fictional 8 hostels) |

**File:** `/Users/bibeksarkar/Desktop/SRMS/backend/api/hostels/occupancy.php`

**Fix Required:** Replace PHP array with:
```sql
SELECT h.hostel_id, h.hostel_code, h.hostel_name, h.hostel_type,
       h.total_capacity,
       COUNT(CASE WHEN ra.allocation_status = 'ACTIVE' THEN 1 END) AS current_occupancy,
       (h.total_capacity - COUNT(CASE WHEN ra.allocation_status = 'ACTIVE' THEN 1 END)) AS available
FROM hostels h
LEFT JOIN room_allocations ra ON ra.hostel_id = h.hostel_id
WHERE h.status = 'ACTIVE'
GROUP BY h.hostel_id
ORDER BY h.hostel_id
```

**Acceptance Criteria:**  
Returns 18 hostels; occupancy figures match room_allocations table.

---

## P1 — IMPORTANT FOR DEMONSTRATION

### TASK-05 · Add Seed Data for Demo — More Rooms and Allocations

| Field | Detail |
|---|---|
| **Task ID** | TASK-05 |
| **Priority** | P1 |
| **Effort** | 15 minutes |
| **Risk** | LOW — INSERT only, no structural change |

**Problem:**  
Only 5 rooms and 3 allocations exist. The allocations page and hostel dashboards will show very sparse data. For a convincing demo, more rooms are needed.

**Action Required:**  
Add 15–20 rooms across 3–4 hostels (H001, H002, H003, MAHCN) to the `rooms` table, referencing existing blocks/floors. Add 8–10 more allocations for staging-imported student profiles or demo students.

**Do NOT violate the trigger** — `trg_before_room_allocation` prevents over-booking and duplicate active allocations.

---

### TASK-06 · Seed Warden Assignments for More Hostels

| Field | Detail |
|---|---|
| **Task ID** | TASK-06 |
| **Priority** | P1 |
| **Effort** | 10 minutes |
| **Risk** | LOW |

**Problem:**  
Only Hostel 1 has warden assignments (2 rows). After TASK-01 is fixed, the hostels list will show "Not Assigned" for 17 of 18 hostels.

**Action Required:**  
Add at least 3–5 more warden assignment rows using existing staff_profiles. Alternatively, seed 3–4 more staff profile records first.

---

### TASK-07 · Add More Demo Data for Richer Dashboard Display

| Field | Detail |
|---|---|
| **Task ID** | TASK-07 |
| **Priority** | P1 |
| **Effort** | 15 minutes |
| **Risk** | LOW |

**Tables to seed:**
- `leave_requests` → add 2 more (1 APPROVED, 1 REJECTED)
- `complaints` → add 2 more (1 RESOLVED, 1 IN_PROGRESS)
- `gate_entry_exit` → add 5 entries for today's date
- `notices` → add 1 more with today's date

---

### TASK-08 · Fix `users.html` — Add Basic User Creation Form (Proposed Feature)

| Field | Detail |
|---|---|
| **Task ID** | TASK-08 |
| **Priority** | P1 |
| **Effort** | 90–120 minutes |
| **Risk** | MEDIUM — requires new PHP POST endpoint |
| **Dependencies** | Requires new `/api/admin/users.php` POST handler |

**Problem:**  
Users page is read-only. The proposed System Administrator feature is to create users and assign roles from the frontend.

**Minimum Implementation:**
1. Add POST handler to `/api/admin/users.php` for user creation
2. Add a simple form in `users.html` with: email, name, portal/role selector, generated password
3. Apply `requireAnySrmsRole(['SYSTEM_ADMIN'])` to POST handler
4. Hash password with `password_hash($pw, PASSWORD_BCRYPT, ['cost'=>12])`

**Acceptance Criteria:**  
Admin can create a new user account from the browser. New user appears in the user list. New user can log in with the provided password.

---

### TASK-09 · Verify VC and Registrar Dashboard APIs

| Field | Detail |
|---|---|
| **Task ID** | TASK-09 |
| **Priority** | P1 |
| **Effort** | 20 minutes |
| **Risk** | LOW |

**Problem:**  
`vc.html` and `registrar.html` dashboards exist but their API calls have not been verified to actually return data for VC/Registrar roles. The `/api/dashboard/university.php` correctly restricts to these roles — but we have not logged in as VC and confirmed data loads.

**Action Required:**  
Log in as VC (`vc@dibru.ac.in`), navigate to VC dashboard, confirm data loads without errors.  
Log in as Registrar, same check.

---

### TASK-10 · Create a Minimal `pages/students.html` Student Directory

| Field | Detail |
|---|---|
| **Task ID** | TASK-10 |
| **Priority** | P1 — same as TASK-02 |
| **Effort** | 20 minutes |
| **Risk** | LOW |

> This is the same as TASK-02 — listed separately for tracking.

---

## P2 — SHOULD COMPLETE IF TIME PERMITS

### TASK-11 · Fix Warden Hostel Isolation in `hostel/complaints.php`

| Field | Detail |
|---|---|
| **Task ID** | TASK-11 |
| **Priority** | P2 |
| **Effort** | 30 minutes |

**Problem:**  
Wardens currently see all complaints system-wide, not just those from their assigned hostel. True isolation requires joining `warden_assignments` to filter by `hostel_id`.

---

### TASK-12 · Add Prefect/Floor Secretary Assignment Seed Data

| Field | Detail |
|---|---|
| **Task ID** | TASK-12 |
| **Priority** | P2 |
| **Effort** | 10 minutes |

**Problem:**  
`prefect_assignments` and `floor_secretary_assignments` tables are empty. Prefect and floor secretary dashboards show no assignment context.

---

### TASK-13 · Connect Prefect and Floor Secretary Dashboards to Live Data

| Field | Detail |
|---|---|
| **Task ID** | TASK-13 |
| **Priority** | P2 |
| **Effort** | 45 minutes |
| **Dependencies** | TASK-12 |

The dashboards exist but show very minimal data. Connect to leave/complaint APIs properly with appropriate role filters.

---

### TASK-14 · Add Guard Assignments and Security Guard Dashboard Data

| Field | Detail |
|---|---|
| **Task ID** | TASK-14 |
| **Priority** | P2 |
| **Effort** | 20 minutes |

Seed `guard_assignments` and ensure the security guard dashboard (`gate-management.html`) shows the guard's assigned gate/hostel.

---

### TASK-15 · Update Documentation with Post-Fix Status

| Field | Detail |
|---|---|
| **Task ID** | TASK-15 |
| **Priority** | P2 |
| **Effort** | 20 minutes |

Update `SRMS_SUBMISSION_PRIORITY_MATRIX.md` and `SRMS_PROJECT_REPORT_CURRENT.md` to reflect the latest fixed state after P0 tasks complete.

---

### TASK-16 · Add Library Entry Form for Library Staff

| Field | Detail |
|---|---|
| **Task ID** | TASK-16 |
| **Priority** | P2 |
| **Effort** | 45 minutes |

Library staff can currently only view logs. Add a form to record a new visit (student roll no + entry/exit timestamp). Requires new POST handler.

---

## P3 — FUTURE ENHANCEMENTS

### TASK-17 · Full User Management System (Create / Edit / Delete / Role Assignment)

**Description:**  
Complete implementation of the proposed System Administrator User Management feature:
- Create user with role assignment
- Edit user details
- Deactivate account
- Assign/remove roles
- Reset password

**Effort:** 3–4 hours  
**Risk:** MEDIUM  
**Dependencies:** New `/api/admin/users.php` POST/PUT/DELETE handlers

---

### TASK-18 · Hostel Application Workflow

**Description:**  
Students submit hostel applications. Chief Warden approves/rejects. Currently `hostel_applications = 0 rows` and no frontend UI exists.  
**Effort:** 4–6 hours

---

### TASK-19 · Academic Results Module

**Description:**  
Add `student_academic_results` data and a results view page.  
**Effort:** 3–4 hours

---

### TASK-20 · Audit Log Integration

**Description:**  
Write login events, role changes, allocation changes to `audit_logs` table. Add an admin view.  
**Effort:** 2–3 hours

---

### TASK-21 · Receipt and Security Deposit Management

**Description:**  
Add receipt generation for fee payments and security deposit tracking.  
**Effort:** 3–4 hours

---

### TASK-22 · HOD Isolation — Department-Scoped Data

**Description:**  
Verify and enforce that HOD sees only their department's students in attendance reports.  
**Effort:** 1–2 hours

---

### TASK-23 · Mobile-Responsive Layout Verification

**Description:**  
Ensure all pages are usable on tablet/mobile. Run visual check on key pages.  
**Effort:** 1 hour

---

## Implementation Order for Submission (Priority Sequence)

```
Day 1 (Today, 23 Nov):
  1. TASK-01  Fix hostels/index.php columns              [10 min]
  2. TASK-02  Create students.html page                  [20 min]
  3. TASK-03  Fix rooms.php (DB-driven)                  [25 min]
  4. TASK-04  Fix occupancy.php (DB-driven)              [20 min]
  5. TASK-05  Seed more rooms + allocations              [15 min]
  6. TASK-06  Seed warden assignments                    [10 min]
  7. TASK-07  Seed richer demo data                      [15 min]
  8. TASK-08  Basic user creation form                   [120 min]
  9. TASK-09  Verify VC/Registrar dashboards             [20 min]
  ─────────────────────────────────────────────────────
  Total Day 1: ~4.5 hours

Day 2 (24 Nov):
  10. TASK-11  Warden hostel isolation                   [30 min]
  11. TASK-12  Prefect/floor-sec assignments seed        [10 min]
  12. TASK-13  Connect prefect/floor-sec dashboards      [45 min]
  13. TASK-15  Update docs                               [20 min]
  14. TASK-16  Library entry form                        [45 min]
  15. Full end-to-end demo walkthrough + fixes           [60 min]
  ─────────────────────────────────────────────────────
  Total Day 2: ~3.5 hours
```

---

## Risk Assessment

| Risk | Likelihood | Impact | Mitigation |
|---|---|---|---|
| DB trigger blocks allocation seeding | Medium | Medium | Ensure no duplicate active allocations per student |
| Column name fix breaks other callers | Low | Low | Only `hostels/index.php` uses those column names |
| User creation POST causes security hole | Medium | High | Always use `requireAnySrmsRole(['SYSTEM_ADMIN'])` guard |
| Running out of time | High | High | Prioritise P0 strictly; leave P2/P3 |
| PHP server crash before demo | Low | High | Keep server running as daemon; have restart command ready |
