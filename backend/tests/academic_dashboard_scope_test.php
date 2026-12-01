<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/academic_dashboard_scope.php';

$checks = 0;
$failures = 0;

function expectAcademicScope(bool $condition, string $label): void
{
    global $checks, $failures;
    $checks++;
    if ($condition) {
        echo "PASS {$label}\n";
        return;
    }

    $failures++;
    echo "FAIL {$label}\n";
}

$vc = srmsResolveAcademicDashboardScope(['VICE_CHANCELLOR'], []);
expectAcademicScope(
    $vc['access'] === 'university' && $vc['scope'] === 'university-wide',
    'VICE_CHANCELLOR receives university-wide scope',
);

$ccsaHod = srmsResolveAcademicDashboardScope(['HOD'], [3], 3);
expectAcademicScope(
    $ccsaHod['access'] === 'department'
        && $ccsaHod['department_ids'] === [3]
        && $ccsaHod['department_id'] === 3
        && $ccsaHod['scope'] === 'selected-department',
    'CCSA HOD receives the selected CCSA scope',
);

$otherHod = srmsResolveAcademicDashboardScope(['HOD'], [5], 5);
expectAcademicScope(
    $otherHod['access'] === 'department' && $otherHod['department_ids'] === [5],
    'another HOD receives its selected authorized department',
);

$multipleAssignments = srmsResolveAcademicDashboardScope(['HOD'], [3, 5, 3, 0], 3);
expectAcademicScope(
    $multipleAssignments['department_ids'] === [3],
    'multiple assignments do not widen the selected department scope',
);

$switchedDepartment = srmsResolveAcademicDashboardScope(['HOD'], [3, 5], 5);
expectAcademicScope(
    $switchedDepartment['department_ids'] === [5],
    'HOD may select another server-authorized department',
);

$multiRoleHod = srmsResolveAcademicDashboardScope(
    ['HOD', 'VICE_CHANCELLOR'],
    [3, 5],
    3,
    'HOD',
);
expectAcademicScope(
    $multiRoleHod['access'] === 'department'
        && $multiRoleHod['department_ids'] === [3],
    'HOD portal remains department-scoped even when another role is assigned',
);

$viceChancellorPortal = srmsResolveAcademicDashboardScope(
    ['HOD', 'VICE_CHANCELLOR'],
    [3],
    null,
    'VICE_CHANCELLOR',
);
expectAcademicScope(
    $viceChancellorPortal['access'] === 'university',
    'Vice Chancellor portal retains its university-wide access',
);

$unauthorizedDepartment = srmsResolveAcademicDashboardScope(['HOD'], [3], 5);
expectAcademicScope(
    $unauthorizedDepartment['access'] === 'denied',
    'HOD cannot select a department outside active assignments',
);

$missingContext = srmsResolveAcademicDashboardScope(['HOD'], [3]);
expectAcademicScope(
    $missingContext['access'] === 'denied',
    'HOD without a selected department context is denied',
);

$missingAssignment = srmsResolveAcademicDashboardScope(['HOD'], []);
expectAcademicScope(
    $missingAssignment['access'] === 'denied',
    'HOD without an assignment is denied',
);

foreach (['FACULTY', 'WARDEN', 'PARENT'] as $role) {
    $scope = srmsResolveAcademicDashboardScope([$role], [3]);
    expectAcademicScope(
        $scope['access'] === 'denied',
        "{$role} is denied academic dashboard access",
    );
}

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
