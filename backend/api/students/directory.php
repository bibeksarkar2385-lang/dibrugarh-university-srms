<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/student_directory_scope.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['VICE_CHANCELLOR', 'REGISTRAR', 'HOD', 'HOSTEL_WARDEN', 'PARENT']);
$currentUser = getCurrentSrmsUser();
if ($currentUser === null) {
    srmsSessionJson(['success' => false, 'message' => 'Authentication is required.'], 401);
}

try {
    $filters = srmsNormalizeStudentDirectoryFilters($_GET);
    $directoryMode = srmsNormalizeStudentDirectoryMode($_GET);
    $includeAllStudents = $directoryMode === 'all';
    $scope = srmsResolveStudentDirectoryScope($currentUser, $filters);
    if ($scope['access'] === 'denied') {
        srmsSessionJson([
            'success' => false,
            'code' => $scope['code'],
            'message' => $scope['code'] === 'FILTER_OUTSIDE_SCOPE'
                ? 'The requested directory filter is outside your authorized scope.'
                : 'No authorized student directory scope is available for this account.',
        ], 403);
    }

    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);
    $visibleHostelIds = SRMS_DEMO_SCOPE_ENABLED
        ? srmsDemoHostelIds()
        : [];
    if ($scope['role'] === 'HOSTEL_WARDEN') {
        $visibleHostelIds = SRMS_DEMO_SCOPE_ENABLED
            ? srmsDemoVisibleHostelIds([$scope['hostel_id']])
            : [$scope['hostel_id']];
    }
    if (SRMS_DEMO_SCOPE_ENABLED && $visibleHostelIds === []) {
        srmsSessionJson([
            'success' => false,
            'code' => 'NO_DIRECTORY_SCOPE',
            'message' => 'No approved demo hostel is assigned to this account.',
        ], 403);
    }
    $parentStudentIds = [];
    if ($scope['role'] === 'PARENT') {
        $parentAllocationScope = srmsLoadAllocationScope($pdo, $currentUser);
        if ($parentAllocationScope['access'] === 'scoped') {
            $parentStudentIds = $parentAllocationScope['student_ids'];
        }
    }

    $selectedHostelIds = $visibleHostelIds;
    if (SRMS_DEMO_SCOPE_ENABLED && $filters['hostel_id'] !== null) {
        $selectedHostelIds = srmsDemoResolveHostelSelection(
            $filters['hostel_id'],
            $visibleHostelIds,
            !in_array($scope['role'], ['HOSTEL_WARDEN', 'HOD'], true),
        ) ?? [];
        if ($selectedHostelIds === []) {
            srmsSessionJson([
                'success' => false,
                'code' => 'FILTER_OUTSIDE_SCOPE',
                'message' => 'The requested directory filter is outside your authorized scope.',
            ], 403);
        }
    }
    $departments = $pdo->query(
        "SELECT department_id, department_name
         FROM departments
         WHERE status = 'ACTIVE'
         ORDER BY department_name, department_id"
    )->fetchAll(PDO::FETCH_ASSOC);
    if ($scope['department_id'] !== null) {
        $departments = array_values(array_filter(
            $departments,
            static fn (array $department): bool =>
                (int) $department['department_id'] === $scope['department_id'],
        ));
    }
    foreach ($departments as &$department) {
        $department['department_id'] = (int) $department['department_id'];
    }
    unset($department);

    $programmeDepartmentId = $filters['department_id'] ?? $scope['department_id'];
    $programmeStatement = $pdo->prepare(
        "SELECT program_id, department_id, program_code, program_name
         FROM programs
         WHERE status = 'ACTIVE'
           AND (:department_id IS NULL OR department_id = :department_id_filter)
         ORDER BY program_name, program_id"
    );
    $programmeStatement->bindValue(
        ':department_id',
        $programmeDepartmentId,
        $programmeDepartmentId === null ? PDO::PARAM_NULL : PDO::PARAM_INT,
    );
    $programmeStatement->bindValue(
        ':department_id_filter',
        $programmeDepartmentId,
        $programmeDepartmentId === null ? PDO::PARAM_NULL : PDO::PARAM_INT,
    );
    $programmeStatement->execute();
    $programmes = $programmeStatement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($programmes as &$programme) {
        $programme['program_id'] = (int) $programme['program_id'];
        $programme['department_id'] = (int) $programme['department_id'];
    }
    unset($programme);

    if (SRMS_DEMO_SCOPE_ENABLED && $scope['role'] === 'HOD') {
        $hostelParams = [];
        $hostelScope = srmsIdScopePredicate(
            'hostel_id',
            $visibleHostelIds,
            'directory_hod_hostel_',
            $hostelParams,
        );
        $hostelStatement = $pdo->prepare(
            "SELECT hostel_id, hostel_code, hostel_name, hostel_type
             FROM hostels
             WHERE status = 'ACTIVE' AND {$hostelScope}
             ORDER BY hostel_name, hostel_id"
        );
        $hostelStatement->execute($hostelParams);
        $hostels = [];
        foreach ($hostelStatement->fetchAll(PDO::FETCH_ASSOC) as $hostel) {
            $hostels[] = [
                'hostel_id' => (int) $hostel['hostel_id'],
                'hostel_code' => (string) $hostel['hostel_code'],
                'hostel_name' => srmsCleanHostelDisplayName(
                    (string) $hostel['hostel_code'],
                    (string) $hostel['hostel_name'],
                ),
                'hostel_type' => (string) $hostel['hostel_type'],
            ];
        }
    } elseif (SRMS_DEMO_SCOPE_ENABLED) {
        $hostels = array_map(
            static fn (array $choice): array => [
                'hostel_id' => $choice['hostel_id'],
                'hostel_code' => $choice['hostel_code'] ?? '',
                'hostel_name' => $choice['hostel_name'],
                'hostel_type' => $choice['hostel_type'],
            ],
            srmsDemoHostelChoices($visibleHostelIds),
        );
    } else {
        $hostelStatement = $pdo->prepare(
            "SELECT hostel_id, hostel_code, hostel_name, hostel_type
             FROM hostels
             WHERE status = 'ACTIVE'
               AND (:scope_hostel_id IS NULL OR hostel_id = :scope_hostel_id_filter)
             ORDER BY hostel_name, hostel_id"
        );
        $hostelStatement->bindValue(
            ':scope_hostel_id',
            $scope['hostel_id'],
            $scope['hostel_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT,
        );
        $hostelStatement->bindValue(
            ':scope_hostel_id_filter',
            $scope['hostel_id'],
            $scope['hostel_id'] === null ? PDO::PARAM_NULL : PDO::PARAM_INT,
        );
        $hostelStatement->execute();
        $hostels = [];
        foreach ($hostelStatement->fetchAll(PDO::FETCH_ASSOC) as $hostel) {
            $hostels[] = [
                'hostel_id' => (int) $hostel['hostel_id'],
                'hostel_code' => (string) $hostel['hostel_code'],
                'hostel_name' => srmsCleanHostelDisplayName(
                    (string) $hostel['hostel_code'],
                    (string) $hostel['hostel_name'],
                ),
                'hostel_type' => (string) $hostel['hostel_type'],
            ];
        }
    }

    $optionHostelIds = SRMS_DEMO_SCOPE_ENABLED ? $selectedHostelIds : [];
    $hostelScopeParams = [];
    if (SRMS_DEMO_SCOPE_ENABLED) {
        $hostelScopeSql = ' AND ' . srmsIdScopePredicate(
            'h.hostel_id',
            $optionHostelIds,
            'option_hostel_',
            $hostelScopeParams,
        );
    } else {
        $hostelScopeSql = $scope['hostel_id'] === null ? '' : ' AND h.hostel_id = :scope_hostel_id';
        if ($scope['hostel_id'] !== null) {
            $hostelScopeParams[':scope_hostel_id'] = $scope['hostel_id'];
        }
    }

    $blockStatement = $pdo->prepare(
        "SELECT b.block_id, b.block_name, h.hostel_code, h.hostel_name
         FROM blocks b
         INNER JOIN hostels h ON h.hostel_id = b.hostel_id
         WHERE b.status = 'ACTIVE'
           AND h.status = 'ACTIVE'{$hostelScopeSql}
         ORDER BY h.hostel_name, b.block_name, b.block_id"
    );
    $blockStatement->execute($hostelScopeParams);
    $blocks = [];
    foreach ($blockStatement->fetchAll(PDO::FETCH_ASSOC) as $block) {
        $blocks[] = [
            'block_id' => (int) $block['block_id'],
            'label' => srmsCleanHostelDisplayName(
                (string) $block['hostel_code'],
                (string) $block['hostel_name'],
            ) . ' — ' . (string) $block['block_name'],
        ];
    }

    $floorStatement = $pdo->prepare(
        "SELECT f.floor_id, f.floor_name, b.block_name, h.hostel_code, h.hostel_name
         FROM floors f
         INNER JOIN blocks b ON b.block_id = f.block_id
         INNER JOIN hostels h ON h.hostel_id = b.hostel_id
         WHERE f.status = 'ACTIVE'
           AND b.status = 'ACTIVE'
           AND h.status = 'ACTIVE'{$hostelScopeSql}
         ORDER BY h.hostel_name, b.block_name, f.floor_number, f.floor_id"
    );
    $floorStatement->execute($hostelScopeParams);
    $floors = [];
    foreach ($floorStatement->fetchAll(PDO::FETCH_ASSOC) as $floor) {
        $floors[] = [
            'floor_id' => (int) $floor['floor_id'],
            'label' => srmsCleanHostelDisplayName(
                (string) $floor['hostel_code'],
                (string) $floor['hostel_name'],
            ) . ' — ' . (string) $floor['block_name'] . ' — ' . (string) $floor['floor_name'],
        ];
    }

    $roomStatement = $pdo->prepare(
        "SELECT r.room_id, r.room_number, b.block_name, f.floor_name,
                h.hostel_code, h.hostel_name
         FROM rooms r
         INNER JOIN floors f ON f.floor_id = r.floor_id
         INNER JOIN blocks b ON b.block_id = f.block_id
         INNER JOIN hostels h ON h.hostel_id = b.hostel_id
         WHERE h.status = 'ACTIVE'{$hostelScopeSql}
         ORDER BY h.hostel_name, b.block_name, f.floor_number, r.room_number, r.room_id"
    );
    $roomStatement->execute($hostelScopeParams);
    $rooms = [];
    foreach ($roomStatement->fetchAll(PDO::FETCH_ASSOC) as $room) {
        $rooms[] = [
            'room_id' => (int) $room['room_id'],
            'label' => srmsCleanHostelDisplayName(
                (string) $room['hostel_code'],
                (string) $room['hostel_name'],
            ) . ' — ' . (string) $room['block_name'] . ' — '
                . (string) $room['floor_name'] . ' — Room ' . (string) $room['room_number'],
        ];
    }

    $assertOptionExists = static function (?int $id, array $options, string $key, string $label): void {
        if (
            $id !== null
            && !in_array($id, array_map(
                static fn (array $option): int => (int) $option[$key],
                $options,
            ), true)
        ) {
            srmsSessionJson([
                'success' => false,
                'message' => "The selected {$label} is unavailable in your authorized directory.",
            ], 404);
        }
    };
    $assertOptionExists($filters['department_id'], $departments, 'department_id', 'department');
    $assertOptionExists($filters['program_id'], $programmes, 'program_id', 'programme');
    if (!SRMS_DEMO_SCOPE_ENABLED) {
        $assertOptionExists($filters['hostel_id'], $hostels, 'hostel_id', 'hostel');
    }
    $assertOptionExists($filters['block_id'], $blocks, 'block_id', 'block');
    $assertOptionExists($filters['floor_id'], $floors, 'floor_id', 'floor');
    $assertOptionExists($filters['room_id'], $rooms, 'room_id', 'room');

    $allocationHostelIds = SRMS_DEMO_SCOPE_ENABLED || $scope['role'] === 'HOSTEL_WARDEN'
        ? $visibleHostelIds
        : null;
    $joinParams = [];
    $hostelPredicate = static function (
        string $column,
        string $prefix,
        array &$params,
    ) use ($allocationHostelIds): string {
        return $allocationHostelIds === null
            ? ''
            : srmsIdScopePredicate($column, $allocationHostelIds, $prefix, $params);
    };

    $currentLatestParams = [];
    $currentLatestScope = $hostelPredicate(
        'current_latest.hostel_id',
        'directory_current_latest_',
        $currentLatestParams,
    );
    $currentRowParams = [];
    $currentRowScope = $hostelPredicate(
        'current_row.hostel_id',
        'directory_current_row_',
        $currentRowParams,
    );
    $joinParams = array_merge($joinParams, $currentLatestParams, $currentRowParams);
    $currentLatestWhere = $currentLatestScope === '' ? '' : " WHERE {$currentLatestScope}";
    $currentRowWhere = $currentRowScope === '' ? '' : " WHERE {$currentRowScope}";

    $latestAllocationParams = [];
    $latestAllocationScope = $hostelPredicate(
        'allocation_latest.hostel_id',
        'directory_allocation_latest_',
        $latestAllocationParams,
    );
    $allocationRowParams = [];
    $allocationRowScope = $hostelPredicate(
        'allocation_row.hostel_id',
        'directory_allocation_row_',
        $allocationRowParams,
    );
    $joinParams = array_merge($joinParams, $latestAllocationParams, $allocationRowParams);
    $latestAllocationWhere = $latestAllocationScope === '' ? '' : " WHERE {$latestAllocationScope}";
    $allocationRowWhere = $allocationRowScope === '' ? '' : " WHERE {$allocationRowScope}";

    $latestApplicationParams = [];
    $latestApplicationScope = $hostelPredicate(
        'application_latest.preferred_hostel_id',
        'directory_application_latest_',
        $latestApplicationParams,
    );
    $applicationRowParams = [];
    $applicationRowScope = $hostelPredicate(
        'application_row.preferred_hostel_id',
        'directory_application_row_',
        $applicationRowParams,
    );
    $joinParams = array_merge($joinParams, $latestApplicationParams, $applicationRowParams);
    $latestApplicationWhere = $latestApplicationScope === '' ? '' : " WHERE {$latestApplicationScope}";
    $applicationRowWhere = $applicationRowScope === '' ? '' : " WHERE {$applicationRowScope}";

    $baseConditions = [];
    $baseParams = [];
    if ($scope['department_id'] !== null) {
        $baseConditions[] = 'p.department_id = :scope_department_id';
        $baseParams[':scope_department_id'] = $scope['department_id'];
    }
    if ($filters['program_id'] !== null) {
        $baseConditions[] = 's.program_id = :filter_program_id';
        $baseParams[':filter_program_id'] = $filters['program_id'];
    }
    if (!$includeAllStudents) {
        $baseConditions[] = 'current_alloc.student_id IS NOT NULL';
    }
    if ($scope['role'] === 'HOSTEL_WARDEN') {
        $baseConditions[] = 'EXISTS (
            SELECT 1
            FROM room_allocations assigned_allocation
            WHERE assigned_allocation.student_id = s.student_id
              AND ' . srmsIdScopePredicate(
                  'assigned_allocation.hostel_id',
                  $visibleHostelIds,
                  'directory_assigned_hostel_',
                  $baseParams,
              ) . '
        )';
    }
    if ($scope['role'] === 'PARENT') {
        $baseConditions[] = srmsIdScopePredicate(
            's.student_id',
            $parentStudentIds,
            'directory_parent_student_',
            $baseParams,
        );
    }

    $conditions = $baseConditions;
    $params = array_merge($baseParams, $joinParams);
    $hostelIdExpression = 'COALESCE(
        current_alloc.hostel_id,
        latest_alloc.hostel_id,
        latest_application.preferred_hostel_id,
        admission_hostel.hostel_id
    )';
    $blockIdExpression = 'COALESCE(current_alloc.block_id, latest_alloc.block_id)';
    $floorIdExpression = 'COALESCE(current_alloc.floor_id, latest_alloc.floor_id)';
    $roomIdExpression = 'COALESCE(current_alloc.room_id, latest_alloc.room_id)';
    foreach ([
        'department_id' => ['p.department_id', ':filter_department_id'],
        'block_id' => [$blockIdExpression, ':filter_block_id'],
        'floor_id' => [$floorIdExpression, ':filter_floor_id'],
        'room_id' => [$roomIdExpression, ':filter_room_id'],
    ] as $filterKey => [$column, $parameter]) {
        if ($filters[$filterKey] !== null) {
            $conditions[] = "{$column} = {$parameter}";
            $params[$parameter] = $filters[$filterKey];
        }
    }
    if ($filters['hostel_id'] !== null && SRMS_DEMO_SCOPE_ENABLED) {
        $conditions[] = srmsIdScopePredicate(
            $hostelIdExpression,
            $selectedHostelIds,
            'filter_hostel_',
            $params,
        );
    } elseif ($filters['hostel_id'] !== null) {
        $conditions[] = "{$hostelIdExpression} = :filter_hostel_id";
        $params[':filter_hostel_id'] = $filters['hostel_id'];
    }
    if ($filters['hostel_type'] !== 'ALL') {
        $conditions[] = 'h.hostel_type = :filter_hostel_type';
        $params[':filter_hostel_type'] = $filters['hostel_type'];
    }
    if ($filters['admission_status'] === 'NO_ADMISSION') {
        $conditions[] = 'admission.admission_id IS NULL';
    } elseif ($filters['admission_status'] !== '') {
        $conditions[] = 'admission.admission_status = :filter_admission_status';
        $params[':filter_admission_status'] = $filters['admission_status'];
    }
    if ($filters['search'] !== '') {
        $search = '%' . strtr($filters['search'], ['!' => '!!', '%' => '!%', '_' => '!_']) . '%';
        $conditions[] = "(CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) LIKE :search_name ESCAPE '!'
            OR COALESCE(s.roll_no, '') LIKE :search_roll ESCAPE '!'
            OR COALESCE(s.registration_no, '') LIKE :search_registration ESCAPE '!'
            OR COALESCE(admission.admission_code, '') LIKE :search_admission_code ESCAPE '!')";
        $params[':search_name'] = $search;
        $params[':search_roll'] = $search;
        $params[':search_registration'] = $search;
        $params[':search_admission_code'] = $search;
    }
    $whereSql = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);
    $cohortJoin = $includeAllStudents
        && !in_array($scope['role'], ['VICE_CHANCELLOR', 'REGISTRAR'], true)
        ? " INNER JOIN (
               SELECT DISTINCT student_match.student_id
               FROM student_import_staging staged_student
               INNER JOIN (
                   SELECT email, MIN(student_id) AS student_id, COUNT(*) AS match_count
                   FROM students
                   WHERE email IS NOT NULL AND TRIM(email) <> ''
                   GROUP BY email
               ) student_match
                 ON student_match.email = staged_student.email
                AND student_match.match_count = 1
           ) demo_cohort ON demo_cohort.student_id = s.student_id"
        : '';
    $joins = " FROM students s
               {$cohortJoin}
               LEFT JOIN programs p ON p.program_id = s.program_id
               LEFT JOIN departments d ON d.department_id = p.department_id
               LEFT JOIN (
                   SELECT current_row.*
                   FROM v_current_student_allocations current_row
                   INNER JOIN (
                       SELECT current_latest.student_id, MAX(current_latest.allocation_id) AS allocation_id
                       FROM v_current_student_allocations current_latest{$currentLatestWhere}
                       GROUP BY current_latest.student_id
                   ) latest_current ON latest_current.allocation_id = current_row.allocation_id
                   {$currentRowWhere}
               ) current_alloc ON current_alloc.student_id = s.student_id
               LEFT JOIN (
                   SELECT allocation_row.*
                   FROM room_allocations allocation_row
                   INNER JOIN (
                       SELECT allocation_latest.student_id, MAX(allocation_latest.allocation_id) AS allocation_id
                       FROM room_allocations allocation_latest{$latestAllocationWhere}
                       GROUP BY allocation_latest.student_id
                   ) latest_allocation ON latest_allocation.allocation_id = allocation_row.allocation_id
                   {$allocationRowWhere}
               ) latest_alloc ON latest_alloc.student_id = s.student_id
               LEFT JOIN (
                   SELECT application_row.*
                   FROM hostel_applications application_row
                   INNER JOIN (
                       SELECT application_latest.student_id, MAX(application_latest.application_id) AS application_id
                       FROM hostel_applications application_latest{$latestApplicationWhere}
                       GROUP BY application_latest.student_id
                   ) latest_application ON latest_application.application_id = application_row.application_id
                   {$applicationRowWhere}
               ) latest_application ON latest_application.student_id = s.student_id
               LEFT JOIN (
                   SELECT admission_row.*
                   FROM student_admissions admission_row
                   INNER JOIN (
                       SELECT student_id, MAX(admission_id) AS admission_id
                       FROM student_admissions
                       GROUP BY student_id
                   ) latest_admission ON latest_admission.admission_id = admission_row.admission_id
               ) admission ON admission.student_id = s.student_id
               LEFT JOIN hostels admission_hostel
                 ON admission_hostel.hostel_code = admission.hostel_code
               LEFT JOIN hostels h ON h.hostel_id = {$hostelIdExpression}
               LEFT JOIN blocks b ON b.block_id = {$blockIdExpression}
               LEFT JOIN floors f ON f.floor_id = {$floorIdExpression}
               LEFT JOIN rooms r ON r.room_id = {$roomIdExpression}";
    $allocationStatusSql = "CASE
        WHEN current_alloc.student_id IS NOT NULL THEN 'CURRENT'
        WHEN latest_alloc.allocation_status = 'ENDED'
          OR (latest_alloc.allocation_status = 'ACTIVE'
              AND latest_alloc.allocation_end_date IS NOT NULL
              AND latest_alloc.allocation_end_date < CURRENT_DATE) THEN 'ENDED'
        WHEN latest_alloc.allocation_status = 'CANCELLED' THEN 'CANCELLED'
        WHEN latest_alloc.allocation_status = 'ACTIVE'
          AND latest_alloc.allocation_start_date > CURRENT_DATE THEN 'SCHEDULED'
        WHEN latest_application.status = 'APPROVED' THEN 'AWAITING_ALLOCATION'
        WHEN latest_alloc.student_id IS NOT NULL THEN 'NOT_CURRENT'
        ELSE 'NOT_ALLOCATED'
    END";

    $summaryStatement = $pdo->prepare(
        "SELECT COUNT(DISTINCT s.student_id) AS total_students,
                COUNT(DISTINCT CASE
                    WHEN current_alloc.student_id IS NOT NULL THEN s.student_id
                END) AS current_boarders,
                COUNT(DISTINCT CASE
                    WHEN current_alloc.student_id IS NOT NULL AND h.hostel_type = 'BOYS'
                    THEN s.student_id
                END) AS boys,
                COUNT(DISTINCT CASE
                    WHEN current_alloc.student_id IS NOT NULL AND h.hostel_type = 'GIRLS'
                    THEN s.student_id
                END) AS girls,
                COUNT(DISTINCT CASE
                    WHEN current_alloc.student_id IS NOT NULL AND h.hostel_type = 'MIXED'
                    THEN s.student_id
                END) AS mixed,
                COUNT(DISTINCT CASE
                    WHEN current_alloc.student_id IS NULL
                     AND {$allocationStatusSql} IN ('NOT_ALLOCATED', 'AWAITING_ALLOCATION')
                    THEN s.student_id
                END) AS awaiting_allocation,
                COUNT(DISTINCT CASE
                    WHEN current_alloc.student_id IS NULL
                     AND {$allocationStatusSql} = 'ENDED'
                    THEN s.student_id
                END) AS ended_allocations"
        . $joins . $whereSql,
    );
    $summaryStatement->execute($params);
    $summary = $summaryStatement->fetch(PDO::FETCH_ASSOC);

    $pageSize = $filters['page_size'];
    $offset = ($filters['page'] - 1) * $pageSize;
    $studentsStatement = $pdo->prepare(
        "SELECT s.student_id,
                NULLIF(TRIM(CONCAT_WS(' ', s.first_name, NULLIF(s.middle_name, ''), s.last_name)), '') AS student_name,
                NULLIF(TRIM(s.registration_no), '') AS registration_no,
                NULLIF(TRIM(s.roll_no), '') AS roll_no,
                d.department_name,
                p.program_name,
                s.gender,
                h.hostel_id,
                h.hostel_code,
                h.hostel_name,
                h.hostel_type,
                b.block_name,
                f.floor_name,
                r.room_number,
                admission.admission_code AS provisional_admission_code,
                s.student_status,
                admission.admission_status,
                admission.registration_status,
                {$allocationStatusSql} AS allocation_status,
                latest_application.status AS application_status"
        . $joins . $whereSql
        . " ORDER BY d.department_name, student_name, s.student_id
            LIMIT :page_size OFFSET :offset",
    );
    foreach ($params as $key => $value) {
        $studentsStatement->bindValue(
            $key,
            $value,
            is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR,
        );
    }
    $studentsStatement->bindValue(':page_size', $pageSize, PDO::PARAM_INT);
    $studentsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $studentsStatement->execute();
    $students = $studentsStatement->fetchAll(PDO::FETCH_ASSOC);

    foreach ($students as &$student) {
        $student['student_id'] = (int) $student['student_id'];
        if ($student['hostel_name'] !== null) {
            if (SRMS_DEMO_SCOPE_ENABLED) {
                $group = srmsDemoHostelGroupForId((int) $student['hostel_id']);
                if ($group === null) {
                    throw new LogicException('A student allocation is outside the configured demo hostel scope.');
                }
                $student['hostel_name'] = $group['hostel_name'];
            } else {
                $student['hostel_name'] = srmsCleanHostelDisplayName(
                    (string) $student['hostel_code'],
                    (string) $student['hostel_name'],
                );
            }
        }
        unset($student['hostel_id']);
        foreach ([
            'registration_no',
            'roll_no',
            'department_name',
            'program_name',
            'gender',
            'hostel_name',
            'hostel_type',
            'block_name',
            'floor_name',
            'room_number',
            'provisional_admission_code',
            'admission_status',
            'registration_status',
            'application_status',
        ] as $nullableField) {
            if (
                isset($student[$nullableField])
                && is_string($student[$nullableField])
                && trim($student[$nullableField]) === ''
            ) {
                $student[$nullableField] = null;
            }
        }
    }
    unset($student);

    $total = (int) ($summary['total_students'] ?? 0);
    $totalPages = max(1, (int) ceil($total / $pageSize));
    $scopeDepartmentName = $scope['department_id'] === null
        ? null
        : ($departments[0]['department_name'] ?? null);
    $scopeHostelName = null;
    if ($scope['hostel_id'] !== null && $hostels !== []) {
        $scopeHostelName = $hostels[0]['hostel_name'];
    }

    srmsSessionJson([
        'success' => true,
        'data' => ['students' => $students],
        'filters' => [
            'departments' => $departments,
            'programmes' => $programmes,
            'hostels' => $hostels,
            'blocks' => $blocks,
            'floors' => $floors,
            'rooms' => $rooms,
        ],
        'summary' => [
            'total' => $total,
            'current_boarders' => (int) ($summary['current_boarders'] ?? 0),
            'boys' => (int) ($summary['boys'] ?? 0),
            'girls' => (int) ($summary['girls'] ?? 0),
            'mixed' => (int) ($summary['mixed'] ?? 0),
            'awaiting_allocation' => (int) ($summary['awaiting_allocation'] ?? 0),
            'ended_allocations' => (int) ($summary['ended_allocations'] ?? 0),
        ],
        'pagination' => [
            'page' => $filters['page'],
            'page_size' => $pageSize,
            'total_pages' => $totalPages,
            'total_records' => $total,
        ],
        'scope' => [
            'role' => $scope['role'],
            'department_name' => $scopeDepartmentName,
            'hostel_name' => $scopeHostelName,
        ],
    ], 200);
} catch (InvalidArgumentException $exception) {
    srmsSessionJson(['success' => false, 'message' => $exception->getMessage()], 400);
} catch (Throwable $exception) {
    error_log('SRMS student directory error: ' . $exception->getMessage());
    srmsSessionJson([
        'success' => false,
        'message' => 'Unable to retrieve the student directory.',
    ], 503);
}
