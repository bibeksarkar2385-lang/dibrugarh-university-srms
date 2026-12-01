
<?php

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../config/demo_scope.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    srmsSessionJson([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

try {
    $user = getCurrentSrmsUser();

    if ($user === null) {
        srmsSessionJson([
            'success' => false,
            'authenticated' => false,
            'message' => 'No active session.'
        ], 401);
    }

    srmsSessionJson([
        'success' => true,
        'authenticated' => true,
        'user' => [
            'user_id' => $user['user_id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'roles' => $user['roles'],
            'active_portal' => $_SESSION['active_portal'] ?? null,
            'active_department_id' => $user['active_department_id'],
            'active_hostel_id' => $user['active_hostel_id'],
            'must_change_password' => $user['must_change_password'],
            // Real authenticated sessions always use the production APIs.
            // The separate srms_demo database is selected only by /api/demo.
            'demonstration_mode' => false
        ],
        'csrf_token' => getSrmsCsrfToken()
    ]);

} catch (Throwable $exception) {
    error_log('SRMS session API: ' . $exception->getMessage());

    srmsSessionJson([
        'success' => false,
        'message' => 'Unable to verify session.'
    ], 503);
}

