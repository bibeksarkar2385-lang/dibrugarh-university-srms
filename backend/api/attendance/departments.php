<?php
/**
 * GET /api/attendance/departments
 *
 * Returns all active departments for location dropdown.
 */

declare(strict_types=1);

require_once __DIR__ . '/../../middleware/session.php';

srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['FACULTY', 'HOD', 'SYSTEM_ADMIN']);

try {
    $pdo = getDatabaseConnection();

    $currentUser = getCurrentSrmsUser();
    if ($currentUser['active_portal'] === 'HOD') {
        $stmt = $pdo->prepare(
            "SELECT department.department_id,
                    department.department_code,
                    department.department_name
             FROM departments department
             WHERE department.status = 'ACTIVE'
               AND department.department_id = :department_id
             ORDER BY department.department_name"
        );
        $stmt->execute([
            ':department_id' => $currentUser['active_department_id'],
        ]);
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $stmt = $pdo->query(
            "SELECT department_id, department_code, department_name
             FROM departments
             WHERE status = 'ACTIVE'
             ORDER BY department_name"
        );
        $departments = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    srmsSessionJson([
        'success' => true,
        'data' => [
            'departments' => $departments,
            'total' => count($departments),
        ],
    ]);

} catch (Throwable $e) {
    error_log('SRMS departments error: ' . $e->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Failed to load departments.',
    ], 500);
}
