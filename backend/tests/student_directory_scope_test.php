<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../middleware/student_directory_scope.php';
require __DIR__ . '/../config/demo_scope.php';
$directorySource = file_get_contents(__DIR__ . '/../api/students/directory.php');
$directoryUi = file_get_contents(__DIR__ . '/../../SRMS/pages/student-directory.html');

$failures = 0;
$total = 0;

function checkDirectory(string $name, bool $condition): void
{
    global $failures, $total;
    $total++;
    if (!$condition) {
        $failures++;
    }
    printf("%-4s %s\n", $condition ? 'PASS' : 'FAIL', $name);
}

$emptyFilters = srmsNormalizeStudentDirectoryFilters([]);
checkDirectory(
    'Directory requests default to current boarders for legacy clients',
    srmsNormalizeStudentDirectoryMode([]) === 'boarders',
);
checkDirectory(
    'All-students mode is explicitly selectable',
    srmsNormalizeStudentDirectoryMode(['directory_mode' => 'all']) === 'all',
);
try {
    srmsNormalizeStudentDirectoryMode(['directory_mode' => ['all']]);
    checkDirectory('Directory mode rejects non-string values', false);
} catch (InvalidArgumentException) {
    checkDirectory('Directory mode rejects non-string values', true);
}
$vc = [
    'active_portal' => 'VICE_CHANCELLOR',
    'roles' => ['VICE_CHANCELLOR'],
];
$registrar = [
    'active_portal' => 'REGISTRAR',
    'roles' => ['REGISTRAR'],
];
$hod = [
    'active_portal' => 'HOD',
    'roles' => ['HOD'],
    'active_department_id' => 14,
];
$warden = [
    'active_portal' => 'HOSTEL_WARDEN',
    'roles' => ['HOSTEL_WARDEN'],
    'active_hostel_id' => 6,
];
$parent = [
    'active_portal' => 'PARENT',
    'roles' => ['PARENT'],
];

checkDirectory(
    'VC receives university-wide scope for combined filters',
    srmsResolveStudentDirectoryScope(
        $vc,
        array_merge($emptyFilters, ['department_id' => 14, 'hostel_id' => 6]),
    )['access'] === 'all',
);
checkDirectory(
    'HOD scope is fixed to the authenticated department',
    srmsResolveStudentDirectoryScope($hod, $emptyFilters)['department_id'] === 14,
);
checkDirectory(
    'HOD cannot widen scope with a forged department ID',
    srmsResolveStudentDirectoryScope(
        $hod,
        array_merge($emptyFilters, ['department_id' => 15]),
    )['code'] === 'FILTER_OUTSIDE_SCOPE',
);
$hodHostelScope = srmsResolveStudentDirectoryScope(
    $hod,
    array_merge($emptyFilters, ['hostel_id' => 7]),
);
checkDirectory(
    'HOD may select a hostel while retaining the authenticated department scope',
    $hodHostelScope['access'] === 'scoped'
        && $hodHostelScope['department_id'] === 14
        && $hodHostelScope['hostel_id'] === null,
);
$hodPhysicalHostelSelections = array_map(
    static fn (int $hostelId): ?array => srmsDemoResolveHostelSelection(
        $hostelId,
        srmsDemoHostelIds(),
        false,
    ),
    [7, 8, 1, 4, 2],
);
checkDirectory(
    'HOD physical unit selections remain distinct across boys and girls hostels',
    $hodPhysicalHostelSelections === [[7], [8], [1], [4], [2]],
);
checkDirectory(
    'Warden scope is fixed to the selected assigned hostel',
    srmsResolveStudentDirectoryScope($warden, $emptyFilters)['hostel_id'] === 6,
);
checkDirectory(
    'Warden cannot widen scope with a forged hostel ID',
    srmsResolveStudentDirectoryScope(
        $warden,
        array_merge($emptyFilters, ['hostel_id' => 7]),
    )['code'] === 'FILTER_OUTSIDE_SCOPE',
);
checkDirectory(
    'Registrar portal receives the VC directory scope',
    srmsResolveStudentDirectoryScope($registrar, $emptyFilters)['access'] === 'all',
);
checkDirectory(
    'Parent directory scope is restricted to linked students',
    srmsResolveStudentDirectoryScope($parent, $emptyFilters)['access'] === 'linked',
);
checkDirectory(
    'All category includes MIXED by leaving category unrestricted',
    $emptyFilters['hostel_type'] === 'ALL',
);
checkDirectory(
    'MIXED is an accepted hostel category filter',
    srmsNormalizeStudentDirectoryFilters(['hostel_type' => 'MIXED'])['hostel_type'] === 'MIXED',
);
checkDirectory(
    'Pagination defaults to a bounded page size',
    $emptyFilters['page'] === 1 && $emptyFilters['page_size'] === 25,
);
checkDirectory(
    'Programme and admission-status filters normalize for VC use',
    srmsNormalizeStudentDirectoryFilters([
        'program_id' => '42',
        'admission_status' => 'confirmed',
    ])['program_id'] === 42
        && srmsNormalizeStudentDirectoryFilters([
            'admission_status' => 'confirmed',
        ])['admission_status'] === 'CONFIRMED',
);
checkDirectory(
    'VC all-students mode avoids the staging-only cohort join and returns hostel units',
    is_string($directorySource)
        && str_contains($directorySource, "&& !in_array(\$scope['role'], ['VICE_CHANCELLOR', 'REGISTRAR'], true)")
        && str_contains($directorySource, "'programmes' => \$programmes")
        && str_contains($directorySource, "'hostel_code' => (string) \$hostel['hostel_code']"),
);
checkDirectory(
    'HOD directory returns physical hostel units instead of one grouped PNGBCN choice',
    is_string($directorySource)
        && str_contains($directorySource, "if (SRMS_DEMO_SCOPE_ENABLED && \$scope['role'] === 'HOD')")
        && str_contains($directorySource, "!in_array(\$scope['role'], ['HOSTEL_WARDEN', 'HOD'], true)")
        && str_contains($directorySource, "p.department_id = :scope_department_id"),
);
checkDirectory(
    'HOD hostel changes refresh the list and preserve the selection in the URL',
    is_string($directoryUi)
        && str_contains($directoryUi, 'getElementById("directory-hostel").addEventListener("change"')
        && str_contains($directoryUi, 'syncHostelFilterInUrl(hostelId)')
        && str_contains($directoryUi, 'sessionStorage.setItem(hodHostelStorageKey, hostelId)')
        && str_contains($directoryUi, 'pendingDirectoryLoad = true'),
);

foreach ([
    ['hostel_type' => 'UNKNOWN'],
    ['page_size' => '101'],
    ['page' => '0'],
    ['department_id' => '0'],
    ['program_id' => 'not-an-id'],
    ['admission_status' => 'PENDING'],
    ['search' => str_repeat('x', 121)],
] as $invalidQuery) {
    try {
        srmsNormalizeStudentDirectoryFilters($invalidQuery);
        checkDirectory('Invalid directory filters are rejected: ' . implode(',', array_keys($invalidQuery)), false);
    } catch (InvalidArgumentException) {
        checkDirectory('Invalid directory filters are rejected: ' . implode(',', array_keys($invalidQuery)), true);
    }
}

printf("\n%d checks, %d failed\n", $total, $failures);
exit($failures === 0 ? 0 : 1);
