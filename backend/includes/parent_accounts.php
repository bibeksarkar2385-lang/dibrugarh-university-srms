<?php

declare(strict_types=1);

/**
 * Return a canonical Indian mobile number for Parent sign-in, or null when the
 * supplied value is not a supported mobile number.
 */
function srmsNormalizeParentMobile(string $value): ?string
{
    $digits = preg_replace('/\D+/', '', $value);
    if (!is_string($digits)) {
        return null;
    }

    if (preg_match('/\A(?:91)?([6-9][0-9]{9})\z/', $digits, $matches) === 1) {
        return $matches[1];
    }
    if (preg_match('/\A0([6-9][0-9]{9})\z/', $digits, $matches) === 1) {
        return $matches[1];
    }

    return null;
}

function srmsParentHasNormalizedPhoneColumn(PDO $pdo): bool
{
    $statement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM information_schema.columns
         WHERE table_schema = DATABASE()
           AND table_name = 'parents'
           AND column_name = 'normalized_phone'"
    );
    $statement->execute();
    return (int) $statement->fetchColumn() > 0;
}

function srmsParentMobileLockName(string $normalizedMobile): string
{
    return 'srms_parent_mobile_' . substr(hash('sha256', $normalizedMobile), 0, 40);
}

function srmsAcquireParentMobileLock(PDO $pdo, string $lockName): void
{
    $statement = $pdo->prepare('SELECT GET_LOCK(:lock_name, 10)');
    $statement->execute([':lock_name' => $lockName]);
    if ((int) $statement->fetchColumn() !== 1) {
        throw new RuntimeException('Parent account provisioning is busy. Please retry the registration.');
    }
}

function srmsReleaseParentMobileLock(PDO $pdo, string $lockName): void
{
    $statement = $pdo->prepare('SELECT RELEASE_LOCK(:lock_name)');
    $statement->execute([':lock_name' => $lockName]);
}

function srmsFindParentByMobile(
    PDO $pdo,
    string $normalizedMobile,
    bool $hasNormalizedPhoneColumn,
): ?array {
    $statement = $pdo->prepare(
        "SELECT parent.parent_id, parent.parent_name, parent.phone,
                parent.email, parent.status AS parent_status, parent.user_id,
                parent_user.username, parent_user.email AS user_email,
                parent_user.is_active, parent_user.must_change_password
         FROM parents parent
         INNER JOIN users parent_user ON parent_user.user_id = parent.user_id
         INNER JOIN user_roles user_role ON user_role.user_id = parent_user.user_id
         INNER JOIN roles role ON role.role_id = user_role.role_id
              AND role.role_name = 'PARENT'
         WHERE " . ($hasNormalizedPhoneColumn
            ? 'parent.normalized_phone = :normalized_mobile'
            : 'parent.parent_id > 0') . "
         ORDER BY parent.parent_id
         FOR UPDATE"
    );
    $statement->execute($hasNormalizedPhoneColumn
        ? [':normalized_mobile' => $normalizedMobile]
        : []);

    $matches = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (
            $hasNormalizedPhoneColumn
            || srmsNormalizeParentMobile((string) ($row['phone'] ?? '')) === $normalizedMobile
        ) {
            $matches[] = $row;
        }
    }
    if (count($matches) > 1) {
        throw new RuntimeException('More than one Parent profile uses this mobile number. Resolve the duplicate records before registering another child.');
    }

    return $matches[0] ?? null;
}

function srmsFindParentLoginAccount(
    PDO $pdo,
    string $normalizedMobile,
    bool $hasNormalizedPhoneColumn,
): ?array {
    $phoneCondition = $hasNormalizedPhoneColumn
        ? 'parent.normalized_phone = :normalized_mobile'
        : 'parent.parent_id > 0';
    $limit = $hasNormalizedPhoneColumn ? 'LIMIT 2' : '';
    $statement = $pdo->prepare(
        "SELECT DISTINCT parent.parent_id, parent.phone AS parent_phone,
                parent.status AS parent_status,
                parent_user.user_id, parent_user.username, parent_user.email,
                parent_user.password_hash, parent_user.is_active,
                parent_user.must_change_password,
                parent_user.failed_login_attempts, parent_user.locked_until
         FROM parents parent
         INNER JOIN users parent_user ON parent_user.user_id = parent.user_id
         INNER JOIN user_roles user_role ON user_role.user_id = parent_user.user_id
         INNER JOIN roles role ON role.role_id = user_role.role_id
              AND role.role_name = 'PARENT'
         WHERE parent.status = 'ACTIVE'
           AND {$phoneCondition}
         ORDER BY parent.parent_id
         {$limit}"
    );
    $statement->execute($hasNormalizedPhoneColumn
        ? [':normalized_mobile' => $normalizedMobile]
        : []);
    $matches = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        if (
            $hasNormalizedPhoneColumn
            || srmsNormalizeParentMobile((string) ($row['parent_phone'] ?? '')) === $normalizedMobile
        ) {
            $matches[] = $row;
        }
    }

    return count($matches) === 1 ? $matches[0] : null;
}

function srmsAssertParentUsernameAvailable(PDO $pdo, string $username, ?int $exceptUserId = null): void
{
    $statement = $pdo->prepare(
        'SELECT user_id FROM users WHERE username = :username LIMIT 1'
    );
    $statement->execute([':username' => $username]);
    $existingUserId = $statement->fetchColumn();
    if ($existingUserId !== false && (int) $existingUserId !== $exceptUserId) {
        throw new RuntimeException('This mobile number is already used by another login account. Ask an administrator to resolve the account conflict.');
    }
}
