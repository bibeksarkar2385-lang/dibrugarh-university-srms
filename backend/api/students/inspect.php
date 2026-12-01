<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/academic_dashboard_scope.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    srmsSessionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsRole('HOD');
$user = getCurrentSrmsUser();
if ($user === null || ($user['active_portal'] ?? null) !== 'HOD') {
    srmsSessionJson(['status' => 'error', 'message' => 'An active HOD session is required.'], 403);
}

$studentIdInput = $_GET['student_id'] ?? null;
$studentId = is_string($studentIdInput)
    ? filter_var($studentIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
    : false;
$applicationIdInput = $_GET['application_id'] ?? null;
$applicationId = null;
if ($applicationIdInput !== null) {
    $applicationId = is_string($applicationIdInput)
        ? filter_var($applicationIdInput, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]])
        : false;
}
if (!is_int($studentId) || ($applicationIdInput !== null && !is_int($applicationId))) {
    srmsSessionJson(['status' => 'error', 'message' => 'A valid student_id is required.'], 400);
}

$decodeJson = static function (mixed $value): array {
    if (!is_string($value) || $value === '') {
        return [];
    }
    $decoded = json_decode($value, true);
    return is_array($decoded) ? $decoded : [];
};

$safeAuditValues = static function (array $values): array {
    $allowed = [
        'status',
        'registration_status',
        'admission_status',
        'admission_code',
        'registration_no',
        'roll_no',
        'preferred_hostel_id',
        'preferred_hostel',
        'alternative_hostel_id',
        'alternative_hostel',
        'alternate_hostel_id',
        'alternate_hostel',
        'alternative_preference',
        'allocation_status',
        'allocation_start_date',
        'allocation_end_date',
        'effective_date',
        'room_id',
        'room_number',
        'block_id',
        'block_name',
        'floor_id',
        'floor_name',
        'hostel_id',
        'hostel_name',
        'application_id',
        'student_id',
        'admission_id',
        'allocation_id',
    ];
    $safe = [];
    foreach ($allowed as $key) {
        if (array_key_exists($key, $values) && (is_scalar($values[$key]) || $values[$key] === null)) {
            $safe[$key] = $values[$key];
        }
    }
    foreach (['previous_room', 'new_room'] as $key) {
        if (isset($values[$key]) && is_array($values[$key])) {
            $nested = [];
            foreach (['hostel_id', 'hostel_name', 'block_id', 'block_name', 'floor_id', 'floor_name', 'room_id', 'room_number'] as $nestedKey) {
                if (array_key_exists($nestedKey, $values[$key]) && (is_scalar($values[$key][$nestedKey]) || $values[$key][$nestedKey] === null)) {
                    $nested[$nestedKey] = $values[$key][$nestedKey];
                }
            }
            if ($nested !== []) {
                $safe[$key] = $nested;
            }
        }
    }
    return $safe;
};

try {
    $pdo = getDatabaseConnection();
    $departmentIds = srmsAcademicDashboardDepartmentIds($pdo, (int) $user['user_id']);
    $activeDepartmentId = filter_var(
        $user['active_department_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]],
    );
    $scope = srmsResolveAcademicDashboardScope(
        $user['roles'],
        $departmentIds,
        is_int($activeDepartmentId) ? $activeDepartmentId : null,
        'HOD',
    );
    if ($scope['access'] === 'denied' || !is_int($scope['department_id'])) {
        srmsSessionJson([
            'status' => 'error',
            'message' => $scope['message'] ?: 'No authorized department scope is available.',
        ], 403);
    }

    $studentStatement = $pdo->prepare(
        "SELECT student.student_id,
                student.first_name,
                student.middle_name,
                student.last_name,
                student.date_of_birth,
                student.gender,
                student.phone,
                student.email,
                student.registration_no,
                student.roll_no,
                student.admission_date,
                student.student_status,
                student.created_at,
                program.program_id,
                program.program_code,
                program.program_name,
                department.department_id,
                department.department_name,
                profile.permanent_address,
                profile.correspondence_address
         FROM students student
         INNER JOIN programs program ON program.program_id = student.program_id
         INNER JOIN departments department ON department.department_id = program.department_id
         LEFT JOIN student_profile_details profile ON profile.student_id = student.student_id
         WHERE student.student_id = :student_id
           AND department.department_id = :department_id
         LIMIT 1"
    );
    $studentStatement->execute([
        ':student_id' => $studentId,
        ':department_id' => $scope['department_id'],
    ]);
    $student = $studentStatement->fetch(PDO::FETCH_ASSOC);
    if (!$student) {
        srmsSessionJson(['status' => 'error', 'message' => 'Student not found in your authorized department.'], 404);
    }
    $student['student_id'] = (int) $student['student_id'];
    $student['program_id'] = (int) $student['program_id'];
    $student['department_id'] = (int) $student['department_id'];
    $student['full_name'] = trim(implode(' ', array_filter([
        $student['first_name'],
        $student['middle_name'],
        $student['last_name'],
    ], static fn(mixed $part): bool => is_string($part) && trim($part) !== '')));

    $admissionStatement = $pdo->prepare(
        "SELECT admission_id, admission_year, program_code, admission_code,
                semester_number, parent_name, parent_phone,
                admission_status, registration_status, created_at
         FROM student_admissions
         WHERE student_id = :student_id
         ORDER BY admission_year DESC, admission_id DESC"
    );
    $admissionStatement->execute([':student_id' => $studentId]);
    $admissions = $admissionStatement->fetchAll(PDO::FETCH_ASSOC);
    $admissionIds = array_map(static fn(array $row): int => (int) $row['admission_id'], $admissions);
    foreach ($admissions as &$admission) {
        $admission['admission_id'] = (int) $admission['admission_id'];
        $admission['admission_year'] = (int) $admission['admission_year'];
        $admission['semester_number'] = (int) $admission['semester_number'];
    }
    unset($admission);

    $sessionStatement = $pdo->prepare(
        "SELECT academic_session, enrolment_type, start_date, end_date, status
         FROM student_session_enrolments
         WHERE student_id = :student_id
         ORDER BY COALESCE(start_date, '1000-01-01') DESC, enrolment_id DESC"
    );
    $sessionStatement->execute([':student_id' => $studentId]);
    $academicSessions = $sessionStatement->fetchAll(PDO::FETCH_ASSOC);

    $parentStatement = $pdo->prepare(
        "SELECT relationship.relationship_type,
                relationship.is_primary_contact,
                parent.parent_name,
                parent.relationship,
                parent.phone,
                parent.email,
                parent.address,
                parent.status
         FROM parent_student_relationships relationship
         INNER JOIN parents parent ON parent.parent_id = relationship.parent_id
         WHERE relationship.student_id = :student_id
         ORDER BY relationship.is_primary_contact DESC, relationship.relationship_id"
    );
    $parentStatement->execute([':student_id' => $studentId]);
    $parents = $parentStatement->fetchAll(PDO::FETCH_ASSOC);

    $applicationStatement = $pdo->prepare(
        "SELECT application.application_id,
                application.student_id,
                application.preferred_hostel_id,
                hostel.hostel_name AS preferred_hostel_name,
                application.application_date,
                application.reason,
                application.status,
                application.remarks,
                application.created_at,
                application.updated_at
         FROM hostel_applications application
         LEFT JOIN hostels hostel ON hostel.hostel_id = application.preferred_hostel_id
         WHERE application.student_id = :student_id
         ORDER BY application.application_date DESC, application.application_id DESC"
    );
    $applicationStatement->execute([':student_id' => $studentId]);
    $applications = $applicationStatement->fetchAll(PDO::FETCH_ASSOC);
    $applicationIds = array_map(static fn(array $row): int => (int) $row['application_id'], $applications);
    foreach ($applications as &$application) {
        $application['application_id'] = (int) $application['application_id'];
        $application['application_reference'] = 'HOSTEL-' . str_pad(
            (string) $application['application_id'],
            8,
            '0',
            STR_PAD_LEFT,
        );
        $application['preferred_hostel_id'] = $application['preferred_hostel_id'] === null
            ? null
            : (int) $application['preferred_hostel_id'];
    }
    unset($application);
    if (is_int($applicationId) && !in_array($applicationId, $applicationIds, true)) {
        srmsSessionJson(['status' => 'error', 'message' => 'Application not found for this student.'], 404);
    }

    $decisionsByApplication = [];
    if ($applicationIds !== []) {
        $decisionPlaceholders = implode(',', array_fill(0, count($applicationIds), '?'));
        $decisionStatement = $pdo->prepare(
            "SELECT decision_id, application_id, decision, decision_date, remarks
             FROM admission_decisions
             WHERE application_id IN ({$decisionPlaceholders})
             ORDER BY decision_date, decision_id"
        );
        $decisionStatement->execute($applicationIds);
        foreach ($decisionStatement->fetchAll(PDO::FETCH_ASSOC) as $decision) {
            $decision['decision_id'] = (int) $decision['decision_id'];
            $decision['application_id'] = (int) $decision['application_id'];
            $decisionsByApplication[$decision['application_id']][] = $decision;
        }
    }

    $hostelIds = array_values(array_unique(array_filter(
        array_map(
            static fn(array $row): int => (int) ($row['preferred_hostel_id'] ?? 0),
            $applications,
        ),
        static fn(int $id): bool => $id > 0,
    )));
    $wardensByHostel = [];
    if ($hostelIds !== []) {
        $hostelPlaceholders = implode(',', array_fill(0, count($hostelIds), '?'));
        $wardenStatement = $pdo->prepare(
            "SELECT assignment.hostel_id,
                    TRIM(CONCAT_WS(' ', staff.first_name, staff.middle_name, staff.last_name)) AS warden_name
             FROM warden_assignments assignment
             INNER JOIN staff_profiles staff ON staff.staff_id = assignment.staff_id
             WHERE assignment.hostel_id IN ({$hostelPlaceholders})
               AND assignment.assignment_type = 'WARDEN'
               AND assignment.status = 'ACTIVE'
               AND assignment.start_date <= CURRENT_DATE
               AND (assignment.end_date IS NULL OR assignment.end_date >= CURRENT_DATE)
               AND staff.status = 'ACTIVE'
             ORDER BY assignment.start_date DESC, assignment.assignment_id DESC"
        );
        $wardenStatement->execute($hostelIds);
        foreach ($wardenStatement->fetchAll(PDO::FETCH_ASSOC) as $warden) {
            $wardensByHostel[(int) $warden['hostel_id']][] = (string) $warden['warden_name'];
        }
    }

    $allocationStatement = $pdo->prepare(
        "SELECT allocation.allocation_id,
                allocation.application_id,
                allocation.allocation_start_date,
                allocation.allocation_end_date,
                allocation.allocation_status,
                allocation.allocation_reason,
                allocation.remarks,
                allocation.created_at,
                hostel.hostel_name,
                block.block_name,
                floor.floor_name,
                room.room_number
         FROM room_allocations allocation
         LEFT JOIN hostels hostel ON hostel.hostel_id = allocation.hostel_id
         LEFT JOIN blocks block ON block.block_id = allocation.block_id
         LEFT JOIN floors floor ON floor.floor_id = allocation.floor_id
         LEFT JOIN rooms room ON room.room_id = allocation.room_id
         WHERE allocation.student_id = :student_id
         ORDER BY allocation.allocation_start_date DESC, allocation.allocation_id DESC"
    );
    $allocationStatement->execute([':student_id' => $studentId]);
    $allocations = $allocationStatement->fetchAll(PDO::FETCH_ASSOC);
    $allocationIds = array_map(static fn(array $row): int => (int) $row['allocation_id'], $allocations);
    foreach ($allocations as &$allocation) {
        $allocation['allocation_id'] = (int) $allocation['allocation_id'];
        $allocation['application_id'] = $allocation['application_id'] === null
            ? null
            : (int) $allocation['application_id'];
    }
    unset($allocation);

    $ncDcStatement = $pdo->prepare(
        "SELECT record_id, record_type, effective_date, academic_session, reason,
                reference_number, status, resolution_remarks, resolved_at, created_at
         FROM student_nc_dc_records
         WHERE student_id = :student_id
         ORDER BY effective_date DESC, record_id DESC"
    );
    $ncDcStatement->execute([':student_id' => $studentId]);
    $ncDcRecords = $ncDcStatement->fetchAll(PDO::FETCH_ASSOC);

    $resultStatement = $pdo->prepare(
        "SELECT result.result_id, result.sgpa, result.cgpa, result.result_status,
                result.remarks, semester.semester_number, semester.academic_year
         FROM student_academic_results result
         INNER JOIN academic_semesters semester ON semester.semester_id = result.semester_id
         WHERE result.student_id = :student_id
         ORDER BY semester.academic_year DESC, semester.semester_number DESC, result.result_id DESC"
    );
    $resultStatement->execute([':student_id' => $studentId]);
    $academicResults = $resultStatement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($academicResults as &$result) {
        $result['result_id'] = (int) $result['result_id'];
        $result['semester_number'] = (int) $result['semester_number'];
        $result['sgpa'] = $result['sgpa'] === null ? null : (float) $result['sgpa'];
        $result['cgpa'] = $result['cgpa'] === null ? null : (float) $result['cgpa'];
    }
    unset($result);

    $auditRecordIds = [
        'students' => [$studentId],
        'student_admissions' => $admissionIds,
        'hostel_applications' => $applicationIds,
        'room_allocations' => $allocationIds,
    ];
    $auditConditions = [];
    $auditParameters = [];
    $placeholderIndex = 0;
    foreach ($auditRecordIds as $tableName => $recordIds) {
        if ($recordIds === []) {
            continue;
        }
        $placeholders = [];
        foreach ($recordIds as $recordId) {
            $placeholder = ':audit_id_' . $placeholderIndex++;
            $placeholders[] = $placeholder;
            $auditParameters[$placeholder] = $recordId;
        }
        $tablePlaceholder = ':audit_table_' . count($auditConditions);
        $auditParameters[$tablePlaceholder] = $tableName;
        $auditConditions[] = "(table_name = {$tablePlaceholder} AND record_id IN (" . implode(',', $placeholders) . '))';
    }
    $auditLogs = [];
    if ($auditConditions !== []) {
        $auditStatement = $pdo->prepare(
            "SELECT action, module, table_name, record_id, old_values, new_values, created_at
             FROM audit_logs
             WHERE " . implode(' OR ', $auditConditions) . '
             ORDER BY created_at, audit_id'
        );
        $auditStatement->execute($auditParameters);
        foreach ($auditStatement->fetchAll(PDO::FETCH_ASSOC) as $log) {
            $auditLogs[] = [
                'action' => (string) $log['action'],
                'module' => $log['module'],
                'table_name' => $log['table_name'],
                'record_id' => $log['record_id'] === null ? null : (int) $log['record_id'],
                'old_values' => $safeAuditValues($decodeJson($log['old_values'])),
                'new_values' => $safeAuditValues($decodeJson($log['new_values'])),
                'created_at' => $log['created_at'],
            ];
        }
    }

    $admissionHistory = [];
    if ($admissionIds !== []) {
        $admissionPlaceholders = implode(',', array_fill(0, count($admissionIds), '?'));
        $historyStatement = $pdo->prepare(
            "SELECT history.event_type, history.details, history.created_at
             FROM student_admission_history history
             WHERE history.admission_id IN ({$admissionPlaceholders})
             ORDER BY history.created_at, history.history_id"
        );
        $historyStatement->execute($admissionIds);
        foreach ($historyStatement->fetchAll(PDO::FETCH_ASSOC) as $history) {
            $admissionHistory[] = [
                'event_type' => (string) $history['event_type'],
                'details' => $safeAuditValues($decodeJson($history['details'])),
                'created_at' => $history['created_at'],
            ];
        }
    }

    $hostelNames = [];
    $historicalHostelIds = [];
    foreach ($auditLogs as $log) {
        foreach ([$log['old_values'], $log['new_values']] as $values) {
            foreach (['preferred_hostel_id', 'alternative_hostel_id', 'alternate_hostel_id', 'hostel_id'] as $key) {
                if (isset($values[$key]) && filter_var($values[$key], FILTER_VALIDATE_INT) !== false) {
                    $historicalHostelIds[] = (int) $values[$key];
                }
            }
        }
    }
    $hostelIds = array_values(array_unique(array_merge($hostelIds, $historicalHostelIds)));
    if ($hostelIds !== []) {
        $hostelPlaceholders = implode(',', array_fill(0, count($hostelIds), '?'));
        $hostelNameStatement = $pdo->prepare(
            "SELECT hostel_id, hostel_name FROM hostels WHERE hostel_id IN ({$hostelPlaceholders})"
        );
        $hostelNameStatement->execute($hostelIds);
        foreach ($hostelNameStatement->fetchAll(PDO::FETCH_ASSOC) as $hostel) {
            $hostelNames[(int) $hostel['hostel_id']] = (string) $hostel['hostel_name'];
        }
    }

    $preferenceHistoryByApplication = [];
    foreach ($auditLogs as $log) {
        if ($log['table_name'] !== 'hostel_applications' || $log['record_id'] === null) {
            continue;
        }
        $changes = [];
        foreach (['old_values' => 'Previous', 'new_values' => 'Updated'] as $side => $label) {
            $values = $log[$side];
            foreach ([
                'preferred_hostel_id' => 'preferred',
                'alternative_hostel_id' => 'alternative',
                'alternate_hostel_id' => 'alternative',
            ] as $key => $type) {
                if (!isset($values[$key])) {
                    continue;
                }
                $hostelId = (int) $values[$key];
                $changes[$label . ' ' . $type . ' preference'] = $hostelNames[$hostelId] ?? ('Hostel #' . $hostelId);
            }
            foreach (['preferred_hostel', 'alternative_hostel', 'alternate_hostel', 'alternative_preference'] as $key) {
                if (isset($values[$key]) && is_string($values[$key])) {
                    $changes[$label . ' preference'] = $values[$key];
                }
            }
        }
        if ($changes !== []) {
            $preferenceHistoryByApplication[$log['record_id']][] = [
                'action' => $log['action'],
                'changed_at' => $log['created_at'],
                'changes' => $changes,
            ];
        }
    }

    foreach ($applications as &$application) {
        $appId = (int) $application['application_id'];
        $preferredHostelId = $application['preferred_hostel_id'];
        $application['assigned_wardens'] = $preferredHostelId === null
            ? []
            : ($wardensByHostel[$preferredHostelId] ?? []);
        $application['decisions'] = $decisionsByApplication[$appId] ?? [];
        $application['preference_history'] = $preferenceHistoryByApplication[$appId] ?? [];
    }
    unset($application);

    $activity = [];
    if (is_string($student['created_at']) && $student['created_at'] !== '') {
        $activity[] = [
            'type' => 'STUDENT_REGISTERED',
            'occurred_at' => $student['created_at'],
            'description' => 'Student record created.',
        ];
    }
    foreach ($admissionHistory as $history) {
        $activity[] = [
            'type' => $history['event_type'],
            'occurred_at' => $history['created_at'],
            'description' => str_replace('_', ' ', strtolower($history['event_type'])),
            'details' => $history['details'],
        ];
    }
    foreach ($applications as $application) {
        $activity[] = [
            'type' => 'HOSTEL_APPLICATION_SUBMITTED',
            'occurred_at' => $application['created_at'],
            'description' => 'Hostel application submitted for ' . ($application['preferred_hostel_name'] ?? 'an unspecified hostel') . '.',
            'application_reference' => $application['application_reference'],
        ];
        foreach ($application['decisions'] as $decision) {
            $activity[] = [
                'type' => 'WARDEN_' . $decision['decision'],
                'occurred_at' => $decision['decision_date'],
                'description' => 'Warden ' . strtolower((string) $decision['decision']) . ' the application.',
                'remarks' => $decision['remarks'],
                'application_reference' => $application['application_reference'],
            ];
        }
    }
    foreach ($allocations as $allocation) {
        $activity[] = [
            'type' => 'ROOM_ALLOCATION_' . $allocation['allocation_status'],
            'occurred_at' => $allocation['created_at'] ?? $allocation['allocation_start_date'],
            'description' => trim(implode(' / ', array_filter([
                $allocation['hostel_name'],
                $allocation['block_name'],
                $allocation['floor_name'],
                $allocation['room_number'] === null ? null : 'Room ' . $allocation['room_number'],
            ], static fn(mixed $part): bool => is_string($part) && $part !== ''))),
            'effective_date' => $allocation['allocation_start_date'],
            'status' => $allocation['allocation_status'],
        ];
    }
    foreach ($auditLogs as $log) {
        $activity[] = [
            'type' => $log['action'],
            'occurred_at' => $log['created_at'],
            'description' => ucfirst(strtolower(str_replace('_', ' ', $log['action']))),
            'changes' => $log['new_values'],
            'table_name' => $log['table_name'],
        ];
    }
    usort(
        $activity,
        static fn(array $left, array $right): int =>
            strcmp((string) ($left['occurred_at'] ?? ''), (string) ($right['occurred_at'] ?? '')),
    );

    srmsSessionJson([
        'status' => 'success',
        'data' => [
            'student' => $student,
            'admissions' => $admissions,
            'academic_sessions' => $academicSessions,
            'parents' => $parents,
            'applications' => $applications,
            'allocations' => $allocations,
            'nc_dc_records' => $ncDcRecords,
            'academic_results' => $academicResults,
            'admission_history' => $admissionHistory,
            'audit_history' => $auditLogs,
            'activity_history' => $activity,
            'selected_application_id' => $applicationId,
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS HOD student inspection failed: ' . $exception->getMessage());
    srmsSessionJson([
        'status' => 'error',
        'message' => 'Unable to load this student inspection record.',
    ], 503);
}
