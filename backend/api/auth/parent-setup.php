<?php

declare(strict_types=1);

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../config/database.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, private');
header('X-Content-Type-Options: nosniff');
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    http_response_code(405);
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit;
}

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowedOrigins = [
    'http://127.0.0.1:8000', 'http://localhost:8000',
    'http://127.0.0.1:8001', 'http://localhost:8001',
    'http://127.0.0.1:3000', 'http://localhost:3000',
];
if ($origin !== '' && !in_array($origin, $allowedOrigins, true)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Origin not allowed.']);
    exit;
}

$input = json_decode(file_get_contents('php://input') ?: '', true);
$loginId = is_array($input) ? trim((string) ($input['login_id'] ?? '')) : '';
$token = is_array($input) ? trim((string) ($input['token'] ?? '')) : '';
$password = is_array($input) ? (string) ($input['password'] ?? '') : '';
$confirmation = is_array($input) ? (string) ($input['confirm_password'] ?? '') : '';
if (
    preg_match('/\APARENT-[A-F0-9]{16}\z/', $loginId) !== 1
    || preg_match('/\A[a-f0-9]{64}\z/', $token) !== 1
    || strlen($password) < 12
    || strlen($password) > 4096
    || !hash_equals($password, $confirmation)
) {
    http_response_code(422);
    echo json_encode(['status' => 'error', 'message' => 'Use the valid setup link and enter matching passwords of at least 12 characters.']);
    exit;
}

try {
    $pdo = getDatabaseConnection();
    $pdo->beginTransaction();
    $tokenQuery = $pdo->prepare(
        "SELECT setup.token_id, setup.user_id
         FROM parent_account_setup_tokens setup
         INNER JOIN users parent_user ON parent_user.user_id = setup.user_id
         INNER JOIN user_roles user_role ON user_role.user_id = parent_user.user_id
         INNER JOIN roles role ON role.role_id = user_role.role_id AND role.role_name = 'PARENT'
         INNER JOIN parents parent ON parent.user_id = parent_user.user_id
         WHERE parent_user.username = :login_id
           AND setup.token_hash = :token_hash
           AND setup.used_at IS NULL
           AND setup.expires_at > CURRENT_TIMESTAMP
         LIMIT 1
         FOR UPDATE"
    );
    $tokenQuery->execute([
        ':login_id' => $loginId,
        ':token_hash' => hash('sha256', $token, true),
    ]);
    $setup = $tokenQuery->fetch(PDO::FETCH_ASSOC);
    if (!$setup) {
        $pdo->rollBack();
        http_response_code(410);
        echo json_encode(['status' => 'error', 'message' => 'This setup link is invalid, expired, or already used. Contact the SRMS administrator for a new link.']);
        exit;
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);
    if ($passwordHash === false) {
        throw new RuntimeException('The password could not be secured.');
    }
    $updateUser = $pdo->prepare(
        'UPDATE users
         SET password_hash = :password_hash,
             is_active = 1,
             must_change_password = 0,
             password_changed_at = CURRENT_TIMESTAMP,
             failed_login_attempts = 0,
             locked_until = NULL,
             updated_at = CURRENT_TIMESTAMP
         WHERE user_id = :user_id'
    );
    $updateUser->execute([
        ':password_hash' => $passwordHash,
        ':user_id' => (int) $setup['user_id'],
    ]);
    $activateParent = $pdo->prepare(
        "UPDATE parents SET status = 'ACTIVE' WHERE user_id = :user_id"
    );
    $activateParent->execute([':user_id' => (int) $setup['user_id']]);
    if ($activateParent->rowCount() !== 1) {
        throw new RuntimeException('The linked Parent profile could not be activated.');
    }
    $consume = $pdo->prepare(
        'UPDATE parent_account_setup_tokens
         SET used_at = CURRENT_TIMESTAMP
         WHERE token_id = :token_id AND used_at IS NULL'
    );
    $consume->execute([':token_id' => (int) $setup['token_id']]);
    if ($consume->rowCount() !== 1) {
        throw new RuntimeException('The setup link was already used.');
    }
    $pdo->commit();

    echo json_encode([
        'status' => 'success',
        'message' => 'Your Parent account is active. Sign in to view your linked student’s current admission and hostel status.',
    ]);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('SRMS Parent password setup failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode(['status' => 'error', 'message' => 'Unable to set the Parent password. Contact the SRMS administrator.']);
}
