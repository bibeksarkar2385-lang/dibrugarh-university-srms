<?php
/**
 * GET/POST /api/attendance/class-sessions
 *
 * GET  ?assignment_id=X           → list class sessions for an assignment
 * POST { assignment_id, session_date, start_time, end_time, location, class_type }
 *                                  → create a new class session
 *
 * Enforces: user → staff → assignment ownership.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/academic_attendance_access.php';

srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

requireAnySrmsRole(['FACULTY', 'HOD', 'SYSTEM_ADMIN']);

$user = getCurrentSrmsUser();
if ($user === null || !srmsOnlineAttendanceAccessAllowed($user)) {
    srmsSessionJson(['success' => false, 'message' => 'Online attendance session management is unavailable in the HOD portal.'], 403);
}
$userId = $user['user_id'];
$hodDepartmentId = $user['active_portal'] === 'HOD'
    ? (int) $user['active_department_id']
    : null;

try {
    $pdo = getDatabaseConnection();

    // ── Helper: verify assignment belongs to this user ──
    $verifyStmt = $pdo->prepare(
        "SELECT ta.assignment_id, ta.paper_id, ta.teaching_department_id,
                ta.academic_session, ta.program_id, ta.semester_number
         FROM teaching_assignments ta
         JOIN staff_profiles sp ON ta.staff_id = sp.staff_id
         WHERE ta.assignment_id = :assignment_id
           AND sp.user_id = :user_id
           AND sp.status = 'ACTIVE'
           AND ta.status = 'ACTIVE'"
        . ($hodDepartmentId === null ? '' : ' AND ta.teaching_department_id = :department_id')
        . "
         LIMIT 1"
    );

    // ══════════ GET: list sessions ══════════
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $assignmentId = filter_input(INPUT_GET, 'assignment_id', FILTER_VALIDATE_INT);

        if (!$assignmentId) {
            srmsSessionJson(['success' => false, 'message' => 'assignment_id is required.'], 400);
        }

        $verifyParams = [':assignment_id' => $assignmentId, ':user_id' => $userId];
        if ($hodDepartmentId !== null) {
            $verifyParams[':department_id'] = $hodDepartmentId;
        }
        $verifyStmt->execute($verifyParams);
        if (!$verifyStmt->fetch()) {
            srmsSessionJson(['success' => false, 'message' => 'Not authorized for this assignment.'], 403);
        }

        $stmt = $pdo->prepare(
            "SELECT cs.session_id, cs.assignment_id, cs.paper_id,
                    cs.session_date, cs.start_time, cs.end_time,
                    cs.location, cs.class_type, cs.status,
                    cs.created_at,
                    p.paper_code, p.paper_title,
                    (SELECT COUNT(*) FROM class_attendance ca WHERE ca.session_id = cs.session_id) AS total_marked,
                    (SELECT COUNT(*) FROM class_attendance ca WHERE ca.session_id = cs.session_id AND ca.attendance_status = 'PRESENT') AS total_present
             FROM class_sessions cs
             JOIN papers p ON cs.paper_id = p.paper_id
             WHERE cs.assignment_id = :assignment_id
             ORDER BY cs.session_date DESC, cs.start_time DESC"
        );
        $stmt->execute([':assignment_id' => $assignmentId]);
        $sessions = $stmt->fetchAll(PDO::FETCH_ASSOC);

        srmsSessionJson([
            'success' => true,
            'data' => ['sessions' => $sessions, 'total' => count($sessions)],
        ]);
    }

    // ══════════ POST: create session ══════════
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requireSrmsCsrfToken();

        $body = json_decode(file_get_contents('php://input'), true);
        if (!$body) {
            srmsSessionJson(['success' => false, 'message' => 'Invalid request body.'], 400);
        }

        $assignmentId = filter_var($body['assignment_id'] ?? null, FILTER_VALIDATE_INT);
        $sessionDate  = trim($body['session_date'] ?? '');
        $startTime    = trim($body['start_time'] ?? '');
        $endTime      = trim($body['end_time'] ?? '');
        $location     = trim($body['location'] ?? '');
        $classType    = trim($body['class_type'] ?? 'LECTURE');

        if (!$assignmentId || !$sessionDate || !$startTime || !$endTime) {
            srmsSessionJson([
                'success' => false,
                'message' => 'assignment_id, session_date, start_time and end_time are required.',
            ], 400);
        }

        // Validate date format
        $dateObj = DateTime::createFromFormat('Y-m-d', $sessionDate);
        if (!$dateObj || $dateObj->format('Y-m-d') !== $sessionDate) {
            srmsSessionJson(['success' => false, 'message' => 'Invalid date format. Use YYYY-MM-DD.'], 400);
        }

        // Validate class_type
        $validTypes = ['LECTURE', 'TUTORIAL', 'PRACTICAL', 'OTHER'];
        if (!in_array($classType, $validTypes, true)) {
            $classType = 'LECTURE';
        }

        // Verify ownership
        $verifyParams = [':assignment_id' => $assignmentId, ':user_id' => $userId];
        if ($hodDepartmentId !== null) {
            $verifyParams[':department_id'] = $hodDepartmentId;
        }
        $verifyStmt->execute($verifyParams);
        $assignment = $verifyStmt->fetch(PDO::FETCH_ASSOC);
        if (!$assignment) {
            srmsSessionJson(['success' => false, 'message' => 'Not authorized for this assignment.'], 403);
        }

        $paperId = (int) $assignment['paper_id'];

        // Create session
        $stmt = $pdo->prepare(
            "INSERT INTO class_sessions
                (assignment_id, paper_id, session_date, start_time, end_time, location, class_type, status)
             VALUES
                (:assignment_id, :paper_id, :session_date, :start_time, :end_time, :location, :class_type, 'SCHEDULED')"
        );
        $stmt->execute([
            ':assignment_id' => $assignmentId,
            ':paper_id' => $paperId,
            ':session_date' => $sessionDate,
            ':start_time' => $startTime,
            ':end_time' => $endTime,
            ':location' => $location ?: null,
            ':class_type' => $classType,
        ]);

        $sessionId = (int) $pdo->lastInsertId();

        srmsSessionJson([
            'success' => true,
            'message' => 'Class session created.',
            'data' => ['session_id' => $sessionId],
        ], 201);
    }

    srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);

} catch (Throwable $e) {
    error_log('SRMS class-sessions error: ' . $e->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Failed to process class session request.',
    ], 500);
}
