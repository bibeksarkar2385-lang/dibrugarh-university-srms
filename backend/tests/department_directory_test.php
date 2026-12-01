<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/department_directory.php';

$checks = 0;
$failures = 0;

function expectDepartmentDirectory(bool $condition, string $label): void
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

expectDepartmentDirectory(
    count(SRMS_APPROVED_DEPARTMENT_NAMES) === 39,
    'approved department master contains all 39 names',
);
expectDepartmentDirectory(
    srmsCanonicalDepartmentName('Department of Computer Science & Engineering, DUIET')
        === 'Department of Computer Science and Engineering (DUIET)',
    'DUIET legacy label resolves to its approved display name',
);
expectDepartmentDirectory(
    srmsCanonicalDepartmentName('Centre for Studies in Biotechnology and Bioinformatics')
        === 'Centre for Biotechnology and Bioinformatics',
    'legacy biotechnology centre label resolves to its approved display name',
);
expectDepartmentDirectory(
    srmsCanonicalDepartmentName('Mathematics') === 'Department of Mathematics',
    'legacy Mathematics label resolves to its approved display name',
);
expectDepartmentDirectory(
    srmsCanonicalDepartmentName('Computer Science') === null,
    'unapproved Computer Science row is excluded',
);

$entry = srmsDepartmentDirectoryEntry([
    'department_id' => '3',
    'department_name' => 'Centre for Computer Science and Applications',
    'department_code' => 'IMP_INTERNAL',
]);
expectDepartmentDirectory(
    $entry === [
        'department_id' => 3,
        'department_name' => 'Centre for Computer Science and Applications',
        'department_type' => 'Centre',
    ],
    'public entry contains only the internal id and approved name/type',
);
expectDepartmentDirectory(
    srmsDepartmentDirectoryEntry([
        'department_id' => '4',
        'department_name' => 'Computer Science',
    ]) === null,
    'unapproved department record cannot become a public selector option',
);

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
