
<?php

/**
 * SRMS - Initial System Administrator Provisioning
 *
 * Run from the terminal only:
 * php backend/bin/bootstrap-admin.php
 *
 * This script:
 * - Creates the first SYSTEM_ADMIN account.
 * - Uses a securely hashed password.
 * - Requires password change on first login.
 * - Refuses duplicate accounts.
 * - Does not modify existing student or staff records.
 */

// CLI-only: administrative scripts must never run from a web request
// (php -S router, Apache/nginx, or require() from another script over HTTP).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

/**
 * Read normal terminal input.
 */
function prompt(string $message): string
{
    fwrite(STDOUT, $message);
    return trim((string) fgets(STDIN));
}

/**
 * Read password without displaying it.
 * macOS Terminal is supported.
 */
function hiddenPrompt(string $message): string
{
    fwrite(STDOUT, $message);

    if (PHP_OS_FAMILY === 'Darwin') {
        exec('stty -echo');
        try {
            $password = (string) fgets(STDIN);
        } finally {
            exec('stty echo');
            fwrite(STDOUT, PHP_EOL);
        }

        return rtrim($password, "\r\n");
    }

    if (PHP_OS_FAMILY === 'Linux') {
        exec('stty -echo');
        try {
            $password = (string) fgets(STDIN);
        } finally {
            exec('stty echo');
            fwrite(STDOUT, PHP_EOL);
        }

        return rtrim($password, "\r\n");
    }

    throw new RuntimeException(
        'Hidden password input is not supported on this terminal.'
    );
}

/**
 * Main provisioning process.
 */
function provisionAdministrator(): void
{
    $email = 'bibek2385@gmail.com';

    echo PHP_EOL;
    echo "============================================\n";
    echo " SRMS INITIAL ADMINISTRATOR PROVISIONING\n";
    echo "============================================\n\n";

    echo "Administrator email : {$email}\n";
    echo "Assigned role       : SYSTEM_ADMIN\n";
    echo "Role ID             : 13\n";
    echo "Account status      : ACTIVE\n";
    echo "First login change  : REQUIRED\n\n";

    $confirmation = prompt(
        "Type CREATE to continue provisioning: "
    );

    if ($confirmation !== 'CREATE') {
        echo "Provisioning cancelled. No changes made.\n";
        return;
    }

    $password = hiddenPrompt(
        "Enter a strong initial password (minimum 14 characters): "
    );

    $confirmPassword = hiddenPrompt(
        "Re-enter the initial password: "
    );

    if (strlen($password) < 14) {
        unset($password, $confirmPassword);
        throw new RuntimeException(
            'Password must contain at least 14 characters.'
        );
    }

    if (!hash_equals($password, $confirmPassword)) {
        unset($password, $confirmPassword);
        throw new RuntimeException(
            'Passwords do not match.'
        );
    }

    if (strlen($password) > 4096) {
        unset($password, $confirmPassword);
        throw new RuntimeException(
            'Password is too long.'
        );
    }

    $pdo = getDatabaseConnection();

    try {
        $pdo->beginTransaction();

        /*
         * Prevent provisioning if any user account already exists.
         * This is a one-time initial administrator bootstrap.
         */
        $existingCount = (int) $pdo->query(
            "SELECT COUNT(*) FROM users"
        )->fetchColumn();

        if ($existingCount > 0) {
            throw new RuntimeException(
                'Existing user accounts were found. '
                . 'Initial bootstrap is restricted to an empty users table.'
            );
        }

        /*
         * Verify the requested administrator email is unused.
         */
        $emailCheck = $pdo->prepare(
            "SELECT user_id
             FROM users
             WHERE email = :email
                OR username = :username
             LIMIT 1"
        );

        $emailCheck->execute([
            ':email' => $email,
            ':username' => $email
        ]);

        if ($emailCheck->fetch(PDO::FETCH_ASSOC)) {
            throw new RuntimeException(
                'An account with this email already exists.'
            );
        }

        /*
         * Verify SYSTEM_ADMIN role exists.
         */
        $roleQuery = $pdo->prepare(
            "SELECT role_id
             FROM roles
             WHERE role_name = :role
             LIMIT 1"
        );

        $roleQuery->execute([
            ':role' => 'SYSTEM_ADMIN'
        ]);

        $role = $roleQuery->fetch(PDO::FETCH_ASSOC);

        if (!$role) {
            throw new RuntimeException(
                'SYSTEM_ADMIN role does not exist.'
            );
        }

        /*
         * Generate secure password hash.
         */
        $passwordHash = password_hash(
            $password,
            PASSWORD_DEFAULT
        );

        if ($passwordHash === false) {
            throw new RuntimeException(
                'Unable to generate password hash.'
            );
        }

        /*
         * Create administrator account.
         */
        $insertUser = $pdo->prepare(
            "INSERT INTO users
            (
                username,
                password_hash,
                email,
                is_active,
                must_change_password
            )
            VALUES
            (
                :username,
                :password_hash,
                :email,
                1,
                1
            )"
        );

        $insertUser->execute([
            ':username' => $email,
            ':password_hash' => $passwordHash,
            ':email' => $email
        ]);

        $userId = (int) $pdo->lastInsertId();

        /*
         * Assign only SYSTEM_ADMIN role.
         */
        $assignRole = $pdo->prepare(
            "INSERT INTO user_roles
            (
                user_id,
                role_id
            )
            VALUES
            (
                :user_id,
                :role_id
            )"
        );

        $assignRole->execute([
            ':user_id' => $userId,
            ':role_id' => (int) $role['role_id']
        ]);

        /*
         * Commit both inserts together.
         */
        $pdo->commit();

        unset($password, $confirmPassword, $passwordHash);

        echo PHP_EOL;
        echo "============================================\n";
        echo " ADMINISTRATOR CREATED SUCCESSFULLY\n";
        echo "============================================\n\n";

        echo "User ID              : {$userId}\n";
        echo "Email                : {$email}\n";
        echo "Role                 : SYSTEM_ADMIN\n";
        echo "Account active       : YES\n";
        echo "Must change password : YES\n\n";

        echo "Initial provisioning completed.\n";
        echo "Keep your password private.\n";

    } catch (Throwable $exception) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        unset($password, $confirmPassword, $passwordHash);

        throw $exception;
    }
}

/**
 * Execute only when called through CLI.
 */
if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("CLI execution only.\n");
}

try {
    provisionAdministrator();
} catch (Throwable $exception) {
    fwrite(
        STDERR,
        PHP_EOL . "PROVISIONING FAILED: "
        . $exception->getMessage()
        . PHP_EOL
    );

    exit(1);
}

