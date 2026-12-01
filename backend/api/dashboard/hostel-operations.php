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
    http_response_code(405);
    header('Allow: GET, OPTIONS');
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit();
}

requireAnySrmsRole(['CHIEF_WARDEN', 'ASSOCIATE_CHIEF_WARDEN', 'HOSTEL_WARDEN', 'SYSTEM_ADMIN']);
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/demo_scope.php';

try {
    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);
    $currentUser = getCurrentSrmsUser();
    if ($currentUser === null) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Authentication is required.']);
        exit();
    }
    $roles = $currentUser['roles'];
    $userId = (int) $currentUser['user_id'];
    $hostelIds = null;
    $wardenPortal = $currentUser['active_portal'] === 'HOSTEL_WARDEN';

    if (
        $wardenPortal
        || (!in_array('CHIEF_WARDEN', $roles, true) && !in_array('SYSTEM_ADMIN', $roles, true))
    ) {
        // Hostel Wardens are scoped to WARDEN assignments; Associate Chief Wardens
        // are scoped to ASSISTANT_WARDEN assignments. Neither role gets global access.
        $hostelIds = [];
        $assignmentTypes = [];

        if (in_array('HOSTEL_WARDEN', $roles, true)) {
            $assignmentTypes[] = 'WARDEN';
        }
        if (in_array('ASSOCIATE_CHIEF_WARDEN', $roles, true)) {
            $assignmentTypes[] = 'ASSISTANT_WARDEN';
        }

        if ($currentUser['active_portal'] === 'HOSTEL_WARDEN') {
            $activeHostelId = $currentUser['active_hostel_id'];
            $hostelIds = is_int($activeHostelId) ? [$activeHostelId] : [];
        } elseif ($assignmentTypes !== []) {
            $typePlaceholders = [];
            $assignmentParams = [':user_id' => $userId];
            foreach ($assignmentTypes as $index => $assignmentType) {
                $placeholder = ':assignment_type_' . $index;
                $typePlaceholders[] = $placeholder;
                $assignmentParams[$placeholder] = $assignmentType;
            }

            $statement = $pdo->prepare(
                "SELECT DISTINCT wa.hostel_id
                 FROM warden_assignments wa
                 INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
                 WHERE sp.user_id = :user_id
                   AND wa.assignment_type IN (" . implode(', ', $typePlaceholders) . ")
                   AND wa.status = 'ACTIVE'
                   AND wa.start_date <= CURRENT_DATE
                   AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)"
            );
            $statement->execute($assignmentParams);
            $hostelIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        }

        $hostelIds = array_values(array_unique($hostelIds));
        if ($hostelIds === []) {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'No active hostel assignment is configured for this account.',
            ]);
            exit();
        }
    }
    if (SRMS_DEMO_SCOPE_ENABLED) {
        $hostelIds = $hostelIds === null
            ? srmsDemoHostelIds()
            : srmsDemoVisibleHostelIds($hostelIds);
        if ($hostelIds === []) {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'No approved demo hostel is assigned to this account.',
            ]);
            exit();
        }
    }

    $scopeSql = '';
    $scopeParams = [];
    if ($hostelIds !== null) {
        $placeholders = [];
        foreach ($hostelIds as $index => $hostelId) {
            $placeholder = ':hostel_' . $index;
            $placeholders[] = $placeholder;
            $scopeParams[$placeholder] = $hostelId;
        }
        $scopeSql = ' WHERE h.hostel_id IN (' . implode(', ', $placeholders) . ')';
    }
    $universityScope = $hostelIds === null;

    $hostelStatement = $pdo->prepare(
        "SELECT h.hostel_id, h.hostel_code, h.hostel_name, h.hostel_type,
                h.total_capacity, h.status,
                COALESCE(o.total_rooms, 0) AS total_rooms,
                COALESCE(o.occupied_rooms, 0) AS occupied_rooms,
                COALESCE(o.available_rooms, 0) AS available_rooms,
                COALESCE(o.current_occupancy, 0) AS current_occupancy,
                w.warden_name
         FROM hostels h
         LEFT JOIN (
             SELECT hostel_id,
                    COUNT(*) AS total_rooms,
                    SUM(occupied_count > 0) AS occupied_rooms,
                    SUM(available_capacity > 0) AS available_rooms,
                    SUM(occupied_count) AS current_occupancy
             FROM v_room_occupancy
             GROUP BY hostel_id
         ) o ON o.hostel_id = h.hostel_id
         LEFT JOIN (
             SELECT wa.hostel_id,
                    GROUP_CONCAT(DISTINCT TRIM(CONCAT_WS(' ', sp.first_name, sp.middle_name, sp.last_name))
                                 ORDER BY sp.last_name SEPARATOR ', ') AS warden_name
             FROM warden_assignments wa
             INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
             WHERE wa.status = 'ACTIVE'
               AND wa.start_date <= CURRENT_DATE
               AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)
             GROUP BY wa.hostel_id
         ) w ON w.hostel_id = h.hostel_id" . $scopeSql . '
         ORDER BY h.hostel_name'
    );
    $hostelStatement->execute($scopeParams);
    $hostels = $hostelStatement->fetchAll();

    $hostelIds = array_map(static fn (array $hostel): int => (int) $hostel['hostel_id'], $hostels);
    $hostelPlaceholders = [];
    $params = [];
    foreach ($hostelIds as $index => $hostelId) {
        $placeholder = ':hostel_' . $index;
        $hostelPlaceholders[] = $placeholder;
        $params[$placeholder] = $hostelId;
    }
    $inHostels = $hostelPlaceholders === [] ? 'IN (NULL)' : 'IN (' . implode(', ', $hostelPlaceholders) . ')';

    $applicationStatement = $pdo->prepare(
        "SELECT a.application_id, a.student_id, s.registration_no,
                CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                a.preferred_hostel_id, h.hostel_name AS preferred_hostel_name,
                a.application_date, a.reason, a.status
         FROM hostel_applications a
         INNER JOIN students s ON s.student_id = a.student_id
         LEFT JOIN hostels h ON h.hostel_id = a.preferred_hostel_id
         WHERE a.status = 'PENDING'
           AND a.preferred_hostel_id {$inHostels}
         ORDER BY a.application_date ASC
         LIMIT 8"
    );
    $applicationStatement->execute($params);
    $pendingApplications = $applicationStatement->fetchAll();
    $pendingApplicationCountStatement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM hostel_applications
         WHERE status = 'PENDING'
           AND preferred_hostel_id {$inHostels}"
    );
    $pendingApplicationCountStatement->execute($params);
    $pendingApplicationCount = (int) $pendingApplicationCountStatement->fetchColumn();

    $complaintStatement = $pdo->prepare(
        "SELECT c.complaint_id, c.student_id, s.registration_no,
                CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                c.hostel_id, h.hostel_name, c.complaint_type, c.subject,
                c.description, c.complaint_date, c.status
         FROM complaints c
         INNER JOIN students s ON s.student_id = c.student_id
         INNER JOIN hostels h ON h.hostel_id = c.hostel_id
         WHERE c.hostel_id {$inHostels}
           AND c.status IN ('OPEN', 'ASSIGNED', 'IN_PROGRESS')
         ORDER BY c.complaint_date DESC
         LIMIT 8"
    );
    $complaintStatement->execute($params);
    $activeComplaints = $complaintStatement->fetchAll();
    $activeComplaintCountStatement = $pdo->prepare(
        "SELECT COUNT(*)
         FROM complaints
         WHERE hostel_id {$inHostels}
           AND status IN ('OPEN', 'ASSIGNED', 'IN_PROGRESS')"
    );
    $activeComplaintCountStatement->execute($params);
    $activeComplaintCount = (int) $activeComplaintCountStatement->fetchColumn();

    $applicationTrendStatement = $pdo->prepare(
        "SELECT DATE_FORMAT(a.application_date, '%Y-%m') AS month, COUNT(*) AS application_count
         FROM hostel_applications a
         WHERE a.preferred_hostel_id {$inHostels}
           AND a.application_date >= DATE_FORMAT(DATE_SUB(CURRENT_DATE, INTERVAL 5 MONTH), '%Y-%m-01')
         GROUP BY DATE_FORMAT(a.application_date, '%Y-%m')
         ORDER BY month"
    );
    $applicationTrendStatement->execute($params);
    $applicationCounts = [];
    foreach ($applicationTrendStatement->fetchAll() as $row) {
        $applicationCounts[$row['month']] = (int) $row['application_count'];
    }
    $applicationTrend = [];
    $month = new DateTimeImmutable('first day of this month');
    for ($offset = 5; $offset >= 0; $offset--) {
        $date = $month->modify("-{$offset} months");
        $key = $date->format('Y-m');
        $applicationTrend[] = [
            'month' => $date->format('M'),
            'count' => $applicationCounts[$key] ?? 0,
        ];
    }

    $complaintStatusStatement = $pdo->prepare(
        "SELECT status, COUNT(*) AS complaint_count
         FROM complaints
         WHERE hostel_id {$inHostels}
         GROUP BY status
         ORDER BY status"
    );
    $complaintStatusStatement->execute($params);
    $complaintStatuses = $complaintStatusStatement->fetchAll();

    $attendanceStatement = $pdo->prepare(
        "SELECT ha.attendance_status, COUNT(DISTINCT ha.attendance_id) AS student_count
         FROM hostel_attendance ha
         INNER JOIN room_allocations ra
           ON ra.student_id = ha.student_id AND ra.allocation_status = 'ACTIVE'
         WHERE ha.attendance_date = CURRENT_DATE
           AND ra.hostel_id {$inHostels}
         GROUP BY ha.attendance_status
         ORDER BY ha.attendance_status"
    );
    $attendanceStatement->execute($params);
    $todayAttendance = $attendanceStatement->fetchAll();

    $allocationStatement = $pdo->prepare(
        "SELECT allocation_id, student_id, registration_no, student_name,
                hostel_id, hostel_name, room_number, allocation_start_date
         FROM v_current_student_allocations
         WHERE hostel_id {$inHostels}
         ORDER BY allocation_start_date DESC
         LIMIT 8"
    );
    $allocationStatement->execute($params);
    $recentAllocations = $allocationStatement->fetchAll();

    foreach ($hostels as &$hostel) {
        foreach (['hostel_id', 'total_capacity', 'total_rooms', 'occupied_rooms', 'available_rooms', 'current_occupancy'] as $field) {
            $hostel[$field] = (int) $hostel[$field];
        }
    }
    unset($hostel);
    foreach ($complaintStatuses as &$status) {
        $status['complaint_count'] = (int) $status['complaint_count'];
    }
    unset($status);
    foreach ($todayAttendance as &$attendance) {
        $attendance['student_count'] = (int) $attendance['student_count'];
    }
    unset($attendance);
    foreach ($recentAllocations as &$allocation) {
        $allocation['allocation_id'] = (int) $allocation['allocation_id'];
        $allocation['student_id'] = (int) $allocation['student_id'];
        $allocation['hostel_id'] = (int) $allocation['hostel_id'];
    }
    unset($allocation);

    $summary = [
        'total_hostels' => count($hostels),
        'total_boarders' => array_sum(array_column($hostels, 'current_occupancy')),
        'occupied_rooms' => array_sum(array_column($hostels, 'occupied_rooms')),
        'available_rooms' => array_sum(array_column($hostels, 'available_rooms')),
        'pending_applications' => $pendingApplicationCount,
        'active_complaints' => $activeComplaintCount,
    ];

    echo json_encode([
        'status' => 'success',
        'data' => [
            'summary' => $summary,
            'hostels' => $hostels,
            'pending_applications' => $pendingApplications,
            'active_complaints' => $activeComplaints,
            'application_trend' => $applicationTrend,
            'complaint_statuses' => $complaintStatuses,
            'today_attendance' => $todayAttendance,
            'recent_allocations' => $recentAllocations,
            'scope' => $universityScope ? 'university' : 'assigned_hostels',
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS hostel operations dashboard failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load hostel operations data from the database.',
    ]);
}
