<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/academic_nc_dc_report_scope.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    srmsSessionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['HOD', 'VICE_CHANCELLOR']);

try {
    $user = getCurrentSrmsUser();
    if ($user === null) {
        srmsSessionJson(['status' => 'error', 'message' => 'Authentication is required.'], 401);
    }

    $departmentId = null;
    if (isset($_GET['department_id'])) {
        $departmentId = filter_var(
            $_GET['department_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if (!is_int($departmentId)) {
            srmsSessionJson(['status' => 'error', 'message' => 'Invalid department filter.'], 422);
        }
    }
    $scope = srmsResolveNcDcReportScope($user, $departmentId);
    if (!$scope['allowed']) {
        srmsSessionJson(['status' => 'error', 'message' => $scope['message']], 403);
    }

    $semesterId = null;
    if (isset($_GET['semester_id'])) {
        $semesterId = filter_var(
            $_GET['semester_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if (!is_int($semesterId)) {
            srmsSessionJson(['status' => 'error', 'message' => 'Invalid semester filter.'], 422);
        }
    }
    $studentId = null;
    if (isset($_GET['student_id'])) {
        $studentId = filter_var(
            $_GET['student_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if (!is_int($studentId)) {
            srmsSessionJson(['status' => 'error', 'message' => 'Invalid student filter.'], 422);
        }
    }
    $recordId = null;
    if (isset($_GET['record_id'])) {
        $recordId = filter_var(
            $_GET['record_id'],
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if (!is_int($recordId)) {
            srmsSessionJson(['status' => 'error', 'message' => 'Invalid NC/DC record filter.'], 422);
        }
    }

    $pdo = getDatabaseConnection();
    $conditions = [];
    $params = [];
    if ($scope['department_id'] !== null) {
        $conditions[] = 'program.department_id = :department_id';
        $params[':department_id'] = $scope['department_id'];
    }
    if ($studentId !== null) {
        $conditions[] = 'student.student_id = :student_id';
        $params[':student_id'] = $studentId;
    }
    if ($recordId !== null) {
        $conditions[] = 'record.record_id = :record_id';
        $params[':record_id'] = $recordId;
    }

    $where = $conditions === [] ? '' : 'WHERE ' . implode(' AND ', $conditions);
    $recordsStatement = $pdo->prepare(
        "SELECT record.record_id, record.student_id, record.record_type,
                record.effective_date, record.academic_session, record.reason,
                record.reference_number, record.status, record.created_at,
                student.registration_no, student.roll_no,
                CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name,
                program.program_name, program.program_code,
                department.department_id, department.department_name,
                COALESCE(latest_audit.created_at, record.created_at) AS updated_at,
                COALESCE(
                    NULLIF(TRIM(CONCAT_WS(' ', updater.first_name, updater.middle_name, updater.last_name)), ''),
                    updater_user.username
                ) AS updated_by,
                latest_audit.new_values AS update_metadata
         FROM student_nc_dc_records record
         INNER JOIN students student ON student.student_id = record.student_id
         INNER JOIN programs program ON program.program_id = student.program_id
         INNER JOIN departments department ON department.department_id = program.department_id
         LEFT JOIN audit_logs latest_audit
            ON latest_audit.audit_id = (
                SELECT MAX(audit.audit_id)
                FROM audit_logs audit
                WHERE audit.module = 'academics'
                  AND audit.table_name = 'student_nc_dc_records'
                  AND audit.record_id = record.record_id
            )
         LEFT JOIN users updater_user
            ON updater_user.user_id = COALESCE(latest_audit.user_id, record.issued_by)
         LEFT JOIN staff_profiles updater
            ON updater.staff_id = (
                SELECT MIN(profile.staff_id)
                FROM staff_profiles profile
                WHERE profile.user_id = COALESCE(latest_audit.user_id, record.issued_by)
            )
         {$where}
         ORDER BY record.effective_date DESC, record.record_id DESC"
    );
    $recordsStatement->execute($params);
    $records = $recordsStatement->fetchAll(PDO::FETCH_ASSOC);

    foreach ($records as &$record) {
        $metadata = json_decode((string) ($record['update_metadata'] ?? ''), true);
        unset($record['update_metadata']);
        if (is_array($metadata)) {
            foreach ([
                'semester_id',
                'semester_number',
                'classes_conducted',
                'classes_attended',
                'attendance_percentage',
            ] as $key) {
                if (array_key_exists($key, $metadata)) {
                    $record[$key] = $metadata[$key];
                }
            }
        }
    }
    unset($record);

    if ($semesterId !== null) {
        $records = array_values(array_filter(
            $records,
            static fn (array $record): bool =>
                isset($record['semester_id']) && (int) $record['semester_id'] === $semesterId,
        ));
    }

    $history = null;
    if ($recordId !== null) {
        if ($records === []) {
            srmsSessionJson(['status' => 'error', 'message' => 'NC/DC record not found.'], 404);
        }
        $historyStatement = $pdo->prepare(
            "SELECT audit.action, audit.created_at, audit.old_values, audit.new_values,
                    COALESCE(
                        NULLIF(TRIM(CONCAT_WS(' ', staff.first_name, staff.middle_name, staff.last_name)), ''),
                        account.username
                    ) AS updated_by
             FROM audit_logs audit
             LEFT JOIN users account ON account.user_id = audit.user_id
             LEFT JOIN staff_profiles staff
                ON staff.staff_id = (
                    SELECT MIN(profile.staff_id)
                    FROM staff_profiles profile
                    WHERE profile.user_id = audit.user_id
                )
             WHERE audit.module = 'academics'
               AND audit.table_name = 'student_nc_dc_records'
               AND audit.record_id = :record_id
             ORDER BY audit.audit_id ASC"
        );
        $historyStatement->execute([':record_id' => $recordId]);
        $history = $historyStatement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($history as &$event) {
            $event['old_values'] = $event['old_values'] === null
                ? null
                : json_decode((string) $event['old_values'], true);
            $event['new_values'] = $event['new_values'] === null
                ? null
                : json_decode((string) $event['new_values'], true);
        }
        unset($event);
    }

    $departmentOptionsScope = $user['active_portal'] === 'VICE_CHANCELLOR'
        ? null
        : $scope['department_id'];
    $departmentStatement = $pdo->prepare(
        "SELECT department_id, department_name
         FROM departments
         WHERE status = 'ACTIVE'"
        . ($departmentOptionsScope === null ? ' ORDER BY department_name' : ' AND department_id = :department_id ORDER BY department_name')
    );
    $departmentStatement->execute(
        $departmentOptionsScope === null
            ? []
            : [':department_id' => $departmentOptionsScope],
    );
    $semestersStatement = $pdo->query(
        "SELECT semester_id, academic_year, semester_number
         FROM academic_semesters
         WHERE status = 'COMPLETED'
         ORDER BY academic_year DESC, semester_number DESC"
    );

    srmsSessionJson([
        'status' => 'success',
        'data' => [
            'scope' => $scope['scope'],
            'departments' => $departmentStatement->fetchAll(PDO::FETCH_ASSOC),
            'semesters' => $semestersStatement->fetchAll(PDO::FETCH_ASSOC),
            'records' => $records,
            'history' => $history,
        ],
        'total' => count($records),
    ]);
} catch (Throwable $exception) {
    error_log('SRMS NC/DC report failed: ' . $exception->getMessage());
    srmsSessionJson(['status' => 'error', 'message' => 'Unable to load NC/DC reports.'], 503);
}
