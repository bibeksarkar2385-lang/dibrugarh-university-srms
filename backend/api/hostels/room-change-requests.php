<?php

declare(strict_types=1);

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../middleware/hostel_eligibility.php';
require_once __DIR__ . '/../../middleware/student_account_lifecycle.php';
require_once __DIR__ . '/../admissions/workflow_helpers.php';
require_once __DIR__ . '/../../config/demo_scope.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
srmsSendCorsHeaders();

function roomChangeResponse(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    roomChangeResponse(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

$user = getCurrentSrmsUser();
if ($user === null) {
    roomChangeResponse(['status' => 'error', 'message' => 'Authentication is required.'], 401);
}
$portal = $user['active_portal'] ?? null;
if ($portal === 'HOSTEL_WARDEN') {
    requireAnySrmsRole(['HOSTEL_WARDEN']);
}
$isWarden = $portal === 'HOSTEL_WARDEN' && srmsCanMutateRoomAllocations($user);
if ($_SERVER['REQUEST_METHOD'] === 'GET' && $isWarden) {
    try {
        $pdo = getDatabaseConnection();
        $hostelId = (int) $user['active_hostel_id'];
        $scope = srmsLoadAllocationScope($pdo, $user);
        if ($scope['access'] !== 'scoped' || !in_array($hostelId, $scope['hostel_ids'], true)) {
            roomChangeResponse(['status' => 'error', 'message' => 'No active Warden assignment is configured for this hostel.'], 403);
        }
        if (SRMS_DEMO_SCOPE_ENABLED && !srmsDemoHostelSelectionIdIsValid($hostelId)) {
            roomChangeResponse(['status' => 'error', 'message' => 'The selected hostel is outside the approved scope.'], 403);
        }
        $requests = $pdo->prepare(
            "SELECT request.request_id, request.student_id, request.reason,
                    request.requested_room_id, request.created_at,
                    student.gender, CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name,
                    source_room.room_id AS source_room_id, source_room.room_number AS source_room_number,
                    wanted.room_number AS requested_room_number,
                    hostel.hostel_name, hostel.hostel_code
             FROM room_change_requests request
             INNER JOIN students student ON student.student_id = request.student_id
             INNER JOIN room_allocations source ON source.allocation_id = request.current_allocation_id
             INNER JOIN rooms source_room ON source_room.room_id = source.room_id
             INNER JOIN hostels hostel ON hostel.hostel_id = request.source_hostel_id
             LEFT JOIN rooms wanted ON wanted.room_id = request.requested_room_id
             WHERE request.source_hostel_id = :hostel_id
               AND request.status = 'PENDING'
               AND source.allocation_status = 'ACTIVE'
               AND source.allocation_start_date <= CURRENT_DATE
               AND (source.allocation_end_date IS NULL OR source.allocation_end_date >= CURRENT_DATE)
             ORDER BY request.created_at, request.request_id"
        );
        $requests->execute([':hostel_id' => $hostelId]);
        $roomQuery = $pdo->prepare(
            "SELECT room.room_id, room.room_number, room.capacity,
                    GREATEST(room.capacity - COALESCE(occupancy.occupied_beds, 0), 0) AS available_beds
             FROM rooms room
             INNER JOIN floors floor ON floor.floor_id = room.floor_id AND floor.status = 'ACTIVE'
             INNER JOIN blocks block ON block.block_id = floor.block_id AND block.status = 'ACTIVE'
             LEFT JOIN (
                 SELECT room_id, COUNT(*) AS occupied_beds
                 FROM room_allocations
                 WHERE allocation_status = 'ACTIVE'
                   AND allocation_start_date <= CURRENT_DATE
                   AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
                 GROUP BY room_id
             ) occupancy ON occupancy.room_id = room.room_id
             WHERE block.hostel_id = :hostel_id AND room.status = 'AVAILABLE'
             ORDER BY room.room_number"
        );
        $roomQuery->execute([':hostel_id' => $hostelId]);
        $rooms = $roomQuery->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rooms as &$room) {
            foreach (['room_id', 'capacity', 'available_beds'] as $key) {
                $room[$key] = (int) $room[$key];
            }
        }
        unset($room);
        roomChangeResponse([
            'status' => 'success',
            'data' => ['requests' => $requests->fetchAll(PDO::FETCH_ASSOC), 'rooms' => $rooms],
        ]);
    } catch (Throwable $exception) {
        error_log('SRMS Warden room-change queue failed: ' . $exception->getMessage());
        roomChangeResponse(['status' => 'error', 'message' => 'Unable to load room-change requests.'], 503);
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    requireAnySrmsRole(['PARENT', 'STUDENT']);
    try {
        $pdo = getDatabaseConnection();
        $scope = srmsLoadAllocationScope($pdo, $user);
        if ($scope['access'] !== 'scoped' || $scope['student_ids'] === []) {
            roomChangeResponse(['status' => 'success', 'data' => ['requests' => []]]);
        }
        $params = [];
        $predicate = srmsIdScopePredicate('request.student_id', $scope['student_ids'], 'room_request_student_', $params);
        $query = $pdo->prepare(
            "SELECT request.request_id, request.student_id, request.reason,
                    request.status, request.created_at, request.decision_reason,
                    current_room.room_number AS current_room_number,
                    requested_room.room_number AS requested_room_number,
                    resulting_room.room_number AS resulting_room_number,
                    hostel.hostel_name
             FROM room_change_requests request
             INNER JOIN room_allocations source ON source.allocation_id = request.current_allocation_id
             INNER JOIN rooms current_room ON current_room.room_id = source.room_id
             INNER JOIN hostels hostel ON hostel.hostel_id = request.source_hostel_id
             LEFT JOIN rooms requested_room ON requested_room.room_id = request.requested_room_id
             LEFT JOIN room_allocations resulting ON resulting.allocation_id = request.resulting_allocation_id
             LEFT JOIN rooms resulting_room ON resulting_room.room_id = resulting.room_id
             WHERE {$predicate}
             ORDER BY request.created_at DESC, request.request_id DESC
             LIMIT 25"
        );
        $query->execute($params);
        roomChangeResponse(['status' => 'success', 'data' => ['requests' => $query->fetchAll(PDO::FETCH_ASSOC)]]);
    } catch (Throwable $exception) {
        error_log('SRMS Parent/Student room-change status failed: ' . $exception->getMessage());
        roomChangeResponse(['status' => 'error', 'message' => 'Unable to load your room-change requests.'], 503);
    }
}

requireSrmsCsrfToken();
$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    roomChangeResponse(['status' => 'error', 'message' => 'Invalid request.'], 400);
}
$action = strtoupper(trim((string) ($input['action'] ?? 'REQUEST')));

if ($isWarden) {
    if ($action !== 'DECIDE') {
        roomChangeResponse(['status' => 'error', 'message' => 'Unsupported Warden room-change action.'], 422);
    }
    $requestId = filter_var($input['request_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $decision = strtoupper(trim((string) ($input['decision'] ?? '')));
    $decisionReason = trim((string) ($input['decision_reason'] ?? ''));
    $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!is_int($requestId) || !in_array($decision, ['APPROVE', 'REJECT'], true)
        || $decisionReason === '' || strlen($decisionReason) > 1000
        || ($decision === 'APPROVE' && !is_int($roomId))) {
        roomChangeResponse(['status' => 'error', 'message' => 'Choose a decision, provide a reason, and choose a room when approving.'], 422);
    }
    try {
        $pdo = getDatabaseConnection();
        $hostelId = (int) $user['active_hostel_id'];
        $scope = srmsLoadAllocationScope($pdo, $user);
        if ($scope['access'] !== 'scoped' || !in_array($hostelId, $scope['hostel_ids'], true)) {
            roomChangeResponse(['status' => 'error', 'message' => 'No active Warden assignment is configured for this hostel.'], 403);
        }
        $pdo->beginTransaction();
        $requestLock = $pdo->prepare(
            "SELECT request.request_id, request.student_id, request.current_allocation_id,
                    request.source_hostel_id, request.status, request.reason,
                    source.application_id, source.room_id AS source_room_id,
                    source.hostel_id AS source_hostel_id, student.gender,
                    student.student_status
             FROM room_change_requests request
             INNER JOIN room_allocations source ON source.allocation_id = request.current_allocation_id
             INNER JOIN students student ON student.student_id = request.student_id
             WHERE request.request_id = :request_id
               AND request.source_hostel_id = :hostel_id
               AND request.status = 'PENDING'
             FOR UPDATE"
        );
        $requestLock->execute([':request_id' => $requestId, ':hostel_id' => $hostelId]);
        $request = $requestLock->fetch(PDO::FETCH_ASSOC);
        if (!$request || (int) $request['source_hostel_id'] !== $hostelId
            || $request['student_status'] !== 'ACTIVE') {
            throw new RuntimeException('The pending request is unavailable in your assigned hostel.');
        }
        $wardenId = (int) $user['user_id'];
        if ($decision === 'REJECT') {
            $reject = $pdo->prepare(
                "UPDATE room_change_requests
                 SET status = 'REJECTED', reviewed_by = :reviewed_by,
                     reviewed_at = CURRENT_TIMESTAMP, decision_reason = :reason
                 WHERE request_id = :request_id AND status = 'PENDING'"
            );
            $reject->execute([':reviewed_by' => $wardenId, ':reason' => $decisionReason, ':request_id' => $requestId]);
            if ($reject->rowCount() !== 1) {
                throw new RuntimeException('The request changed while it was being reviewed.');
            }
            $audit = $pdo->prepare(
                "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, new_values)
                 VALUES (:user_id, 'REJECT_ROOM_CHANGE_REQUEST', 'hostels', 'room_change_requests', :record_id, :new_values)"
            );
            $audit->execute([
                ':user_id' => $wardenId,
                ':record_id' => $requestId,
                ':new_values' => json_encode(['student_id' => (int) $request['student_id'], 'reason' => $decisionReason], JSON_THROW_ON_ERROR),
            ]);
            $pdo->commit();
            roomChangeResponse(['status' => 'success', 'message' => 'The room-change request was rejected with a recorded reason.']);
        }

        $studentLock = $pdo->prepare('SELECT student_id, gender, student_status FROM students WHERE student_id = :student_id FOR UPDATE');
        $studentLock->execute([':student_id' => (int) $request['student_id']]);
        $student = $studentLock->fetch(PDO::FETCH_ASSOC);
        $sourceLock = $pdo->prepare(
            "SELECT allocation_id, student_id, hostel_id, block_id, floor_id, room_id,
                    application_id, allocation_start_date, allocation_end_date
             FROM room_allocations
             WHERE allocation_id = :allocation_id AND student_id = :student_id
               AND allocation_status = 'ACTIVE'
               AND allocation_start_date <= CURRENT_DATE
               AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
             FOR UPDATE"
        );
        $sourceLock->execute([':allocation_id' => (int) $request['current_allocation_id'], ':student_id' => (int) $request['student_id']]);
        $source = $sourceLock->fetch(PDO::FETCH_ASSOC);
        if (!$student || !$source || (int) $source['hostel_id'] !== $hostelId) {
            throw new RuntimeException('The student allocation changed or is outside your assigned hostel.');
        }
        if ($student['student_status'] !== 'ACTIVE') {
            throw new RuntimeException('The student is not active and cannot receive a room transfer.');
        }
        $roomLock = $pdo->prepare(
            "SELECT room.room_id, room.room_number, room.capacity, room.status AS room_status,
                    floor.floor_id, floor.status AS floor_status,
                    block.block_id, block.status AS block_status,
                    hostel.hostel_id, hostel.hostel_code, hostel.hostel_name,
                    hostel.hostel_type, hostel.total_capacity
             FROM rooms room
             INNER JOIN floors floor ON floor.floor_id = room.floor_id
             INNER JOIN blocks block ON block.block_id = floor.block_id
             INNER JOIN hostels hostel ON hostel.hostel_id = block.hostel_id
             WHERE room.room_id = :room_id AND hostel.hostel_id = :hostel_id
             FOR UPDATE"
        );
        $roomLock->execute([':room_id' => $roomId, ':hostel_id' => $hostelId]);
        $room = $roomLock->fetch(PDO::FETCH_ASSOC);
        if (!$room || $room['room_status'] !== 'AVAILABLE' || $room['floor_status'] !== 'ACTIVE' || $room['block_status'] !== 'ACTIVE') {
            throw new RuntimeException('Choose an available room within your assigned hostel.');
        }
        if ((int) $room['room_id'] === (int) $source['room_id']) {
            throw new RuntimeException('Choose a different room for the transfer.');
        }
        srmsAssertStudentEligibleForHostel((string) $student['gender'], (string) $room['hostel_type']);

        $sessionQuery = $pdo->prepare(
            "SELECT enrolment_id FROM student_session_enrolments
             WHERE student_id = :student_id AND status = 'ACTIVE'
               AND (start_date IS NULL OR start_date <= :session_start)
               AND (end_date IS NULL OR end_date >= :session_end)
             FOR UPDATE"
        );
        $today = (string) $pdo->query('SELECT CURRENT_DATE')->fetchColumn();
        $sessionQuery->execute([':student_id' => (int) $request['student_id'], ':session_start' => $today, ':session_end' => $today]);
        if (count($sessionQuery->fetchAll(PDO::FETCH_COLUMN)) !== 1) {
            throw new RuntimeException('A single active academic-session enrolment covering today is required for a room transfer.');
        }
        $bedNumber = srmsAdmissionFirstAvailableBedNumber($pdo, (int) $room['room_id'], (int) $room['capacity'], $today);
        if ($bedNumber === null) {
            throw new RuntimeException('The selected room has no available bed.');
        }
        if ((int) $room['total_capacity'] > 0) {
            $capacityQuery = $pdo->prepare(
                "SELECT COUNT(*) FROM room_allocations
                 WHERE hostel_id = :hostel_id AND allocation_status = 'ACTIVE'
                   AND allocation_start_date <= :capacity_start
                   AND (allocation_end_date IS NULL OR allocation_end_date >= :capacity_end)
                   AND allocation_id <> :current_allocation"
            );
            $capacityQuery->execute([
                ':hostel_id' => $hostelId,
                ':capacity_start' => $today,
                ':capacity_end' => $today,
                ':current_allocation' => (int) $source['allocation_id'],
            ]);
            if ((int) $capacityQuery->fetchColumn() >= (int) $room['total_capacity']) {
                throw new RuntimeException('The hostel has reached its configured capacity.');
            }
        }

        $closeSource = $pdo->prepare(
            "UPDATE room_allocations SET allocation_status = 'ENDED',
                 allocation_end_date = :end_date,
                 remarks = CASE WHEN remarks IS NULL OR TRIM(remarks) = ''
                     THEN :reason_empty ELSE CONCAT(remarks, CHAR(10), :reason_append) END
             WHERE allocation_id = :allocation_id AND allocation_status = 'ACTIVE'"
        );
        $transferNote = 'Room change request ' . $requestId . ': ' . $decisionReason;
        $closeSource->execute([
            ':end_date' => $today,
            ':reason_empty' => $transferNote,
            ':reason_append' => $transferNote,
            ':allocation_id' => (int) $source['allocation_id'],
        ]);
        if ($closeSource->rowCount() !== 1) {
            throw new RuntimeException('The current allocation could not be closed safely.');
        }
        $allocationInsert = $pdo->prepare(
            "INSERT INTO room_allocations
                (student_id, hostel_id, block_id, floor_id, room_id, bed_number,
                 application_id, allocation_start_date, allocation_status,
                 allocation_reason, remarks, allocated_by)
             VALUES (:student_id, :hostel_id, :block_id, :floor_id, :room_id, :bed_number,
                     :application_id, :start_date, 'ACTIVE', 'ROOM_CHANGE', :remarks, :allocated_by)"
        );
        $allocationInsert->execute([
            ':student_id' => (int) $request['student_id'],
            ':hostel_id' => $hostelId,
            ':block_id' => (int) $room['block_id'],
            ':floor_id' => (int) $room['floor_id'],
            ':room_id' => (int) $room['room_id'],
            ':bed_number' => $bedNumber,
            ':application_id' => $source['application_id'] === null ? null : (int) $source['application_id'],
            ':start_date' => $today,
            ':remarks' => $decisionReason,
            ':allocated_by' => $wardenId,
        ]);
        $newAllocationId = (int) $pdo->lastInsertId();
        $complete = $pdo->prepare(
            "UPDATE room_change_requests
             SET status = 'COMPLETED', reviewed_by = :reviewed_by,
                 reviewed_at = CURRENT_TIMESTAMP, decision_reason = :reason,
                 resulting_allocation_id = :allocation_id
             WHERE request_id = :request_id AND status = 'PENDING'"
        );
        $complete->execute([
            ':reviewed_by' => $wardenId,
            ':reason' => $decisionReason,
            ':allocation_id' => $newAllocationId,
            ':request_id' => $requestId,
        ]);
        if ($complete->rowCount() !== 1) {
            throw new RuntimeException('The request changed while it was being completed.');
        }
        $audit = $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, old_values, new_values)
             VALUES (:user_id, 'COMPLETE_ROOM_CHANGE_REQUEST', 'hostels', 'room_change_requests', :record_id, :old_values, :new_values)"
        );
        $audit->execute([
            ':user_id' => $wardenId,
            ':record_id' => $requestId,
            ':old_values' => json_encode(['allocation_id' => (int) $source['allocation_id'], 'room_id' => (int) $source['room_id']], JSON_THROW_ON_ERROR),
            ':new_values' => json_encode(['allocation_id' => $newAllocationId, 'room_id' => (int) $room['room_id'], 'bed_number' => $bedNumber, 'reason' => $decisionReason], JSON_THROW_ON_ERROR),
        ]);
        srmsSynchronizeStudentAccountLifecycle($pdo, (int) $request['student_id'], $newAllocationId, $wardenId, 'Room-change request was completed.');
        $pdo->commit();
        roomChangeResponse(['status' => 'success', 'message' => 'Room-change request completed.', 'data' => ['allocation_id' => $newAllocationId, 'room_number' => (string) $room['room_number'], 'bed_number' => $bedNumber]]);
    } catch (Throwable $exception) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $message = $exception->getMessage();
        $httpStatus = str_contains($message, 'assigned hostel') ? 403 : (str_contains($message, 'unavailable') ? 409 : 422);
        error_log('SRMS Warden room-change decision failed: ' . $message);
        roomChangeResponse(['status' => 'error', 'message' => $message], $httpStatus);
    }
}

requireAnySrmsRole(['PARENT', 'STUDENT']);
if ($action !== 'REQUEST') {
    roomChangeResponse(['status' => 'error', 'message' => 'Unsupported room-change request action.'], 422);
}
$studentId = filter_var($input['student_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$requestedRoomId = filter_var($input['requested_room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$reason = trim((string) ($input['reason'] ?? ''));
if (!is_int($studentId) || $reason === '' || strlen($reason) > 1000
    || ($input['requested_room_id'] ?? null) !== null && !is_int($requestedRoomId)) {
    roomChangeResponse(['status' => 'error', 'message' => 'Choose a linked student and provide a reason up to 1,000 characters.'], 422);
}
try {
    $pdo = getDatabaseConnection();
    $scope = srmsLoadAllocationScope($pdo, $user);
    if ($scope['access'] !== 'scoped' || !in_array($studentId, $scope['student_ids'], true)) {
        roomChangeResponse(['status' => 'error', 'message' => 'You can request a room change only for a linked student.'], 403);
    }
    $pdo->beginTransaction();
    $studentLock = $pdo->prepare('SELECT student_id, student_status FROM students WHERE student_id = :student_id FOR UPDATE');
    $studentLock->execute([':student_id' => $studentId]);
    $student = $studentLock->fetch(PDO::FETCH_ASSOC);
    if (!$student || $student['student_status'] !== 'ACTIVE') {
        throw new RuntimeException('The student is not active.');
    }
    $allocationQuery = $pdo->prepare(
        "SELECT allocation_id, hostel_id, room_id
         FROM room_allocations
         WHERE student_id = :student_id AND allocation_status = 'ACTIVE'
           AND allocation_start_date <= CURRENT_DATE
           AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
         ORDER BY allocation_id DESC LIMIT 1 FOR UPDATE"
    );
    $allocationQuery->execute([':student_id' => $studentId]);
    $allocation = $allocationQuery->fetch(PDO::FETCH_ASSOC);
    if (!$allocation) {
        throw new RuntimeException('The student has no active room allocation to change.');
    }
    $pendingQuery = $pdo->prepare("SELECT request_id FROM room_change_requests WHERE student_id = :student_id AND status = 'PENDING' LIMIT 1 FOR UPDATE");
    $pendingQuery->execute([':student_id' => $studentId]);
    if ($pendingQuery->fetchColumn() !== false) {
        throw new RuntimeException('A room-change request is already pending for this student.');
    }
    if (is_int($requestedRoomId)) {
        $requestedQuery = $pdo->prepare(
            "SELECT room.room_id FROM rooms room
             INNER JOIN floors floor ON floor.floor_id = room.floor_id AND floor.status = 'ACTIVE'
             INNER JOIN blocks block ON block.block_id = floor.block_id AND block.status = 'ACTIVE'
             WHERE room.room_id = :room_id AND block.hostel_id = :hostel_id
               AND room.status = 'AVAILABLE' AND room.room_id <> :current_room
             FOR UPDATE"
        );
        $requestedQuery->execute([
            ':room_id' => $requestedRoomId,
            ':hostel_id' => (int) $allocation['hostel_id'],
            ':current_room' => (int) $allocation['room_id'],
        ]);
        if ($requestedQuery->fetchColumn() === false) {
            throw new RuntimeException('Choose a different active room in the student’s current hostel.');
        }
    } else {
        $requestedRoomId = null;
    }
    $insert = $pdo->prepare(
        'INSERT INTO room_change_requests
            (student_id, current_allocation_id, source_hostel_id, requested_room_id,
             reason, requested_by)
         VALUES (:student_id, :allocation_id, :hostel_id, :room_id, :reason, :requested_by)'
    );
    $insert->execute([
        ':student_id' => $studentId,
        ':allocation_id' => (int) $allocation['allocation_id'],
        ':hostel_id' => (int) $allocation['hostel_id'],
        ':room_id' => $requestedRoomId,
        ':reason' => $reason,
        ':requested_by' => (int) $user['user_id'],
    ]);
    $requestId = (int) $pdo->lastInsertId();
    $audit = $pdo->prepare(
        "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, new_values)
         VALUES (:user_id, 'CREATE_ROOM_CHANGE_REQUEST', 'hostels', 'room_change_requests', :record_id, :new_values)"
    );
    $audit->execute([
        ':user_id' => (int) $user['user_id'],
        ':record_id' => $requestId,
        ':new_values' => json_encode(['student_id' => $studentId, 'source_allocation_id' => (int) $allocation['allocation_id'], 'requested_room_id' => $requestedRoomId, 'reason' => $reason], JSON_THROW_ON_ERROR),
    ]);
    $pdo->commit();
    roomChangeResponse(['status' => 'success', 'message' => 'Room-change request sent to the assigned Warden.', 'data' => ['request_id' => $requestId]]);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $message = $exception->getMessage();
    $httpStatus = str_contains($message, 'linked student') ? 403 : (str_contains($message, 'already pending') ? 409 : 422);
    error_log('SRMS Parent/Student room-change request failed: ' . $message);
    roomChangeResponse(['status' => 'error', 'message' => $message], $httpStatus);
}
