<?php

declare(strict_types=1);

// CLI-only test of the allocation access policy. No database, no network.
//   php backend/tests/allocation_scope_test.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../middleware/allocation_scope.php';

$failures = 0;
$total = 0;

function check(string $name, array $result, string $access, array $hostels = [], array $students = [], ?string $code = null): void
{
    global $failures, $total;
    $total++;

    $ok = $result['access'] === $access
        && $result['hostel_ids'] === $hostels
        && $result['student_ids'] === $students
        && ($code === null || $result['code'] === $code);

    if (!$ok) {
        $failures++;
    }

    printf("%-4s %s\n", $ok ? 'PASS' : 'FAIL', $name);
    if (!$ok) {
        fwrite(STDERR, '     got: ' . json_encode($result) . "\n");
    }
}

$r = 'srmsResolveAllocationScope';

check('SYSTEM_ADMIN sees all', $r(['SYSTEM_ADMIN'], [], [], []), 'all');
check('CHIEF_WARDEN sees all', $r(['CHIEF_WARDEN'], [], [], []), 'all');
check('HOSTEL_WARDEN limited to assigned hostels', $r(['HOSTEL_WARDEN'], [3, 5], [], []), 'scoped', [3, 5]);
check('HOSTEL_WARDEN without assignment denied', $r(['HOSTEL_WARDEN'], [], [], []), 'denied', [], [], 'NO_ALLOCATION_SCOPE');
check('ASSOCIATE_CHIEF_WARDEN limited to assigned hostels', $r(['ASSOCIATE_CHIEF_WARDEN'], [1], [], []), 'scoped', [1]);
check('ASSOCIATE_CHIEF_WARDEN without assignment denied', $r(['ASSOCIATE_CHIEF_WARDEN'], [], [], []), 'denied', [], [], 'NO_ALLOCATION_SCOPE');
check('STUDENT sees only own record', $r(['STUDENT'], [], [42], []), 'scoped', [], [42]);
check('STUDENT without linked profile denied', $r(['STUDENT'], [], [], []), 'denied', [], [], 'NO_ALLOCATION_SCOPE');
check('PARENT sees only linked wards', $r(['PARENT'], [], [], [7, 8]), 'scoped', [], [7, 8]);
check('PARENT without wards denied', $r(['PARENT'], [], [], []), 'denied', [], [], 'NO_ALLOCATION_SCOPE');
check('VICE_CHANCELLOR sees all university allocations', $r(['VICE_CHANCELLOR'], [], [], []), 'all');
check(
    'HOD portal cannot use another assigned role for allocation access',
    $r(['HOD', 'VICE_CHANCELLOR'], [], [], [], 'HOD'),
    'denied',
    [],
    [],
    'ROLE_ACCESS_DENIED',
);
check(
    'Warden portal stays on selected assigned hostel despite broader roles',
    $r(['HOSTEL_WARDEN', 'SYSTEM_ADMIN'], [3, 5], [], [], 'HOSTEL_WARDEN', 5),
    'scoped',
    [5],
);
check(
    'Warden portal rejects an unassigned selected hostel',
    $r(['HOSTEL_WARDEN'], [3, 5], [], [], 'HOSTEL_WARDEN', 9),
    'denied',
    [],
    [],
    'NO_ALLOCATION_SCOPE',
);
check(
    'Warden portal without selected hostel is denied',
    $r(['HOSTEL_WARDEN'], [3, 5], [], [], 'HOSTEL_WARDEN'),
    'denied',
    [],
    [],
    'NO_ALLOCATION_SCOPE',
);
check('REGISTRAR denied (default-deny)', $r(['REGISTRAR'], [], [], []), 'denied', [], [], 'ROLE_ACCESS_DENIED');
check('FACULTY denied', $r(['FACULTY'], [], [], []), 'denied', [], [], 'ROLE_ACCESS_DENIED');
check('HOD denied', $r(['HOD'], [], [], []), 'denied', [], [], 'ROLE_ACCESS_DENIED');
check('PREFECT denied', $r(['PREFECT'], [], [], []), 'denied', [], [], 'ROLE_ACCESS_DENIED');
check('FLOOR_SECRETARY denied', $r(['FLOOR_SECRETARY'], [], [], []), 'denied', [], [], 'ROLE_ACCESS_DENIED');
check('SECURITY_GUARD denied', $r(['SECURITY_GUARD'], [], [], []), 'denied', [], [], 'ROLE_ACCESS_DENIED');
check('LIBRARY_STAFF denied', $r(['LIBRARY_STAFF'], [], [], []), 'denied', [], [], 'ROLE_ACCESS_DENIED');
check('No roles denied', $r([], [1], [2], [3]), 'denied', [], [], 'ROLE_ACCESS_DENIED');
check('Unknown role denied', $r(['SOMETHING_ELSE'], [1], [2], [3]), 'denied', [], [], 'ROLE_ACCESS_DENIED');

$mutationCases = [
    'HOSTEL_WARDEN portal can mutate allocations' => [
        ['active_portal' => 'HOSTEL_WARDEN', 'roles' => ['HOSTEL_WARDEN']],
        true,
    ],
    'VC portal is monitoring-only' => [
        ['active_portal' => 'VICE_CHANCELLOR', 'roles' => ['VICE_CHANCELLOR', 'HOSTEL_WARDEN']],
        false,
    ],
    'HOD cannot mutate allocations' => [
        ['active_portal' => 'HOD', 'roles' => ['HOD']],
        false,
    ],
    'Parent cannot mutate allocations' => [
        ['active_portal' => 'PARENT', 'roles' => ['PARENT']],
        false,
    ],
    'System administrator does not inherit Warden authority' => [
        ['active_portal' => 'SYSTEM_ADMIN', 'roles' => ['SYSTEM_ADMIN']],
        false,
    ],
    'Associate Chief Warden is read-only for room allocations' => [
        ['active_portal' => 'ASSOCIATE_CHIEF_WARDEN', 'roles' => ['ASSOCIATE_CHIEF_WARDEN']],
        false,
    ],
];
foreach ($mutationCases as $name => [$user, $expected]) {
    $total++;
    $ok = srmsCanMutateRoomAllocations($user) === $expected;
    $failures += $ok ? 0 : 1;
    printf("%-4s %s\n", $ok ? 'PASS' : 'FAIL', $name);
}

// Ids only count for the role that owns them (no leaking across roles).
check('STUDENT cannot use ward ids', $r(['STUDENT'], [], [42], [7, 8]), 'scoped', [], [42]);
check('STUDENT cannot use warden hostel ids', $r(['STUDENT'], [3], [42], []), 'scoped', [], [42]);
check('PARENT cannot use own-student id', $r(['PARENT'], [], [42], [7]), 'scoped', [], [7]);
check('HOSTEL_WARDEN cannot use student ids', $r(['HOSTEL_WARDEN'], [3], [42], [7]), 'scoped', [3]);
check('STUDENT + PARENT gets union', $r(['STUDENT', 'PARENT'], [], [42], [7]), 'scoped', [], [42, 7]);
check('HOSTEL_WARDEN + STUDENT gets both scopes', $r(['HOSTEL_WARDEN', 'STUDENT'], [3], [42], []), 'scoped', [3], [42]);
check('Full role wins over scoped role', $r(['STUDENT', 'CHIEF_WARDEN'], [], [42], []), 'all');

// Garbage ids are discarded.
check('Garbage ids filtered', $r(['HOSTEL_WARDEN'], [0, -4, 'abc', '7', 7, null, 2.5], [], []), 'scoped', [7]);
check('Only garbage ids => denied', $r(['STUDENT'], [], [0, -1, 'x'], []), 'denied', [], [], 'NO_ALLOCATION_SCOPE');

printf("\n%d checks, %d failed\n", $total, $failures);
exit($failures === 0 ? 0 : 1);
