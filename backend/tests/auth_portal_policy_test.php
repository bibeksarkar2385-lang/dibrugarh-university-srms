<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../middleware/auth_portal_policy.php';

$checks = [
    'VC portal exposes VC and Registrar roles' =>
        srmsAuthPortalRoleCandidates('VC_PORTAL') === ['VICE_CHANCELLOR', 'REGISTRAR'],
    'HOD portal exposes HOD and Faculty roles' =>
        srmsAuthPortalRoleCandidates('HOD_PORTAL') === ['HOD', 'FACULTY'],
    'Warden portal exposes only authorized Warden roles' =>
        srmsAuthPortalRoleCandidates('WARDEN_PORTAL') === [
            'HOSTEL_WARDEN',
            'ASSOCIATE_CHIEF_WARDEN',
            'CHIEF_WARDEN',
        ],
    'Parent portal is isolated to the Parent role' =>
        srmsAuthPortalRoleCandidates('PARENT_PORTAL') === ['PARENT'],
    'Unknown portal cannot resolve to roles' =>
        srmsAuthPortalRoleCandidates('SYSTEM_ADMIN') === [],
    'Raw legacy roles are not selectable as public portals' =>
        array_reduce(
            ['VICE_CHANCELLOR', 'REGISTRAR', 'HOD', 'FACULTY', 'HOSTEL_WARDEN',
             'ASSOCIATE_CHIEF_WARDEN', 'CHIEF_WARDEN', 'PARENT', 'SYSTEM_ADMIN',
             'STUDENT', 'SECURITY_GUARD', 'LIBRARY_STAFF'],
            static fn (bool $allDenied, string $portal): bool =>
                $allDenied && srmsAuthPortalRoleCandidates($portal) === [],
            true,
        ),
    'Four canonical portal families are the only public choices' =>
        array_keys(array_filter([
            'VC_PORTAL' => srmsAuthPortalRoleCandidates('VC_PORTAL'),
            'HOD_PORTAL' => srmsAuthPortalRoleCandidates('HOD_PORTAL'),
            'WARDEN_PORTAL' => srmsAuthPortalRoleCandidates('WARDEN_PORTAL'),
            'PARENT_PORTAL' => srmsAuthPortalRoleCandidates('PARENT_PORTAL'),
        ])) === ['VC_PORTAL', 'HOD_PORTAL', 'WARDEN_PORTAL', 'PARENT_PORTAL'],
];

$failures = 0;
foreach ($checks as $name => $passed) {
    echo ($passed ? 'PASS ' : 'FAIL ') . $name . "\n";
    if (!$passed) $failures++;
}

printf("\n%d checks, %d failed\n", count($checks), $failures);
exit($failures === 0 ? 0 : 1);
