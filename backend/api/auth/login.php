
<?php

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/academic_dashboard_scope.php';
require_once __DIR__ . '/../../middleware/warden_hostel_scope.php';
require_once __DIR__ . '/../../middleware/auth_portal_policy.php';
require_once __DIR__ . '/../../config/demo_scope.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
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

$input = json_decode(file_get_contents('php://input') ?: '', true);

if (!is_array($input)) {
    srmsSessionJson([
        'success' => false,
        'message' => 'Invalid JSON request.'
    ], 400);
}

$portal = strtoupper(trim((string) ($input['portal'] ?? '')));
$portalCandidates = srmsAuthPortalRoleCandidates($portal);
$isParentLogin = $portal === 'PARENT_PORTAL';
$isWardenLoginId = $portal === 'WARDEN_PORTAL'
    && isset($input['login_id'])
    && is_string($input['login_id']);
$loginIdentifier = trim((string) (
    ($isParentLogin || $isWardenLoginId)
        ? ($input['login_id'] ?? '')
        : ($input['email'] ?? $input['username'] ?? '')
));
if ($isParentLogin) {
    require_once __DIR__ . '/../../includes/parent_accounts.php';
    $normalizedParentMobile = srmsNormalizeParentMobile($loginIdentifier);
    if ($normalizedParentMobile !== null) {
        $loginIdentifier = $normalizedParentMobile;
    }
}
$email = strtolower($loginIdentifier);
$password = (string) ($input['password'] ?? '');
$requestedDepartmentId = null;
$requestedHostelId = null;

if ($portalCandidates === []) {
    srmsSessionJson([
        'success' => false,
        'message' => 'Invalid portal selection.',
    ], 400);
}

if (
    ($isParentLogin || $isWardenLoginId
        ? ($loginIdentifier === '' || strlen($loginIdentifier) > 190)
        : !filter_var($email, FILTER_VALIDATE_EMAIL))
    || $password === ''
) {
    srmsSessionJson([
        'success' => false,
        'message' => $isParentLogin
            ? 'Parent Login ID, password and portal are required.'
        : 'Valid email or login ID, password and portal are required.'
    ], 400);
}

foreach (['department_id', 'hostel_id'] as $contextKey) {
    if (
        isset($input[$contextKey])
        && filter_var(
            $input[$contextKey],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        ) === false
    ) {
        srmsSessionJson([
            'success' => false,
            'message' => 'The selected account context is invalid.',
        ], 400);
    }
}
$departmentContext = filter_var(
    $input['department_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]],
);
$hostelContext = filter_var(
    $input['hostel_id'] ?? null,
    FILTER_VALIDATE_INT,
    ['options' => ['min_range' => 1]],
);
$requestedDepartmentId = is_int($departmentContext) ? $departmentContext : null;
$requestedHostelId = is_int($hostelContext) ? $hostelContext : null;

try {
    $pdo = getDatabaseConnection();
    $selectedDepartment = null;
    $selectedHostel = null;

    if (
        $portal === 'HOD_PORTAL'
        && $requestedDepartmentId !== null
    ) {
        $departmentStatement = $pdo->prepare(
            "SELECT department_id, department_name, status
             FROM departments
             WHERE department_id = :department_id
             LIMIT 1"
        );
        $departmentStatement->execute([
            ':department_id' => $requestedDepartmentId,
        ]);
        $selectedDepartment = $departmentStatement->fetch(PDO::FETCH_ASSOC);

        if (!$selectedDepartment) {
            srmsSessionJson([
                'success' => false,
                'code' => 'DEPARTMENT_NOT_FOUND',
                'message' => 'The selected department was not found.',
            ], 404);
        }

        if ($selectedDepartment['status'] !== 'ACTIVE') {
            srmsSessionJson([
                'success' => false,
                'code' => 'DEPARTMENT_INACTIVE',
                'message' => 'The selected department is inactive.',
            ], 403);
        }

        $directoryEntry = srmsDepartmentDirectoryEntry($selectedDepartment);
        if ($directoryEntry === null) {
            srmsSessionJson([
                'success' => false,
                'code' => 'DEPARTMENT_NOT_APPROVED',
                'message' => 'The selected department is unavailable for this portal.',
            ], 403);
        }

        $selectedDepartment = $directoryEntry;
    }

    if (
        $portal === 'WARDEN_PORTAL'
        && $requestedHostelId !== null
    ) {
        srmsDemoAssertHostelConfiguration($pdo);
        if (
            SRMS_DEMO_SCOPE_ENABLED
            && !srmsDemoHostelSelectionIdIsValid((int) $requestedHostelId)
        ) {
            srmsSessionJson([
                'success' => false,
                'code' => 'HOSTEL_OUTSIDE_DEMO_SCOPE',
                'message' => 'The selected hostel is outside the approved demo scope.',
            ], 403);
        }
        $hostelStatement = $pdo->prepare(
            'SELECT hostel_id, hostel_code, hostel_name, status
             FROM hostels
             WHERE hostel_id = :hostel_id
             LIMIT 1'
        );
        $hostelStatement->execute([':hostel_id' => $requestedHostelId]);
        $selectedHostelRow = $hostelStatement->fetch(PDO::FETCH_ASSOC);

        if (!$selectedHostelRow) {
            srmsSessionJson([
                'success' => false,
                'code' => 'HOSTEL_NOT_FOUND',
                'message' => 'The selected hostel was not found.',
            ], 404);
        }
        if ($selectedHostelRow['status'] !== 'ACTIVE') {
            srmsSessionJson([
                'success' => false,
                'code' => 'HOSTEL_INACTIVE',
                'message' => 'The selected hostel is inactive.',
            ], 403);
        }

        $selectedHostel = [
            'hostel_id' => (int) $selectedHostelRow['hostel_id'],
            'hostel_name' => srmsCleanHostelDisplayName(
                (string) $selectedHostelRow['hostel_code'],
                (string) $selectedHostelRow['hostel_name'],
            ),
        ];
    }

    if ($isParentLogin && $normalizedParentMobile !== null) {
        $user = srmsFindParentLoginAccount(
            $pdo,
            $normalizedParentMobile,
            srmsParentHasNormalizedPhoneColumn($pdo),
        );
    } else {
        $identifierColumn = ($isParentLogin || $isWardenLoginId) ? 'username' : 'email';
        $statement = $pdo->prepare(
            "SELECT user_id, username, email, password_hash,
                    is_active, must_change_password,
                    failed_login_attempts, locked_until
             FROM users
             WHERE {$identifierColumn} = :login_identifier
             LIMIT 1"
        );

        $statement->execute([':login_identifier' => $loginIdentifier]);
        $user = $statement->fetch(PDO::FETCH_ASSOC);
    }

    // Perform a dummy verification for nonexistent accounts.
    if (!$user) {
        password_verify(
            $password,
            '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2uheWG/igi'
        );

        srmsSessionJson([
            'success' => false,
            'message' => 'Invalid credentials or portal.'
        ], 401);
    }

    $userId = (int) $user['user_id'];

    if (!(bool) $user['is_active']) {
        srmsSessionJson([
            'success' => false,
            'message' => 'This account is unavailable.'
        ], 403);
    }

    if (
        !empty($user['locked_until'])
        && strtotime($user['locked_until']) > time()
    ) {
        srmsSessionJson([
            'success' => false,
            'message' => 'Account temporarily locked. Try again later.'
        ], 429);
    }

    if (!password_verify($password, $user['password_hash'])) {
        $update = $pdo->prepare(
            "UPDATE users
             SET failed_login_attempts = failed_login_attempts + 1,
                 locked_until = CASE
                     WHEN failed_login_attempts + 1 >= 5
                     THEN DATE_ADD(NOW(), INTERVAL 15 MINUTE)
                     ELSE locked_until
                 END
             WHERE user_id = :id"
        );

        $update->execute([':id' => $userId]);

        srmsSessionJson([
            'success' => false,
            'message' => 'Invalid credentials or portal.'
        ], 401);
    }

    $rolesStatement = $pdo->prepare(
        "SELECT r.role_name
         FROM user_roles ur
         JOIN roles r ON r.role_id = ur.role_id
         WHERE ur.user_id = :id"
    );

    $rolesStatement->execute([':id' => $userId]);
    $roles = $rolesStatement->fetchAll(PDO::FETCH_COLUMN);

    $portal = null;
    foreach ($portalCandidates as $candidate) {
        if (in_array($candidate, $roles, true)) {
            $portal = $candidate;
            break;
        }
    }

    if ($portal === null) {
        srmsSessionJson([
            'success' => false,
            'code' => 'AUTHENTICATION_FAILED',
            'message' => 'Invalid credentials or portal.'
        ], 401);
    }

    if (in_array($portal, ['HOD', 'FACULTY'], true)) {
        $authorizedDepartments = srmsAcademicDashboardDepartmentOptions(
            $pdo,
            $userId,
        );

        if ($authorizedDepartments === []) {
            srmsSessionJson([
                'success' => false,
                'code' => $portal . '_DEPARTMENT_UNASSIGNED',
                'message' => 'Your account has no active department assignment. Contact the system administrator.',
            ], 403);
        }

        if ($requestedDepartmentId === null) {
            srmsSessionJson([
                'success' => false,
                'code' => 'DEPARTMENT_CONTEXT_REQUIRED',
                'message' => 'Select one of your authorized department assignments.',
                'data' => ['departments' => $authorizedDepartments],
            ], 409);
        }

        $departmentAuthorized = false;
        foreach ($authorizedDepartments as $department) {
            if ($department['department_id'] === $requestedDepartmentId) {
                $departmentAuthorized = true;
                $selectedDepartment = $department;
                break;
            }
        }

        if (!$departmentAuthorized) {
            srmsSessionJson([
                'success' => false,
                'code' => $portal . '_DEPARTMENT_FORBIDDEN',
                'message' => 'Your account is not authorized for the selected department.',
            ], 403);
        }
    }

    if ($portal === 'HOSTEL_WARDEN') {
        $authorizedHostels = srmsGetActiveWardenHostelAssignments($pdo, $userId);
        if ($authorizedHostels === []) {
            srmsSessionJson([
                'success' => false,
                'code' => 'WARDEN_HOSTEL_UNASSIGNED',
                'message' => 'Your Warden account has no active hostel assignment. Contact the system administrator.',
            ], 403);
        }

        if ($requestedHostelId === null) {
            $contextHostels = $authorizedHostels;
            if (SRMS_DEMO_SCOPE_ENABLED) {
                $authorizedDemoHostels = srmsDemoVisibleHostelIds(
                    array_map('intval', array_column($authorizedHostels, 'hostel_id')),
                );
                $contextHostels = array_values(array_filter(
                    $authorizedHostels,
                    static fn (array $hostel): bool =>
                        in_array((int) $hostel['hostel_id'], $authorizedDemoHostels, true),
                ));
            }

            if ($contextHostels === []) {
                srmsSessionJson([
                    'success' => false,
                    'code' => 'WARDEN_HOSTEL_UNASSIGNED',
                    'message' => 'No active hostel assignment is available for this portal.',
                ], 403);
            }

            srmsSessionJson([
                'success' => false,
                'code' => 'HOSTEL_CONTEXT_REQUIRED',
                'message' => 'Select one of your authorized hostel assignments.',
                'data' => ['hostels' => $contextHostels],
            ], 409);
        }

        if (SRMS_DEMO_SCOPE_ENABLED) {
            $authorizedDemoHostels = srmsDemoVisibleHostelIds(
                array_map('intval', array_column($authorizedHostels, 'hostel_id')),
            );
            $resolvedHostels = srmsDemoResolveHostelSelection(
                (int) $requestedHostelId,
                $authorizedDemoHostels,
                false,
            );
            if ($resolvedHostels === null) {
                srmsSessionJson([
                    'success' => false,
                    'code' => 'WARDEN_HOSTEL_FORBIDDEN',
                    'message' => 'Your Warden account is not authorized for the selected hostel.',
                ], 403);
            }
            $requestedHostelId = $resolvedHostels[0];
        } elseif (!srmsWardenHostelIdIsAssigned(
            (int) $requestedHostelId,
            array_column($authorizedHostels, 'hostel_id'),
        )) {
            srmsSessionJson([
                'success' => false,
                'code' => 'WARDEN_HOSTEL_FORBIDDEN',
                'message' => 'Your Warden account is not authorized for the selected hostel.',
            ], 403);
        }
    }

    $update = $pdo->prepare(
        "UPDATE users
         SET failed_login_attempts = 0,
             locked_until = NULL,
             last_login_at = NOW()
         WHERE user_id = :id"
    );

    $update->execute([':id' => $userId]);

    startSrmsSession();
    session_regenerate_id(true);

    $_SESSION = [];
    $_SESSION['user_id'] = $userId;
    $_SESSION['roles'] = $roles;
    $_SESSION['active_portal'] = $portal;
    $_SESSION['authenticated_at'] = time();
    if (in_array($portal, ['HOD', 'FACULTY'], true)) {
        $_SESSION['active_department_id'] = $requestedDepartmentId;
        $selectedDepartment['department_id'] = (int) $selectedDepartment['department_id'];
    }
    if ($portal === 'HOSTEL_WARDEN') {
        $_SESSION['active_hostel_id'] = $requestedHostelId;
    }

    $csrfToken = getSrmsCsrfToken();

    srmsSessionJson([
        'success' => true,
        'status' => 'success',
        'message' => 'Authentication successful.',
        'csrf_token' => $csrfToken,
        'must_change_password' =>
            (bool) $user['must_change_password'],
        'user' => [
            'user_id' => $userId,
            'username' => $user['username'],
            'email' => $user['email'],
            'role' => $portal,
            'roles' => $roles,
            'must_change_password' =>
                (bool) $user['must_change_password'],
            'active_department_id' => $requestedDepartmentId,
            'active_hostel_id' => $requestedHostelId,
            'department' => $selectedDepartment === null
                ? null
                : [
                    'department_id' => $selectedDepartment['department_id'],
                    'department_name' => $selectedDepartment['department_name'],
                    'department_type' => $selectedDepartment['department_type'],
                ],
            'hostel' => $selectedHostel,
        ]
    ]);

} catch (Throwable $exception) {
    error_log('SRMS authentication error: ' . $exception->getMessage());

    srmsSessionJson([
        'success' => false,
        'message' => 'Authentication service temporarily unavailable.'
    ], 503);
}

