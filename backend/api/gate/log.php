<?php
/**
 * GET  /api/gate/log.php        — list gate logs (warden/security/admin)
 * POST /api/gate/log.php        — record exit/entry (security guard)
 *
 * POST body (JSON):
 *   { action: "EXIT"|"ENTRY", student_id: int, hostel_id: int, purpose?: string, remarks?: string }
 *   For ENTRY: { action:"ENTRY", gate_log_id: int }   — closes an open OUTSIDE/INSIDE log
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

function srmsGateAssignedHostelIds(PDO $pdo, array $user): ?array
{
    $roles = $user['roles'];
    if (($user['active_portal'] ?? null) === 'HOSTEL_WARDEN') {
        $activeHostelId = $user['active_hostel_id'] ?? null;
        return is_int($activeHostelId) && $activeHostelId > 0
            ? [$activeHostelId]
            : [];
    }

    if (array_intersect(['SYSTEM_ADMIN', 'CHIEF_WARDEN', 'VICE_CHANCELLOR', 'REGISTRAR'], $roles) !== []) {
        return null;
    }

    if (array_intersect(['HOSTEL_WARDEN', 'ASSOCIATE_CHIEF_WARDEN'], $roles) !== []) {
        $assignmentTypes = [];
        if (in_array('HOSTEL_WARDEN', $roles, true)) $assignmentTypes[] = 'WARDEN';
        if (in_array('ASSOCIATE_CHIEF_WARDEN', $roles, true)) $assignmentTypes[] = 'ASSISTANT_WARDEN';
        $placeholders = [];
        $params = [':user_id' => $user['user_id']];
        foreach ($assignmentTypes as $index => $assignmentType) {
            $placeholder = ':assignment_type_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $assignmentType;
        }
        $statement = $pdo->prepare(
            "SELECT DISTINCT wa.hostel_id
             FROM warden_assignments wa
             INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
             WHERE sp.user_id = :user_id
               AND sp.status = 'ACTIVE'
               AND wa.assignment_type IN (" . implode(', ', $placeholders) . ")
               AND wa.status = 'ACTIVE'
               AND wa.start_date <= CURRENT_DATE
               AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)"
        );
        $statement->execute($params);
        return srmsCleanIds($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    if (in_array('SECURITY_GUARD', $roles, true)) {
        $statement = $pdo->prepare(
            "SELECT DISTINCT assignment.hostel_id
             FROM guard_assignments assignment
             INNER JOIN security_guards guard ON guard.guard_id = assignment.guard_id
             INNER JOIN staff_profiles staff ON staff.staff_id = guard.staff_id
             WHERE staff.user_id = :user_id
               AND staff.status = 'ACTIVE'
               AND assignment.assignment_date = CURRENT_DATE
               AND assignment.status = 'SCHEDULED'"
        );
        $statement->execute([':user_id' => $user['user_id']]);
        return srmsCleanIds($statement->fetchAll(PDO::FETCH_COLUMN));
    }

    return [];
}

if ($method === 'GET') {
    requireAnySrmsRole(['SECURITY_GUARD','HOSTEL_WARDEN','ASSOCIATE_CHIEF_WARDEN',
                        'CHIEF_WARDEN','SYSTEM_ADMIN','VICE_CHANCELLOR','REGISTRAR']);
    $user = getCurrentSrmsUser();
    try {
        $pdo = getDatabaseConnection();
        srmsDemoAssertHostelConfiguration($pdo);
        $hostelIdInput = $_GET['hostel_id'] ?? '';
        if (!is_string($hostelIdInput) || ($hostelIdInput !== '' && !preg_match('/\A[1-9][0-9]*\z/', $hostelIdInput))) {
            srmsSessionJson(['success'=>false,'message'=>'hostel_id must be a positive integer.'], 400);
        }
        $hostelId = $hostelIdInput === '' ? 0 : (int) $hostelIdInput;
        $status   = $_GET['status'] ?? '';
        $limitInput = $_GET['limit'] ?? '50';
        $offsetInput = $_GET['offset'] ?? '0';
        $limit = is_string($limitInput) && ctype_digit($limitInput) ? min((int) $limitInput, 200) : 0;
        $offset = is_string($offsetInput) && ctype_digit($offsetInput) ? (int) $offsetInput : -1;
        if ($limit < 1 || $offset < 0) {
            srmsSessionJson(['success'=>false,'message'=>'limit and offset must be valid non-negative integers.'], 400);
        }
        if (!is_string($status) || ($status !== '' && !in_array(strtoupper($status), ['INSIDE', 'OUTSIDE', 'COMPLETED'], true))) {
            srmsSessionJson(['success'=>false,'message'=>'Invalid gate status filter.'], 400);
        }

        $where  = ['1=1'];
        $params = [];
        $summaryWhere = ['1=1'];
        $summaryParams = [];
        if ($status !== '') {
            $where[] = 'g.status = :st';
            $params[':st'] = strtoupper($status);
        }
        $assignedHostelIds = srmsGateAssignedHostelIds($pdo, $user);
        if ($assignedHostelIds === []) {
            srmsSessionJson(['success'=>false,'message'=>'No active hostel assignment is configured for this account.'], 403);
        }
        $visibleHostelIds = SRMS_DEMO_SCOPE_ENABLED
            ? srmsDemoHostelIds()
            : $assignedHostelIds;
        if ($assignedHostelIds !== null) {
            $visibleHostelIds = SRMS_DEMO_SCOPE_ENABLED
                ? srmsDemoVisibleHostelIds($assignedHostelIds)
                : $assignedHostelIds;
        }
        if (SRMS_DEMO_SCOPE_ENABLED && $visibleHostelIds === []) {
            srmsSessionJson(['success'=>false,'message'=>'No approved demo hostel is assigned to this account.'], 403);
        }
        if ($hostelId > 0) {
            $selectedHostelIds = SRMS_DEMO_SCOPE_ENABLED
                ? srmsDemoResolveHostelSelection(
                    $hostelId,
                    $visibleHostelIds,
                    ($user['active_portal'] ?? null) !== 'HOSTEL_WARDEN',
                )
                : [$hostelId];
            if (
                $selectedHostelIds === null
                || $selectedHostelIds === []
                || (
                    !SRMS_DEMO_SCOPE_ENABLED
                    && $assignedHostelIds !== null
                    && !in_array($hostelId, $assignedHostelIds, true)
                )
            ) {
                srmsSessionJson(['success'=>false,'message'=>'You are not assigned to the selected hostel.'], 403);
            }
            $visibleHostelIds = $selectedHostelIds;
        }
        if ($visibleHostelIds !== null) {
            $where[] = srmsIdScopePredicate('g.hostel_id', $visibleHostelIds, 'gate_hostel_', $params);
            $summaryWhere[] = srmsIdScopePredicate('g.hostel_id', $visibleHostelIds, 'gate_summary_hostel_', $summaryParams);
        }

        $sql = "SELECT g.gate_log_id, g.student_id, g.hostel_id,
                       CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                       s.registration_no, s.roll_no, d.department_name, h.hostel_name,
                       g.entry_time, g.exit_time, g.purpose, g.status, g.remarks,
                       g.created_at,
                       COALESCE(NULLIF(CONCAT_WS(' ', rb.first_name, rb.last_name), ''), ru.username) AS recorded_by_name
                FROM gate_entry_exit g
                JOIN students s ON s.student_id = g.student_id
                JOIN programs p ON p.program_id = s.program_id
                JOIN departments d ON d.department_id = p.department_id
                JOIN hostels h  ON h.hostel_id  = g.hostel_id
                LEFT JOIN users ru ON ru.user_id = g.recorded_by
                LEFT JOIN staff_profiles rb ON rb.user_id = g.recorded_by
                WHERE " . implode(' AND ', $where) . "
                ORDER BY COALESCE(g.exit_time, g.entry_time, g.created_at) DESC, g.gate_log_id DESC
                LIMIT :lim OFFSET :off";

        $stmt = $pdo->prepare($sql);
        foreach ($params as $k => $v) $stmt->bindValue($k, $v);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->bindValue(':off', $offset, PDO::PARAM_INT);
        $stmt->execute();
        $logs = $stmt->fetchAll();

        $summaryStatement = $pdo->prepare(
            "SELECT
                SUM(status='INSIDE') AS inside_now,
                SUM(status='OUTSIDE') AS outside_now,
                COALESCE(SUM(DATE(entry_time) = CURRENT_DATE), 0)
                    + COALESCE(SUM(DATE(exit_time) = CURRENT_DATE), 0) AS today
             FROM gate_entry_exit g
             WHERE " . implode(' AND ', $summaryWhere)
        );
        $summaryStatement->execute($summaryParams);
        $cnt = $summaryStatement->fetch();

        srmsSessionJson([
            'success' => true,
            'data'    => $logs,
            'logs'    => $logs,
            'summary' => [
                'inside_now'  => (int)($cnt['inside_now']  ?? 0),
                'outside_now' => (int)($cnt['outside_now'] ?? 0),
                'today' => (int)($cnt['today'] ?? 0),
            ],
            'pagination' => ['limit' => $limit, 'offset' => $offset],
        ]);
    } catch (Throwable $e) {
        srmsSessionJson(['success'=>false,'message'=>'Failed to load gate logs.'], 500);
    }
}

if ($method === 'POST') {
    requireAnySrmsRole(['SECURITY_GUARD','HOSTEL_WARDEN','CHIEF_WARDEN','SYSTEM_ADMIN']);
    $user = getCurrentSrmsUser();
    requireSrmsCsrfToken();

    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) {
        srmsSessionJson(['success'=>false,'message'=>'Invalid JSON.'], 400);
    }

    $action    = strtoupper(trim((string)($input['action'] ?? '')));
    $userId    = $user['user_id'];

    try {
        $pdo = getDatabaseConnection();
        srmsDemoAssertHostelConfiguration($pdo);
        $assignedHostelIds = srmsGateAssignedHostelIds($pdo, $user);
        if ($assignedHostelIds === []) {
            srmsSessionJson(['success'=>false,'message'=>'No active hostel assignment is configured for this account.'], 403);
        }
        if (SRMS_DEMO_SCOPE_ENABLED) {
            $assignedHostelIds = $assignedHostelIds === null
                ? srmsDemoHostelIds()
                : srmsDemoVisibleHostelIds($assignedHostelIds);
            if ($assignedHostelIds === []) {
                srmsSessionJson(['success'=>false,'message'=>'No approved demo hostel is assigned to this account.'], 403);
            }
        }

        if ($action === 'EXIT') {
            $studentId = (int)($input['student_id'] ?? 0);
            $hostelId  = (int)($input['hostel_id']  ?? 0);
            $purpose   = trim((string)($input['purpose'] ?? ''));
            $remarks   = trim((string)($input['remarks'] ?? ''));

            if ($studentId < 1 || $hostelId < 1) {
                srmsSessionJson(['success'=>false,'message'=>'student_id and hostel_id are required.'], 422);
            }
            if (
                SRMS_DEMO_SCOPE_ENABLED
                && !srmsDemoHostelSelectionIdIsValid($hostelId)
            ) {
                srmsSessionJson(['success'=>false,'message'=>'The selected hostel is outside the approved demo scope.'], 403);
            }
            if ($assignedHostelIds !== null && !in_array($hostelId, $assignedHostelIds, true)) {
                srmsSessionJson(['success'=>false,'message'=>'You are not assigned to the selected hostel.'], 403);
            }

            $pdo->beginTransaction();
            $studentLock = $pdo->prepare(
                "SELECT student_id
                 FROM students
                 WHERE student_id = :student_id AND student_status = 'ACTIVE'
                 FOR UPDATE"
            );
            $studentLock->execute([':student_id' => $studentId]);
            if (!$studentLock->fetchColumn()) {
                throw new InvalidArgumentException('The selected student is not active or no longer exists.');
            }

            $allocation = $pdo->prepare(
                "SELECT ra.allocation_id
                 FROM room_allocations ra
                 WHERE ra.student_id = :student_id
                   AND ra.hostel_id = :hostel_id
                   AND ra.allocation_status = 'ACTIVE'
                 LIMIT 1
                 FOR UPDATE"
            );
            $allocation->execute([':student_id' => $studentId, ':hostel_id' => $hostelId]);
            if (!$allocation->fetchColumn()) {
                throw new InvalidArgumentException('The student does not have an active allocation in this hostel.');
            }

            $latest = $pdo->prepare(
                "SELECT gate_log_id, hostel_id, status
                 FROM gate_entry_exit
                 WHERE student_id = :student_id
                 ORDER BY COALESCE(exit_time, entry_time, created_at) DESC, gate_log_id DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $latest->execute([':student_id' => $studentId]);
            $currentLog = $latest->fetch(PDO::FETCH_ASSOC);
            if ($currentLog && $currentLog['status'] === 'OUTSIDE') {
                throw new DomainException('The student is already recorded outside. Record their entry first.');
            }

            if ($currentLog && $currentLog['status'] === 'INSIDE') {
                if ((int) $currentLog['hostel_id'] !== $hostelId) {
                    throw new DomainException('The current gate record belongs to a different hostel.');
                }
                $update = $pdo->prepare(
                    "UPDATE gate_entry_exit
                     SET exit_time = NOW(), status = 'OUTSIDE', purpose = :purpose,
                         recorded_by = :recorded_by, remarks = :remarks
                     WHERE gate_log_id = :gate_log_id
                       AND status = 'INSIDE'
                       AND exit_time IS NULL"
                );
                $update->execute([
                    ':purpose' => $purpose !== '' ? $purpose : null,
                    ':recorded_by' => $userId,
                    ':remarks' => $remarks !== '' ? $remarks : null,
                    ':gate_log_id' => (int) $currentLog['gate_log_id'],
                ]);
                if ($update->rowCount() !== 1) {
                    throw new DomainException('The student gate status changed. Refresh and try again.');
                }
                $newId = (int) $currentLog['gate_log_id'];
            } else {
                $insert = $pdo->prepare(
                    "INSERT INTO gate_entry_exit
                        (student_id, hostel_id, entry_time, exit_time, purpose, status, recorded_by, remarks)
                     VALUES (:student_id, :hostel_id, NULL, NOW(), :purpose, 'OUTSIDE', :recorded_by, :remarks)"
                );
                $insert->execute([
                    ':student_id' => $studentId,
                    ':hostel_id' => $hostelId,
                    ':purpose' => $purpose !== '' ? $purpose : null,
                    ':recorded_by' => $userId,
                    ':remarks' => $remarks !== '' ? $remarks : null,
                ]);
                $newId = (int) $pdo->lastInsertId();
            }
            $pdo->commit();
            srmsSessionJson(['success'=>true,'message'=>'Exit recorded.','gate_log_id'=>$newId]);

        } elseif ($action === 'ENTRY') {
            $gateLogId = (int)($input['gate_log_id'] ?? 0);
            if ($gateLogId < 1) {
                srmsSessionJson(['success'=>false,'message'=>'gate_log_id is required for ENTRY.'], 422);
            }
            $pdo->beginTransaction();
            $logParams = [':id' => $gateLogId];
            $logScope = '';
            if ($assignedHostelIds !== null) {
                $logScope = ' AND ' . srmsIdScopePredicate(
                    'hostel_id',
                    $assignedHostelIds,
                    'entry_hostel_',
                    $logParams
                );
            }
            $logStatement = $pdo->prepare(
                "SELECT gate_log_id, student_id, hostel_id, purpose, status
                 FROM gate_entry_exit
                 WHERE gate_log_id = :id{$logScope}
                 FOR UPDATE"
            );
            $logStatement->execute($logParams);
            $outsideLog = $logStatement->fetch(PDO::FETCH_ASSOC);
            if (!$outsideLog || $outsideLog['status'] !== 'OUTSIDE') {
                throw new DomainException('Open outside log not found or already completed.');
            }

            $studentLock = $pdo->prepare(
                "SELECT student_id
                 FROM students
                 WHERE student_id = :student_id AND student_status = 'ACTIVE'
                 FOR UPDATE"
            );
            $studentLock->execute([':student_id' => (int) $outsideLog['student_id']]);
            if (!$studentLock->fetchColumn()) {
                throw new InvalidArgumentException('The selected student is not active or no longer exists.');
            }
            $allocation = $pdo->prepare(
                "SELECT allocation_id
                 FROM room_allocations
                 WHERE student_id = :student_id
                   AND hostel_id = :hostel_id
                   AND allocation_status = 'ACTIVE'
                 LIMIT 1
                 FOR UPDATE"
            );
            $allocation->execute([
                ':student_id' => (int) $outsideLog['student_id'],
                ':hostel_id' => (int) $outsideLog['hostel_id'],
            ]);
            if (!$allocation->fetchColumn()) {
                throw new InvalidArgumentException('The student no longer has an active allocation in this hostel.');
            }

            $latest = $pdo->prepare(
                "SELECT gate_log_id, status
                 FROM gate_entry_exit
                 WHERE student_id = :student_id
                 ORDER BY COALESCE(exit_time, entry_time, created_at) DESC, gate_log_id DESC
                 LIMIT 1
                 FOR UPDATE"
            );
            $latest->execute([':student_id' => (int) $outsideLog['student_id']]);
            $currentLog = $latest->fetch(PDO::FETCH_ASSOC);
            if (
                !$currentLog
                || (int) $currentLog['gate_log_id'] !== $gateLogId
                || $currentLog['status'] !== 'OUTSIDE'
            ) {
                throw new DomainException('The student gate status changed. Refresh and try again.');
            }

            $complete = $pdo->prepare(
                "UPDATE gate_entry_exit
                 SET status = 'COMPLETED', recorded_by = :recorded_by
                 WHERE gate_log_id = :gate_log_id AND status = 'OUTSIDE'"
            );
            $complete->execute([
                ':recorded_by' => $userId,
                ':gate_log_id' => $gateLogId,
            ]);
            if ($complete->rowCount() !== 1) {
                throw new DomainException('The student gate status changed. Refresh and try again.');
            }

            $entry = $pdo->prepare(
                "INSERT INTO gate_entry_exit
                    (student_id, hostel_id, entry_time, purpose, status, recorded_by)
                 VALUES (:student_id, :hostel_id, NOW(), :purpose, 'INSIDE', :recorded_by)"
            );
            $entry->execute([
                ':student_id' => (int) $outsideLog['student_id'],
                ':hostel_id' => (int) $outsideLog['hostel_id'],
                ':purpose' => $outsideLog['purpose'],
                ':recorded_by' => $userId,
            ]);
            $newId = (int) $pdo->lastInsertId();
            $pdo->commit();
            srmsSessionJson(['success'=>true,'message'=>'Entry recorded.','gate_log_id'=>$newId]);

        } else {
            srmsSessionJson(['success'=>false,'message'=>'action must be EXIT or ENTRY.'], 422);
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        if ($e instanceof InvalidArgumentException) {
            srmsSessionJson(['success'=>false,'message'=>$e->getMessage()], 422);
        }
        if ($e instanceof DomainException) {
            srmsSessionJson(['success'=>false,'message'=>$e->getMessage()], 409);
        }
        error_log('SRMS gate log operation failed: ' . $e->getMessage());
        srmsSessionJson(['success'=>false,'message'=>'Gate log operation failed.'], 500);
    }
}

srmsSessionJson(['success'=>false,'message'=>'Method not allowed.'], 405);
