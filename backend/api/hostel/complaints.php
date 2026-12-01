<?php
/**
 * GET  /api/hostel/complaints.php  — list complaints
 * POST /api/hostel/complaints.php  — submit complaint (student) or update status (warden)
 */
declare(strict_types=1);
require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';

srmsSendCorsHeaders();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { http_response_code(204); exit(); }

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    requireAnySrmsRole(['STUDENT','HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN',
                        'CHIEF_WARDEN','SYSTEM_ADMIN','PREFECT','FLOOR_SECRETARY',
                        'VICE_CHANCELLOR','REGISTRAR','PARENT']);
    $user  = getCurrentSrmsUser();
    $roles = $user['roles'];

    try {
        $pdo    = getDatabaseConnection();
        srmsDemoAssertHostelConfiguration($pdo);
        $where  = ['1=1'];
        $params = [];
        if (SRMS_DEMO_SCOPE_ENABLED) {
            $where[] = srmsIdScopePredicate(
                'c.hostel_id',
                srmsDemoHostelIds(),
                'demo_complaint_hostel_',
                $params,
            );
        }

        // Students only see their own
        if (in_array('STUDENT', $roles) && !array_intersect(['CHIEF_WARDEN','SYSTEM_ADMIN','HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN'], $roles)) {
            $stmtS = $pdo->prepare("SELECT student_id FROM students WHERE user_id=:uid LIMIT 1");
            $stmtS->execute([':uid' => $user['user_id']]);
            $st = $stmtS->fetch();
            if (!$st) {
                srmsSessionJson(['success'=>false,'message'=>'No student profile linked.'], 403);
            }
            $where[] = 'c.student_id = :sid';
            $params[':sid'] = (int)$st['student_id'];
        }

        if (in_array('PARENT', $roles, true)) {
            $scope = srmsLoadAllocationScope($pdo, $user);
            if ($scope['access'] === 'denied') {
                srmsSessionJson(['success'=>false,'message'=>$scope['message']], 403);
            }
            $where[] = srmsIdScopePredicate('c.student_id', $scope['student_ids'], 'parent_student_', $params);
        }

        if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $roles) !== []) {
            $scope = srmsLoadAllocationScope($pdo, $user);
            if ($scope['access'] === 'denied') {
                srmsSessionJson(['success'=>false,'message'=>$scope['message']], 403);
            }
            if ($scope['access'] === 'scoped') {
                $hostelIds = SRMS_DEMO_SCOPE_ENABLED
                    ? srmsDemoVisibleHostelIds($scope['hostel_ids'])
                    : $scope['hostel_ids'];
                if ($hostelIds === []) {
                    srmsSessionJson(['success'=>false,'message'=>'No approved demo hostel is assigned to this account.'], 403);
                }
                $where[] = srmsIdScopePredicate('c.hostel_id', $hostelIds, 'warden_hostel_', $params);
            }
        }

        $summaryWhere = $where;
        $summaryParams = $params;
        $status = $_GET['status'] ?? '';
        if (!is_string($status) || ($status !== '' && !in_array(strtoupper($status), [
            'OPEN', 'ASSIGNED', 'IN_PROGRESS', 'RESOLVED', 'CLOSED', 'REJECTED',
        ], true))) {
            srmsSessionJson(['success'=>false,'message'=>'Invalid complaint status filter.'], 400);
        }
        if ($status !== '') { $where[] = 'c.status = :st'; $params[':st'] = strtoupper($status); }

        $sql = "SELECT c.complaint_id, c.student_id, c.hostel_id, c.complaint_type,
                       c.subject, c.description, c.complaint_date, c.status,
                       c.resolution_remarks, c.resolved_at,
                       CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                       s.registration_no, s.roll_no, d.department_name, h.hostel_name,
                       (SELECT r.room_number
                        FROM room_allocations ra
                        JOIN rooms r ON r.room_id = ra.room_id
                        WHERE ra.student_id = c.student_id
                          AND ra.allocation_status = 'ACTIVE'
                          AND ra.hostel_id = c.hostel_id
                        ORDER BY ra.created_at DESC
                        LIMIT 1) AS room_number,
                       CONCAT(as2.first_name,' ',as2.last_name) AS assigned_to_name,
                       CONCAT(rs.first_name,' ',rs.last_name) AS resolved_by_name
                FROM complaints c
                JOIN students s ON s.student_id = c.student_id
                JOIN programs p ON p.program_id = s.program_id
                JOIN departments d ON d.department_id = p.department_id
                JOIN hostels h  ON h.hostel_id  = c.hostel_id
                LEFT JOIN staff_profiles as2 ON as2.user_id = c.assigned_to
                LEFT JOIN staff_profiles rs  ON rs.user_id  = c.resolved_by
                WHERE " . implode(' AND ', $where) . "
                ORDER BY c.complaint_date DESC LIMIT 100";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $complaints = $stmt->fetchAll();

        $countStatement = $pdo->prepare("SELECT
            SUM(status='OPEN') AS open_c,
            SUM(status IN ('ASSIGNED','IN_PROGRESS')) AS in_progress,
            SUM(status='RESOLVED') AS resolved
            FROM complaints c
            WHERE " . implode(' AND ', $summaryWhere));
        $countStatement->execute($summaryParams);
        $cnt = $countStatement->fetch();
        $statusStatement = $pdo->prepare(
            "SELECT DISTINCT c.status
             FROM complaints c
             WHERE " . implode(' AND ', $summaryWhere) . "
             ORDER BY c.status"
        );
        $statusStatement->execute($summaryParams);
        $statuses = $statusStatement->fetchAll(PDO::FETCH_COLUMN);

        srmsSessionJson([
            'success'    => true,
            'data'       => $complaints,
            'complaints' => $complaints,
            'summary'    => ['open'=>(int)$cnt['open_c'],'in_progress'=>(int)$cnt['in_progress'],'resolved'=>(int)$cnt['resolved']],
            'filters'    => ['statuses'=>$statuses],
        ]);
    } catch (Throwable $e) {
        error_log('SRMS complaint API failed: ' . $e->getMessage());
        srmsSessionJson(['success'=>false,'message'=>'Failed to load complaints.'], 500);
    }
}

if ($method === 'POST') {
    requireAnySrmsRole(['STUDENT','HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN',
                        'CHIEF_WARDEN','SYSTEM_ADMIN','PREFECT']);
    $user = getCurrentSrmsUser();
    requireSrmsCsrfToken();

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) { srmsSessionJson(['success'=>false,'message'=>'Invalid JSON.'], 400); }

    $action = strtoupper(trim((string)($input['action'] ?? 'SUBMIT')));
    $roles  = $user['roles'];

    try {
        $pdo = getDatabaseConnection();
        srmsDemoAssertHostelConfiguration($pdo);

        if ($action === 'SUBMIT') {
            if (!in_array('STUDENT', $roles)) {
                srmsSessionJson(['success'=>false,'message'=>'Only students can submit complaints.'], 403);
            }
            $stmtS = $pdo->prepare("SELECT student_id FROM students WHERE user_id=:uid LIMIT 1");
            $stmtS->execute([':uid' => $user['user_id']]);
            $st = $stmtS->fetch();
            if (!$st) { srmsSessionJson(['success'=>false,'message'=>'No student profile linked.'], 403); }

            $hostelId = (int)($input['hostel_id'] ?? 0);
            $type     = strtoupper(trim((string)($input['complaint_type'] ?? '')));
            $subject  = trim((string)($input['subject']     ?? ''));
            $desc     = trim((string)($input['description'] ?? ''));

            $validTypes = ['ELECTRICAL','FOOD','WATER','HYGIENE','OTHER'];
            if (!in_array($type, $validTypes)) $type = 'OTHER';
            if (!$subject || !$desc || $hostelId < 1) {
                srmsSessionJson(['success'=>false,'message'=>'hostel_id, subject and description are required.'], 422);
            }
            if (
                SRMS_DEMO_SCOPE_ENABLED
                && !srmsDemoHostelSelectionIdIsValid($hostelId)
            ) {
                srmsSessionJson(['success'=>false,'message'=>'The selected hostel is outside the approved demo scope.'], 403);
            }

            $allocation = $pdo->prepare(
                "SELECT 1 FROM room_allocations
                 WHERE student_id = :sid AND hostel_id = :hid
                   AND allocation_status = 'ACTIVE'
                 LIMIT 1"
            );
            $allocation->execute([':sid' => (int) $st['student_id'], ':hid' => $hostelId]);
            if (!$allocation->fetchColumn()) {
                srmsSessionJson(['success'=>false,'message'=>'Select the hostel in your current active allocation.'], 422);
            }

            $ins = $pdo->prepare("INSERT INTO complaints (student_id, hostel_id, complaint_type, subject, description, status)
                                   VALUES (:sid,:hid,:ct,:sub,:desc,'OPEN')");
            $ins->execute([':sid'=>(int)$st['student_id'],':hid'=>$hostelId,':ct'=>$type,':sub'=>$subject,':desc'=>$desc]);
            srmsSessionJson(['success'=>true,'message'=>'Complaint submitted.','complaint_id'=>(int)$pdo->lastInsertId()]);

        } elseif ($action === 'RESOLVE') {
            $wardenRoles = ['HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN','CHIEF_WARDEN','SYSTEM_ADMIN'];
            if (array_intersect($wardenRoles, $roles) === []) {
                srmsSessionJson(['success'=>false,'message'=>'Only wardens can resolve complaints.'], 403);
            }
            $cid     = (int)($input['complaint_id'] ?? 0);
            $remarks = trim((string)($input['remarks'] ?? ''));
            if ($cid < 1) { srmsSessionJson(['success'=>false,'message'=>'complaint_id required.'], 422); }

            $updateParams = [
                ':by' => $user['user_id'],
                ':rem' => $remarks ?: null,
                ':id' => $cid,
            ];
            $updateScope = '';
            if (SRMS_DEMO_SCOPE_ENABLED) {
                $updateScope = ' AND ' . srmsIdScopePredicate(
                    'hostel_id',
                    srmsDemoHostelIds(),
                    'demo_resolve_hostel_',
                    $updateParams
                );
            }
            if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $roles) !== []) {
                $scope = srmsLoadAllocationScope($pdo, $user);
                if ($scope['access'] === 'denied') {
                    srmsSessionJson(['success'=>false,'message'=>$scope['message']], 403);
                }
                if ($scope['access'] === 'scoped') {
                    $wardenHostelIds = SRMS_DEMO_SCOPE_ENABLED
                        ? srmsDemoVisibleHostelIds($scope['hostel_ids'])
                        : $scope['hostel_ids'];
                    if ($wardenHostelIds === []) {
                        srmsSessionJson(['success'=>false,'message'=>'No approved demo hostel is assigned to this account.'], 403);
                    }
                    $wardenScope = ' AND ' . srmsIdScopePredicate(
                        'hostel_id',
                        $wardenHostelIds,
                        'resolve_hostel_',
                        $updateParams
                    );
                    $updateScope .= $wardenScope;
                }
            }

            $upd = $pdo->prepare("UPDATE complaints SET status='RESOLVED', resolved_by=:by, resolved_at=NOW(), resolution_remarks=:rem WHERE complaint_id=:id AND status NOT IN ('RESOLVED','CLOSED'){$updateScope}");
            $upd->execute($updateParams);
            if ($upd->rowCount() === 0) { srmsSessionJson(['success'=>false,'message'=>'Complaint not found or already resolved.'], 404); }
            srmsSessionJson(['success'=>true,'message'=>'Complaint marked as resolved.']);
        } else {
            srmsSessionJson(['success'=>false,'message'=>'action must be SUBMIT or RESOLVE.'], 422);
        }
    } catch (Throwable $e) {
        srmsSessionJson(['success'=>false,'message'=>'Operation failed.'], 500);
    }
}

srmsSessionJson(['success'=>false,'message'=>'Method not allowed.'], 405);
