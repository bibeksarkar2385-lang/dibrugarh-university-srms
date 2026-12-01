<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/hod_nc_dc_helpers.php';

$checks = 0;
$failures = 0;

function expectNcDcHelper(bool $condition, string $label): void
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

$metrics = srmsNormalizeNcDcAttendanceMetrics(20, 15, null);
expectNcDcHelper(
    $metrics['attendance_percentage'] === 75.0,
    'attendance percentage is calculated from supplied class counts',
);
expectNcDcHelper(
    srmsNormalizeNcDcAttendanceMetrics(null, null, '62.5')['attendance_percentage'] === 62.5,
    'manually entered percentage is preserved without class counts',
);
expectNcDcHelper(
    srmsNormalizeNcDcAttendanceMetrics(null, null, null)['attendance_percentage'] === null,
    'omitted attendance figures remain unavailable',
);

foreach ([[20, null, null], [10, 11, null], [10, 5, 40], [-1, 0, null], [10, 5, 101]] as $invalid) {
    try {
        srmsNormalizeNcDcAttendanceMetrics($invalid[0], $invalid[1], $invalid[2]);
        expectNcDcHelper(false, 'invalid attendance figures are rejected');
    } catch (InvalidArgumentException) {
        expectNcDcHelper(true, 'invalid attendance figures are rejected');
    }
}

expectNcDcHelper(
    srmsNcDcAuditMetadata('{"semester_id":4}') === ['semester_id' => 4],
    'valid audit metadata is decoded',
);
expectNcDcHelper(
    srmsNcDcAuditMetadata('invalid') === [],
    'invalid audit metadata does not fabricate values',
);

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
