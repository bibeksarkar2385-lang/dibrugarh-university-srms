<?php

declare(strict_types=1);

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/academic_dashboard_scope.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    srmsSessionJson([
        'success' => false,
        'message' => 'Method not allowed.',
    ], 405);
}

requireAnySrmsRole(['HOD']);
$user = getCurrentSrmsUser();
$activeDepartmentId = (int) $user['active_department_id'];

try {
    $pdo = getDatabaseConnection();
    $departments = srmsAcademicDashboardDepartmentOptions(
        $pdo,
        (int) $user['user_id'],
    );
} catch (Throwable $exception) {
    error_log('SRMS HOD department context lookup failed: ' . $exception->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Unable to load authorized department assignments.',
    ], 503);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    srmsSessionJson([
        'success' => true,
        'data' => [
            'active_department_id' => $activeDepartmentId,
            'departments' => $departments,
        ],
    ]);
}

requireSrmsCsrfToken();
$input = json_decode(file_get_contents('php://input') ?: '', true);
$requestedDepartmentId = is_array($input)
    ? filter_var(
        $input['department_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]],
    )
    : false;

if (!is_int($requestedDepartmentId)) {
    srmsSessionJson([
        'success' => false,
        'code' => 'DEPARTMENT_REQUIRED',
        'message' => 'Select an authorized department.',
    ], 400);
}

$targetDepartment = null;
foreach ($departments as $department) {
    if ($department['department_id'] === $requestedDepartmentId) {
        $targetDepartment = $department;
        break;
    }
}

if ($targetDepartment === null) {
    srmsSessionJson([
        'success' => false,
        'code' => 'HOD_DEPARTMENT_FORBIDDEN',
        'message' => 'You are not authorized for the selected department.',
    ], 403);
}

if ($requestedDepartmentId === $activeDepartmentId) {
    srmsSessionJson([
        'success' => true,
        'message' => 'Department context is unchanged.',
        'data' => [
            'active_department_id' => $activeDepartmentId,
            'department' => $targetDepartment,
        ],
    ]);
}

$currentDepartment = null;
foreach ($departments as $department) {
    if ($department['department_id'] === $activeDepartmentId) {
        $currentDepartment = $department;
        break;
    }
}

if ($currentDepartment === null) {
    srmsSessionJson([
        'success' => false,
        'message' => 'Your active department assignment is unavailable. Sign in again.',
    ], 403);
}

try {
    $audit = $pdo->prepare(
        "INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, old_values,
             new_values, ip_address, user_agent)
         VALUES
            (:user_id, 'HOD_DEPARTMENT_CONTEXT_SWITCH', 'AUTH', 'users',
             :record_id, :old_values, :new_values, :ip_address, :user_agent)"
    );
    $audit->execute([
        ':user_id' => $user['user_id'],
        ':record_id' => $user['user_id'],
        ':old_values' => json_encode(
            ['department_id' => $activeDepartmentId],
            JSON_THROW_ON_ERROR,
        ),
        ':new_values' => json_encode(
            ['department_id' => $requestedDepartmentId],
            JSON_THROW_ON_ERROR,
        ),
        ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        ':user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
            ? substr($_SERVER['HTTP_USER_AGENT'], 0, 500)
            : null,
    ]);

    $_SESSION['active_department_id'] = $requestedDepartmentId;

    srmsSessionJson([
        'success' => true,
        'message' => 'Department context updated.',
        'data' => [
            'active_department_id' => $requestedDepartmentId,
            'department' => $targetDepartment,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS HOD department context switch failed: ' . $exception->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Unable to update department context.',
    ], 503);
}
