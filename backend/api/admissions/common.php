<?php

declare(strict_types=1);

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../config/demo_scope.php';

function admissionJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES);
    exit();
}

function admissionInput(): array
{
    $input = json_decode(file_get_contents('php://input') ?: '', true);
    if (!is_array($input)) {
        admissionJson(['status' => 'error', 'message' => 'Invalid JSON request.'], 400);
    }

    return $input;
}

function admissionStaffRoles(): array
{
    return [
        'SYSTEM_ADMIN',
        'REGISTRAR',
        'CHIEF_WARDEN',
        'HOSTEL_WARDEN',
        'ASSOCIATE_CHIEF_WARDEN',
    ];
}

function admissionScopeRoles(): array
{
    return ['HOSTEL_WARDEN', 'ASSOCIATE_CHIEF_WARDEN'];
}

function admissionHostelOptions(PDO $pdo, array $user): array
{
    srmsDemoAssertHostelConfiguration($pdo);
    if (SRMS_DEMO_SCOPE_ENABLED) {
        $allHostelAccess = ($user['active_portal'] ?? null) !== 'HOSTEL_WARDEN'
            && array_intersect(
                ['SYSTEM_ADMIN', 'REGISTRAR', 'CHIEF_WARDEN'],
                $user['roles'],
            ) !== [];

        if ($allHostelAccess) {
            $visibleHostelIds = srmsDemoHostelIds();
        } elseif (($user['active_portal'] ?? null) === 'HOSTEL_WARDEN') {
            $activeHostelId = $user['active_hostel_id'] ?? null;
            $visibleHostelIds = is_int($activeHostelId)
                ? srmsDemoVisibleHostelIds([$activeHostelId])
                : [];
        } else {
            $statement = $pdo->prepare(
                "SELECT DISTINCT wa.hostel_id
                 FROM warden_assignments wa
                 INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
                 WHERE sp.user_id = :user_id
                   AND sp.status = 'ACTIVE'
                   AND wa.status = 'ACTIVE'
                   AND wa.start_date <= CURRENT_DATE
                   AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)"
            );
            $statement->execute([':user_id' => (int) $user['user_id']]);
            $assignedHostelIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
            $visibleHostelIds = srmsDemoVisibleHostelIds($assignedHostelIds);
        }

        return array_map(
            static fn (array $choice): array => [
                'code' => $choice['hostel_code'],
                'name' => $choice['hostel_name'],
                'hostel_ids' => $choice['hostel_ids'],
            ],
            srmsDemoHostelChoices($visibleHostelIds),
        );
    }

    $allHostelAccess = array_intersect(
        ['SYSTEM_ADMIN', 'REGISTRAR', 'CHIEF_WARDEN'],
        $user['roles']
    ) !== [];

    $assignedHostelIds = [];
    if (!$allHostelAccess) {
        if (($user['active_portal'] ?? null) === 'HOSTEL_WARDEN') {
            $activeHostelId = $user['active_hostel_id'] ?? null;
            $assignedHostelIds = is_int($activeHostelId) ? [$activeHostelId] : [];
        } else {
            $statement = $pdo->prepare(
                "SELECT DISTINCT wa.hostel_id
                 FROM warden_assignments wa
                 INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
                 WHERE sp.user_id = :user_id
                   AND sp.status = 'ACTIVE'
                   AND wa.status = 'ACTIVE'
                   AND wa.start_date <= CURRENT_DATE
                   AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)"
            );
            $statement->execute([':user_id' => (int) $user['user_id']]);
            $assignedHostelIds = array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
        }
        if ($assignedHostelIds === []) {
            return [];
        }
    }

    $hostels = $pdo->query(
        "SELECT hostel_id, hostel_code, hostel_name
         FROM hostels
         WHERE status = 'ACTIVE'
           AND (hostel_code = 'MAHCN' OR hostel_code LIKE 'PNGBCN-%')
         ORDER BY hostel_code"
    )->fetchAll(PDO::FETCH_ASSOC);

    $options = [];
    $pngbcnRows = [];
    foreach ($hostels as $hostel) {
        $hostel['hostel_id'] = (int) $hostel['hostel_id'];
        if ($hostel['hostel_code'] === 'MAHCN') {
            if ($allHostelAccess || in_array($hostel['hostel_id'], $assignedHostelIds, true)) {
                $options['MAHCN'] = [
                    'code' => 'MAHCN',
                    'name' => $hostel['hostel_name'],
                    'hostel_ids' => [$hostel['hostel_id']],
                ];
            }
        } elseif (str_starts_with((string) $hostel['hostel_code'], 'PNGBCN-')) {
            $pngbcnRows[] = $hostel;
        }
    }

    $pngbcnIds = array_column($pngbcnRows, 'hostel_id');
    if ($pngbcnRows !== []
        && ($allHostelAccess || array_diff($pngbcnIds, $assignedHostelIds) === [])) {
        $options['PNGBCN'] = [
            'code' => 'PNGBCN',
            'name' => 'PADMANATH GOHAIN BARUAH CHATRA NIVAS (Blocks A, B and C)',
            'hostel_ids' => $pngbcnIds,
        ];
    }

    return array_values($options);
}

function admissionHasHostelAccess(PDO $pdo, array $user, string $hostelCode, ?int $studentId = null): bool
{
    if (($user['active_portal'] ?? null) === 'HOSTEL_WARDEN') {
        $hostelId = filter_var(
            $user['active_hostel_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if (!is_int($hostelId)) {
            return false;
        }

        $assignment = $pdo->prepare(
            "SELECT 1
             FROM warden_assignments assignment
             INNER JOIN staff_profiles staff ON staff.staff_id = assignment.staff_id
             WHERE staff.user_id = :user_id AND staff.status = 'ACTIVE'
               AND assignment.hostel_id = :hostel_id
               AND assignment.assignment_type = 'WARDEN'
               AND assignment.status = 'ACTIVE'
               AND assignment.start_date <= CURRENT_DATE
               AND (assignment.end_date IS NULL OR assignment.end_date >= CURRENT_DATE)
             LIMIT 1"
        );
        $assignment->execute([':user_id' => (int) $user['user_id'], ':hostel_id' => $hostelId]);
        if ($assignment->fetchColumn() === false) {
            return false;
        }

        $physicalHostel = $pdo->prepare(
            "SELECT hostel_code FROM hostels
             WHERE hostel_id = :hostel_id AND status = 'ACTIVE' LIMIT 1"
        );
        $physicalHostel->execute([':hostel_id' => $hostelId]);
        $physicalCode = $physicalHostel->fetchColumn();
        if (!is_string($physicalCode)) {
            return false;
        }
        $codeIsPhysical = hash_equals(strtoupper($physicalCode), strtoupper($hostelCode));
        $group = srmsDemoHostelGroupForId($hostelId);
        $codeIsGroup = $group !== null
            && strtoupper($hostelCode) === strtoupper($group['hostel_code']);
        if (!$codeIsPhysical && !$codeIsGroup) {
            return false;
        }
        if ($studentId === null) {
            return true;
        }
        $applicationScope = $pdo->prepare(
            "SELECT 1
             FROM student_admissions admission
             INNER JOIN hostel_applications application ON application.student_id = admission.student_id
             WHERE admission.student_id = :student_id
               AND admission.hostel_code IN (:hostel_code, :physical_hostel_code)
               AND application.preferred_hostel_id = :hostel_id
             LIMIT 1"
        );
        $applicationScope->execute([
            ':student_id' => $studentId,
            ':hostel_code' => $hostelCode,
            ':physical_hostel_code' => $physicalCode,
            ':hostel_id' => $hostelId,
        ]);
        if ($applicationScope->fetchColumn() !== false) {
            return true;
        }

        $allocationScope = $pdo->prepare(
            "SELECT 1
             FROM room_allocations allocation
             INNER JOIN student_admissions admission ON admission.student_id = allocation.student_id
             WHERE allocation.student_id = :student_id
               AND admission.hostel_code IN (:hostel_code, :physical_hostel_code)
               AND allocation.hostel_id = :hostel_id
               AND allocation.allocation_status = 'ACTIVE'
               AND allocation.allocation_start_date <= CURRENT_DATE
               AND (allocation.allocation_end_date IS NULL OR allocation.allocation_end_date >= CURRENT_DATE)
             LIMIT 1"
        );
        $allocationScope->execute([
            ':student_id' => $studentId,
            ':hostel_code' => $hostelCode,
            ':physical_hostel_code' => $physicalCode,
            ':hostel_id' => $hostelId,
        ]);

        return $allocationScope->fetchColumn() !== false;
    }

    foreach (admissionHostelOptions($pdo, $user) as $option) {
        if ($option['code'] === $hostelCode) {
            return true;
        }
    }

    return false;
}

function admissionRecord(PDO $pdo, string $code): ?array
{
    $statement = $pdo->prepare(
        "SELECT a.admission_id, a.student_id, a.admission_year, a.program_code,
                a.serial_number, a.admission_code, a.full_name, a.department_id,
                d.department_name, p.program_name, a.semester_number,
                a.student_email, a.student_phone, a.parent_name, a.parent_phone,
                a.hostel_code, a.admission_information, a.admission_status,
                a.registration_status, s.registration_no, s.roll_no,
                a.created_at, a.created_by, creator.username AS created_by_username,
                a.registration_updated_at, a.updated_by,
                updater.username AS updated_by_username
         FROM student_admissions a
         INNER JOIN students s ON s.student_id = a.student_id
         INNER JOIN programs p ON p.program_code = a.program_code
         INNER JOIN departments d ON d.department_id = a.department_id
         INNER JOIN users creator ON creator.user_id = a.created_by
         LEFT JOIN users updater ON updater.user_id = a.updated_by
         WHERE a.admission_code = :code
         LIMIT 1"
    );
    $statement->execute([':code' => $code]);
    $record = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$record) {
        return null;
    }

    foreach (['admission_id', 'student_id', 'admission_year', 'serial_number', 'department_id', 'semester_number', 'created_by'] as $field) {
        $record[$field] = (int) $record[$field];
    }
    $record['updated_by'] = $record['updated_by'] === null ? null : (int) $record['updated_by'];

    return $record;
}

function admissionCodeIsValid(string $code): bool
{
    return preg_match('/\A[0-9]{2}[A-Z0-9-]{1,30}[0-9]{5}\z/', $code) === 1;
}

function buildAdmissionCode(int $year, string $programCode, int $serial): string
{
    return sprintf('%02d%s%05d', $year % 100, strtoupper($programCode), $serial);
}
