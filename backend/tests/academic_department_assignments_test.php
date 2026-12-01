<?php

declare(strict_types=1);

require_once __DIR__ . '/../middleware/academic_dashboard_scope.php';

$checks = 0;
$failures = 0;

function expectDepartmentAssignments(bool $condition, string $label): void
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

$pdo = new PDO('sqlite::memory:');
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
$pdo->exec(
    "CREATE TABLE departments (
        department_id INTEGER PRIMARY KEY,
        department_code TEXT NOT NULL,
        department_name TEXT NOT NULL,
        status TEXT NOT NULL
    );
    CREATE TABLE staff_profiles (
        staff_id INTEGER PRIMARY KEY,
        user_id INTEGER NOT NULL,
        status TEXT NOT NULL
    );
    CREATE TABLE teaching_assignments (
        assignment_id INTEGER PRIMARY KEY,
        staff_id INTEGER NOT NULL,
        teaching_department_id INTEGER NOT NULL,
        status TEXT NOT NULL
    );"
);
$pdo->exec(
    "INSERT INTO departments VALUES
        (3, 'CCSA', 'Centre for Computer Science and Applications', 'ACTIVE'),
        (4, 'MATH', 'Mathematics', 'ACTIVE'),
        (5, 'CLOSED', 'Inactive Department', 'INACTIVE'),
        (6, 'CS', 'Computer Science', 'ACTIVE'),
        (7, 'IMP_BIO', 'Centre for Studies in Biotechnology and Bioinformatics', 'ACTIVE');
     INSERT INTO staff_profiles VALUES
        (20, 101, 'ACTIVE'),
        (21, 102, 'INACTIVE');
     INSERT INTO teaching_assignments VALUES
        (100, 20, 3, 'ACTIVE'),
        (101, 20, 4, 'ACTIVE'),
        (102, 20, 3, 'ACTIVE'),
        (103, 20, 5, 'ACTIVE'),
        (106, 20, 6, 'ACTIVE'),
        (107, 20, 7, 'ACTIVE'),
        (104, 20, 4, 'ENDED'),
        (105, 21, 3, 'ACTIVE');"
);

$authorized = srmsAcademicDashboardDepartmentOptions($pdo, 101);
$authorizedIds = array_column($authorized, 'department_id');
$authorizedById = array_column($authorized, null, 'department_id');
expectDepartmentAssignments(
    $authorizedIds === [4, 7, 3],
    'only active assignments to approved active departments are authorized',
);
expectDepartmentAssignments(
    $authorizedById[7]['department_name'] === 'Centre for Biotechnology and Bioinformatics',
    'legacy department names are returned with the approved display name',
);
expectDepartmentAssignments(
    !array_key_exists('department_code', $authorizedById[7]),
    'department codes are not exposed in HOD department options',
);
expectDepartmentAssignments(
    !in_array(6, $authorizedIds, true),
    'unapproved Computer Science record cannot be selected for HOD access',
);
expectDepartmentAssignments(
    srmsAcademicDashboardDepartmentOptions($pdo, 102) === [],
    'inactive staff profile does not authorize department access',
);
expectDepartmentAssignments(
    srmsAcademicDashboardDepartmentOptions($pdo, 999) === [],
    'account without a staff assignment receives no departments',
);

echo "\n{$checks} checks, {$failures} failed\n";
exit($failures === 0 ? 0 : 1);
