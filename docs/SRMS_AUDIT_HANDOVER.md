# SRMS AUDIT HANDOVER REPORT
## Dibrugarh University — Student Residential Management System
### Generated: 2026-11-23 | Submission Deadline: 2026-11-25

---

## 1. What Was Inspected

| Area | Method | Scope |
|---|---|---|
| Directory structure | `find` commands | All files under `/Users/bibeksarkar/Desktop/SRMS` |
| Database schema | MySQL `information_schema` queries | All 50 tables, 9 views, 2 triggers |
| Database data | MySQL `SELECT COUNT(*)` per table | All 20 key tables |
| All PHP API files | `cat`, `grep`, PHP lint (`php -l`) | All 44 endpoint files — zero syntax errors |
| Frontend HTML files | `cat`, `grep` | All 23 HTML pages/dashboards |
| JavaScript files | `cat`, `grep` | All 6 JS files |
| Backend middleware | `grep` inspection | `session.php`, `database.php` |
| Login smoke test | Python `urllib` HTTP requests | All 14 role accounts |
| API smoke tests | Python `urllib` HTTP chain (login → endpoints) | 21 endpoints tested |
| Router | `cat router.php` | Full inspection |

---

## 2. What Was Verified

| Item | Verification Method | Result |
|---|---|---|
| MySQL 9.6.0 connection | `/api/health.php` HTTP test | ✅ Connected |
| 14/14 role logins | Python HTTP test suite | ✅ 14/14 PASS |
| 177 staging records accessible | HTTP test `import-staging.php` | ✅ Confirmed |
| 18 official hostels in DB | MySQL direct query | ✅ Confirmed |
| Admin overview API | HTTP test | ✅ Working |
| Attendance APIs (FACULTY/HOD) | HTTP test | ✅ Working |
| Leave requests API | HTTP test | ✅ Working |
| Complaints API | HTTP test | ✅ Working |
| Fees API | HTTP test | ✅ Working |
| Notices API | HTTP test | ✅ Working |
| Gate log API | HTTP test | ✅ Working |
| Library log API | HTTP test | ✅ Working |
| Warden info API | HTTP test | ✅ Working |
| Student room allocation API | PHP lint | ✅ Lint passed (newly created) |
| Parent ward API | PHP lint | ✅ Lint passed (newly created) |
| Session-based auth enforcement | Code inspection | ✅ Confirmed |
| CSRF protection | Code inspection | ✅ Confirmed |
| Bcrypt password hashing | Code inspection | ✅ cost=12 |

---

## 3. What Could NOT Be Verified

| Item | Reason |
|---|---|
| Browser-based visual UI testing | No browser available in this session |
| VC/Registrar dashboard actual data loading | Not logged in as VC/Registrar via browser |
| Warden hostel isolation | Not tested with warden-specific login HTTP chain |
| HOD department isolation | Not tested with HOD-specific login HTTP chain |
| `student.html` room allocation display | Requires browser login as STUDENT |
| `parent.html` ward display | Requires browser login as PARENT |
| `attendance.html` full workflow | Requires browser with FACULTY login |
| Responsive layout | No browser test |
| Dashboard charts and Chart.js rendering | No browser test |

---

## 4. Current Project Structure (Confirmed)

```
Root:     /Users/bibeksarkar/Desktop/SRMS
Frontend: /Users/bibeksarkar/Desktop/SRMS/SRMS/
Backend:  /Users/bibeksarkar/Desktop/SRMS/backend/api/
Database: MySQL 9.6.0 → srms_hostel_management
Router:   /Users/bibeksarkar/Desktop/SRMS/router.php
Server:   http://127.0.0.1:8000
```

---

## 5. Server Start Commands

### Start PHP Backend + Frontend Server
```bash
php -S 127.0.0.1:8000 \
    -t /Users/bibeksarkar/Desktop/SRMS \
    /Users/bibeksarkar/Desktop/SRMS/router.php
```

### Database Health Check
```bash
curl -s http://127.0.0.1:8000/api/health.php
# Expected: {"success":true,"message":"SRMS backend is connected to MySQL.","mysql_version":"9.6.0",...}
```

### Verify All 14 Logins (Python)
```bash
python3 << 'PYEOF'
import urllib.request, json
accounts = [
    ("bibek2385@gmail.com",           "SRMSDemo@2024",        "SYSTEM_ADMIN"),
    ("vc@dibru.ac.in",                "HG(5jd4kD6OC-%WM",    "VICE_CHANCELLOR"),
    ("registrar@dibru.ac.in",         "sidw#aLMfrhi=P84",     "REGISTRAR"),
    ("chiefwarden@dibru.ac.in",       "s8^waqcJumd@rCU0",     "CHIEF_WARDEN"),
    ("associatewarden@dibru.ac.in",   "^+Wz=)5VRPQmg3cP",    "ASSOCIATE_CHIEF_WARDEN"),
    ("warden@dibru.ac.in",            "mRgxTFTWiP1UMuJ3",     "HOSTEL_WARDEN"),
    ("prefect@dibru.ac.in",           "PcOV=vljF*-i3nR3",     "PREFECT"),
    ("floorsecretary@dibru.ac.in",    "6yG&8Hoa*ThIRFpv",     "FLOOR_SECRETARY"),
    ("student.demo@dibru.ac.in",      "B_mjtg6@DSH8sGF9",     "STUDENT"),
    ("parent.demo@dibru.ac.in",       "CgJuh+Pb$8V8+OvS",     "PARENT"),
    ("faculty.demo@dibru.ac.in",      "wU$GEIe-B@dejo=9",     "FACULTY"),
    ("hod.demo@dibru.ac.in",          "aYH+Bfq9m2CLcd4V",     "HOD"),
    ("librarystaff@dibru.ac.in",      "&kaUrN+#As-i+u6N",     "LIBRARY_STAFF"),
    ("security@dibru.ac.in",          "zR6n(YtqrmmXiy^Z",     "SECURITY_GUARD"),
]
ok = 0
for email, pw, portal in accounts:
    payload = json.dumps({"email":email,"password":pw,"portal":portal}).encode()
    req = urllib.request.Request("http://127.0.0.1:8000/api/auth/login.php",
                                  data=payload, headers={"Content-Type":"application/json"})
    with urllib.request.urlopen(req,timeout=5) as r:
        d = json.loads(r.read())
    status = "✅" if d.get("success") else "❌"
    print(f"{status} {portal}")
    ok += d.get("success", 0)
print(f"\nResult: {ok}/14")
PYEOF
```

---

## 6. Important API URLs

| Purpose | URL |
|---|---|
| Health check | `http://127.0.0.1:8000/api/health.php` |
| Login | `http://127.0.0.1:8000/api/auth/login.php` (POST) |
| Session check | `http://127.0.0.1:8000/api/auth/session.php` (GET) |
| Admin overview | `http://127.0.0.1:8000/api/admin/overview.php` |
| Admin users list | `http://127.0.0.1:8000/api/admin/users.php` |
| Hostels list | `http://127.0.0.1:8000/api/hostels/index.php` ❌ BROKEN |
| Rooms list | `http://127.0.0.1:8000/api/hostels/rooms.php` ❌ HARDCODED |
| Occupancy | `http://127.0.0.1:8000/api/hostels/occupancy.php` ❌ HARDCODED |
| Students | `http://127.0.0.1:8000/api/students/index.php` |
| Import staging | `http://127.0.0.1:8000/api/students/import-staging.php?page=1&page_size=25` |
| Leave requests | `http://127.0.0.1:8000/api/hostel/leave-requests.php` |
| Complaints | `http://127.0.0.1:8000/api/hostel/complaints.php` |
| Fees | `http://127.0.0.1:8000/api/hostel/fees.php` |
| Notices | `http://127.0.0.1:8000/api/notices/notices.php` |
| Gate log | `http://127.0.0.1:8000/api/gate/log.php` |
| Library log | `http://127.0.0.1:8000/api/library/log.php` |
| My allocation (student) | `http://127.0.0.1:8000/api/hostel/my-allocation.php` |
| My ward (parent) | `http://127.0.0.1:8000/api/hostel/my-ward.php` |

---

## 7. Current Known Errors

| # | Error | File | Fix |
|---|---|---|---|
| 1 | 503 on hostels list | `backend/api/hostels/index.php` | Change `wa.warden_user_id` → `wa.staff_id`; `wa.assignment_status` → `wa.status`; JOIN to `sp.staff_id = wa.staff_id` |
| 2 | Hardcoded fictional rooms | `backend/api/hostels/rooms.php` | Replace static array with PDO DB query |
| 3 | Hardcoded fictional occupancy | `backend/api/hostels/occupancy.php` | Replace static array with PDO DB query |
| 4 | 404 student directory page | `SRMS/pages/students.html` | Create this file |
| 5 | Audit logs empty | `audit_logs` table | No trigger/code writes to it — not critical for demo |

---

## 8. Critical Remaining Tasks (Ordered)

```
1. FIX   hostels/index.php column names              → 10 min  → P0
2. FIX   hostels/rooms.php (DB-driven)               → 25 min  → P0
3. FIX   hostels/occupancy.php (DB-driven)           → 20 min  → P0
4. CREATE pages/students.html                        → 20 min  → P0
5. SEED  more rooms + allocations                    → 15 min  → P1
6. SEED  warden assignments for more hostels         → 10 min  → P1
7. SEED  richer demo data (leaves, complaints, etc.) → 15 min  → P1
8. ADD   user creation form in users.html            → 90 min  → P1
9. VERIFY VC + Registrar dashboard data loads        → 20 min  → P1
```

---

## 9. Recommended First Task After Audit

**Immediately fix TASK-01: `hostels/index.php`** (10 minutes).

This is the highest-impact, lowest-effort fix. The hostels page is broken for all roles, the chief warden dashboard depends on it, and the fix is a 2-line SQL column name correction.

```bash
# After fix, verify with:
curl -s http://127.0.0.1:8000/api/health.php
# Then login and test hostels endpoint
```

---

## 10. Demo Flow Recommended for Submission

### Session 1 — System Administrator
1. Login as `bibek2385@gmail.com` / `SRMSDemo@2024` / SYSTEM_ADMIN
2. Show system admin dashboard (operational stats)
3. Navigate to Student Import Staging → show 177 records with search
4. Navigate to Users → show 15 user accounts
5. Navigate to Hostels → show 18 official DU hostels (after TASK-01 fix)
6. Navigate to Leave Requests → show pending leaves

### Session 2 — Chief Warden
1. Login as `chiefwarden@dibru.ac.in` / CHIEF_WARDEN
2. Show chief warden dashboard
3. Navigate to Hostels → occupancy overview
4. Navigate to Complaints

### Session 3 — Faculty & HOD
1. Login as `faculty.demo@dibru.ac.in` / FACULTY
2. Show attendance marking workflow
3. Logout → Login as `hod.demo@dibru.ac.in` / HOD
4. Show HOD attendance report with shortage flagging

### Session 4 — Student
1. Login as `student.demo@dibru.ac.in` / STUDENT
2. Show room allocation card (Hostel, Block, Floor, Room)
3. Show fee status
4. Navigate to Leave Requests → show submitted leaves

### Session 5 — Parent
1. Login as `parent.demo@dibru.ac.in` / PARENT
2. Show ward information (Arjun Das)
3. Show ward's leave requests and fee status

### Session 6 — Security Guard + Library Staff
1. Login as `security@dibru.ac.in` / SECURITY_GUARD → show gate log
2. Login as `librarystaff@dibru.ac.in` / LIBRARY_STAFF → show library log

---

## 11. Database Credentials Reference

> **Do not commit or share this section. Remove before public submission.**

| Use | Credential |
|---|---|
| App queries (DML) | `srms_app` / `Bibek@123_` |
| DDL / Admin | `root` / `Bibek@123_` |
| DB name | `srms_hostel_management` |
| DB host | `127.0.0.1:3306` |

---

## 12. Files Changed This Session (Before Audit Was Requested)

| File | Change |
|---|---|
| `backend/api/hostels/index.php` | Rewrote to be DB-driven (but introduced wrong column names — fix needed) |
| `backend/api/hostel/my-allocation.php` | CREATED — STUDENT room allocation endpoint |
| `backend/api/hostel/my-ward.php` | CREATED — PARENT ward-linked data endpoint |
| `SRMS/assets/js/api.js` | Added `myAllocation` and `myWard` endpoints |
| `SRMS/dashboards/student.html` | Added room allocation card |
| `SRMS/dashboards/warden.html` | Fixed resident count to call wardenInfo API |
| `SRMS/dashboards/parent.html` | Rewrote loadData() to use `myWard` API |
| DB: `users` table | Reset passwords for user_id 5, 7, 8, 12; cleared must_change_password |
