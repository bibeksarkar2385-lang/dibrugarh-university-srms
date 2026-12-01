<?php
/**
 * GET /api/hostel/my-ward.php — Parent portal: ward details, allocation, leaves, fees
 * Access: PARENT role only. Data is scoped to linked ward only via parent_student_relationships.
 */
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respondJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit();
}

require_once __DIR__ . '/../../middleware/session.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit(); }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    respondJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['PARENT']);

require_once __DIR__ . '/../../config/database.php';

try {
    $pdo    = getDatabaseConnection();
    $userId = (int) $_SESSION['user_id'];

    // Get parent_id
    $stmtP = $pdo->prepare(
        "SELECT parent_id FROM parents
         WHERE user_id = :uid AND status = 'ACTIVE'
         LIMIT 1"
    );
    $stmtP->execute([':uid' => $userId]);
    $parent = $stmtP->fetch(PDO::FETCH_ASSOC);
    if (!$parent) {
        respondJson(['status' => 'error', 'message' => 'No parent profile found for this account.'], 404);
    }
    $parentId = (int) $parent['parent_id'];

    // Get linked wards
    $stmtW = $pdo->prepare(
        'SELECT psr.student_id, psr.relationship_type, psr.is_primary_contact,
                CONCAT(s.first_name, " ", COALESCE(s.middle_name, ""), " ", s.last_name) AS student_name,
                s.roll_no, s.registration_no, s.gender,
                d.department_name, p.program_name,
                admission.admission_code AS provisional_admission_id,
                admission.admission_year,
                admission.admission_status,
                admission.verification_status,
                admission.verification_reason,
                admission.allocation_status AS admission_allocation_status,
                admission.hostel_code AS selected_hostel_code,
                application.status AS application_status,
                application.preferred_hostel_id,
                preferred_hostel.hostel_name AS preferred_hostel_name,
                preferred_hostel.hostel_code AS preferred_hostel_code,
                (SELECT enrolment.academic_session
                 FROM student_session_enrolments enrolment
                 WHERE enrolment.student_id = s.student_id
                 ORDER BY COALESCE(enrolment.start_date, "1000-01-01") DESC, enrolment.enrolment_id DESC
                 LIMIT 1) AS academic_session,
                (SELECT COUNT(*)
                 FROM complaints complaint
                 WHERE complaint.student_id = s.student_id
                   AND complaint.status IN (\'OPEN\', \'ASSIGNED\', \'IN_PROGRESS\')) AS active_complaints
         FROM parent_student_relationships psr
         JOIN students s ON s.student_id = psr.student_id
         LEFT JOIN programs p    ON p.program_id    = s.program_id
         LEFT JOIN departments d ON d.department_id = p.department_id
         LEFT JOIN (
             SELECT admission_row.*
             FROM student_admissions admission_row
             INNER JOIN (
                 SELECT student_id, MAX(admission_id) AS admission_id
                 FROM student_admissions
                 GROUP BY student_id
             ) latest_admission ON latest_admission.admission_id = admission_row.admission_id
         ) admission ON admission.student_id = s.student_id
         LEFT JOIN (
             SELECT application_row.*
             FROM hostel_applications application_row
             INNER JOIN (
                 SELECT student_id, MAX(application_id) AS application_id
                 FROM hostel_applications
                 GROUP BY student_id
             ) latest_application ON latest_application.application_id = application_row.application_id
         ) application ON application.student_id = s.student_id
         LEFT JOIN hostels preferred_hostel ON preferred_hostel.hostel_id = application.preferred_hostel_id
         WHERE psr.parent_id = :pid
         ORDER BY psr.is_primary_contact DESC'
    );
    $stmtW->execute([':pid' => $parentId]);
    $wards = $stmtW->fetchAll(PDO::FETCH_ASSOC);

    if (empty($wards)) {
        respondJson([
            'status' => 'success',
            'data' => [
                'wards' => [],
                'ward' => null,
                'allocation' => null,
                'leaves' => [],
                'fees' => [],
            ],
        ]);
    }

    $attendanceStatement = $pdo->prepare(
        "SELECT COUNT(*) AS total_classes,
                SUM(CASE WHEN attendance.attendance_status IN ('PRESENT', 'LATE') THEN 1 ELSE 0 END) AS attended_classes,
                SUM(CASE WHEN attendance.attendance_status = 'ABSENT' THEN 1 ELSE 0 END) AS missed_classes,
                SUM(CASE WHEN attendance.attendance_status = 'EXCUSED' THEN 1 ELSE 0 END) AS excused_classes,
                MAX(session.session_date) AS last_attendance_date
         FROM class_attendance attendance
         INNER JOIN class_sessions session ON session.session_id = attendance.session_id
         WHERE attendance.student_id = :student_id
           AND session.status <> 'CANCELLED'"
    );
    $ncDcStatement = $pdo->prepare(
        "SELECT record_type, effective_date, academic_session, reason, status
         FROM student_nc_dc_records
         WHERE student_id = :student_id
         ORDER BY effective_date DESC, record_id DESC
         LIMIT 20"
    );
    $resultStatement = $pdo->prepare(
        "SELECT result.sgpa, result.cgpa, semester.semester_number,
                semester.academic_year
         FROM student_academic_results result
         INNER JOIN academic_semesters semester ON semester.semester_id = result.semester_id
         WHERE result.student_id = :student_id
         ORDER BY semester.academic_year DESC, semester.semester_number DESC
         LIMIT 1"
    );
    $allocationStatement = $pdo->prepare(
        "SELECT ra.allocation_status, ra.allocation_start_date,
                ra.bed_number,
                r.room_number, r.room_type, f.floor_name, b.block_name,
                h.hostel_name, h.hostel_code
         FROM room_allocations ra
         INNER JOIN rooms r ON r.room_id = ra.room_id AND r.floor_id = ra.floor_id
         INNER JOIN floors f ON f.floor_id = ra.floor_id AND f.block_id = ra.block_id
         INNER JOIN blocks b ON b.block_id = ra.block_id AND b.hostel_id = ra.hostel_id
         INNER JOIN hostels h ON h.hostel_id = ra.hostel_id
         WHERE ra.student_id = :student_id
           AND ra.allocation_status = 'ACTIVE'
           AND ra.allocation_start_date <= CURRENT_DATE
           AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
         ORDER BY ra.created_at DESC
         LIMIT 1"
    );
    $leaveStatement = $pdo->prepare(
        'SELECT leave_id, start_date, end_date, reason, status, application_date
         FROM leave_requests
         WHERE student_id = :student_id
         ORDER BY application_date DESC
         LIMIT 5'
    );
    $feeStatement = $pdo->prepare(
        "SELECT fee.fee_id, fee.fee_type, fee.description, fee.amount,
                fee.due_date, fee.academic_year, fee.status AS fee_status,
                COALESCE(SUM(CASE
                    WHEN payment.status = 'SUCCESS' THEN payment.amount
                    WHEN payment.status = 'REFUNDED' THEN -payment.amount
                    ELSE 0
                END), 0) AS paid_amount
         FROM fees fee
         LEFT JOIN payments payment ON payment.fee_id = fee.fee_id
         WHERE fee.student_id = :student_id
         GROUP BY fee.fee_id, fee.fee_type, fee.description, fee.amount,
                  fee.due_date, fee.academic_year, fee.status
         ORDER BY fee.due_date IS NULL, fee.due_date, fee.fee_id DESC"
    );
    $messPaymentStatement = $pdo->prepare(
        "SELECT payment.payment_id, payment.fee_id, payment.amount,
                payment.payment_date, payment.payment_method,
                payment.transaction_reference, payment.status,
                receipt.receipt_number, receipt.receipt_status,
                fee.description, fee.academic_year
         FROM payments payment
         INNER JOIN fees fee ON fee.fee_id = payment.fee_id
         LEFT JOIN receipts receipt ON receipt.payment_id = payment.payment_id
         WHERE payment.student_id = :payment_student_id
           AND fee.student_id = :fee_student_id
           AND fee.fee_type = 'MESS_FEE'
           AND payment.status = 'SUCCESS'
           AND (receipt.receipt_status IS NULL OR receipt.receipt_status = 'GENERATED')
         ORDER BY payment.payment_date DESC, payment.payment_id DESC"
    );

    foreach ($wards as &$child) {
        $studentId = (int) $child['student_id'];
        $child['student_id'] = $studentId;

        $attendanceStatement->execute([':student_id' => $studentId]);
        $attendance = $attendanceStatement->fetch(PDO::FETCH_ASSOC) ?: [];
        $totalClasses = (int) ($attendance['total_classes'] ?? 0);
        $attendedClasses = (int) ($attendance['attended_classes'] ?? 0);
        $child['academic_attendance'] = [
            'total_classes' => $totalClasses,
            'attended_classes' => $attendedClasses,
            'missed_classes' => (int) ($attendance['missed_classes'] ?? 0),
            'excused_classes' => (int) ($attendance['excused_classes'] ?? 0),
            'attendance_percentage' => $totalClasses > 0
                ? round($attendedClasses * 100 / $totalClasses, 1)
                : null,
            'last_attendance_date' => $attendance['last_attendance_date'] ?? null,
        ];

        $ncDcStatement->execute([':student_id' => $studentId]);
        $child['nc_dc_records'] = $ncDcStatement->fetchAll(PDO::FETCH_ASSOC);

        $resultStatement->execute([':student_id' => $studentId]);
        $result = $resultStatement->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($result !== null) {
            $result['sgpa'] = $result['sgpa'] === null ? null : (float) $result['sgpa'];
            $result['cgpa'] = $result['cgpa'] === null ? null : (float) $result['cgpa'];
            $result['semester_number'] = (int) $result['semester_number'];
        }
        $child['latest_result'] = $result;

        $allocationStatement->execute([':student_id' => $studentId]);
        $child['allocation'] = $allocationStatement->fetch(PDO::FETCH_ASSOC) ?: null;

        $leaveStatement->execute([':student_id' => $studentId]);
        $child['leaves'] = $leaveStatement->fetchAll(PDO::FETCH_ASSOC);

        $feeStatement->execute([':student_id' => $studentId]);
        $fees = $feeStatement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($fees as &$fee) {
            $fee['fee_id'] = (int) $fee['fee_id'];
            $fee['amount'] = (float) $fee['amount'];
            $fee['paid_amount'] = max(0, (float) $fee['paid_amount']);
            $fee['amount_due'] = max(0, $fee['amount'] - $fee['paid_amount']);
            $fee['status'] = $fee['fee_status'] === 'CANCELLED'
                ? 'CANCELLED'
                : ($fee['amount_due'] <= 0
                    ? 'PAID'
                    : ($fee['paid_amount'] > 0 ? 'PARTIAL' : 'PENDING'));
            unset($fee['fee_status']);
        }
        unset($fee);
        $child['fees'] = $fees;
        $child['mess_fee_statements'] = array_values(array_filter(
            $fees,
            static fn (array $fee): bool =>
                $fee['fee_type'] === 'MESS_FEE' && $fee['status'] !== 'CANCELLED',
        ));

        $messPaymentStatement->execute([
            ':payment_student_id' => $studentId,
            ':fee_student_id' => $studentId,
        ]);
        $payments = $messPaymentStatement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($payments as &$payment) {
            $payment['payment_id'] = (int) $payment['payment_id'];
            $payment['fee_id'] = (int) $payment['fee_id'];
            $payment['amount'] = (float) $payment['amount'];
            $payment['verified'] = $payment['status'] === 'SUCCESS';
        }
        unset($payment);
        $child['verified_mess_payments'] = $payments;
    }
    unset($child);

    $ward = $wards[0];
    $allocation = $ward['allocation'];
    $leaves = $ward['leaves'];
    $fees = $ward['fees'];

    respondJson([
        'status' => 'success',
        'data'   => [
            'wards'      => $wards,
            'ward'       => $ward,
            'allocation' => $allocation,
            'leaves'     => $leaves,
            'fees'       => $fees,
        ],
    ]);

} catch (Throwable $e) {
    error_log('SRMS my-ward.php error: ' . $e->getMessage());
    respondJson(['status' => 'error', 'message' => 'Unable to load ward information.'], 503);
}
