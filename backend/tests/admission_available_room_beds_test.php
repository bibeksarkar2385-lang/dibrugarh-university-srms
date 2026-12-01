<?php

declare(strict_types=1);

// Exercises the database-backed bed list against a throwaway SQLite fixture.
//   php backend/tests/admission_available_room_beds_test.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "SKIPPED: pdo_sqlite is not installed.\n");
    exit(2);
}

require __DIR__ . '/../api/admissions/workflow_helpers.php';
require_once __DIR__ . '/../middleware/allocation_scope.php';

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);
$pdo->exec(
    "CREATE TABLE rooms (
        room_id INTEGER PRIMARY KEY,
        capacity INTEGER NOT NULL,
        status TEXT NOT NULL
    )"
);
$pdo->exec(
    "CREATE TABLE room_allocations (
        allocation_id INTEGER PRIMARY KEY,
        room_id INTEGER NOT NULL,
        bed_number INTEGER NULL,
        allocation_status TEXT NOT NULL,
        allocation_start_date TEXT NOT NULL,
        allocation_end_date TEXT NULL
    )"
);

$pdo->exec("INSERT INTO rooms (room_id, capacity, status) VALUES
    (101, 3, 'AVAILABLE'),
    (102, 2, 'AVAILABLE'),
    (103, 2, 'MAINTENANCE'),
    (104, 2, 'AVAILABLE')");

$today = date('Y-m-d');
$yesterday = date('Y-m-d', strtotime('-1 day'));
$tomorrow = date('Y-m-d', strtotime('+1 day'));
$insert = $pdo->prepare(
    'INSERT INTO room_allocations
        (allocation_id, room_id, bed_number, allocation_status, allocation_start_date, allocation_end_date)
     VALUES (:id, :room_id, :bed_number, :status, :start_date, :end_date)'
);
$claims = [
    [1, 101, 1, 'ACTIVE', $yesterday, null],
    [2, 101, 2, 'ENDED', $yesterday, $yesterday],
    [3, 101, 3, 'ACTIVE', $tomorrow, null],
    [4, 102, 1, 'ACTIVE', $yesterday, null],
    [5, 102, 2, 'ACTIVE', $yesterday, null],
    [6, 104, 1, 'ACTIVE', $yesterday, null],
    [7, 104, null, 'ACTIVE', $yesterday, null],
];
foreach ($claims as [$id, $roomId, $bedNumber, $status, $startDate, $endDate]) {
    $insert->execute([
        ':id' => $id,
        ':room_id' => $roomId,
        ':bed_number' => $bedNumber,
        ':status' => $status,
        ':start_date' => $startDate,
        ':end_date' => $endDate,
    ]);
}

$checks = [
    'available room returns a structured bed-number list' =>
        srmsAdmissionAvailableBedNumbersForRoom($pdo, 101, 3, $today) === [2, 3],
    'room with no available bed slots returns an empty list' =>
        srmsAdmissionAvailableBedNumbersForRoom($pdo, 104, 2, $today) === [],
    'fully occupied room returns an empty list' =>
        srmsAdmissionAvailableBedNumbersForRoom($pdo, 102, 2, $today) === [],
    'room unavailable for allocation returns an empty list' =>
        srmsAdmissionAvailableBedNumbersForRoom($pdo, 103, 2, $today) === [],
    'invalid room ID returns an empty list' =>
        srmsAdmissionAvailableBedNumbersForRoom($pdo, 999, 2, $today) === [],
    'mismatched room capacity fails closed' =>
        srmsAdmissionAvailableBedNumbersForRoom($pdo, 101, 4, $today) === [],
];

$unassignedWardenScope = srmsResolveAllocationScope(
    ['HOSTEL_WARDEN'],
    [11],
    [],
    [],
    'HOSTEL_WARDEN',
    12,
);
$checks['Warden cannot access a hostel outside their active assignment'] =
    $unassignedWardenScope['access'] === 'denied'
    && $unassignedWardenScope['code'] === 'NO_ALLOCATION_SCOPE';

$failures = 0;
foreach ($checks as $name => $passed) {
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
    if (!$passed) {
        $failures++;
    }
}

printf("\n%d checks, %d failed\n", count($checks), $failures);
exit($failures === 0 ? 0 : 1);
