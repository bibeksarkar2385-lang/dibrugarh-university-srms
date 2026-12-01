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

requireSrmsRole('SYSTEM_ADMIN');
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';

try {
    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);
    $demoHostelIds = SRMS_DEMO_SCOPE_ENABLED ? srmsDemoHostelIds() : [];

    $boarderParams = [];
    $boarderScope = SRMS_DEMO_SCOPE_ENABLED
        ? ' AND ' . srmsIdScopePredicate(
            'ra.hostel_id',
            $demoHostelIds,
            'admin_boarder_hostel_',
            $boarderParams,
        )
        : '';
    $boarderJoin = SRMS_DEMO_SCOPE_ENABLED
        ? ' INNER JOIN hostels h ON h.hostel_id = ra.hostel_id'
        : '';
    $summaryStatement = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM users) AS total_users,
            (SELECT COUNT(*) FROM users WHERE is_active = 1) AS active_accounts,
            (SELECT COUNT(*) FROM users WHERE is_active = 0) AS inactive_accounts,
            (SELECT COUNT(*) FROM roles) AS total_roles,
            (SELECT COUNT(*) FROM departments) AS total_departments,
            (SELECT COUNT(DISTINCT ra.student_id)
                FROM room_allocations ra
                INNER JOIN students s ON s.student_id = ra.student_id
                {$boarderJoin}
                WHERE ra.allocation_status = 'ACTIVE'
                  AND s.student_status = 'ACTIVE'{$boarderScope}) AS active_hostel_boarders"
    );
    $summaryStatement->execute($boarderParams);
    $summary = $summaryStatement->fetch();

    $roleDistribution = $pdo->query(
        "SELECT r.role_name, COUNT(DISTINCT ur.user_id) AS user_count
         FROM roles r
         LEFT JOIN user_roles ur ON ur.role_id = r.role_id
         GROUP BY r.role_id, r.role_name
         ORDER BY user_count DESC, r.role_name"
    )->fetchAll();

    $registrationRows = $pdo->query(
        "SELECT DATE_FORMAT(created_at, '%Y-%m') AS month, COUNT(*) AS user_count
         FROM users
         WHERE created_at >= DATE_FORMAT(DATE_SUB(CURRENT_DATE, INTERVAL 5 MONTH), '%Y-%m-01')
         GROUP BY DATE_FORMAT(created_at, '%Y-%m')
         ORDER BY month"
    )->fetchAll();
    $registrationCounts = [];
    foreach ($registrationRows as $row) {
        $registrationCounts[$row['month']] = (int) $row['user_count'];
    }
    $registrationTrend = [];
    $month = new DateTimeImmutable('first day of this month');
    for ($offset = 5; $offset >= 0; $offset--) {
        $date = $month->modify("-{$offset} months");
        $key = $date->format('Y-m');
        $registrationTrend[] = [
            'month' => $date->format('M'),
            'count' => $registrationCounts[$key] ?? 0,
        ];
    }

    $activityByModule = $pdo->query(
        "SELECT module, COUNT(*) AS activity_count
         FROM audit_logs
         WHERE created_at >= DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 30 DAY)
         GROUP BY module
         ORDER BY activity_count DESC, module
         LIMIT 8"
    )->fetchAll();

    $recentActivity = $pdo->query(
        "SELECT a.audit_id, a.action, a.module, a.table_name, a.record_id,
                a.ip_address, a.created_at, u.username,
                GROUP_CONCAT(DISTINCT r.role_name ORDER BY r.role_name SEPARATOR ', ') AS roles
         FROM audit_logs a
         LEFT JOIN users u ON u.user_id = a.user_id
         LEFT JOIN user_roles ur ON ur.user_id = u.user_id
         LEFT JOIN roles r ON r.role_id = ur.role_id
         GROUP BY a.audit_id, a.action, a.module, a.table_name, a.record_id,
                  a.ip_address, a.created_at, u.username
         ORDER BY a.created_at DESC
         LIMIT 8"
    )->fetchAll();

    $databaseInfo = $pdo->query('SELECT DATABASE() AS database_name, VERSION() AS mysql_version')->fetch();

    // Staging counts
    $stagingCounts = $pdo->query(
        "SELECT COUNT(*) AS total_staged,
                SUM(CASE WHEN s.student_id IS NOT NULL THEN 1 ELSE 0 END) AS imported_count,
                SUM(CASE WHEN s.student_id IS NULL THEN 1 ELSE 0 END) AS pending_count,
                SUM(CASE WHEN p.program_id IS NOT NULL THEN 1 ELSE 0 END) AS valid_count,
                SUM(CASE WHEN p.program_id IS NULL THEN 1 ELSE 0 END) AS invalid_count
         FROM student_import_staging sis
         LEFT JOIN students s ON s.email = sis.email
         LEFT JOIN programs p ON p.program_code = sis.course_code"
    )->fetch();

    // Hostel and room counts
    if (SRMS_DEMO_SCOPE_ENABLED) {
        $hostelCounts = count(srmsDemoHostelChoices($demoHostelIds));
        $roomParams = [];
        $roomScope = srmsIdScopePredicate(
            'b.hostel_id',
            $demoHostelIds,
            'admin_room_hostel_',
            $roomParams,
        );
        $roomStatement = $pdo->prepare(
            "SELECT COUNT(DISTINCT r.room_id)
             FROM rooms r
             INNER JOIN floors f ON f.floor_id = r.floor_id
             INNER JOIN blocks b ON b.block_id = f.block_id
             WHERE {$roomScope}"
        );
        $roomStatement->execute($roomParams);
        $roomCounts = $roomStatement->fetchColumn();

        $allocationParams = [];
        $allocationScope = srmsIdScopePredicate(
            'hostel_id',
            $demoHostelIds,
            'admin_allocation_hostel_',
            $allocationParams,
        );
        $allocationStatement = $pdo->prepare(
            "SELECT COUNT(*)
             FROM room_allocations
             WHERE allocation_status = 'ACTIVE'
               AND {$allocationScope}"
        );
        $allocationStatement->execute($allocationParams);
        $allocationCounts = $allocationStatement->fetchColumn();
    } else {
        $hostelCounts = $pdo->query(
            "SELECT COUNT(*) AS total_hostels FROM hostels WHERE status = 'ACTIVE'"
        )->fetchColumn();

        $roomCounts = $pdo->query(
            "SELECT COUNT(*) AS total_rooms FROM rooms"
        )->fetchColumn();

        $allocationCounts = $pdo->query(
            "SELECT COUNT(*) AS current_allocations FROM room_allocations WHERE allocation_status = 'ACTIVE'"
        )->fetchColumn();
    }

    // Academic attendance module counts
    $attendanceCounts = $pdo->query(
        "SELECT
            (SELECT COUNT(*) FROM papers WHERE status = 'ACTIVE') AS total_papers,
            (SELECT COUNT(*) FROM teaching_assignments WHERE status = 'ACTIVE') AS active_assignments,
            (SELECT COUNT(*) FROM paper_enrolments WHERE status = 'ACTIVE') AS active_enrolments,
            (SELECT COUNT(*) FROM class_sessions) AS total_sessions,
            (SELECT COUNT(*) FROM class_attendance) AS total_attendance_records,
            (SELECT COUNT(DISTINCT staff_id) FROM teaching_assignments WHERE status = 'ACTIVE') AS active_faculty"
    )->fetch();

    // Phase 6 — operational counts
    $operationalParams = [];
    $gateOpenScope = SRMS_DEMO_SCOPE_ENABLED
        ? ' AND ' . srmsIdScopePredicate(
            'hostel_id',
            $demoHostelIds,
            'admin_gate_open_hostel_',
            $operationalParams,
        )
        : '';
    $gateTodayScope = SRMS_DEMO_SCOPE_ENABLED
        ? ' AND ' . srmsIdScopePredicate(
            'hostel_id',
            $demoHostelIds,
            'admin_gate_today_hostel_',
            $operationalParams,
        )
        : '';
    $complaintOpenScope = SRMS_DEMO_SCOPE_ENABLED
        ? ' AND ' . srmsIdScopePredicate(
            'hostel_id',
            $demoHostelIds,
            'admin_complaint_open_hostel_',
            $operationalParams,
        )
        : '';
    $complaintResolvedScope = SRMS_DEMO_SCOPE_ENABLED
        ? ' AND ' . srmsIdScopePredicate(
            'hostel_id',
            $demoHostelIds,
            'admin_complaint_resolved_hostel_',
            $operationalParams,
        )
        : '';
    $operationalStatement = $pdo->prepare(
        "SELECT
            (SELECT COUNT(*) FROM gate_entry_exit WHERE status IN ('INSIDE','OUTSIDE'){$gateOpenScope}) AS open_gate_logs,
            (SELECT COUNT(*) FROM gate_entry_exit WHERE DATE(created_at)=CURDATE(){$gateTodayScope}) AS gate_logs_today,
            (SELECT COUNT(*) FROM leave_requests WHERE status='PENDING') AS pending_leaves,
            (SELECT COUNT(*) FROM leave_requests WHERE status='APPROVED' AND end_date >= CURDATE()) AS active_leaves,
            (SELECT COUNT(*) FROM complaints WHERE status IN ('OPEN','ASSIGNED','IN_PROGRESS'){$complaintOpenScope}) AS open_complaints,
            (SELECT COUNT(*) FROM complaints WHERE status='RESOLVED'{$complaintResolvedScope}) AS resolved_complaints,
            (SELECT COUNT(*) FROM notices WHERE status='PUBLISHED') AS published_notices,
            (SELECT COUNT(*) FROM fees WHERE status IN ('PENDING','PARTIAL')) AS outstanding_fees,
            (SELECT COUNT(*) FROM hostel_attendance WHERE attendance_date=CURDATE()) AS attendance_today"
    );
    $operationalStatement->execute($operationalParams);
    $operationalCounts = $operationalStatement->fetch();

    foreach ($summary as $key => $value) {
        $summary[$key] = (int) $value;
    }
    foreach ($roleDistribution as &$role) {
        $role['user_count'] = (int) $role['user_count'];
    }
    unset($role);
    foreach ($activityByModule as &$activity) {
        $activity['activity_count'] = (int) $activity['activity_count'];
    }
    unset($activity);

    echo json_encode([
        'status' => 'success',
        'data' => [
            'summary' => $summary,
            'role_distribution' => $roleDistribution,
            'registration_trend' => $registrationTrend,
            'activity_by_module' => $activityByModule,
            'recent_activity' => $recentActivity,
            'system' => [
                'database_name' => $databaseInfo['database_name'],
                'mysql_version' => $databaseInfo['mysql_version'],
                'session_active' => session_status() === PHP_SESSION_ACTIVE,
            ],
            'staging' => [
                'total_staged' => (int)($stagingCounts['total_staged'] ?? 0),
                'imported_count' => (int)($stagingCounts['imported_count'] ?? 0),
                'pending_count' => (int)($stagingCounts['pending_count'] ?? 0),
                'valid_count' => (int)($stagingCounts['valid_count'] ?? 0),
                'invalid_count' => (int)($stagingCounts['invalid_count'] ?? 0),
            ],
            'infrastructure' => [
                'total_hostels' => (int)$hostelCounts,
                'total_rooms' => (int)$roomCounts,
                'current_allocations' => (int)$allocationCounts,
            ],
            'attendance' => [
                'total_papers' => (int)($attendanceCounts['total_papers'] ?? 0),
                'active_assignments' => (int)($attendanceCounts['active_assignments'] ?? 0),
                'active_enrolments' => (int)($attendanceCounts['active_enrolments'] ?? 0),
                'total_sessions' => (int)($attendanceCounts['total_sessions'] ?? 0),
                'total_attendance_records' => (int)($attendanceCounts['total_attendance_records'] ?? 0),
                'active_faculty' => (int)($attendanceCounts['active_faculty'] ?? 0),
            ],
            'operational' => [
                'open_gate_logs'       => (int)($operationalCounts['open_gate_logs']       ?? 0),
                'gate_logs_today'      => (int)($operationalCounts['gate_logs_today']       ?? 0),
                'pending_leaves'       => (int)($operationalCounts['pending_leaves']        ?? 0),
                'active_leaves'        => (int)($operationalCounts['active_leaves']         ?? 0),
                'open_complaints'      => (int)($operationalCounts['open_complaints']       ?? 0),
                'resolved_complaints'  => (int)($operationalCounts['resolved_complaints']   ?? 0),
                'published_notices'    => (int)($operationalCounts['published_notices']     ?? 0),
                'outstanding_fees'     => (int)($operationalCounts['outstanding_fees']      ?? 0),
            ],
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS admin overview failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load System Administrator data from the database.',
    ]);
}
