<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../middleware/student_directory_scope.php';
require_once __DIR__ . '/../../middleware/warden_hostel_scope.php';
require_once __DIR__ . '/../../middleware/hostel_eligibility.php';
require_once __DIR__ . '/../../middleware/gate_student_directory.php';

srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);
}

function srmsGateDirectoryIdPlaceholders(array $ids, string $prefix, array &$params): string
{
    $placeholders = [];
    foreach (array_values($ids) as $index => $id) {
        $placeholder = ':' . $prefix . $index;
        $placeholders[] = $placeholder;
        $params[$placeholder] = (int) $id;
    }

    return implode(', ', $placeholders);
}

function srmsGateDirectoryFromSql(): string
{
    $validMovement = srmsGateMovementValiditySql('gate_event');

    return "
        FROM students s
        LEFT JOIN programs p ON p.program_id = s.program_id
        LEFT JOIN departments d ON d.department_id = p.department_id
        LEFT JOIN (
            SELECT
                alloc.student_id,
                COUNT(*) AS allocation_count,
                CASE WHEN COUNT(*) = 1 THEN MAX(alloc.hostel_id) END AS hostel_id,
                CASE WHEN COUNT(*) = 1 THEN MAX(hostel.hostel_code) END AS hostel_code,
                CASE WHEN COUNT(*) = 1 THEN MAX(hostel.hostel_name) END AS hostel_name,
                CASE WHEN COUNT(*) = 1 THEN MAX(hostel.hostel_type) END AS hostel_type,
                CASE WHEN COUNT(*) = 1 THEN MAX(alloc.block_id) END AS block_id,
                CASE WHEN COUNT(*) = 1 THEN MAX(blk.block_name) END AS block_name,
                CASE WHEN COUNT(*) = 1 THEN MAX(alloc.room_id) END AS room_id,
                CASE WHEN COUNT(*) = 1 THEN MAX(rm.room_number) END AS room_number,
                CASE WHEN COUNT(*) = 1 THEN 'ACTIVE' ELSE 'MULTIPLE_ACTIVE_ALLOCATIONS' END AS allocation_status
            FROM room_allocations alloc
            INNER JOIN hostels hostel
                ON hostel.hostel_id = alloc.hostel_id
               AND hostel.status = 'ACTIVE'
            INNER JOIN blocks blk
                ON blk.block_id = alloc.block_id
               AND blk.hostel_id = alloc.hostel_id
               AND blk.status = 'ACTIVE'
            INNER JOIN floors flr
                ON flr.floor_id = alloc.floor_id
               AND flr.block_id = alloc.block_id
               AND flr.status = 'ACTIVE'
            INNER JOIN rooms rm
                ON rm.room_id = alloc.room_id
               AND rm.floor_id = alloc.floor_id
            WHERE alloc.allocation_status = 'ACTIVE'
              AND alloc.allocation_start_date <= CURRENT_DATE
              AND (
                    alloc.allocation_end_date IS NULL
                    OR alloc.allocation_end_date >= CURRENT_DATE
              )
            GROUP BY alloc.student_id
        ) residence ON residence.student_id = s.student_id
        LEFT JOIN (
            SELECT ranked.*
            FROM (
                SELECT
                    gate_event.gate_log_id,
                    gate_event.student_id,
                    gate_event.entry_time,
                    gate_event.exit_time,
                    gate_event.purpose,
                    gate_event.status,
                    ROW_NUMBER() OVER (
                        PARTITION BY gate_event.student_id
                        ORDER BY COALESCE(gate_event.exit_time, gate_event.entry_time) DESC,
                                 gate_event.gate_log_id DESC
                    ) AS movement_rank
                FROM gate_entry_exit gate_event
                WHERE {$validMovement}
            ) ranked
            WHERE ranked.movement_rank = 1
        ) latest_movement ON latest_movement.student_id = s.student_id
        LEFT JOIN (
            SELECT
                gate_event.student_id,
                MAX(gate_event.entry_time) AS last_entry_time,
                MAX(gate_event.exit_time) AS last_exit_time
            FROM gate_entry_exit gate_event
            WHERE {$validMovement}
            GROUP BY gate_event.student_id
        ) movement_summary ON movement_summary.student_id = s.student_id
    ";
}

function srmsGateDirectoryCurrentStatus(array $row): string
{
    if (!is_string($row['latest_movement_status'] ?? null)) {
        return 'UNKNOWN';
    }

    return srmsGateCurrentStatus([
        'status' => $row['latest_movement_status'],
        'entry_time' => $row['latest_entry_time'] ?? null,
        'exit_time' => $row['latest_exit_time'] ?? null,
    ]);
}

function srmsGateDirectoryStudentPayload(array $row): array
{
    $currentStatus = srmsGateDirectoryCurrentStatus($row);
    $movementStatus = is_string($row['latest_movement_status'] ?? null)
        ? srmsGateHistoryMovementStatus([
            'status' => $row['latest_movement_status'],
            'entry_time' => $row['latest_entry_time'] ?? null,
            'exit_time' => $row['latest_exit_time'] ?? null,
        ])
        : null;
    $unmatched = in_array($movementStatus, ['ENTRY_OPEN', 'AWAITING_RETURN'], true)
        ? [
            'gate_log_id' => (int) $row['latest_gate_log_id'],
            'movement_status' => $movementStatus,
            'entry_time' => $row['latest_entry_time'],
            'exit_time' => $row['latest_exit_time'],
            'purpose' => $row['latest_purpose'],
        ]
        : null;

    $hostelName = $row['hostel_name'] === null
        ? null
        : srmsCleanHostelDisplayName(
            (string) ($row['hostel_code'] ?? ''),
            (string) $row['hostel_name'],
        );

    return [
        'student_id' => (int) $row['student_id'],
        'student_name' => trim((string) $row['student_name']),
        'registration_no' => $row['registration_no'],
        'roll_no' => $row['roll_no'],
        'department_id' => $row['department_id'] === null ? null : (int) $row['department_id'],
        'department_name' => $row['department_name'],
        'program_id' => $row['program_id'] === null ? null : (int) $row['program_id'],
        'program_name' => $row['program_name'],
        'student_status' => (string) $row['student_status'],
        'allocation_status' => match ((string) $row['allocation_status']) {
            'ACTIVE' => srmsStudentEligibleForHostel(
                is_string($row['student_gender'] ?? null) ? $row['student_gender'] : null,
                is_string($row['hostel_type'] ?? null) ? $row['hostel_type'] : null,
            ) && strtoupper((string) $row['student_status']) === 'ACTIVE'
                ? 'CURRENTLY_ALLOCATED'
                : 'PENDING_VERIFICATION',
            'MULTIPLE_ACTIVE_ALLOCATIONS' => 'PENDING_VERIFICATION',
            default => 'NOT_ALLOCATED',
        },
        'hostel_id' => $row['hostel_id'] === null ? null : (int) $row['hostel_id'],
        'hostel_name' => $hostelName,
        'hostel_type' => $row['hostel_type'],
        'block_id' => $row['block_id'] === null ? null : (int) $row['block_id'],
        'block_name' => $row['block_name'],
        'room_id' => $row['room_id'] === null ? null : (int) $row['room_id'],
        'room_number' => $row['room_number'],
        'current_status' => $currentStatus,
        'last_entry_time' => $row['last_entry_time'],
        'last_exit_time' => $row['last_exit_time'],
        'current_unmatched_movement' => $unmatched,
    ];
}

function srmsGateDirectoryDate(string $key): ?string
{
    $value = $_GET[$key] ?? '';
    if ($value === '') {
        return null;
    }
    if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2}\z/', $value)) {
        throw new InvalidArgumentException("Invalid {$key} date.");
    }

    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);
    $errors = DateTimeImmutable::getLastErrors();
    if (
        $date === false
        || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
        || $date->format('Y-m-d') !== $value
    ) {
        throw new InvalidArgumentException("Invalid {$key} date.");
    }

    return $value;
}

$user = requireSrmsAuthentication();
$portal = $user['active_portal'] ?? null;
$roleByPortal = [
    'VICE_CHANCELLOR' => 'VICE_CHANCELLOR',
    'HOD' => 'HOD',
    'HOSTEL_WARDEN' => 'HOSTEL_WARDEN',
];
$role = is_string($portal) ? ($roleByPortal[$portal] ?? null) : null;
if ($role === null || !in_array($role, $user['roles'] ?? [], true)) {
    srmsSessionJson(['success' => false, 'message' => 'Access is not authorised.'], 403);
}

try {
    $filters = srmsNormalizeStudentDirectoryFilters($_GET);
    $programIdInput = $_GET['program_id'] ?? '';
    if ($programIdInput !== '' && (
        !is_string($programIdInput)
        || !preg_match('/\A[1-9][0-9]*\z/', $programIdInput)
        || filter_var($programIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
    )) {
        throw new InvalidArgumentException('Invalid program_id filter.');
    }
    $programId = $programIdInput === '' ? null : (int) $programIdInput;
    $studentIdInput = $_GET['student_id'] ?? '';
    if ($studentIdInput !== '' && (
        !is_string($studentIdInput)
        || !preg_match('/\A[1-9][0-9]*\z/', $studentIdInput)
        || filter_var($studentIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false
    )) {
        throw new InvalidArgumentException('Invalid student_id.');
    }
    $studentId = $studentIdInput === '' ? null : (int) $studentIdInput;
    $pdo = getDatabaseConnection();
} catch (InvalidArgumentException $exception) {
    srmsSessionJson(['success' => false, 'message' => $exception->getMessage()], 400);
} catch (Throwable $exception) {
    error_log('SRMS gate directory connection failed: ' . $exception->getMessage());
    srmsSessionJson(['success' => false, 'message' => 'Unable to connect to the student directory.'], 503);
}

$departmentScope = null;
$assignedHostels = [];
if ($role === 'HOD') {
    $directoryScope = srmsResolveStudentDirectoryScope($user, [
        'department_id' => $filters['department_id'],
    ]);
    if (($directoryScope['access'] ?? 'denied') !== 'scoped') {
        srmsSessionJson(['success' => false, 'message' => 'The authenticated HOD department could not be verified.'], 403);
    }
    $departmentScope = (int) $directoryScope['department_id'];
} elseif ($role === 'VICE_CHANCELLOR') {
    $directoryScope = srmsResolveStudentDirectoryScope($user, [
        'department_id' => $filters['department_id'],
    ]);
    if (($directoryScope['access'] ?? 'denied') !== 'all') {
        srmsSessionJson(['success' => false, 'message' => 'Access is not authorised.'], 403);
    }
} else {
    try {
        if ($filters['department_id'] !== null || $programId !== null) {
            srmsSessionJson(['success' => false, 'message' => 'Department and programme filters are unavailable for Warden access.'], 400);
        }
        $assignedHostels = srmsGetActiveWardenHostelAssignments($pdo, (int) $user['user_id']);
        $assignedHostelIds = array_column($assignedHostels, 'hostel_id');
        if (
            $assignedHostelIds === []
            || !srmsWardenHostelIdIsAssigned((int) ($user['active_hostel_id'] ?? 0), $assignedHostelIds)
        ) {
            srmsSessionJson(['success' => false, 'message' => 'No active assigned hostel scope is available.'], 403);
        }
        if ($filters['hostel_id'] !== null && !srmsWardenHostelIdIsAssigned($filters['hostel_id'], $assignedHostelIds)) {
            srmsSessionJson(['success' => false, 'message' => 'The requested hostel is outside your assigned scope.'], 403);
        }
        if ($filters['block_id'] !== null) {
            $blockStatement = $pdo->prepare(
                "SELECT hostel_id FROM blocks WHERE block_id = :block_id LIMIT 1"
            );
            $blockStatement->execute([':block_id' => $filters['block_id']]);
            $blockHostelId = $blockStatement->fetchColumn();
            if (
                $blockHostelId === false
                || !srmsWardenHostelIdIsAssigned((int) $blockHostelId, $assignedHostelIds)
            ) {
                srmsSessionJson(['success' => false, 'message' => 'The requested block is outside your assigned scope.'], 403);
            }
        }
    } catch (Throwable $exception) {
        error_log('SRMS Warden gate scope verification failed: ' . $exception->getMessage());
        srmsSessionJson(['success' => false, 'message' => 'Unable to verify assigned Warden hostels.'], 503);
    }
}

$scopeParams = [];
$scopeWhere = '';
if ($role === 'HOD') {
    $scopeWhere = ' AND d.department_id = :scope_department_id';
    $scopeParams[':scope_department_id'] = $departmentScope;
} elseif ($role === 'HOSTEL_WARDEN') {
    $hostelIds = array_column($assignedHostels, 'hostel_id');
    $hostelPlaceholders = srmsGateDirectoryIdPlaceholders($hostelIds, 'scope_hostel_', $scopeParams);
    $eligibilitySql = srmsHostelEligibilitySql('s', 'residence.hostel_type');
    $scopeWhere = "
        AND s.student_status = 'ACTIVE'
        AND residence.allocation_count = 1
        AND residence.hostel_id IN ({$hostelPlaceholders})
        AND {$eligibilitySql}";
}

$fromSql = srmsGateDirectoryFromSql();
$movementStatusSql = srmsGateMovementStatusSql('gate_event');

if ($studentId !== null) {
    try {
    $studentWhere = $scopeWhere . ' AND s.student_id = :requested_student_id';
    $studentParams = $scopeParams;
    $studentParams[':requested_student_id'] = $studentId;
    $studentStatement = $pdo->prepare(
        "SELECT
            s.student_id,
            CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
            s.registration_no, s.roll_no, s.student_status, s.gender AS student_gender, s.program_id,
            p.program_name, d.department_id, d.department_name,
            residence.allocation_status, residence.hostel_id, residence.hostel_code,
            residence.hostel_name, residence.hostel_type, residence.block_id,
            residence.block_name, residence.room_id, residence.room_number,
            latest_movement.gate_log_id AS latest_gate_log_id,
            latest_movement.status AS latest_movement_status,
            latest_movement.entry_time AS latest_entry_time,
            latest_movement.exit_time AS latest_exit_time,
            latest_movement.purpose AS latest_purpose,
            movement_summary.last_entry_time,
            movement_summary.last_exit_time
         {$fromSql}
         WHERE 1 = 1 {$studentWhere}
         LIMIT 1"
    );
    $studentStatement->execute($studentParams);
    $studentRow = $studentStatement->fetch(PDO::FETCH_ASSOC);
    if (!$studentRow) {
        srmsSessionJson(['success' => false, 'message' => 'Student not found in your authorised scope.'], 404);
    }

    try {
        $dateFrom = srmsGateDirectoryDate('date_from');
        $dateTo = srmsGateDirectoryDate('date_to');
    } catch (InvalidArgumentException $exception) {
        srmsSessionJson(['success' => false, 'message' => $exception->getMessage()], 400);
    }
    if ($dateFrom !== null && $dateTo !== null && $dateFrom > $dateTo) {
        srmsSessionJson(['success' => false, 'message' => 'date_from must not be after date_to.'], 400);
    }

    $purpose = $_GET['purpose'] ?? '';
    if (!is_string($purpose) || strlen($purpose) > 120) {
        srmsSessionJson(['success' => false, 'message' => 'Purpose filter must be 120 characters or fewer.'], 400);
    }
    $purpose = trim($purpose);
    $movementFilter = $_GET['movement_status'] ?? 'ALL';
    $allowedMovementStatuses = [
        'ALL', 'ENTRY_OPEN', 'AWAITING_RETURN', 'COMPLETED', 'INCOMPLETE', 'INCONSISTENT',
    ];
    if (!is_string($movementFilter) || !in_array(strtoupper($movementFilter), $allowedMovementStatuses, true)) {
        srmsSessionJson(['success' => false, 'message' => 'Invalid movement_status filter.'], 400);
    }
    $movementFilter = strtoupper($movementFilter);
    $historyPage = $filters['page'];
    $historyPageSize = $filters['page_size'];
    $historyOffset = ($historyPage - 1) * $historyPageSize;
    if ($historyOffset > 100000000) {
        srmsSessionJson(['success' => false, 'message' => 'History page is out of range.'], 400);
    }

    $historyWhere = ['gate_event.student_id = :history_student_id'];
    $historyParams = [':history_student_id' => $studentId];
    if ($dateFrom !== null) {
        $historyWhere[] = 'DATE(COALESCE(gate_event.entry_time, gate_event.exit_time)) >= :history_date_from';
        $historyParams[':history_date_from'] = $dateFrom;
    }
    if ($dateTo !== null) {
        $historyWhere[] = 'DATE(COALESCE(gate_event.entry_time, gate_event.exit_time)) <= :history_date_to';
        $historyParams[':history_date_to'] = $dateTo;
    }
    if ($purpose !== '') {
        $historyWhere[] = 'gate_event.purpose LIKE :history_purpose';
        $historyParams[':history_purpose'] = '%' . $purpose . '%';
    }
    if ($movementFilter !== 'ALL') {
        $historyWhere[] = "({$movementStatusSql}) = :history_movement_status";
        $historyParams[':history_movement_status'] = $movementFilter;
    }
    $historyWhereSql = implode(' AND ', $historyWhere);
    $historyFromSql = preg_replace(
        '/\bFROM students s\b/',
        'FROM gate_entry_exit gate_event INNER JOIN students s ON s.student_id = gate_event.student_id',
        $fromSql,
        1,
    );
    if (!is_string($historyFromSql)) {
        throw new RuntimeException('Unable to build the authorised gate history query.');
    }
    $historyAuthorisedWhere = $historyWhereSql . ' ' . $scopeWhere;
    $authorisedHistoryParams = $historyParams + $scopeParams;
    $countStatement = $pdo->prepare(
        "SELECT COUNT(*) {$historyFromSql} WHERE {$historyAuthorisedWhere}"
    );
    $countStatement->execute($authorisedHistoryParams);
    $historyTotal = (int) $countStatement->fetchColumn();

    $historyStatement = $pdo->prepare(
        "SELECT
            gate_event.gate_log_id, gate_event.entry_time, gate_event.exit_time,
            gate_event.purpose, gate_event.status,
            ({$movementStatusSql}) AS movement_status
         {$historyFromSql}
         WHERE {$historyAuthorisedWhere}
         ORDER BY COALESCE(gate_event.entry_time, gate_event.exit_time) ASC,
                  gate_event.gate_log_id ASC
         LIMIT :history_limit OFFSET :history_offset"
    );
    foreach ($authorisedHistoryParams as $key => $value) {
        $historyStatement->bindValue($key, $value);
    }
    $historyStatement->bindValue(':history_limit', $historyPageSize, PDO::PARAM_INT);
    $historyStatement->bindValue(':history_offset', $historyOffset, PDO::PARAM_INT);
    $historyStatement->execute();
    $historyRows = $historyStatement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($historyRows as &$historyRow) {
        $historyRow['gate_log_id'] = (int) $historyRow['gate_log_id'];
        $historyRow['duration_seconds'] = srmsGateMovementDurationSeconds($historyRow);
        $historyRow['date'] = $historyRow['entry_time'] ?? $historyRow['exit_time'];
    }
    unset($historyRow);

    srmsSessionJson([
        'success' => true,
        'data' => [
            'student' => srmsGateDirectoryStudentPayload($studentRow),
            'history' => $historyRows,
            'pagination' => [
                'page' => $historyPage,
                'page_size' => $historyPageSize,
                'total' => $historyTotal,
                'total_pages' => (int) ceil($historyTotal / $historyPageSize),
            ],
        ],
    ]);
    } catch (Throwable $exception) {
        error_log('SRMS gate student history request failed: ' . $exception->getMessage());
        srmsSessionJson(['success' => false, 'message' => 'Unable to load the authorised student history.'], 503);
    }
}

$statusFilter = $_GET['status'] ?? 'ALL';
if (!is_string($statusFilter) || !in_array(strtoupper($statusFilter), ['ALL', 'INSIDE', 'OUTSIDE', 'UNKNOWN'], true)) {
    srmsSessionJson(['success' => false, 'message' => 'Invalid current status filter.'], 400);
}
$statusFilter = strtoupper($statusFilter);

if ($role === 'HOSTEL_WARDEN' && $filters['hostel_type'] !== 'ALL') {
    srmsSessionJson(['success' => false, 'message' => 'Hostel category filtering is unavailable for Warden access.'], 400);
}
if ($role !== 'VICE_CHANCELLOR' && $filters['hostel_type'] !== 'ALL') {
    srmsSessionJson(['success' => false, 'message' => 'Hostel category filtering is available only to the VC.'], 400);
}

$where = ['1 = 1'];
$params = $scopeParams;
if ($scopeWhere !== '') {
    $scopeCondition = preg_replace('/^\s*AND\s+/', '', $scopeWhere);
    if (!is_string($scopeCondition)) {
        throw new RuntimeException('Unable to build the authorised directory filter.');
    }
    $where[] = $scopeCondition;
}
if ($role === 'VICE_CHANCELLOR' && $filters['department_id'] !== null) {
    $where[] = 'd.department_id = :filter_department_id';
    $params[':filter_department_id'] = $filters['department_id'];
}
if ($filters['hostel_id'] !== null) {
    $where[] = 'residence.hostel_id = :filter_hostel_id';
    $params[':filter_hostel_id'] = $filters['hostel_id'];
}
if ($filters['block_id'] !== null) {
    $where[] = 'residence.block_id = :filter_block_id';
    $params[':filter_block_id'] = $filters['block_id'];
}
if ($filters['hostel_type'] !== 'ALL') {
    $where[] = 'residence.hostel_type = :filter_hostel_type';
    $params[':filter_hostel_type'] = $filters['hostel_type'];
}
if ($programId !== null) {
    if ($role === 'HOSTEL_WARDEN') {
        srmsSessionJson(['success' => false, 'message' => 'Programme filtering is unavailable for Warden access.'], 400);
    }
    $where[] = 'p.program_id = :filter_program_id';
    $params[':filter_program_id'] = $programId;
}
if ($filters['search'] !== '') {
    $where[] = "(
        CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) LIKE :filter_search_name
        OR COALESCE(s.registration_no, '') LIKE :filter_search_registration
        OR COALESCE(s.roll_no, '') LIKE :filter_search_roll
    )";
    $searchPattern = '%' . $filters['search'] . '%';
    $params[':filter_search_name'] = $searchPattern;
    $params[':filter_search_registration'] = $searchPattern;
    $params[':filter_search_roll'] = $searchPattern;
}
$statusExpression = "CASE
    WHEN latest_movement.status = 'INSIDE' THEN 'INSIDE'
    WHEN latest_movement.status = 'OUTSIDE' THEN 'OUTSIDE'
    ELSE 'UNKNOWN'
END";
if ($statusFilter !== 'ALL') {
    $where[] = "{$statusExpression} = :filter_current_status";
    $params[':filter_current_status'] = $statusFilter;
}
$whereSql = implode(' AND ', $where);
$limit = $filters['page_size'];
$offset = ($filters['page'] - 1) * $limit;
if ($offset > 100000000) {
    srmsSessionJson(['success' => false, 'message' => 'Directory page is out of range.'], 400);
}

try {
    $summaryStatement = $pdo->prepare(
        "SELECT
            COUNT(DISTINCT s.student_id) AS total_students,
            COUNT(DISTINCT CASE WHEN latest_movement.status = 'INSIDE' THEN s.student_id END) AS inside_students,
            COUNT(DISTINCT CASE WHEN latest_movement.status = 'OUTSIDE' THEN s.student_id END) AS outside_students
         {$fromSql}
         WHERE 1 = 1 {$scopeWhere}"
    );
    $summaryStatement->execute($scopeParams);
    $summary = $summaryStatement->fetch(PDO::FETCH_ASSOC) ?: [];

    $hostelSummaries = [];
    if ($role === 'HOSTEL_WARDEN') {
        $hostelSummaryStatement = $pdo->prepare(
            "SELECT
                residence.hostel_id,
                COUNT(DISTINCT s.student_id) AS total_students,
                COUNT(DISTINCT CASE WHEN latest_movement.status = 'INSIDE' THEN s.student_id END) AS inside_students,
                COUNT(DISTINCT CASE WHEN latest_movement.status = 'OUTSIDE' THEN s.student_id END) AS outside_students
             {$fromSql}
             WHERE 1 = 1 {$scopeWhere}
             GROUP BY residence.hostel_id"
        );
        $hostelSummaryStatement->execute($scopeParams);
        $summaryByHostelId = [];
        foreach ($hostelSummaryStatement->fetchAll(PDO::FETCH_ASSOC) as $hostelSummary) {
            $summaryByHostelId[(int) $hostelSummary['hostel_id']] = [
                'total' => (int) $hostelSummary['total_students'],
                'inside' => (int) $hostelSummary['inside_students'],
                'outside' => (int) $hostelSummary['outside_students'],
            ];
        }
        foreach ($assignedHostels as $hostel) {
            $counts = $summaryByHostelId[$hostel['hostel_id']] ?? [
                'total' => 0,
                'inside' => 0,
                'outside' => 0,
            ];
            $hostelSummaries[] = [
                'hostel_id' => $hostel['hostel_id'],
                'hostel_name' => $hostel['hostel_name'],
                'total' => $counts['total'],
                'inside' => $counts['inside'],
                'outside' => $counts['outside'],
                'unknown' => max(0, $counts['total'] - $counts['inside'] - $counts['outside']),
            ];
        }
    }

    $countStatement = $pdo->prepare(
        "SELECT COUNT(DISTINCT s.student_id) {$fromSql} WHERE {$whereSql}"
    );
    $countStatement->execute($params);
    $total = (int) $countStatement->fetchColumn();

    $directoryStatement = $pdo->prepare(
        "SELECT
            s.student_id,
            CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
            s.registration_no, s.roll_no, s.student_status, s.gender AS student_gender, s.program_id,
            p.program_name, d.department_id, d.department_name,
            residence.allocation_status, residence.hostel_id, residence.hostel_code,
            residence.hostel_name, residence.hostel_type, residence.block_id,
            residence.block_name, residence.room_id, residence.room_number,
            latest_movement.gate_log_id AS latest_gate_log_id,
            latest_movement.status AS latest_movement_status,
            latest_movement.entry_time AS latest_entry_time,
            latest_movement.exit_time AS latest_exit_time,
            latest_movement.purpose AS latest_purpose,
            movement_summary.last_entry_time,
            movement_summary.last_exit_time,
            {$statusExpression} AS current_status
         {$fromSql}
         WHERE {$whereSql}
         ORDER BY s.last_name, s.first_name, s.student_id
         LIMIT :directory_limit OFFSET :directory_offset"
    );
    foreach ($params as $key => $value) {
        $directoryStatement->bindValue($key, $value);
    }
    $directoryStatement->bindValue(':directory_limit', $limit, PDO::PARAM_INT);
    $directoryStatement->bindValue(':directory_offset', $offset, PDO::PARAM_INT);
    $directoryStatement->execute();
    $rows = $directoryStatement->fetchAll(PDO::FETCH_ASSOC);
    $students = array_map('srmsGateDirectoryStudentPayload', $rows);

    $hostelWhere = "h.status = 'ACTIVE'";
    $facetParams = [];
    if ($role === 'HOD') {
        $hostelWhere .= ' AND p.department_id = :facet_department_id';
        $facetParams[':facet_department_id'] = $departmentScope;
        $hostelQuery = $pdo->prepare(
            "SELECT DISTINCT h.hostel_id, h.hostel_code, h.hostel_name, h.hostel_type
             FROM hostels h
             INNER JOIN room_allocations ra ON ra.hostel_id = h.hostel_id
             INNER JOIN students s ON s.student_id = ra.student_id
             INNER JOIN programs p ON p.program_id = s.program_id
             WHERE {$hostelWhere}
             ORDER BY h.hostel_name"
        );
        $hostelQuery->execute($facetParams);
    } elseif ($role === 'HOSTEL_WARDEN') {
        $facetParams = [];
        $hostelPlaceholders = srmsGateDirectoryIdPlaceholders(
            array_column($assignedHostels, 'hostel_id'),
            'facet_hostel_',
            $facetParams,
        );
        $hostelQuery = $pdo->prepare(
            "SELECT h.hostel_id, h.hostel_code, h.hostel_name, h.hostel_type
             FROM hostels h
             WHERE h.status = 'ACTIVE' AND h.hostel_id IN ({$hostelPlaceholders})
             ORDER BY h.hostel_name"
        );
        $hostelQuery->execute($facetParams);
    } else {
        $hostelQuery = $pdo->query(
            "SELECT h.hostel_id, h.hostel_code, h.hostel_name, h.hostel_type
             FROM hostels h
             WHERE h.status = 'ACTIVE'
             ORDER BY h.hostel_name"
        );
    }
    $hostels = [];
    foreach ($hostelQuery->fetchAll(PDO::FETCH_ASSOC) as $hostel) {
        $hostels[] = [
            'hostel_id' => (int) $hostel['hostel_id'],
            'hostel_name' => srmsCleanHostelDisplayName(
                (string) $hostel['hostel_code'],
                (string) $hostel['hostel_name'],
            ),
            'hostel_type' => (string) $hostel['hostel_type'],
        ];
    }

    $programmes = [];
    if ($role === 'HOD') {
        $programmeStatement = $pdo->prepare(
            "SELECT p.program_id, p.program_name, p.program_code
             FROM programs p
             WHERE p.department_id = :programme_department_id
             ORDER BY p.program_name"
        );
        $programmeStatement->execute([':programme_department_id' => $departmentScope]);
        $programmes = array_map(
            static fn (array $programme): array => [
                'program_id' => (int) $programme['program_id'],
                'program_name' => (string) $programme['program_name'],
                'program_code' => (string) $programme['program_code'],
            ],
            $programmeStatement->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    $blocks = [];
    if ($role === 'HOSTEL_WARDEN') {
        $blockParams = [];
        $blockHostelPlaceholders = srmsGateDirectoryIdPlaceholders(
            array_column($assignedHostels, 'hostel_id'),
            'block_hostel_',
            $blockParams,
        );
        $blockStatement = $pdo->prepare(
            "SELECT b.block_id, b.block_name, b.hostel_id
             FROM blocks b
             WHERE b.status = 'ACTIVE' AND b.hostel_id IN ({$blockHostelPlaceholders})
             ORDER BY b.block_name"
        );
        $blockStatement->execute($blockParams);
        $blocks = array_map(
            static fn (array $block): array => [
                'block_id' => (int) $block['block_id'],
                'block_name' => (string) $block['block_name'],
                'hostel_id' => (int) $block['hostel_id'],
            ],
            $blockStatement->fetchAll(PDO::FETCH_ASSOC),
        );
    }

    $departments = [];
    if ($role === 'VICE_CHANCELLOR') {
        $departmentStatement = $pdo->query(
            "SELECT DISTINCT d.department_id, d.department_name
             FROM departments d
             INNER JOIN programs p ON p.department_id = d.department_id
             INNER JOIN students s ON s.program_id = p.program_id
             ORDER BY d.department_name"
        );
        $departments = array_map(
            static fn (array $department): array => [
                'department_id' => (int) $department['department_id'],
                'department_name' => (string) $department['department_name'],
            ],
            $departmentStatement->fetchAll(PDO::FETCH_ASSOC),
        );
    }
} catch (Throwable $exception) {
    error_log('SRMS gate student directory failed: ' . $exception->getMessage());
    srmsSessionJson(['success' => false, 'message' => 'Unable to load the authorised student directory.'], 503);
}

srmsSessionJson([
    'success' => true,
    'data' => [
        'role' => $role,
        'students' => $students,
        'summary' => [
            'total' => (int) ($summary['total_students'] ?? 0),
            'inside' => (int) ($summary['inside_students'] ?? 0),
            'outside' => (int) ($summary['outside_students'] ?? 0),
            'unknown' => max(
                0,
                (int) ($summary['total_students'] ?? 0)
                    - (int) ($summary['inside_students'] ?? 0)
                    - (int) ($summary['outside_students'] ?? 0),
            ),
        ],
        'hostel_summaries' => $hostelSummaries,
        'pagination' => [
            'page' => $filters['page'],
            'page_size' => $filters['page_size'],
            'total' => $total,
            'total_pages' => (int) ceil($total / $filters['page_size']),
        ],
        'filters' => [
            'departments' => $departments,
            'programmes' => $programmes,
            'hostels' => $hostels,
            'blocks' => $blocks,
        ],
    ],
]);
