<?php

declare(strict_types=1);

// CLI-only end-to-end test of srmsLoadAllocationScope() + srmsFetchAllocations()
// against a THROWAWAY in-memory SQLite database with synthetic, obviously fake rows.
// It does not touch MySQL, does not read any project .sql file, and needs pdo_sqlite.
//   php backend/tests/allocation_scope_sqlite_test.php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "SKIPPED: pdo_sqlite is not installed.\n");
    exit(2);
}

require __DIR__ . '/../middleware/allocation_scope.php';

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

// Synthetic stand-ins with the same column names the production queries use.
$pdo->exec("
CREATE TABLE staff_profiles (staff_id INTEGER PRIMARY KEY, user_id INTEGER, status TEXT);
CREATE TABLE hostels (hostel_id INTEGER PRIMARY KEY, hostel_code TEXT, status TEXT);
CREATE TABLE warden_assignments (assignment_id INTEGER PRIMARY KEY, staff_id INTEGER, hostel_id INTEGER,
    assignment_type TEXT, start_date TEXT NOT NULL, end_date TEXT, status TEXT);
CREATE TABLE students (student_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE);
CREATE TABLE parents (parent_id INTEGER PRIMARY KEY, user_id INTEGER UNIQUE, status TEXT);
CREATE TABLE parent_student_relationships (relationship_id INTEGER PRIMARY KEY, parent_id INTEGER, student_id INTEGER);
CREATE TABLE room_allocations (allocation_id INTEGER PRIMARY KEY, bed_number INTEGER);
CREATE TABLE room_allocations_syn (allocation_id INTEGER PRIMARY KEY, student_id INTEGER, registration_no TEXT,
    student_name TEXT, hostel_id INTEGER, hostel_name TEXT, block_id INTEGER, block_name TEXT, floor_id INTEGER,
    floor_name TEXT, room_id INTEGER, room_number TEXT, allocation_start_date TEXT, allocation_status TEXT);
CREATE VIEW v_current_student_allocations AS
    SELECT allocation_id, student_id, registration_no, student_name, hostel_id, hostel_name, block_id, block_name,
           floor_id, floor_name, room_id, room_number, allocation_start_date
    FROM room_allocations_syn WHERE allocation_status = 'ACTIVE';
");

$pdo->exec("INSERT INTO hostels (hostel_id, hostel_code, status) VALUES
    (1, 'TEST-HOSTEL-1', 'ACTIVE'),
    (2, 'TEST-HOSTEL-2', 'ACTIVE'),
    (3, 'TEST-HOSTEL-3', 'ACTIVE')");

$past = date('Y-m-d', strtotime('-3 years'));
$ended = date('Y-m-d', strtotime('-1 year'));
$future = date('Y-m-d', strtotime('+1 year'));

// Students 1..8 (S8 deliberately shares user_id 201 with a warden account).
foreach ([[1, 101], [2, 102], [3, 103], [4, 104], [5, 105], [6, 106], [7, 107], [8, 201]] as [$sid, $uid]) {
    $pdo->prepare('INSERT INTO students (student_id, user_id) VALUES (?, ?)')->execute([$sid, $uid]);
}

// Allocations: S1,S2 -> hostel 1 | S3,S5 -> hostel 2 | S4,S8 -> hostel 3 | S6 ended | S7 none.
$alloc = [
    [1, 1, 1], [2, 2, 1], [3, 3, 2], [4, 4, 3], [5, 5, 2], [8, 8, 3],
];
foreach ($alloc as [$aid, $sid, $hid]) {
    $pdo->prepare("INSERT INTO room_allocations_syn VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?, 'ACTIVE')")->execute([
        $aid, $sid, "TEST-REG-$sid", "Test Student $sid", $hid, "Test Hostel $hid", 1, 'Block', 1, 'Floor', $aid, "R$aid", $past,
    ]);
    $pdo->prepare('INSERT INTO room_allocations VALUES (?, ?)')->execute([$aid, 1]);
}
$pdo->prepare("INSERT INTO room_allocations_syn VALUES (9,6,'TEST-REG-6','Test Student 6',1,'Test Hostel 1',1,'Block',1,'Floor',9,'R9',?, 'ENDED')")->execute([$past]);

// Staff / assignments.
$staff = [[1, 201, 'ACTIVE'], [2, 202, 'ACTIVE'], [3, 203, 'ACTIVE'], [4, 204, 'RETIRED'], [5, 205, 'ACTIVE'], [6, 206, 'ACTIVE'], [7, 207, 'ACTIVE']];
foreach ($staff as $row) {
    $pdo->prepare('INSERT INTO staff_profiles VALUES (?,?,?)')->execute($row);
}
$assign = [
    // staff, hostel, type, start, end, status
    [1, 1, 'WARDEN',           $past,   null,   'ACTIVE'],
    [2, 2, 'WARDEN',           $past,   $ended, 'ACTIVE'],   // expired
    [3, 3, 'ASSISTANT_WARDEN', $past,   null,   'ACTIVE'],
    [4, 1, 'WARDEN',           $past,   null,   'ACTIVE'],   // staff RETIRED
    [5, 2, 'WARDEN',           $past,   null,   'ENDED'],    // assignment ended
    [6, 1, 'WARDEN',           $future, null,   'ACTIVE'],   // not started yet
    [7, 2, 'WARDEN',           $past,   null,   'ACTIVE'],
    [7, 3, 'WARDEN',           $past,   null,   'ACTIVE'],
];
foreach ($assign as $i => [$st, $h, $type, $start, $end, $status]) {
    $pdo->prepare('INSERT INTO warden_assignments VALUES (?,?,?,?,?,?,?)')->execute([$i + 1, $st, $h, $type, $start, $end, $status]);
}

// Parents: 301 ACTIVE -> S1,S3 | 302 INACTIVE -> S2 | 303 ACTIVE no links | 304 ACTIVE -> S5.
foreach ([[1, 301, 'ACTIVE'], [2, 302, 'INACTIVE'], [3, 303, 'ACTIVE'], [4, 304, 'ACTIVE']] as $row) {
    $pdo->prepare('INSERT INTO parents VALUES (?,?,?)')->execute($row);
}
foreach ([[1, 1, 1], [2, 1, 3], [3, 2, 2], [4, 4, 5]] as $row) {
    $pdo->prepare('INSERT INTO parent_student_relationships VALUES (?,?,?)')->execute($row);
}

$failures = 0;
$total = 0;

/** @param int[]|null $expectedStudents null means "expect denied" */
function run(
    string $name,
    int $userId,
    array $roles,
    ?array $expectedStudents,
    ?string $deniedCode = null,
    ?string $activePortal = null,
    ?int $activeHostelId = null,
): void
{
    global $pdo, $failures, $total;
    $total++;

    $scope = srmsLoadAllocationScope($pdo, [
        'user_id' => $userId,
        'roles' => $roles,
        'active_portal' => $activePortal,
        'active_hostel_id' => $activeHostelId,
    ]);

    if ($expectedStudents === null) {
        $ok = $scope['access'] === 'denied' && ($deniedCode === null || $scope['code'] === $deniedCode);
        $got = 'access=' . $scope['access'] . ' code=' . $scope['code'];
    } else {
        $rows = $scope['access'] === 'denied' ? [] : srmsFetchAllocations($pdo, $scope);
        $ids = array_map(static fn (array $r): int => $r['student_id'], $rows);
        sort($ids);
        sort($expectedStudents);
        $ok = $scope['access'] !== 'denied' && $ids === $expectedStudents;
        $got = 'access=' . $scope['access'] . ' students=[' . implode(',', $ids) . ']';
    }

    if (!$ok) {
        $failures++;
    }
    printf("%-4s %s\n", $ok ? 'PASS' : 'FAIL', $name);
    if (!$ok) {
        fwrite(STDERR, "     got: $got\n");
    }
}

// Students: only their own row, never anyone else's.
run('STUDENT 101 sees only S1', 101, ['STUDENT'], [1]);
run('STUDENT 102 sees only S2', 102, ['STUDENT'], [2]);
run('STUDENT 103 sees only S3 (same hostel/other students invisible)', 103, ['STUDENT'], [3]);
run('STUDENT with no allocation gets empty list, not others', 107, ['STUDENT'], []);
run('STUDENT with ENDED allocation sees nothing', 106, ['STUDENT'], []);
run('STUDENT without a student row denied', 999, ['STUDENT'], null, 'NO_ALLOCATION_SCOPE');

// Parents: only active parent records, only linked wards.
run('PARENT 301 sees only wards S1,S3', 301, ['PARENT'], [1, 3]);
run('PARENT 304 sees only ward S5', 304, ['PARENT'], [5]);
run('INACTIVE parent 302 denied', 302, ['PARENT'], null, 'NO_ALLOCATION_SCOPE');
run('PARENT 303 with no wards denied', 303, ['PARENT'], null, 'NO_ALLOCATION_SCOPE');
run('Unknown user with PARENT role denied', 998, ['PARENT'], null, 'NO_ALLOCATION_SCOPE');

// Wardens: only hostels with an active, in-date assignment of an active staff member.
run('WARDEN 201 sees hostel 1 only (S1,S2; ended S6 excluded)', 201, ['HOSTEL_WARDEN'], [1, 2]);
run('WARDEN 203 (ASSISTANT_WARDEN type) sees hostel 3 (S4,S8)', 203, ['HOSTEL_WARDEN'], [4, 8]);
run('ASSOCIATE_CHIEF_WARDEN 203 scoped like a warden', 203, ['ASSOCIATE_CHIEF_WARDEN'], [4, 8]);
run('WARDEN 207 with two hostels sees hostels 2 and 3', 207, ['HOSTEL_WARDEN'], [3, 5, 4, 8]);
run('WARDEN with expired assignment denied', 202, ['HOSTEL_WARDEN'], null, 'NO_ALLOCATION_SCOPE');
run('WARDEN who is RETIRED denied', 204, ['HOSTEL_WARDEN'], null, 'NO_ALLOCATION_SCOPE');
run('WARDEN with ENDED assignment denied', 205, ['HOSTEL_WARDEN'], null, 'NO_ALLOCATION_SCOPE');
run('WARDEN with future-dated assignment denied', 206, ['HOSTEL_WARDEN'], null, 'NO_ALLOCATION_SCOPE');
run('WARDEN role without staff profile denied', 997, ['HOSTEL_WARDEN'], null, 'NO_ALLOCATION_SCOPE');
run(
    'Warden portal selects only hostel 2 from two assignments',
    207,
    ['HOSTEL_WARDEN'],
    [3, 5],
    null,
    'HOSTEL_WARDEN',
    2,
);
run(
    'Warden portal selects only hostel 3 from two assignments',
    207,
    ['HOSTEL_WARDEN'],
    [4, 8],
    null,
    'HOSTEL_WARDEN',
    3,
);
run(
    'Warden portal cannot select an unassigned hostel',
    207,
    ['HOSTEL_WARDEN'],
    null,
    'NO_ALLOCATION_SCOPE',
    'HOSTEL_WARDEN',
    1,
);
run(
    'Warden portal ignores a broader assigned role',
    207,
    ['HOSTEL_WARDEN', 'SYSTEM_ADMIN'],
    [4, 8],
    null,
    'HOSTEL_WARDEN',
    3,
);

// Role combinations.
run('WARDEN 201 + STUDENT (own S8) = hostel 1 + own, not all of hostel 3', 201, ['HOSTEL_WARDEN', 'STUDENT'], [1, 2, 8]);
run('WARDEN 201 alone does NOT get S8 via student path', 201, ['HOSTEL_WARDEN'], [1, 2]);
run('STUDENT 101 + PARENT role with no parent record = own only', 101, ['STUDENT', 'PARENT'], [1]);
run('PARENT 301 + STUDENT role with no student row = wards only', 301, ['PARENT', 'STUDENT'], [1, 3]);
run('STUDENT 101 + HOSTEL_WARDEN role with no staff profile = own only', 101, ['STUDENT', 'HOSTEL_WARDEN'], [1]);
run('STUDENT + PREFECT: prefect adds nothing', 101, ['STUDENT', 'PREFECT'], [1]);

// Full access and denied roles.
$allActive = [1, 2, 3, 4, 5, 8];
run('SYSTEM_ADMIN sees all active allocations', 1, ['SYSTEM_ADMIN'], $allActive);
run('CHIEF_WARDEN sees all active allocations', 1, ['CHIEF_WARDEN'], $allActive);
run('VICE_CHANCELLOR sees all university allocations', 1, ['VICE_CHANCELLOR'], $allActive);
foreach (['REGISTRAR', 'FACULTY', 'HOD', 'PREFECT', 'FLOOR_SECRETARY', 'SECURITY_GUARD', 'LIBRARY_STAFF'] as $role) {
    run("$role denied", 201, [$role], null, 'ROLE_ACCESS_DENIED');
}

// Request parameters must never widen scope.
$total++;
$_GET = ['hostel_id' => '2', 'student_id' => '3', 'view' => 'allocations', 'registration_no' => 'TEST-REG-3'];
$scope = srmsLoadAllocationScope($pdo, ['user_id' => 101, 'roles' => ['STUDENT']]);
$ids = array_map(static fn (array $r): int => $r['student_id'], srmsFetchAllocations($pdo, $scope));
$ok = $ids === [1];
$failures += $ok ? 0 : 1;
printf("%-4s %s\n", $ok ? 'PASS' : 'FAIL', 'Request parameters cannot widen a student scope');
$_GET = [];

// Fail-closed behaviour of the fetch helper.
$total++;
try {
    srmsFetchAllocations($pdo, ['access' => 'denied', 'hostel_ids' => [], 'student_ids' => []]);
    $ok = false;
} catch (LogicException $e) {
    $ok = true;
}
$failures += $ok ? 0 : 1;
printf("%-4s %s\n", $ok ? 'PASS' : 'FAIL', 'Fetch helper refuses a denied scope');

$total++;
$ok = srmsFetchAllocations($pdo, ['access' => 'scoped', 'hostel_ids' => [], 'student_ids' => []]) === [];
$failures += $ok ? 0 : 1;
printf("%-4s %s\n", $ok ? 'PASS' : 'FAIL', 'Scoped-but-empty never becomes an unfiltered query');

$total++;
try {
    srmsFetchAllocations($pdo, ['access' => 'everything', 'hostel_ids' => [], 'student_ids' => []]);
    $ok = false;
} catch (LogicException $e) {
    $ok = true;
}
$failures += $ok ? 0 : 1;
printf("%-4s %s\n", $ok ? 'PASS' : 'FAIL', 'Unknown scope value is refused');

printf("\n%d checks, %d failed\n", $total, $failures);
exit($failures === 0 ? 0 : 1);
