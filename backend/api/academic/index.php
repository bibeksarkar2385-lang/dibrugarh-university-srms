<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    srmsSessionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['VICE_CHANCELLOR', 'REGISTRAR', 'HOD', 'SYSTEM_ADMIN']);
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/academic_dashboard_scope.php';

try {
    $pdo = getDatabaseConnection();
    $user = getCurrentSrmsUser();
    $departmentIds = srmsAcademicDashboardDepartmentIds($pdo, (int) $user['user_id']);
    $scope = srmsResolveAcademicDashboardScope(
        $user['roles'],
        $departmentIds,
        $user['active_department_id'],
        $user['active_portal'],
    );

    if ($scope['access'] === 'denied') {
        srmsSessionJson([
            'status' => 'error',
            'message' => $scope['message'],
        ], 403);
    }

    $departmentFilter = '';
    $params = [];
    if ($scope['access'] === 'department') {
        $placeholders = [];
        foreach ($scope['department_ids'] as $index => $departmentId) {
            $placeholder = ':department_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $departmentId;
        }
        $departmentFilter = ' WHERE program.department_id IN (' . implode(', ', $placeholders) . ')';
    }

    $query = "SELECT r.result_id, r.student_id,
                     CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                     s.roll_no, s.registration_no,
                     r.semester_id, sem.academic_year, sem.semester_number,
                     r.sgpa, r.cgpa, r.result_status
              FROM student_academic_results r
              INNER JOIN students s ON s.student_id = r.student_id
              INNER JOIN programs program ON program.program_id = s.program_id
              LEFT JOIN academic_semesters sem ON sem.semester_id = r.semester_id
              {$departmentFilter}
              ORDER BY r.result_id DESC";
    $statement = $pdo->prepare($query);
    $statement->execute($params);
    $results = $statement->fetchAll();

    foreach ($results as &$result) {
        $result['result_id'] = (int) $result['result_id'];
        $result['student_id'] = (int) $result['student_id'];
        $result['semester_id'] = $result['semester_id'] === null ? null : (int) $result['semester_id'];
        $result['sgpa'] = $result['sgpa'] === null ? null : (float) $result['sgpa'];
        $result['cgpa'] = $result['cgpa'] === null ? null : (float) $result['cgpa'];
        $result['semester'] = $result['semester_number'] === null
            ? null
            : (string) $result['semester_number'];
        $result['session'] = $result['academic_year'];
    }
    unset($result);

    srmsSessionJson([
        'status' => 'success',
        'data' => $results,
        'total' => count($results),
        'scope' => $scope['scope'],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS academic results failed: ' . $exception->getMessage());
    srmsSessionJson(['status' => 'error', 'message' => 'Unable to load academic results from the database.'], 503);
}
