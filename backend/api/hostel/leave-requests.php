<?php
/**
 * GET  /api/hostel/leave-requests.php  — list leave requests
 * POST /api/hostel/leave-requests.php  — submit new leave (student) or update status (warden)
 *
 * POST body for student:
 *   { action:"SUBMIT", start_date:"YYYY-MM-DD", end_date:"YYYY-MM-DD", reason:"..." }
 * POST body for warden/admin:
 *   { action:"APPROVE"|"REJECT", leave_id: int, remarks?: string }
 */
declare(strict_types=1);
require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';

srmsSendCorsHeaders();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit(); }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    requireAnySrmsRole(['STUDENT','HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN',
                        'CHIEF_WARDEN','SYSTEM_ADMIN','PREFECT','FLOOR_SECRETARY','REGISTRAR',
                        'VICE_CHANCELLOR','PARENT']);
    $user = getCurrentSrmsUser();
    try {
        $pdo    = getDatabaseConnection();
        $roles  = $user['roles'];
        $userId = $user['user_id'];

        // Students only see their own requests
        $isStudent = in_array('STUDENT', $roles);
        $where  = ['1=1'];
        $params = [];

        if ($isStudent) {
            // Find student_id linked to this user
            $stmtS = $pdo->prepare("SELECT student_id FROM students WHERE user_id=:uid LIMIT 1");
            $stmtS->execute([':uid' => $userId]);
            $st = $stmtS->fetch();
            if (!$st) { srmsSessionJson(['success'=>false,'message'=>'No student profile linked.'], 403); }
            $where[]             = 'lr.student_id = :sid';
            $params[':sid']      = (int)$st['student_id'];
        }

        if (in_array('PARENT', $roles, true)) {
            $scope = srmsLoadAllocationScope($pdo, $user);
            if ($scope['access'] === 'denied') {
                srmsSessionJson(['success'=>false,'message'=>$scope['message']], 403);
            }
            $where[] = srmsIdScopePredicate('lr.student_id', $scope['student_ids'], 'parent_student_', $params);
        }

        if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $roles) !== []) {
            $scope = srmsLoadAllocationScope($pdo, $user);
            if ($scope['access'] === 'denied') {
                srmsSessionJson(['success'=>false,'message'=>$scope['message']], 403);
            }
            if ($scope['access'] === 'scoped') {
                $where[] = 'lr.student_id IN (
                    SELECT ra.student_id
                    FROM room_allocations ra
                    WHERE ra.allocation_status = \'ACTIVE\'
                      AND ' . srmsIdScopePredicate('ra.hostel_id', $scope['hostel_ids'], 'warden_hostel_', $params) . '
                )';
            }
        }

        $summaryWhere = $where;
        $summaryParams = $params;
        $status = $_GET['status'] ?? '';
        if (!is_string($status)) {
            srmsSessionJson(['success'=>false,'message'=>'Invalid leave status filter.'], 400);
        }
        if ($status !== '') {
            $status = strtoupper($status);
            if (!in_array($status, ['PENDING', 'APPROVED', 'REJECTED', 'CANCELLED'], true)) {
                srmsSessionJson(['success'=>false,'message'=>'Invalid leave status filter.'], 400);
            }
            $where[] = 'lr.status = :st';
            $params[':st'] = $status;
        }

        $sql = "SELECT lr.leave_id, lr.student_id, lr.start_date, lr.end_date, lr.reason,
                       lr.application_date, lr.status, lr.remarks, lr.approval_date,
                       CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                       s.registration_no, s.roll_no, d.department_name,
                       residence.hostel_id, residence.hostel_name, residence.room_number,
                       CONCAT(ap.first_name,' ',ap.last_name) AS approved_by_name
                FROM leave_requests lr
                JOIN students s ON s.student_id = lr.student_id
                JOIN programs p ON p.program_id = s.program_id
                JOIN departments d ON d.department_id = p.department_id
                LEFT JOIN v_student_residential_status residence ON residence.student_id = s.student_id
                LEFT JOIN staff_profiles ap ON ap.user_id = lr.approved_by
                WHERE " . implode(' AND ', $where) . "
                ORDER BY lr.application_date DESC
                LIMIT 100";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $requests = $stmt->fetchAll();

        // summary counts
        $countStatement = $pdo->prepare("SELECT
            SUM(status='PENDING') AS pending,
            SUM(status='APPROVED') AS approved,
            SUM(status='REJECTED') AS rejected
            FROM leave_requests lr
            WHERE " . implode(' AND ', $summaryWhere));
        $countStatement->execute($summaryParams);
        $cnt = $countStatement->fetch();

        srmsSessionJson([
            'success'  => true,
            'data'     => $requests,
            'requests' => $requests,
            'summary'  => ['pending'=>(int)$cnt['pending'], 'approved'=>(int)$cnt['approved'], 'rejected'=>(int)$cnt['rejected']],
        ]);
    } catch (Throwable $e) {
        srmsSessionJson(['success'=>false,'message'=>'Failed to load leave requests.'], 500);
    }
}

if ($method === 'POST') {
    requireAnySrmsRole(['STUDENT','HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN',
                        'CHIEF_WARDEN','SYSTEM_ADMIN','PREFECT']);
    $user = getCurrentSrmsUser();
    requireSrmsCsrfToken();

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) { srmsSessionJson(['success'=>false,'message'=>'Invalid JSON.'], 400); }

    $action = strtoupper(trim((string)($input['action'] ?? '')));
    $roles  = $user['roles'];

    try {
        $pdo = getDatabaseConnection();

        if ($action === 'SUBMIT') {
            if (!in_array('STUDENT', $roles)) {
                srmsSessionJson(['success'=>false,'message'=>'Only students can submit leave requests.'], 403);
            }
            $stmtS = $pdo->prepare("SELECT student_id FROM students WHERE user_id=:uid LIMIT 1");
            $stmtS->execute([':uid' => $user['user_id']]);
            $st = $stmtS->fetch();
            if (!$st) { srmsSessionJson(['success'=>false,'message'=>'No student profile linked.'], 403); }

            $start  = trim((string)($input['start_date'] ?? ''));
            $end    = trim((string)($input['end_date']   ?? ''));
            $reason = trim((string)($input['reason']     ?? ''));
            if (!$start || !$end || !$reason) {
                srmsSessionJson(['success'=>false,'message'=>'start_date, end_date and reason are required.'], 422);
            }
            $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', $start);
            $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', $end);
            if (
                !$startDate || !$endDate
                || $startDate->format('Y-m-d') !== $start
                || $endDate->format('Y-m-d') !== $end
                || $endDate < $startDate
            ) {
                srmsSessionJson(['success'=>false,'message'=>'Leave dates must be valid and the return date cannot precede departure.'], 422);
            }

            $ins = $pdo->prepare("INSERT INTO leave_requests (student_id, start_date, end_date, reason, status)
                                   VALUES (:sid, :s, :e, :r, 'PENDING')");
            $ins->execute([':sid'=>(int)$st['student_id'],':s'=>$start,':e'=>$end,':r'=>$reason]);
            srmsSessionJson(['success'=>true,'message'=>'Leave request submitted successfully.','leave_id'=>(int)$pdo->lastInsertId()]);

        } elseif (in_array($action, ['APPROVE','REJECT'])) {
            $wardenRoles = ['HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN','CHIEF_WARDEN','SYSTEM_ADMIN'];
            if (array_intersect($wardenRoles, $roles) === []) {
                srmsSessionJson(['success'=>false,'message'=>'Only wardens can approve or reject leave.'], 403);
            }
            $leaveId = (int)($input['leave_id'] ?? 0);
            $remarks = trim((string)($input['remarks'] ?? ''));
            if ($leaveId < 1) { srmsSessionJson(['success'=>false,'message'=>'leave_id required.'], 422); }

            $newStatus = $action === 'APPROVE' ? 'APPROVED' : 'REJECTED';
            $updateParams = [
                ':st' => $newStatus,
                ':by' => $user['user_id'],
                ':rem' => $remarks ?: null,
                ':id' => $leaveId,
            ];
            $updateScope = '';
            if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $roles) !== []) {
                $scope = srmsLoadAllocationScope($pdo, $user);
                if ($scope['access'] === 'denied') {
                    srmsSessionJson(['success'=>false,'message'=>$scope['message']], 403);
                }
                if ($scope['access'] === 'scoped') {
                    $updateScope = ' AND EXISTS (
                        SELECT 1
                        FROM room_allocations ra
                        WHERE ra.student_id = leave_requests.student_id
                          AND ra.allocation_status = \'ACTIVE\'
                          AND ' . srmsIdScopePredicate('ra.hostel_id', $scope['hostel_ids'], 'approve_hostel_', $updateParams) . '
                    )';
                }
            }

            $upd = $pdo->prepare("UPDATE leave_requests SET status=:st, approved_by=:by, approval_date=NOW(), remarks=:rem WHERE leave_id=:id AND status='PENDING'{$updateScope}");
            $upd->execute($updateParams);
            if ($upd->rowCount() === 0) {
                srmsSessionJson(['success'=>false,'message'=>'Request not found or already processed.'], 404);
            }
            srmsSessionJson(['success'=>true,'message'=>"Leave request {$newStatus}."]);

        } else {
            srmsSessionJson(['success'=>false,'message'=>'action must be SUBMIT, APPROVE or REJECT.'], 422);
        }
    } catch (Throwable $e) {
        srmsSessionJson(['success'=>false,'message'=>'Operation failed.'], 500);
    }
}

srmsSessionJson(['success'=>false,'message'=>'Method not allowed.'], 405);
