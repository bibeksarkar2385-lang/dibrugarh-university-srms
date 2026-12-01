<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../middleware/hostel_eligibility.php';

$checks = [
    'male student is eligible for boys hostel' =>
        srmsStudentEligibleForHostel('MALE', 'BOYS'),
    'female student is eligible for girls hostel' =>
        srmsStudentEligibleForHostel('FEMALE', 'GIRLS'),
    'recognized gender is eligible for mixed hostel' =>
        srmsStudentEligibleForHostel('OTHER', 'MIXED'),
    'female student is rejected from boys hostel' =>
        !srmsStudentEligibleForHostel('FEMALE', 'BOYS'),
    'male student is rejected from girls hostel' =>
        !srmsStudentEligibleForHostel('MALE', 'GIRLS'),
    'missing gender is rejected' =>
        !srmsStudentEligibleForHostel(null, 'MIXED'),
    'unknown hostel category is rejected' =>
        !srmsStudentEligibleForHostel('MALE', 'UNKNOWN'),
];

$eligibilitySql = srmsHostelEligibilitySql('student', 'residence.hostel_type');
$checks['Warden SQL scope enforces the same category policy'] =
    str_contains($eligibilitySql, "student.gender")
    && str_contains($eligibilitySql, "residence.hostel_type = 'BOYS'")
    && str_contains($eligibilitySql, "residence.hostel_type = 'GIRLS'")
    && str_contains($eligibilitySql, "residence.hostel_type = 'MIXED'");

$invalidSqlAliasRejected = false;
try {
    srmsHostelEligibilitySql('student; DROP TABLE students', 'residence.hostel_type');
} catch (InvalidArgumentException) {
    $invalidSqlAliasRejected = true;
}
$checks['eligibility SQL rejects untrusted identifiers'] = $invalidSqlAliasRejected;

$errorMessage = null;
try {
    srmsAssertStudentEligibleForHostel('FEMALE', 'BOYS');
} catch (InvalidArgumentException $exception) {
    $errorMessage = $exception->getMessage();
}
$checks['allocation validation returns a clear mismatch error'] =
    $errorMessage === 'The student does not meet the eligibility requirements for the selected hostel category.';

$failures = 0;
foreach ($checks as $name => $passed) {
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
    if (!$passed) {
        $failures++;
    }
}

printf("\n%d checks, %d failed\n", count($checks), $failures);
exit($failures === 0 ? 0 : 1);
