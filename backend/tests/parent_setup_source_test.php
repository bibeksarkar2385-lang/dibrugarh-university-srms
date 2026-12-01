<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$projectRoot = dirname(__DIR__, 2);
$sources = [
    'hod' => file_get_contents($projectRoot . '/backend/api/admissions/hod.php'),
    'setup' => file_get_contents($projectRoot . '/backend/api/auth/parent-setup.php'),
    'warden' => file_get_contents($projectRoot . '/backend/api/admissions/warden.php'),
    'parent' => file_get_contents($projectRoot . '/backend/api/dashboard/parent.php'),
    'my_ward' => file_get_contents($projectRoot . '/backend/api/hostel/my-ward.php'),
    'parent_page' => file_get_contents($projectRoot . '/SRMS/dashboards/parent.html'),
    'vc_inspect' => file_get_contents($projectRoot . '/backend/api/students/vc-inspect.php'),
    'login' => file_get_contents($projectRoot . '/backend/api/auth/login.php'),
    'parent_accounts' => file_get_contents($projectRoot . '/backend/includes/parent_accounts.php'),
    'setup_page' => file_get_contents($projectRoot . '/SRMS/parent-setup.html'),
];
foreach ($sources as $source) {
    if (!is_string($source)) {
        fwrite(STDERR, "Unable to read a Parent setup source file.\n");
        exit(1);
    }
}

$checks = 0;
$failures = 0;
$check = static function (string $name, bool $passed) use (&$checks, &$failures): void {
    $checks++;
    if (!$passed) {
        $failures++;
    }
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
};

$check('normalizes the registered mobile and uses it as the Parent username',
    str_contains($sources['parent_accounts'], 'function srmsNormalizeParentMobile')
        && str_contains($sources['hod'], '$parentLoginId = $normalizedParentMobile;')
        && str_contains($sources['login'], 'srmsNormalizeParentMobile($loginIdentifier)')
        && str_contains($sources['login'], 'srmsFindParentLoginAccount('));
$check('creates the initial Parent password from the student DOB using password_hash',
    str_contains($sources['hod'], 'password_hash($dateOfBirth, PASSWORD_DEFAULT)')
        && str_contains($sources['hod'], 'must_change_password = 1')
        && str_contains($sources['hod'], 'VALUES (:username, :password_hash, :email, 1, 1)'));
$check('serializes account creation by normalized mobile and links siblings to the existing Parent',
    str_contains($sources['hod'], 'srmsAcquireParentMobileLock($pdo, $parentMobileLockName)')
        && str_contains($sources['hod'], 'srmsFindParentByMobile($pdo, $normalizedParentMobile')
        && str_contains($sources['hod'], 'INSERT INTO parent_student_relationships'));
$check('returns a password method hint without returning DOB or plaintext password',
    str_contains($sources['hod'], "'initial_password_method' =>")
        && !str_contains($sources['hod'], "'password' => \$dateOfBirth")
        && !str_contains($sources['hod'], "'date_of_birth' => \$dateOfBirth"));
$check('retains the legacy one-time setup path for accounts created before this flow',
    str_contains($sources['setup'], 'setup.token_hash = :token_hash')
        && str_contains($sources['setup'], 'setup.used_at IS NULL')
        && str_contains($sources['setup'], 'setup.expires_at > CURRENT_TIMESTAMP'));
$check('validates Parent login ID, token format, matching passwords, and minimum length',
    str_contains($sources['setup'], 'PARENT-[A-F0-9]{16}')
        && str_contains($sources['setup'], '[a-f0-9]{64}')
        && str_contains($sources['setup'], 'strlen($password) < 12')
        && str_contains($sources['setup'], 'hash_equals($password, $confirmation)'));
$check('accepts only an unused, unexpired token hashed against a Parent account',
    str_contains($sources['setup'], 'setup.token_hash = :token_hash')
        && str_contains($sources['setup'], 'setup.used_at IS NULL')
        && str_contains($sources['setup'], 'setup.expires_at > CURRENT_TIMESTAMP')
        && str_contains($sources['setup'], "role.role_name = 'PARENT'"));
$check('hashes the chosen password and consumes the token exactly once',
    str_contains($sources['setup'], 'password_hash($password, PASSWORD_DEFAULT)')
        && str_contains($sources['setup'], 'SET used_at = CURRENT_TIMESTAMP')
        && str_contains($sources['setup'], '$consume->rowCount() !== 1'));
$check('activates Parent access through the one-time setup transaction',
    str_contains($sources['setup'], 'is_active = 1')
        && str_contains($sources['setup'], "UPDATE parents SET status = 'ACTIVE'")
        && str_contains($sources['setup'], '$pdo->beginTransaction()')
        && str_contains($sources['setup'], '$pdo->commit()'));
$check('Warden acceptance remains separate from room allocation and parent activation',
    str_contains($sources['warden'], "'ACCEPT_ADMISSION'")
        && str_contains($sources['warden'], "'ALLOCATE_ADMISSION'")
        && !str_contains($sources['warden'], '$activateParent =')
        && !str_contains($sources['warden'], "if (\$admission['allocation_status'] !== 'ALLOCATED')"));
$check('Parent dashboard is scoped to linked students and includes pending and rejected admissions',
    str_contains($sources['parent'], 'WHERE relationship.parent_id = :parent_id')
        && !str_contains($sources['parent'], "admission.admission_status = 'CONFIRMED'")
        && str_contains($sources['parent'], 'admission.verification_status')
        && str_contains($sources['parent'], 'application_status')
        && !str_contains($sources['parent'], 'current_gate_status')
        && !str_contains($sources['my_ward'], 'gate_entry_exit')
        && str_contains($sources['parent'], 'MAX(admission_id)')
        && str_contains($sources['my_ward'], 'MAX(admission_id)'));
$check('Parent portal displays provisional admission and allocation-pending status',
    str_contains($sources['parent_page'], 'provisional_admission_id')
        && str_contains($sources['parent_page'], '"Room allocation pending"'));
$check('VC inspection endpoint is read-only, role-protected, and includes fee and allocation status',
    str_contains($sources['vc_inspect'], "requireSrmsRole('VICE_CHANCELLOR')")
        && str_contains($sources['vc_inspect'], "'fees' => \$fees")
        && str_contains($sources['vc_inspect'], "'room_allocation_status' =>")
        && !str_contains($sources['vc_inspect'], 'date_of_birth'));
$check('displays setup-link instructions and removes the fragment after successful setup',
    str_contains($sources['setup_page'], 'one-time link')
        && str_contains($sources['setup_page'], "history.replaceState(null, '', window.location.pathname)"));
$check('uses the Parent login ID and activates the account only after valid setup',
    str_contains($sources['login'], '$isParentLogin')
        && str_contains($sources['login'], "'PARENT_PORTAL'")
        && str_contains($sources['setup'], "UPDATE parents SET status = 'ACTIVE'")
        && !str_contains($sources['warden'], "parent.status = 'ACTIVE', parent_user.is_active = 1"));

printf("\n%d checks, %d failed\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
