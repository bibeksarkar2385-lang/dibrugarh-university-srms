<?php
/**
 * GET/POST /api/attendance/record
 *
 * GET  ?session_id=X              → get attendance records for a class session
 * POST { session_id, attendance: [ { student_id, status, remarks } ] }
 *                                  → save/update attendance (transactional)
 *
 * Authorization chain:
 *   user → staff_profile → teaching_assignment → class_session → paper → enrolled students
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
    srmsSessionJson(['success' => false, 'message' => 'Online attendance marking is unavailable in the HOD portal.'], 403);
}
$userId = $user['user_id'];
$hodDepartmentId = $user['active_portal'] === 'HOD'
    ? (int) $user['active_department_id']
    : null;

try {
    $pdo = getDatabaseConnection();

    /**
     * Verify session belongs to the authenticated faculty.
     * Returns assignment + session details or null.
     */
    function verifySessionOwnership(
        PDO $pdo,
        int $sessionId,
        int $userId,
        ?int $departmentId = null,
    ): ?array
    {
        $stmt = $pdo->prepare(
            "SELECT cs.session_id, cs.assignment_id, cs.paper_id,
                    cs.session_date, cs.start_time, cs.end_time,
                    cs.location, cs.class_type, cs.status AS session_status,
                    ta.academic_session, ta.staff_id,
                    p.paper_code, p.paper_title
             FROM class_sessions cs
             JOIN teaching_assignments ta ON cs.assignment_id = ta.assignment_id
             JOIN staff_profiles sp ON ta.staff_id = sp.staff_id
             JOIN papers p ON cs.paper_id = p.paper_id
             WHERE cs.session_id = :session_id
               AND sp.user_id = :user_id
               AND sp.status = 'ACTIVE'
               AND ta.status = 'ACTIVE'"
            . ($departmentId === null ? '' : ' AND ta.teaching_department_id = :department_id')
            . "
             LIMIT 1"
        );
        $params = [':session_id' => $sessionId, ':user_id' => $userId];
        if ($departmentId !== null) {
            $params[':department_id'] = $departmentId;
        }
        $stmt->execute($params);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    // ══════════ GET: get attendance for a session ══════════
    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $sessionId = filter_input(INPUT_GET, 'session_id', FILTER_VALIDATE_INT);

        if (!$sessionId) {
            srmsSessionJson(['success' => false, 'message' => 'session_id is required.'], 400);
        }

        $session = verifySessionOwnership($pdo, $sessionId, $userId, $hodDepartmentId);
        if (!$session) {
            srmsSessionJson(['success' => false, 'message' => 'Not authorized for this class session.'], 403);
        }

        $paperId = (int) $session['paper_id'];
        $academicSession = $session['academic_session'];

        // Get all enrolled students + their attendance status (LEFT JOIN)
        $stmt = $pdo->prepare(
            "SELECT
                s.student_id,
                s.registration_no,
                s.roll_no,
                CONCAT(s.first_name, COALESCE(CONCAT(' ', s.middle_name), ''), ' ', COALESCE(s.last_name, '')) AS full_name,
                pr.program_code,
                dep.department_name AS student_department,
                pe.enrolment_id,
                ca.attendance_id,
                ca.attendance_status,
                ca.remarks
             FROM paper_enrolments pe
             JOIN students s ON pe.student_id = s.student_id
             JOIN programs pr ON pe.program_id = pr.program_id
             JOIN departments dep ON pr.department_id = dep.department_id
             LEFT JOIN class_attendance ca ON ca.session_id = :session_id AND ca.student_id = s.student_id
             WHERE pe.paper_id = :paper_id
               AND pe.academic_session = :academic_session
               AND pe.status = 'ACTIVE'
               AND s.student_status = 'ACTIVE'
             ORDER BY s.roll_no, s.last_name, s.first_name"
        );
        $stmt->execute([
            ':session_id' => $sessionId,
            ':paper_id' => $paperId,
            ':academic_session' => $academicSession,
        ]);
        $records = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Summary counts
        $summary = ['total' => 0, 'present' => 0, 'absent' => 0, 'late' => 0, 'excused' => 0, 'unmarked' => 0];
        foreach ($records as $r) {
            $summary['total']++;
            $status = $r['attendance_status'];
            if ($status === null) {
                $summary['unmarked']++;
            } elseif (isset($summary[strtolower($status)])) {
                $summary[strtolower($status)]++;
            }
        }

        srmsSessionJson([
            'success' => true,
            'data' => [
                'session' => $session,
                'records' => $records,
                'summary' => $summary,
            ],
        ]);
    }

    // ══════════ POST: save attendance ══════════
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        requireSrmsCsrfToken();

        $body = json_decode(file_get_contents('php://input'), true);
        if (!$body) {
            srmsSessionJson(['success' => false, 'message' => 'Invalid request body.'], 400);
        }

        $sessionId = filter_var($body['session_id'] ?? null, FILTER_VALIDATE_INT);
        $attendanceData = $body['attendance'] ?? [];

        if (!$sessionId || !is_array($attendanceData) || empty($attendanceData)) {
            srmsSessionJson([
                'success' => false,
                'message' => 'session_id and attendance array are required.',
            ], 400);
        }

        $session = verifySessionOwnership($pdo, $sessionId, $userId, $hodDepartmentId);
        if (!$session) {
            srmsSessionJson(['success' => false, 'message' => 'Not authorized for this class session.'], 403);
        }

        if ($session['session_status'] === 'CANCELLED') {
            srmsSessionJson(['success' => false, 'message' => 'Cannot record attendance for a cancelled session.'], 400);
        }

        $paperId = (int) $session['paper_id'];
        $academicSession = $session['academic_session'];

        // Build set of enrolled student IDs for validation
        $studentDepartmentFilter = $hodDepartmentId === null
            ? ''
            : ' AND student_program.department_id = :department_id';
        $enrolledStmt = $pdo->prepare(
            "SELECT pe.student_id
             FROM paper_enrolments pe
             JOIN students s ON pe.student_id = s.student_id
             JOIN programs student_program ON student_program.program_id = s.program_id
             WHERE pe.paper_id = :paper_id
               AND pe.academic_session = :academic_session
               AND pe.status = 'ACTIVE'
               AND s.student_status = 'ACTIVE'
               AND pe.program_id = s.program_id"
            . $studentDepartmentFilter
        );
        $enrolledParams = [':paper_id' => $paperId, ':academic_session' => $academicSession];
        if ($hodDepartmentId !== null) {
            $enrolledParams[':department_id'] = $hodDepartmentId;
        }
        $enrolledStmt->execute($enrolledParams);
        $enrolledIds = array_column($enrolledStmt->fetchAll(PDO::FETCH_ASSOC), 'student_id');
        $enrolledSet = array_flip($enrolledIds);

        $validStatuses = ['PRESENT', 'ABSENT', 'LATE', 'EXCUSED'];

        // ── Transactional save ──
        $pdo->beginTransaction();

        try {
            $upsertStmt = $pdo->prepare(
                "INSERT INTO class_attendance (session_id, student_id, attendance_status, marked_by, remarks)
                 VALUES (:session_id, :student_id, :status, :marked_by, :remarks)
                 ON DUPLICATE KEY UPDATE
                    attendance_status = VALUES(attendance_status),
                    marked_by = VALUES(marked_by),
                    remarks = VALUES(remarks),
                    updated_at = CURRENT_TIMESTAMP"
            );

            $saved = 0;
            $skipped = 0;

            foreach ($attendanceData as $record) {
                $studentId = filter_var($record['student_id'] ?? null, FILTER_VALIDATE_INT);
                $status = strtoupper(trim($record['status'] ?? ''));
                $remarks = trim($record['remarks'] ?? '');

                if (!$studentId || !in_array($status, $validStatuses, true)) {
                    $skipped++;
                    continue;
                }

                // Verify student is enrolled in this paper
                if (!isset($enrolledSet[$studentId])) {
                    $skipped++;
                    continue;
                }

                $upsertStmt->execute([
                    ':session_id' => $sessionId,
                    ':student_id' => $studentId,
                    ':status' => $status,
                    ':marked_by' => $userId,
                    ':remarks' => $remarks ?: null,
                ]);
                $saved++;
            }

            // Update session status to COMPLETED if all marked
            $pdo->prepare(
                "UPDATE class_sessions SET status = 'COMPLETED' WHERE session_id = :sid"
            )->execute([':sid' => $sessionId]);

            $pdo->commit();

            srmsSessionJson([
                'success' => true,
                'message' => "Attendance saved. {$saved} records saved, {$skipped} skipped.",
                'data' => ['saved' => $saved, 'skipped' => $skipped],
            ]);

        } catch (Throwable $txnError) {
            $pdo->rollBack();
            throw $txnError;
        }
    }

    srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);

} catch (Throwable $e) {
    error_log('SRMS attendance record error: ' . $e->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Failed to process attendance request.',
    ], 500);
}
