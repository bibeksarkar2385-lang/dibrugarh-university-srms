<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/department_directory.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    srmsSessionJson([
        'success' => false,
        'message' => 'Method not allowed.',
    ], 405);
}

try {
    $pdo = getDatabaseConnection();
    $rows = $pdo->query(
        "SELECT department_id, department_name
         FROM departments
         WHERE status = 'ACTIVE'
         ORDER BY department_name"
    )->fetchAll(PDO::FETCH_ASSOC);

    $departments = [];
    foreach ($rows as $row) {
        $department = srmsDepartmentDirectoryEntry($row);
        if ($department !== null) {
            $departments[] = $department;
        }
    }

    usort(
        $departments,
        static fn (array $left, array $right): int =>
            srmsDepartmentDirectoryOrder($left['department_name'])
            <=> srmsDepartmentDirectoryOrder($right['department_name']),
    );

    srmsSessionJson([
        'success' => true,
        'data' => [
            'departments' => $departments,
            'total' => count($departments),
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS public department directory error: ' . $exception->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Unable to retrieve the department directory.',
    ], 503);
}
