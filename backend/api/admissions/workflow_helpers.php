<?php

declare(strict_types=1);

require_once __DIR__ . '/common.php';
require_once __DIR__ . '/../../middleware/academic_dashboard_scope.php';
require_once __DIR__ . '/../../middleware/hostel_eligibility.php';

function srmsAdmissionHodDepartmentId(PDO $pdo, array $user): int
{
    if (($user['active_portal'] ?? null) !== 'HOD') {
        throw new RuntimeException('An active HOD portal session is required.');
    }

    $departmentIds = srmsAcademicDashboardDepartmentIds($pdo, (int) $user['user_id']);
    $activeDepartmentId = filter_var(
        $user['active_department_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]],
    );
    $scope = srmsResolveAcademicDashboardScope(
        $user['roles'] ?? [],
        $departmentIds,
        is_int($activeDepartmentId) ? $activeDepartmentId : null,
        'HOD',
    );
    if ($scope['access'] !== 'department' || !is_int($scope['department_id'])) {
        throw new RuntimeException($scope['message'] ?: 'No authorized department is selected.');
    }

    return $scope['department_id'];
}

/**
 * Build one HOD registration option for one physical allocation unit.
 * A parent-group quota may authorize a child physical unit, but the returned
 * quota identity remains the parent code so every child reserves the same row.
 *
 * @param array<string, mixed>      $hostel
 * @param array<string, mixed>|null $unitQuota
 * @param array<string, mixed>|null $parentQuota
 * @return array<string, mixed>
 */
function srmsAdmissionQuotaOptionForUnit(
    array $hostel,
    ?array $unitQuota,
    ?array $parentQuota,
    int $availableInventory,
): array {
    $hostelId = (int) ($hostel['hostel_id'] ?? 0);
    $hostelCode = strtoupper(trim((string) ($hostel['hostel_code'] ?? '')));
    $unitName = trim((string) ($hostel['hostel_name'] ?? ''));
    $hostelType = strtoupper(trim((string) ($hostel['hostel_type'] ?? '')));
    $unitIsActive = strtoupper((string) ($hostel['status'] ?? '')) === 'ACTIVE';
    if ($hostelId < 1 || $hostelCode === '' || $unitName === '') {
        throw new InvalidArgumentException('A physical hostel unit requires a valid ID, code, and name.');
    }

    $usesParentQuota = $unitQuota === null && $parentQuota !== null;
    $effectiveQuota = $unitQuota ?? $parentQuota;
    $quotaScope = $effectiveQuota === null ? 'NONE' : ($usesParentQuota ? 'PARENT' : 'UNIT');
    $quotaCode = $effectiveQuota === null
        ? null
        : strtoupper(trim((string) ($effectiveQuota['hostel_code'] ?? ($usesParentQuota ? '' : $hostelCode))));
    $status = !$unitIsActive
        ? 'HOSTEL_INACTIVE'
        : ($effectiveQuota === null
        ? 'QUOTA_MISSING'
        : strtoupper((string) ($effectiveQuota['status'] ?? '')));
    $quotaLimit = $effectiveQuota === null ? 0 : max(0, (int) ($effectiveQuota['quota_limit'] ?? 0));
    $reservedSeats = $effectiveQuota === null ? 0 : max(0, (int) ($effectiveQuota['reserved_seats'] ?? 0));
    $availableQuota = $unitIsActive && $status === 'APPROVED'
        ? max(0, $quotaLimit - $reservedSeats)
        : 0;

    $quotaMessage = null;
    if (!$unitIsActive) {
        $quotaMessage = 'This physical hostel unit is inactive.';
    } elseif ($effectiveQuota === null) {
        $quotaMessage = 'No department quota is configured for this physical hostel unit.';
    } elseif ($usesParentQuota) {
        $parentCode = $quotaCode ?? 'the parent hostel';
        if ($status !== 'APPROVED') {
            $quotaMessage = "The shared department quota at parent code {$parentCode} is not approved.";
        } elseif ($availableQuota < 1) {
            $quotaMessage = "The shared department quota at parent code {$parentCode} is exhausted.";
        } elseif ($availableInventory < 1) {
            $quotaMessage = "The shared department quota at parent code {$parentCode} has seats, but this physical unit has no configured vacant bed capacity.";
        } else {
            $quotaMessage = "Department quota is shared at parent code {$parentCode} across its physical units. Selecting this unit does not allocate a room or bed.";
        }
    } elseif ($status !== 'APPROVED') {
        $quotaMessage = 'This physical unit quota is not approved.';
    } elseif ($availableQuota < 1) {
        $quotaMessage = 'The approved physical unit quota is exhausted.';
    } elseif ($availableInventory < 1) {
        $quotaMessage = 'This physical hostel unit has no configured vacant bed capacity.';
    }

    return [
        'code' => $hostelCode,
        'name' => $unitName,
        'hostel_id' => $hostelId,
        'hostel_ids' => [$hostelId],
        'hostel_type' => $hostelType,
        'quota_code' => $quotaCode,
        'quota_scope' => $quotaScope,
        'parent_quota_code' => $usesParentQuota ? $quotaCode : null,
        'quota_limit' => $quotaLimit,
        'reserved_seats' => $reservedSeats,
        'available_quota' => $availableQuota,
        'available_beds' => max(0, $availableInventory),
        'status' => $status,
        'unit_quota_configured' => $unitQuota !== null,
        'is_selectable' => $unitIsActive
            && $effectiveQuota !== null
            && $status === 'APPROVED'
            && $availableQuota > 0
            && $availableInventory > 0,
        'quota_message' => $quotaMessage,
    ];
}

/** @return array<int, array<string, mixed>> */
function srmsAdmissionQuotaOptions(PDO $pdo, int $departmentId): array
{
    srmsDemoAssertHostelConfiguration($pdo);
    $hostelIds = srmsDemoHostelIds();
    if ($hostelIds === []) {
        return [];
    }

    $placeholders = implode(',', array_fill(0, count($hostelIds), '?'));
    $hostelStatement = $pdo->prepare(
        "SELECT hostel_id, hostel_code, hostel_name, hostel_type, status
         FROM hostels
         WHERE hostel_id IN ({$placeholders}) AND status = 'ACTIVE'
         ORDER BY hostel_code"
    );
    $hostelStatement->execute($hostelIds);

    $quotaStatement = $pdo->prepare(
        "SELECT hostel_code, quota_limit, reserved_seats, status
         FROM department_hostel_quotas
         WHERE department_id = :department_id"
    );
    $quotaStatement->execute([':department_id' => $departmentId]);
    $quotasByCode = [];
    foreach ($quotaStatement->fetchAll(PDO::FETCH_ASSOC) as $quota) {
        $quotasByCode[strtoupper((string) $quota['hostel_code'])] = $quota;
    }

    $options = [];
    $inventory = $pdo->prepare(
        "SELECT COALESCE(SUM(GREATEST(room.capacity - COALESCE(occupancy.occupied_beds, 0), 0)), 0)
         FROM hostels hostel
         INNER JOIN blocks block ON block.hostel_id = hostel.hostel_id AND block.status = 'ACTIVE'
         INNER JOIN floors floor ON floor.block_id = block.block_id AND floor.status = 'ACTIVE'
         INNER JOIN rooms room ON room.floor_id = floor.floor_id AND room.status = 'AVAILABLE'
         LEFT JOIN (
             SELECT room_id, COUNT(*) AS occupied_beds
             FROM room_allocations
             WHERE allocation_status = 'ACTIVE'
               AND allocation_start_date <= CURRENT_DATE
               AND (allocation_end_date IS NULL OR allocation_end_date >= CURRENT_DATE)
             GROUP BY room_id
         ) occupancy ON occupancy.room_id = room.room_id
         WHERE hostel.status = 'ACTIVE' AND hostel.hostel_id = :hostel_id"
    );

    foreach ($hostelStatement->fetchAll(PDO::FETCH_ASSOC) as $hostel) {
        $hostelId = (int) $hostel['hostel_id'];
        $hostelCode = strtoupper((string) $hostel['hostel_code']);
        $group = srmsDemoHostelGroupForId($hostelId);
        $unitQuota = $quotasByCode[$hostelCode] ?? null;
        $parentQuota = $group !== null && $group['hostel_code'] !== $hostelCode
            ? ($quotasByCode[$group['hostel_code']] ?? null)
            : null;
        $inventory->execute([':hostel_id' => $hostelId]);
        $options[] = srmsAdmissionQuotaOptionForUnit(
            $hostel,
            $unitQuota,
            $parentQuota,
            (int) $inventory->fetchColumn(),
        );
    }

    return $options;
}

/**
 * @param array<int, mixed> $occupiedBedNumbers
 * @return int[]
 */
function srmsAdmissionAvailableBedNumbers(
    int $capacity,
    array $occupiedBedNumbers,
    int $unknownBedCount = 0,
): array
{
    if ($capacity < 1 || $unknownBedCount < 0) {
        return [];
    }
    $occupied = [];
    foreach ($occupiedBedNumbers as $bedNumber) {
        $bedNumber = filter_var($bedNumber, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($bedNumber) || $bedNumber > $capacity) {
            $unknownBedCount++;
        } else {
            $occupied[$bedNumber] = true;
        }
    }
    for ($index = 0; $index < $unknownBedCount; $index++) {
        for ($bedNumber = 1; $bedNumber <= $capacity; $bedNumber++) {
            if (!isset($occupied[$bedNumber])) {
                $occupied[$bedNumber] = true;
                break;
            }
        }
    }
    $available = [];
    for ($bedNumber = 1; $bedNumber <= $capacity; $bedNumber++) {
        if (!isset($occupied[$bedNumber])) {
            $available[] = $bedNumber;
        }
    }

    return $available;
}

function srmsAdmissionNextBedNumber(int $capacity, array $occupiedBedNumbers, int $unknownBedCount = 0): ?int
{
    return srmsAdmissionAvailableBedNumbers($capacity, $occupiedBedNumbers, $unknownBedCount)[0] ?? null;
}

/**
 * Lock a room's current bed claims and return the available numbered slots.
 * Callers must lock the containing room row first to serialize allocations.
 *
 * @return list<int>
 */
function srmsAdmissionAvailableBedNumbersForRoom(
    PDO $pdo,
    int $roomId,
    int $capacity,
    string $allocationDate,
    ?int $excludeAllocationId = null,
): array {
    if ($roomId < 1 || $capacity < 1) {
        return [];
    }

    // Fail closed for missing, mismatched, or unavailable room rows. Allocation
    // callers lock this room before requesting its bed slots.
    $roomStatement = $pdo->prepare(
        "SELECT capacity, status
         FROM rooms
         WHERE room_id = :room_id
         LIMIT 1"
    );
    $roomStatement->execute([':room_id' => $roomId]);
    $room = $roomStatement->fetch(PDO::FETCH_ASSOC);
    if (
        !$room
        || (int) $room['capacity'] !== $capacity
        || $room['status'] !== 'AVAILABLE'
    ) {
        return [];
    }

    $excludeSql = $excludeAllocationId === null ? '' : ' AND allocation_id <> :exclude_id';
    $lockClause = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql' ? ' FOR UPDATE' : '';
    $statement = $pdo->prepare(
        "SELECT bed_number
         FROM room_allocations
         WHERE room_id = :room_id
           AND allocation_status = 'ACTIVE'
           AND allocation_start_date <= :start_date
           AND (allocation_end_date IS NULL OR allocation_end_date >= :end_date)
           {$excludeSql}
         ORDER BY bed_number, allocation_id
         {$lockClause}"
    );
    $params = [
        ':room_id' => $roomId,
        ':start_date' => $allocationDate,
        ':end_date' => $allocationDate,
    ];
    if ($excludeAllocationId !== null) {
        $params[':exclude_id'] = $excludeAllocationId;
    }
    $statement->execute($params);

    $occupied = [];
    $unknownBedCount = 0;
    foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $bedNumber) {
        $parsed = filter_var($bedNumber, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($parsed) || $parsed > $capacity) {
            $unknownBedCount++;
            continue;
        }
        $occupied[] = $parsed;
    }
    return srmsAdmissionAvailableBedNumbers($capacity, $occupied, $unknownBedCount);
}

function srmsAdmissionFirstAvailableBedNumber(
    PDO $pdo,
    int $roomId,
    int $capacity,
    string $allocationDate,
    ?int $excludeAllocationId = null,
): ?int {
    return srmsAdmissionAvailableBedNumbersForRoom(
        $pdo,
        $roomId,
        $capacity,
        $allocationDate,
        $excludeAllocationId,
    )[0] ?? null;
}

function srmsAdmissionChooseBedNumber(
    PDO $pdo,
    int $roomId,
    int $capacity,
    string $allocationDate,
    ?int $requestedBedNumber = null,
    ?int $excludeAllocationId = null,
): int {
    $available = srmsAdmissionAvailableBedNumbersForRoom(
        $pdo,
        $roomId,
        $capacity,
        $allocationDate,
        $excludeAllocationId,
    );
    if ($requestedBedNumber !== null) {
        if (!in_array($requestedBedNumber, $available, true)) {
            throw new InvalidArgumentException('The selected bed is no longer available in this room. Refresh the room list and choose another bed.');
        }
        return $requestedBedNumber;
    }
    if ($available === []) {
        throw new InvalidArgumentException('The selected room has no available bed slot.');
    }
    return $available[0];
}

/**
 * Allocates one existing bed slot while the caller's transaction is open.
 * Returns null when no eligible vacant bed exists. Room rows are locked in
 * stable ID order; the Warden allocation endpoint follows the same room lock.
 *
 * @return array<string, mixed>|null
 */
function srmsAdmissionAllocateAutomatically(
    PDO $pdo,
    int $studentId,
    int $applicationId,
    string $hostelCode,
    ?string $gender,
    int $allocatedBy,
    ?int $selectedHostelId = null,
): ?array {
    $selected = null;
    if ($selectedHostelId !== null) {
        $group = srmsDemoHostelGroupForId($selectedHostelId);
        $hostelStatement = $pdo->prepare(
            "SELECT hostel_code, status FROM hostels WHERE hostel_id = :hostel_id LIMIT 1"
        );
        $hostelStatement->execute([':hostel_id' => $selectedHostelId]);
        $physicalHostel = $hostelStatement->fetch(PDO::FETCH_ASSOC);
        if (
            $group === null
            || !$physicalHostel
            || $physicalHostel['status'] !== 'ACTIVE'
            || strtoupper((string) $physicalHostel['hostel_code']) !== strtoupper($hostelCode)
        ) {
            throw new InvalidArgumentException('The selected physical hostel unit is not active or supported.');
        }

        $selected = [
            'hostel_code' => strtoupper($hostelCode),
            'hostel_ids' => [$selectedHostelId],
        ];
    } else {
        foreach (srmsDemoHostelChoices(srmsDemoHostelIds()) as $choice) {
            if ($choice['hostel_code'] === $hostelCode) {
                $selected = $choice;
                break;
            }
        }
    }
    if ($selected === null) {
        throw new InvalidArgumentException('The selected hostel is not in the approved hostel list.');
    }

    $hostelIds = array_map('intval', $selected['hostel_ids']);
    $scopeParams = [];
    $scope = srmsIdScopePredicate('hostel.hostel_id', $hostelIds, 'auto_hostel_', $scopeParams);
    $hostelStatement = $pdo->prepare(
        "SELECT hostel.hostel_id, hostel.total_capacity, hostel.hostel_type
         FROM hostels hostel
         WHERE {$scope} AND hostel.status = 'ACTIVE'
         ORDER BY hostel.hostel_id
         FOR UPDATE"
    );
    $hostelStatement->execute($scopeParams);
    $hostels = [];
    foreach ($hostelStatement->fetchAll(PDO::FETCH_ASSOC) as $hostel) {
        $hostelId = (int) $hostel['hostel_id'];
        $hostels[$hostelId] = $hostel;
    }
    if ($hostels === []) {
        throw new InvalidArgumentException('The selected hostel is not active.');
    }

    $roomParams = [];
    $roomScope = srmsIdScopePredicate('hostel.hostel_id', array_keys($hostels), 'auto_room_hostel_', $roomParams);
    $roomStatement = $pdo->prepare(
        "SELECT room.room_id, room.floor_id, room.room_number, room.capacity,
                hostel.hostel_id, hostel.hostel_code, hostel.hostel_name, hostel.hostel_type,
                block.block_id, block.block_name, floor.floor_name, hostel.total_capacity
         FROM rooms room
         INNER JOIN floors floor ON floor.floor_id = room.floor_id AND floor.status = 'ACTIVE'
         INNER JOIN blocks block ON block.block_id = floor.block_id AND block.status = 'ACTIVE'
         INNER JOIN hostels hostel ON hostel.hostel_id = block.hostel_id AND hostel.status = 'ACTIVE'
         WHERE room.status = 'AVAILABLE' AND {$roomScope}
         ORDER BY hostel.hostel_id, room.room_id
         FOR UPDATE"
    );
    $roomStatement->execute($roomParams);
    $allocationDate = (string) $pdo->query('SELECT CURRENT_DATE')->fetchColumn();
    $hostelOccupancy = $pdo->prepare(
        "SELECT COUNT(*)
         FROM room_allocations
         WHERE hostel_id = :hostel_id
           AND allocation_status = 'ACTIVE'
           AND allocation_start_date <= :allocation_start_date
           AND (allocation_end_date IS NULL OR allocation_end_date >= :allocation_end_date)"
    );

    foreach ($roomStatement->fetchAll(PDO::FETCH_ASSOC) as $room) {
        try {
            srmsAssertStudentEligibleForHostel($gender, (string) $room['hostel_type']);
        } catch (InvalidArgumentException) {
            continue;
        }

        if ((int) $room['total_capacity'] > 0) {
            $hostelOccupancy->execute([
                ':hostel_id' => (int) $room['hostel_id'],
                ':allocation_start_date' => $allocationDate,
                ':allocation_end_date' => $allocationDate,
            ]);
            if ((int) $hostelOccupancy->fetchColumn() >= (int) $room['total_capacity']) {
                continue;
            }
        }

        $bedNumber = srmsAdmissionFirstAvailableBedNumber(
            $pdo,
            (int) $room['room_id'],
            (int) $room['capacity'],
            $allocationDate,
        );
        if ($bedNumber === null) {
            continue;
        }

        $insert = $pdo->prepare(
            "INSERT INTO room_allocations
                (student_id, hostel_id, block_id, floor_id, room_id, bed_number,
                 application_id, allocation_start_date, allocation_status,
                 allocation_reason, allocated_by)
             VALUES
                (:student_id, :hostel_id, :block_id, :floor_id, :room_id, :bed_number,
                 :application_id, :allocation_date, 'ACTIVE', 'AUTOMATIC_ADMISSION', :allocated_by)"
        );
        $insert->execute([
            ':student_id' => $studentId,
            ':hostel_id' => (int) $room['hostel_id'],
            ':block_id' => (int) $room['block_id'],
            ':floor_id' => (int) $room['floor_id'],
            ':room_id' => (int) $room['room_id'],
            ':bed_number' => $bedNumber,
            ':application_id' => $applicationId,
            ':allocation_date' => $allocationDate,
            ':allocated_by' => $allocatedBy,
        ]);
        $allocationId = (int) $pdo->lastInsertId();

        $applicationUpdate = $pdo->prepare(
            'UPDATE hostel_applications SET preferred_hostel_id = :hostel_id WHERE application_id = :application_id'
        );
        $applicationUpdate->execute([
            ':hostel_id' => (int) $room['hostel_id'],
            ':application_id' => $applicationId,
        ]);
        $admissionUpdate = $pdo->prepare(
            "UPDATE student_admissions
             SET allocation_status = 'ALLOCATED', allocation_exception_reason = NULL
             WHERE student_id = :student_id"
        );
        $admissionUpdate->execute([':student_id' => $studentId]);

        $audit = $pdo->prepare(
            "INSERT INTO audit_logs
                (user_id, action, module, table_name, record_id, old_values, new_values,
                 ip_address, user_agent)
             VALUES
                (:user_id, 'AUTO_ALLOCATE_ADMISSION', 'admissions', 'room_allocations',
                 :record_id, NULL, :new_values, :ip_address, :user_agent)"
        );
        $audit->execute([
            ':user_id' => $allocatedBy,
            ':record_id' => $allocationId,
            ':new_values' => json_encode([
                'student_id' => $studentId,
                'application_id' => $applicationId,
                'hostel_id' => (int) $room['hostel_id'],
                'hostel_code' => (string) $room['hostel_code'],
                'room_id' => (int) $room['room_id'],
                'room_number' => (string) $room['room_number'],
                'bed_number' => $bedNumber,
                'allocation_date' => $allocationDate,
                'actor_user_id' => $allocatedBy,
            ], JSON_THROW_ON_ERROR),
            ':ip_address' => filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null,
            ':user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 500) : null,
        ]);

        return [
            'allocation_id' => $allocationId,
            'hostel_id' => (int) $room['hostel_id'],
            'hostel_code' => (string) $room['hostel_code'],
            'hostel_name' => srmsCleanHostelDisplayName((string) $room['hostel_code'], (string) $room['hostel_name']),
            'block_name' => (string) $room['block_name'],
            'floor_name' => (string) $room['floor_name'],
            'room_id' => (int) $room['room_id'],
            'room_number' => (string) $room['room_number'],
            'bed_number' => $bedNumber,
            'allocation_date' => $allocationDate,
            'status' => 'ALLOCATED',
        ];
    }

    return null;
}
