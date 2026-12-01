<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/hod_academic_update_scope.php';
require_once __DIR__ . '/../../middleware/department_directory.php';
require_once __DIR__ . '/../../middleware/hod_nc_dc_helpers.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    srmsSessionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsRole('HOD');
$user = getCurrentSrmsUser();
$departmentId = $user === null ? null : srmsHodAcademicUpdateDepartment($user);
if ($departmentId === null) {
    srmsSessionJson(['status' => 'error', 'message' => 'An authenticated HOD department session is required.'], 403);
}

$pdo = getDatabaseConnection();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $departmentStatement = $pdo->prepare(
            "SELECT department_id, department_name
             FROM departments
             WHERE department_id = :department_id AND status = 'ACTIVE'
             LIMIT 1"
        );
        $departmentStatement->execute([':department_id' => $departmentId]);
        $department = $departmentStatement->fetch(PDO::FETCH_ASSOC);
        $department = $department ? srmsDepartmentDirectoryEntry($department) : null;
        if ($department === null) {
            srmsSessionJson(['status' => 'error', 'message' => 'The assigned department is no longer active.'], 403);
        }

        $studentsStatement = $pdo->prepare(
            "SELECT s.student_id, s.registration_no, s.roll_no,
                    CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                    p.program_name, p.program_code, department.department_name
             FROM students s
             INNER JOIN programs p ON p.program_id = s.program_id
             INNER JOIN departments department ON department.department_id = p.department_id
             WHERE p.department_id = :department_id
               AND p.status = 'ACTIVE'
               AND s.student_status = 'ACTIVE'
             ORDER BY s.roll_no, s.last_name, s.first_name"
        );
        $studentsStatement->execute([':department_id' => $departmentId]);

        $semestersStatement = $pdo->query(
            "SELECT semester_id, academic_year, semester_number, start_date, end_date
             FROM academic_semesters
             WHERE status = 'COMPLETED'
             ORDER BY academic_year DESC, semester_number DESC"
        );

        $recordsStatement = $pdo->prepare(
            "SELECT record.record_id, record.student_id, record.record_type,
                    record.effective_date, record.academic_session, record.reason,
                    record.reference_number, record.status, record.created_at,
                    (SELECT log.new_values
                     FROM audit_logs log
                     WHERE log.module = 'academics'
                       AND log.table_name = 'student_nc_dc_records'
                       AND log.record_id = record.record_id
                     ORDER BY log.audit_id DESC
                     LIMIT 1) AS update_metadata,
                    CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name,
                    student.registration_no
             FROM student_nc_dc_records record
             INNER JOIN students student ON student.student_id = record.student_id
             INNER JOIN programs program ON program.program_id = student.program_id
             WHERE program.department_id = :department_id
               AND record.status = 'ACTIVE'
             ORDER BY record.effective_date DESC, record.record_id DESC
             LIMIT 100"
        );
        $recordsStatement->execute([':department_id' => $departmentId]);
        $records = $recordsStatement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($records as &$record) {
            $metadata = srmsNcDcAuditMetadata(
                is_string($record['update_metadata'] ?? null) ? $record['update_metadata'] : null,
            );
            unset($record['update_metadata']);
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
        unset($record);

        srmsSessionJson([
            'status' => 'success',
            'data' => [
                'department' => $department,
                'students' => $studentsStatement->fetchAll(PDO::FETCH_ASSOC),
                'completed_semesters' => $semestersStatement->fetchAll(PDO::FETCH_ASSOC),
                'active_nc_dc_records' => $records,
            ],
        ]);
    } catch (Throwable $exception) {
        error_log('SRMS HOD update options failed: ' . $exception->getMessage());
        srmsSessionJson(['status' => 'error', 'message' => 'Unable to load HOD academic update options.'], 503);
    }
}

requireSrmsCsrfToken();
$input = json_decode(file_get_contents('php://input') ?: '', true);
if (!is_array($input)) {
    srmsSessionJson(['status' => 'error', 'message' => 'Invalid JSON request.'], 400);
}

$action = $input['action'] ?? null;
if (!is_string($action)) {
    srmsSessionJson(['status' => 'error', 'message' => 'Choose an academic update action.'], 400);
}

if ($action === 'nc_dc_save') {
    $studentId = filter_var($input['student_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $recordId = filter_var($input['record_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $semesterId = filter_var($input['semester_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $recordType = strtoupper(trim((string) ($input['record_type'] ?? '')));
    $effectiveDate = trim((string) ($input['effective_date'] ?? ''));
    $reason = trim((string) ($input['reason'] ?? ''));
    $referenceNumber = trim((string) ($input['reference_number'] ?? ''));
    $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $effectiveDate);

    if (!is_int($studentId) || !in_array($recordType, ['NC', 'DC'], true)) {
        srmsSessionJson(['status' => 'error', 'message' => 'Select a department student and NC/DC record type.'], 422);
    }
    if (!$dateValue || $dateValue->format('Y-m-d') !== $effectiveDate) {
        srmsSessionJson(['status' => 'error', 'message' => 'Enter a valid effective date.'], 422);
    }
    if (!is_int($semesterId)) {
        srmsSessionJson(['status' => 'error', 'message' => 'Select a completed semester.'], 422);
    }
    if ($reason === '' || strlen($reason) > 4000 || strlen($referenceNumber) > 100) {
        srmsSessionJson(['status' => 'error', 'message' => 'Enter a reason and valid reference details.'], 422);
    }
    if (array_key_exists('record_id', $input) && !is_int($recordId)) {
        srmsSessionJson(['status' => 'error', 'message' => 'The selected NC/DC record is invalid.'], 422);
    }
    try {
        $attendanceMetrics = srmsNormalizeNcDcAttendanceMetrics(
            $input['classes_conducted'] ?? null,
            $input['classes_attended'] ?? null,
            $input['attendance_percentage'] ?? null,
        );
    } catch (InvalidArgumentException $exception) {
        srmsSessionJson(['status' => 'error', 'message' => $exception->getMessage()], 422);
    }

    try {
        $pdo->beginTransaction();
        $studentStatement = $pdo->prepare(
            "SELECT student.student_id
             FROM students student
             INNER JOIN programs program ON program.program_id = student.program_id
             WHERE student.student_id = :student_id
               AND program.department_id = :department_id
             FOR UPDATE"
        );
        $studentStatement->execute([
            ':student_id' => $studentId,
            ':department_id' => $departmentId,
        ]);
        if (!$studentStatement->fetchColumn()) {
            throw new InvalidArgumentException('The student is outside your authorized department.');
        }

        $semesterStatement = $pdo->prepare(
            "SELECT academic_year, semester_number, start_date, end_date
             FROM academic_semesters
             WHERE semester_id = :semester_id AND status = 'COMPLETED'
             FOR UPDATE"
        );
        $semesterStatement->execute([':semester_id' => $semesterId]);
        $semester = $semesterStatement->fetch(PDO::FETCH_ASSOC);
        if (!$semester) {
            throw new InvalidArgumentException('Select a completed semester.');
        }
        $academicSession = (string) $semester['academic_year'];

        $duplicateStatement = $pdo->prepare(
            "SELECT record.record_id, record.effective_date,
                    (SELECT log.new_values
                     FROM audit_logs log
                     WHERE log.module = 'academics'
                       AND log.table_name = 'student_nc_dc_records'
                       AND log.record_id = record.record_id
                     ORDER BY log.audit_id DESC
                     LIMIT 1) AS update_metadata
             FROM student_nc_dc_records record
             WHERE record.student_id = :student_id
               AND record.academic_session = :academic_session
               AND record.status = 'ACTIVE'
             FOR UPDATE"
        );
        $duplicateStatement->execute([
            ':student_id' => $studentId,
            ':academic_session' => $academicSession,
        ]);
        foreach ($duplicateStatement->fetchAll(PDO::FETCH_ASSOC) as $duplicate) {
            if (is_int($recordId) && (int) $duplicate['record_id'] === $recordId) {
                continue;
            }
            $metadata = srmsNcDcAuditMetadata(
                is_string($duplicate['update_metadata'] ?? null) ? $duplicate['update_metadata'] : null,
            );
            $sameSemester = isset($metadata['semester_id'])
                ? (int) $metadata['semester_id'] === $semesterId
                : (
                    $semester['start_date'] !== null
                    && $semester['end_date'] !== null
                    && $duplicate['effective_date'] >= $semester['start_date']
                    && $duplicate['effective_date'] <= $semester['end_date']
                );
            if ($sameSemester) {
                throw new InvalidArgumentException(
                    'An active NC/DC record already exists for this student and semester. Edit that record instead.',
                );
            }
        }

        if (is_int($recordId)) {
            $existingStatement = $pdo->prepare(
                "SELECT record.record_id, record.record_type, record.effective_date,
                        record.academic_session, record.reason, record.reference_number
                 FROM student_nc_dc_records record
                 INNER JOIN students student ON student.student_id = record.student_id
                 INNER JOIN programs program ON program.program_id = student.program_id
                 WHERE record.record_id = :record_id
                   AND record.student_id = :student_id
                   AND program.department_id = :department_id
                   AND record.status = 'ACTIVE'
                 FOR UPDATE"
            );
            $existingStatement->execute([
                ':record_id' => $recordId,
                ':student_id' => $studentId,
                ':department_id' => $departmentId,
            ]);
            $existing = $existingStatement->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                throw new InvalidArgumentException('The selected active NC/DC record is outside your department or no longer editable.');
            }
            $oldMetadataStatement = $pdo->prepare(
                "SELECT new_values
                 FROM audit_logs
                 WHERE module = 'academics'
                   AND table_name = 'student_nc_dc_records'
                   AND record_id = :record_id
                 ORDER BY audit_id DESC
                 LIMIT 1"
            );
            $oldMetadataStatement->execute([':record_id' => $recordId]);
            $oldValues = $existing + srmsNcDcAuditMetadata(
                ($oldMetadataStatement->fetchColumn() ?: null) ?: null,
            );

            $writeStatement = $pdo->prepare(
                "UPDATE student_nc_dc_records
                 SET record_type = :record_type,
                     effective_date = :effective_date,
                     academic_session = :academic_session,
                     reason = :reason,
                     reference_number = :reference_number
                 WHERE record_id = :record_id AND status = 'ACTIVE'"
            );
            $writeStatement->execute([
                ':record_type' => $recordType,
                ':effective_date' => $effectiveDate,
                ':academic_session' => $academicSession !== '' ? $academicSession : null,
                ':reason' => $reason,
                ':reference_number' => $referenceNumber !== '' ? $referenceNumber : null,
                ':record_id' => $recordId,
            ]);
            $savedRecordId = $recordId;
            $auditAction = 'HOD_NC_DC_UPDATED';
        } else {
            $writeStatement = $pdo->prepare(
                "INSERT INTO student_nc_dc_records
                    (student_id, record_type, effective_date, academic_session,
                     reason, reference_number, issued_by, status)
                 VALUES
                    (:student_id, :record_type, :effective_date, :academic_session,
                     :reason, :reference_number, :issued_by, 'ACTIVE')"
            );
            $writeStatement->execute([
                ':student_id' => $studentId,
                ':record_type' => $recordType,
                ':effective_date' => $effectiveDate,
                ':academic_session' => $academicSession !== '' ? $academicSession : null,
                ':reason' => $reason,
                ':reference_number' => $referenceNumber !== '' ? $referenceNumber : null,
                ':issued_by' => (int) $user['user_id'],
            ]);
            $oldValues = null;
            $savedRecordId = (int) $pdo->lastInsertId();
            $auditAction = 'HOD_NC_DC_CREATED';
        }

        $auditStatement = $pdo->prepare(
            'INSERT INTO audit_logs
                (user_id, action, module, table_name, record_id, old_values, new_values)
             VALUES (:user_id, :action, :module, :table_name, :record_id, :old_values, :new_values)'
        );
        $auditStatement->execute([
            ':user_id' => (int) $user['user_id'],
            ':action' => $auditAction,
            ':module' => 'academics',
            ':table_name' => 'student_nc_dc_records',
            ':record_id' => $savedRecordId,
            ':old_values' => $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR),
            ':new_values' => json_encode([
                'student_id' => $studentId,
                'department_id' => $departmentId,
                'record_type' => $recordType,
                'effective_date' => $effectiveDate,
                'academic_session' => $academicSession,
                'reason' => $reason,
                'reference_number' => $referenceNumber !== '' ? $referenceNumber : null,
                'semester_id' => $semesterId,
                'semester_number' => (int) $semester['semester_number'],
                ...$attendanceMetrics,
            ], JSON_THROW_ON_ERROR),
        ]);
        $pdo->commit();
        srmsSessionJson(['status' => 'success', 'message' => 'NC/DC record saved.', 'data' => ['record_id' => $savedRecordId]]);
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        srmsSessionJson(['status' => 'error', 'message' => $exception->getMessage()], 403);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('SRMS HOD NC/DC update failed: ' . $exception->getMessage());
        srmsSessionJson(['status' => 'error', 'message' => 'Unable to save the NC/DC record.'], 503);
    }
}

if ($action === 'nc_dc_bulk_save') {
    $rows = $input['rows'] ?? null;
    if (!is_array($rows) || $rows === [] || count($rows) > 500) {
        srmsSessionJson(['status' => 'error', 'message' => 'Upload between 1 and 500 previewed rows.'], 422);
    }

    $rejectedRows = [];
    $savedRows = [];
    $seenStudents = [];

    try {
        $pdo->beginTransaction();
        $studentLookup = $pdo->prepare(
            "SELECT student.student_id, student.registration_no, student.roll_no
             FROM students student
             INNER JOIN programs program ON program.program_id = student.program_id
             WHERE program.department_id = :department_id
               AND program.status = 'ACTIVE'
               AND student.student_status = 'ACTIVE'
               AND (
                    (:registration_no <> '' AND student.registration_no = :registration_match)
                    OR (:roll_no <> '' AND student.roll_no = :roll_match)
               )
             FOR UPDATE"
        );
        $semesterLookup = $pdo->prepare(
            "SELECT academic_year, semester_number, start_date, end_date
             FROM academic_semesters
             WHERE semester_id = :semester_id AND status = 'COMPLETED'
             FOR UPDATE"
        );
        $existingRecords = $pdo->prepare(
            "SELECT record.record_id, record.effective_date,
                    (SELECT log.new_values
                     FROM audit_logs log
                     WHERE log.module = 'academics'
                       AND log.table_name = 'student_nc_dc_records'
                       AND log.record_id = record.record_id
                     ORDER BY log.audit_id DESC
                     LIMIT 1) AS update_metadata
             FROM student_nc_dc_records record
             WHERE record.student_id = :student_id
               AND record.academic_session = :academic_session
               AND record.status = 'ACTIVE'
             FOR UPDATE"
        );
        $insertRecord = $pdo->prepare(
            "INSERT INTO student_nc_dc_records
                (student_id, record_type, effective_date, academic_session,
                 reason, reference_number, issued_by, status)
             VALUES
                (:student_id, :record_type, :effective_date, :academic_session,
                 :reason, :reference_number, :issued_by, 'ACTIVE')"
        );
        $insertAudit = $pdo->prepare(
            'INSERT INTO audit_logs
                (user_id, action, module, table_name, record_id, old_values, new_values)
             VALUES (:user_id, :action, :module, :table_name, :record_id, NULL, :new_values)'
        );

        foreach (array_values($rows) as $index => $row) {
            $rowNumber = is_array($row)
                ? (int) filter_var($row['row_number'] ?? ($index + 1), FILTER_VALIDATE_INT)
                : $index + 1;
            $reject = static function (string $reason) use (&$rejectedRows, $rowNumber): void {
                $rejectedRows[] = ['row_number' => $rowNumber, 'reason' => $reason];
            };
            if (!is_array($row)) {
                $reject('The row is not a valid object.');
                continue;
            }

            $registrationNo = trim((string) ($row['registration_no'] ?? ''));
            $rollNo = trim((string) ($row['roll_no'] ?? ''));
            $recordType = strtoupper(trim((string) ($row['record_type'] ?? '')));
            $effectiveDate = trim((string) ($row['effective_date'] ?? ''));
            $semesterId = filter_var($row['semester_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $reason = trim((string) ($row['reason'] ?? ''));
            $referenceNumber = trim((string) ($row['reference_number'] ?? ''));
            $dateValue = DateTimeImmutable::createFromFormat('!Y-m-d', $effectiveDate);

            if (
                ($registrationNo === '' && $rollNo === '')
                || strlen($registrationNo) > 50
                || strlen($rollNo) > 50
            ) {
                $reject('Provide a valid registration number or roll number.');
                continue;
            }
            if (!in_array($recordType, ['NC', 'DC'], true)) {
                $reject('NC/DC status must be NC or DC, as manually determined.');
                continue;
            }
            if (!$dateValue || $dateValue->format('Y-m-d') !== $effectiveDate) {
                $reject('Enter a valid effective date in YYYY-MM-DD format.');
                continue;
            }
            if (!is_int($semesterId) || $reason === '' || strlen($reason) > 4000 || strlen($referenceNumber) > 100) {
                $reject('Select a completed semester and provide a valid reason/reference.');
                continue;
            }

            try {
                $metrics = srmsNormalizeNcDcAttendanceMetrics(
                    $row['classes_conducted'] ?? null,
                    $row['classes_attended'] ?? null,
                    $row['attendance_percentage'] ?? null,
                );
            } catch (InvalidArgumentException $exception) {
                $reject($exception->getMessage());
                continue;
            }

            $studentLookup->execute([
                ':department_id' => $departmentId,
                ':registration_no' => $registrationNo,
                ':registration_match' => $registrationNo,
                ':roll_no' => $rollNo,
                ':roll_match' => $rollNo,
            ]);
            $matches = $studentLookup->fetchAll(PDO::FETCH_ASSOC);
            $studentIds = array_values(array_unique(array_map(
                static fn (array $match): int => (int) $match['student_id'],
                $matches,
            )));
            if (count($studentIds) !== 1) {
                $reject($studentIds === []
                    ? 'The student identifier is not in your active department.'
                    : 'The supplied identifiers do not uniquely identify one student.');
                continue;
            }
            $studentId = $studentIds[0];
            $duplicateKey = $studentId . ':' . $semesterId;
            if (isset($seenStudents[$duplicateKey])) {
                $reject('This student has more than one row for the selected semester.');
                continue;
            }
            $seenStudents[$duplicateKey] = true;

            $semesterLookup->execute([':semester_id' => $semesterId]);
            $semester = $semesterLookup->fetch(PDO::FETCH_ASSOC);
            if (!$semester) {
                $reject('The selected semester is not completed or is no longer available.');
                continue;
            }
            $academicSession = (string) $semester['academic_year'];

            $existingRecords->execute([
                ':student_id' => $studentId,
                ':academic_session' => $academicSession,
            ]);
            $hasSameSemesterRecord = false;
            foreach ($existingRecords->fetchAll(PDO::FETCH_ASSOC) as $existingRecord) {
                $metadata = srmsNcDcAuditMetadata(
                    is_string($existingRecord['update_metadata'] ?? null)
                        ? $existingRecord['update_metadata']
                        : null,
                );
                if (
                    (isset($metadata['semester_id']) && (int) $metadata['semester_id'] === $semesterId)
                    || (
                        !isset($metadata['semester_id'])
                        && $semester['start_date'] !== null
                        && $semester['end_date'] !== null
                        && $existingRecord['effective_date'] >= $semester['start_date']
                        && $existingRecord['effective_date'] <= $semester['end_date']
                    )
                ) {
                    $hasSameSemesterRecord = true;
                    break;
                }
            }
            if ($hasSameSemesterRecord) {
                $reject('An active NC/DC record already exists for this student and semester; edit it instead.');
                continue;
            }

            $insertRecord->execute([
                ':student_id' => $studentId,
                ':record_type' => $recordType,
                ':effective_date' => $effectiveDate,
                ':academic_session' => $academicSession,
                ':reason' => $reason,
                ':reference_number' => $referenceNumber !== '' ? $referenceNumber : null,
                ':issued_by' => (int) $user['user_id'],
            ]);
            $recordId = (int) $pdo->lastInsertId();
            $insertAudit->execute([
                ':user_id' => (int) $user['user_id'],
                ':action' => 'HOD_NC_DC_CREATED',
                ':module' => 'academics',
                ':table_name' => 'student_nc_dc_records',
                ':record_id' => $recordId,
                ':new_values' => json_encode([
                    'student_id' => $studentId,
                    'department_id' => $departmentId,
                    'record_type' => $recordType,
                    'effective_date' => $effectiveDate,
                    'academic_session' => $academicSession,
                    'reason' => $reason,
                    'reference_number' => $referenceNumber !== '' ? $referenceNumber : null,
                    'semester_id' => $semesterId,
                    'semester_number' => (int) $semester['semester_number'],
                    ...$metrics,
                ], JSON_THROW_ON_ERROR),
            ]);
            $savedRows[] = ['row_number' => $rowNumber, 'record_id' => $recordId];
        }

        $pdo->commit();
        $data = ['saved_rows' => $savedRows, 'rejected_rows' => $rejectedRows];
        if ($savedRows === []) {
            srmsSessionJson([
                'status' => 'error',
                'message' => 'No records were saved. Review the rejected rows.',
                'data' => $data,
            ], 422);
        }
        srmsSessionJson([
            'status' => 'success',
            'message' => count($savedRows) . ' NC/DC record(s) saved; ' . count($rejectedRows) . ' row(s) rejected.',
            'data' => $data,
        ]);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('SRMS HOD NC/DC bulk update failed: ' . $exception->getMessage());
        srmsSessionJson(['status' => 'error', 'message' => 'Unable to save the NC/DC upload. No rows were committed.'], 503);
    }
}

if ($action === 'nc_dc_resolve') {
    $recordId = filter_var($input['record_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $resolutionStatus = strtoupper(trim((string) ($input['status'] ?? '')));
    $resolutionRemarks = trim((string) ($input['resolution_remarks'] ?? ''));
    if (
        !is_int($recordId)
        || !in_array($resolutionStatus, ['REVOKED', 'EXPIRED'], true)
        || $resolutionRemarks === ''
        || strlen($resolutionRemarks) > 4000
    ) {
        srmsSessionJson(['status' => 'error', 'message' => 'Select a record and provide a valid resolution.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $recordStatement = $pdo->prepare(
            "SELECT record.record_id, record.student_id, record.status,
                    record.record_type, record.reason
             FROM student_nc_dc_records record
             INNER JOIN students student ON student.student_id = record.student_id
             INNER JOIN programs program ON program.program_id = student.program_id
             WHERE record.record_id = :record_id
               AND program.department_id = :department_id
               AND record.status = 'ACTIVE'
             FOR UPDATE"
        );
        $recordStatement->execute([
            ':record_id' => $recordId,
            ':department_id' => $departmentId,
        ]);
        $record = $recordStatement->fetch(PDO::FETCH_ASSOC);
        if (!$record) {
            throw new InvalidArgumentException('The selected active NC/DC record is outside your department or no longer active.');
        }

        $metadataStatement = $pdo->prepare(
            "SELECT new_values
             FROM audit_logs
             WHERE module = 'academics'
               AND table_name = 'student_nc_dc_records'
               AND record_id = :record_id
             ORDER BY audit_id DESC
             LIMIT 1"
        );
        $metadataStatement->execute([':record_id' => $recordId]);
        $recordMetadata = srmsNcDcAuditMetadata(
            ($metadataStatement->fetchColumn() ?: null) ?: null,
        );

        $resolveStatement = $pdo->prepare(
            "UPDATE student_nc_dc_records
             SET status = :status,
                 resolution_remarks = :remarks,
                 resolved_by = :resolved_by,
                 resolved_at = CURRENT_TIMESTAMP
             WHERE record_id = :record_id AND status = 'ACTIVE'"
        );
        $resolveStatement->execute([
            ':status' => $resolutionStatus,
            ':remarks' => $resolutionRemarks,
            ':resolved_by' => (int) $user['user_id'],
            ':record_id' => $recordId,
        ]);
        $auditStatement = $pdo->prepare(
            'INSERT INTO audit_logs
                (user_id, action, module, table_name, record_id, old_values, new_values)
             VALUES (:user_id, :action, :module, :table_name, :record_id, :old_values, :new_values)'
        );
        $auditStatement->execute([
            ':user_id' => (int) $user['user_id'],
            ':action' => 'HOD_NC_DC_RESOLVED',
            ':module' => 'academics',
            ':table_name' => 'student_nc_dc_records',
            ':record_id' => $recordId,
            ':old_values' => json_encode(['status' => $record['status']], JSON_THROW_ON_ERROR),
            ':new_values' => json_encode(array_merge($recordMetadata, [
                'status' => $resolutionStatus,
                'resolution_remarks' => $resolutionRemarks,
                'department_id' => $departmentId,
            ]), JSON_THROW_ON_ERROR),
        ]);
        $pdo->commit();
        srmsSessionJson(['status' => 'success', 'message' => 'NC/DC record resolution saved.']);
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        srmsSessionJson(['status' => 'error', 'message' => $exception->getMessage()], 403);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('SRMS HOD NC/DC resolution failed: ' . $exception->getMessage());
        srmsSessionJson(['status' => 'error', 'message' => 'Unable to resolve the NC/DC record.'], 503);
    }
}

if ($action === 'sgpa_save') {
    $studentId = filter_var($input['student_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $semesterId = filter_var($input['semester_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $sgpa = $input['sgpa'] ?? null;
    $cgpa = $input['cgpa'] ?? null;
    if (
        !is_int($studentId)
        || !is_int($semesterId)
        || !srmsIsValidSemesterGrade($sgpa)
        || !srmsIsValidSemesterGrade($cgpa, true)
    ) {
        srmsSessionJson(['status' => 'error', 'message' => 'Select a student and completed semester and enter SGPA/CGPA values from 0.00 to 10.00.'], 422);
    }

    try {
        $pdo->beginTransaction();
        $studentStatement = $pdo->prepare(
            "SELECT student.student_id
             FROM students student
             INNER JOIN programs program ON program.program_id = student.program_id
             WHERE student.student_id = :student_id
               AND program.department_id = :department_id
             FOR UPDATE"
        );
        $studentStatement->execute([
            ':student_id' => $studentId,
            ':department_id' => $departmentId,
        ]);
        if (!$studentStatement->fetchColumn()) {
            throw new InvalidArgumentException('The student is outside your authorized department.');
        }

        $semesterStatement = $pdo->prepare(
            "SELECT semester_id
             FROM academic_semesters
             WHERE semester_id = :semester_id AND status = 'COMPLETED'
             FOR UPDATE"
        );
        $semesterStatement->execute([':semester_id' => $semesterId]);
        if (!$semesterStatement->fetchColumn()) {
            throw new InvalidArgumentException('Only completed prior semesters can be updated.');
        }

        $existingStatement = $pdo->prepare(
            'SELECT result_id, sgpa, cgpa
             FROM student_academic_results
             WHERE student_id = :student_id AND semester_id = :semester_id
             FOR UPDATE'
        );
        $existingStatement->execute([
            ':student_id' => $studentId,
            ':semester_id' => $semesterId,
        ]);
        $existing = $existingStatement->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $resultId = (int) $existing['result_id'];
            $writeStatement = $pdo->prepare(
                'UPDATE student_academic_results
                 SET sgpa = :sgpa, cgpa = :cgpa
                 WHERE result_id = :result_id'
            );
            $writeStatement->execute([
                ':sgpa' => (string) $sgpa,
                ':cgpa' => $cgpa === '' || $cgpa === null ? null : (string) $cgpa,
                ':result_id' => $resultId,
            ]);
            $oldValues = [
                'sgpa' => $existing['sgpa'],
                'cgpa' => $existing['cgpa'],
            ];
            $auditAction = 'HOD_SGPA_UPDATED';
        } else {
            $writeStatement = $pdo->prepare(
                'INSERT INTO student_academic_results (student_id, semester_id, sgpa, cgpa)
                 VALUES (:student_id, :semester_id, :sgpa, :cgpa)'
            );
            $writeStatement->execute([
                ':student_id' => $studentId,
                ':semester_id' => $semesterId,
                ':sgpa' => (string) $sgpa,
                ':cgpa' => $cgpa === '' || $cgpa === null ? null : (string) $cgpa,
            ]);
            $resultId = (int) $pdo->lastInsertId();
            $oldValues = null;
            $auditAction = 'HOD_SGPA_CREATED';
        }

        $auditStatement = $pdo->prepare(
            'INSERT INTO audit_logs
                (user_id, action, module, table_name, record_id, old_values, new_values)
             VALUES (:user_id, :action, :module, :table_name, :record_id, :old_values, :new_values)'
        );
        $auditStatement->execute([
            ':user_id' => (int) $user['user_id'],
            ':action' => $auditAction,
            ':module' => 'academics',
            ':table_name' => 'student_academic_results',
            ':record_id' => $resultId,
            ':old_values' => $oldValues === null ? null : json_encode($oldValues, JSON_THROW_ON_ERROR),
            ':new_values' => json_encode([
                'student_id' => $studentId,
                'semester_id' => $semesterId,
                'department_id' => $departmentId,
                'sgpa' => (string) $sgpa,
                'cgpa' => $cgpa === '' || $cgpa === null ? null : (string) $cgpa,
            ], JSON_THROW_ON_ERROR),
        ]);
        $pdo->commit();
        srmsSessionJson(['status' => 'success', 'message' => 'Prior-semester result saved.']);
    } catch (InvalidArgumentException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        srmsSessionJson(['status' => 'error', 'message' => $exception->getMessage()], 403);
    } catch (PDOException $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $isConflict = ($exception->errorInfo[0] ?? null) === '23000';
        if (!$isConflict) {
            error_log('SRMS HOD SGPA update failed: ' . $exception->getMessage());
        }
        srmsSessionJson([
            'status' => 'error',
            'message' => $isConflict
                ? 'A result already exists for that student and semester. Reload and retry.'
                : 'Unable to save the prior-semester result.',
        ], $isConflict ? 409 : 503);
    } catch (Throwable $exception) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        error_log('SRMS HOD SGPA update failed: ' . $exception->getMessage());
        srmsSessionJson(['status' => 'error', 'message' => 'Unable to save the prior-semester result.'], 503);
    }
}

srmsSessionJson(['status' => 'error', 'message' => 'Unsupported HOD academic update.'], 400);
