<?php

declare(strict_types=1);

require_once __DIR__ . '/common.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    admissionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(admissionStaffRoles());
$user = getCurrentSrmsUser();

try {
    $pdo = getDatabaseConnection();
    $programmes = $pdo->query(
        "SELECT p.program_code, p.program_name, d.department_id,
                d.department_code, d.department_name
         FROM programs p
         INNER JOIN departments d ON d.department_id = p.department_id
         WHERE p.status = 'ACTIVE'
           AND d.status = 'ACTIVE'
         ORDER BY d.department_name, p.program_name"
    )->fetchAll(PDO::FETCH_ASSOC);

    $departments = [];
    foreach ($programmes as $programme) {
        $programme['department_id'] = (int) $programme['department_id'];
        $departments[$programme['department_id']] = [
            'department_id' => $programme['department_id'],
            'department_code' => $programme['department_code'],
            'department_name' => $programme['department_name'],
        ];
    }

    admissionJson([
        'status' => 'success',
        'data' => [
            'departments' => array_values($departments),
            'programmes' => $programmes,
            'hostels' => admissionHostelOptions($pdo, $user),
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS admission options failed: ' . $exception->getMessage());
    admissionJson(['status' => 'error', 'message' => 'Unable to load current admission options.'], 503);
}
