<?php
/**
 * GET /api/hostel/fees.php  — list fees and payments for authenticated student or admin
 */
declare(strict_types=1);
require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';

srmsSendCorsHeaders();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit(); }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    srmsSessionJson(['success'=>false,'message'=>'Method not allowed.'], 405);
}

requireAnySrmsRole(['STUDENT','PARENT','HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN',
                    'CHIEF_WARDEN','SYSTEM_ADMIN','REGISTRAR','VICE_CHANCELLOR']);
$user  = getCurrentSrmsUser();
$roles = $user['roles'];

try {
    $pdo    = getDatabaseConnection();
    $where  = ['1=1'];
    $params = [];

    if (in_array('PARENT', $roles, true)) {
        $scope = srmsLoadAllocationScope($pdo, $user);
        if ($scope['access'] === 'denied') {
            srmsSessionJson(['success'=>false,'message'=>$scope['message']], 403);
        }
        $where[] = srmsIdScopePredicate('f.student_id', $scope['student_ids'], 'parent_student_', $params);
    }

    if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $roles) !== []) {
        $scope = srmsLoadAllocationScope($pdo, $user);
        if ($scope['access'] === 'denied') {
            srmsSessionJson(['success'=>false,'message'=>$scope['message']], 403);
        }
        if ($scope['access'] === 'scoped') {
            $where[] = 'f.student_id IN (
                SELECT ra.student_id
                FROM room_allocations ra
                WHERE ra.allocation_status = \'ACTIVE\'
                  AND ' . srmsIdScopePredicate('ra.hostel_id', $scope['hostel_ids'], 'warden_hostel_', $params) . '
            )';
        }
    }

    // Students only see their own
    if (in_array('STUDENT', $roles) && !array_intersect(['CHIEF_WARDEN','SYSTEM_ADMIN','HOSTEL_WARDEN','REGISTRAR'], $roles)) {
        $stmtS = $pdo->prepare("SELECT student_id FROM students WHERE user_id=:uid LIMIT 1");
        $stmtS->execute([':uid' => $user['user_id']]);
        $st = $stmtS->fetch();
        if (!$st) { srmsSessionJson(['success'=>false,'message'=>'No student profile linked.'], 403); }
        $where[]        = 'f.student_id = :sid';
        $params[':sid'] = (int)$st['student_id'];
    }

    $yearFilter = $_GET['academic_year'] ?? '';
    if ($yearFilter) { $where[] = 'f.academic_year = :yr'; $params[':yr'] = $yearFilter; }

    $sql = "SELECT f.fee_id, f.student_id, f.fee_type, f.academic_year, f.description,
                   f.amount, f.due_date, f.status,
                   CONCAT(s.first_name, ' ', s.last_name) AS student_name, s.roll_no,
                   COALESCE(SUM(p.amount),0) AS amount_paid,
                   (f.amount - COALESCE(SUM(p.amount),0)) AS amount_due
            FROM fees f
            JOIN students s ON s.student_id = f.student_id
            LEFT JOIN payments p ON p.fee_id = f.fee_id AND p.status = 'SUCCESS'
            WHERE " . implode(' AND ', $where) . "
            GROUP BY f.fee_id
            ORDER BY f.due_date ASC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $fees = $stmt->fetchAll();

    $totals = [
        'total'   => array_sum(array_column($fees, 'amount')),
        'paid'    => array_sum(array_column($fees, 'amount_paid')),
        'due'     => array_sum(array_column($fees, 'amount_due')),
        'pending_count' => count(array_filter($fees, fn($f) => in_array($f['status'],['PENDING','PARTIAL']))),
    ];

    srmsSessionJson(['success'=>true,'data'=>$fees,'fees'=>$fees,'totals'=>$totals]);
} catch (Throwable $e) {
    srmsSessionJson(['success'=>false,'message'=>'Failed to load fees.'], 500);
}
