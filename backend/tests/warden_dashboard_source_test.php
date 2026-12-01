<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
$sources = [
    'hostels' => file_get_contents($root . '/backend/api/hostels/index.php'),
    'eligible_students' => file_get_contents($root . '/backend/api/students/index.php'),
    'admissions_warden' => file_get_contents($root . '/backend/api/admissions/warden.php'),
    'room_allocations' => file_get_contents($root . '/backend/api/hostels/rooms.php'),
    'allocation_scope' => file_get_contents($root . '/backend/middleware/allocation_scope.php'),
    'allocations_page' => file_get_contents($root . '/SRMS/pages/allocations.html'),
    'warden_page' => file_get_contents($root . '/SRMS/dashboards/warden.html'),
];

$checks = [
    'Warden hostel options retain physical unit rows' =>
        str_contains($sources['hostels'], "=== 'HOSTEL_WARDEN'")
        && str_contains($sources['hostels'], '!$showPhysicalHostelUnits'),
    'eligible workflow students must be accepted and verified' =>
        str_contains($sources['eligible_students'], "workflow_admission.admission_status = 'CONFIRMED'")
        && str_contains($sources['eligible_students'], "workflow_admission.verification_status = 'VERIFIED'")
        && str_contains($sources['eligible_students'], "workflow_application.status = 'APPROVED'"),
    'workflow student eligibility preserves the selected physical hostel ID' =>
        str_contains($sources['eligible_students'], 'workflow_application.preferred_hostel_id = :eligible_hostel_id')
        && str_contains($sources['eligible_students'], '\':eligible_hostel_id\' => $hostelId'),
    'Warden admission queue filters the selected hostel unit' =>
        str_contains($sources['admissions_warden'], 'application.preferred_hostel_id = :preferred_hostel_id')
        && str_contains($sources['admissions_warden'], '\':preferred_hostel_id\' => $hostelId'),
    'Warden queue room choices include actual block and floor labels' =>
        str_contains($sources['admissions_warden'], 'block.block_name, floor.floor_name, floor.floor_number')
        && str_contains($sources['warden_page'], 'room.block_name'),
    'direct room allocation rechecks workflow approval in a transaction' =>
        str_contains($sources['room_allocations'], 'FOR UPDATE')
        && str_contains($sources['room_allocations'], "'CONFIRMED'")
        && str_contains($sources['room_allocations'], "'VERIFIED'")
        && str_contains($sources['room_allocations'], "'APPROVED'"),
    'workflow room allocation links application, status and history' =>
        str_contains($sources['room_allocations'], 'application_id, hostel_id, block_id, floor_id, room_id, bed_number')
        && str_contains($sources['room_allocations'], "SET allocation_status = 'ALLOCATED'")
        && str_contains($sources['room_allocations'], "'ROOM_ALLOCATED'"),
    'current and historical allocations expose the recorded bed number' =>
        str_contains($sources['allocation_scope'], 'room_allocation.bed_number')
        && str_contains($sources['room_allocations'], 'ra.room_id, r.room_number, ra.bed_number'),
    'changing a hostel resets dependent dropdowns before loading' =>
        str_contains($sources['allocations_page'], 'dependentRequestId')
        && str_contains($sources['allocations_page'], 'requestId !== dependentRequestId')
        && str_contains($sources['allocations_page'], 'roomsResponse.floor_options')
        && str_contains($sources['room_allocations'], '\'floor_options\' => $floorOptions')
        && str_contains($sources['allocations_page'], '$("fl").innerHTML = \'<option value="">Select a block first</option>\'')
        && str_contains($sources['allocations_page'], '$("rm").innerHTML = \'<option value="">Select a floor first</option>\''),
    'student options load within assigned physical units before room selection' =>
        str_contains($sources['allocations_page'], 'async function loadEligibleStudents()')
        && str_contains($sources['allocations_page'], 'await loadEligibleStudents();')
        && str_contains($sources['allocations_page'], 'eligible_for_allocation: "1"')
        && str_contains($sources['allocations_page'], 'student.preferred_hostel_id')
        && str_contains($sources['allocations_page'], '$("stu").addEventListener("change", handleStudentChange)'),
    'saved physical hostel ID drives the inventory request' =>
        str_contains($sources['eligible_students'], 'AS preferred_hostel_id')
        && str_contains($sources['allocations_page'], 'renderHostelOptions([hostel], hostelId')
        && str_contains($sources['allocations_page'], 'S.api.get("rooms", { hostel_id: hostelId })'),
    'room list excludes full rooms and room changes clear the bed' =>
        str_contains($sources['allocations_page'], 'room.status === "AVAILABLE"')
        && str_contains($sources['allocations_page'], 'Number(room.available_capacity) > 0')
        && str_contains($sources['allocations_page'], '$("rm").addEventListener("change", () => { $("bd").value = "";'),
    'allocation UI labels and submits physical hostel IDs' =>
        str_contains($sources['allocations_page'], 'hostel.hostel_code} — ${hostel.hostel_name}')
        && str_contains($sources['allocations_page'], 'hostel_id: Number(hostelId)'),
    'inventory notice derives configured beds from actual room rows' =>
        str_contains($sources['allocations_page'], 'rooms.filter(room => String(room.hostel_id)')
        && str_contains($sources['allocations_page'], 'No rooms configured for this hostel unit.'),
    'bed slot is allocated server-side and displayed from saved records' =>
        str_contains($sources['allocations_page'], 'Select available bed')
        && str_contains($sources['allocations_page'], 'bed_number: bedNumber')
        && str_contains($sources['room_allocations'], 'srmsAdmissionAvailableBedNumbersForRoom'),
    'empty Warden queue explains active physical unit scope' =>
        str_contains($sources['warden_page'], 'queue is limited to the active physical unit')
        && str_contains($sources['warden_page'], 'data.hostel?.hostel_code'),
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
