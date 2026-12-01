<?php

declare(strict_types=1);

/**
 * Reusable student portal-account lifecycle operations.
 *
 * This helper is intended to run only inside the allocation transaction.
 * It never changes students.student_status.
 */
function srmsStudentHasQualifyingActiveAllocation(PDO $pdo, int $studentId): bool
{
    $statement = $pdo->prepare(
        "SELECT 1
         FROM room_allocations ra
         INNER JOIN students s ON s.student_id = ra.student_id
         INNER JOIN hostels h ON h.hostel_id = ra.hostel_id
         INNER JOIN rooms r ON r.room_id = ra.room_id
         INNER JOIN floors f ON f.floor_id = ra.floor_id AND f.block_id = ra.block_id
         INNER JOIN blocks b ON b.block_id = ra.block_id AND b.hostel_id = ra.hostel_id
         WHERE ra.student_id = :student_id
           AND ra.allocation_status = 'ACTIVE'
           AND ra.allocation_start_date <= CURRENT_DATE
           AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
           AND h.status = 'ACTIVE'
           AND b.status = 'ACTIVE'
           AND f.status = 'ACTIVE'
           AND r.status IN ('AVAILABLE', 'FULL')
           AND (
                (UPPER(TRIM(COALESCE(s.gender, ''))) = 'MALE' AND h.hostel_type = 'BOYS')
                OR (UPPER(TRIM(COALESCE(s.gender, ''))) = 'FEMALE' AND h.hostel_type = 'GIRLS')
                OR (
                    UPPER(TRIM(COALESCE(s.gender, ''))) IN ('MALE', 'FEMALE', 'OTHER')
                    AND h.hostel_type = 'MIXED'
                )
           )
         LIMIT 1"
    );
    $statement->execute([':student_id' => $studentId]);
    return (bool) $statement->fetchColumn();
}

function srmsGenerateInitialStudentPassword(): string
{
    return rtrim(strtr(base64_encode(random_bytes(32)), '+/', '-_'), '=');
}

/**
 * Pure lifecycle decision used for policy tests and as a guardrail.
 *
 * @return array{action:string,status:string}
 */
function srmsLifecycleDecision(
    bool $eligibleAllocationExists,
    bool $accountExists,
    bool $accountActive,
    bool $adminSuspended,
): array {
    if ($eligibleAllocationExists) {
        if (!$accountExists) {
            return ['action' => 'PROVISION', 'status' => 'ACTIVE'];
        }
        if ($adminSuspended || !$accountActive) {
            return ['action' => 'REACTIVATE', 'status' => 'REACTIVATED'];
        }
        return ['action' => 'KEEP_ACTIVE', 'status' => 'ACTIVE'];
    }

    if (!$accountExists || $adminSuspended) {
        return ['action' => 'PRESERVE', 'status' => $adminSuspended ? 'SUSPENDED_ADMIN' : 'NO_ACCOUNT'];
    }
    return ['action' => 'SUSPEND', 'status' => 'SUSPENDED_HOSTEL_ENDED'];
}

/**
 * Provision or reactivate a student's portal account for a qualifying allocation.
 *
 * @return array{created:bool,reactivated:bool,user_id:int,initial_username:?string,initial_password:?string}
 */
function srmsProvisionOrReactivateStudentAccount(
    PDO $pdo,
    int $studentId,
    int $allocationId,
    int $actorUserId,
): array {
    $studentStatement = $pdo->prepare(
        'SELECT student_id, user_id, registration_no, roll_no, first_name, middle_name,
                last_name, email, student_status
         FROM students
         WHERE student_id = :student_id
         LIMIT 1
         FOR UPDATE'
    );
    $studentStatement->execute([':student_id' => $studentId]);
    $student = $studentStatement->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        throw new RuntimeException('Student record not found during account provisioning.');
    }
    if ($student['student_status'] !== 'ACTIVE') {
        throw new RuntimeException('Inactive student records cannot receive portal accounts.');
    }

    $userId = $student['user_id'] !== null ? (int) $student['user_id'] : 0;
    $created = false;
    $reactivated = false;
    $initialUsername = null;
    $initialPassword = null;

    if ($userId === 0) {
        $lifecycleStatement = $pdo->prepare(
            'SELECT user_id FROM student_account_lifecycle
             WHERE student_id = :student_id
             LIMIT 1
             FOR UPDATE'
        );
        $lifecycleStatement->execute([':student_id' => $studentId]);
        $lifecycleUserId = $lifecycleStatement->fetchColumn();
        if ($lifecycleUserId !== false) {
            $userId = (int) $lifecycleUserId;
        }
    }

    if ($userId === 0) {
        $email = is_string($student['email']) ? strtolower(trim($student['email'])) : '';
        $existingStatement = $pdo->prepare(
            'SELECT user_id FROM users
             WHERE (:email <> \'\' AND email = :email_match)
                OR (:registration_no <> \'\' AND username = :username_match)
             LIMIT 1
             FOR UPDATE'
        );
        $registrationNo = is_string($student['registration_no']) ? trim($student['registration_no']) : '';
        $existingStatement->execute([
            ':email' => $email,
            ':email_match' => $email,
            ':registration_no' => $registrationNo,
            ':username_match' => $registrationNo,
        ]);
        $existingUserId = $existingStatement->fetchColumn();
        if ($existingUserId !== false) {
            $userId = (int) $existingUserId;
        }
    }

    if ($userId === 0) {
        $registrationNo = is_string($student['registration_no']) ? trim($student['registration_no']) : '';
        $email = is_string($student['email']) ? strtolower(trim($student['email'])) : '';
        $baseUsername = $registrationNo !== ''
            ? $registrationNo
            : ($email !== '' ? $email : 'srmsstudent' . $studentId);

        $username = $baseUsername;
        $usernameCheck = $pdo->prepare('SELECT user_id FROM users WHERE username = :username LIMIT 1');
        for ($attempt = 0; $attempt < 100; $attempt++) {
            $usernameCheck->execute([':username' => $username]);
            if (!$usernameCheck->fetchColumn()) {
                break;
            }
            $username = 'srmsstudent' . $studentId . '-' . bin2hex(random_bytes(3));
        }
        if ($usernameCheck->fetchColumn() !== false) {
            throw new RuntimeException('Unable to allocate a unique student username.');
        }

        $initialUsername = $username;
        $initialPassword = srmsGenerateInitialStudentPassword();
        $passwordHash = password_hash($initialPassword, PASSWORD_DEFAULT);
        $insertUser = $pdo->prepare(
            'INSERT INTO users
                (username, password_hash, email, is_active, must_change_password)
             VALUES
                (:username, :password_hash, :email, 1, 1)'
        );
        $insertUser->execute([
            ':username' => $username,
            ':password_hash' => $passwordHash,
            ':email' => $email !== '' ? $email : null,
        ]);
        $userId = (int) $pdo->lastInsertId();
        $created = true;

        $roleStatement = $pdo->prepare(
            'SELECT role_id FROM roles WHERE role_name = \'STUDENT\' LIMIT 1'
        );
        $roleStatement->execute();
        $roleId = $roleStatement->fetchColumn();
        if ($roleId === false) {
            throw new RuntimeException('The STUDENT role is not configured.');
        }
        $insertRole = $pdo->prepare(
            'INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)'
        );
        $insertRole->execute([
            ':user_id' => $userId,
            ':role_id' => (int) $roleId,
        ]);
    } else {
        $existingUser = $pdo->prepare(
            'SELECT user_id, is_active FROM users WHERE user_id = :user_id LIMIT 1 FOR UPDATE'
        );
        $existingUser->execute([':user_id' => $userId]);
        $existingUserRow = $existingUser->fetch(PDO::FETCH_ASSOC);
        if (!$existingUserRow) {
            throw new RuntimeException('The linked student account no longer exists.');
        }
        $linkedStudent = $pdo->prepare(
            'SELECT student_id FROM students
             WHERE user_id = :user_id
             LIMIT 1
             FOR UPDATE'
        );
        $linkedStudent->execute([':user_id' => $userId]);
        $linkedStudentId = $linkedStudent->fetchColumn();
        if ($linkedStudentId !== false && (int) $linkedStudentId !== $studentId) {
            throw new RuntimeException('The existing user account is already linked to another student.');
        }
        $lifecycleState = $pdo->prepare(
            'SELECT account_status
             FROM student_account_lifecycle
             WHERE student_id = :student_id
             LIMIT 1
             FOR UPDATE'
        );
        $lifecycleState->execute([':student_id' => $studentId]);
        $previousLifecycleStatus = $lifecycleState->fetchColumn();
        $reactivated = (int) $existingUserRow['is_active'] !== 1
            || in_array(
                $previousLifecycleStatus,
                ['SUSPENDED_HOSTEL_ENDED', 'SUSPENDED_ADMIN', 'NOT_PROVISIONED'],
                true,
            );
    }

    $updateStudent = $pdo->prepare(
        'UPDATE students SET user_id = :user_id WHERE student_id = :student_id'
    );
    $updateStudent->execute([
        ':user_id' => $userId,
        ':student_id' => $studentId,
    ]);

    $activateUser = $pdo->prepare(
        'UPDATE users
         SET is_active = 1,
             failed_login_attempts = 0,
             locked_until = NULL,
             must_change_password = CASE
                 WHEN must_change_password = 1 THEN 1
                 ELSE must_change_password
             END
         WHERE user_id = :user_id'
    );
    $activateUser->execute([':user_id' => $userId]);

    $roleStatement = $pdo->prepare(
        'SELECT role_id FROM roles WHERE role_name = \'STUDENT\' LIMIT 1'
    );
    $roleStatement->execute();
    $roleId = $roleStatement->fetchColumn();
    if ($roleId === false) {
        throw new RuntimeException('The STUDENT role is not configured.');
    }
    $insertRole = $pdo->prepare(
        'INSERT IGNORE INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)'
    );
    $insertRole->execute([
        ':user_id' => $userId,
        ':role_id' => (int) $roleId,
    ]);

    $lifecycleStatus = $reactivated ? 'REACTIVATED' : 'ACTIVE';
    $existingLifecycle = $pdo->prepare(
        'SELECT lifecycle_id, activated_at
         FROM student_account_lifecycle
         WHERE student_id = :student_id
         LIMIT 1
         FOR UPDATE'
    );
    $existingLifecycle->execute([':student_id' => $studentId]);
    $lifecycleRow = $existingLifecycle->fetch(PDO::FETCH_ASSOC);
    if ($lifecycleRow) {
        $updateLifecycle = $pdo->prepare(
            'UPDATE student_account_lifecycle
             SET user_id = :user_id,
                 account_status = :account_status,
                 triggering_allocation_id = :allocation_id,
                 activated_at = COALESCE(activated_at, CURRENT_TIMESTAMP),
                 suspended_at = NULL,
                 suspension_reason = NULL,
                 reactivated_at = CASE
                     WHEN :reactivated = 1 THEN CURRENT_TIMESTAMP
                     ELSE reactivated_at
                 END
             WHERE student_id = :student_id'
        );
        $updateLifecycle->execute([
            ':student_id' => $studentId,
            ':user_id' => $userId,
            ':account_status' => $lifecycleStatus,
            ':allocation_id' => $allocationId,
            ':reactivated' => $reactivated ? 1 : 0,
        ]);
    } else {
        $insertLifecycle = $pdo->prepare(
            'INSERT INTO student_account_lifecycle
                (student_id, user_id, account_status, triggering_allocation_id,
                 activated_at, suspended_at, suspension_reason, reactivated_at)
             VALUES
                (:student_id, :user_id, :account_status, :allocation_id,
                 CURRENT_TIMESTAMP, NULL, NULL,
                 CASE WHEN :reactivated = 1 THEN CURRENT_TIMESTAMP ELSE NULL END)'
        );
        $insertLifecycle->execute([
            ':student_id' => $studentId,
            ':user_id' => $userId,
            ':account_status' => $lifecycleStatus,
            ':allocation_id' => $allocationId,
            ':reactivated' => $reactivated ? 1 : 0,
        ]);
    }

    $auditAction = $created
        ? 'STUDENT_ACCOUNT_PROVISIONED'
        : ($reactivated ? 'STUDENT_ACCOUNT_REACTIVATED' : 'STUDENT_ACCOUNT_ALLOCATION_CONFIRMED');
    $audit = $pdo->prepare(
        "INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, old_values, new_values, ip_address, user_agent)
         VALUES
            (:actor_user_id, :action, 'student_account_lifecycle', 'student_account_lifecycle',
             :student_id, :old_values, :new_values, :ip_address, :user_agent)"
    );
    $audit->execute([
        ':actor_user_id' => $actorUserId,
        ':action' => $auditAction,
        ':student_id' => $studentId,
        ':old_values' => null,
        ':new_values' => json_encode([
            'student_id' => $studentId,
            'user_id' => $userId,
            'allocation_id' => $allocationId,
            'account_status' => $lifecycleStatus,
            'credentials_returned' => $created,
        ], JSON_THROW_ON_ERROR),
        ':ip_address' => filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null,
        ':user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
            ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 500)
            : null,
    ]);

    return [
        'created' => $created,
        'reactivated' => $reactivated,
        'status' => $lifecycleStatus,
        'user_id' => $userId,
        'initial_username' => $initialUsername,
        'initial_password' => $initialPassword,
    ];
}

/**
 * Synchronize lifecycle after an allocation is inserted, transferred, ended or expelled.
 */
function srmsSynchronizeStudentAccountLifecycle(
    PDO $pdo,
    int $studentId,
    int $allocationId,
    int $actorUserId,
    string $suspensionReason = 'No qualifying active hostel allocation remains.',
): array {
    if (srmsStudentHasQualifyingActiveAllocation($pdo, $studentId)) {
        return srmsProvisionOrReactivateStudentAccount(
            $pdo,
            $studentId,
            $allocationId,
            $actorUserId,
        );
    }

    $studentStatement = $pdo->prepare(
        'SELECT user_id FROM students WHERE student_id = :student_id LIMIT 1'
    );
    $studentStatement->execute([':student_id' => $studentId]);
    $userIdValue = $studentStatement->fetchColumn();
    $userId = $userIdValue !== false && $userIdValue !== null ? (int) $userIdValue : 0;
    if ($userId === 0) {
        return [
            'created' => false,
            'reactivated' => false,
            'status' => 'NO_ACCOUNT',
            'user_id' => 0,
            'initial_username' => null,
            'initial_password' => null,
        ];
    }

    $lifecycleStatement = $pdo->prepare(
        'SELECT lifecycle_id, account_status
         FROM student_account_lifecycle
         WHERE student_id = :student_id
         LIMIT 1
         FOR UPDATE'
    );
    $lifecycleStatement->execute([':student_id' => $studentId]);
    $lifecycle = $lifecycleStatement->fetch(PDO::FETCH_ASSOC);
    if (!$lifecycle) {
        return [
            'created' => false,
            'reactivated' => false,
            'status' => 'NO_ACTIVE_ALLOCATION',
            'user_id' => $userId,
            'initial_username' => null,
            'initial_password' => null,
        ];
    }

    if ($lifecycle['account_status'] === 'SUSPENDED_ADMIN') {
        return [
            'created' => false,
            'reactivated' => false,
            'status' => 'SUSPENDED_ADMIN',
            'user_id' => $userId,
            'initial_username' => null,
            'initial_password' => null,
        ];
    }

    $suspendUser = $pdo->prepare(
        'UPDATE users SET is_active = 0 WHERE user_id = :user_id'
    );
    $suspendUser->execute([':user_id' => $userId]);

    $updateLifecycle = $pdo->prepare(
        "UPDATE student_account_lifecycle
         SET account_status = 'SUSPENDED_HOSTEL_ENDED',
             triggering_allocation_id = :allocation_id,
             suspended_at = CURRENT_TIMESTAMP,
             suspension_reason = :reason,
             reactivated_at = NULL
         WHERE student_id = :student_id"
    );
    $updateLifecycle->execute([
        ':allocation_id' => $allocationId,
        ':reason' => substr($suspensionReason, 0, 255),
        ':student_id' => $studentId,
    ]);

    $audit = $pdo->prepare(
        "INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, old_values, new_values, ip_address, user_agent)
         VALUES
            (:actor_user_id, 'STUDENT_ACCOUNT_SUSPENDED_HOSTEL_ENDED',
             'student_account_lifecycle', 'student_account_lifecycle',
             :student_id, :old_values, :new_values, :ip_address, :user_agent)"
    );
    $audit->execute([
        ':actor_user_id' => $actorUserId,
        ':student_id' => $studentId,
        ':old_values' => json_encode(['account_status' => $lifecycle['account_status']], JSON_THROW_ON_ERROR),
        ':new_values' => json_encode([
            'student_id' => $studentId,
            'user_id' => $userId,
            'allocation_id' => $allocationId,
            'account_status' => 'SUSPENDED_HOSTEL_ENDED',
            'reason' => substr($suspensionReason, 0, 255),
        ], JSON_THROW_ON_ERROR),
        ':ip_address' => filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null,
        ':user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
            ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 500)
            : null,
    ]);

    return [
        'created' => false,
        'reactivated' => false,
        'status' => 'SUSPENDED_HOSTEL_ENDED',
        'user_id' => $userId,
        'initial_username' => null,
        'initial_password' => null,
    ];
}
