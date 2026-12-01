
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
];

if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    srmsSessionJson([
        'success' => false,
        'message' => 'Origin not allowed.'
    ], 403);
}

requireSrmsCsrfToken();

$user = requireSrmsAuthentication();

$input = json_decode(
    file_get_contents('php://input') ?: '',
    true
);

if (!is_array($input)) {
    srmsSessionJson([
        'success' => false,
        'message' => 'Invalid request.'
    ], 400);
}

$currentPassword = (string) ($input['current_password'] ?? '');
$newPassword = (string) ($input['new_password'] ?? '');
$confirmPassword = (string) ($input['confirm_password'] ?? '');

if (
    $currentPassword === ''
    || strlen($newPassword) < 12
    || strlen($newPassword) > 4096
    || $newPassword !== $confirmPassword
    || $currentPassword === $newPassword
) {
    srmsSessionJson([
        'success' => false,
        'message' => 'Use a new password of at least 12 characters and ensure both new password entries match.'
    ], 400);
}

try {
    $pdo = getDatabaseConnection();

    $statement = $pdo->prepare(
        "SELECT password_hash
         FROM users
         WHERE user_id = :user_id
         LIMIT 1"
    );

    $statement->execute([
        ':user_id' => $user['user_id']
    ]);

    $account = $statement->fetch(PDO::FETCH_ASSOC);

    if (
        !$account
        || !password_verify(
            $currentPassword,
            (string) $account['password_hash']
        )
    ) {
        srmsSessionJson([
            'success' => false,
            'message' => 'Current password is incorrect.'
        ], 403);
    }

    $newHash = password_hash(
        $newPassword,
        PASSWORD_DEFAULT
    );

    $update = $pdo->prepare(
        "UPDATE users
         SET password_hash = :password_hash,
             must_change_password = 0,
             password_changed_at = NOW(),
             failed_login_attempts = 0,
             locked_until = NULL,
             updated_at = NOW()
         WHERE user_id = :user_id"
    );

    $update->execute([
        ':password_hash' => $newHash,
        ':user_id' => $user['user_id']
    ]);

    // Regenerate the session after a security-sensitive change.
    session_regenerate_id(true);

    // Rotate CSRF token.
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));

    srmsSessionJson([
        'success' => true,
        'message' => 'Password changed successfully.',
        'must_change_password' => false,
        'csrf_token' => $_SESSION['csrf_token']
    ]);

} catch (Throwable $exception) {
    error_log(
        'SRMS password change failed: '
        . $exception->getMessage()
    );

    srmsSessionJson([
        'success' => false,
        'message' => 'Password change service unavailable.'
    ], 503);
}

