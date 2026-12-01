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
requireSrmsRole('LIBRARY_STAFF');
require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();

    $summary = $pdo->query(
        "SELECT
            (SELECT COUNT(*)
             FROM library_visit_logs
             WHERE visit_status = 'INSIDE') AS visitors_inside,
            (SELECT COUNT(*)
             FROM library_visit_logs
             WHERE entry_time >= CURRENT_DATE) AS visits_today,
            (SELECT COUNT(DISTINCT student_id)
             FROM library_visit_logs
             WHERE entry_time >= CURRENT_DATE) AS unique_visitors_today,
            (SELECT COALESCE(SUM(TIMESTAMPDIFF(
                MINUTE,
                entry_time,
                COALESCE(exit_time, NOW())
            )), 0)
             FROM library_visit_logs
             WHERE entry_time >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS study_minutes_30_days"
    )->fetch();

    $recentStatement = $pdo->query(
        "SELECT visit.visit_id,
                visit.student_id,
                CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name,
                student.registration_no,
                department.department_name,
                visit.entry_time,
                visit.exit_time,
                visit.entry_method,
                visit.visit_status,
                TIMESTAMPDIFF(MINUTE, visit.entry_time, COALESCE(visit.exit_time, NOW())) AS duration_minutes
         FROM library_visit_logs visit
         INNER JOIN students student ON student.student_id = visit.student_id
         INNER JOIN programs program ON program.program_id = student.program_id
         INNER JOIN departments department ON department.department_id = program.department_id
         ORDER BY visit.entry_time DESC, visit.visit_id DESC
         LIMIT 12"
    );
    $recentVisits = $recentStatement->fetchAll();

    foreach ($recentVisits as &$visit) {
        $visit['visit_id'] = (int) $visit['visit_id'];
        $visit['student_id'] = (int) $visit['student_id'];
        $visit['duration_minutes'] = $visit['duration_minutes'] === null
            ? null
            : (int) $visit['duration_minutes'];
    }
    unset($visit);

    echo json_encode([
        'status' => 'success',
        'data' => [
            'summary' => [
                'visitors_inside' => (int) $summary['visitors_inside'],
                'visits_today' => (int) $summary['visits_today'],
                'unique_visitors_today' => (int) $summary['unique_visitors_today'],
                'study_minutes_30_days' => (int) $summary['study_minutes_30_days'],
            ],
            'recent_visits' => $recentVisits,
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS library dashboard failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load library dashboard data from the database.',
    ]);
}
