<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/hod_academic_update_scope.php';

$checks = 0;
$failures = 0;

function expectHodUpdate(bool $condition, string $label): void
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
expectHodUpdate(
    srmsHodAcademicUpdateDepartment($hod) === 17,
    'HOD write context uses its authenticated department',
);

$wrongPortal = $hod;
$wrongPortal['active_portal'] = 'VICE_CHANCELLOR';
expectHodUpdate(
    srmsHodAcademicUpdateDepartment($wrongPortal) === null,
    'another portal cannot use HOD write context',
);

$missingRole = $hod;
$missingRole['roles'] = ['FACULTY'];
expectHodUpdate(
    srmsHodAcademicUpdateDepartment($missingRole) === null,
    'non-HOD account cannot use HOD write context',
);

$missingDepartment = $hod;
$missingDepartment['active_department_id'] = null;
expectHodUpdate(
    srmsHodAcademicUpdateDepartment($missingDepartment) === null,
    'missing department context is denied',
);

foreach ([0, 1, 5, 9.99, 10, '0', '6.75', '10.00'] as $grade) {
    expectHodUpdate(
        srmsIsValidSemesterGrade($grade),
        "grade {$grade} is within the supported range",
    );
}

foreach ([-0.01, 10.01, '1.234', '1e1', 'invalid', null] as $grade) {
    expectHodUpdate(
        !srmsIsValidSemesterGrade($grade),
        'invalid grade is rejected',
    );
}

expectHodUpdate(
    srmsIsValidSemesterGrade(null, true) && srmsIsValidSemesterGrade('', true),
    'optional CGPA can be omitted',
);

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
