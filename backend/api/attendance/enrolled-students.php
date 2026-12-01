<?php
/**
 * GET /api/attendance/enrolled-students?assignment_id=X
 *
 * Returns students enrolled in the paper linked to a teaching assignment.
 * Enforces: user → staff → assignment → paper → enrolled students chain.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/academic_attendance_access.php';

srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['FACULTY', 'HOD', 'SYSTEM_ADMIN']);

$user = getCurrentSrmsUser();
if ($user === null || !srmsOnlineAttendanceAccessAllowed($user)) {
    srmsSessionJson(['success' => false, 'message' => 'Online attendance rosters are unavailable in the HOD portal.'], 403);
}
$userId = $user['user_id'];
$hodDepartmentId = $user['active_portal'] === 'HOD'
    ? (int) $user['active_department_id']
    : null;
$assignmentId = filter_input(INPUT_GET, 'assignment_id', FILTER_VALIDATE_INT);

if (!$assignmentId) {
    srmsSessionJson(['success' => false, 'message' => 'assignment_id is required.'], 400);
}

try {
    $pdo = getDatabaseConnection();

    // Verify user → staff → assignment chain
    $stmt = $pdo->prepare(
        "SELECT ta.assignment_id, ta.paper_id, ta.academic_session,
                ta.teaching_department_id, ta.program_id, ta.semester_number,
                p.paper_code, p.paper_title,
                d.department_name AS teaching_department
         FROM teaching_assignments ta
         JOIN staff_profiles sp ON ta.staff_id = sp.staff_id
         JOIN papers p ON ta.paper_id = p.paper_id
         JOIN departments d ON ta.teaching_department_id = d.department_id
         WHERE ta.assignment_id = :assignment_id
           AND sp.user_id = :user_id
           AND sp.status = 'ACTIVE'
           AND ta.status = 'ACTIVE'"
        . ($hodDepartmentId === null ? '' : ' AND ta.teaching_department_id = :department_id')
        . "
         LIMIT 1"
    );
    $assignmentParams = [
        ':assignment_id' => $assignmentId,
        ':user_id' => $userId,
    ];
    if ($hodDepartmentId !== null) {
        $assignmentParams[':department_id'] = $hodDepartmentId;
    }
    $stmt->execute($assignmentParams);
    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$assignment) {
        srmsSessionJson([
            'success' => false,
            'message' => 'You are not authorized for this teaching assignment.',
        ], 403);
    }

    $paperId = (int) $assignment['paper_id'];
    $academicSession = $assignment['academic_session'];

    // Fetch enrolled students for this paper + session
    $studentDepartmentFilter = $hodDepartmentId === null
        ? ''
        : ' AND dep.department_id = :department_id';
    $stmt = $pdo->prepare(
        "SELECT
            s.student_id,
            s.registration_no,
            s.roll_no,
            s.first_name,
            s.middle_name,
            s.last_name,
            s.email,
            s.phone,
            s.student_status,
            pe.enrolment_id,
            pe.status AS enrolment_status,
            pr.program_code,
            pr.program_name,
            dep.department_name AS student_department
         FROM paper_enrolments pe
         JOIN students s ON pe.student_id = s.student_id
         JOIN programs pr ON pe.program_id = pr.program_id
         JOIN departments dep ON pr.department_id = dep.department_id
         WHERE pe.paper_id = :paper_id
           AND pe.academic_session = :academic_session
           AND pe.status = 'ACTIVE'
           AND s.student_status = 'ACTIVE'
           AND s.program_id = pe.program_id"
        . $studentDepartmentFilter
        . "
         ORDER BY s.roll_no, s.last_name, s.first_name"
    );
    $studentParams = [
        ':paper_id' => $paperId,
        ':academic_session' => $academicSession,
    ];
    if ($hodDepartmentId !== null) {
        $studentParams[':department_id'] = $hodDepartmentId;
    }
    $stmt->execute($studentParams);
    $students = $stmt->fetchAll(PDO::FETCH_ASSOC);

    srmsSessionJson([
        'success' => true,
        'data' => [
            'assignment' => $assignment,
            'students' => $students,
            'total' => count($students),
        ],
    ]);

} catch (Throwable $e) {
    error_log('SRMS enrolled-students error: ' . $e->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Failed to load enrolled students.',
    ], 500);
}
