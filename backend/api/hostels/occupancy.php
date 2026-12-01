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

try {
    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);
    $currentUser = getCurrentSrmsUser();
    $showAllUniversityHostels = $currentUser !== null
        && ($currentUser['active_portal'] ?? null) === 'VICE_CHANCELLOR';
    $visibleHostelIds = SRMS_DEMO_SCOPE_ENABLED ? srmsDemoHostelIds() : [];
    $conditions = $showAllUniversityHostels ? [] : ["h.status = 'ACTIVE'"];
    $params = [];
    $allocationConditions = [
        "ra.allocation_status = 'ACTIVE'",
        'ra.allocation_start_date <= CURRENT_DATE',
        '(ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)',
        $showAllUniversityHostels ? '1 = 1' : "h.status = 'ACTIVE'",
    ];
    $allocationParams = [];

    if (
        $currentUser !== null
        && array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $currentUser['roles']) !== []
    ) {
        $scope = srmsLoadAllocationScope($pdo, $currentUser);
        if ($scope['access'] === 'denied') {
            srmsSessionJson(['status' => 'error', 'message' => $scope['message']], 403);
        }
        if ($scope['access'] === 'scoped') {
            if (SRMS_DEMO_SCOPE_ENABLED) {
                $visibleHostelIds = srmsDemoVisibleHostelIds($scope['hostel_ids']);
            }
            $conditions[] = srmsIdScopePredicate(
                'h.hostel_id',
                $scope['hostel_ids'],
                'scope_hostel_',
                $params
            );
            $allocationConditions[] = srmsIdScopePredicate(
                'ra.hostel_id',
                $scope['hostel_ids'],
                'allocation_hostel_',
                $allocationParams
            );
        }
    }
    if (SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityHostels && $visibleHostelIds === []) {
        srmsSessionJson([
            'status' => 'error',
            'message' => 'No approved demo hostel is assigned to this account.',
        ], 403);
    }
    if (SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityHostels) {
        $conditions[] = srmsIdScopePredicate(
            'h.hostel_id',
            $visibleHostelIds,
            'demo_hostel_',
            $params,
        );
        $allocationConditions[] = srmsIdScopePredicate(
            'ra.hostel_id',
            $visibleHostelIds,
            'demo_allocation_hostel_',
            $allocationParams,
        );
    }

    $where = $conditions !== [] ? implode(' AND ', $conditions) : '1 = 1';
    $allocationWhere = implode(' AND ', $allocationConditions);

    $summaryStatement = $pdo->prepare(
        "SELECT
            COUNT(*) AS total_hostels,
            SUM(CASE WHEN total_capacity IS NOT NULL THEN total_capacity ELSE 0 END) AS specified_capacity,
            SUM(CASE WHEN total_capacity IS NULL THEN 1 ELSE 0 END) AS unspecified_capacity_count
         FROM hostels h
         WHERE {$where}"
    );
    $summaryStatement->execute($params);
    $summary = $summaryStatement->fetch(PDO::FETCH_ASSOC);

    $occupiedStatement = $pdo->prepare(
        "SELECT COUNT(DISTINCT ra.allocation_id)
         FROM room_allocations ra
         INNER JOIN rooms r ON r.room_id = ra.room_id
                             AND r.floor_id = ra.floor_id
         INNER JOIN floors f ON f.floor_id = r.floor_id
                             AND f.floor_id = ra.floor_id
                             AND f.block_id = ra.block_id
         INNER JOIN blocks b ON b.block_id = f.block_id
                             AND b.block_id = ra.block_id
                             AND b.hostel_id = ra.hostel_id
         INNER JOIN hostels h ON h.hostel_id = b.hostel_id
                             AND h.hostel_id = ra.hostel_id
         WHERE {$allocationWhere}"
    );
    $occupiedStatement->execute($allocationParams);
    $occupied = (int) $occupiedStatement->fetchColumn();

    $specifiedCapacity = (int) ($summary['specified_capacity'] ?? 0);
    $unspecifiedCapacityCount = (int) ($summary['unspecified_capacity_count'] ?? 0);
    if ($showAllUniversityHostels && $unspecifiedCapacityCount > 0) {
        $specifiedCapacity = null;
    }
    if (SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityHostels) {
        $capacityIds = $visibleHostelIds;
        $capacityPlaceholders = implode(',', array_fill(0, count($capacityIds), '?'));
        $capacityStatement = $pdo->prepare(
            "SELECT hostel_id, total_capacity
             FROM hostels
             WHERE hostel_id IN ({$capacityPlaceholders})
               AND status = 'ACTIVE'"
        );
        $capacityStatement->execute($capacityIds);
        $capacities = [];
        foreach ($capacityStatement->fetchAll(PDO::FETCH_ASSOC) as $capacityRow) {
            $capacities[(int) $capacityRow['hostel_id']] = $capacityRow['total_capacity'];
        }

        $specifiedCapacity = 0;
        $unspecifiedCapacityCount = 0;
        foreach (srmsDemoHostelChoices($visibleHostelIds) as $choice) {
            $groupCapacity = 0;
            $groupSpecified = true;
            foreach ($choice['hostel_ids'] as $hostelId) {
                if (!array_key_exists($hostelId, $capacities) || $capacities[$hostelId] === null) {
                    $groupSpecified = false;
                } else {
                    $groupCapacity += (int) $capacities[$hostelId];
                }
            }
            if ($groupSpecified) {
                $specifiedCapacity += $groupCapacity;
            } else {
                $unspecifiedCapacityCount++;
            }
        }
        if ($unspecifiedCapacityCount > 0) {
            $specifiedCapacity = null;
        }
    }
    $available = $specifiedCapacity === null
        ? null
        : max(0, $specifiedCapacity - $occupied);
    $occupancyRate = $specifiedCapacity !== null && $specifiedCapacity > 0
        ? round(($occupied / $specifiedCapacity) * 100, 2)
        : null;

    $totalHostels = (int) $summary['total_hostels'];
    if ($showAllUniversityHostels && SRMS_DEMO_SCOPE_ENABLED) {
        $hostelIds = array_map(
            'intval',
            $pdo->query('SELECT hostel_id FROM hostels')->fetchAll(PDO::FETCH_COLUMN),
        );
        foreach (SRMS_DEMO_HOSTEL_GROUPS as $group) {
            $groupHostelCount = count(array_intersect($group['hostel_ids'], $hostelIds));
            if ($groupHostelCount > 0) {
                $totalHostels -= $groupHostelCount - 1;
            }
        }
    }

    srmsSessionJson([
        'status' => 'success',
        'message' => 'Hostel occupancy summary retrieved successfully.',
        'data' => [
            'total_hostels' => SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityHostels
                ? count(srmsDemoHostelChoices($visibleHostelIds))
                : $totalHostels,
            'total_capacity' => $specifiedCapacity,
            'occupied_beds' => $occupied,
            'available_beds' => $available,
            'occupancy_rate' => $occupancyRate,
            'unspecified_capacity_count' => $unspecifiedCapacityCount,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS hostels/occupancy.php error: ' . $exception->getMessage());
    srmsSessionJson([
        'status' => 'error',
        'message' => 'Unable to load hostel occupancy from the database.',
    ], 503);
}
