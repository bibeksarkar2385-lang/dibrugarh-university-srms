<?php
/**
 * GET /api/attendance/teaching-assignments
 *
 * Returns the authenticated faculty member's active teaching assignments.
 * Enforces: user → staff_profile → teaching_assignments chain.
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

// The HOD portal follows the manual semester-reporting workflow.
requireAnySrmsRole(['FACULTY', 'HOD', 'SYSTEM_ADMIN']);

$user = getCurrentSrmsUser();
if ($user === null || !srmsOnlineAttendanceAccessAllowed($user)) {
    srmsSessionJson(['success' => false, 'message' => 'Online attendance assignment management is unavailable in the HOD portal.'], 403);
}
$userId = $user['user_id'];
$hodDepartmentId = $user['active_portal'] === 'HOD'
    ? (int) $user['active_department_id']
    : null;

try {
    $pdo = getDatabaseConnection();

    // Step 1: Find staff profile for authenticated user
    $stmt = $pdo->prepare(
        "SELECT staff_id, employee_code, first_name, last_name, designation
         FROM staff_profiles
         WHERE user_id = :user_id AND status = 'ACTIVE'
         LIMIT 1"
    );
    $stmt->execute([':user_id' => $userId]);
    $staff = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$staff) {
        srmsSessionJson([
            'success' => false,
            'message' => 'No active faculty profile found for your account.',
        ], 403);
    }

    $staffId = (int) $staff['staff_id'];

    // Step 2: Fetch active teaching assignments with paper + department details
    $stmt = $pdo->prepare(
        "SELECT
            ta.assignment_id,
            ta.staff_id,
            ta.paper_id,
            ta.teaching_department_id,
            ta.academic_session,
            ta.program_id,
            ta.semester_number,
            ta.status,
            p.paper_code,
            p.paper_title,
            p.paper_type,
            p.credits,
            d.department_name AS teaching_department,
            d.department_code AS teaching_department_code,
            pr.program_code,
            pr.program_name
         FROM teaching_assignments ta
         JOIN papers p ON ta.paper_id = p.paper_id
         JOIN departments d ON ta.teaching_department_id = d.department_id
         JOIN programs pr ON ta.program_id = pr.program_id
         WHERE ta.staff_id = :staff_id
           AND ta.status = 'ACTIVE'
           AND p.status = 'ACTIVE'"
        . ($hodDepartmentId === null ? '' : ' AND ta.teaching_department_id = :department_id')
        . "
         ORDER BY ta.academic_session DESC, d.department_name, p.paper_code"
    );
    $assignmentParams = [':staff_id' => $staffId];
    if ($hodDepartmentId !== null) {
        $assignmentParams[':department_id'] = $hodDepartmentId;
    }
    $stmt->execute($assignmentParams);
    $assignments = $stmt->fetchAll(PDO::FETCH_ASSOC);

    srmsSessionJson([
        'success' => true,
        'data' => [
            'staff' => $staff,
            'assignments' => $assignments,
            'total' => count($assignments),
        ],
    ]);

} catch (Throwable $e) {
    error_log('SRMS teaching-assignments error: ' . $e->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Failed to load teaching assignments.',
    ], 500);
}
