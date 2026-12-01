<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../api/admissions/workflow_helpers.php';

$checks = 0;
$failures = 0;
$check = static function (string $name, bool $passed) use (&$checks, &$failures): void {
    $checks++;
    if (!$passed) {
        $failures++;
    }
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
};

$root = dirname(__DIR__, 2);
$read = static fn (string $path): string => (string) file_get_contents($root . '/' . $path);
$hod = $read('backend/api/admissions/hod.php');
$warden = $read('backend/api/admissions/warden.php');
$migration = $read('database/migrations/013_connected_admission_workflow.sql');
$roomApi = $read('backend/api/hostels/rooms.php');
$allocationPage = $read('SRMS/pages/allocations.html');
$wardenPage = $read('SRMS/dashboards/warden.html');

$expectedEvents = [
    'ADMISSION_CREATED',
    'REGISTRATION_UPDATED',
    'ADMISSION_REJECTED',
    'ADMISSION_ACCEPTED',
    'ADMISSION_RETURNED',
    'ROOM_ALLOCATED',
];
preg_match_all("/'([A-Z_]+)'/", $migration, $migrationEvents);
$migrationEventSet = array_values(array_unique(array_intersect($expectedEvents, $migrationEvents[1] ?? [])));
sort($migrationEventSet);
$expectedEventSet = $expectedEvents;
sort($expectedEventSet);
$check('pending version 013 preserves and supports every admission history event', $migrationEventSet === $expectedEventSet);
$check('HOD registration records ADMISSION_CREATED', str_contains($hod, "'ADMISSION_CREATED'"));
$check('HOD registration writes an audit record in its transaction',
    str_contains($hod, "'HOD_SUBMIT_ADMISSION'")
    && strpos($hod, "'HOD_SUBMIT_ADMISSION'") < strrpos($hod, '$pdo->commit();')
    && str_contains($hod, "'ADMISSION_CREATED'"));
foreach (['ADMISSION_ACCEPTED', 'ADMISSION_REJECTED', 'ADMISSION_RETURNED', 'ROOM_ALLOCATED'] as $event) {
    $check("Warden workflow records {$event}", str_contains($warden, "'{$event}'"));
}

$check('available bed list excludes occupied numbered slots', srmsAdmissionAvailableBedNumbers(4, [2, 4]) === [1, 3]);
$check('unknown and out-of-range occupied slots reduce real available capacity',
    srmsAdmissionAvailableBedNumbers(2, [99], 1) === []);
$check('allocation API returns bed numbers derived from configured room capacity',
    str_contains($roomApi, "'available_bed_numbers'")
    && str_contains($roomApi, 'srmsAdmissionAvailableBedNumbers'));
$check('allocation API validates the chosen bed after locking room occupancy',
    str_contains($roomApi, 'array_key_exists(\'bed_number\', $input)')
    && str_contains($roomApi, 'The selected bed is no longer available'));
$check('allocation page requires and submits a selected bed number',
    str_contains($allocationPage, 'id="bd" required')
    && str_contains($allocationPage, 'bed_number: bedNumber'));
$check('Warden admission allocation exposes available bed choices and submits bed_number',
    str_contains($wardenPage, 'data-admission-bed=')
    && str_contains($wardenPage, 'data-exception-bed=')
    && str_contains($wardenPage, 'bed_number: bedNumber'));

printf("\n%d checks, %d failed\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
