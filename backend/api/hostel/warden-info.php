<?php
/**
 * GET /api/hostel/warden-info.php
 * Returns the hostel assignment details for the authenticated warden/associate-warden.
 * Allowed roles: HOSTEL_WARDEN, ASSOCIATE_CHIEF_WARDEN, CHIEF_WARDEN, SYSTEM_ADMIN
 */
declare(strict_types=1);
require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/warden_hostel_scope.php';

srmsSendCorsHeaders();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit(); }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

requireAnySrmsRole(['HOSTEL_WARDEN', 'ASSOCIATE_CHIEF_WARDEN', 'CHIEF_WARDEN', 'SYSTEM_ADMIN']);
$user = getCurrentSrmsUser();

try {
    $pdo = getDatabaseConnection();

    // Find the staff_profile for the current user
    $stmtSp = $pdo->prepare(
        "SELECT sp.staff_id, sp.employee_code, sp.designation,
                sp.department_id, sp.first_name, sp.middle_name, sp.last_name
         FROM staff_profiles sp
         WHERE sp.user_id = :uid
           AND sp.status = 'ACTIVE'
         LIMIT 1"
    );
    $stmtSp->execute([':uid' => $user['user_id']]);
    $staffRow = $stmtSp->fetch(PDO::FETCH_ASSOC);

    if (!$staffRow) {
        // No staff profile linked — return empty assignment
        echo json_encode([
            'success' => true,
            'data'    => null,
            'message' => 'No staff profile linked to this account.'
        ]);
        exit();
    }

    $staffId = (int) $staffRow['staff_id'];

    // Fetch active warden assignment with hostel details
    $assignmentParams = [':staff_id' => $staffId];
    $selectedHostelCondition = '';
    if ($user['active_portal'] === 'HOSTEL_WARDEN') {
        $selectedHostelCondition = ' AND wa.hostel_id = :hostel_id
                                     AND wa.assignment_type = \'WARDEN\'';
        $assignmentParams[':hostel_id'] = $user['active_hostel_id'];
    }

    $stmt = $pdo->prepare(
        'SELECT
            wa.assignment_id,
            wa.hostel_id,
            wa.assignment_type,
            wa.start_date,
            wa.end_date,
            wa.status,
            wa.remarks,
            h.hostel_name,
            h.hostel_code,
            h.hostel_type,
            COALESCE(NULLIF(h.total_capacity, 0), (
                SELECT COALESCE(SUM(room.capacity), 0)
                FROM blocks block
                INNER JOIN floors floor ON floor.block_id = block.block_id AND floor.status = \'ACTIVE\'
                INNER JOIN rooms room ON room.floor_id = floor.floor_id AND room.status = \'AVAILABLE\'
                WHERE block.hostel_id = h.hostel_id AND block.status = \'ACTIVE\'
            )) AS total_capacity,
            CONCAT_WS(\' \', sp.first_name, sp.middle_name, sp.last_name) AS warden_name,
            sp.employee_code,
            sp.designation,
            d.department_id,
            d.department_name,
            CASE WHEN sp.employee_code LIKE \'DEMO-%\' THEN 1 ELSE 0 END AS is_demo_record,
            (SELECT COALESCE(SUM(occupancy.occupied_count), 0)
             FROM v_room_occupancy occupancy
             WHERE occupancy.hostel_id = wa.hostel_id) AS current_occupancy,
            (SELECT COUNT(*)
             FROM v_room_occupancy occupancy
             WHERE occupancy.hostel_id = wa.hostel_id) AS total_rooms,
            (SELECT COALESCE(SUM(occupancy.available_capacity > 0), 0)
             FROM v_room_occupancy occupancy
             WHERE occupancy.hostel_id = wa.hostel_id) AS available_rooms,
            h.address,
            h.status AS hostel_status
         FROM warden_assignments wa
         JOIN hostels h ON wa.hostel_id = h.hostel_id
         JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
         LEFT JOIN departments d ON d.department_id = sp.department_id
         WHERE wa.staff_id = :staff_id
           AND wa.status = \'ACTIVE\'
           AND wa.start_date <= CURRENT_DATE
           AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)
           AND h.status = \'ACTIVE\'
           ' . $selectedHostelCondition . '
         ORDER BY wa.assignment_id DESC
         LIMIT 1'
    );
    $stmt->execute($assignmentParams);
    $assignment = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($assignment) {
        $hostelCodesStatement = $pdo->prepare(
            "SELECT DISTINCT h.hostel_code
             FROM warden_assignments active_assignment
             INNER JOIN hostels h ON h.hostel_id = active_assignment.hostel_id
             WHERE active_assignment.staff_id = :staff_id
               AND active_assignment.assignment_type = 'WARDEN'
               AND active_assignment.status = 'ACTIVE'
               AND active_assignment.start_date <= CURRENT_DATE
               AND (active_assignment.end_date IS NULL
                    OR active_assignment.end_date >= CURRENT_DATE)
               AND h.status = 'ACTIVE'
             ORDER BY h.hostel_code"
        );
        $hostelCodesStatement->execute([':staff_id' => $staffId]);
        $assignment['assigned_hostel_codes'] = array_map(
            'strval',
            $hostelCodesStatement->fetchAll(PDO::FETCH_COLUMN),
        );
        $assignment['hostel_id']       = (int) $assignment['hostel_id'];
        $assignment['assignment_id']   = (int) $assignment['assignment_id'];
        $assignment['is_demo_record'] = (bool) $assignment['is_demo_record'];
        $assignment['department_id'] = $assignment['department_id'] === null
            ? null
            : (int) $assignment['department_id'];
        $assignment['department_abbreviation'] = match ($assignment['department_id']) {
            5 => 'CSWS',
            9 => 'CSPES',
            default => null,
        };
        $assignment['department_display_name'] = $assignment['department_id'] === 5
            ? 'Centre for Social Work and Studies'
            : $assignment['department_name'];
        $assignment['total_capacity']  = (int) ($assignment['total_capacity'] ?? 0);
        $assignment['current_occupancy'] = (int) ($assignment['current_occupancy'] ?? 0);
        $assignment['total_rooms'] = (int) ($assignment['total_rooms'] ?? 0);
        $assignment['available_rooms'] = (int) ($assignment['available_rooms'] ?? 0);
        $assignment['occupancy_rate'] = $assignment['total_capacity'] > 0
            ? round(($assignment['current_occupancy'] / $assignment['total_capacity']) * 100, 2)
            : null;
        $assignment['hostel_name'] = srmsCleanHostelDisplayName(
            (string) $assignment['hostel_code'],
            (string) $assignment['hostel_name'],
        );
    }

    echo json_encode([
        'success' => true,
        'data'    => $assignment ?: null
    ]);

} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
