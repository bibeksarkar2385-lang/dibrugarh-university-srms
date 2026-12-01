<?php

declare(strict_types=1);

// CLI-only: administrative scripts must never run from a web request
// (php -S router, Apache/nginx, or require() from another script over HTTP).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

function hiddenInput(string $message): string
{
    fwrite(STDOUT, $message);
    exec('stty -echo');

    try {
        $value = trim((string) fgets(STDIN));
    } finally {
        exec('stty echo');
        fwrite(STDOUT, PHP_EOL);
    }

    return $value;
}

try {
    echo "\nSRMS SYSTEM ADMINISTRATOR PASSWORD RESET\n";
    echo "Account: bibek2385@gmail.com\n\n";

    $password = hiddenInput("Enter your new password (minimum 12 characters): ");
    $confirm = hiddenInput("Confirm your new password: ");

    if (strlen($password) < 12) {
        throw new RuntimeException("Password must contain at least 12 characters.");
    }

    if (!hash_equals($password, $confirm)) {
        throw new RuntimeException("Passwords do not match.");
    }

    $pdo = getDatabaseConnection();

    // Verify the exact existing administrator account and role.
    $check = $pdo->prepare("
        SELECT u.user_id
        FROM users u
        JOIN user_roles ur ON ur.user_id = u.user_id
        JOIN roles r ON r.role_id = ur.role_id
        WHERE u.user_id = 1
          AND u.email = 'bibek2385@gmail.com'
          AND r.role_name = 'SYSTEM_ADMIN'
        LIMIT 1
    ");

    $check->execute();

    if (!$check->fetch()) {
        throw new RuntimeException("Existing System Administrator account was not found.");
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    if ($hash === false) {
        throw new RuntimeException("Password hashing failed.");
    }

    $update = $pdo->prepare("
        UPDATE users
        SET password_hash = :password_hash,
            is_active = 1,
            failed_login_attempts = 0,
            locked_until = NULL,
            must_change_password = 0,
            password_changed_at = NOW()
        WHERE user_id = 1
          AND email = 'bibek2385@gmail.com'
    ");

    $update->execute([':password_hash' => $hash]);

    // Verify the newly stored password hash.
    $verify = $pdo->prepare("
        SELECT password_hash
        FROM users
        WHERE user_id = 1
          AND email = 'bibek2385@gmail.com'
    ");

    $verify->execute();
    $storedHash = $verify->fetchColumn();

    if (!$storedHash || !password_verify($password, $storedHash)) {
        throw new RuntimeException("Password verification failed.");
    }

    echo "\nSUCCESS: Administrator password updated and verified.\n";
    echo "User ID: 1\n";
    echo "Email: bibek2385@gmail.com\n";
    echo "SYSTEM_ADMIN role preserved.\n";
    echo "Existing other role assignments preserved.\n";
    echo "First-login password change: Not required.\n";

    unset($password, $confirm, $hash);

} catch (Throwable $e) {
    fwrite(STDERR, "\nERROR: " . $e->getMessage() . "\n");
    exit(1);
}
