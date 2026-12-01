<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/academic_attendance_access.php';

$checks = 0;
$failures = 0;

function expectAttendanceAccess(bool $condition, string $label): void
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

expectAttendanceAccess(
    !srmsOnlineAttendanceAccessAllowed(['active_portal' => 'HOD', 'roles' => ['HOD']]),
    'HOD portal cannot use online attendance workflows',
);
expectAttendanceAccess(
    srmsOnlineAttendanceAccessAllowed(['active_portal' => 'FACULTY', 'roles' => ['HOD', 'FACULTY']]),
    'faculty portal access remains available to faculty users',
);
expectAttendanceAccess(
    srmsOnlineAttendanceAccessAllowed(['active_portal' => 'SYSTEM_ADMIN', 'roles' => ['SYSTEM_ADMIN']]),
    'system administrator attendance access remains unchanged',
);

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
