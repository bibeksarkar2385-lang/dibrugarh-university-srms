<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/academic_nc_dc_report_scope.php';

$checks = 0;
$failures = 0;

function expectNcDcReportScope(bool $condition, string $label): void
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

$hod = [
    'active_portal' => 'HOD',
    'roles' => ['HOD'],
    'active_department_id' => 17,
];
$hodScope = srmsResolveNcDcReportScope($hod);
expectNcDcReportScope(
    $hodScope['allowed'] && $hodScope['department_id'] === 17,
    'HOD report scope is derived from the authenticated department',
);
expectNcDcReportScope(
    !srmsResolveNcDcReportScope($hod, 18)['allowed'],
    'HOD cannot request another department report',
);

$viceChancellor = [
    'active_portal' => 'VICE_CHANCELLOR',
    'roles' => ['VICE_CHANCELLOR'],
    'active_department_id' => null,
];
expectNcDcReportScope(
    srmsResolveNcDcReportScope($viceChancellor)['scope'] === 'university-wide',
    'VC receives university-wide report scope',
);
expectNcDcReportScope(
    srmsResolveNcDcReportScope($viceChancellor, 18)['department_id'] === 18,
    'VC can filter the university-wide report to a department',
);

foreach (['WARDEN', 'PARENT', 'FACULTY'] as $role) {
    expectNcDcReportScope(
        !srmsResolveNcDcReportScope([
            'active_portal' => $role,
            'roles' => [$role],
            'active_department_id' => 17,
        ])['allowed'],
        "{$role} cannot access the HOD/VC NC/DC report endpoint",
    );
}

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
