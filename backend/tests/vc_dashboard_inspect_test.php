<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string) file_get_contents($root . '/' . $path);
$vcDashboard = $read('SRMS/dashboards/vc.html');
$directory = $read('SRMS/pages/student-directory.html');
$staging = $read('SRMS/pages/student-import.html');
$universityApi = $read('backend/api/dashboard/university.php');
$inspectApi = $read('backend/api/students/vc-inspect.php');

$checks = [
    'operational admissions include separate admission_id and student_id values' =>
        str_contains($universityApi, 'admission.admission_id, admission.student_id')
        && str_contains($universityApi, "['admission_id', 'student_id'")
        && str_contains($vcDashboard, 'a.student_id'),
    'VC admissions render Inspect for every row with a valid database student_id' =>
        str_contains($vcDashboard, '<th>Inspect</th>')
        && str_contains($vcDashboard, 'Number.isSafeInteger(Number(a.student_id))')
        && str_contains($vcDashboard, 'inspect_student_id='),
    'missing student identifiers show an explicit status instead of silently hiding the action' =>
        str_contains($vcDashboard, 'Inspection unavailable: student ID missing'),
    'admission and registration statuses do not gate the Inspect action' =>
        str_contains($vcDashboard, 'admissions.map(a => `<tr>')
        && !str_contains($vcDashboard, 'canInspect'),
    'Inspect route opens the existing VC detail loader only for VC sessions' =>
        str_contains($directory, 'new URLSearchParams(window.location.search).get("inspect_student_id")')
        && str_contains($directory, 'if (isVc && inspectStudentId !== null)')
        && str_contains($directory, 'void inspectStudent(inspectStudentId)'),
    'directory Inspect continues to use each row’s unique student_id' =>
        str_contains($directory, 'data-inspect-student="${S.esc(student.student_id)}"')
        && str_contains($directory, 'S.api.get("studentVcInspect", { student_id: String(studentId) })'),
    'staging Inspect retains its existing staging-record handler' =>
        str_contains($staging, 'class="btn btn-ghost inspect-record-btn"')
        && str_contains($staging, 'showStudentDetails(stagedRecords[index])'),
    'VC inspect endpoint requires VC role and validates the supplied student_id' =>
        str_contains($inspectApi, "requireSrmsRole('VICE_CHANCELLOR')")
        && str_contains($inspectApi, "['options' => ['min_range' => 1]]")
        && str_contains($inspectApi, "'Student record not found.'"),
    'inspect response safely includes available optional record sections without exposing DOB' =>
        str_contains($inspectApi, '\'guardians\' => $guardians')
        && str_contains($inspectApi, '\'admission_history\' => $admissionHistory')
        && str_contains($inspectApi, '\'gate_movements\' => $gateMovements')
        && !str_contains($inspectApi, 'student.date_of_birth'),
    'detail view handles absent hostel, guardian, history, gate, and fee data' =>
        str_contains($directory, 'No room allocation recorded')
        && str_contains($directory, 'No linked parent or guardian details.')
        && str_contains($directory, 'No admission history recorded.')
        && str_contains($directory, 'No gate movements recorded.')
        && str_contains($directory, 'No fee records.'),
];

$failures = 0;
foreach ($checks as $name => $passed) {
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
    if (!$passed) {
        $failures++;
    }
}

printf("\n%d checks, %d failed\n", count($checks), $failures);
exit($failures === 0 ? 0 : 1);
