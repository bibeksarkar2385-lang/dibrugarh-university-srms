<?php
/**
 * GET /api/attendance/hod-report
 *
 * Administrator view: online attendance summary for all papers in a department.
 * Query: department_id (optional for SYSTEM_ADMIN, derived from staff profile for HOD)
 *        academic_session (optional, defaults to current)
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

requireAnySrmsRole(['HOD', 'SYSTEM_ADMIN', 'VICE_CHANCELLOR', 'REGISTRAR']);

$user = getCurrentSrmsUser();
if ($user === null || !srmsOnlineAttendanceAccessAllowed($user)) {
    srmsSessionJson(['success' => false, 'message' => 'Online attendance reports are unavailable in the HOD portal.'], 403);
}
$userId = $user['user_id'];
$requestedDeptId = filter_input(INPUT_GET, 'department_id', FILTER_VALIDATE_INT);
$academicSession = trim($_GET['academic_session'] ?? '2026-2027');

try {
    $pdo = getDatabaseConnection();

    // For HOD: resolve their department from teaching assignments
    $isAdmin = in_array(
        $user['active_portal'],
        ['SYSTEM_ADMIN', 'VICE_CHANCELLOR', 'REGISTRAR'],
        true,
    );

    if (!$isAdmin) {
        $activeDepartmentId = (int) $user['active_department_id'];
        if (isset($_GET['department_id']) && $requestedDeptId === false) {
            srmsSessionJson(['success' => false, 'message' => 'A valid department_id is required.'], 400);
        }

        if ($requestedDeptId !== null && $requestedDeptId !== $activeDepartmentId) {
            srmsSessionJson(['success' => false, 'message' => 'You are not authorized for this department.'], 403);
        }

        $deptIds = [$activeDepartmentId];
    } else {
        // Admin can see any department
        if ($requestedDeptId) {
            $deptIds = [$requestedDeptId];
        } else {
            // All departments with papers
            $stmt = $pdo->query("SELECT DISTINCT department_id FROM papers WHERE status = 'ACTIVE'");
            $deptIds = array_column($stmt->fetchAll(PDO::FETCH_ASSOC), 'department_id');
        }
    }

    if (empty($deptIds)) {
        srmsSessionJson([
            'success' => true,
            'data' => ['departments' => [], 'summary' => []],
        ]);
    }

    $placeholders = implode(',', array_fill(0, count($deptIds), '?'));

    // Get paper-level attendance summary for these departments
    $sql = "SELECT
                p.paper_id, p.paper_code, p.paper_title,
                d.department_id, d.department_name,
                pr.program_code, pr.program_name,
                p.semester_number,
                CONCAT(sp.first_name, ' ', COALESCE(sp.last_name, '')) AS faculty_name,
                sp.designation AS faculty_designation,
                (SELECT COUNT(*) FROM paper_enrolments pe WHERE pe.paper_id = p.paper_id AND pe.academic_session = ? AND pe.status = 'ACTIVE') AS enrolled_count,
                (SELECT COUNT(*) FROM class_sessions cs WHERE cs.assignment_id = ta.assignment_id AND cs.status != 'CANCELLED') AS session_count,
                (SELECT ROUND(
                    AVG(CASE WHEN ca2.attendance_status IN ('PRESENT','LATE') THEN 100.0 ELSE 0 END), 1
                ) FROM class_attendance ca2
                  JOIN class_sessions cs2 ON ca2.session_id = cs2.session_id
                  WHERE cs2.assignment_id = ta.assignment_id
                ) AS avg_attendance
            FROM teaching_assignments ta
            JOIN papers p ON ta.paper_id = p.paper_id
            JOIN departments d ON ta.teaching_department_id = d.department_id
            JOIN programs pr ON ta.program_id = pr.program_id
            JOIN staff_profiles sp ON ta.staff_id = sp.staff_id
            WHERE ta.teaching_department_id IN ({$placeholders})
              AND ta.academic_session = ?
              AND ta.status = 'ACTIVE'
              AND p.status = 'ACTIVE'
            ORDER BY d.department_name, p.paper_code";

    $params = [$academicSession, ...$deptIds, $academicSession];

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $papers = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Group by department
    $grouped = [];
    foreach ($papers as $paper) {
        $deptName = $paper['department_name'];
        if (!isset($grouped[$deptName])) {
            $grouped[$deptName] = [
                'department_id' => $paper['department_id'],
                'department_name' => $deptName,
                'papers' => [],
            ];
        }
        $grouped[$deptName]['papers'][] = $paper;
    }

    srmsSessionJson([
        'success' => true,
        'data' => [
            'departments' => array_values($grouped),
            'academic_session' => $academicSession,
        ],
    ]);

} catch (Throwable $e) {
    error_log('SRMS HOD report error: ' . $e->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Failed to generate HOD report.',
    ], 500);
}
