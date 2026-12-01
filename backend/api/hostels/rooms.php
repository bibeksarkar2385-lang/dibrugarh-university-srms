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

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    srmsSessionJson([
        'status' => 'error',
        'message' => 'Method not allowed.',
    ], 405);
}

requireAnySrmsRole([
    'SYSTEM_ADMIN', 'VICE_CHANCELLOR', 'REGISTRAR', 'CHIEF_WARDEN',
    'ASSOCIATE_CHIEF_WARDEN', 'HOSTEL_WARDEN', 'PREFECT',
    'FLOOR_SECRETARY', 'STUDENT', 'PARENT', 'FACULTY', 'HOD',
]);

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';
require_once __DIR__ . '/../../middleware/hostel_eligibility.php';
require_once __DIR__ . '/../../middleware/student_account_lifecycle.php';
require_once __DIR__ . '/../admissions/workflow_helpers.php';

function srmsWriteRoomAllocationAudit(
    PDO $pdo,
    array $user,
    string $action,
    int $allocationId,
    ?array $oldValues,
    array $newValues,
): void {
    $statement = $pdo->prepare(
        'INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, old_values, new_values, ip_address, user_agent)
         VALUES
            (:user_id, :action, \'room_allocations\', \'room_allocations\', :record_id,
             :old_values, :new_values, :ip_address, :user_agent)'
    );
    $statement->execute([
        ':user_id' => (int) $user['user_id'],
        ':action' => $action,
        ':record_id' => $allocationId,
        ':old_values' => $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR),
        ':new_values' => json_encode($newValues, JSON_THROW_ON_ERROR),
        ':ip_address' => filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null,
        ':user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
            ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 500)
            : null,
    ]);
}

function srmsParseRoomAllocationDate(mixed $value): ?DateTimeImmutable
{
    if (!is_string($value) || $value === '') {
        return null;
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    return $date !== false && $date->format('Y-m-d') === $value ? $date : null;
}

try {
    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $user = getCurrentSrmsUser();
        if ($user === null || !srmsCanMutateRoomAllocations($user)) {
            srmsSessionJson([
                'status' => 'error',
                'code' => 'ROOM_ALLOCATION_WARDEN_ONLY',
                'message' => 'Only an authenticated Hostel Warden can change room allocations.',
            ], 403);
        }
        requireSrmsCsrfToken();

        $input = json_decode(file_get_contents('php://input') ?: '', true);
        if (!is_array($input)) {
            srmsSessionJson(['status' => 'error', 'message' => 'Invalid JSON request.'], 400);
        }

        $action = is_string($input['action'] ?? null)
            ? strtolower(trim($input['action']))
            : 'allocate';
        if (!in_array($action, ['allocate', 'transfer', 'vacate'], true)) {
            srmsSessionJson(['status' => 'error', 'message' => 'Unsupported allocation action.'], 422);
        }

        $allocationId = filter_var($input['allocation_id'] ?? null, FILTER_VALIDATE_INT);
        $studentId = filter_var($input['student_id'] ?? null, FILTER_VALIDATE_INT);
        $hostelId = filter_var($input['hostel_id'] ?? null, FILTER_VALIDATE_INT);
        $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT);
        $requestedBedNumber = null;
        if (array_key_exists('bed_number', $input)) {
            $parsedBedNumber = filter_var(
                $input['bed_number'],
                FILTER_VALIDATE_INT,
                ['options' => ['min_range' => 1]],
            );
            if (!is_int($parsedBedNumber)) {
                srmsSessionJson(['status' => 'error', 'message' => 'Choose a valid numbered bed slot.'], 422);
            }
            $requestedBedNumber = $parsedBedNumber;
        }
        $dateField = $action === 'vacate' ? 'effective_date' : 'allocation_start_date';
        $startDate = is_string($input[$dateField] ?? null)
            ? trim($input[$dateField])
            : '';
        $reason = is_string($input['allocation_reason'] ?? null)
            ? trim($input['allocation_reason'])
            : '';
        $dateValue = srmsParseRoomAllocationDate($startDate);

        if ($action === 'allocate' && (!$studentId || !$hostelId || !$roomId)) {
            srmsSessionJson(['status' => 'error', 'message' => 'Select a student, hostel and room.'], 422);
        }
        if ($action === 'transfer' && (!$allocationId || !$studentId || !$hostelId || !$roomId)) {
            srmsSessionJson(['status' => 'error', 'message' => 'Select the active allocation and a destination room.'], 422);
        }
        if ($action === 'vacate' && !$allocationId) {
            srmsSessionJson(['status' => 'error', 'message' => 'Select the active allocation to vacate.'], 422);
        }
        if (
            $dateValue === null
            || strlen($reason) > 255
            || ($action !== 'allocate' && $reason === '')
        ) {
            srmsSessionJson([
                'status' => 'error',
                'message' => 'Enter a valid effective date and a reason under 256 characters.',
            ], 422);
        }

        $scope = srmsLoadAllocationScope($pdo, $user);
        if ($scope['access'] !== 'scoped' || $scope['hostel_ids'] === []) {
            srmsSessionJson([
                'status' => 'error',
                'message' => 'No active Warden assignment is configured for this account.',
            ], 403);
        }

        $assignedHostelIds = $scope['hostel_ids'];
        $visibleHostelIds = SRMS_DEMO_SCOPE_ENABLED
            ? srmsDemoVisibleHostelIds($assignedHostelIds)
            : $assignedHostelIds;
        if ($visibleHostelIds === []) {
            srmsSessionJson(['status' => 'error', 'message' => 'No assigned hostel is available in this scope.'], 403);
        }

        $allocationHostelIds = [];
        if ($action !== 'vacate') {
            if (
                SRMS_DEMO_SCOPE_ENABLED
                && !srmsDemoHostelSelectionIdIsValid((int) $hostelId)
            ) {
                srmsSessionJson(['status' => 'error', 'message' => 'The selected hostel is outside the approved scope.'], 403);
            }
            $allocationHostelIds = SRMS_DEMO_SCOPE_ENABLED
                ? (srmsDemoResolveHostelSelection((int) $hostelId, $visibleHostelIds, false) ?? [])
                : [(int) $hostelId];
            if ($allocationHostelIds === []) {
                srmsSessionJson(['status' => 'error', 'message' => 'You are not assigned to the selected hostel.'], 403);
            }
        }

        $today = (string) $pdo->query('SELECT CURRENT_DATE')->fetchColumn();
        if ($action === 'vacate') {
            if ($dateValue->format('Y-m-d') > $today) {
                srmsSessionJson(['status' => 'error', 'message' => 'A room can only be vacated on or before today.'], 422);
            }
        } elseif ($dateValue->format('Y-m-d') < $today) {
            srmsSessionJson(['status' => 'error', 'message' => 'Room allocations cannot be backdated.'], 422);
        } elseif ($action === 'transfer' && $dateValue->format('Y-m-d') !== $today) {
            srmsSessionJson(['status' => 'error', 'message' => 'A room transfer must take effect today.'], 422);
        }

        $pdo->beginTransaction();
        try {
            $sourceAllocation = null;
            if ($action !== 'allocate') {
                $sourceStatement = $pdo->prepare(
                    "SELECT ra.allocation_id, ra.student_id, ra.application_id, ra.hostel_id, ra.block_id,
                            ra.floor_id, ra.room_id, ra.allocation_start_date,
                            ra.allocation_end_date, ra.allocation_status, ra.allocation_reason,
                            ra.remarks, h.hostel_name, h.hostel_code, b.block_name,
                            f.floor_name, r.room_number
                     FROM room_allocations ra
                     INNER JOIN hostels h ON h.hostel_id = ra.hostel_id
                     INNER JOIN blocks b ON b.block_id = ra.block_id
                                        AND b.hostel_id = ra.hostel_id
                     INNER JOIN floors f ON f.floor_id = ra.floor_id
                                        AND f.block_id = ra.block_id
                     INNER JOIN rooms r ON r.room_id = ra.room_id
                                       AND r.floor_id = ra.floor_id
                     WHERE ra.allocation_id = :allocation_id
                       AND ra.allocation_status = 'ACTIVE'"
                );
                $sourceStatement->execute([':allocation_id' => $allocationId]);
                $sourceAllocation = $sourceStatement->fetch(PDO::FETCH_ASSOC);
                if (!$sourceAllocation) {
                    $pdo->rollBack();
                    srmsSessionJson(['status' => 'error', 'message' => 'The active allocation is not available in your assigned hostel.'], 403);
                }
                if (!in_array((int) $sourceAllocation['hostel_id'], $assignedHostelIds, true)) {
                    $pdo->rollBack();
                    srmsSessionJson(['status' => 'error', 'message' => 'You are not assigned to this allocation’s hostel.'], 403);
                }
                if ($action === 'transfer' && (int) $sourceAllocation['student_id'] !== (int) $studentId) {
                    $pdo->rollBack();
                    srmsSessionJson(['status' => 'error', 'message' => 'The selected student does not match the active allocation.'], 403);
                }
                $studentId = (int) $sourceAllocation['student_id'];
                if (
                    $action === 'vacate'
                    && $dateValue->format('Y-m-d') < $sourceAllocation['allocation_start_date']
                ) {
                    throw new InvalidArgumentException('The vacate date cannot precede the allocation start date.');
                }
            }

            $studentStatement = $pdo->prepare(
                'SELECT student_id, gender, admission_date, student_status
                 FROM students
                 WHERE student_id = :student_id
                 FOR UPDATE'
            );
            $studentStatement->execute([':student_id' => $studentId]);
            $student = $studentStatement->fetch(PDO::FETCH_ASSOC);
            if (!$student) {
                throw new InvalidArgumentException('The student record no longer exists.');
            }
            if ($action !== 'vacate' && $student['student_status'] !== 'ACTIVE') {
                throw new InvalidArgumentException('The student is not active and cannot receive a room allocation.');
            }

            $targetHostelIds = $action === 'vacate'
                ? [(int) $sourceAllocation['hostel_id']]
                : $allocationHostelIds;
            if ($action === 'transfer' && !in_array((int) $sourceAllocation['hostel_id'], $targetHostelIds, true)) {
                $pdo->rollBack();
                srmsSessionJson(['status' => 'error', 'message' => 'A transfer must stay within the student’s currently assigned hostel.'], 403);
            }

            $hostelParams = [];
            $hostelPredicate = srmsIdScopePredicate(
                'hostel_id',
                $targetHostelIds,
                'locked_hostel_',
                $hostelParams,
            );
            $hostelStatement = $pdo->prepare(
                "SELECT hostel_id, hostel_code, hostel_name, hostel_type, total_capacity, status
                 FROM hostels
                 WHERE {$hostelPredicate}
                 ORDER BY hostel_id
                 FOR UPDATE"
            );
            $hostelStatement->execute($hostelParams);
            $lockedHostels = [];
            foreach ($hostelStatement->fetchAll(PDO::FETCH_ASSOC) as $hostelRow) {
                $lockedHostels[(int) $hostelRow['hostel_id']] = $hostelRow;
            }
            if ($lockedHostels === []) {
                $pdo->rollBack();
                srmsSessionJson(['status' => 'error', 'message' => 'You are not assigned to an active hostel.'], 403);
            }

            $sourceLocked = null;
            if ($action !== 'allocate') {
                $sourceLockStatement = $pdo->prepare(
                    "SELECT allocation_id, student_id, application_id, hostel_id, block_id, floor_id, room_id,
                            allocation_start_date, allocation_end_date, allocation_status,
                            allocation_reason, remarks
                     FROM room_allocations
                     WHERE allocation_id = :allocation_id
                       AND student_id = :student_id
                       AND allocation_status = 'ACTIVE'
                       AND allocation_start_date <= CURRENT_DATE
                       AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
                     FOR UPDATE"
                );
                $sourceLockStatement->execute([
                    ':allocation_id' => $allocationId,
                    ':student_id' => $studentId,
                ]);
                $sourceLocked = $sourceLockStatement->fetch(PDO::FETCH_ASSOC);
                if (!$sourceLocked) {
                    throw new InvalidArgumentException('The allocation is no longer active.');
                }
            }

            if ($action === 'vacate') {
                $sourceHostel = $lockedHostels[(int) $sourceLocked['hostel_id']] ?? null;
                if (!$sourceHostel || $sourceHostel['status'] !== 'ACTIVE') {
                    throw new InvalidArgumentException('The assigned hostel is unavailable.');
                }
                $newRemarks = trim((string) $sourceLocked['remarks']);
                $newRemarks = $newRemarks === ''
                    ? 'Vacated: ' . $reason
                    : $newRemarks . "\nVacated: " . $reason;
                $vacateStatement = $pdo->prepare(
                    "UPDATE room_allocations
                     SET allocation_status = 'ENDED',
                         allocation_end_date = :end_date,
                         remarks = :remarks
                     WHERE allocation_id = :allocation_id
                       AND allocation_status = 'ACTIVE'"
                );
                $vacateStatement->execute([
                    ':end_date' => $dateValue->format('Y-m-d'),
                    ':remarks' => $newRemarks,
                    ':allocation_id' => $allocationId,
                ]);
                if ($vacateStatement->rowCount() !== 1) {
                    throw new RuntimeException('The allocation could not be vacated safely.');
                }
                $oldValues = $sourceLocked + [
                    'hostel_name' => $sourceAllocation['hostel_name'],
                    'hostel_code' => $sourceAllocation['hostel_code'],
                    'block_name' => $sourceAllocation['block_name'],
                    'floor_name' => $sourceAllocation['floor_name'],
                    'room_number' => $sourceAllocation['room_number'],
                ];
                $newValues = [
                    'action' => 'VACATE_ROOM',
                    'student_id' => $studentId,
                    'previous_room' => [
                        'hostel_id' => (int) $sourceLocked['hostel_id'],
                        'hostel_code' => $sourceAllocation['hostel_code'],
                        'block_id' => (int) $sourceLocked['block_id'],
                        'block_name' => $sourceAllocation['block_name'],
                        'floor_id' => (int) $sourceLocked['floor_id'],
                        'floor_name' => $sourceAllocation['floor_name'],
                        'room_id' => (int) $sourceLocked['room_id'],
                        'room_number' => $sourceAllocation['room_number'],
                    ],
                    'new_room' => null,
                    'effective_date' => $dateValue->format('Y-m-d'),
                    'responsible_user_id' => (int) $user['user_id'],
                    'reason' => $reason,
                ];
                srmsWriteRoomAllocationAudit($pdo, $user, 'VACATE_ROOM', (int) $allocationId, $oldValues, $newValues);
                $lifecycleResult = srmsSynchronizeStudentAccountLifecycle(
                    $pdo,
                    $studentId,
                    (int) $allocationId,
                    (int) $user['user_id'],
                    'The final valid active hostel allocation was vacated.',
                );
                $pdo->commit();
                srmsSessionJson([
                    'status' => 'success',
                    'message' => 'The student room allocation was vacated.',
                    'allocation_id' => (int) $allocationId,
                    'account_lifecycle' => [
                        'status' => $lifecycleResult['status'],
                        'created' => $lifecycleResult['created'],
                        'reactivated' => $lifecycleResult['reactivated'],
                    ],
                ]);
            }

            if ($student['student_status'] !== 'ACTIVE') {
                throw new InvalidArgumentException('The student is not active and cannot receive a room allocation.');
            }
            if (
                $student['admission_date'] !== null
                && $startDate < $student['admission_date']
            ) {
                throw new InvalidArgumentException('The allocation date cannot precede the student’s admission date.');
            }

            $academicSessionStatement = $pdo->prepare(
                "SELECT academic_session
                 FROM student_session_enrolments
                 WHERE student_id = :student_id
                   AND status = 'ACTIVE'
                   AND NULLIF(TRIM(academic_session), '') IS NOT NULL
                   AND (start_date IS NULL OR start_date <= :session_start_date)
                   AND (end_date IS NULL OR end_date >= :session_end_date)
                 FOR UPDATE"
            );
            $academicSessionStatement->execute([
                ':student_id' => $studentId,
                ':session_start_date' => $startDate,
                ':session_end_date' => $startDate,
            ]);
            $academicSessions = $academicSessionStatement->fetchAll(PDO::FETCH_COLUMN);
            if (count($academicSessions) !== 1) {
                throw new InvalidArgumentException(
                    'A single active academic-session enrollment covering the allocation date is required.'
                );
            }
            $academicSession = (string) $academicSessions[0];

            $targetRoomParams = [];
            $targetRoomPredicate = srmsIdScopePredicate(
                'h.hostel_id',
                $targetHostelIds,
                'target_room_hostel_',
                $targetRoomParams,
            );
            $roomStatement = $pdo->prepare(
                "SELECT r.room_id, r.floor_id, r.room_number, r.capacity, r.status,
                        f.floor_name, f.floor_number, f.status AS floor_status,
                        b.block_id, b.block_name, b.status AS block_status,
                        h.hostel_id, h.hostel_code, h.hostel_name, h.hostel_type,
                        h.total_capacity, h.status AS hostel_status
                 FROM rooms r
                 INNER JOIN floors f ON f.floor_id = r.floor_id
                 INNER JOIN blocks b ON b.block_id = f.block_id
                 INNER JOIN hostels h ON h.hostel_id = b.hostel_id
                 WHERE r.room_id = :room_id
                   AND {$targetRoomPredicate}
                 FOR UPDATE"
            );
            $roomStatement->execute([':room_id' => $roomId] + $targetRoomParams);
            $room = $roomStatement->fetch(PDO::FETCH_ASSOC);
            if (!$room) {
                $pdo->rollBack();
                srmsSessionJson(['status' => 'error', 'message' => 'The selected room is outside your assigned hostel(s).'], 403);
            }
            if (
                $room['hostel_status'] !== 'ACTIVE'
                || $room['block_status'] !== 'ACTIVE'
                || $room['floor_status'] !== 'ACTIVE'
            ) {
                throw new InvalidArgumentException('The hostel, block or floor is not active for allocation.');
            }
            if ($room['status'] !== 'AVAILABLE') {
                throw new InvalidArgumentException('The selected room is marked unavailable.');
            }
            if (
                $action === 'transfer'
                && (int) $room['hostel_id'] !== (int) $sourceLocked['hostel_id']
            ) {
                $pdo->rollBack();
                srmsSessionJson(['status' => 'error', 'message' => 'A transfer must remain within the current assigned hostel.'], 403);
            }
            if (
                $action === 'transfer'
                && (int) $room['room_id'] === (int) $sourceLocked['room_id']
            ) {
                throw new InvalidArgumentException('Choose a different room for a transfer.');
            }

            srmsAssertStudentEligibleForHostel(
                is_string($student['gender']) ? $student['gender'] : null,
                is_string($room['hostel_type']) ? $room['hostel_type'] : null,
            );

            $workflowAdmission = null;
            $applicationId = $action === 'transfer'
                ? (isset($sourceLocked['application_id']) && $sourceLocked['application_id'] !== null
                    ? (int) $sourceLocked['application_id']
                    : null)
                : null;
            if ($action === 'allocate') {
                $workflowAdmissionStatement = $pdo->prepare(
                    "SELECT admission.admission_id, admission.admission_status,
                            admission.verification_status, admission.allocation_status,
                            application.application_id, application.status AS application_status,
                            application.preferred_hostel_id
                     FROM student_admissions admission
                     LEFT JOIN hostel_applications application
                       ON application.student_id = admission.student_id
                     WHERE admission.student_id = :student_id
                     ORDER BY admission.admission_id DESC, application.application_id DESC
                     FOR UPDATE"
                );
                $workflowAdmissionStatement->execute([':student_id' => $studentId]);
                $workflowAdmissions = $workflowAdmissionStatement->fetchAll(PDO::FETCH_ASSOC);
                if (count($workflowAdmissions) > 1) {
                    throw new InvalidArgumentException(
                        'This student has multiple admission workflow records; resolve them before room allocation.'
                    );
                }
                if ($workflowAdmissions !== []) {
                    $workflowAdmission = $workflowAdmissions[0];
                    if (
                        $workflowAdmission['admission_status'] !== 'CONFIRMED'
                        || $workflowAdmission['verification_status'] !== 'VERIFIED'
                        || $workflowAdmission['allocation_status'] !== 'PENDING'
                        || $workflowAdmission['application_status'] !== 'APPROVED'
                        || (int) $workflowAdmission['preferred_hostel_id'] !== (int) $room['hostel_id']
                    ) {
                        throw new InvalidArgumentException(
                            'This admission must be accepted for the selected physical hostel unit before room allocation.'
                        );
                    }
                    $applicationId = (int) $workflowAdmission['application_id'];
                }
            }

            $conflictStatement = $pdo->prepare(
                "SELECT allocation_id
                 FROM room_allocations
                 WHERE student_id = :student_id
                   AND allocation_status = 'ACTIVE'
                   AND (allocation_end_date IS NULL OR allocation_end_date >= :start_date)
                   AND allocation_id <> :excluded_allocation_id
                 LIMIT 1
                 FOR UPDATE"
            );
            $conflictStatement->execute([
                ':student_id' => $studentId,
                ':start_date' => $startDate,
                ':excluded_allocation_id' => $action === 'transfer' ? (int) $allocationId : 0,
            ]);
            if ($conflictStatement->fetchColumn()) {
                throw new InvalidArgumentException('This student has a conflicting active room allocation.');
            }

            $roomOccupancy = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM room_allocations
                 WHERE room_id = :room_id
                   AND allocation_status = 'ACTIVE'
                   AND allocation_start_date <= :occupancy_start_date
                   AND (allocation_end_date IS NULL OR allocation_end_date >= :occupancy_end_date)"
            );
            $roomOccupancy->execute([
                ':room_id' => (int) $room['room_id'],
                ':occupancy_start_date' => $startDate,
                ':occupancy_end_date' => $startDate,
            ]);
            $roomOccupancyCount = (int) $roomOccupancy->fetchColumn();
            if ($roomOccupancyCount >= (int) $room['capacity']) {
                throw new InvalidArgumentException('The selected room has no available beds.');
            }
            $availableBedNumbers = srmsAdmissionAvailableBedNumbersForRoom(
                $pdo,
                (int) $room['room_id'],
                (int) $room['capacity'],
                $startDate,
                $action === 'transfer' ? (int) $allocationId : null,
            );
            if ($availableBedNumbers === []) {
                throw new InvalidArgumentException('The selected room has no available bed slot.');
            }
            if ($requestedBedNumber !== null) {
                if (!in_array($requestedBedNumber, $availableBedNumbers, true)) {
                    throw new InvalidArgumentException('The selected bed is no longer available in this room. Refresh the room list and choose another bed.');
                }
                $bedNumber = $requestedBedNumber;
            } else {
                $bedNumber = $availableBedNumbers[0];
            }

            $hostelOccupancy = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM room_allocations
                 WHERE hostel_id = :hostel_id
                   AND allocation_status = 'ACTIVE'
                   AND (allocation_end_date IS NULL OR allocation_end_date >= :start_date)
                   AND allocation_id <> :excluded_allocation_id"
            );
            $hostelOccupancy->execute([
                ':hostel_id' => (int) $room['hostel_id'],
                ':start_date' => $startDate,
                ':excluded_allocation_id' => $action === 'transfer' ? (int) $allocationId : 0,
            ]);
            if ((int) $room['total_capacity'] > 0
                && (int) $hostelOccupancy->fetchColumn() >= (int) $room['total_capacity']) {
                throw new InvalidArgumentException('The selected hostel has reached its database capacity.');
            }

            if ($action === 'transfer') {
                $transferStatement = $pdo->prepare(
                    "UPDATE room_allocations
                     SET allocation_status = 'ENDED',
                         allocation_end_date = :end_date,
                         remarks = CASE
                             WHEN remarks IS NULL OR TRIM(remarks) = ''
                             THEN :reason_empty
                             ELSE CONCAT(remarks, CHAR(10), :reason_append)
                         END
                     WHERE allocation_id = :allocation_id
                       AND allocation_status = 'ACTIVE'"
                );
                $transferNote = 'Transferred: ' . $reason;
                $transferStatement->execute([
                    ':end_date' => $startDate,
                    ':reason_empty' => $transferNote,
                    ':reason_append' => $transferNote,
                    ':allocation_id' => (int) $allocationId,
                ]);
                if ($transferStatement->rowCount() !== 1) {
                    throw new RuntimeException('The previous allocation could not be closed safely.');
                }
            }

            $insert = $pdo->prepare(
                "INSERT INTO room_allocations
                    (student_id, application_id, hostel_id, block_id, floor_id, room_id, bed_number,
                     allocation_start_date, allocation_status, allocation_reason, allocated_by)
                 VALUES
                    (:student_id, :application_id, :hostel_id, :block_id, :floor_id, :room_id, :bed_number,
                     :start_date, 'ACTIVE', :reason, :allocated_by)"
            );
            $insert->execute([
                ':student_id' => $studentId,
                ':application_id' => $applicationId,
                ':hostel_id' => (int) $room['hostel_id'],
                ':block_id' => (int) $room['block_id'],
                ':floor_id' => (int) $room['floor_id'],
                ':room_id' => (int) $room['room_id'],
                ':bed_number' => $bedNumber,
                ':start_date' => $startDate,
                ':reason' => $reason !== '' ? $reason : null,
                ':allocated_by' => (int) $user['user_id'],
            ]);
            $newAllocationId = (int) $pdo->lastInsertId();
            $newRoom = [
                'hostel_id' => (int) $room['hostel_id'],
                'hostel_code' => $room['hostel_code'],
                'hostel_name' => $room['hostel_name'],
                'block_id' => (int) $room['block_id'],
                'block_name' => $room['block_name'],
                'floor_id' => (int) $room['floor_id'],
                'floor_name' => $room['floor_name'],
                'room_id' => (int) $room['room_id'],
                'room_number' => $room['room_number'],
                'bed_number' => $bedNumber,
            ];
            $auditValues = [
                'action' => $action === 'transfer' ? 'TRANSFER_ROOM' : 'ALLOCATE_ROOM',
                'student_id' => (int) $studentId,
                'previous_room' => $action === 'transfer'
                    ? [
                        'hostel_id' => (int) $sourceLocked['hostel_id'],
                        'hostel_code' => $sourceAllocation['hostel_code'],
                        'hostel_name' => $sourceAllocation['hostel_name'],
                        'block_id' => (int) $sourceLocked['block_id'],
                        'block_name' => $sourceAllocation['block_name'],
                        'floor_id' => (int) $sourceLocked['floor_id'],
                        'floor_name' => $sourceAllocation['floor_name'],
                        'room_id' => (int) $sourceLocked['room_id'],
                        'room_number' => $sourceAllocation['room_number'],
                    ]
                    : null,
                'new_room' => $newRoom,
                'allocation_start_date' => $startDate,
                'academic_session' => $academicSession,
                'responsible_user_id' => (int) $user['user_id'],
                'reason' => $reason !== '' ? $reason : null,
            ];

            if ($action === 'transfer') {
                $oldValues = $sourceLocked + [
                    'hostel_name' => $sourceAllocation['hostel_name'],
                    'hostel_code' => $sourceAllocation['hostel_code'],
                    'block_name' => $sourceAllocation['block_name'],
                    'floor_name' => $sourceAllocation['floor_name'],
                    'room_number' => $sourceAllocation['room_number'],
                ];
                $oldNewValues = $auditValues;
                $oldNewValues['previous_allocation_id'] = (int) $allocationId;
                $oldNewValues['new_allocation_id'] = $newAllocationId;
                srmsWriteRoomAllocationAudit(
                    $pdo,
                    $user,
                    'TRANSFER_ROOM',
                    (int) $allocationId,
                    $oldValues,
                    $oldNewValues,
                );
                srmsWriteRoomAllocationAudit(
                    $pdo,
                    $user,
                    'TRANSFER_ROOM_IN',
                    $newAllocationId,
                    null,
                    $oldNewValues,
                );
            } else {
                srmsWriteRoomAllocationAudit(
                    $pdo,
                    $user,
                    'ALLOCATE_ROOM',
                    $newAllocationId,
                    null,
                    $auditValues,
                );
            }

            if ($workflowAdmission !== null) {
                $admissionUpdate = $pdo->prepare(
                    "UPDATE student_admissions
                     SET allocation_status = 'ALLOCATED', allocation_exception_reason = NULL
                     WHERE admission_id = :admission_id
                       AND admission_status = 'CONFIRMED'
                       AND verification_status = 'VERIFIED'
                       AND allocation_status = 'PENDING'"
                );
                $admissionUpdate->execute([
                    ':admission_id' => (int) $workflowAdmission['admission_id'],
                ]);
                if ($admissionUpdate->rowCount() !== 1) {
                    throw new RuntimeException('The admission allocation status could not be updated safely.');
                }

                $historyStatement = $pdo->prepare(
                    "INSERT INTO student_admission_history
                        (admission_id, event_type, details, performed_by)
                     VALUES (:admission_id, 'ROOM_ALLOCATED', :details, :performed_by)"
                );
                $historyStatement->execute([
                    ':admission_id' => (int) $workflowAdmission['admission_id'],
                    ':details' => json_encode([
                        'application_id' => $applicationId,
                        'allocation_id' => $newAllocationId,
                        'hostel_id' => (int) $room['hostel_id'],
                        'room_id' => (int) $room['room_id'],
                        'bed_number' => $bedNumber,
                    ], JSON_THROW_ON_ERROR),
                    ':performed_by' => (int) $user['user_id'],
                ]);
            }

            $lifecycleResult = srmsSynchronizeStudentAccountLifecycle(
                $pdo,
                $studentId,
                $newAllocationId,
                (int) $user['user_id'],
                'Valid active hostel allocation is recorded.',
            );
            $pdo->commit();

            $response = [
                'status' => 'success',
                'message' => $action === 'transfer'
                    ? 'Student transferred to the selected room.'
                    : 'Student allocated to the selected room.',
                'allocation_id' => $newAllocationId,
                'account_lifecycle' => [
                    'status' => $lifecycleResult['status'],
                    'created' => $lifecycleResult['created'],
                    'reactivated' => $lifecycleResult['reactivated'],
                ],
            ];
            srmsSessionJson($response, 201);
        } catch (InvalidArgumentException $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            srmsSessionJson(['status' => 'error', 'message' => $exception->getMessage()], 422);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $exception;
        }
    }

    if (($_GET['view'] ?? '') === 'history') {
        requireAnySrmsRole([
            'VICE_CHANCELLOR', 'SYSTEM_ADMIN', 'CHIEF_WARDEN',
            'HOSTEL_WARDEN', 'ASSOCIATE_CHIEF_WARDEN',
        ]);
        $currentUser = getCurrentSrmsUser();
        if ($currentUser === null) {
            srmsSessionJson(['status' => 'error', 'message' => 'Authentication is required.'], 401);
        }

        $scope = srmsLoadAllocationScope($pdo, $currentUser);
        if ($scope['access'] === 'denied') {
            srmsSessionJson([
                'status' => 'error',
                'code' => $scope['code'],
                'message' => $scope['message'],
            ], 403);
        }

        $historyConditions = [];
        $historyParams = [];
        if ($scope['access'] === 'scoped') {
            if ($scope['hostel_ids'] === []) {
                srmsSessionJson(['status' => 'error', 'message' => 'No assigned hostel is available.'], 403);
            }
            $historyConditions[] = srmsIdScopePredicate(
                'ra.hostel_id',
                $scope['hostel_ids'],
                'history_scope_hostel_',
                $historyParams,
            );
        }
        if (
            SRMS_DEMO_SCOPE_ENABLED
            && ($currentUser['active_portal'] ?? null) !== 'VICE_CHANCELLOR'
        ) {
            $historyVisibleIds = $scope['access'] === 'all'
                ? srmsDemoHostelIds()
                : srmsDemoVisibleHostelIds($scope['hostel_ids']);
            if ($historyVisibleIds === []) {
                srmsSessionJson(['status' => 'error', 'message' => 'No approved hostel is available in this scope.'], 403);
            }
            $historyConditions[] = srmsIdScopePredicate(
                'ra.hostel_id',
                $historyVisibleIds,
                'history_demo_hostel_',
                $historyParams,
            );
        }

        $historyWhere = $historyConditions === []
            ? ''
            : ' WHERE ' . implode(' AND ', $historyConditions);
        $historyStatement = $pdo->prepare(
            "SELECT ra.allocation_id, ra.student_id, s.registration_no, s.roll_no,
                    TRIM(CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name)) AS student_name,
                    ra.hostel_id, h.hostel_code, h.hostel_name,
                    ra.block_id, b.block_name, ra.floor_id, f.floor_name,
                    ra.room_id, r.room_number, ra.bed_number, r.capacity AS room_capacity,
                    ra.allocation_start_date, ra.allocation_end_date,
                    ra.allocation_status, ra.allocation_reason, ra.remarks,
                    ra.allocated_by, ra.created_at AS allocated_at,
                    COALESCE(
                        NULLIF(TRIM(CONCAT_WS(' ', allocator.first_name, allocator.middle_name, allocator.last_name)), ''),
                        allocator_user.username,
                        CONCAT('User #', ra.allocated_by)
                    ) AS allocated_by_name
             FROM room_allocations ra
             INNER JOIN students s ON s.student_id = ra.student_id
             INNER JOIN hostels h ON h.hostel_id = ra.hostel_id
             INNER JOIN blocks b ON b.block_id = ra.block_id
                                AND b.hostel_id = ra.hostel_id
             INNER JOIN floors f ON f.floor_id = ra.floor_id
                                AND f.block_id = ra.block_id
             INNER JOIN rooms r ON r.room_id = ra.room_id
                               AND r.floor_id = ra.floor_id
             LEFT JOIN users allocator_user ON allocator_user.user_id = ra.allocated_by
             LEFT JOIN staff_profiles allocator ON allocator.user_id = ra.allocated_by
             {$historyWhere}
             ORDER BY ra.created_at DESC, ra.allocation_id DESC"
        );
        $historyStatement->execute($historyParams);
        $history = $historyStatement->fetchAll(PDO::FETCH_ASSOC);

        $historyIds = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['allocation_id'],
            $history,
        )));
        $latestAuditByAllocation = [];
        if ($historyIds !== []) {
            $auditParams = [];
            $auditPredicate = srmsIdScopePredicate(
                'audit.record_id',
                $historyIds,
                'history_audit_id_',
                $auditParams,
            );
            $auditStatement = $pdo->prepare(
                "SELECT audit.audit_id, audit.record_id, audit.action, audit.user_id,
                        audit.created_at, audit.new_values,
                        COALESCE(
                            NULLIF(TRIM(CONCAT_WS(' ', actor.first_name, actor.middle_name, actor.last_name)), ''),
                            actor_user.username
                        ) AS actor_name
                 FROM audit_logs audit
                 LEFT JOIN users actor_user ON actor_user.user_id = audit.user_id
                 LEFT JOIN staff_profiles actor ON actor.user_id = audit.user_id
                 WHERE audit.module = 'room_allocations'
                   AND audit.table_name = 'room_allocations'
                   AND {$auditPredicate}
                 ORDER BY audit.audit_id DESC"
            );
            $auditStatement->execute($auditParams);
            foreach ($auditStatement->fetchAll(PDO::FETCH_ASSOC) as $auditRow) {
                $recordId = (int) $auditRow['record_id'];
                if (!isset($latestAuditByAllocation[$recordId])) {
                    $latestAuditByAllocation[$recordId] = $auditRow;
                }
            }
        }

        foreach ($history as &$allocation) {
            foreach (['allocation_id', 'student_id', 'hostel_id', 'block_id', 'floor_id', 'room_id', 'allocated_by', 'room_capacity'] as $key) {
                $allocation[$key] = (int) $allocation[$key];
            }
            $allocation['bed_number'] = $allocation['bed_number'] === null
                ? null
                : (int) $allocation['bed_number'];
            $allocation['latest_action'] = null;
            $allocation['latest_action_by'] = null;
            $allocation['latest_action_at'] = null;
            $allocation['latest_action_reason'] = null;
            $auditRow = $latestAuditByAllocation[$allocation['allocation_id']] ?? null;
            if ($auditRow !== null) {
                $allocation['latest_action'] = $auditRow['action'];
                $allocation['latest_action_by'] = $auditRow['actor_name'];
                $allocation['latest_action_at'] = $auditRow['created_at'];
                $auditValues = is_string($auditRow['new_values'])
                    ? json_decode($auditRow['new_values'], true)
                    : null;
                if (is_array($auditValues) && is_string($auditValues['reason'] ?? null)) {
                    $allocation['latest_action_reason'] = $auditValues['reason'];
                }
            }
        }
        unset($allocation);

        srmsSessionJson([
            'status' => 'success',
            'message' => 'Allocation history retrieved successfully.',
            'data' => $history,
            'total' => count($history),
            'read_only' => true,
        ]);
    }

    if (($_GET['view'] ?? '') === 'allocations') {
        // Student names, registration numbers and room details are personal data.
        // Default-deny: scope strictly by role and ownership (see allocation_scope.php).
        $currentUser = getCurrentSrmsUser();
        if ($currentUser === null) {
            srmsSessionJson([
                'status' => 'error',
                'success' => false,
                'message' => 'Authentication is required.',
            ], 401);
        }

        $scope = srmsLoadAllocationScope($pdo, $currentUser);
        if ($scope['access'] === 'denied') {
            srmsSessionJson([
                'status' => 'error',
                'success' => false,
                'code' => $scope['code'],
                'message' => $scope['message'],
            ], 403);
        }

        $allocations = srmsFetchAllocations($pdo, $scope);
        if (
            SRMS_DEMO_SCOPE_ENABLED
            && ($currentUser['active_portal'] ?? null) !== 'VICE_CHANCELLOR'
        ) {
            $visibleHostelIds = $scope['access'] === 'all'
                ? srmsDemoHostelIds()
                : srmsDemoVisibleHostelIds($scope['hostel_ids']);
            if ($visibleHostelIds === []) {
                srmsSessionJson([
                    'status' => 'error',
                    'success' => false,
                    'message' => 'No approved demo hostel is assigned to this account.',
                ], 403);
            }
            $allocations = array_values(array_filter(
                $allocations,
                static fn (array $allocation): bool =>
                    in_array((int) $allocation['hostel_id'], $visibleHostelIds, true),
            ));
        }

        srmsSessionJson([
            'status' => 'success',
            'message' => 'Active room allocations retrieved successfully.',
            'data' => $allocations,
            'total' => count($allocations),
        ]);
    }

    $currentUser = getCurrentSrmsUser();
    $effectiveRoles = match ($currentUser['active_portal'] ?? null) {
        'HOD' => ['HOD'],
        'HOSTEL_WARDEN' => ['HOSTEL_WARDEN'],
        default => $currentUser['roles'] ?? [],
    };
    $inventoryRoles = [
        'VICE_CHANCELLOR', 'SYSTEM_ADMIN', 'CHIEF_WARDEN',
        'HOSTEL_WARDEN', 'ASSOCIATE_CHIEF_WARDEN',
    ];
    if (array_intersect($inventoryRoles, $effectiveRoles) === []) {
        srmsSessionJson([
            'status' => 'error',
            'message' => 'You are not authorized to inspect room inventory.',
        ], 403);
    }

    $showAllUniversityRooms = ($currentUser['active_portal'] ?? null) === 'VICE_CHANCELLOR'
        && in_array('VICE_CHANCELLOR', $currentUser['roles'], true);
    $params = [];
    $conditions = [];
    $visibleHostelIds = SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityRooms
        ? srmsDemoHostelIds()
        : [];
    $requestedHostelId = null;
    $requestedHostelIds = $visibleHostelIds;
    if (isset($_GET['hostel_id'])) {
        if (!is_string($_GET['hostel_id']) || !preg_match('/\A[1-9][0-9]*\z/', $_GET['hostel_id'])) {
            srmsSessionJson([
                'status' => 'error',
                'message' => 'hostel_id must be a positive integer.',
            ], 400);
        }
        $requestedHostelId = (int) $_GET['hostel_id'];
        if (SRMS_DEMO_SCOPE_ENABLED) {
            if (srmsDemoHostelSelectionIdIsValid($requestedHostelId)) {
                $requestedHostelIds = srmsDemoResolveHostelSelection(
                    $requestedHostelId,
                    $showAllUniversityRooms ? srmsDemoHostelIds() : $visibleHostelIds,
                    ($currentUser['active_portal'] ?? null) !== 'HOSTEL_WARDEN',
                ) ?? [];
            } elseif ($showAllUniversityRooms) {
                $requestedHostelIds = [$requestedHostelId];
            } else {
                srmsSessionJson([
                    'status' => 'error',
                    'message' => 'The selected hostel is outside the approved scope.',
                ], 403);
            }
        } else {
            $conditions[] = 'h.hostel_id = :hostel_id';
            $params[':hostel_id'] = $requestedHostelId;
        }
    }

    if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $effectiveRoles) !== []) {
        $scope = srmsLoadAllocationScope($pdo, $currentUser);
        if ($scope['access'] === 'denied') {
            srmsSessionJson([
                'status' => 'error',
                'success' => false,
                'code' => $scope['code'],
                'message' => $scope['message'],
            ], 403);
        }
        if ($scope['access'] === 'scoped') {
            if ($scope['hostel_ids'] === []) {
                srmsSessionJson(['status' => 'error', 'message' => 'No assigned hostel is available.'], 403);
            }
            if (SRMS_DEMO_SCOPE_ENABLED) {
                $visibleHostelIds = srmsDemoVisibleHostelIds($scope['hostel_ids']);
                if ($visibleHostelIds === []) {
                    srmsSessionJson(['status' => 'error', 'message' => 'No assigned hostel is available in the approved scope.'], 403);
                }
                if ($requestedHostelId !== null) {
                    $requestedHostelIds = srmsDemoResolveHostelSelection(
                        $requestedHostelId,
                        $visibleHostelIds,
                        ($currentUser['active_portal'] ?? null) !== 'HOSTEL_WARDEN',
                    ) ?? [];
                    if ($requestedHostelIds === []) {
                        srmsSessionJson([
                            'status' => 'error',
                            'success' => false,
                            'message' => 'You are not assigned to this hostel.',
                        ], 403);
                    }
                } else {
                    $requestedHostelIds = $visibleHostelIds;
                }
            }
            if (
                $requestedHostelId !== null
                && !SRMS_DEMO_SCOPE_ENABLED
                && !in_array($requestedHostelId, $scope['hostel_ids'], true)
            ) {
                srmsSessionJson([
                    'status' => 'error',
                    'success' => false,
                    'message' => 'You are not assigned to this hostel.',
                ], 403);
            }
            if (!SRMS_DEMO_SCOPE_ENABLED) {
                $conditions[] = srmsIdScopePredicate(
                    'h.hostel_id',
                    $scope['hostel_ids'],
                    'scope_hostel_',
                    $params
                );
            }
        }
    }
    if (SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityRooms && $visibleHostelIds === []) {
        srmsSessionJson([
            'status' => 'error',
            'success' => false,
            'message' => 'No approved demo hostel is assigned to this account.',
        ], 403);
    }
    if (SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityRooms) {
        $conditions[] = srmsIdScopePredicate(
            'h.hostel_id',
            $requestedHostelIds,
            'rooms_demo_hostel_',
            $params,
        );
    } elseif (SRMS_DEMO_SCOPE_ENABLED && $requestedHostelId !== null) {
        $conditions[] = srmsIdScopePredicate(
            'h.hostel_id',
            $requestedHostelIds,
            'rooms_vc_hostel_',
            $params,
        );
    }

    $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
    $sql = "SELECT
                r.room_id,
                r.floor_id,
                r.room_number,
                r.room_type,
                r.capacity,
                r.status,
                h.hostel_id,
                h.hostel_code,
                h.hostel_name,
                h.hostel_type,
                h.status AS hostel_status,
                b.block_id,
                b.block_name,
                b.status AS block_status,
                f.floor_number,
                f.floor_name,
                f.status AS floor_status,
                COUNT(DISTINCT CASE
                    WHEN ra.allocation_status = 'ACTIVE' THEN ra.allocation_id
                END) AS occupied_count
            FROM rooms r
            INNER JOIN floors f ON f.floor_id = r.floor_id
            INNER JOIN blocks b ON b.block_id = f.block_id
            INNER JOIN hostels h ON h.hostel_id = b.hostel_id
            LEFT JOIN room_allocations ra
              ON ra.room_id = r.room_id
             AND ra.floor_id = r.floor_id
             AND ra.block_id = b.block_id
             AND ra.hostel_id = h.hostel_id
             AND ra.allocation_status = 'ACTIVE'
             AND ra.allocation_start_date <= CURRENT_DATE
             AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
            {$where}
            GROUP BY
                r.room_id, r.floor_id, r.room_number, r.room_type, r.capacity, r.status,
                h.hostel_id, h.hostel_code, h.hostel_name, h.hostel_type, h.status,
                b.block_id, b.block_name, b.status, f.floor_number, f.floor_name, f.status
            ORDER BY h.hostel_id, b.block_name, f.floor_number, r.room_number";

    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $rooms = $statement->fetchAll(PDO::FETCH_ASSOC);

    $floorConditions = $conditions;
    $floorConditions[] = "b.status = 'ACTIVE'";
    $floorConditions[] = "f.status = 'ACTIVE'";
    $floorWhere = ' WHERE ' . implode(' AND ', $floorConditions);
    $floorStatement = $pdo->prepare(
        "SELECT b.block_id, b.block_name, b.status AS block_status,
                f.floor_id, f.floor_number, f.floor_name, f.status AS floor_status
         FROM floors f
         INNER JOIN blocks b ON b.block_id = f.block_id
         INNER JOIN hostels h ON h.hostel_id = b.hostel_id
         {$floorWhere}
         ORDER BY h.hostel_id, b.block_name, f.floor_number, f.floor_id"
    );
    $floorStatement->execute($params);
    $floorOptions = $floorStatement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($floorOptions as &$floorOption) {
        foreach (['block_id', 'floor_id', 'floor_number'] as $key) {
            $floorOption[$key] = (int) $floorOption[$key];
        }
    }
    unset($floorOption);

    $roomIds = array_values(array_unique(array_map(
        static fn (array $room): int => (int) $room['room_id'],
        $rooms,
    )));
    $occupantsByRoom = [];
    $occupiedBedNumbersByRoom = [];
    $unknownBedCountByRoom = [];
    if ($roomIds !== []) {
        $occupantParams = [];
        $occupantPredicate = srmsIdScopePredicate(
            'ra.room_id',
            $roomIds,
            'occupant_room_',
            $occupantParams,
        );
        $occupantStatement = $pdo->prepare(
            "SELECT ra.room_id, ra.student_id, ra.bed_number, s.registration_no, s.roll_no,
                    TRIM(CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name)) AS student_name,
                    ra.allocation_start_date, ra.created_at AS allocated_at,
                    COALESCE(
                        NULLIF(TRIM(CONCAT_WS(' ', allocator.first_name, allocator.middle_name, allocator.last_name)), ''),
                        allocator_user.username,
                        CONCAT('User #', ra.allocated_by)
                    ) AS allocated_by_name
             FROM room_allocations ra
             INNER JOIN students s ON s.student_id = ra.student_id
             LEFT JOIN users allocator_user ON allocator_user.user_id = ra.allocated_by
             LEFT JOIN staff_profiles allocator ON allocator.user_id = ra.allocated_by
             WHERE {$occupantPredicate}
               AND ra.allocation_status = 'ACTIVE'
               AND ra.allocation_start_date <= CURRENT_DATE
               AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
             ORDER BY ra.room_id, s.registration_no"
        );
        $occupantStatement->execute($occupantParams);
        foreach ($occupantStatement->fetchAll(PDO::FETCH_ASSOC) as $occupant) {
            $roomId = (int) $occupant['room_id'];
            $occupant['room_id'] = $roomId;
            $occupant['student_id'] = (int) $occupant['student_id'];
            if ($occupant['bed_number'] === null) {
                $unknownBedCountByRoom[$roomId] = ($unknownBedCountByRoom[$roomId] ?? 0) + 1;
            } else {
                $occupiedBedNumbersByRoom[$roomId][] = (int) $occupant['bed_number'];
            }
            unset($occupant['bed_number']);
            $occupantsByRoom[$roomId][] = $occupant;
        }
    }

    foreach ($rooms as &$room) {
        foreach (['room_id', 'floor_id', 'capacity', 'hostel_id', 'block_id', 'floor_number', 'occupied_count'] as $key) {
            $room[$key] = (int) $room[$key];
        }
        $room['available_capacity'] = $room['status'] === 'AVAILABLE'
            ? max(0, $room['capacity'] - $room['occupied_count'])
            : 0;
        $room['available_bed_numbers'] = $room['status'] === 'AVAILABLE'
            ? srmsAdmissionAvailableBedNumbers(
                $room['capacity'],
                $occupiedBedNumbersByRoom[$room['room_id']] ?? [],
                $unknownBedCountByRoom[$room['room_id']] ?? 0,
            )
            : [];
        $room['available_capacity'] = min($room['available_capacity'], count($room['available_bed_numbers']));
        $room['occupied'] = $room['occupied_count'];
        $room['occupants'] = $occupantsByRoom[$room['room_id']] ?? [];
        $room['available'] = $room['status'] === 'AVAILABLE'
            && $room['available_capacity'] > 0;
    }
    unset($room);

    srmsSessionJson([
        'status' => 'success',
        'message' => 'Room inventory retrieved successfully.',
        'data' => $rooms,
        'floor_options' => $floorOptions,
        'total' => count($rooms),
    ]);
} catch (Throwable $exception) {
    error_log('SRMS hostels/rooms.php error: ' . $exception->getMessage());
    srmsSessionJson([
        'status' => 'error',
        'message' => 'Unable to load room inventory from the database.',
    ], 503);
}
