<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, OPTIONS');
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit();
}

require_once __DIR__ . '/../../middleware/session.php';
requireSrmsRole('STUDENT');
require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    $studentStatement = $pdo->prepare(
        "SELECT s.student_id,
                s.registration_no,
                s.roll_no,
                s.first_name,
                s.middle_name,
                s.last_name,
                s.student_status,
                p.program_name,
                d.department_name,
                COALESCE(profile.profile_verified, 0) AS profile_verified,
                residence.hostel_name,
                residence.block_name,
                residence.room_number,
                latest_result.sgpa,
                latest_result.cgpa,
                latest_semester.semester_number,
                latest_semester.academic_year
         FROM students s
         INNER JOIN programs p ON p.program_id = s.program_id
         INNER JOIN departments d ON d.department_id = p.department_id
         LEFT JOIN student_profile_details profile ON profile.student_id = s.student_id
         LEFT JOIN v_student_residential_status residence ON residence.student_id = s.student_id
         LEFT JOIN student_academic_results latest_result
           ON latest_result.result_id = (
               SELECT result.result_id
               FROM student_academic_results result
               INNER JOIN academic_semesters semester ON semester.semester_id = result.semester_id
               WHERE result.student_id = s.student_id
               ORDER BY semester.academic_year DESC, semester.semester_number DESC
               LIMIT 1
           )
         LEFT JOIN academic_semesters latest_semester
           ON latest_semester.semester_id = latest_result.semester_id
         WHERE s.user_id = :user_id
         LIMIT 1"
    );
    $studentStatement->execute([':user_id' => $userId]);
    $student = $studentStatement->fetch();

    if (!$student) {
        http_response_code(404);
        echo json_encode([
            'status' => 'error',
            'message' => 'No student profile is linked to this account.',
        ]);
        exit();
    }

    $studentId = (int) $student['student_id'];

    $feeStatement = $pdo->prepare(
        "SELECT COUNT(fee.fee_id) AS invoice_count,
                COALESCE(SUM(fee.amount), 0) AS invoiced_amount,
                COALESCE(SUM(GREATEST(
                    fee.amount - GREATEST(COALESCE(payment_totals.paid_amount, 0), 0),
                    0
                )), 0) AS outstanding_amount
         FROM fees fee
         LEFT JOIN (
             SELECT fee_id,
                    SUM(CASE
                        WHEN status = 'SUCCESS' THEN amount
                        WHEN status = 'REFUNDED' THEN -amount
                        ELSE 0
                    END) AS paid_amount
             FROM payments
             GROUP BY fee_id
         ) payment_totals ON payment_totals.fee_id = fee.fee_id
         WHERE fee.student_id = :student_id
           AND fee.status <> 'CANCELLED'"
    );
    $feeStatement->execute([':student_id' => $studentId]);
    $fees = $feeStatement->fetch();

    $attendanceStatement = $pdo->prepare(
        "SELECT COUNT(*) AS recorded_sessions,
                ROUND(
                    100 * SUM(CASE WHEN attendance_status IN ('PRESENT', 'LATE') THEN 1 ELSE 0 END)
                    / NULLIF(COUNT(*), 0),
                    1
                ) AS attendance_rate
         FROM hostel_attendance
         WHERE student_id = :student_id
           AND attendance_date >= DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY)"
    );
    $attendanceStatement->execute([':student_id' => $studentId]);
    $attendance = $attendanceStatement->fetch();

    $gateStatement = $pdo->prepare(
        "SELECT status, entry_time, exit_time, purpose
         FROM gate_entry_exit
         WHERE student_id = :student_id
         ORDER BY COALESCE(exit_time, entry_time) DESC, gate_log_id DESC
         LIMIT 1"
    );
    $gateStatement->execute([':student_id' => $studentId]);
    $gateStatus = $gateStatement->fetch() ?: null;

    $libraryStatement = $pdo->prepare(
        "SELECT COALESCE(SUM(TIMESTAMPDIFF(MINUTE, entry_time, COALESCE(exit_time, NOW()))), 0)
         FROM library_visit_logs
         WHERE student_id = :student_id
           AND entry_time >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
    );
    $libraryStatement->execute([':student_id' => $studentId]);
    $libraryMinutes = (int) $libraryStatement->fetchColumn();

    $leaveStatement = $pdo->prepare(
        "SELECT leave_id, start_date, end_date, status, reason, remarks
         FROM leave_requests
         WHERE student_id = :student_id
         ORDER BY application_date DESC, leave_id DESC
         LIMIT 5"
    );
    $leaveStatement->execute([':student_id' => $studentId]);
    $leaves = $leaveStatement->fetchAll();

    $complaintStatement = $pdo->prepare(
        "SELECT complaint_id, subject, complaint_type, status, complaint_date, resolution_remarks
         FROM complaints
         WHERE student_id = :student_id
         ORDER BY complaint_date DESC, complaint_id DESC
         LIMIT 5"
    );
    $complaintStatement->execute([':student_id' => $studentId]);
    $complaints = $complaintStatement->fetchAll();

    $activeLeaveStatement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM leave_requests
         WHERE student_id = :student_id
           AND status = 'PENDING'"
    );
    $activeLeaveStatement->execute([':student_id' => $studentId]);

    $activeComplaintStatement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM complaints
         WHERE student_id = :student_id
           AND status IN ('OPEN', 'ASSIGNED', 'IN_PROGRESS')"
    );
    $activeComplaintStatement->execute([':student_id' => $studentId]);

    $student['student_id'] = $studentId;
    $student['profile_verified'] = (bool) $student['profile_verified'];
    $student['sgpa'] = $student['sgpa'] === null ? null : (float) $student['sgpa'];
    $student['cgpa'] = $student['cgpa'] === null ? null : (float) $student['cgpa'];
    $student['semester_number'] = $student['semester_number'] === null
        ? null
        : (int) $student['semester_number'];

    $normalizedLeaves = array_map(static function (array $leave): array {
        $leave['leave_id'] = (int) $leave['leave_id'];
        return $leave;
    }, $leaves);
    $normalizedComplaints = array_map(static function (array $complaint): array {
        $complaint['complaint_id'] = (int) $complaint['complaint_id'];
        return $complaint;
    }, $complaints);

    echo json_encode([
        'status' => 'success',
        'data' => [
            'student' => $student,
            'summary' => [
                'invoice_count' => (int) $fees['invoice_count'],
                'invoiced_amount' => (float) $fees['invoiced_amount'],
                'outstanding_amount' => (float) $fees['outstanding_amount'],
                'hostel_attendance_rate_30_days' => $attendance['attendance_rate'] === null
                    ? null
                    : (float) $attendance['attendance_rate'],
                'hostel_attendance_sessions_30_days' => (int) $attendance['recorded_sessions'],
                'current_gate_status' => $gateStatus['status'] ?? null,
                'gate_last_recorded_at' => $gateStatus['exit_time'] ?? $gateStatus['entry_time'] ?? null,
                'gate_purpose' => $gateStatus['purpose'] ?? null,
                'library_minutes_30_days' => $libraryMinutes,
                'pending_leave_requests' => (int) $activeLeaveStatement->fetchColumn(),
                'active_complaints' => (int) $activeComplaintStatement->fetchColumn(),
            ],
            'recent_leaves' => $normalizedLeaves,
            'recent_complaints' => $normalizedComplaints,
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS student dashboard failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load student dashboard data from the database.',
    ]);
}
