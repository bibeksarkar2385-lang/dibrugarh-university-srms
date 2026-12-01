<?php
/**
 * GET /api/attendance/report
 *
 * Attendance summary/percentage report for a teaching assignment.
 *
 * Query params:
 *   assignment_id  (required)  — the teaching assignment
 *
 * Returns per-student attendance percentages across all sessions.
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
    srmsSessionJson(['success' => false, 'message' => 'Online attendance reports are unavailable in the HOD portal.'], 403);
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

    // Verify ownership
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
    $assignmentParams = [':assignment_id' => $assignmentId, ':user_id' => $userId];
    if ($hodDepartmentId !== null) {
        $assignmentParams[':department_id'] = $hodDepartmentId;
    }
    $stmt->execute($assignmentParams);
    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$assignment) {
        srmsSessionJson(['success' => false, 'message' => 'Not authorized for this assignment.'], 403);
    }

    $paperId = (int) $assignment['paper_id'];
    $academicSession = $assignment['academic_session'];

    // Count total completed sessions
    $studentDepartmentFilter = $hodDepartmentId === null
        ? ''
        : ' AND dep.department_id = :department_id';
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS total_sessions
         FROM class_sessions
         WHERE assignment_id = :assignment_id
           AND status IN ('COMPLETED', 'SCHEDULED', 'IN_PROGRESS')"
    );
    $stmt->execute([':assignment_id' => $assignmentId]);
    $totalSessions = (int) $stmt->fetchColumn();

    // Per-student attendance stats
    $stmt = $pdo->prepare(
        "SELECT
            s.student_id,
            s.registration_no,
            s.roll_no,
            CONCAT(s.first_name, COALESCE(CONCAT(' ', s.middle_name), ''), ' ', COALESCE(s.last_name, '')) AS full_name,
            pr.program_code,
            dep.department_name AS student_department,
            COALESCE(att.total_present, 0) AS total_present,
            COALESCE(att.total_absent, 0) AS total_absent,
            COALESCE(att.total_late, 0) AS total_late,
            COALESCE(att.total_excused, 0) AS total_excused,
            COALESCE(att.total_marked, 0) AS total_marked,
            CASE
                WHEN COALESCE(att.total_marked, 0) = 0 THEN 0
                ELSE ROUND(
                    (COALESCE(att.total_present, 0) + COALESCE(att.total_late, 0)) * 100.0
                    / att.total_marked,
                    1
                )
            END AS attendance_percentage
         FROM paper_enrolments pe
         JOIN students s ON pe.student_id = s.student_id
         JOIN programs pr ON pe.program_id = pr.program_id
         JOIN departments dep ON pr.department_id = dep.department_id
         LEFT JOIN (
            SELECT
                ca.student_id,
                COUNT(*) AS total_marked,
                SUM(ca.attendance_status = 'PRESENT') AS total_present,
                SUM(ca.attendance_status = 'ABSENT') AS total_absent,
                SUM(ca.attendance_status = 'LATE') AS total_late,
                SUM(ca.attendance_status = 'EXCUSED') AS total_excused
            FROM class_attendance ca
            JOIN class_sessions cs ON ca.session_id = cs.session_id
            WHERE cs.assignment_id = :assignment_id
            GROUP BY ca.student_id
         ) att ON att.student_id = s.student_id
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
        ':assignment_id' => $assignmentId,
        ':paper_id' => $paperId,
        ':academic_session' => $academicSession,
    ];
    if ($hodDepartmentId !== null) {
        $studentParams[':department_id'] = $hodDepartmentId;
    }
    $stmt->execute($studentParams);
    $report = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Overall stats
    $totalEnrolled = count($report);
    $avgAttendance = 0;
    if ($totalEnrolled > 0) {
        $sumPct = array_sum(array_column($report, 'attendance_percentage'));
        $avgAttendance = round($sumPct / $totalEnrolled, 1);
    }

    srmsSessionJson([
        'success' => true,
        'data' => [
            'assignment' => $assignment,
            'total_sessions' => $totalSessions,
            'total_enrolled' => $totalEnrolled,
            'average_attendance' => $avgAttendance,
            'students' => $report,
        ],
    ]);

} catch (Throwable $e) {
    error_log('SRMS attendance report error: ' . $e->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Failed to generate attendance report.',
    ], 500);
}
