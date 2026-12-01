<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['SYSTEM_ADMIN', 'VICE_CHANCELLOR', 'REGISTRAR', 'HOD']);
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/student_profile_scope.php';

$studentIdInput = $_GET['student_id'] ?? '';
if (!is_string($studentIdInput) || !preg_match('/\A[1-9][0-9]*\z/', $studentIdInput)) {
    srmsSessionJson(['success' => false, 'message' => 'A valid student_id is required.'], 400);
}
$studentId = (int) $studentIdInput;
$user = getCurrentSrmsUser();

try {
    $pdo = getDatabaseConnection();
    srmsAssertStudentProfileAccess($pdo, $studentId, $user);

    $studentStatement = $pdo->prepare(
        'SELECT student_id FROM students WHERE student_id = :student_id LIMIT 1'
    );
    $studentStatement->execute([':student_id' => $studentId]);
    if (!$studentStatement->fetchColumn()) {
        srmsSessionJson(['success' => false, 'message' => 'Student profile not found.'], 404);
    }

    $allocationStatement = $pdo->prepare(
        "SELECT 1
         FROM room_allocations ra
         INNER JOIN rooms r ON r.room_id = ra.room_id AND r.floor_id = ra.floor_id
         INNER JOIN floors f ON f.floor_id = ra.floor_id AND f.block_id = ra.block_id
         INNER JOIN blocks b ON b.block_id = ra.block_id AND b.hostel_id = ra.hostel_id
         INNER JOIN hostels h ON h.hostel_id = ra.hostel_id AND h.hostel_id = b.hostel_id
         WHERE ra.student_id = :student_id
           AND ra.allocation_status = 'ACTIVE'
           AND ra.allocation_start_date <= CURRENT_DATE
           AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
         LIMIT 1"
    );
    $allocationStatement->execute([':student_id' => $studentId]);
    $hasActiveAllocation = (bool) $allocationStatement->fetchColumn();

    $movementStatement = $pdo->prepare(
        "SELECT movement_id, movement_source, movement_at, location, event_type,
                device_identifier, recording_method, recorded_by_name
         FROM (
             SELECT g.gate_log_id AS movement_id, 'HOSTEL' AS movement_source,
                    g.entry_time AS movement_at, h.hostel_name AS location,
                    'ENTRY' AS event_type, NULL AS device_identifier,
                    NULL AS recording_method,
                    COALESCE(NULLIF(CONCAT_WS(' ', staff.first_name, staff.last_name), ''), account.username) AS recorded_by_name
             FROM gate_entry_exit g
             INNER JOIN hostels h ON h.hostel_id = g.hostel_id
             LEFT JOIN users account ON account.user_id = g.recorded_by
             LEFT JOIN staff_profiles staff ON staff.user_id = g.recorded_by
             WHERE g.student_id = :hostel_entry_student AND g.entry_time IS NOT NULL

             UNION ALL

             SELECT g.gate_log_id AS movement_id, 'HOSTEL' AS movement_source,
                    g.exit_time AS movement_at, h.hostel_name AS location,
                    'EXIT' AS event_type, NULL AS device_identifier,
                    NULL AS recording_method,
                    COALESCE(NULLIF(CONCAT_WS(' ', staff.first_name, staff.last_name), ''), account.username) AS recorded_by_name
             FROM gate_entry_exit g
             INNER JOIN hostels h ON h.hostel_id = g.hostel_id
             LEFT JOIN users account ON account.user_id = g.recorded_by
             LEFT JOIN staff_profiles staff ON staff.user_id = g.recorded_by
             WHERE g.student_id = :hostel_exit_student AND g.exit_time IS NOT NULL

             UNION ALL

             SELECT lv.visit_id AS movement_id, 'LIBRARY' AS movement_source,
                    lv.entry_time AS movement_at, 'Library location not recorded' AS location,
                    'ENTRY' AS event_type, NULL AS device_identifier,
                    lv.entry_method AS recording_method,
                    COALESCE(NULLIF(CONCAT_WS(' ', staff.first_name, staff.last_name), ''), account.username) AS recorded_by_name
             FROM library_visit_logs lv
             LEFT JOIN users account ON account.user_id = lv.entry_recorded_by
             LEFT JOIN staff_profiles staff ON staff.user_id = lv.entry_recorded_by
             WHERE lv.student_id = :library_entry_student

             UNION ALL

             SELECT lv.visit_id AS movement_id, 'LIBRARY' AS movement_source,
                    lv.exit_time AS movement_at, 'Library location not recorded' AS location,
                    'EXIT' AS event_type, NULL AS device_identifier,
                    lv.exit_method AS recording_method,
                    COALESCE(NULLIF(CONCAT_WS(' ', staff.first_name, staff.last_name), ''), account.username) AS recorded_by_name
             FROM library_visit_logs lv
             LEFT JOIN users account ON account.user_id = lv.exit_recorded_by
             LEFT JOIN staff_profiles staff ON staff.user_id = lv.exit_recorded_by
             WHERE lv.student_id = :library_exit_student
               AND lv.exit_time IS NOT NULL
         ) movements
         ORDER BY movement_at ASC, movement_source ASC, movement_id ASC"
    );
    $movementStatement->execute([
        ':hostel_entry_student' => $studentId,
        ':hostel_exit_student' => $studentId,
        ':library_entry_student' => $studentId,
        ':library_exit_student' => $studentId,
    ]);
    $events = $movementStatement->fetchAll(PDO::FETCH_ASSOC);

    $lastHostelEvent = null;
    $lastLibraryEvent = null;
    foreach ($events as &$event) {
        $event['movement_id'] = (int) $event['movement_id'];
        $event['source'] = $event['movement_source'];
        unset($event['movement_source']);
        if ($event['source'] === 'HOSTEL') {
            $lastHostelEvent = $event;
        } else {
            $lastLibraryEvent = $event;
        }
    }
    unset($event);

    $latestEvent = $events === [] ? null : $events[count($events) - 1];
    if ($latestEvent === null) {
        $currentStatus = [
            'code' => 'STATUS_UNAVAILABLE',
            'label' => 'Status unavailable',
            'description' => 'No hostel or library movement records are available.',
        ];
    } elseif ($latestEvent['source'] === 'LIBRARY' && $latestEvent['event_type'] === 'ENTRY') {
        $currentStatus = [
            'code' => 'LIBRARY_ENTRY',
            'label' => 'Last recorded inside the library',
            'description' => 'This reflects the latest recorded library entry, not live location.',
        ];
    } elseif ($latestEvent['source'] === 'LIBRARY') {
        $currentStatus = [
            'code' => 'LIBRARY_EXIT',
            'label' => 'No longer recorded inside the library',
            'description' => 'The latest library event is an exit. Campus whereabouts are not inferred.',
        ];
    } elseif ($latestEvent['event_type'] === 'ENTRY' && $hasActiveAllocation) {
        $currentStatus = [
            'code' => 'HOSTEL_ENTRY',
            'label' => 'Last recorded entry at the hostel',
            'description' => 'The latest recorded hostel event is an entry; this is not live location.',
        ];
    } elseif ($latestEvent['event_type'] === 'ENTRY') {
        $currentStatus = [
            'code' => 'HOSTEL_ENTRY_NO_ACTIVE_ALLOCATION',
            'label' => 'Last recorded hostel entry; no active allocation',
            'description' => 'The student has no current active hostel allocation.',
        ];
    } else {
        $currentStatus = [
            'code' => 'HOSTEL_EXIT',
            'label' => 'Last recorded hostel event: exit',
            'description' => 'No campus or off-campus location is inferred from a hostel exit.',
        ];
    }

    srmsSessionJson([
        'success' => true,
        'data' => [
            'student_id' => $studentId,
            'has_active_allocation' => $hasActiveAllocation,
            'current_status' => $currentStatus,
            'last_hostel_event' => $lastHostelEvent,
            'last_library_event' => $lastLibraryEvent,
            'most_recent_movement_at' => $latestEvent['movement_at'] ?? null,
            'movement_history' => $events,
            'movement_history_note' => 'Status reflects recorded events only; it is not a live location feed.',
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS student presence retrieval failed: ' . $exception->getMessage());
    srmsSessionJson(['success' => false, 'message' => 'Unable to load campus movement records.'], 503);
}
