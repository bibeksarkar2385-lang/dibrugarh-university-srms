<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../api/admissions/workflow_helpers.php';
require_once __DIR__ . '/../middleware/academic_dashboard_scope.php';
require_once __DIR__ . '/../middleware/warden_hostel_scope.php';

$checks = 0;
$failures = 0;
$check = static function (string $name, bool $passed) use (&$checks, &$failures): void {
    $checks++;
    if (!$passed) {
        $failures++;
    }
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
};

$unitA = srmsAdmissionQuotaOptionForUnit(
    [
        'hostel_id' => 7,
        'hostel_code' => 'PNGBCN-A',
        'hostel_name' => 'Padmanath Gohain Baruah Chatra Nivas — Block A',
        'hostel_type' => 'BOYS',
        'status' => 'ACTIVE',
    ],
    ['hostel_code' => 'PNGBCN-A', 'quota_limit' => 3, 'reserved_seats' => 1, 'status' => 'APPROVED'],
    null,
    6,
);
$unitB = srmsAdmissionQuotaOptionForUnit(
    [
        'hostel_id' => 8,
        'hostel_code' => 'PNGBCN-B',
        'hostel_name' => 'Padmanath Gohain Baruah Chatra Nivas — Block B',
        'hostel_type' => 'BOYS',
        'status' => 'ACTIVE',
    ],
    ['hostel_code' => 'PNGBCN-B', 'quota_limit' => 8, 'reserved_seats' => 5, 'status' => 'APPROVED'],
    null,
    12,
);
$unitCWithoutOwnQuota = srmsAdmissionQuotaOptionForUnit(
    [
        'hostel_id' => 1,
        'hostel_code' => 'PNGBCN-C',
        'hostel_name' => 'Padmanath Gohain Baruah Chatra Nivas — Block C',
        'hostel_type' => 'BOYS',
        'status' => 'ACTIVE',
    ],
    null,
    ['hostel_code' => 'PNGBCN', 'quota_limit' => 9, 'reserved_seats' => 4, 'status' => 'APPROVED'],
    20,
);

$check(
    'PNGBCN-A option carries only A identity and quota',
    $unitA['code'] === 'PNGBCN-A'
        && $unitA['name'] === 'Padmanath Gohain Baruah Chatra Nivas — Block A'
        && $unitA['hostel_id'] === 7
        && $unitA['hostel_ids'] === [7]
        && $unitA['available_quota'] === 2
        && $unitA['available_beds'] === 6
        && $unitA['is_selectable'] === true,
);
$check(
    'PNGBCN-B quota remains independent from A',
    $unitB['code'] === 'PNGBCN-B'
        && $unitB['hostel_id'] === 8
        && $unitB['hostel_ids'] === [8]
        && $unitB['available_quota'] === 3
        && $unitB['available_quota'] !== $unitA['available_quota'],
);
$sharedQuotaOptions = [];
foreach ([
    ['hostel_id' => 7, 'hostel_code' => 'PNGBCN-A', 'hostel_name' => 'Block A', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE'],
    ['hostel_id' => 8, 'hostel_code' => 'PNGBCN-B', 'hostel_name' => 'Block B', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE'],
    ['hostel_id' => 1, 'hostel_code' => 'PNGBCN-C', 'hostel_name' => 'Block C', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE'],
] as $physicalUnit) {
    $sharedQuotaOptions[] = srmsAdmissionQuotaOptionForUnit(
        $physicalUnit,
        null,
        ['hostel_code' => 'PNGBCN', 'quota_limit' => 6, 'reserved_seats' => 2, 'status' => 'APPROVED'],
        20,
    );
}
$check(
    'PNGBCN-A, B and C remain distinct selectable units on the shared parent quota',
    array_column($sharedQuotaOptions, 'code') === ['PNGBCN-A', 'PNGBCN-B', 'PNGBCN-C']
        && array_column($sharedQuotaOptions, 'hostel_id') === [7, 8, 1]
        && array_column($sharedQuotaOptions, 'hostel_ids') === [[7], [8], [1]]
        && array_column($sharedQuotaOptions, 'is_selectable') === [true, true, true]
        && array_column($sharedQuotaOptions, 'quota_scope') === ['PARENT', 'PARENT', 'PARENT']
        && array_column($sharedQuotaOptions, 'quota_code') === ['PNGBCN', 'PNGBCN', 'PNGBCN']
        && array_column($sharedQuotaOptions, 'available_quota') === [4, 4, 4]
        && array_column($sharedQuotaOptions, 'unit_quota_configured') === [false, false, false]
        && str_contains($unitCWithoutOwnQuota['quota_message'], 'does not allocate a room or bed'),
);
$sharedQuotaWithPhysicalInventory = [];
foreach ([
    ['hostel_id' => 7, 'hostel_code' => 'PNGBCN-A', 'hostel_name' => 'Block A', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE', 'beds' => 0],
    ['hostel_id' => 8, 'hostel_code' => 'PNGBCN-B', 'hostel_name' => 'Block B', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE', 'beds' => 0],
    ['hostel_id' => 1, 'hostel_code' => 'PNGBCN-C', 'hostel_name' => 'Block C', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE', 'beds' => 4],
] as $physicalUnit) {
    $availableBeds = $physicalUnit['beds'];
    unset($physicalUnit['beds']);
    $sharedQuotaWithPhysicalInventory[] = srmsAdmissionQuotaOptionForUnit(
        $physicalUnit,
        null,
        ['hostel_code' => 'PNGBCN', 'quota_limit' => 9, 'reserved_seats' => 7, 'status' => 'APPROVED'],
        $availableBeds,
    );
}
$check(
    'shared PNGBCN quota stays available while units without physical beds remain disabled',
    array_column($sharedQuotaWithPhysicalInventory, 'available_quota') === [2, 2, 2]
        && array_column($sharedQuotaWithPhysicalInventory, 'available_beds') === [0, 0, 4]
        && array_column($sharedQuotaWithPhysicalInventory, 'is_selectable') === [false, false, true]
        && str_contains($sharedQuotaWithPhysicalInventory[0]['quota_message'], 'no configured vacant bed capacity'),
);
$check(
    'an otherwise valid unit quota cannot make an unconfigured physical unit selectable',
    srmsAdmissionQuotaOptionForUnit(
        ['hostel_id' => 2, 'hostel_code' => 'JCN', 'hostel_name' => 'Joymati Chatri Nivas', 'hostel_type' => 'GIRLS', 'status' => 'ACTIVE'],
        ['hostel_code' => 'JCN', 'quota_limit' => 4, 'reserved_seats' => 0, 'status' => 'APPROVED'],
        null,
        0,
    )['is_selectable'] === false,
);
$check(
    'an exact unit quota remains authoritative when configured',
    srmsAdmissionQuotaOptionForUnit(
        ['hostel_id' => 1, 'hostel_code' => 'PNGBCN-C', 'hostel_name' => 'Block C', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE'],
        ['quota_limit' => 4, 'reserved_seats' => 4, 'status' => 'APPROVED'],
        null,
        10,
    )['is_selectable'] === false
        && srmsAdmissionQuotaOptionForUnit(
            ['hostel_id' => 1, 'hostel_code' => 'PNGBCN-C', 'hostel_name' => 'Block C', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE'],
            ['quota_limit' => 4, 'reserved_seats' => 1, 'status' => 'PENDING'],
            ['hostel_code' => 'PNGBCN', 'quota_limit' => 6, 'reserved_seats' => 2, 'status' => 'APPROVED'],
            10,
        )['is_selectable'] === false,
);
$check(
    'shared parent quota must itself be approved and have seats available',
    srmsAdmissionQuotaOptionForUnit(
        ['hostel_id' => 1, 'hostel_code' => 'PNGBCN-C', 'hostel_name' => 'Block C', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE'],
        null,
        ['hostel_code' => 'PNGBCN', 'quota_limit' => 6, 'reserved_seats' => 2, 'status' => 'PENDING'],
        10,
    )['is_selectable'] === false
        && srmsAdmissionQuotaOptionForUnit(
            ['hostel_id' => 1, 'hostel_code' => 'PNGBCN-C', 'hostel_name' => 'Block C', 'hostel_type' => 'BOYS', 'status' => 'ACTIVE'],
            null,
            ['hostel_code' => 'PNGBCN', 'quota_limit' => 6, 'reserved_seats' => 6, 'status' => 'APPROVED'],
            10,
        )['is_selectable'] === false,
);
$inactiveUnit = srmsAdmissionQuotaOptionForUnit(
    ['hostel_id' => 1, 'hostel_code' => 'PNGBCN-C', 'hostel_name' => 'Block C', 'hostel_type' => 'BOYS', 'status' => 'INACTIVE'],
    ['quota_limit' => 4, 'reserved_seats' => 1, 'status' => 'APPROVED'],
    null,
    10,
);
$check(
    'an inactive physical unit is never selectable',
    $inactiveUnit['status'] === 'HOSTEL_INACTIVE'
        && $inactiveUnit['available_quota'] === 0
        && $inactiveUnit['is_selectable'] === false,
);

$assignedHod = srmsResolveAcademicDashboardScope(['HOD'], [3], 3, 'HOD');
$otherDepartment = srmsResolveAcademicDashboardScope(['HOD'], [3], 5, 'HOD');
$check(
    'HOD can use the assigned department scope',
    $assignedHod['access'] === 'department' && $assignedHod['department_id'] === 3,
);
$check(
    'HOD cannot use another department scope',
    $otherDepartment['access'] === 'denied',
);
$check(
    'an unassigned physical hostel is denied by Warden scope policy',
    srmsWardenHostelIdIsAssigned(1, [7, 8]) === false,
);

$projectRoot = dirname(__DIR__, 2);
$hodEndpoint = file_get_contents($projectRoot . '/backend/api/admissions/hod.php') ?: '';
$wardenEndpoint = file_get_contents($projectRoot . '/backend/api/admissions/warden.php') ?: '';
$sessionPolicy = file_get_contents($projectRoot . '/backend/middleware/session.php') ?: '';
$hodHtml = file_get_contents($projectRoot . '/SRMS/dashboards/hod.html') ?: '';
$apiJs = file_get_contents($projectRoot . '/SRMS/assets/js/api.js') ?: '';
$helpers = file_get_contents($projectRoot . '/backend/api/admissions/workflow_helpers.php') ?: '';

$check(
    'HOD admission endpoint retains backend HOD role and CSRF enforcement',
    str_contains($hodEndpoint, "requireSrmsRole('HOD');")
        && strpos($hodEndpoint, "requireSrmsRole('HOD');") < strpos($hodEndpoint, 'requireSrmsCsrfToken();'),
);
$check(
    'role mismatch produces the exact 403 JSON response shown to the user',
    str_contains($sessionPolicy, "'code' => 'ROLE_ACCESS_DENIED'")
        && str_contains($sessionPolicy, "'message' => 'You are not authorized to access this resource.'")
        && str_contains($sessionPolicy, "], 403);"),
);
$check(
    'HOD form reads options with GET and registers through POST to the admissions API',
    str_contains($apiJs, 'admissionHod: "/admissions/hod.php"')
        && str_contains($hodHtml, 'S.api.get("admissionHod")')
        && str_contains($hodHtml, 'S.api.upload("admissionHod", formData)'),
);
$check(
    'registration POST sends the cached CSRF token with the session cookie',
    str_contains($apiJs, 'headers["X-CSRF-Token"] = csrfToken;')
        && str_contains($apiJs, 'credentials: "include"'),
);
$check(
    'HOD department scope is resolved for options and registration',
    substr_count($hodEndpoint, 'srmsAdmissionHodDepartmentId($pdo, $user)') >= 2,
);
$check(
    'selected programme remains bound to the authenticated department',
    str_contains($hodEndpoint, 'AND department_id = :department_id'),
);
$check(
    'HOD saves the exact selected physical hostel ID and code',
    str_contains($hodEndpoint, "':hostel_id' => (int) \$quotaOption['hostel_id']")
        && str_contains($hodEndpoint, "':hostel_code' => \$hostelCode"),
);
$check(
    'HOD leaves room allocation to the Warden after verification',
    str_contains($hodEndpoint, 'admission_status, registration_status, verification_status, allocation_status, created_by)')
        && str_contains($hodEndpoint, "'PENDING', 'PENDING', 'PENDING', :created_by)")
        && !str_contains($hodEndpoint, 'srmsAdmissionAllocateAutomatically(')
        && !preg_match('/INSERT\s+INTO\s+room_allocations/i', $hodEndpoint)
        && str_contains($helpers, "'hostel_ids' => [\$selectedHostelId]"),
);
$check(
    'the HOD selector labels shared parent quota and keeps physical unit values',
    str_contains($hodHtml, '${hostel.code} · ${hostel.name}')
        && str_contains($hodHtml, 'selectable ? "" : "disabled"')
        && str_contains($hodHtml, 'hostel.quota_scope === "PARENT"')
        && str_contains($hodHtml, 'Shared ${hostel.parent_quota_code} quota')
        && str_contains($hodHtml, 'name="hostel_code"')
        && str_contains($hodHtml, 'room and bed later'),
);
$check(
    'the HOD field explains when no department quota seats are available without enabling blocked units',
    str_contains($hodHtml, 'id="admission-hostel-status"')
        && str_contains($hodHtml, 'No physical hostel unit can currently be selected because your department has no approved quota seats available.')
        && str_contains($hodHtml, 'hostel.is_selectable === true')
        && str_contains($hodHtml, 'selectable ? "" : "disabled"'),
);
$check(
    'HOD consumes the applicable unit or parent quota in the registration transaction',
    str_contains($hodEndpoint, "'PARENT' => strtoupper((string) \$selectedGroup['hostel_code'])")
        && str_contains($hodEndpoint, "\$quotaOption['quota_code']")
        && str_contains($hodEndpoint, "':hostel_code' => \$lockedQuotaCode")
        && str_contains($hodEndpoint, '$pdo->beginTransaction();')
        && str_contains($hodEndpoint, 'FOR UPDATE'),
);
$check(
    'role-gate 403 is explained without bypassing authorization',
    str_contains($hodHtml, 'error?.data?.code === "ROLE_ACCESS_DENIED"')
        && str_contains($hodHtml, 'Sign in through the HOD portal again'),
);
$check(
    'academic registration validation identifies programme, semester, and admission year separately',
    str_contains($hodEndpoint, "\$errors['program_id']")
        && str_contains($hodEndpoint, "\$errors['semester_number']")
        && str_contains($hodEndpoint, "\$errors['admission_year']"),
);
$check(
    'HOD dashboard displays server field errors and highlights the affected controls',
    str_contains($hodHtml, 'error?.data?.errors')
        && str_contains($hodHtml, 'Please correct these fields:')
        && str_contains($hodHtml, 'field.setAttribute("aria-invalid", "true")')
        && str_contains($hodHtml, 'markAdmissionFieldErrors(error)'),
);
$check(
    'parent mobile validation requirement is visible at the input',
    str_contains($hodHtml, 'Enter an Indian mobile number with 10 digits')
        && str_contains($hodEndpoint, 'Enter a valid Indian 10-digit parent or guardian mobile number.'),
);
$check(
    'HOD submission cannot edit or delete existing student records',
    preg_match('/\bUPDATE\s+students\b|\bDELETE\s+FROM\s+(?:students|student_admissions)\b/i', $hodEndpoint) === 0
        && str_contains($hodEndpoint, 'INSERT INTO students')
        && str_contains($hodEndpoint, 'INSERT INTO student_admissions'),
);

$queueSqlStart = strpos($wardenEndpoint, 'SELECT admission.admission_id');
$queueSqlEnd = $queueSqlStart === false ? false : strpos($wardenEndpoint, '$statement->execute([', $queueSqlStart);
$queueSql = $queueSqlStart === false || $queueSqlEnd === false
    ? ''
    : substr($wardenEndpoint, $queueSqlStart, $queueSqlEnd - $queueSqlStart);
$check(
    'assigned Warden can receive admissions preferred for the selected physical unit',
    str_contains($queueSql, 'application.preferred_hostel_id = :application_preferred_hostel_id')
        && str_contains($queueSql, 'admission.hostel_code IN (:hostel_code, :physical_hostel_code)')
        && str_contains($queueSql, "admission.admission_status IN ('PROVISIONAL', 'CONFIRMED')")
        && !str_contains($queueSql, "admission.verification_status = 'VERIFIED'"),
);
$check(
    'Warden queue remains bounded to the selected active assignment',
    str_contains($wardenEndpoint, "requireSrmsRole('HOSTEL_WARDEN');")
        && str_contains($wardenEndpoint, "!in_array(\$hostelId, \$scope['hostel_ids'], true)"),
);
$check(
    'Warden queue accepts physical-unit allocation exceptions without widening hostel scope',
    str_contains($queueSql, 'exception.hostel_code IN (:exception_hostel_code, :exception_physical_hostel_code)')
        && str_contains($wardenEndpoint, 'scoped_exception.hostel_code IN (:exception_code, :exception_physical_code)'),
);
$check(
    'Warden acceptance and room allocation are separate actions',
    str_contains($wardenEndpoint, "'ACCEPT_ADMISSION'")
        && str_contains($wardenEndpoint, "'ALLOCATE_ADMISSION'")
        && str_contains($wardenEndpoint, "'ADMISSION_ACCEPTED'")
        && str_contains($wardenEndpoint, "'ROOM_ALLOCATED'")
        && str_contains($wardenEndpoint, "'ADMISSION_REJECTED'")
        && str_contains($wardenEndpoint, "'allocation_status' => (string) \$admission['allocation_status']"),
);
$documentEndpoint = file_get_contents($projectRoot . '/backend/api/admissions/document.php') ?: '';
$admissionCommon = file_get_contents($projectRoot . '/backend/api/admissions/common.php') ?: '';
$admissionHistory = file_get_contents($projectRoot . '/backend/api/admissions/history.php') ?: '';
$vcDashboard = file_get_contents($projectRoot . '/backend/api/dashboard/university.php') ?: '';
$parentDashboard = file_get_contents($projectRoot . '/backend/api/hostel/my-ward.php') ?: '';
$check(
    'Warden document access matches the assigned physical hostel unit',
    str_contains($documentEndpoint, 'application.preferred_hostel_id = :preferred_hostel_id')
        && str_contains($documentEndpoint, 'allocation.hostel_id = :allocated_hostel_id'),
);
$check(
    'Warden admission lookup and history match the assigned application unit',
    str_contains($admissionCommon, 'assignment.hostel_id = :hostel_id')
        && str_contains($admissionCommon, 'application.preferred_hostel_id = :hostel_id')
        && str_contains($admissionCommon, 'admissionHasHostelAccess(PDO $pdo, array $user, string $hostelCode, ?int $studentId = null)')
        && !str_contains($admissionHistory, 'h.details'),
);
$check(
    'VC and Parent dashboards read the committed admission, application, and allocation states',
    str_contains($vcDashboard, 'operational_admissions')
        && str_contains($vcDashboard, 'awaiting_allocation')
        && str_contains($vcDashboard, 'application_status')
        && str_contains($parentDashboard, 'application_status')
        && str_contains($parentDashboard, 'admission_allocation_status')
        && str_contains($parentDashboard, 'WHERE psr.parent_id = :pid'),
);

printf("\n%d checks, %d failed\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
