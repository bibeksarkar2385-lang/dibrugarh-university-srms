<?php
/**
 * GET  /api/library/log.php   — list library visit logs (administrative or scoped roles)
 * POST /api/library/log.php   — record entry or exit (LIBRARY_STAFF, SYSTEM_ADMIN)
 *
 * POST body (JSON):
 *   { action:"ENTRY", student_id: int }          — records entry for student
 *   { action:"EXIT",  visit_id: int }             — closes an open visit log
 *
 * Table: library_visit_logs
 *   visit_id, student_id, entry_time, exit_time,
 *   entry_method, exit_method,
 *   entry_recorded_by, exit_recorded_by,
 *   visit_status (INSIDE|COMPLETED|FLAGGED), remarks, created_at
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
    requireAnySrmsRole(['LIBRARY_STAFF', 'SYSTEM_ADMIN', 'CHIEF_WARDEN', 'ASSOCIATE_CHIEF_WARDEN',
                        'HOSTEL_WARDEN', 'VICE_CHANCELLOR', 'REGISTRAR']);
    $user = getCurrentSrmsUser();
    try {
        $pdo = getDatabaseConnection();

        $status = $_GET['status'] ?? '';
        $limit  = min((int)($_GET['limit']  ?? 50), 200);
        $offset = max((int)($_GET['offset'] ?? 0), 0);

        $where  = ['1=1'];
        $params = [];

        if ($status !== '') {
            $where[]        = 'v.visit_status = :st';
            $params[':st']  = strtoupper($status);
        }

        if (isset($_GET['student_id']) && (int)$_GET['student_id'] > 0) {
            $where[]        = 'v.student_id = :sid';
            $params[':sid'] = (int)$_GET['student_id'];
        }

        if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $user['roles']) !== []) {
            $scope = srmsLoadAllocationScope($pdo, $user);
            if ($scope['access'] === 'denied') {
                srmsSessionJson(['success' => false, 'message' => $scope['message']], 403);
            }
            if ($scope['access'] === 'scoped') {
                $where[] = 'EXISTS (
                    SELECT 1
                    FROM v_student_residential_status residence
                    WHERE residence.student_id = v.student_id
                      AND ' . srmsIdScopePredicate(
                          'residence.hostel_id',
                          $scope['hostel_ids'],
                          'library_hostel_',
                          $params
                      ) . '
                )';
            }
        }

        $sql = "SELECT v.visit_id, v.student_id,
                       CONCAT(s.first_name, ' ', s.last_name) AS student_name, s.roll_no,
                       v.entry_time, v.exit_time,
                       v.entry_method, v.exit_method,
                       v.visit_status, v.remarks, v.created_at,
                       COALESCE(CONCAT(er.first_name,' ',er.last_name), eru.username) AS entry_recorded_by_name,
                       COALESCE(CONCAT(xr.first_name,' ',xr.last_name), xru.username) AS exit_recorded_by_name
                FROM library_visit_logs v
                JOIN students s ON s.student_id = v.student_id
                LEFT JOIN users eru ON eru.user_id = v.entry_recorded_by
                LEFT JOIN staff_profiles er ON er.user_id = v.entry_recorded_by
                LEFT JOIN users xru ON xru.user_id = v.exit_recorded_by
                LEFT JOIN staff_profiles xr ON xr.user_id = v.exit_recorded_by
                WHERE " . implode(' AND ', $where) . "
                ORDER BY v.created_at DESC
                LIMIT :lim OFFSET :off";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $logs = $stmt->fetchAll();

        // summary counts
        $countStatement = $pdo->prepare("SELECT
            SUM(visit_status='INSIDE')    AS inside_now,
            SUM(visit_status='COMPLETED') AS completed_today,
            SUM(visit_status='FLAGGED')   AS flagged
            FROM library_visit_logs v
            WHERE " . implode(' AND ', $where));
        $countStatement->execute($params);
        $cnt = $countStatement->fetch();

        srmsSessionJson([
            'success'    => true,
            'data'       => $logs,
            'logs'       => $logs,
            'summary'    => [
                'inside_now'      => (int)($cnt['inside_now']      ?? 0),
                'completed_today' => (int)($cnt['completed_today'] ?? 0),
                'flagged'         => (int)($cnt['flagged']         ?? 0),
            ],
            'pagination' => ['limit' => $limit, 'offset' => $offset],
        ]);
    } catch (Throwable $e) {
        srmsSessionJson(['success' => false, 'message' => 'Failed to load library logs.'], 500);
    }
}

if ($method === 'POST') {
    requireAnySrmsRole(['LIBRARY_STAFF', 'SYSTEM_ADMIN']);
    $user = getCurrentSrmsUser();
    requireSrmsCsrfToken();

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) {
        srmsSessionJson(['success' => false, 'message' => 'Invalid JSON.'], 400);
    }

    $action = strtoupper(trim((string)($input['action'] ?? '')));
    $userId = $user['user_id'];

    try {
        $pdo = getDatabaseConnection();

        if ($action === 'ENTRY') {
            $studentId = (int)($input['student_id'] ?? 0);
            if ($studentId < 1) {
                srmsSessionJson(['success' => false, 'message' => 'student_id is required.'], 422);
            }

            // Verify student exists
            $stmtS = $pdo->prepare("SELECT student_id FROM students WHERE student_id=:sid LIMIT 1");
            $stmtS->execute([':sid' => $studentId]);
            if (!$stmtS->fetch()) {
                srmsSessionJson(['success' => false, 'message' => 'Student not found.'], 404);
            }

            // Check if student is already INSIDE
            $existing = $pdo->prepare("SELECT visit_id FROM library_visit_logs WHERE student_id=:sid AND visit_status='INSIDE' LIMIT 1");
            $existing->execute([':sid' => $studentId]);
            if ($existing->fetch()) {
                srmsSessionJson(['success' => false, 'message' => 'Student already has an open library visit. Record exit first.'], 409);
            }

            $remarks = trim((string)($input['remarks'] ?? ''));

            $ins = $pdo->prepare("INSERT INTO library_visit_logs
                (student_id, entry_time, entry_method, entry_recorded_by, visit_status, remarks)
                VALUES (:sid, NOW(), 'MANUAL', :rec, 'INSIDE', :rem)");
            $ins->execute([
                ':sid' => $studentId,
                ':rec' => $userId,
                ':rem' => $remarks ?: null,
            ]);
            $newId = (int)$pdo->lastInsertId();
            srmsSessionJson(['success' => true, 'message' => 'Library entry recorded.', 'visit_id' => $newId]);

        } elseif ($action === 'EXIT') {
            $visitId = (int)($input['visit_id'] ?? 0);
            if ($visitId < 1) {
                srmsSessionJson(['success' => false, 'message' => 'visit_id is required for EXIT.'], 422);
            }

            $remarks = trim((string)($input['remarks'] ?? ''));

            $upd = $pdo->prepare("UPDATE library_visit_logs
                SET exit_time=NOW(), exit_method='MANUAL', exit_recorded_by=:rec,
                    visit_status='COMPLETED', remarks=COALESCE(:rem, remarks)
                WHERE visit_id=:id AND visit_status='INSIDE'");
            $upd->execute([':rec' => $userId, ':rem' => $remarks ?: null, ':id' => $visitId]);

            if ($upd->rowCount() === 0) {
                srmsSessionJson(['success' => false, 'message' => 'Visit log not found or already closed.'], 404);
            }
            srmsSessionJson(['success' => true, 'message' => 'Library exit recorded. Visit log closed.']);

        } else {
            srmsSessionJson(['success' => false, 'message' => 'action must be ENTRY or EXIT.'], 422);
        }
    } catch (Throwable $e) {
        srmsSessionJson(['success' => false, 'message' => 'Library log operation failed.'], 500);
    }
}

srmsSessionJson(['success' => false, 'message' => 'Method not allowed.'], 405);
