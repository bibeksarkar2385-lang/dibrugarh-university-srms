<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respondJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit();
}

require_once __DIR__ . '/../../middleware/session.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    respondJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole([
    'SYSTEM_ADMIN', 'VICE_CHANCELLOR', 'REGISTRAR', 'CHIEF_WARDEN',
    'HOSTEL_WARDEN', 'ASSOCIATE_CHIEF_WARDEN', 'PREFECT', 'FLOOR_SECRETARY',
    'STUDENT', 'PARENT', 'FACULTY', 'HOD', 'LIBRARY_STAFF', 'SECURITY_GUARD',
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
    $showPhysicalHostelUnits = $currentUser !== null
        && ($currentUser['active_portal'] ?? null) === 'HOSTEL_WARDEN';
    $visibleHostelIds = SRMS_DEMO_SCOPE_ENABLED ? srmsDemoHostelIds() : [];

    // Optional filter params
    $typeFilter  = isset($_GET['type'])   && is_string($_GET['type'])   ? trim($_GET['type'])   : '';
    $statusFilter = isset($_GET['status']) && is_string($_GET['status'])
        ? trim($_GET['status'])
        : ($showAllUniversityHostels ? '' : 'ACTIVE');
    if ($showAllUniversityHostels && strtoupper($statusFilter) === 'ALL') {
        $statusFilter = '';
    }

    $conditions  = [];
    $params      = [];

    if ($typeFilter !== '') {
        $conditions[] = 'h.hostel_type = :hostel_type';
        $params[':hostel_type'] = strtoupper($typeFilter);
    }
    if ($statusFilter !== '') {
        $conditions[] = 'h.status = :hostel_status';
        $params[':hostel_status'] = strtoupper($statusFilter);
    }

    if (
        $currentUser !== null
        && array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $currentUser['roles']) !== []
    ) {
        $scope = srmsLoadAllocationScope($pdo, $currentUser);
        if ($scope['access'] === 'denied') {
            respondJson([
                'status' => 'error',
                'message' => $scope['message'],
            ], 403);
        }
        if ($scope['access'] === 'scoped') {
            if (SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityHostels) {
                $visibleHostelIds = srmsDemoVisibleHostelIds($scope['hostel_ids']);
            }
            $conditions[] = srmsIdScopePredicate(
                'h.hostel_id',
                $scope['hostel_ids'],
                'scope_hostel_',
                $params
            );
        }
    }
    if (
        $currentUser !== null
        && in_array('SECURITY_GUARD', $currentUser['roles'], true)
    ) {
        $guardStatement = $pdo->prepare(
            "SELECT DISTINCT assignment.hostel_id
             FROM guard_assignments assignment
             INNER JOIN security_guards guard ON guard.guard_id = assignment.guard_id
             INNER JOIN staff_profiles staff ON staff.staff_id = guard.staff_id
             WHERE staff.user_id = :user_id
               AND staff.status = 'ACTIVE'
               AND assignment.assignment_date = CURRENT_DATE
               AND assignment.status = 'SCHEDULED'"
        );
        $guardStatement->execute([':user_id' => $currentUser['user_id']]);
        $guardHostelIds = srmsCleanIds($guardStatement->fetchAll(PDO::FETCH_COLUMN));
        if ($guardHostelIds === []) {
            respondJson(['status' => 'error', 'message' => 'No active gate assignment is configured for this account.'], 403);
        }
        if (SRMS_DEMO_SCOPE_ENABLED) {
            $visibleHostelIds = srmsDemoVisibleHostelIds($guardHostelIds);
        }
        $conditions[] = srmsIdScopePredicate(
            'h.hostel_id',
            $guardHostelIds,
            'guard_hostel_',
            $params
        );
    }

    if (SRMS_DEMO_SCOPE_ENABLED) {
        if ($visibleHostelIds === []) {
            respondJson([
                'status' => 'error',
                'message' => 'No approved demo hostel is assigned to this account.',
            ], 403);
        }
        $conditions[] = srmsIdScopePredicate(
            'h.hostel_id',
            $visibleHostelIds,
            'demo_hostel_',
            $params,
        );
    }

    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';

    // Count active allocations per hostel for occupancy
    $sql = "SELECT
                h.hostel_id,
                h.hostel_code,
                h.hostel_name,
                h.hostel_type,
                h.total_capacity,
                COALESCE(h.address, '') AS address,
                h.status,
                CASE
                    WHEN COALESCE(current_warden.active_warden_count, 0) > 0
                    THEN current_warden.warden_names
                    WHEN NULLIF(TRIM(h.official_warden_name), '') IS NOT NULL
                    THEN h.official_warden_name
                    ELSE 'Not Assigned'
                END AS warden_name,
                CASE
                    WHEN current_warden.active_warden_count = 1 THEN 'ACTIVE'
                    WHEN COALESCE(current_warden.active_warden_count, 0) > 1 THEN 'PENDING_VERIFICATION'
                    WHEN NULLIF(TRIM(h.official_warden_name), '') IS NOT NULL THEN 'AWAITING_VERIFICATION'
                    ELSE 'NOT_ASSIGNED'
                END AS warden_appointment_status,
                CASE
                    WHEN current_warden.active_warden_count = 1 THEN 'VERIFIED'
                    WHEN COALESCE(current_warden.active_warden_count, 0) > 1 THEN 'PENDING_IDENTITY_VERIFICATION'
                    WHEN NULLIF(TRIM(h.official_warden_name), '') IS NOT NULL THEN 'PENDING_IDENTITY_VERIFICATION'
                    ELSE 'NOT_ASSIGNED'
                END AS warden_identity_status,
                CASE WHEN current_warden.active_warden_count = 1
                     THEN current_warden.warden_designation ELSE NULL
                END AS warden_designation,
                COALESCE(current_warden.active_warden_count, 0) AS active_warden_count,
                current_warden.active_warden_ids,
                (
                    SELECT COUNT(DISTINCT ra.allocation_id)
                    FROM room_allocations ra
                    INNER JOIN rooms r ON r.room_id = ra.room_id
                                       AND r.floor_id = ra.floor_id
                    INNER JOIN floors f ON f.floor_id = r.floor_id
                                       AND f.floor_id = ra.floor_id
                                       AND f.block_id = ra.block_id
                    INNER JOIN blocks b ON b.block_id = f.block_id
                                       AND b.block_id = ra.block_id
                                       AND b.hostel_id = ra.hostel_id
                    WHERE ra.hostel_id = h.hostel_id
                      AND ra.allocation_status = 'ACTIVE'
                      AND ra.allocation_start_date <= CURRENT_DATE
                      AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
                      AND b.hostel_id = h.hostel_id
                ) AS current_occupancy
            FROM hostels h
            LEFT JOIN (
                SELECT wa.hostel_id,
                       COUNT(DISTINCT wa.staff_id) AS active_warden_count,
                       GROUP_CONCAT(DISTINCT wa.staff_id ORDER BY wa.staff_id) AS active_warden_ids,
                       GROUP_CONCAT(
                           DISTINCT TRIM(CONCAT_WS(' ', sp.first_name, sp.middle_name, sp.last_name))
                           ORDER BY sp.last_name SEPARATOR ', '
                       ) AS warden_names,
                       MAX(sp.designation) AS warden_designation
                FROM warden_assignments wa
                INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
                INNER JOIN users u ON u.user_id = sp.user_id AND u.is_active = 1
                INNER JOIN user_roles ur ON ur.user_id = u.user_id
                INNER JOIN roles warden_role ON warden_role.role_id = ur.role_id
                                             AND warden_role.role_name = 'HOSTEL_WARDEN'
                WHERE wa.assignment_type = 'WARDEN'
                  AND wa.status = 'ACTIVE'
                  AND wa.start_date <= CURRENT_DATE
                  AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)
                  AND sp.status = 'ACTIVE'
                GROUP BY wa.hostel_id
            ) current_warden ON current_warden.hostel_id = h.hostel_id
            {$where}
            ORDER BY h.hostel_id";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $hostels = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (SRMS_DEMO_SCOPE_ENABLED && !$showAllUniversityHostels && !$showPhysicalHostelUnits) {
        $rowsByHostelId = [];
        foreach ($hostels as $hostel) {
            $hostelId = (int) $hostel['hostel_id'];
            $hostel['hostel_id'] = $hostelId;
            $hostel['total_capacity'] = $hostel['total_capacity'] === null
                ? null
                : (int) $hostel['total_capacity'];
            $hostel['current_occupancy'] = (int) $hostel['current_occupancy'];
            $rowsByHostelId[$hostelId] = $hostel;
        }

        $hostels = [];
        foreach (srmsDemoHostelChoices($visibleHostelIds) as $choice) {
            $memberRows = array_map(
                static fn (int $hostelId): ?array => $rowsByHostelId[$hostelId] ?? null,
                $choice['hostel_ids'],
            );
            if (in_array(null, $memberRows, true)) {
                continue;
            }

            $primary = $rowsByHostelId[$choice['hostel_id']] ?? $memberRows[0];
            $capacity = 0;
            $capacitySpecified = true;
            $occupancy = 0;
            $activeWardens = [];
            $activeWardenIds = [];
            $singleWardenDesignation = null;
            foreach ($memberRows as $memberRow) {
                if ($memberRow['total_capacity'] === null) {
                    $capacitySpecified = false;
                } else {
                    $capacity += (int) $memberRow['total_capacity'];
                }
                $occupancy += (int) $memberRow['current_occupancy'];
                if ((int) $memberRow['active_warden_count'] > 0) {
                    foreach (explode(',', (string) $memberRow['active_warden_ids']) as $wardenId) {
                        if (ctype_digit($wardenId) && (int) $wardenId > 0) {
                            $activeWardenIds[(int) $wardenId] = (int) $wardenId;
                        }
                    }
                    $activeWardens[] = (string) $memberRow['warden_name'];
                    if ((int) $memberRow['active_warden_count'] === 1) {
                        $singleWardenDesignation = $memberRow['warden_designation'];
                    }
                }
            }
            $activeWardenCount = count($activeWardenIds);
            $activeWardens = array_values(array_unique($activeWardens));
            $activeWardenStatus = $activeWardenCount > 1
                ? 'PENDING_VERIFICATION'
                : ($activeWardenCount === 1 ? 'ACTIVE' : null);

            $hostels[] = [
                'hostel_id' => $choice['hostel_id'],
                'hostel_ids' => $choice['hostel_ids'],
                'hostel_code' => $choice['hostel_code'],
                'hostel_name' => $choice['hostel_name'],
                'hostel_type' => $choice['hostel_type'],
                'total_capacity' => $capacitySpecified ? $capacity : null,
                'current_occupancy' => $occupancy,
                'address' => $primary['address'],
                'status' => $primary['status'],
                'warden_name' => $activeWardenCount > 0
                    ? implode(', ', $activeWardens)
                    : $primary['warden_name'],
                'warden_appointment_status' => $activeWardenStatus
                    ?? $primary['warden_appointment_status'],
                'warden_identity_status' => $activeWardenCount > 1
                    ? 'PENDING_IDENTITY_VERIFICATION'
                    : ($activeWardenCount === 1 ? 'VERIFIED' : $primary['warden_identity_status']),
                'warden_designation' => $activeWardenCount === 1
                    ? $singleWardenDesignation
                    : $primary['warden_designation'],
                'warden_department_name' => null,
                'active_warden_count' => $activeWardenCount,
                'constituent_hostels' => count($choice['hostel_ids']),
            ];
        }
    } elseif (SRMS_DEMO_SCOPE_ENABLED && $showAllUniversityHostels) {
        $rowsByHostelId = [];
        foreach ($hostels as $hostel) {
            $hostelId = (int) $hostel['hostel_id'];
            $hostel['hostel_id'] = $hostelId;
            $hostel['total_capacity'] = $hostel['total_capacity'] === null
                ? null
                : (int) $hostel['total_capacity'];
            $hostel['current_occupancy'] = (int) $hostel['current_occupancy'];
            $hostel['active_warden_count'] = (int) $hostel['active_warden_count'];
            unset($hostel['active_warden_ids']);
            $rowsByHostelId[$hostelId] = $hostel;
        }

        $groupedHostelIds = [];
        $hostelChoices = [];
        foreach (SRMS_DEMO_HOSTEL_GROUPS as $hostelCode => $group) {
            $memberRows = array_values(array_filter(
                array_map(
                    static fn (int $hostelId): ?array => $rowsByHostelId[$hostelId] ?? null,
                    $group['hostel_ids'],
                ),
                static fn (?array $row): bool => $row !== null,
            ));
            if ($memberRows === []) {
                continue;
            }

            $primary = $rowsByHostelId[$group['hostel_id']] ?? $memberRows[0];
            $capacity = 0;
            $capacitySpecified = true;
            $occupancy = 0;
            $activeWardens = [];
            $activeWardenIds = [];
            $singleWardenDesignation = null;
            foreach ($memberRows as $memberRow) {
                $groupedHostelIds[] = $memberRow['hostel_id'];
                if ($memberRow['total_capacity'] === null) {
                    $capacitySpecified = false;
                } else {
                    $capacity += (int) $memberRow['total_capacity'];
                }
                $occupancy += (int) $memberRow['current_occupancy'];
                if ($memberRow['active_warden_count'] > 0) {
                    foreach (explode(',', (string) $memberRow['active_warden_ids']) as $wardenId) {
                        if (ctype_digit($wardenId) && (int) $wardenId > 0) {
                            $activeWardenIds[(int) $wardenId] = (int) $wardenId;
                        }
                    }
                    $activeWardens[] = (string) $memberRow['warden_name'];
                    if ($memberRow['active_warden_count'] === 1) {
                        $singleWardenDesignation = $memberRow['warden_designation'];
                    }
                }
            }
            $activeWardenCount = count($activeWardenIds);

            $wardenName = $primary['warden_name'];
            $wardenStatus = $primary['warden_appointment_status'];
            $wardenIdentityStatus = $primary['warden_identity_status'];
            $wardenDesignation = $primary['warden_designation'];
            if ($activeWardenCount > 0) {
                $activeWardens = array_values(array_unique($activeWardens));
                $wardenName = implode(', ', $activeWardens);
                $wardenStatus = $activeWardenCount === 1 ? 'ACTIVE' : 'PENDING_VERIFICATION';
                $wardenIdentityStatus = $activeWardenCount === 1
                    ? 'VERIFIED'
                    : 'PENDING_IDENTITY_VERIFICATION';
                $wardenDesignation = $activeWardenCount === 1
                    ? $singleWardenDesignation
                    : null;
            }

            $hostelChoices[] = [
                'hostel_id' => (int) $group['hostel_id'],
                'hostel_ids' => $group['hostel_ids'],
                'hostel_code' => $hostelCode,
                'hostel_name' => $group['hostel_name'],
                'hostel_type' => $group['hostel_type'],
                'total_capacity' => $capacitySpecified ? $capacity : null,
                'current_occupancy' => $occupancy,
                'address' => $primary['address'],
                'status' => $primary['status'],
                'warden_name' => $wardenName,
                'warden_appointment_status' => $wardenStatus,
                'warden_identity_status' => $wardenIdentityStatus,
                'warden_designation' => $wardenDesignation,
                'warden_department_name' => null,
                'active_warden_count' => $activeWardenCount,
                'constituent_hostels' => count($memberRows),
            ];
        }

        foreach ($rowsByHostelId as $hostelId => $hostel) {
            if (in_array($hostelId, $groupedHostelIds, true)) {
                continue;
            }
            $hostel['hostel_ids'] = [$hostelId];
            $hostel['warden_department_name'] = null;
            $hostel['constituent_hostels'] = 1;
            unset($hostel['active_warden_ids']);
            $hostelChoices[] = $hostel;
        }
        usort(
            $hostelChoices,
            static fn (array $left, array $right): int => strcasecmp($left['hostel_name'], $right['hostel_name']),
        );
        $hostels = $hostelChoices;
    } else {
        foreach ($hostels as &$h) {
            $h['hostel_id'] = (int) $h['hostel_id'];
            $h['total_capacity'] = $h['total_capacity'] === null
                ? null
                : (int) $h['total_capacity'];
            $h['current_occupancy'] = (int) $h['current_occupancy'];
            $h['active_warden_count'] = (int) $h['active_warden_count'];
            unset($h['active_warden_ids']);
            $h['warden_department_name'] = null;
            $h['hostel_ids'] = [(int) $h['hostel_id']];
            $h['constituent_hostels'] = 1;
        }
        unset($h);
    }

    respondJson([
        'status'  => 'success',
        'message' => 'Hostel list retrieved successfully.',
        'data'    => $hostels,
        'total'   => count($hostels),
    ]);

} catch (Throwable $e) {
    error_log('SRMS hostels/index.php error: ' . $e->getMessage());
    respondJson([
        'status'  => 'error',
        'message' => 'Unable to load hostel data from the database.',
    ], 503);
}
