<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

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

require_once __DIR__ . '/../../middleware/session.php';
requireAnySrmsRole(['PREFECT', 'FLOOR_SECRETARY']);
require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();
    $userId = (int) ($_SESSION['user_id'] ?? 0);
    $roles = $_SESSION['roles'] ?? [];
    $assignments = [];

    if (in_array('PREFECT', $roles, true)) {
        $statement = $pdo->prepare(
            "SELECT f.floor_id, f.floor_name, f.floor_number,
                    block.block_id, block.block_name,
                    hostel.hostel_id, hostel.hostel_name,
                    'PREFECT' AS assignment_role
             FROM prefect_assignments assignment
             INNER JOIN staff_profiles staff ON staff.staff_id = assignment.staff_id
             INNER JOIN floors f ON f.floor_id = assignment.floor_id
             INNER JOIN blocks block ON block.block_id = f.block_id
             INNER JOIN hostels hostel ON hostel.hostel_id = block.hostel_id
             WHERE staff.user_id = :user_id
               AND assignment.status = 'ACTIVE'
               AND assignment.start_date <= CURRENT_DATE
               AND (assignment.end_date IS NULL OR assignment.end_date >= CURRENT_DATE)"
        );
        $statement->execute([':user_id' => $userId]);
        $assignments = array_merge($assignments, $statement->fetchAll());
    }

    if (in_array('FLOOR_SECRETARY', $roles, true)) {
        $statement = $pdo->prepare(
            "SELECT f.floor_id, f.floor_name, f.floor_number,
                    block.block_id, block.block_name,
                    hostel.hostel_id, hostel.hostel_name,
                    'FLOOR_SECRETARY' AS assignment_role
             FROM floor_secretary_assignments assignment
             INNER JOIN staff_profiles staff ON staff.staff_id = assignment.staff_id
             INNER JOIN floors f ON f.floor_id = assignment.floor_id
             INNER JOIN blocks block ON block.block_id = f.block_id
             INNER JOIN hostels hostel ON hostel.hostel_id = block.hostel_id
             WHERE staff.user_id = :user_id
               AND assignment.status = 'ACTIVE'
               AND assignment.start_date <= CURRENT_DATE
               AND (assignment.end_date IS NULL OR assignment.end_date >= CURRENT_DATE)"
        );
        $statement->execute([':user_id' => $userId]);
        $assignments = array_merge($assignments, $statement->fetchAll());
    }

    $assignmentsByFloor = [];
    foreach ($assignments as $assignment) {
        $assignmentsByFloor[(int) $assignment['floor_id']] = $assignment;
    }
    $assignments = array_values($assignmentsByFloor);

    if ($assignments === []) {
        http_response_code(403);
        echo json_encode([
            'status' => 'error',
            'message' => 'No active floor assignment is configured for this account.',
        ]);
        exit();
    }

    $floorIds = array_map(static fn (array $assignment): int => (int) $assignment['floor_id'], $assignments);
    $placeholders = implode(', ', array_fill(0, count($floorIds), '?'));

    $floorStatement = $pdo->prepare(
        "SELECT occupancy.floor_id,
                occupancy.floor_name,
                occupancy.block_id,
                occupancy.block_name,
                occupancy.hostel_id,
                occupancy.hostel_name,
                COUNT(*) AS room_count,
                SUM(occupancy.capacity) AS total_capacity,
                SUM(occupancy.occupied_count) AS occupied_beds,
                SUM(occupancy.available_capacity) AS available_beds
         FROM v_room_occupancy occupancy
         WHERE occupancy.floor_id IN ({$placeholders})
         GROUP BY occupancy.floor_id, occupancy.floor_name,
                  occupancy.block_id, occupancy.block_name,
                  occupancy.hostel_id, occupancy.hostel_name
         ORDER BY occupancy.hostel_name, occupancy.block_name, occupancy.floor_name"
    );
    $floorStatement->execute($floorIds);
    $floors = $floorStatement->fetchAll();

    $attendanceStatement = $pdo->prepare(
        "SELECT attendance.attendance_status,
                COUNT(DISTINCT attendance.student_id) AS student_count
         FROM hostel_attendance attendance
         INNER JOIN v_current_student_allocations allocation
           ON allocation.student_id = attendance.student_id
         WHERE attendance.attendance_date = CURRENT_DATE
           AND allocation.floor_id IN ({$placeholders})
         GROUP BY attendance.attendance_status
         ORDER BY attendance.attendance_status"
    );
    $attendanceStatement->execute($floorIds);
    $attendance = $attendanceStatement->fetchAll();

    $complaintStatement = $pdo->prepare(
        "SELECT COUNT(DISTINCT complaint.complaint_id)
         FROM complaints complaint
         INNER JOIN v_current_student_allocations allocation
           ON allocation.student_id = complaint.student_id
         WHERE allocation.floor_id IN ({$placeholders})
           AND complaint.status IN ('OPEN', 'ASSIGNED', 'IN_PROGRESS')"
    );
    $complaintStatement->execute($floorIds);
    $openComplaints = (int) $complaintStatement->fetchColumn();

    foreach ($floors as &$floor) {
        $floor['floor_id'] = (int) $floor['floor_id'];
        $floor['block_id'] = (int) $floor['block_id'];
        $floor['hostel_id'] = (int) $floor['hostel_id'];
        $floor['room_count'] = (int) $floor['room_count'];
        $floor['total_capacity'] = (int) $floor['total_capacity'];
        $floor['occupied_beds'] = (int) $floor['occupied_beds'];
        $floor['available_beds'] = (int) $floor['available_beds'];
    }
    unset($floor);
    foreach ($attendance as &$row) {
        $row['student_count'] = (int) $row['student_count'];
    }
    unset($row);

    $summary = [
        'assigned_floors' => count($assignments),
        'room_count' => 0,
        'total_capacity' => 0,
        'occupied_beds' => 0,
        'available_beds' => 0,
        'students_recorded_today' => 0,
        'open_complaints' => $openComplaints,
    ];
    foreach ($floors as $floor) {
        $summary['room_count'] += $floor['room_count'];
        $summary['total_capacity'] += $floor['total_capacity'];
        $summary['occupied_beds'] += $floor['occupied_beds'];
        $summary['available_beds'] += $floor['available_beds'];
    }
    foreach ($attendance as $row) {
        $summary['students_recorded_today'] += $row['student_count'];
    }

    echo json_encode([
        'status' => 'success',
        'data' => [
            'summary' => $summary,
            'floors' => $floors,
            'today_attendance' => $attendance,
            'scope' => 'assigned_floors',
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS representative dashboard failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load representative dashboard data from the database.',
    ]);
}
