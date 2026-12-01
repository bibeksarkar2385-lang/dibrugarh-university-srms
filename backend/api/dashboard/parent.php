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
requireSrmsRole('PARENT');
require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();
    $userId = (int) ($_SESSION['user_id'] ?? 0);

    $parentStatement = $pdo->prepare(
        "SELECT parent_id, parent_name
         FROM parents
         WHERE user_id = :user_id
           AND status = 'ACTIVE'
         LIMIT 1"
    );
    $parentStatement->execute([':user_id' => $userId]);
    $parent = $parentStatement->fetch();

    if (!$parent) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => 'No active parent profile is linked to this account.',
        ]);
        exit();
    }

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
                admission.admission_status,
                admission.verification_status,
                admission.allocation_status,
                admission.verification_reason,
                admission.admission_code AS provisional_admission_id,
                admission.admission_year,
                admission.hostel_code AS selected_hostel_code,
                application.status AS application_status,
                preferred_hostel.hostel_code AS preferred_hostel_code,
                preferred_hostel.hostel_name AS preferred_hostel_name,
                residence.hostel_name,
                residence.block_name,
                residence.room_number,
                latest_result.sgpa,
                latest_result.cgpa,
                latest_semester.semester_number,
                latest_semester.academic_year,
                (
                    SELECT COALESCE(SUM(GREATEST(
                        fee.amount - GREATEST(COALESCE((
                            SELECT SUM(CASE
                                WHEN payment.status = 'SUCCESS' THEN payment.amount
                                WHEN payment.status = 'REFUNDED' THEN -payment.amount
                                ELSE 0
                            END)
                            FROM payments payment
                            WHERE payment.fee_id = fee.fee_id
                        ), 0), 0),
                        0
                    )), 0)
                    FROM fees fee
                    WHERE fee.student_id = s.student_id
                      AND fee.status <> 'CANCELLED'
                ) AS outstanding_amount,
                (
                    SELECT COUNT(*)
                    FROM leave_requests leave_request
                    WHERE leave_request.student_id = s.student_id
                      AND leave_request.status = 'PENDING'
                ) AS pending_leave_requests,
                (
                    SELECT COUNT(*)
                    FROM complaints complaint
                    WHERE complaint.student_id = s.student_id
                      AND complaint.status IN ('OPEN', 'ASSIGNED', 'IN_PROGRESS')
                ) AS active_complaints
         FROM parent_student_relationships relationship
         INNER JOIN students s ON s.student_id = relationship.student_id
         INNER JOIN programs p ON p.program_id = s.program_id
         INNER JOIN departments d ON d.department_id = p.department_id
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
         WHERE relationship.parent_id = :parent_id
         ORDER BY s.first_name, s.last_name"
    );
    $studentStatement->execute([':parent_id' => (int) $parent['parent_id']]);
    $students = $studentStatement->fetchAll();

    $leaveStatement = $pdo->prepare(
        "SELECT leave_request.leave_id,
                leave_request.student_id,
                CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name,
                leave_request.start_date,
                leave_request.end_date,
                leave_request.status,
                leave_request.reason,
                leave_request.remarks
         FROM parent_student_relationships relationship
         INNER JOIN leave_requests leave_request ON leave_request.student_id = relationship.student_id
         INNER JOIN students student ON student.student_id = leave_request.student_id
         WHERE relationship.parent_id = :parent_id
         ORDER BY leave_request.application_date DESC, leave_request.leave_id DESC
         LIMIT 8"
    );
    $leaveStatement->execute([':parent_id' => (int) $parent['parent_id']]);
    $leaves = $leaveStatement->fetchAll();

    foreach ($students as &$student) {
        $student['student_id'] = (int) $student['student_id'];
        $student['sgpa'] = $student['sgpa'] === null ? null : (float) $student['sgpa'];
        $student['cgpa'] = $student['cgpa'] === null ? null : (float) $student['cgpa'];
        $student['semester_number'] = $student['semester_number'] === null
            ? null
            : (int) $student['semester_number'];
        $student['photo_url'] = null;
        $student['admission_year'] = $student['admission_year'] === null
            ? null
            : (int) $student['admission_year'];
        $student['outstanding_amount'] = (float) $student['outstanding_amount'];
        $student['pending_leave_requests'] = (int) $student['pending_leave_requests'];
        $student['active_complaints'] = (int) $student['active_complaints'];
    }
    unset($student);

    foreach ($leaves as &$leave) {
        $leave['leave_id'] = (int) $leave['leave_id'];
        $leave['student_id'] = (int) $leave['student_id'];
    }
    unset($leave);

    echo json_encode([
        'status' => 'success',
        'data' => [
            'parent_name' => $parent['parent_name'],
            'students' => $students,
            'recent_leaves' => $leaves,
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS parent dashboard failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load parent dashboard data from the database.',
    ]);
}
