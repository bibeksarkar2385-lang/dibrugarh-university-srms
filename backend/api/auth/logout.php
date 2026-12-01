
<?php

require_once __DIR__ . '/../../middleware/session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    srmsSessionJson([
        'success' => false,
        'message' => 'Method not allowed.'
    ], 405);
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

$allowedOrigins = [
    'http://127.0.0.1:3000',
    'http://localhost:3000',
    'http://127.0.0.1:8000',
    'http://localhost:8000',
    'http://127.0.0.1:8001',
    'http://localhost:8001',
    'http://127.0.0.1:5500',
    'http://localhost:5500',
    'http://127.0.0.1:5173',
    'http://localhost:5173',
    'http://127.0.0.1:3001',
    'http://localhost:3001',
    'http://127.0.0.1:3002',
    'http://localhost:3002',
    'http://127.0.0.1:3003',
    'http://localhost:3003',
    'http://127.0.0.1:8080',
    'http://localhost:8080',
];

if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    srmsSessionJson([
        'success' => false,
        'message' => 'Origin not allowed.'
    ], 403);
}

// Require a valid CSRF token before logout.
requireSrmsCsrfToken();

startSrmsSession();

// Clear session data.
$_SESSION = [];

// Expire the session cookie.
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();

    setcookie(
        session_name(),
        '',
        [
            'expires' => time() - 42000,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => $params['samesite'] ?? 'Lax'
        ]
    );
}

session_destroy();

srmsSessionJson([
    'success' => true,
    'message' => 'You have been logged out successfully.'
]);

