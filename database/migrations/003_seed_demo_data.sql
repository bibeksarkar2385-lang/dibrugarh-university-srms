-- ============================================================
-- Migration 003: Seed demo operational data
-- Gate logs, leave requests, notices, complaints, fees
-- Run as: root / Bibek@123_
-- ============================================================

-- ── 1. Clear must_change_password for key demo accounts ──
UPDATE users SET must_change_password = 0
WHERE user_id IN (2,3,4,5,6,7,8,9,10,11,12,15);

-- ── 2. Gate Entry/Exit Logs (sample data, student_id=1,2,3; hostel_id=1) ──
INSERT INTO gate_entry_exit
    (student_id, hostel_id, entry_time, exit_time, purpose, status, recorded_by, remarks)
VALUES
-- Student 1 currently INSIDE
(1, 1, NOW() - INTERVAL 2 HOUR, NULL,     'Library visit', 'INSIDE',    11, NULL),
-- Student 2 went out and came back (COMPLETED)
(2, 1, NOW() - INTERVAL 5 HOUR, NOW() - INTERVAL 2 HOUR, 'Medical', 'COMPLETED', 11, 'Returned on time'),
-- Student 3 currently OUTSIDE
(3, 1, NOW() - INTERVAL 1 HOUR, NULL,     'College canteen', 'OUTSIDE',  11, NULL),
-- Historical: Student 1 yesterday
(1, 1, NOW() - INTERVAL 26 HOUR, NOW() - INTERVAL 23 HOUR, 'Personal errand', 'COMPLETED', 11, NULL),
-- Historical: Student 2 two days ago
(2, 1, NOW() - INTERVAL 50 HOUR, NOW() - INTERVAL 46 HOUR, 'Family visit', 'COMPLETED', 11, NULL);

-- ── 3. Leave Requests ──
INSERT INTO leave_requests
    (student_id, start_date, end_date, reason, application_date, status, approved_by, approval_date, remarks)
VALUES
-- Approved leave
(1, CURDATE() + INTERVAL 3 DAY, CURDATE() + INTERVAL 7 DAY,
 'Attending cousin marriage at Guwahati.',
 NOW() - INTERVAL 2 DAY, 'APPROVED', 6, NOW() - INTERVAL 1 DAY,
 'Approved. Must return by 7 PM on last day.'),
-- Pending leave for student 2
(2, CURDATE() + INTERVAL 5 DAY, CURDATE() + INTERVAL 6 DAY,
 'Medical appointment at GNRC Hospital, Dibrugarh.',
 NOW() - INTERVAL 3 HOUR, 'PENDING', NULL, NULL, NULL),
-- Rejected leave for student 3
(3, CURDATE() - INTERVAL 10 DAY, CURDATE() - INTERVAL 7 DAY,
 'Home visit for Diwali.',
 NOW() - INTERVAL 15 DAY, 'REJECTED', 6, NOW() - INTERVAL 12 DAY,
 'Rejected: Exam period. Apply post-exam only.');

-- ── 4. Notices ──
INSERT INTO notices (title, content, notice_type, created_by, publish_date, expiry_date, status)
VALUES
('Mid-Semester Hostel Attendance Review',
 'All boarders are informed that the hostel attendance review for the current semester will be conducted from 2026-11-25 to 2026-11-30. Boarders with attendance below 75% will be called for counselling. Contact the Chief Warden''s office for queries.',
 'HOSTEL', 1, NOW() - INTERVAL 2 DAY, NOW() + INTERVAL 20 DAY, 'PUBLISHED'),

('Water Supply Interruption Notice',
 'Due to scheduled maintenance of the overhead water tank, water supply will remain interrupted on 2026-11-20 (Wednesday) from 8:00 AM to 2:00 PM. Boarders are advised to store adequate water in advance. Normal supply will resume by 2:00 PM.',
 'GENERAL', 4, NOW() - INTERVAL 1 DAY, NOW() + INTERVAL 5 DAY, 'PUBLISHED'),

('Academic Attendance Circular',
 'As per Dibrugarh University ordinance, minimum 75% attendance in each paper is mandatory for appearing in the end-semester examinations. Faculty members have been instructed to upload attendance records weekly. Students are advised to track their attendance through the SRMS portal.',
 'ACADEMIC', 1, NOW() - INTERVAL 5 DAY, NOW() + INTERVAL 60 DAY, 'PUBLISHED'),

('Hostel Fee Payment Reminder — 2026-27',
 'This is to remind all boarders that hostel fee for the academic year 2026-27 (Second Instalment) is due by 2026-12-15. Boarders who fail to pay the fee by the due date will be liable for a late fine of ₹500 per month. Payment can be made at the Office of the Chief Warden.',
 'FEE', 4, NOW() - INTERVAL 3 DAY, NOW() + INTERVAL 30 DAY, 'PUBLISHED'),

('Security & Gate Timings — Winter Schedule',
 'With effect from 2026-11-20, the hostel gate timings for winter are revised as follows: Entry/Exit allowed from 6:00 AM to 9:30 PM. No boarder shall be allowed exit after 9:30 PM without prior written permission from the Warden. Night duty guards must log all entries and exits.',
 'SECURITY', 4, NOW(), NOW() + INTERVAL 90 DAY, 'PUBLISHED');

-- ── 5. Complaints ──
INSERT INTO complaints
    (student_id, hostel_id, complaint_type, subject, description, complaint_date, status, assigned_to, resolved_by, resolved_at, resolution_remarks)
VALUES
-- Open electrical complaint
(1, 1, 'ELECTRICAL',
 'Power failure in Room 201 corridor since yesterday',
 'The corridor lighting and two power sockets near Room 201–203 have been non-functional since the evening of 2026-11-17. Fans in the rooms cannot be used at night. Kindly arrange for immediate repair.',
 NOW() - INTERVAL 20 HOUR, 'OPEN', NULL, NULL, NULL, NULL),

-- In-progress water complaint
(2, 1, 'WATER',
 'No hot water in ground floor bathrooms for 3 days',
 'The geyser on the ground floor bathroom block has been out of order for 3 days. Cold water during November nights is extremely uncomfortable. This has been verbally reported to the floor secretary but no action taken.',
 NOW() - INTERVAL 3 DAY, 'IN_PROGRESS', 6, NULL, NULL, NULL),

-- Resolved hygiene complaint
(3, 1, 'HYGIENE',
 'Garbage not collected from Block B for 2 days',
 'The garbage bins outside Block B rooms 301-310 have not been cleared for two consecutive days causing foul smell and unhygienic conditions.',
 NOW() - INTERVAL 7 DAY, 'RESOLVED', 6, 6, NOW() - INTERVAL 5 DAY,
 'Garbage cleared. Housekeeping schedule reviewed and updated.'),

-- Food complaint
(1, 1, 'FOOD',
 'Mess food quality deteriorated — repeated dal-rice menu',
 'For the past week, the dinner menu has been limited to dal and rice every alternate day. Quality of vegetables served has also reduced. Requesting menu review and introduction of variety.',
 NOW() - INTERVAL 2 DAY, 'OPEN', NULL, NULL, NULL, NULL);

-- ── 6. Fees (hostel fee for each student) ──
INSERT INTO fees (student_id, fee_type, academic_year, description, amount, due_date, status, created_by)
VALUES
(1, 'HOSTEL_FEE', '2026-27', 'Hostel Fee – 1st Instalment 2026-27', 18000.00, '2026-09-30', 'PAID',    1),
(1, 'HOSTEL_FEE', '2026-27', 'Hostel Fee – 2nd Instalment 2026-27', 18000.00, '2026-12-15', 'PENDING', 1),
(1, 'MESS_FEE',   '2026-27', 'Mess Fee – Oct–Nov 2026',              4500.00,  '2026-11-15', 'PAID',    1),
(2, 'HOSTEL_FEE', '2026-27', 'Hostel Fee – 1st Instalment 2026-27', 18000.00, '2026-09-30', 'PAID',    1),
(2, 'HOSTEL_FEE', '2026-27', 'Hostel Fee – 2nd Instalment 2026-27', 18000.00, '2026-12-15', 'PENDING', 1),
(2, 'MESS_FEE',   '2026-27', 'Mess Fee – Oct–Nov 2026',              4500.00,  '2026-11-15', 'PARTIAL', 1),
(3, 'HOSTEL_FEE', '2026-27', 'Hostel Fee – 1st Instalment 2026-27', 18000.00, '2026-09-30', 'PAID',    1),
(3, 'HOSTEL_FEE', '2026-27', 'Hostel Fee – 2nd Instalment 2026-27', 18000.00, '2026-12-15', 'PENDING', 1),
(3, 'MESS_FEE',   '2026-27', 'Mess Fee – Oct–Nov 2026',              4500.00,  '2026-11-15', 'PENDING', 1),
(1, 'SECURITY_DEPOSIT', '2026-27', 'Security Deposit (Refundable)', 5000.00, '2026-07-31', 'PAID', 1),
(2, 'SECURITY_DEPOSIT', '2026-27', 'Security Deposit (Refundable)', 5000.00, '2026-07-31', 'PAID', 1),
(3, 'SECURITY_DEPOSIT', '2026-27', 'Security Deposit (Refundable)', 5000.00, '2026-07-31', 'PAID', 1);

-- ── 7. Payments for paid fees ──
INSERT INTO payments (fee_id, student_id, amount, payment_date, payment_method, transaction_reference, status, received_by, remarks)
SELECT f.fee_id, f.student_id, f.amount, NOW() - INTERVAL 45 DAY, 'UPI',
       CONCAT('UPI', LPAD(f.fee_id, 8, '0'), UNIX_TIMESTAMP()),
       'SUCCESS', 1, 'Paid via UPI'
FROM fees f WHERE f.status = 'PAID';

-- Partial payment for student 2 mess fee
INSERT INTO payments (fee_id, student_id, amount, payment_date, payment_method, transaction_reference, status, received_by, remarks)
SELECT f.fee_id, f.student_id, 2000.00, NOW() - INTERVAL 10 DAY, 'CASH',
       CONCAT('CASH', LPAD(f.fee_id, 8, '0')),
       'SUCCESS', 1, 'Partial cash payment received'
FROM fees f WHERE f.student_id=2 AND f.fee_type='MESS_FEE';

-- ── 8. Hostel Attendance (last 7 days) ──
INSERT INTO hostel_attendance (student_id, attendance_date, attendance_status, check_in_time, check_out_time, remarks, recorded_by)
SELECT
    s.student_id,
    CURDATE() - INTERVAL d.n DAY,
    CASE
        WHEN d.n = 1 AND s.student_id = 2 THEN 'ABSENT'
        WHEN d.n = 3 AND s.student_id = 3 THEN 'LATE'
        ELSE 'PRESENT'
    END,
    CASE
        WHEN d.n = 1 AND s.student_id = 2 THEN NULL
        ELSE (CURDATE() - INTERVAL d.n DAY) + INTERVAL (21 * 3600 + FLOOR(RAND()*1800)) SECOND
    END,
    CASE
        WHEN d.n = 1 AND s.student_id = 2 THEN NULL
        ELSE (CURDATE() - INTERVAL d.n DAY) + INTERVAL (22 * 3600 + FLOOR(RAND()*3600)) SECOND
    END,
    NULL, 6
FROM students s
CROSS JOIN (
    SELECT 1 AS n UNION ALL SELECT 2 UNION ALL SELECT 3
    UNION ALL SELECT 4 UNION ALL SELECT 5 UNION ALL SELECT 6 UNION ALL SELECT 7
) d
ORDER BY s.student_id, d.n;

-- Record migration
INSERT INTO schema_migrations (version, description, applied_at)
VALUES ('003', 'Seed demo operational data: gate logs, leave requests, notices, complaints, fees, attendance', NOW())
ON DUPLICATE KEY UPDATE applied_at = NOW();

SELECT 'Migration 003 complete' AS result;
