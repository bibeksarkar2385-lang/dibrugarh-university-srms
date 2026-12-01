<?php

declare(strict_types=1);

require_once __DIR__ . '/workflow_helpers.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';
require_once __DIR__ . '/../../middleware/warden_hostel_scope.php';
require_once __DIR__ . '/../../middleware/hostel_eligibility.php';

srmsSendCorsHeaders();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    admissionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsRole('HOSTEL_WARDEN');
$user = getCurrentSrmsUser();
if ($user === null || !srmsCanMutateRoomAllocations($user) || !is_int($user['active_hostel_id'] ?? null)) {
    admissionJson(['status' => 'error', 'message' => 'An active Warden hostel session is required.'], 403);
}

try {
    $pdo = getDatabaseConnection();
    $hostelId = (int) $user['active_hostel_id'];
    $scope = srmsLoadAllocationScope($pdo, $user);
    if ($scope['access'] !== 'scoped' || !in_array($hostelId, $scope['hostel_ids'], true)) {
        admissionJson(['status' => 'error', 'message' => 'An active Warden assignment to the selected hostel is required.'], 403);
    }
    if (SRMS_DEMO_SCOPE_ENABLED && !srmsDemoHostelSelectionIdIsValid($hostelId)) {
        admissionJson(['status' => 'error', 'message' => 'The assigned hostel is outside the approved hostel scope.'], 403);
    }
    $hostelGroup = srmsDemoHostelGroupForId($hostelId);
    if ($hostelGroup === null) {
        admissionJson(['status' => 'error', 'message' => 'The assigned hostel has no admission quota mapping.'], 403);
    }
    $hostelStatement = $pdo->prepare(
        "SELECT hostel_id, hostel_code, hostel_name, status
         FROM hostels WHERE hostel_id = :hostel_id LIMIT 1"
    );
    $hostelStatement->execute([':hostel_id' => $hostelId]);
    $assignedHostel = $hostelStatement->fetch(PDO::FETCH_ASSOC);
    if (!$assignedHostel || $assignedHostel['status'] !== 'ACTIVE') {
        admissionJson(['status' => 'error', 'message' => 'The assigned hostel is not active.'], 403);
    }
    $physicalHostelCode = (string) $assignedHostel['hostel_code'];
    $physicalHostelName = srmsCleanHostelDisplayName(
        $physicalHostelCode,
        (string) $assignedHostel['hostel_name'],
    );

    if ($_SERVER['REQUEST_METHOD'] === 'GET') {
        $statement = $pdo->prepare(
            "SELECT admission.admission_id, admission.student_id, admission.admission_code,
                    admission.full_name, student.gender, admission.admission_year, admission.semester_number,
                    admission.student_email, admission.student_phone, admission.parent_name,
                    admission.parent_phone, admission.hostel_code, admission.admission_information,
                    admission.admission_status, admission.verification_status,
                    admission.verification_reason, admission.allocation_status,
                    admission.allocation_exception_reason, admission.created_at,
                    department.department_name, program.program_name,
                    application.application_id, application.status AS application_status,
                    parent.email AS parent_email, parent.relationship AS parent_relationship,
                    allocation.allocation_id, allocation.hostel_id AS allocated_hostel_id,
                    hostel.hostel_name AS allocated_hostel_name, block.block_name,
                    floor.floor_name, room.room_number, allocation.bed_number,
                    exception.exception_id, exception.status AS exception_status,
                    exception.reason AS exception_reason,
                    preferred_hostel.hostel_name AS preferred_hostel_name,
                    preferred_hostel.hostel_code AS preferred_hostel_code
             FROM student_admissions admission
             INNER JOIN students student ON student.student_id = admission.student_id
             INNER JOIN programs program ON program.program_code = admission.program_code
             INNER JOIN departments department ON department.department_id = admission.department_id
             INNER JOIN hostel_applications application ON application.student_id = admission.student_id
               AND (
                    application.preferred_hostel_id = :application_preferred_hostel_id
                    OR EXISTS (
                        SELECT 1 FROM room_allocations scoped_allocation
                        WHERE scoped_allocation.application_id = application.application_id
                          AND scoped_allocation.hostel_id = :application_allocated_hostel_id
                          AND scoped_allocation.allocation_status = 'ACTIVE'
                          AND scoped_allocation.allocation_start_date <= CURRENT_DATE
                          AND (scoped_allocation.allocation_end_date IS NULL
                               OR scoped_allocation.allocation_end_date >= CURRENT_DATE)
                    )
               )
             LEFT JOIN parent_student_relationships relationship ON relationship.student_id = admission.student_id
             LEFT JOIN parents parent ON parent.parent_id = relationship.parent_id
             LEFT JOIN room_allocations allocation ON allocation.application_id = application.application_id
                 AND allocation.hostel_id = :allocation_hostel_id
                 AND allocation.allocation_status = 'ACTIVE'
                 AND allocation.allocation_start_date <= CURRENT_DATE
                 AND (allocation.allocation_end_date IS NULL OR allocation.allocation_end_date >= CURRENT_DATE)
             LEFT JOIN hostels hostel ON hostel.hostel_id = allocation.hostel_id
             LEFT JOIN hostels preferred_hostel ON preferred_hostel.hostel_id = application.preferred_hostel_id
             LEFT JOIN blocks block ON block.block_id = allocation.block_id
             LEFT JOIN floors floor ON floor.floor_id = allocation.floor_id
             LEFT JOIN rooms room ON room.room_id = allocation.room_id
             LEFT JOIN admission_allocation_exceptions exception ON exception.admission_id = admission.admission_id
             WHERE admission.hostel_code IN (:hostel_code, :physical_hostel_code)
               AND admission.admission_status IN ('PROVISIONAL', 'CONFIRMED')
               AND (
                    allocation.hostel_id = :hostel_id
                    OR (
                        allocation.allocation_id IS NULL
                        AND application.preferred_hostel_id = :preferred_hostel_id
                        AND NOT EXISTS (
                            SELECT 1 FROM room_allocations other_allocation
                            WHERE other_allocation.application_id = application.application_id
                              AND other_allocation.allocation_status = 'ACTIVE'
                              AND other_allocation.allocation_start_date <= CURRENT_DATE
                              AND (other_allocation.allocation_end_date IS NULL
                                   OR other_allocation.allocation_end_date >= CURRENT_DATE)
                        )
                    )
                    OR (
                        exception.status = 'PENDING'
                        AND exception.hostel_code IN (:exception_hostel_code, :exception_physical_hostel_code)
                        AND exception.application_id = application.application_id
                        AND application.preferred_hostel_id = :exception_preferred_hostel_id
                        AND NOT EXISTS (
                            SELECT 1 FROM room_allocations exception_allocation
                            WHERE exception_allocation.application_id = application.application_id
                              AND exception_allocation.allocation_status = 'ACTIVE'
                              AND exception_allocation.allocation_start_date <= CURRENT_DATE
                              AND (exception_allocation.allocation_end_date IS NULL
                                   OR exception_allocation.allocation_end_date >= CURRENT_DATE)
                        )
                    )
               )
             ORDER BY CASE WHEN admission.verification_status = 'PENDING' THEN 0 ELSE 1 END,
                      admission.created_at DESC, admission.admission_id DESC"
        );
        $statement->execute([
            ':application_preferred_hostel_id' => $hostelId,
            ':application_allocated_hostel_id' => $hostelId,
            ':allocation_hostel_id' => $hostelId,
            ':hostel_code' => $hostelGroup['hostel_code'],
            ':physical_hostel_code' => $physicalHostelCode,
            ':hostel_id' => $hostelId,
            ':preferred_hostel_id' => $hostelId,
            ':exception_hostel_code' => $hostelGroup['hostel_code'],
            ':exception_physical_hostel_code' => $physicalHostelCode,
            ':exception_preferred_hostel_id' => $hostelId,
        ]);
        $admissions = $statement->fetchAll(PDO::FETCH_ASSOC);
        $documentQuery = $pdo->prepare(
            "SELECT document_id, document_type, original_name, mime_type, file_size,
                    review_status, review_reason, created_at
             FROM admission_documents
             WHERE admission_id = :admission_id
             ORDER BY document_id"
        );
        foreach ($admissions as &$admission) {
            foreach (['admission_id', 'student_id', 'application_id', 'allocation_id', 'allocated_hostel_id', 'bed_number', 'exception_id'] as $field) {
                $admission[$field] = $admission[$field] === null ? null : (int) $admission[$field];
            }
            $documentQuery->execute([':admission_id' => (int) $admission['admission_id']]);
            $admission['documents'] = $documentQuery->fetchAll(PDO::FETCH_ASSOC);
            foreach ($admission['documents'] as &$document) {
                $document['document_id'] = (int) $document['document_id'];
                $document['file_size'] = (int) $document['file_size'];
                $document['download_url'] = '/api/admissions/document.php?document_id=' . $document['document_id'];
            }
            unset($document);
        }
        unset($admission);

        $profileStatement = $pdo->prepare(
            "SELECT staff.staff_id, staff.employee_code, staff.first_name, staff.middle_name,
                    staff.last_name, staff.designation, department.department_name,
                    department.department_code
             FROM staff_profiles staff
             LEFT JOIN departments department ON department.department_id = staff.department_id
             WHERE staff.user_id = :user_id AND staff.status = 'ACTIVE'
             ORDER BY staff.staff_id LIMIT 1"
        );
        $profileStatement->execute([':user_id' => (int) $user['user_id']]);
        $wardenProfile = $profileStatement->fetch(PDO::FETCH_ASSOC) ?: null;
        if ($wardenProfile !== null) {
            $assignmentStatement = $pdo->prepare(
                "SELECT hostel.hostel_code
                 FROM warden_assignments assignment
                 INNER JOIN hostels hostel ON hostel.hostel_id = assignment.hostel_id
                 WHERE assignment.staff_id = :staff_id
                   AND assignment.assignment_type = 'WARDEN'
                   AND assignment.status = 'ACTIVE'
                   AND assignment.start_date <= CURRENT_DATE
                   AND (assignment.end_date IS NULL OR assignment.end_date >= CURRENT_DATE)
                 ORDER BY hostel.hostel_code"
            );
            $assignmentStatement->execute([':staff_id' => (int) $wardenProfile['staff_id']]);
            $wardenProfile['name'] = trim(implode(' ', array_filter([
                $wardenProfile['first_name'],
                $wardenProfile['middle_name'],
                $wardenProfile['last_name'],
            ], static fn ($part): bool => is_string($part) && trim($part) !== '')));
            $wardenProfile['department_name'] = $wardenProfile['department_name'] ?: 'Department not linked';
            if ($wardenProfile['employee_code'] === 'DEMO-STAFF-001') {
                $wardenProfile['department_name'] = 'Assamese Department';
            } elseif ($wardenProfile['employee_code'] === 'DEMO-STAFF-002') {
                $wardenProfile['department_name'] = 'Centre for Social Work and Studies';
            }
            $wardenProfile['assigned_hostel_codes'] = $assignmentStatement->fetchAll(PDO::FETCH_COLUMN);
            $wardenProfile['is_demo_record'] = str_starts_with((string) $wardenProfile['employee_code'], 'DEMO-');
            unset(
                $wardenProfile['staff_id'],
                $wardenProfile['employee_code'],
                $wardenProfile['first_name'],
                $wardenProfile['middle_name'],
                $wardenProfile['last_name'],
                $wardenProfile['department_code']
            );
        }

        $roomStatement = $pdo->prepare(
            "SELECT room.room_id, room.room_number, room.capacity,
                    block.block_name, floor.floor_name, floor.floor_number,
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
             ORDER BY block.block_name, floor.floor_number, room.room_number"
        );
        $roomStatement->execute([':hostel_id' => $hostelId]);
        $rooms = $roomStatement->fetchAll(PDO::FETCH_ASSOC);
        $roomBedClaims = [];
        $bedClaimStatement = $pdo->prepare(
            "SELECT room_id, bed_number
             FROM room_allocations
             WHERE hostel_id = :hostel_id
               AND allocation_status = 'ACTIVE'
               AND allocation_start_date <= CURRENT_DATE
               AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
             ORDER BY room_id, bed_number, allocation_id"
        );
        $bedClaimStatement->execute([':hostel_id' => $hostelId]);
        foreach ($bedClaimStatement->fetchAll(PDO::FETCH_ASSOC) as $claim) {
            $claimRoomId = (int) $claim['room_id'];
            if ($claim['bed_number'] === null) {
                $roomBedClaims[$claimRoomId]['unknown'] = ($roomBedClaims[$claimRoomId]['unknown'] ?? 0) + 1;
            } else {
                $roomBedClaims[$claimRoomId]['occupied'][] = (int) $claim['bed_number'];
            }
        }
        foreach ($rooms as &$room) {
            foreach (['room_id', 'capacity', 'available_beds'] as $key) {
                $room[$key] = (int) $room[$key];
            }
            $claims = $roomBedClaims[$room['room_id']] ?? [];
            $room['available_bed_numbers'] = srmsAdmissionAvailableBedNumbers(
                $room['capacity'],
                $claims['occupied'] ?? [],
                $claims['unknown'] ?? 0,
            );
            $room['available_beds'] = min($room['available_beds'], count($room['available_bed_numbers']));
        }
        unset($room);

        admissionJson([
            'status' => 'success',
            'data' => [
                'hostel' => [
                    'hostel_id' => $hostelId,
                    'hostel_code' => $physicalHostelCode,
                    'hostel_name' => $physicalHostelName,
                ],
                'admissions' => $admissions,
                'warden_profile' => $wardenProfile,
                'rooms' => $rooms,
            ],
        ]);
    }

    requireSrmsCsrfToken();
    $input = admissionInput();
    $action = strtoupper(trim((string) ($input['action'] ?? '')));
    $admissionId = filter_var($input['admission_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $wardenId = (int) $user['user_id'];
    if ($action === 'RESOLVE_ALLOCATION_EXCEPTION') {
        $exceptionId = filter_var($input['exception_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $requestedBedNumber = null;
        if (array_key_exists('bed_number', $input)) {
            $parsedBedNumber = filter_var($input['bed_number'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!is_int($parsedBedNumber)) {
                admissionJson(['status' => 'error', 'message' => 'Choose a valid numbered bed slot.'], 422);
            }
            $requestedBedNumber = $parsedBedNumber;
        }
        $reason = trim((string) ($input['reason'] ?? ''));
        if (!is_int($exceptionId) || !is_int($roomId) || $reason === '' || strlen($reason) > 255) {
            admissionJson(['status' => 'error', 'message' => 'Choose an exception and room, and enter a reason within 255 characters.'], 422);
        }

        $pdo->beginTransaction();
        $exceptionQuery = $pdo->prepare(
            "SELECT exception.exception_id, exception.admission_id, exception.application_id,
                    exception.student_id, exception.hostel_code, exception.status,
                    student.gender, student.student_status, admission.admission_code
             FROM admission_allocation_exceptions exception
             INNER JOIN student_admissions admission ON admission.admission_id = exception.admission_id
             INNER JOIN hostel_applications exception_application
               ON exception_application.application_id = exception.application_id
              AND exception_application.preferred_hostel_id = :exception_preferred_hostel_id
             INNER JOIN students student ON student.student_id = exception.student_id
             WHERE exception.exception_id = :exception_id
               AND exception.status = 'PENDING'
               AND exception.hostel_code IN (:hostel_code, :physical_hostel_code)
             FOR UPDATE"
        );
        $exceptionQuery->execute([
            ':exception_id' => $exceptionId,
            ':hostel_code' => $hostelGroup['hostel_code'],
            ':physical_hostel_code' => $physicalHostelCode,
            ':exception_preferred_hostel_id' => $hostelId,
        ]);
        $exception = $exceptionQuery->fetch(PDO::FETCH_ASSOC);
        if (!$exception) {
            throw new RuntimeException('The allocation exception is not available in your assigned hostel.');
        }
        if ($exception['student_status'] !== 'ACTIVE') {
            throw new RuntimeException('The student is not active and cannot receive a room allocation.');
        }
        $studentLock = $pdo->prepare('SELECT student_id FROM students WHERE student_id = :student_id FOR UPDATE');
        $studentLock->execute([':student_id' => (int) $exception['student_id']]);

        $hostelLock = $pdo->prepare(
            "SELECT hostel_id, hostel_code, hostel_name, hostel_type, total_capacity
             FROM hostels WHERE hostel_id = :hostel_id AND status = 'ACTIVE' FOR UPDATE"
        );
        $hostelLock->execute([':hostel_id' => $hostelId]);
        $hostel = $hostelLock->fetch(PDO::FETCH_ASSOC);
        if (!$hostel) {
            throw new RuntimeException('The assigned hostel is no longer available.');
        }
        $roomLock = $pdo->prepare(
            "SELECT room.room_id, room.floor_id, room.room_number, room.capacity, room.status AS room_status,
                    floor.floor_name, floor.status AS floor_status,
                    block.block_id, block.block_name, block.status AS block_status,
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
        srmsAssertStudentEligibleForHostel((string) $exception['gender'], (string) $room['hostel_type']);

        $currentDate = (string) $pdo->query('SELECT CURRENT_DATE')->fetchColumn();
        $studentConflict = $pdo->prepare(
            "SELECT allocation_id FROM room_allocations
             WHERE student_id = :student_id AND allocation_status = 'ACTIVE'
               AND allocation_start_date <= :start_date
               AND (allocation_end_date IS NULL OR allocation_end_date >= :end_date)
             LIMIT 1 FOR UPDATE"
        );
        $studentConflict->execute([
            ':student_id' => (int) $exception['student_id'],
            ':start_date' => $currentDate,
            ':end_date' => $currentDate,
        ]);
        if ($studentConflict->fetchColumn() !== false) {
            throw new RuntimeException('The student already has an active room allocation.');
        }

        $bedNumber = srmsAdmissionChooseBedNumber(
            $pdo,
            $roomId,
            (int) $room['capacity'],
            $currentDate,
            $requestedBedNumber,
        );
        if ((int) $room['total_capacity'] > 0) {
            $hostelOccupancy = $pdo->prepare(
                "SELECT COUNT(*) FROM room_allocations
                 WHERE hostel_id = :hostel_id AND allocation_status = 'ACTIVE'
                   AND allocation_start_date <= :start_date
                   AND (allocation_end_date IS NULL OR allocation_end_date >= :end_date)"
            );
            $hostelOccupancy->execute([
                ':hostel_id' => $hostelId,
                ':start_date' => $currentDate,
                ':end_date' => $currentDate,
            ]);
            if ((int) $hostelOccupancy->fetchColumn() >= (int) $room['total_capacity']) {
                throw new RuntimeException('The selected hostel has reached its configured capacity.');
            }
        }

        $insert = $pdo->prepare(
            "INSERT INTO room_allocations
                (student_id, hostel_id, block_id, floor_id, room_id, bed_number,
                 application_id, allocation_start_date, allocation_status,
                 allocation_reason, remarks, allocated_by)
             VALUES (:student_id, :hostel_id, :block_id, :floor_id, :room_id, :bed_number,
                     :application_id, :start_date, 'ACTIVE', 'WARDEN_EXCEPTION', :remarks, :allocated_by)"
        );
        $insert->execute([
            ':student_id' => (int) $exception['student_id'],
            ':hostel_id' => $hostelId,
            ':block_id' => (int) $room['block_id'],
            ':floor_id' => (int) $room['floor_id'],
            ':room_id' => $roomId,
            ':bed_number' => $bedNumber,
            ':application_id' => (int) $exception['application_id'],
            ':start_date' => $currentDate,
            ':remarks' => $reason,
            ':allocated_by' => $wardenId,
        ]);
        $allocationId = (int) $pdo->lastInsertId();
        $resolve = $pdo->prepare(
            "UPDATE admission_allocation_exceptions
             SET status = 'RESOLVED', allocation_id = :allocation_id,
                 resolved_by = :resolved_by, resolved_at = CURRENT_TIMESTAMP
             WHERE exception_id = :exception_id AND status = 'PENDING'"
        );
        $resolve->execute([':allocation_id' => $allocationId, ':resolved_by' => $wardenId, ':exception_id' => $exceptionId]);
        if ($resolve->rowCount() !== 1) {
            throw new RuntimeException('The allocation exception changed while it was being resolved.');
        }
        $pdo->prepare(
            "UPDATE student_admissions
             SET allocation_status = 'ALLOCATED', allocation_exception_reason = NULL
             WHERE admission_id = :admission_id"
        )->execute([':admission_id' => (int) $exception['admission_id']]);
        $pdo->prepare(
            'UPDATE hostel_applications SET preferred_hostel_id = :hostel_id WHERE application_id = :application_id'
        )->execute([':hostel_id' => $hostelId, ':application_id' => (int) $exception['application_id']]);
        $pdo->prepare(
            "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
             VALUES (:admission_id, 'ROOM_ALLOCATED', :details, :performed_by)"
        )->execute([
            ':admission_id' => (int) $exception['admission_id'],
            ':details' => json_encode([
                'application_id' => (int) $exception['application_id'],
                'allocation_id' => $allocationId,
                'hostel_id' => $hostelId,
                'room_id' => $roomId,
                'room_number' => (string) $room['room_number'],
                'bed_number' => $bedNumber,
                'warden_id' => $wardenId,
            ], JSON_THROW_ON_ERROR),
            ':performed_by' => $wardenId,
        ]);
        $audit = $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, new_values, ip_address, user_agent)
             VALUES (:user_id, 'RESOLVE_ALLOCATION_EXCEPTION', 'admissions', 'room_allocations',
                     :record_id, :new_values, :ip_address, :user_agent)"
        );
        $audit->execute([
            ':user_id' => $wardenId,
            ':record_id' => $allocationId,
            ':new_values' => json_encode([
                'exception_id' => $exceptionId,
                'admission_id' => (int) $exception['admission_id'],
                'student_id' => (int) $exception['student_id'],
                'hostel_id' => $hostelId,
                'room_id' => $roomId,
                'room_number' => (string) $room['room_number'],
                'bed_number' => $bedNumber,
                'reason' => $reason,
                'warden_id' => $wardenId,
            ], JSON_THROW_ON_ERROR),
            ':ip_address' => filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null,
            ':user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 500) : null,
        ]);
        $pdo->commit();
        admissionJson([
            'status' => 'success',
            'message' => 'The Warden resolved the automatic-allocation exception.',
            'data' => [
                'allocation_id' => $allocationId,
                'hostel_name' => srmsCleanHostelDisplayName((string) $hostel['hostel_code'], (string) $hostel['hostel_name']),
                'room_number' => (string) $room['room_number'],
                'bed_number' => $bedNumber,
            ],
        ]);
    }

    if (!is_int($admissionId)) {
        admissionJson(['status' => 'error', 'message' => 'Choose an admission record.'], 422);
    }
    $reason = trim((string) ($input['reason'] ?? ''));
    $documentId = filter_var($input['document_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $roomId = filter_var($input['room_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $requestedBedNumber = null;
    if (array_key_exists('bed_number', $input)) {
        $parsedBedNumber = filter_var($input['bed_number'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($parsedBedNumber)) {
            admissionJson(['status' => 'error', 'message' => 'Choose a valid numbered bed slot.'], 422);
        }
        $requestedBedNumber = $parsedBedNumber;
    }
    if ($action === 'RETURN_ADMISSION' && ($reason === '' || strlen($reason) > 1000)) {
        admissionJson(['status' => 'error', 'message' => 'Enter a return reason up to 1,000 characters.'], 422);
    }
    if ($action === 'REJECT_ADMISSION' && ($reason === '' || strlen($reason) > 1000)) {
        admissionJson(['status' => 'error', 'message' => 'Enter a rejection reason up to 1,000 characters.'], 422);
    }
    if ($action === 'ALLOCATE_ADMISSION' && (!is_int($roomId) || ($reason !== '' && strlen($reason) > 255))) {
        admissionJson(['status' => 'error', 'message' => 'Choose an available room and enter an optional allocation note up to 255 characters.'], 422);
    }
    if ($action === 'REVIEW_DOCUMENT'
        && (!is_int($documentId)
            || !in_array(strtoupper((string) ($input['review_status'] ?? '')), ['VERIFIED', 'RETURNED'], true)
            || (strtoupper((string) ($input['review_status'] ?? '')) === 'RETURNED' && ($reason === '' || strlen($reason) > 1000)))) {
        admissionJson(['status' => 'error', 'message' => 'Choose a document decision and enter a reason when returning it.'], 422);
    }
    if (!in_array($action, ['REVIEW_DOCUMENT', 'RETURN_ADMISSION', 'REJECT_ADMISSION', 'ACCEPT_ADMISSION', 'VERIFY_ADMISSION', 'ALLOCATE_ADMISSION'], true)) {
        admissionJson(['status' => 'error', 'message' => 'Unsupported Warden admission action.'], 422);
    }

    $pdo->beginTransaction();
    $admissionLock = $pdo->prepare(
        "SELECT admission.admission_id, admission.student_id, admission.department_id, admission.hostel_code,
                admission.admission_status, admission.verification_status,
                admission.allocation_status, application.application_id,
                application.status AS application_status
         FROM student_admissions admission
         INNER JOIN hostel_applications application ON application.student_id = admission.student_id
         WHERE admission.admission_id = :admission_id
           AND admission.hostel_code IN (:hostel_code, :physical_hostel_code)
           AND admission.admission_status IN ('PROVISIONAL', 'CONFIRMED')
           AND (
                (
                    application.preferred_hostel_id = :preferred_hostel_id
                    AND (
                        EXISTS (
                            SELECT 1 FROM room_allocations assigned_allocation
                            WHERE assigned_allocation.application_id = application.application_id
                              AND assigned_allocation.hostel_id = :preferred_allocation_hostel_id
                              AND assigned_allocation.allocation_status = 'ACTIVE'
                              AND assigned_allocation.allocation_start_date <= CURRENT_DATE
                              AND (assigned_allocation.allocation_end_date IS NULL
                                   OR assigned_allocation.allocation_end_date >= CURRENT_DATE)
                        )
                        OR NOT EXISTS (
                            SELECT 1 FROM room_allocations any_allocation
                            WHERE any_allocation.application_id = application.application_id
                              AND any_allocation.allocation_status = 'ACTIVE'
                              AND any_allocation.allocation_start_date <= CURRENT_DATE
                              AND (any_allocation.allocation_end_date IS NULL
                                   OR any_allocation.allocation_end_date >= CURRENT_DATE)
                        )
                    )
                )
                OR EXISTS (
                    SELECT 1 FROM room_allocations scoped_allocation
                    WHERE scoped_allocation.application_id = application.application_id
                      AND scoped_allocation.hostel_id = :allocated_hostel_id
                      AND scoped_allocation.allocation_status = 'ACTIVE'
                      AND scoped_allocation.allocation_start_date <= CURRENT_DATE
                      AND (scoped_allocation.allocation_end_date IS NULL
                           OR scoped_allocation.allocation_end_date >= CURRENT_DATE)
                )
                OR EXISTS (
                    SELECT 1 FROM admission_allocation_exceptions scoped_exception
                    WHERE scoped_exception.admission_id = admission.admission_id
                      AND scoped_exception.application_id = application.application_id
                      AND scoped_exception.hostel_code IN (:exception_code, :exception_physical_code)
                      AND scoped_exception.status = 'PENDING'
                      AND application.preferred_hostel_id = :exception_preferred_hostel_id
                )
           )
         FOR UPDATE"
    );
    $admissionLock->execute([
        ':admission_id' => $admissionId,
        ':hostel_code' => $hostelGroup['hostel_code'],
        ':physical_hostel_code' => $physicalHostelCode,
        ':preferred_hostel_id' => $hostelId,
        ':preferred_allocation_hostel_id' => $hostelId,
        ':allocated_hostel_id' => $hostelId,
        ':exception_code' => $hostelGroup['hostel_code'],
        ':exception_physical_code' => $physicalHostelCode,
        ':exception_preferred_hostel_id' => $hostelId,
    ]);
    $admission = $admissionLock->fetch(PDO::FETCH_ASSOC);
    if (!$admission) {
        throw new RuntimeException('The admission is not available in your assigned hostel.');
    }

    if ($action === 'REVIEW_DOCUMENT') {
        $reviewStatus = strtoupper((string) $input['review_status']);
        $document = $pdo->prepare(
            'SELECT document_id FROM admission_documents WHERE document_id = :document_id AND admission_id = :admission_id FOR UPDATE'
        );
        $document->execute([':document_id' => $documentId, ':admission_id' => $admissionId]);
        if ($document->fetchColumn() === false) {
            throw new RuntimeException('The document is not linked to this admission.');
        }
        $updateDocument = $pdo->prepare(
            'UPDATE admission_documents
             SET review_status = :review_status, review_reason = :reason,
                 reviewed_by = :reviewed_by, reviewed_at = CURRENT_TIMESTAMP
             WHERE document_id = :document_id'
        );
        $updateDocument->execute([
            ':review_status' => $reviewStatus,
            ':reason' => $reviewStatus === 'RETURNED' ? $reason : null,
            ':reviewed_by' => $wardenId,
            ':document_id' => $documentId,
        ]);
        if ($reviewStatus === 'RETURNED') {
            $pdo->prepare(
                "UPDATE student_admissions
                 SET verification_status = 'RETURNED', verification_reason = :reason,
                     verified_by = :verified_by, verified_at = CURRENT_TIMESTAMP
                 WHERE admission_id = :admission_id"
            )->execute([':reason' => $reason, ':verified_by' => $wardenId, ':admission_id' => $admissionId]);
            $pdo->prepare(
                "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
                 VALUES (:admission_id, 'ADMISSION_RETURNED', :details, :performed_by)"
            )->execute([
                ':admission_id' => $admissionId,
                ':details' => json_encode([
                    'document_id' => $documentId,
                    'reason' => $reason,
                    'warden_id' => $wardenId,
                ], JSON_THROW_ON_ERROR),
                ':performed_by' => $wardenId,
            ]);
        }
        $audit = $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, new_values)
             VALUES (:user_id, :action, 'admissions', 'admission_documents', :record_id, :new_values)"
        );
        $audit->execute([
            ':user_id' => $wardenId,
            ':action' => 'REVIEW_ADMISSION_DOCUMENT',
            ':record_id' => $documentId,
            ':new_values' => json_encode([
                'admission_id' => $admissionId,
                'review_status' => $reviewStatus,
                'reason' => $reviewStatus === 'RETURNED' ? $reason : null,
                'warden_id' => $wardenId,
            ], JSON_THROW_ON_ERROR),
        ]);
        $pdo->commit();
        admissionJson(['status' => 'success', 'message' => 'The document review was recorded.']);
    }

    if ($action === 'RETURN_ADMISSION') {
        $pdo->prepare(
            "UPDATE student_admissions
             SET verification_status = 'RETURNED', verification_reason = :reason,
                 verified_by = :verified_by, verified_at = CURRENT_TIMESTAMP
             WHERE admission_id = :admission_id"
        )->execute([':reason' => $reason, ':verified_by' => $wardenId, ':admission_id' => $admissionId]);
        $pdo->prepare(
            "UPDATE admission_documents
             SET review_status = 'RETURNED', review_reason = :reason,
                 reviewed_by = :reviewed_by, reviewed_at = CURRENT_TIMESTAMP
             WHERE admission_id = :admission_id AND review_status <> 'VERIFIED'"
        )->execute([':reason' => $reason, ':reviewed_by' => $wardenId, ':admission_id' => $admissionId]);
        $pdo->prepare(
            "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
             VALUES (:admission_id, 'ADMISSION_RETURNED', :details, :performed_by)"
        )->execute([
            ':admission_id' => $admissionId,
            ':details' => json_encode(['reason' => $reason, 'warden_id' => $wardenId], JSON_THROW_ON_ERROR),
            ':performed_by' => $wardenId,
        ]);
        $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, new_values)
             VALUES (:user_id, 'RETURN_ADMISSION', 'admissions', 'student_admissions', :record_id, :new_values)"
        )->execute([
            ':user_id' => $wardenId,
            ':record_id' => $admissionId,
            ':new_values' => json_encode(['reason' => $reason, 'warden_id' => $wardenId], JSON_THROW_ON_ERROR),
        ]);
        $pdo->commit();
        admissionJson(['status' => 'success', 'message' => 'The admission was returned with the Warden reason.']);
    }

    if ($action === 'REJECT_ADMISSION') {
        if ($admission['admission_status'] !== 'PROVISIONAL'
            || $admission['application_status'] !== 'PENDING'
            || $admission['verification_status'] === 'VERIFIED') {
            throw new RuntimeException('Only a pending provisional admission can be rejected.');
        }

        $applicationId = (int) $admission['application_id'];
        $allocationLock = $pdo->prepare(
            "SELECT allocation_id
             FROM room_allocations
             WHERE application_id = :application_id
               AND hostel_id = :hostel_id
               AND allocation_status = 'ACTIVE'
               AND allocation_start_date <= CURRENT_DATE
               AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
             FOR UPDATE"
        );
        $allocationLock->execute([':application_id' => $applicationId, ':hostel_id' => $hostelId]);
        $allocationIds = array_map('intval', $allocationLock->fetchAll(PDO::FETCH_COLUMN));
        if ($allocationIds !== []) {
            $placeholders = implode(',', array_fill(0, count($allocationIds), '?'));
            $cancelAllocations = $pdo->prepare(
                "UPDATE room_allocations
                 SET allocation_status = 'CANCELLED', allocation_end_date = CURRENT_DATE,
                     remarks = CONCAT_WS('\n', NULLIF(remarks, ''), ?)
                 WHERE allocation_id IN ({$placeholders}) AND allocation_status = 'ACTIVE'"
            );
            $cancelAllocations->execute(array_merge(['Rejected by assigned Warden: ' . $reason], $allocationIds));
            if ($cancelAllocations->rowCount() !== count($allocationIds)) {
                throw new RuntimeException('The provisional room allocation changed while the admission was being rejected.');
            }
        }

        $cancelException = $pdo->prepare(
            "UPDATE admission_allocation_exceptions
             SET status = 'CANCELLED', resolved_by = :resolved_by,
                 resolved_at = CURRENT_TIMESTAMP
             WHERE admission_id = :admission_id AND application_id = :application_id
               AND status = 'PENDING'"
        );
        $cancelException->execute([
            ':resolved_by' => $wardenId,
            ':admission_id' => $admissionId,
            ':application_id' => $applicationId,
        ]);

        $quotaLock = $pdo->prepare(
            "SELECT quota_id, reserved_seats
             FROM department_hostel_quotas
             WHERE department_id = :department_id AND hostel_code = :hostel_code
             FOR UPDATE"
        );
        $quotaLock->execute([
            ':department_id' => (int) $admission['department_id'],
            ':hostel_code' => (string) $admission['hostel_code'],
        ]);
        $quota = $quotaLock->fetch(PDO::FETCH_ASSOC);
        if (!$quota && (string) $admission['hostel_code'] !== $hostelGroup['hostel_code']) {
            $quotaLock->execute([
                ':department_id' => (int) $admission['department_id'],
                ':hostel_code' => $hostelGroup['hostel_code'],
            ]);
            $quota = $quotaLock->fetch(PDO::FETCH_ASSOC);
        }
        if (!$quota || (int) $quota['reserved_seats'] < 1) {
            throw new RuntimeException('The admission quota reservation is unavailable; rejection was not recorded.');
        }
        $quotaRelease = $pdo->prepare(
            'UPDATE department_hostel_quotas
             SET reserved_seats = reserved_seats - 1
             WHERE quota_id = :quota_id AND reserved_seats > 0'
        );
        $quotaRelease->execute([':quota_id' => (int) $quota['quota_id']]);
        if ($quotaRelease->rowCount() !== 1) {
            throw new RuntimeException('The admission quota reservation changed; rejection was not recorded.');
        }

        $applicationUpdate = $pdo->prepare(
            "UPDATE hostel_applications
             SET status = 'REJECTED', remarks = :reason
             WHERE application_id = :application_id AND status = 'PENDING'"
        );
        $applicationUpdate->execute([':reason' => $reason, ':application_id' => $applicationId]);
        if ($applicationUpdate->rowCount() !== 1) {
            throw new RuntimeException('The pending hostel application changed; rejection was not recorded.');
        }
        $admissionUpdate = $pdo->prepare(
            "UPDATE student_admissions
             SET admission_status = 'REJECTED', verification_status = 'REJECTED',
                 verification_reason = :reason, verified_by = :verified_by,
                 verified_at = CURRENT_TIMESTAMP, allocation_status = 'PENDING',
                 allocation_exception_reason = NULL, updated_by = :updated_by,
                 registration_updated_at = CURRENT_TIMESTAMP
             WHERE admission_id = :admission_id AND admission_status = 'PROVISIONAL'"
        );
        $admissionUpdate->execute([
            ':reason' => $reason,
            ':verified_by' => $wardenId,
            ':updated_by' => $wardenId,
            ':admission_id' => $admissionId,
        ]);
        if ($admissionUpdate->rowCount() !== 1) {
            throw new RuntimeException('The provisional admission changed while it was being rejected.');
        }
        $pdo->prepare(
            "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
             VALUES (:admission_id, 'ADMISSION_REJECTED', :details, :performed_by)"
        )->execute([
            ':admission_id' => $admissionId,
            ':details' => json_encode(['reason' => $reason, 'warden_id' => $wardenId], JSON_THROW_ON_ERROR),
            ':performed_by' => $wardenId,
        ]);
        $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, new_values)
             VALUES (:user_id, 'REJECT_ADMISSION', 'admissions', 'student_admissions', :record_id, :new_values)"
        )->execute([
            ':user_id' => $wardenId,
            ':record_id' => $admissionId,
            ':new_values' => json_encode([
                'application_id' => $applicationId,
                'department_id' => (int) $admission['department_id'],
                'hostel_code' => $hostelGroup['hostel_code'],
                'reason' => $reason,
                'warden_id' => $wardenId,
                'released_quota_reservation' => true,
                'cancelled_room_allocations' => $allocationIds,
            ], JSON_THROW_ON_ERROR),
        ]);
        $pdo->commit();
        admissionJson(['status' => 'success', 'message' => 'The admission was rejected, its quota reservation released, and any provisional room allocation cancelled.']);
    }

    if ($action === 'ALLOCATE_ADMISSION') {
        if ($admission['admission_status'] !== 'CONFIRMED'
            || $admission['verification_status'] !== 'VERIFIED'
            || $admission['application_status'] !== 'APPROVED'
            || $admission['allocation_status'] === 'ALLOCATED') {
            throw new RuntimeException('Accept the admission before assigning a room and bed.');
        }

        $studentLock = $pdo->prepare(
            'SELECT gender, student_status FROM students WHERE student_id = :student_id FOR UPDATE'
        );
        $studentLock->execute([':student_id' => (int) $admission['student_id']]);
        $student = $studentLock->fetch(PDO::FETCH_ASSOC);
        if (!$student || $student['student_status'] !== 'ACTIVE') {
            throw new RuntimeException('The student is not active and cannot receive a room allocation.');
        }
        $activeAllocation = $pdo->prepare(
            "SELECT allocation_id FROM room_allocations
             WHERE student_id = :student_id AND allocation_status = 'ACTIVE'
               AND allocation_start_date <= CURRENT_DATE
               AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
             LIMIT 1 FOR UPDATE"
        );
        $activeAllocation->execute([':student_id' => (int) $admission['student_id']]);
        if ($activeAllocation->fetchColumn() !== false) {
            throw new RuntimeException('The student already has an active room allocation.');
        }

        $roomLock = $pdo->prepare(
            "SELECT room.room_id, room.floor_id, room.room_number, room.capacity,
                    room.status AS room_status, floor.floor_name, floor.status AS floor_status,
                    block.block_id, block.block_name, block.status AS block_status,
                    hostel.hostel_type, hostel.total_capacity, hostel.hostel_code, hostel.hostel_name
             FROM rooms room
             INNER JOIN floors floor ON floor.floor_id = room.floor_id
             INNER JOIN blocks block ON block.block_id = floor.block_id
             INNER JOIN hostels hostel ON hostel.hostel_id = block.hostel_id
             WHERE room.room_id = :room_id AND hostel.hostel_id = :hostel_id
             FOR UPDATE"
        );
        $roomLock->execute([':room_id' => $roomId, ':hostel_id' => $hostelId]);
        $room = $roomLock->fetch(PDO::FETCH_ASSOC);
        if (!$room || $room['room_status'] !== 'AVAILABLE'
            || $room['floor_status'] !== 'ACTIVE' || $room['block_status'] !== 'ACTIVE') {
            throw new RuntimeException('Choose an available room within your assigned hostel.');
        }
        srmsAssertStudentEligibleForHostel((string) $student['gender'], (string) $room['hostel_type']);

        $today = (string) $pdo->query('SELECT CURRENT_DATE')->fetchColumn();
        $bedNumber = srmsAdmissionChooseBedNumber(
            $pdo,
            $roomId,
            (int) $room['capacity'],
            $today,
            $requestedBedNumber,
        );
        if ((int) $room['total_capacity'] > 0) {
            $occupancy = $pdo->prepare(
                "SELECT COUNT(*) FROM room_allocations
                 WHERE hostel_id = :hostel_id AND allocation_status = 'ACTIVE'
                   AND allocation_start_date <= :start_date
                   AND (allocation_end_date IS NULL OR allocation_end_date >= :end_date)"
            );
            $occupancy->execute([
                ':hostel_id' => $hostelId,
                ':start_date' => $today,
                ':end_date' => $today,
            ]);
            if ((int) $occupancy->fetchColumn() >= (int) $room['total_capacity']) {
                throw new RuntimeException('The selected hostel has reached its configured capacity.');
            }
        }

        $allocationInsert = $pdo->prepare(
            "INSERT INTO room_allocations
                (student_id, hostel_id, block_id, floor_id, room_id, bed_number,
                 application_id, allocation_start_date, allocation_status,
                 allocation_reason, remarks, allocated_by)
             VALUES (:student_id, :hostel_id, :block_id, :floor_id, :room_id, :bed_number,
                     :application_id, :start_date, 'ACTIVE', 'WARDEN_ADMISSION', :remarks, :allocated_by)"
        );
        $allocationInsert->execute([
            ':student_id' => (int) $admission['student_id'],
            ':hostel_id' => $hostelId,
            ':block_id' => (int) $room['block_id'],
            ':floor_id' => (int) $room['floor_id'],
            ':room_id' => $roomId,
            ':bed_number' => $bedNumber,
            ':application_id' => (int) $admission['application_id'],
            ':start_date' => $today,
            ':remarks' => $reason === '' ? null : $reason,
            ':allocated_by' => $wardenId,
        ]);
        $allocationId = (int) $pdo->lastInsertId();
        $admissionAllocationUpdate = $pdo->prepare(
            "UPDATE student_admissions
             SET allocation_status = 'ALLOCATED', allocation_exception_reason = NULL,
                 updated_by = :updated_by, registration_updated_at = CURRENT_TIMESTAMP
             WHERE admission_id = :admission_id AND admission_status = 'CONFIRMED'
               AND verification_status = 'VERIFIED' AND allocation_status = 'PENDING'"
        );
        $admissionAllocationUpdate->execute([':updated_by' => $wardenId, ':admission_id' => $admissionId]);
        if ($admissionAllocationUpdate->rowCount() !== 1) {
            throw new RuntimeException('Admission state changed before the room assignment could be committed.');
        }
        $pdo->prepare(
            "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
             VALUES (:admission_id, 'ROOM_ALLOCATED', :details, :performed_by)"
        )->execute([
            ':admission_id' => $admissionId,
            ':details' => json_encode([
                'application_id' => (int) $admission['application_id'],
                'allocation_id' => $allocationId,
                'hostel_id' => $hostelId,
                'room_id' => $roomId,
                'room_number' => (string) $room['room_number'],
                'bed_number' => $bedNumber,
                'warden_id' => $wardenId,
            ], JSON_THROW_ON_ERROR),
            ':performed_by' => $wardenId,
        ]);
        $pdo->prepare(
            "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, new_values)
             VALUES (:user_id, 'ALLOCATE_ADMISSION_ROOM', 'admissions', 'room_allocations', :record_id, :new_values)"
        )->execute([
            ':user_id' => $wardenId,
            ':record_id' => $allocationId,
            ':new_values' => json_encode([
                'admission_id' => $admissionId,
                'application_id' => (int) $admission['application_id'],
                'student_id' => (int) $admission['student_id'],
                'hostel_id' => $hostelId,
                'room_id' => $roomId,
                'bed_number' => $bedNumber,
            ], JSON_THROW_ON_ERROR),
        ]);
        $pdo->commit();
        admissionJson([
            'status' => 'success',
            'message' => 'The room and bed assignment was saved.',
            'data' => [
                'allocation_id' => $allocationId,
                'hostel_name' => srmsCleanHostelDisplayName((string) $room['hostel_code'], (string) $room['hostel_name']),
                'room_number' => (string) $room['room_number'],
                'bed_number' => $bedNumber,
            ],
        ]);
    }

    if (!in_array($action, ['ACCEPT_ADMISSION', 'VERIFY_ADMISSION'], true)) {
        throw new RuntimeException('Unsupported Warden admission action.');
    }
    if ($admission['admission_status'] !== 'PROVISIONAL'
        || $admission['application_status'] !== 'PENDING'
        || !in_array($admission['verification_status'], ['PENDING', 'RETURNED'], true)) {
        throw new RuntimeException('Only a pending provisional admission can be accepted.');
    }
    $documentCheck = $pdo->prepare(
        "SELECT COUNT(*) AS total_documents,
                SUM(CASE WHEN review_status = 'VERIFIED' THEN 1 ELSE 0 END) AS verified_documents
         FROM admission_documents WHERE admission_id = :admission_id"
    );
    $documentCheck->execute([':admission_id' => $admissionId]);
    $documentState = $documentCheck->fetch(PDO::FETCH_ASSOC);
    if ((int) $documentState['total_documents'] < 1
        || (int) $documentState['verified_documents'] !== (int) $documentState['total_documents']) {
        throw new RuntimeException('Verify every uploaded admission document before accepting the admission.');
    }

    $admissionAccept = $pdo->prepare(
        "UPDATE student_admissions
         SET admission_status = 'CONFIRMED', verification_status = 'VERIFIED',
             verification_reason = NULL, verified_by = :verified_by,
             verified_at = CURRENT_TIMESTAMP
         WHERE admission_id = :admission_id AND admission_status = 'PROVISIONAL'
           AND verification_status IN ('PENDING', 'RETURNED')"
    );
    $admissionAccept->execute([':verified_by' => $wardenId, ':admission_id' => $admissionId]);
    if ($admissionAccept->rowCount() !== 1) {
        throw new RuntimeException('Admission state changed before Warden acceptance could be committed.');
    }
    $applicationAccept = $pdo->prepare(
        "UPDATE hostel_applications
         SET status = 'APPROVED', remarks = 'Accepted by assigned Warden'
         WHERE application_id = :application_id AND status = 'PENDING'"
    );
    $applicationAccept->execute([':application_id' => (int) $admission['application_id']]);
    if ($applicationAccept->rowCount() !== 1) {
        throw new RuntimeException('The pending hostel application changed before Warden acceptance could be committed.');
    }
    $pdo->prepare(
        "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
         VALUES (:admission_id, 'ADMISSION_ACCEPTED', :details, :performed_by)"
    )->execute([
        ':admission_id' => $admissionId,
        ':details' => json_encode([
            'application_id' => (int) $admission['application_id'],
            'verification_status' => 'VERIFIED',
            'allocation_status' => (string) $admission['allocation_status'],
            'documents_verified' => (int) $documentState['total_documents'],
            'warden_id' => $wardenId,
        ], JSON_THROW_ON_ERROR),
        ':performed_by' => $wardenId,
    ]);
    $pdo->prepare(
        "INSERT INTO audit_logs (user_id, action, module, table_name, record_id, new_values)
         VALUES (:user_id, 'ACCEPT_ADMISSION', 'admissions', 'student_admissions', :record_id, :new_values)"
    )->execute([
        ':user_id' => $wardenId,
        ':record_id' => $admissionId,
        ':new_values' => json_encode([
            'student_id' => (int) $admission['student_id'],
            'application_id' => (int) $admission['application_id'],
            'hostel_id' => $hostelId,
            'allocation_status' => (string) $admission['allocation_status'],
            'documents_verified' => (int) $documentState['total_documents'],
            'warden_id' => $wardenId,
        ], JSON_THROW_ON_ERROR),
    ]);
    $pdo->commit();
    admissionJson(['status' => 'success', 'message' => 'Admission accepted. Room and bed allocation remains a separate Warden action.']);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $message = $exception->getMessage();
    $status = $message === '' ? 503 : 422;
    if (str_contains($message, 'assigned hostel')) {
        $status = 403;
    }
    error_log('SRMS Warden admission workflow failed: ' . $message);
    admissionJson(['status' => 'error', 'message' => $message ?: 'Unable to process the Warden admission action.'], $status);
}
