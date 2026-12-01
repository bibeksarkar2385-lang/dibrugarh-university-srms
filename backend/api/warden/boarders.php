<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../middleware/warden_hostel_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';
require_once __DIR__ . '/../../middleware/student_account_lifecycle.php';

srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    srmsSessionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsRole('HOSTEL_WARDEN');
$user = getCurrentSrmsUser();

if (
    $user === null
    || !srmsCanMutateRoomAllocations($user)
    || !is_int($user['active_hostel_id'] ?? null)
) {
    srmsSessionJson(['status' => 'error', 'message' => 'An active Warden hostel session is required.'], 403);
}

$hostelId = $user['active_hostel_id'];
$userId = (int) $user['user_id'];
$pdo = getDatabaseConnection();
$allocationScope = srmsLoadAllocationScope($pdo, $user);
if (
    $allocationScope['access'] !== 'scoped'
    || !in_array($hostelId, $allocationScope['hostel_ids'], true)
) {
    srmsSessionJson([
        'status' => 'error',
        'message' => 'An active Warden assignment to the selected hostel is required.',
    ], 403);
}
srmsDemoAssertHostelConfiguration($pdo);
if (SRMS_DEMO_SCOPE_ENABLED && !srmsDemoHostelSelectionIdIsValid($hostelId)) {
    srmsSessionJson([
        'status' => 'error',
        'message' => 'The assigned hostel is outside the approved demo scope.',
    ], 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $hostelStatement = $pdo->prepare(
            "SELECT hostel_id, hostel_code, hostel_name
             FROM hostels
             WHERE hostel_id = :hostel_id AND status = 'ACTIVE'
             LIMIT 1"
        );
        $hostelStatement->execute([':hostel_id' => $hostelId]);
        $hostelRow = $hostelStatement->fetch(PDO::FETCH_ASSOC);
        if (!$hostelRow) {
            srmsSessionJson(['status' => 'error', 'message' => 'The assigned hostel is no longer active.'], 403);
        }

        $boarderStatement = $pdo->prepare(
            "SELECT ra.allocation_id, s.student_id, s.registration_no, s.roll_no,
                    s.gender, s.student_status, h.hostel_type,
                    CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                    p.program_name, admission.admission_code,
                    b.block_name, f.floor_name, r.room_number,
                    ra.allocation_start_date
             FROM room_allocations ra
             INNER JOIN students s ON s.student_id = ra.student_id
             INNER JOIN programs p ON p.program_id = s.program_id
             INNER JOIN hostels h ON h.hostel_id = ra.hostel_id AND h.status = 'ACTIVE'
             INNER JOIN rooms r ON r.room_id = ra.room_id AND r.floor_id = ra.floor_id
             INNER JOIN floors f ON f.floor_id = ra.floor_id AND f.block_id = ra.block_id
             INNER JOIN blocks b ON b.block_id = ra.block_id AND b.hostel_id = ra.hostel_id
             LEFT JOIN student_admissions admission ON admission.student_id = s.student_id
             WHERE ra.hostel_id = :hostel_id
               AND ra.allocation_status = 'ACTIVE'
               AND ra.allocation_start_date <= CURRENT_DATE
               AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
             ORDER BY s.last_name, s.first_name, ra.allocation_id DESC"
        );
        $boarderStatement->execute([':hostel_id' => $hostelId]);
        $boarders = $boarderStatement->fetchAll(PDO::FETCH_ASSOC);
        $boarders = array_values(array_filter(
            $boarders,
            static fn (array $boarder): bool =>
                $boarder['student_status'] === 'ACTIVE'
                && srmsStudentEligibleForHostel(
                    is_string($boarder['gender']) ? $boarder['gender'] : null,
                    is_string($boarder['hostel_type']) ? $boarder['hostel_type'] : null,
                ),
        ));
        foreach ($boarders as &$boarder) {
            unset($boarder['gender'], $boarder['student_status'], $boarder['hostel_type']);
        }
        unset($boarder);

        $expulsionStatement = $pdo->prepare(
            "SELECT log.record_id AS allocation_id,
                    JSON_UNQUOTE(JSON_EXTRACT(log.new_values, '$.student_id')) AS student_id,
                    JSON_UNQUOTE(JSON_EXTRACT(log.new_values, '$.student_name')) AS student_name,
                    JSON_UNQUOTE(JSON_EXTRACT(log.new_values, '$.reason')) AS reason,
                    JSON_UNQUOTE(JSON_EXTRACT(log.new_values, '$.grounds')) AS grounds,
                    JSON_UNQUOTE(JSON_EXTRACT(log.new_values, '$.effective_date')) AS effective_date,
                    log.created_at
             FROM audit_logs log
             WHERE log.module = 'hostel'
               AND log.action = 'WARDEN_BOARDER_EXPELLED'
               AND JSON_UNQUOTE(JSON_EXTRACT(log.new_values, '$.hostel_id')) = :hostel_id
             ORDER BY log.created_at DESC
             LIMIT 50"
        );
        $expulsionStatement->execute([':hostel_id' => (string) $hostelId]);
        $expulsions = $expulsionStatement->fetchAll(PDO::FETCH_ASSOC);

        srmsSessionJson([
            'status' => 'success',
            'data' => [
                'hostel' => [
                    'hostel_id' => $hostelId,
                    'hostel_name' => srmsCleanHostelDisplayName(
                        (string) $hostelRow['hostel_code'],
                        (string) $hostelRow['hostel_name'],
                    ),
                ],
                'boarders' => $boarders,
                'expulsions' => $expulsions,
            ],
        ]);
    } catch (Throwable $exception) {
        error_log('SRMS Warden boarder directory failed: ' . $exception->getMessage());
        srmsSessionJson(['status' => 'error', 'message' => 'Unable to load the assigned hostel boarder workflow.'], 503);
    }
}

requireSrmsCsrfToken();
$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    srmsSessionJson(['status' => 'error', 'message' => 'Invalid JSON request.'], 400);
}

$action = $input['action'] ?? null;
if (!is_string($action)) {
    srmsSessionJson(['status' => 'error', 'message' => 'Choose a supported boarder action.'], 400);
}

if ($action === 'register') {
    srmsSessionJson([
        'status' => 'error',
        'message' => 'New students cannot be created through the Warden boarder workflow. Register the student through the authorised admissions process, then allocate that existing student using Room Allocation.',
    ], 410);
}

if ($action === 'expel') {
    $allocationId = filter_var($input['allocation_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $reason = trim((string) ($input['reason'] ?? ''));
    $grounds = trim((string) ($input['grounds'] ?? ''));
    $effectiveDate = trim((string) ($input['effective_date'] ?? ''));
    $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $effectiveDate);
    if (($input['confirmed'] ?? false) !== true) {
        srmsSessionJson(['status' => 'error', 'message' => 'Confirm the expulsion details before saving.'], 422);
    }
    if (!is_int($allocationId)) {
        srmsSessionJson(['status' => 'error', 'message' => 'Select an active boarder allocation.'], 422);
    }
    if ($reason === '' || strlen($reason) > 255 || $grounds === '' || strlen($grounds) > 4000) {
        srmsSessionJson(['status' => 'error', 'message' => 'Enter a reason and grounds within the supported lengths.'], 422);
    }
    if (!$dateValue || $dateValue->format('Y-m-d') !== $effectiveDate || $dateValue > new DateTimeImmutable('today')) {
        srmsSessionJson(['status' => 'error', 'message' => 'The effective date must be a valid date no later than today.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $allocationStatement = $pdo->prepare(
            "SELECT ra.allocation_id, ra.student_id, ra.hostel_id,
                    ra.allocation_start_date, ra.allocation_status,
                    CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                    p.department_id
             FROM room_allocations ra
             INNER JOIN students s ON s.student_id = ra.student_id
             INNER JOIN programs p ON p.program_id = s.program_id
             WHERE ra.allocation_id = :allocation_id
               AND ra.hostel_id = :hostel_id
               AND ra.allocation_status = 'ACTIVE'
             FOR UPDATE"
        );
        $allocationStatement->execute([
            ':allocation_id' => $allocationId,
            ':hostel_id' => $hostelId,
        ]);
        $allocation = $allocationStatement->fetch(PDO::FETCH_ASSOC);
        if (!$allocation) {
            throw new InvalidArgumentException('The selected active boarder is outside your assigned hostel.');
        }
        if ($effectiveDate < (string) $allocation['allocation_start_date']) {
            throw new InvalidArgumentException('The effective date cannot precede the room allocation start date.');
        }

        $vcStatement = $pdo->query(
            "SELECT DISTINCT u.user_id
             FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.user_id
             INNER JOIN roles r ON r.role_id = ur.role_id
             WHERE r.role_name = 'VICE_CHANCELLOR' AND u.is_active = 1"
        );
        $vcIds = array_map('intval', $vcStatement->fetchAll(PDO::FETCH_COLUMN));

        $hodStatement = $pdo->prepare(
            "SELECT DISTINCT u.user_id
             FROM teaching_assignments ta
             INNER JOIN staff_profiles sp ON sp.staff_id = ta.staff_id
             INNER JOIN users u ON u.user_id = sp.user_id AND u.is_active = 1
             INNER JOIN user_roles ur ON ur.user_id = u.user_id
             INNER JOIN roles role ON role.role_id = ur.role_id AND role.role_name = 'HOD'
             WHERE ta.teaching_department_id = :department_id
               AND ta.status = 'ACTIVE'
               AND sp.status = 'ACTIVE'"
        );
        $hodStatement->execute([':department_id' => (int) $allocation['department_id']]);
        $hodIds = array_map('intval', $hodStatement->fetchAll(PDO::FETCH_COLUMN));
        if ($vcIds === [] || $hodIds === []) {
            throw new DomainException('The relevant VC or HOD notification recipient is not provisioned. No expulsion was recorded.');
        }

        $parentStatement = $pdo->prepare(
            "SELECT DISTINCT u.user_id
             FROM parent_student_relationships relationship
             INNER JOIN parents parent ON parent.parent_id = relationship.parent_id
             INNER JOIN users u ON u.user_id = parent.user_id AND u.is_active = 1
             INNER JOIN user_roles ur ON ur.user_id = u.user_id
             INNER JOIN roles role ON role.role_id = ur.role_id AND role.role_name = 'PARENT'
             WHERE relationship.student_id = :student_id
               AND parent.status = 'ACTIVE'
               AND parent.user_id IS NOT NULL"
        );
        $parentStatement->execute([':student_id' => (int) $allocation['student_id']]);
        $parentIds = array_map('intval', $parentStatement->fetchAll(PDO::FETCH_COLUMN));

        $updateAllocation = $pdo->prepare(
            "UPDATE room_allocations
             SET allocation_status = 'ENDED',
                 allocation_end_date = :effective_date,
                 remarks = CONCAT_WS('\n', NULLIF(remarks, ''), :reason)
             WHERE allocation_id = :allocation_id
               AND hostel_id = :hostel_id
               AND allocation_status = 'ACTIVE'"
        );
        $updateAllocation->execute([
            ':effective_date' => $effectiveDate,
            ':reason' => 'Expulsion: ' . $reason,
            ':allocation_id' => $allocationId,
            ':hostel_id' => $hostelId,
        ]);
        if ($updateAllocation->rowCount() !== 1) {
            throw new RuntimeException('The boarder allocation changed during the expulsion request.');
        }

        $auditStatement = $pdo->prepare(
            "INSERT INTO audit_logs
                (user_id, action, module, table_name, record_id, old_values,
                 new_values, ip_address, user_agent)
             VALUES
                (:user_id, 'WARDEN_BOARDER_EXPELLED', 'hostel',
                 'room_allocations', :record_id, :old_values, :new_values,
                 :ip_address, :user_agent)"
        );
        $auditStatement->execute([
            ':user_id' => $userId,
            ':record_id' => $allocationId,
            ':old_values' => json_encode([
                'allocation_status' => 'ACTIVE',
                'allocation_end_date' => null,
            ], JSON_THROW_ON_ERROR),
            ':new_values' => json_encode([
                'allocation_status' => 'ENDED',
                'student_id' => (int) $allocation['student_id'],
                'student_name' => $allocation['student_name'],
                'hostel_id' => $hostelId,
                'reason' => $reason,
                'grounds' => $grounds,
                'effective_date' => $effectiveDate,
            ], JSON_THROW_ON_ERROR),
            ':ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
            ':user_agent' => substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 500),
        ]);

        $lifecycleResult = srmsSynchronizeStudentAccountLifecycle(
            $pdo,
            (int) $allocation['student_id'],
            $allocationId,
            $userId,
            'The active hostel allocation was ended by expulsion.',
        );

        $notificationStatement = $pdo->prepare(
            "INSERT INTO notifications (user_id, title, message, notification_type)
             VALUES (:user_id, :title, :message, 'HOSTEL_EXPULSION')"
        );
        $notificationUserIds = array_values(array_unique(array_merge($vcIds, $hodIds, $parentIds)));
        foreach ($notificationUserIds as $notificationUserId) {
            $notificationStatement->execute([
                ':user_id' => $notificationUserId,
                ':title' => 'Hostel boarder expulsion recorded',
                ':message' => sprintf(
                    '%s has an expulsion effective %s. Review the authorized hostel record for details.',
                    $allocation['student_name'],
                    $effectiveDate,
                ),
            ]);
        }

        $pdo->commit();
        srmsSessionJson([
            'status' => 'success',
            'message' => 'Expulsion was recorded, the allocation was ended, and notifications were queued.',
            'account_lifecycle' => [
                'status' => $lifecycleResult['status'],
                'created' => $lifecycleResult['created'],
                'reactivated' => $lifecycleResult['reactivated'],
            ],
        ]);
    } catch (InvalidArgumentException | DomainException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        srmsSessionJson(['status' => 'error', 'message' => $exception->getMessage()], 422);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('SRMS Warden expulsion failed: ' . $exception->getMessage());
        srmsSessionJson(['status' => 'error', 'message' => 'Unable to record the expulsion. No changes were committed.'], 503);
    }
}

srmsSessionJson(['status' => 'error', 'message' => 'Unsupported boarder action.'], 400);
