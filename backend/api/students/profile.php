<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['SYSTEM_ADMIN', 'VICE_CHANCELLOR', 'REGISTRAR', 'HOD']);
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/student_profile_scope.php';

$studentIdInput = $_GET['student_id'] ?? '';
if (!is_string($studentIdInput) || !preg_match('/\A[1-9][0-9]*\z/', $studentIdInput)) {
    srmsSessionJson(['success' => false, 'message' => 'A valid student_id is required.'], 400);
}
$studentId = (int) $studentIdInput;
$user = getCurrentSrmsUser();

try {
    $pdo = getDatabaseConnection();
    srmsAssertStudentProfileAccess($pdo, $studentId, $user);

    $studentStatement = $pdo->prepare(
        "SELECT s.student_id, s.registration_no, s.roll_no, s.first_name, s.middle_name,
                s.last_name, s.date_of_birth, s.gender, s.phone, s.email,
                s.admission_date, s.student_status, p.program_name, p.program_code,
                d.department_name, d.department_id,
                COALESCE(
                    (SELECT parent_profile.parent_name
                     FROM parent_student_relationships psr
                     INNER JOIN parents parent_profile ON parent_profile.parent_id = psr.parent_id
                     WHERE psr.student_id = s.student_id AND parent_profile.status = 'ACTIVE'
                     ORDER BY psr.is_primary_contact DESC, psr.relationship_id
                     LIMIT 1),
                    details.emergency_contact_name
                ) AS guardian_name,
                COALESCE(
                    (SELECT parent_profile.relationship
                     FROM parent_student_relationships psr
                     INNER JOIN parents parent_profile ON parent_profile.parent_id = psr.parent_id
                     WHERE psr.student_id = s.student_id AND parent_profile.status = 'ACTIVE'
                     ORDER BY psr.is_primary_contact DESC, psr.relationship_id
                     LIMIT 1),
                    details.emergency_contact_relationship
                ) AS guardian_relationship,
                COALESCE(
                    (SELECT parent_profile.phone
                     FROM parent_student_relationships psr
                     INNER JOIN parents parent_profile ON parent_profile.parent_id = psr.parent_id
                     WHERE psr.student_id = s.student_id AND parent_profile.status = 'ACTIVE'
                     ORDER BY psr.is_primary_contact DESC, psr.relationship_id
                     LIMIT 1),
                    details.emergency_contact_phone
                ) AS guardian_phone
         FROM students s
         INNER JOIN programs p ON p.program_id = s.program_id
         INNER JOIN departments d ON d.department_id = p.department_id
         LEFT JOIN student_profile_details details ON details.student_id = s.student_id
         WHERE s.student_id = :student_id
         LIMIT 1"
    );
    $studentStatement->execute([':student_id' => $studentId]);
    $student = $studentStatement->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        srmsSessionJson(['success' => false, 'message' => 'Student profile not found.'], 404);
    }

    $resultStatement = $pdo->prepare(
        "SELECT sar.sgpa, sar.cgpa, sar.result_status, sem.semester_number,
                sem.academic_year, sar.updated_at
         FROM student_academic_results sar
         INNER JOIN academic_semesters sem ON sem.semester_id = sar.semester_id
         WHERE sar.student_id = :student_id
         ORDER BY COALESCE(sem.end_date, sem.start_date) DESC, sem.semester_number DESC
         LIMIT 1"
    );
    $resultStatement->execute([':student_id' => $studentId]);
    $lastResult = $resultStatement->fetch(PDO::FETCH_ASSOC) ?: null;

    $allocationStatement = $pdo->prepare(
        "SELECT ra.allocation_id, ra.allocation_start_date, ra.allocation_end_date,
                ra.allocation_status, h.hostel_id, h.hostel_name, h.hostel_type,
                r.room_number
         FROM room_allocations ra
         INNER JOIN rooms r ON r.room_id = ra.room_id AND r.floor_id = ra.floor_id
         INNER JOIN floors f ON f.floor_id = ra.floor_id AND f.block_id = ra.block_id
         INNER JOIN blocks b ON b.block_id = ra.block_id AND b.hostel_id = ra.hostel_id
         INNER JOIN hostels h ON h.hostel_id = ra.hostel_id AND h.hostel_id = b.hostel_id
         WHERE ra.student_id = :student_id
           AND ra.allocation_status = 'ACTIVE'
           AND ra.allocation_start_date <= CURRENT_DATE
           AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
         ORDER BY ra.allocation_start_date DESC, ra.allocation_id DESC
         LIMIT 1"
    );
    $allocationStatement->execute([':student_id' => $studentId]);
    $allocation = $allocationStatement->fetch(PDO::FETCH_ASSOC) ?: null;

    $attendanceStatement = $pdo->prepare(
        "SELECT COUNT(*) AS total_classes,
                SUM(attendance_status IN ('PRESENT', 'LATE')) AS attended_classes,
                SUM(attendance_status = 'ABSENT') AS missed_classes,
                SUM(attendance_status = 'ON_LEAVE') AS excused_classes,
                MIN(attendance_date) AS period_start,
                MAX(attendance_date) AS period_end,
                MAX(created_at) AS last_updated
         FROM student_academic_attendance
         WHERE student_id = :student_id"
    );
    $attendanceStatement->execute([':student_id' => $studentId]);
    $attendanceTotals = $attendanceStatement->fetch(PDO::FETCH_ASSOC);
    $attendanceTotal = (int) ($attendanceTotals['total_classes'] ?? 0);
    $attendanceAttended = (int) ($attendanceTotals['attended_classes'] ?? 0);
    $attendanceCoursesStatement = $pdo->prepare(
        "SELECT course_code, semester_id, COUNT(*) AS total_classes,
                SUM(attendance_status IN ('PRESENT', 'LATE')) AS attended_classes,
                SUM(attendance_status = 'ABSENT') AS missed_classes
         FROM student_academic_attendance
         WHERE student_id = :student_id
         GROUP BY course_code, semester_id
         ORDER BY semester_id DESC, course_code"
    );
    $attendanceCoursesStatement->execute([':student_id' => $studentId]);
    $attendanceCourses = $attendanceCoursesStatement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($attendanceCourses as &$course) {
        $course['total_classes'] = (int) $course['total_classes'];
        $course['attended_classes'] = (int) $course['attended_classes'];
        $course['missed_classes'] = (int) $course['missed_classes'];
        $course['attendance_percentage'] = $course['total_classes'] > 0
            ? round($course['attended_classes'] * 100 / $course['total_classes'], 2)
            : null;
    }
    unset($course);

    $feeStatement = $pdo->prepare(
        "SELECT f.fee_type,
                SUM(f.amount) AS total_amount,
                SUM(LEAST(f.amount, GREATEST(COALESCE(payments.paid_amount, 0), 0))) AS paid_amount,
                SUM(GREATEST(f.amount - GREATEST(COALESCE(payments.paid_amount, 0), 0), 0)) AS outstanding_amount,
                MAX((SELECT payment.payment_date FROM payments payment
                     WHERE payment.fee_id = f.fee_id AND payment.status = 'SUCCESS'
                     ORDER BY payment.payment_date DESC, payment.payment_id DESC LIMIT 1)) AS last_payment_date
         FROM fees f
         LEFT JOIN (
             SELECT fee_id,
                    SUM(CASE WHEN status = 'SUCCESS' THEN amount
                             WHEN status = 'REFUNDED' THEN -amount ELSE 0 END) AS paid_amount
             FROM payments
             GROUP BY fee_id
         ) payments ON payments.fee_id = f.fee_id
         WHERE f.student_id = :student_id AND f.status <> 'CANCELLED'
         GROUP BY f.fee_type"
    );
    $feeStatement->execute([':student_id' => $studentId]);
    $feeRows = $feeStatement->fetchAll(PDO::FETCH_ASSOC);
    $feesByType = [];
    foreach ($feeRows as $feeRow) {
        $paidAmount = (float) $feeRow['paid_amount'];
        $outstandingAmount = (float) $feeRow['outstanding_amount'];
        $clearance = $outstandingAmount <= 0
            ? 'PAID'
            : ($paidAmount > 0 ? 'PARTIALLY_PAID' : 'PENDING');
        $feesByType[$feeRow['fee_type']] = [
            'total_amount' => (float) $feeRow['total_amount'],
            'paid_amount' => $paidAmount,
            'outstanding_amount' => $outstandingAmount,
            'last_payment_date' => $feeRow['last_payment_date'],
            'clearance_status' => $clearance,
        ];
    }
    $feeTotals = ['paid_amount' => 0.0, 'outstanding_amount' => 0.0];
    foreach ($feesByType as $feeSummary) {
        $feeTotals['paid_amount'] += $feeSummary['paid_amount'];
        $feeTotals['outstanding_amount'] += $feeSummary['outstanding_amount'];
    }

    $recordsStatement = $pdo->prepare(
        "SELECT record_type, effective_date, academic_session, reason, reference_number, status,
                resolution_remarks
         FROM student_nc_dc_records
         WHERE student_id = :student_id
         ORDER BY effective_date DESC, record_id DESC"
    );
    $recordsStatement->execute([':student_id' => $studentId]);
    $ncDcRecords = $recordsStatement->fetchAll(PDO::FETCH_ASSOC);

    $studentName = trim(implode(' ', array_filter([
        $student['first_name'],
        $student['middle_name'],
        $student['last_name'],
    ], static fn ($value): bool => is_string($value) && trim($value) !== '')));
    $student['student_id'] = (int) $student['student_id'];
    $student['photo_url'] = null;
    $student['guardian_name'] = $student['guardian_name'] ?: null;
    $student['guardian_relationship'] = $student['guardian_relationship'] ?: null;
    $student['guardian_phone'] = $student['guardian_phone'] ?: null;

    srmsSessionJson([
        'success' => true,
        'data' => [
            'student_id' => $studentId,
            'personal' => [
                'full_name' => $studentName,
                'registration_no' => $student['registration_no'],
                'roll_no' => $student['roll_no'],
                'gender' => $student['gender'],
                'date_of_birth' => $student['date_of_birth'],
                'email' => $student['email'],
                'phone' => $student['phone'],
                'guardian_name' => $student['guardian_name'],
                'guardian_relationship' => $student['guardian_relationship'],
                'guardian_phone' => $student['guardian_phone'],
                'photo_url' => $student['photo_url'],
            ],
            'academic' => [
                'department_name' => $student['department_name'],
                'programme' => $student['program_name'],
                'programme_code' => $student['program_code'],
                'current_semester' => null,
                'admission_year' => $student['admission_date'] ? date('Y', strtotime($student['admission_date'])) : null,
                'admission_date' => $student['admission_date'],
                'academic_status' => $student['student_status'],
                'last_result' => $lastResult,
                'percentage' => null,
            ],
            'hostel' => [
                'allocation' => $allocation,
                'allocation_status' => $allocation ? 'ACTIVE' : 'NOT_ALLOCATED',
            ],
            'attendance' => [
                'total_classes' => $attendanceTotal,
                'attended_classes' => $attendanceAttended,
                'missed_classes' => (int) ($attendanceTotals['missed_classes'] ?? 0),
                'excused_classes' => (int) ($attendanceTotals['excused_classes'] ?? 0),
                'attendance_percentage' => $attendanceTotal > 0
                    ? round($attendanceAttended * 100 / $attendanceTotal, 2)
                    : null,
                'period_start' => $attendanceTotals['period_start'] ?: null,
                'period_end' => $attendanceTotals['period_end'] ?: null,
                'last_updated' => $attendanceTotals['last_updated'] ?: null,
                'courses' => $attendanceCourses,
            ],
            'fees' => [
                'by_type' => $feesByType,
                'total_paid_amount' => $feeTotals['paid_amount'],
                'outstanding_balance' => $feeTotals['outstanding_amount'],
            ],
            'nc_dc_records' => $ncDcRecords,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS student profile retrieval failed: ' . $exception->getMessage());
    srmsSessionJson(['success' => false, 'message' => 'Unable to load student profile records.'], 503);
}
