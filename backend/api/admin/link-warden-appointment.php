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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    srmsSessionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsRole('SYSTEM_ADMIN');
requireSrmsCsrfToken();
require_once __DIR__ . '/../../config/demo_scope.php';

$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    srmsSessionJson(['status' => 'error', 'message' => 'Invalid JSON request.'], 400);
}

$hostelCode = is_string($input['hostel_code'] ?? null)
    ? strtoupper(trim($input['hostel_code']))
    : '';
$staffId = filter_var($input['staff_id'] ?? null, FILTER_VALIDATE_INT);
$userId = filter_var($input['user_id'] ?? null, FILTER_VALIDATE_INT);
$startDate = is_string($input['start_date'] ?? null)
    ? trim($input['start_date'])
    : '';
$parsedStartDate = DateTimeImmutable::createFromFormat('!Y-m-d', $startDate);

if (
    !in_array($hostelCode, ['MAHCN', 'PNGBCN', 'JCN', 'PNGBCN-C'], true)
    || !$staffId
    || !$userId
    || $parsedStartDate === false
    || $parsedStartDate->format('Y-m-d') !== $startDate
) {
    srmsSessionJson([
        'status' => 'error',
        'message' => 'A supported pending hostel, linked staff and user IDs, and a valid appointment start date are required.',
    ], 422);
}

$logicalCode = $hostelCode === 'PNGBCN-C' ? 'PNGBCN' : $hostelCode;
$group = SRMS_DEMO_HOSTEL_GROUPS[$logicalCode] ?? null;
$pendingNames = [
    'MAHCN' => 'Pranjit Baruah',
    'PNGBCN' => 'Manoj Dutta',
    'JCN' => 'Minakshi Puzari',
];
$expectedName = $pendingNames[$logicalCode] ?? null;
if ($group === null || $expectedName === null) {
    srmsSessionJson(['status' => 'error', 'message' => 'The selected hostel has no approved pending Warden appointment.'], 422);
}

function srmsNormalizeAppointmentName(string $name): string
{
    return strtolower(trim((string) preg_replace('/\s+/', ' ', $name)));
}

try {
    $pdo = getDatabaseConnection();
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'srms_hostel_management') {
        throw new RuntimeException('Refusing to link a Warden account against an unexpected database.');
    }
    $currentDate = (string) $pdo->query('SELECT CURRENT_DATE')->fetchColumn();
    if ($startDate < $currentDate) {
        srmsSessionJson([
            'status' => 'error',
            'message' => 'A newly linked Warden appointment cannot be backdated.',
        ], 422);
    }

    $pdo->beginTransaction();

    $profileStatement = $pdo->prepare(
        "SELECT sp.staff_id, sp.user_id, sp.first_name, sp.middle_name, sp.last_name,
                sp.designation, sp.status AS staff_status, u.is_active AS user_is_active
         FROM staff_profiles sp
         INNER JOIN users u ON u.user_id = sp.user_id
         WHERE sp.staff_id = :staff_id
           AND sp.user_id = :user_id
         FOR UPDATE"
    );
    $profileStatement->execute([
        ':staff_id' => $staffId,
        ':user_id' => $userId,
    ]);
    $profile = $profileStatement->fetch(PDO::FETCH_ASSOC);
    $fullName = $profile
        ? trim(implode(' ', array_filter([
            $profile['first_name'],
            $profile['middle_name'],
            $profile['last_name'],
        ], static fn ($value): bool => is_string($value) && trim($value) !== '')))
        : '';
    if (
        !$profile
        || $profile['staff_status'] !== 'ACTIVE'
        || (int) $profile['user_is_active'] !== 1
        || srmsNormalizeAppointmentName($fullName) !== srmsNormalizeAppointmentName($expectedName)
    ) {
        $pdo->rollBack();
        srmsSessionJson([
            'status' => 'error',
            'message' => 'The selected active staff profile and account do not match the administrator-provided nominee.',
        ], 409);
    }

    $hostelPlaceholders = implode(',', array_fill(0, count($group['hostel_ids']), '?'));
    $hostelStatement = $pdo->prepare(
        "SELECT hostel_id, hostel_code, official_warden_name, status
         FROM hostels
         WHERE hostel_id IN ({$hostelPlaceholders})
         ORDER BY hostel_id
         FOR UPDATE"
    );
    $hostelStatement->execute($group['hostel_ids']);
    $lockedHostels = [];
    foreach ($hostelStatement->fetchAll(PDO::FETCH_ASSOC) as $hostelRow) {
        $lockedHostels[(int) $hostelRow['hostel_id']] = $hostelRow;
    }
    $pendingHostel = $lockedHostels[$group['hostel_id']] ?? null;
    if (
        count($lockedHostels) !== count($group['hostel_ids'])
        || !$pendingHostel
        || $pendingHostel['status'] !== 'ACTIVE'
        || $pendingHostel['official_warden_name'] !== $expectedName
        || !in_array($pendingHostel['hostel_code'], ['MAHCN', 'JCN', 'PNGBCN-C'], true)
        || array_filter(
            $lockedHostels,
            static fn (array $hostelRow): bool => $hostelRow['status'] !== 'ACTIVE',
        ) !== []
    ) {
        $pdo->rollBack();
        srmsSessionJson([
            'status' => 'error',
            'message' => 'The stored pending nominee no longer matches the approved appointment.',
        ], 409);
    }

    $scopePlaceholders = implode(',', array_fill(0, count($group['hostel_ids']), '?'));
    $otherAssignmentStatement = $pdo->prepare(
        "SELECT assignment_id
         FROM warden_assignments
         WHERE staff_id = ?
           AND assignment_type = 'WARDEN'
           AND status = 'ACTIVE'
           AND (end_date IS NULL OR end_date >= ?)
           AND hostel_id NOT IN ({$scopePlaceholders})
         FOR UPDATE"
    );
    $otherAssignmentStatement->execute([
        (int) $staffId,
        $startDate,
        ...$group['hostel_ids'],
    ]);
    if ($otherAssignmentStatement->fetchColumn() !== false) {
        $pdo->rollBack();
        srmsSessionJson([
            'status' => 'error',
            'message' => 'The selected staff member already has an overlapping Warden appointment outside this explicitly assigned hostel group.',
        ], 409);
    }

    $roleStatement = $pdo->prepare(
        "SELECT role_id FROM roles WHERE role_name = 'HOSTEL_WARDEN' FOR UPDATE"
    );
    $roleStatement->execute();
    $wardenRoleId = $roleStatement->fetchColumn();
    if ($wardenRoleId === false) {
        throw new RuntimeException('The HOSTEL_WARDEN role is not configured.');
    }

    $roleCheck = $pdo->prepare(
        'SELECT 1 FROM user_roles WHERE user_id = :user_id AND role_id = :role_id FOR UPDATE'
    );
    $roleCheck->execute([':user_id' => $userId, ':role_id' => $wardenRoleId]);
    $roleAlreadyAssigned = $roleCheck->fetchColumn() !== false;
    if (!$roleAlreadyAssigned) {
        $grantRole = $pdo->prepare(
            'INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)'
        );
        $grantRole->execute([':user_id' => $userId, ':role_id' => $wardenRoleId]);
    }

    $assignmentLookup = $pdo->prepare(
        "SELECT assignment_id, staff_id, start_date
         FROM warden_assignments
         WHERE hostel_id = :hostel_id
           AND assignment_type = 'WARDEN'
           AND status = 'ACTIVE'
           AND (end_date IS NULL OR end_date >= :start_date)
         ORDER BY assignment_id
         FOR UPDATE"
    );
    $insertAssignment = $pdo->prepare(
        "INSERT INTO warden_assignments
            (staff_id, hostel_id, assignment_type, start_date, status, remarks)
         VALUES
            (:staff_id, :hostel_id, 'WARDEN', :start_date, 'ACTIVE',
             'Linked to the administrator-provided pending nominee after verifying the existing active staff profile and account.')"
    );
    $insertAudit = $pdo->prepare(
        'INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, old_values, new_values, ip_address, user_agent)
         VALUES
            (:user_id, :action, \'hostels\', :table_name, :record_id, :old_values, :new_values, :ip_address, :user_agent)'
    );

    $createdAssignments = [];
    foreach ($group['hostel_ids'] as $targetHostelId) {
        $assignmentLookup->execute([
            ':hostel_id' => $targetHostelId,
            ':start_date' => $startDate,
        ]);
        $overlapping = $assignmentLookup->fetchAll(PDO::FETCH_ASSOC);
        if ($overlapping !== []) {
            $sameExistingAssignment = count($overlapping) === 1
                && (int) $overlapping[0]['staff_id'] === (int) $staffId
                && $overlapping[0]['start_date'] === $startDate;
            if ($sameExistingAssignment) {
                continue;
            }
            $pdo->rollBack();
            srmsSessionJson([
                'status' => 'error',
                'message' => "Hostel ID {$targetHostelId} already has an overlapping Warden appointment.",
            ], 409);
        }

        $insertAssignment->execute([
            ':staff_id' => $staffId,
            ':hostel_id' => $targetHostelId,
            ':start_date' => $startDate,
        ]);
        $assignmentId = (int) $pdo->lastInsertId();
        $auditValues = [
            'assignment_id' => $assignmentId,
            'staff_id' => (int) $staffId,
            'user_id' => (int) $userId,
            'hostel_id' => (int) $targetHostelId,
            'assignment_type' => 'WARDEN',
            'start_date' => $startDate,
            'status' => 'ACTIVE',
            'identity_verified_against_pending_nominee' => true,
        ];
        $insertAudit->execute([
            ':user_id' => (int) getCurrentSrmsUser()['user_id'],
            ':action' => 'LINK_VERIFIED_WARDEN_APPOINTMENT',
            ':table_name' => 'warden_assignments',
            ':record_id' => $assignmentId,
            ':old_values' => null,
            ':new_values' => json_encode($auditValues, JSON_THROW_ON_ERROR),
            ':ip_address' => filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null,
            ':user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
                ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 500)
                : null,
        ]);
        $createdAssignments[] = $assignmentId;
    }

    if (!$roleAlreadyAssigned) {
        $insertAudit->execute([
            ':user_id' => (int) getCurrentSrmsUser()['user_id'],
            ':action' => 'GRANT_HOSTEL_WARDEN_ROLE',
            ':table_name' => 'user_roles',
            ':record_id' => (int) $userId,
            ':old_values' => null,
            ':new_values' => json_encode([
                'user_id' => (int) $userId,
                'role_id' => (int) $wardenRoleId,
                'role_name' => 'HOSTEL_WARDEN',
                'staff_id' => (int) $staffId,
                'hostel_code' => $logicalCode,
            ], JSON_THROW_ON_ERROR),
            ':ip_address' => filter_var($_SERVER['REMOTE_ADDR'] ?? null, FILTER_VALIDATE_IP) ?: null,
            ':user_agent' => isset($_SERVER['HTTP_USER_AGENT'])
                ? substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 500)
                : null,
        ]);
    }

    $pdo->commit();
    srmsSessionJson([
        'status' => 'success',
        'message' => 'Verified Warden identity linked to the explicitly assigned hostel scope.',
        'data' => [
            'warden_name' => $fullName,
            'hostel_code' => $logicalCode,
            'hostel_ids' => $group['hostel_ids'],
            'created_assignment_ids' => $createdAssignments,
            'warden_role_already_present' => $roleAlreadyAssigned,
            'designation' => is_string($profile['designation']) && trim($profile['designation']) !== ''
                ? $profile['designation']
                : null,
        ],
    ]);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('SRMS verified Warden appointment link failed: ' . $exception->getMessage());
    srmsSessionJson([
        'status' => 'error',
        'message' => 'Unable to link the verified Warden appointment.',
    ], 503);
}
