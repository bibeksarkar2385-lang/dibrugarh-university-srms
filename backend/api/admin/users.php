<?php
declare(strict_types=1);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit(); }
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit();
}

requireSrmsRole('SYSTEM_ADMIN');
require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();

    $users = $pdo->query(
        "SELECT u.user_id, u.username, u.email, u.is_active, u.must_change_password,
                u.created_at, u.last_login_at AS last_login,
                u.failed_login_attempts, u.locked_until,
                GROUP_CONCAT(DISTINCT r.role_name ORDER BY r.role_name SEPARATOR ', ') AS roles,
                CASE WHEN u.email LIKE '%@dibru.ac.in' THEN 1 ELSE 0 END AS is_demo_account
         FROM users u
         LEFT JOIN user_roles ur ON ur.user_id = u.user_id
         LEFT JOIN roles r ON r.role_id = ur.role_id
         GROUP BY u.user_id
         ORDER BY u.user_id"
    )->fetchAll();

    foreach ($users as &$u) {
        $u['user_id'] = (int)$u['user_id'];
        $u['is_active'] = (bool)$u['is_active'];
        $u['must_change_password'] = (bool)$u['must_change_password'];
        $u['is_demo_account'] = (bool)$u['is_demo_account'];
        // Never expose password_hash
    }
    unset($u);

    echo json_encode([
        'status' => 'success',
        'data' => [
            'users' => $users,
            'total_users' => count($users),
        ],
        'generated_at' => date(DATE_ATOM),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    error_log('SRMS admin users query failed: ' . $e->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Unable to load user accounts.']);
}
