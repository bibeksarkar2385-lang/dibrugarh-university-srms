<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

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

requireSrmsRole('VICE_CHANCELLOR');
$user = getCurrentSrmsUser();
if ($user === null || ($user['active_portal'] ?? null) !== 'VICE_CHANCELLOR') {
    srmsSessionJson(['success' => false, 'message' => 'An active VC portal session is required.'], 403);
}

$studentIdInput = $_GET['student_id'] ?? null;
$studentId = is_string($studentIdInput)
    ? filter_var($studentIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
if (!is_int($studentId)) {
    srmsSessionJson(['success' => false, 'message' => 'A valid student_id is required.'], 400);
}

try {
    $pdo = getDatabaseConnection();
    $studentStatement = $pdo->prepare(
        "SELECT student.student_id,
                TRIM(CONCAT_WS(' ', student.first_name, NULLIF(student.middle_name, ''), student.last_name)) AS student_name,
                student.registration_no, student.roll_no, student.gender,
                student.email, student.phone, student.student_status,
                program.program_name, department.department_name,
                (SELECT enrolment.academic_session
                 FROM student_session_enrolments enrolment
                 WHERE enrolment.student_id = student.student_id
                 ORDER BY COALESCE(enrolment.start_date, '1000-01-01') DESC, enrolment.enrolment_id DESC
                 LIMIT 1) AS academic_session
         FROM students student
         LEFT JOIN programs program ON program.program_id = student.program_id
         LEFT JOIN departments department ON department.department_id = program.department_id
         WHERE student.student_id = :student_id
         LIMIT 1"
    );
    $studentStatement->execute([':student_id' => $studentId]);
    $student = $studentStatement->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        srmsSessionJson(['success' => false, 'message' => 'Student record not found.'], 404);
    }
    $student['student_id'] = (int) $student['student_id'];
    $student['photo_url'] = null;

    $admissionStatement = $pdo->prepare(
        "SELECT admission.admission_id, admission.admission_code,
                admission.admission_year, admission.semester_number,
                admission.admission_status, admission.registration_status,
                admission.verification_status, admission.verification_reason,
                admission.allocation_status, admission.hostel_code,
                hostel.hostel_name,
                (SELECT application.preferred_hostel_id
                 FROM hostel_applications application
                 WHERE application.student_id = admission.student_id
                 ORDER BY application.application_id DESC
                 LIMIT 1) AS hostel_unit_id,
                (SELECT preferred_hostel.hostel_code
                 FROM hostel_applications application
                 INNER JOIN hostels preferred_hostel
                   ON preferred_hostel.hostel_id = application.preferred_hostel_id
                 WHERE application.student_id = admission.student_id
                 ORDER BY application.application_id DESC
                 LIMIT 1) AS preferred_hostel_code,
                (SELECT preferred_hostel.hostel_name
                 FROM hostel_applications application
                 INNER JOIN hostels preferred_hostel
                   ON preferred_hostel.hostel_id = application.preferred_hostel_id
                 WHERE application.student_id = admission.student_id
                 ORDER BY application.application_id DESC
                 LIMIT 1) AS preferred_hostel_name,
                (SELECT application.status
                 FROM hostel_applications application
                 WHERE application.student_id = admission.student_id
                 ORDER BY application.application_id DESC
                 LIMIT 1) AS application_status
         FROM student_admissions admission
         LEFT JOIN hostels hostel ON hostel.hostel_code = admission.hostel_code
         WHERE admission.student_id = :student_id
         ORDER BY admission.admission_id DESC
         LIMIT 1"
    );
    $admissionStatement->execute([':student_id' => $studentId]);
    $admission = $admissionStatement->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($admission !== null) {
        $admission['admission_id'] = (int) $admission['admission_id'];
        $admission['admission_year'] = (int) $admission['admission_year'];
        $admission['semester_number'] = (int) $admission['semester_number'];
        $admission['hostel_unit_id'] = $admission['hostel_unit_id'] === null
            ? null
            : (int) $admission['hostel_unit_id'];
    }

    $guardianStatement = $pdo->prepare(
        "SELECT parent.parent_name, relationship.relationship_type,
                parent.phone, parent.email, parent.status AS parent_status,
                relationship.is_primary_contact
         FROM parent_student_relationships relationship
         INNER JOIN parents parent ON parent.parent_id = relationship.parent_id
         WHERE relationship.student_id = :student_id
         ORDER BY relationship.is_primary_contact DESC, relationship.relationship_id"
    );
    $guardianStatement->execute([':student_id' => $studentId]);
    $guardians = $guardianStatement->fetchAll(PDO::FETCH_ASSOC);

    $historyStatement = $pdo->prepare(
        "SELECT admission.admission_code, history.event_type, history.created_at
         FROM student_admission_history history
         INNER JOIN student_admissions admission ON admission.admission_id = history.admission_id
         WHERE admission.student_id = :student_id
         ORDER BY history.created_at DESC, history.history_id DESC
         LIMIT 20"
    );
    $historyStatement->execute([':student_id' => $studentId]);
    $admissionHistory = $historyStatement->fetchAll(PDO::FETCH_ASSOC);

    $gateStatement = $pdo->prepare(
        "SELECT gate.entry_time, gate.exit_time, gate.status, gate.purpose,
                hostel.hostel_code, hostel.hostel_name
         FROM gate_entry_exit gate
         LEFT JOIN hostels hostel ON hostel.hostel_id = gate.hostel_id
         WHERE gate.student_id = :student_id
         ORDER BY COALESCE(gate.exit_time, gate.entry_time, gate.created_at) DESC,
                  gate.gate_log_id DESC
         LIMIT 10"
    );
    $gateStatement->execute([':student_id' => $studentId]);
    $gateMovements = $gateStatement->fetchAll(PDO::FETCH_ASSOC);

    $allocationStatement = $pdo->prepare(
        "SELECT allocation.allocation_id, allocation.allocation_status,
                allocation.allocation_start_date, allocation.allocation_end_date,
                allocation.bed_number, hostel.hostel_code, hostel.hostel_name,
                floor.floor_name, room.room_number
         FROM room_allocations allocation
         LEFT JOIN hostels hostel ON hostel.hostel_id = allocation.hostel_id
         LEFT JOIN floors floor ON floor.floor_id = allocation.floor_id
         LEFT JOIN rooms room ON room.room_id = allocation.room_id
         WHERE allocation.student_id = :student_id
         ORDER BY
             CASE
                 WHEN allocation.allocation_status = 'ACTIVE'
                  AND allocation.allocation_start_date <= CURRENT_DATE
                  AND (allocation.allocation_end_date IS NULL OR allocation.allocation_end_date >= CURRENT_DATE)
                 THEN 0 ELSE 1
             END,
             allocation.allocation_id DESC
         LIMIT 1"
    );
    $allocationStatement->execute([':student_id' => $studentId]);
    $allocation = $allocationStatement->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($allocation !== null) {
        $allocation['allocation_id'] = (int) $allocation['allocation_id'];
        $allocation['is_current'] = $allocation['allocation_status'] === 'ACTIVE'
            && $allocation['allocation_start_date'] <= date('Y-m-d')
            && ($allocation['allocation_end_date'] === null || $allocation['allocation_end_date'] >= date('Y-m-d'));
    }

    $feeStatement = $pdo->prepare(
        "SELECT fee.fee_id, fee.fee_type, fee.academic_year, fee.description,
                fee.amount, fee.due_date, fee.status,
                COALESCE(payment_totals.paid_amount, 0) AS paid_amount
         FROM fees fee
         LEFT JOIN (
             SELECT payment.fee_id,
                    SUM(CASE
                        WHEN payment.status = 'SUCCESS' THEN payment.amount
                        WHEN payment.status = 'REFUNDED' THEN -payment.amount
                        ELSE 0
                    END) AS paid_amount
             FROM payments payment
             WHERE payment.student_id = :payment_student_id
             GROUP BY payment.fee_id
         ) payment_totals ON payment_totals.fee_id = fee.fee_id
         WHERE fee.student_id = :fee_student_id
         ORDER BY fee.due_date IS NULL, fee.due_date, fee.fee_id DESC"
    );
    $feeStatement->execute([
        ':payment_student_id' => $studentId,
        ':fee_student_id' => $studentId,
    ]);
    $fees = $feeStatement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($fees as &$fee) {
        $fee['fee_id'] = (int) $fee['fee_id'];
        $fee['amount'] = (float) $fee['amount'];
        $fee['paid_amount'] = max(0, (float) $fee['paid_amount']);
        $fee['amount_due'] = max(0, $fee['amount'] - $fee['paid_amount']);
        if ($fee['status'] !== 'CANCELLED') {
            $fee['status'] = $fee['amount_due'] <= 0
                ? 'PAID'
                : ($fee['paid_amount'] > 0 ? 'PARTIAL' : 'PENDING');
        }
    }
    unset($fee);

    $parentStatement = $pdo->prepare(
        "SELECT CASE
             WHEN EXISTS (
                 SELECT 1
                 FROM parent_student_relationships relationship
                 INNER JOIN parents parent ON parent.parent_id = relationship.parent_id
                 INNER JOIN users parent_user ON parent_user.user_id = parent.user_id
                 WHERE relationship.student_id = :student_id
                   AND parent.status = 'ACTIVE'
                   AND parent_user.is_active = 1
             ) THEN 'ACTIVE'
             WHEN EXISTS (
                 SELECT 1 FROM parent_student_relationships relationship
                 WHERE relationship.student_id = :student_id_again
             ) THEN 'LINKED_INACTIVE'
             ELSE 'NOT_LINKED'
         END"
    );
    $parentStatement->execute([
        ':student_id' => $studentId,
        ':student_id_again' => $studentId,
    ]);
    $parentAccountStatus = (string) $parentStatement->fetchColumn();

    srmsSessionJson([
        'success' => true,
        'data' => [
            'student' => $student,
            'admission' => $admission,
            'allocation' => $allocation,
            'guardians' => $guardians,
            'admission_history' => $admissionHistory,
            'gate_movements' => $gateMovements,
            'room_allocation_status' => $allocation['allocation_status'] ?? (
                $admission !== null && $admission['admission_status'] === 'CONFIRMED'
                    ? 'PENDING'
                    : 'NOT_ALLOCATED'
            ),
            'parent_account_status' => $parentAccountStatus,
            'fees' => $fees,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS VC student inspection failed: ' . $exception->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Unable to load this student record.',
    ], 503);
}
