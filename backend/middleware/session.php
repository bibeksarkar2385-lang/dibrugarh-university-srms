<?php

/**
 * SRMS secure session and authorization middleware.
 * Compatible with existing requireSrmsRole() and requireAnySrmsRole().
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/academic_dashboard_scope.php';
require_once __DIR__ . '/allocation_scope.php';
require_once __DIR__ . '/warden_hostel_scope.php';

/**
 * Send JSON responses consistently.
 */
function srmsSessionJson(array $data, int $status = 200): void
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');

    echo json_encode($data, JSON_UNESCAPED_SLASHES);
    exit;
}

/**
 * Restrict browser access to the SRMS frontend origins.
 */
function srmsSendCorsHeaders(): void
{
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

    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';

    if (in_array($origin, $allowedOrigins, true)) {
        header("Access-Control-Allow-Origin: {$origin}");
        header('Access-Control-Allow-Credentials: true');
        header('Vary: Origin');
    }

    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
}

/**
 * Start the SRMS PHP session.
 */
function startSrmsSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('SRMSSESSID');

    $isHttps = isset($_SERVER['HTTPS'])
        && $_SERVER['HTTPS'] !== 'off';

    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    if (!session_start()) {
        throw new RuntimeException(
            'Unable to start the SRMS session.'
        );
    }
}

/**
 * Create or retrieve the CSRF token for the current session.
 */
function getSrmsCsrfToken(): string
{
    startSrmsSession();

    if (
        empty($_SESSION['csrf_token'])
        || !is_string($_SESSION['csrf_token'])
    ) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Validate CSRF token on state-changing requests.
 */
function requireSrmsCsrfToken(): void
{
    startSrmsSession();

    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';

    if (
        !is_string($provided)
        || !is_string($expected)
        || $provided === ''
        || $expected === ''
        || !hash_equals($expected, $provided)
    ) {
        srmsSessionJson([
            'success' => false,
            'message' => 'Invalid or missing CSRF token.',
        ], 403);
    }
}

/**
 * Revalidate the current user against MySQL.
 * The database remains the authority for account status and roles.
 */
function getCurrentSrmsUser(): ?array
{
    startSrmsSession();

    $userId = $_SESSION['user_id'] ?? null;

    if (!$userId || !is_numeric($userId)) {
        return null;
    }

    try {
        $pdo = getDatabaseConnection();

        $statement = $pdo->prepare(
            "SELECT
                u.user_id,
                u.username,
                u.email,
                u.is_active,
                u.must_change_password,
                GROUP_CONCAT(
                    DISTINCT r.role_name
                    ORDER BY r.role_name
                    SEPARATOR ','
                ) AS assigned_roles
            FROM users u
            LEFT JOIN user_roles ur
                ON ur.user_id = u.user_id
            LEFT JOIN roles r
                ON r.role_id = ur.role_id
            WHERE u.user_id = :user_id
            GROUP BY
                u.user_id,
                u.username,
                u.email,
                u.is_active,
                u.must_change_password
            LIMIT 1"
        );

        $statement->execute([
            ':user_id' => (int) $userId,
        ]);

        $user = $statement->fetch(PDO::FETCH_ASSOC);

        if (!$user || !(bool) $user['is_active']) {
            $_SESSION = [];
            session_regenerate_id(true);
            session_destroy();

            return null;
        }

        $roles = array_values(array_filter(
            array_map(
                'trim',
                explode(',', (string) ($user['assigned_roles'] ?? ''))
            )
        ));

        if ($roles === []) {
            $_SESSION = [];
            session_regenerate_id(true);
            session_destroy();

            return null;
        }

        $activePortal = $_SESSION['active_portal'] ?? null;
        if (!is_string($activePortal) || !in_array($activePortal, $roles, true)) {
            $_SESSION = [];
            session_regenerate_id(true);
            session_destroy();

            return null;
        }

        $activeDepartmentId = null;
        if (in_array($activePortal, ['HOD', 'FACULTY'], true)) {
            $activeDepartmentId = filter_var(
                $_SESSION['active_department_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]],
            );
            $authorizedDepartments = srmsAcademicDashboardDepartmentOptions(
                $pdo,
                (int) $user['user_id'],
            );
            $authorizedDepartmentIds = array_column(
                $authorizedDepartments,
                'department_id',
            );

            if (
                !is_int($activeDepartmentId)
                || !in_array($activeDepartmentId, $authorizedDepartmentIds, true)
            ) {
                $_SESSION = [];
                session_regenerate_id(true);
                session_destroy();

                return null;
            }
        }

        $activeHostelId = null;
        if ($activePortal === 'HOSTEL_WARDEN') {
            $activeHostelId = filter_var(
                $_SESSION['active_hostel_id'] ?? null,
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]],
            );
            $activeHostels = srmsGetActiveWardenHostelAssignments(
                $pdo,
                (int) $user['user_id'],
            );

            if (
                !is_int($activeHostelId)
                || !srmsWardenHostelIdIsAssigned(
                    $activeHostelId,
                    array_column($activeHostels, 'hostel_id'),
                )
            ) {
                $_SESSION = [];
                session_regenerate_id(true);
                session_destroy();

                return null;
            }
        }

        $publicPortalRoles = [
            'VICE_CHANCELLOR',
            'REGISTRAR',
            'HOD',
            'FACULTY',
            'HOSTEL_WARDEN',
            'CHIEF_WARDEN',
            'ASSOCIATE_CHIEF_WARDEN',
            'PARENT',
        ];
        $effectiveRoles = in_array($activePortal, $publicPortalRoles, true)
            ? [$activePortal]
            : $roles;
        $_SESSION['roles'] = $effectiveRoles;

        return [
            'user_id' => (int) $user['user_id'],
            'username' => $user['username'],
            'email' => $user['email'],
            'roles' => $effectiveRoles,
            'assigned_roles' => $roles,
            'active_portal' => $activePortal,
            'must_change_password' =>
                (bool) $user['must_change_password'],
            'active_department_id' => $activeDepartmentId,
            'active_hostel_id' => $activeHostelId,
        ];

    } catch (Throwable $exception) {
        error_log(
            'SRMS session verification failed: '
            . $exception->getMessage()
        );

        srmsSessionJson([
            'success' => false,
            'message' => 'Unable to verify the current session.',
        ], 503);
    }
}

/**
 * Require an authenticated user.
 */
function requireSrmsAuthentication(): array
{
    $user = getCurrentSrmsUser();

    if ($user === null) {
        srmsSessionJson([
            'success' => false,
            'message' => 'Authentication is required.',
        ], 401);
    }

    return $user;
}

/**
 * Require one specific role.
 */
function requireSrmsRole(string $requiredRole): void
{
    requireAnySrmsRole([$requiredRole]);
}

/**
 * Require at least one of the specified roles.
 *
 * Users must change their initial password before accessing
 * normal role-protected application resources.
 */
function requireAnySrmsRole(array $requiredRoles): void
{
    $user = requireSrmsAuthentication();

    // Mandatory first-login password-change restriction.
    if ($user['must_change_password']) {
        srmsSessionJson([
            'success' => false,
            'code' => 'PASSWORD_CHANGE_REQUIRED',
            'message' => 'You must change your initial password before accessing this resource.',
            'redirect' => '/change-password.html',
        ], 403);
    }

    $activePortal = $_SESSION['active_portal'] ?? null;
    $publicPortalRoles = [
        'VICE_CHANCELLOR',
        'REGISTRAR',
        'HOD',
        'FACULTY',
        'HOSTEL_WARDEN',
        'CHIEF_WARDEN',
        'ASSOCIATE_CHIEF_WARDEN',
        'PARENT',
    ];
    $effectiveRoles = in_array($activePortal, $publicPortalRoles, true)
        ? [$activePortal]
        : $user['roles'];
    if (array_intersect($requiredRoles, $effectiveRoles) === []) {
        srmsSessionJson([
            'success' => false,
            'code' => 'ROLE_ACCESS_DENIED',
            'message' => 'You are not authorized to access this resource.',
        ], 403);
    }
}
