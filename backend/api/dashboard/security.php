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
requireSrmsRole('SECURITY_GUARD');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';

try {
    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $assignmentParams = [':user_id' => $userId];
    $demoHostelPredicate = SRMS_DEMO_SCOPE_ENABLED
        ? ' AND ' . srmsIdScopePredicate(
            'assignment.hostel_id',
            srmsDemoHostelIds(),
            'security_demo_hostel_',
            $assignmentParams,
        )
        : '';

    $assignmentStatement = $pdo->prepare(
        "SELECT guard.guard_id,
                TRIM(CONCAT_WS(' ', staff.first_name, staff.middle_name, staff.last_name)) AS guard_name,
                assignment.hostel_id,
                hostel.hostel_name,
                assignment.shift,
                assignment.status AS assignment_status
         FROM security_guards guard
         INNER JOIN staff_profiles staff ON staff.staff_id = guard.staff_id
         INNER JOIN guard_assignments assignment ON assignment.guard_id = guard.guard_id
         INNER JOIN hostels hostel ON hostel.hostel_id = assignment.hostel_id
         WHERE staff.user_id = :user_id
           AND assignment.assignment_date = CURRENT_DATE
           AND assignment.status IN ('SCHEDULED', 'COMPLETED')
           {$demoHostelPredicate}
         ORDER BY assignment.shift, hostel.hostel_name"
    );
    $assignmentStatement->execute($assignmentParams);
    $assignments = $assignmentStatement->fetchAll();

    if ($assignments === []) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => 'No security post is assigned to this account for today.',
        ]);
        exit();
    }

    $hostelIds = array_values(array_unique(array_map(
        static fn (array $assignment): int => (int) $assignment['hostel_id'],
        $assignments,
    )));
    $placeholders = implode(', ', array_fill(0, count($hostelIds), '?'));
    $inHostels = 'IN (' . $placeholders . ')';

    $summaryStatement = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*)
             FROM v_students_currently_inside
             WHERE hostel_id {$inHostels}) AS students_inside,
            (SELECT COUNT(*)
             FROM gate_entry_exit current_movement
             WHERE current_movement.hostel_id {$inHostels}
               AND current_movement.status = 'OUTSIDE'
               AND NOT EXISTS (
                   SELECT 1
                   FROM gate_entry_exit newer
                     WHERE newer.student_id = current_movement.student_id
                     AND (
                           COALESCE(newer.exit_time, newer.entry_time) > COALESCE(current_movement.exit_time, current_movement.entry_time)
                         OR (
                               COALESCE(newer.exit_time, newer.entry_time) = COALESCE(current_movement.exit_time, current_movement.entry_time)
                               AND newer.gate_log_id > current_movement.gate_log_id
                         )
                     )
               )) AS students_outside,
            (SELECT COUNT(*)
             FROM gate_entry_exit
             WHERE hostel_id {$inHostels}
               AND created_at >= CURRENT_DATE) AS scans_today"
    );
    $summaryStatement->execute(array_merge($hostelIds, $hostelIds, $hostelIds));
    $summary = $summaryStatement->fetch();

    $logStatement = $pdo->prepare(
        "SELECT gate.gate_log_id,
                gate.student_id,
                CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name,
                student.registration_no,
                hostel.hostel_name,
                residence.room_number,
                gate.entry_time,
                gate.exit_time,
                gate.purpose,
                gate.status
         FROM gate_entry_exit gate
         INNER JOIN students student ON student.student_id = gate.student_id
         INNER JOIN hostels hostel ON hostel.hostel_id = gate.hostel_id
         LEFT JOIN v_student_residential_status residence ON residence.student_id = student.student_id
         WHERE gate.hostel_id {$inHostels}
         ORDER BY COALESCE(gate.exit_time, gate.entry_time) DESC, gate.gate_log_id DESC
         LIMIT 12"
    );
    $logStatement->execute($hostelIds);
    $recentMovements = $logStatement->fetchAll();

    foreach ($assignments as &$assignment) {
        $assignment['guard_id'] = (int) $assignment['guard_id'];
        $assignment['hostel_id'] = (int) $assignment['hostel_id'];
    }
    unset($assignment);
    foreach ($recentMovements as &$movement) {
        $movement['gate_log_id'] = (int) $movement['gate_log_id'];
        $movement['student_id'] = (int) $movement['student_id'];
    }
    unset($movement);

    echo json_encode([
        'status' => 'success',
        'data' => [
            'guard_name' => $assignments[0]['guard_name'],
            'assignments' => $assignments,
            'summary' => [
                'students_inside' => (int) $summary['students_inside'],
                'students_outside' => (int) $summary['students_outside'],
                'scans_today' => (int) $summary['scans_today'],
            ],
            'recent_movements' => $recentMovements,
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS security dashboard failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load security dashboard data from the database.',
    ]);
}
