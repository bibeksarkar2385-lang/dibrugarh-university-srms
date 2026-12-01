<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit();
}

require_once __DIR__ . '/../../backend/config/database.php';

$migrationVersion = '007_session_enrolment_reconciliation';
$migrationDescription = 'Reconcile current active paper enrolments into student session enrolments';

try {
    $pdo = getDatabaseConnection();
    if ($pdo->query('SELECT DATABASE()')->fetchColumn() !== 'srms_hostel_management') {
        throw new RuntimeException('Refusing to run against a database other than srms_hostel_management.');
    }

    $pdo->beginTransaction();

    $migrationCheck = $pdo->prepare(
        'SELECT version FROM schema_migrations WHERE version = :version FOR UPDATE'
    );
    $migrationCheck->execute([':version' => $migrationVersion]);
    $migrationAlreadyRecorded = $migrationCheck->fetchColumn() !== false;

    $sourceCount = (int) $pdo->query(
        "SELECT COUNT(*)
         FROM paper_enrolments pe
         INNER JOIN academic_semesters sem
             ON pe.academic_session COLLATE utf8mb4_0900_ai_ci
                = sem.academic_year COLLATE utf8mb4_0900_ai_ci
            AND pe.semester_number = sem.semester_number
         WHERE pe.status = 'ACTIVE'
           AND sem.status = 'ACTIVE'
           AND sem.start_date <= CURRENT_DATE
           AND sem.end_date >= CURRENT_DATE"
    )->fetchColumn();

    $sourceStatement = $pdo->query(
        "SELECT pe.enrolment_id, pe.student_id, pe.paper_id, pe.academic_session,
                pe.program_id, pe.semester_number,
                sem.semester_id, sem.academic_year, sem.start_date AS semester_start_date,
                sem.end_date AS semester_end_date, session_bounds.session_start_date,
                s.student_status, s.program_id AS student_program_id,
                p.status AS paper_status, p.program_id AS paper_program_id,
                p.academic_session AS paper_session, p.semester_number AS paper_semester,
                pr.status AS program_status
         FROM paper_enrolments pe
         INNER JOIN academic_semesters sem
             ON pe.academic_session COLLATE utf8mb4_0900_ai_ci
                = sem.academic_year COLLATE utf8mb4_0900_ai_ci
            AND pe.semester_number = sem.semester_number
         INNER JOIN (
             SELECT academic_year, MIN(start_date) AS session_start_date
             FROM academic_semesters
             GROUP BY academic_year
         ) session_bounds
             ON session_bounds.academic_year COLLATE utf8mb4_0900_ai_ci
                = sem.academic_year COLLATE utf8mb4_0900_ai_ci
         INNER JOIN students s ON s.student_id = pe.student_id
         INNER JOIN papers p ON p.paper_id = pe.paper_id
         INNER JOIN programs pr ON pr.program_id = pe.program_id
         WHERE pe.status = 'ACTIVE'
           AND sem.status = 'ACTIVE'
           AND sem.start_date <= CURRENT_DATE
           AND sem.end_date >= CURRENT_DATE
         ORDER BY pe.student_id, pe.academic_session, pe.semester_number, pe.enrolment_id
         FOR UPDATE"
    );
    $sourceRows = $sourceStatement->fetchAll(PDO::FETCH_ASSOC);

    if ($sourceCount === 0 || count($sourceRows) !== $sourceCount) {
        throw new RuntimeException(
            'Every active paper enrolment must map to exactly one semester that is currently active before reconciliation.'
        );
    }

    $groups = [];
    foreach ($sourceRows as $row) {
        if (
            $row['student_status'] !== 'ACTIVE'
            || (int) $row['student_program_id'] !== (int) $row['program_id']
            || $row['paper_status'] !== 'ACTIVE'
            || (int) $row['paper_program_id'] !== (int) $row['program_id']
            || (int) $row['paper_semester'] !== (int) $row['semester_number']
            || strcasecmp((string) $row['paper_session'], (string) $row['academic_session']) !== 0
            || $row['program_status'] !== 'ACTIVE'
            || strcasecmp((string) $row['academic_year'], (string) $row['academic_session']) !== 0
        ) {
            throw new RuntimeException(
                'An active paper enrolment has inconsistent student, programme, paper, or semester metadata.'
            );
        }

        $key = (int) $row['student_id'] . ':' . $row['academic_session'];
        if (!isset($groups[$key])) {
            $groups[$key] = [
                'student_id' => (int) $row['student_id'],
                'academic_session' => (string) $row['academic_session'],
                'program_id' => (int) $row['program_id'],
                'semester_number' => (int) $row['semester_number'],
                'semester_id' => (int) $row['semester_id'],
                'start_date' => (string) $row['session_start_date'],
                'end_date' => (string) $row['semester_end_date'],
                'source_ids' => [],
            ];
        } elseif (
            $groups[$key]['program_id'] !== (int) $row['program_id']
            || $groups[$key]['semester_number'] !== (int) $row['semester_number']
            || $groups[$key]['semester_id'] !== (int) $row['semester_id']
        ) {
            throw new RuntimeException(
                'A student has ambiguous active programme or semester enrolments for the same academic session.'
            );
        }

        $groups[$key]['source_ids'][] = (int) $row['enrolment_id'];
    }

    $hostelNominees = [
        1 => ['code' => 'PNGBCN-C', 'name' => 'Manoj Dutta'],
        2 => ['code' => 'JCN', 'name' => 'Minakshi Puzari'],
        4 => ['code' => 'MAHCN', 'name' => 'Pranjit Baruah'],
    ];
    $hostelStatement = $pdo->prepare(
        'SELECT hostel_id, hostel_code, official_warden_name
         FROM hostels
         WHERE hostel_id = :hostel_id
         FOR UPDATE'
    );
    foreach ($hostelNominees as $hostelId => $nominee) {
        $hostelStatement->execute([':hostel_id' => $hostelId]);
        $hostel = $hostelStatement->fetch(PDO::FETCH_ASSOC);
        if (
            !$hostel
            || $hostel['hostel_code'] !== $nominee['code']
            || $hostel['official_warden_name'] !== $nominee['name']
        ) {
            throw new RuntimeException(
                "Pending administrator-provided Warden data for hostel ID {$hostelId} no longer matches the verified preview."
            );
        }

        $pendingAudit = $pdo->prepare(
            "SELECT audit_id
             FROM audit_logs
             WHERE action = 'SET_PENDING_WARDEN_NOMINEE'
               AND table_name = 'hostels'
               AND record_id = :hostel_id
               AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.official_warden_name')) = :warden_name
             LIMIT 1"
        );
        $pendingAudit->execute([
            ':hostel_id' => $hostelId,
            ':warden_name' => $nominee['name'],
        ]);
        if ($pendingAudit->fetchColumn() === false) {
            $audit = $pdo->prepare(
                "INSERT INTO audit_logs
                    (user_id, action, module, table_name, record_id, old_values, new_values)
                 VALUES
                    (NULL, 'SET_PENDING_WARDEN_NOMINEE', 'hostels', 'hostels', :hostel_id, NULL, :new_values)"
            );
            $audit->execute([
                ':hostel_id' => $hostelId,
                ':new_values' => json_encode([
                    'appointment_status' => 'AWAITING_VERIFICATION',
                    'identity_status' => 'PENDING_IDENTITY_VERIFICATION',
                    'official_warden_name' => $nominee['name'],
                    'hostel_code' => $nominee['code'],
                    'staff_profile_linked' => false,
                ], JSON_THROW_ON_ERROR),
            ]);
        }
    }

    $existingStatement = $pdo->prepare(
        'SELECT enrolment_id, enrolment_type, start_date, end_date, status, source_reference, remarks
         FROM student_session_enrolments
         WHERE student_id = :student_id
           AND academic_session = :academic_session
         FOR UPDATE'
    );
    $insertEnrolment = $pdo->prepare(
        "INSERT INTO student_session_enrolments
            (student_id, academic_session, enrolment_type, start_date, end_date,
             status, source_reference, remarks)
         VALUES
            (:student_id, :academic_session, 'OTHER', :start_date, :end_date,
             'ACTIVE', :source_reference, :remarks)"
    );
    $updateEnrolment = $pdo->prepare(
        'UPDATE student_session_enrolments
         SET end_date = :end_date,
             source_reference = :source_reference,
             remarks = :remarks
         WHERE enrolment_id = :enrolment_id
           AND enrolment_type = \'OTHER\'
           AND status = \'ACTIVE\''
    );
    $insertAudit = $pdo->prepare(
        "INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, old_values, new_values)
         VALUES
            (NULL, 'RECONCILE_STUDENT_SESSION_ENROLMENT', 'academics',
             'student_session_enrolments', :record_id, NULL, :new_values)"
    );
    $updateAudit = $pdo->prepare(
        "INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, old_values, new_values)
         VALUES
            (NULL, 'RECONCILE_STUDENT_SESSION_ENROLMENT', 'academics',
             'student_session_enrolments', :record_id, :old_values, :new_values)"
    );

    $created = 0;
    $updated = 0;
    $unchanged = 0;
    foreach ($groups as $group) {
        sort($group['source_ids']);
        $sourceReference = 'paper_enrolments:' . $group['academic_session'];
        $existingStatement->execute([
            ':student_id' => $group['student_id'],
            ':academic_session' => $group['academic_session'],
        ]);
        $existing = $existingStatement->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            $legacyReferencePrefix = 'paper_enrolments:' . $group['academic_session'] . ':semester-';
            $isReconciledSource = $existing['source_reference'] === $sourceReference
                || (
                    is_string($existing['source_reference'])
                    && str_starts_with($existing['source_reference'], $legacyReferencePrefix)
                    && preg_match(
                        '/\A' . preg_quote($legacyReferencePrefix, '/') . '[1-9][0-9]*\z/',
                        $existing['source_reference'],
                    ) === 1
                );
            if (
                $existing['enrolment_type'] !== 'OTHER'
                || $existing['status'] !== 'ACTIVE'
                || $existing['start_date'] !== $group['start_date']
                || !$isReconciledSource
                || $existing['end_date'] === null
                || $existing['end_date'] > $group['end_date']
            ) {
                throw new RuntimeException(
                    "Student {$group['student_id']} already has a conflicting session-enrolment record; it was not overwritten."
                );
            }
            $newEndDate = max((string) $existing['end_date'], $group['end_date']);
            if (
                $existing['end_date'] === $newEndDate
                && $existing['source_reference'] === $sourceReference
            ) {
                $unchanged++;
                continue;
            }

            $remarks = sprintf(
                'Derived from active paper enrolments in semester %d; validity is extended only through semesters with active paper enrolment evidence. OTHER is used because the source does not establish REGULAR, LATERAL_ENTRY, or TRANSFER.',
                $group['semester_number'],
            );
            $updateEnrolment->execute([
                ':end_date' => $newEndDate,
                ':source_reference' => $sourceReference,
                ':remarks' => $remarks,
                ':enrolment_id' => (int) $existing['enrolment_id'],
            ]);
            $updateAudit->execute([
                ':record_id' => (int) $existing['enrolment_id'],
                ':old_values' => json_encode([
                    'end_date' => $existing['end_date'],
                    'source_reference' => $existing['source_reference'],
                    'remarks' => $existing['remarks'],
                ], JSON_THROW_ON_ERROR),
                ':new_values' => json_encode([
                    'enrolment_id' => (int) $existing['enrolment_id'],
                    'student_id' => $group['student_id'],
                    'academic_session' => $group['academic_session'],
                    'end_date' => $newEndDate,
                    'source_reference' => $sourceReference,
                    'remarks' => $remarks,
                    'source_paper_enrolment_ids' => $group['source_ids'],
                    'academic_semester_id' => $group['semester_id'],
                    'validity_basis' => 'active paper enrolment evidence for the active semester',
                ], JSON_THROW_ON_ERROR),
            ]);
            $updated++;
            continue;
        }

        $remarks = sprintf(
            'Derived from active paper enrolments in semester %d; validity is limited to the end of the evidenced active semester. OTHER is used because the source does not establish REGULAR, LATERAL_ENTRY, or TRANSFER.',
            $group['semester_number'],
        );
        $insertEnrolment->execute([
            ':student_id' => $group['student_id'],
            ':academic_session' => $group['academic_session'],
            ':start_date' => $group['start_date'],
            ':end_date' => $group['end_date'],
            ':source_reference' => $sourceReference,
            ':remarks' => $remarks,
        ]);
        $enrolmentId = (int) $pdo->lastInsertId();
        $insertAudit->execute([
            ':record_id' => $enrolmentId,
            ':new_values' => json_encode([
                'enrolment_id' => $enrolmentId,
                'student_id' => $group['student_id'],
                'academic_session' => $group['academic_session'],
                'enrolment_type' => 'OTHER',
                'status' => 'ACTIVE',
                'start_date' => $group['start_date'],
                'end_date' => $group['end_date'],
                'source_reference' => $sourceReference,
                'remarks' => $remarks,
                'source_paper_enrolment_ids' => $group['source_ids'],
                'academic_semester_id' => $group['semester_id'],
                'validity_basis' => 'active paper enrolment evidence for the active semester',
            ], JSON_THROW_ON_ERROR),
        ]);
        $created++;
    }

    $currentEnrolmentStatement = $pdo->prepare(
        'SELECT enrolment_id, enrolment_type, start_date, end_date, status, source_reference, remarks
         FROM student_session_enrolments
         WHERE student_id = :student_id
           AND academic_session = :academic_session
         FOR UPDATE'
    );
    $auditSnapshotCheck = $pdo->prepare(
        "SELECT audit_id
         FROM audit_logs
         WHERE action = 'VERIFY_STUDENT_SESSION_ENROLMENT_SOURCE'
           AND table_name = 'student_session_enrolments'
           AND record_id = :record_id
           AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.source_reference')) = :source_reference
           AND JSON_UNQUOTE(JSON_EXTRACT(new_values, '$.remarks')) = :remarks
         LIMIT 1"
    );
    $auditSnapshotInsert = $pdo->prepare(
        "INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, old_values, new_values)
         VALUES
            (NULL, 'VERIFY_STUDENT_SESSION_ENROLMENT_SOURCE', 'academics',
             'student_session_enrolments', :record_id, NULL, :new_values)"
    );
    $auditSnapshotsCreated = 0;
    foreach ($groups as $group) {
        $currentEnrolmentStatement->execute([
            ':student_id' => $group['student_id'],
            ':academic_session' => $group['academic_session'],
        ]);
        $currentEnrolment = $currentEnrolmentStatement->fetch(PDO::FETCH_ASSOC);
        if (!$currentEnrolment) {
            throw new RuntimeException('A reconciled session-enrolment record could not be read back inside the transaction.');
        }

        $auditSnapshotCheck->execute([
            ':record_id' => (int) $currentEnrolment['enrolment_id'],
            ':source_reference' => (string) $currentEnrolment['source_reference'],
            ':remarks' => (string) $currentEnrolment['remarks'],
        ]);
        if ($auditSnapshotCheck->fetchColumn() !== false) {
            continue;
        }

        $auditSnapshotInsert->execute([
            ':record_id' => (int) $currentEnrolment['enrolment_id'],
            ':new_values' => json_encode([
                'enrolment_id' => (int) $currentEnrolment['enrolment_id'],
                'student_id' => $group['student_id'],
                'academic_session' => $group['academic_session'],
                'enrolment_type' => $currentEnrolment['enrolment_type'],
                'start_date' => $currentEnrolment['start_date'],
                'end_date' => $currentEnrolment['end_date'],
                'status' => $currentEnrolment['status'],
                'source_reference' => $currentEnrolment['source_reference'],
                'remarks' => $currentEnrolment['remarks'],
                'source_paper_enrolment_ids' => $group['source_ids'],
                'academic_semester_id' => $group['semester_id'],
            ], JSON_THROW_ON_ERROR),
        ]);
        $auditSnapshotsCreated++;
    }

    if (!$migrationAlreadyRecorded) {
        $recordMigration = $pdo->prepare(
            'INSERT INTO schema_migrations (version, description)
             VALUES (:version, :description)'
        );
        $recordMigration->execute([
            ':version' => $migrationVersion,
            ':description' => $migrationDescription,
        ]);
    }

    $pdo->commit();
    echo json_encode([
        'status' => 'success',
        'database' => 'srms_hostel_management',
        'migration' => $migrationVersion,
        'migration_was_already_recorded' => $migrationAlreadyRecorded,
        'active_source_paper_rows' => $sourceCount,
        'session_enrolments_created' => $created,
        'session_enrolments_updated' => $updated,
        'session_enrolments_unchanged' => $unchanged,
        'enrolment_audit_snapshots_created' => $auditSnapshotsCreated,
        'pending_warden_names_updated' => false,
        'message' => 'Pending nominee names were preserved; no Warden account or assignment was activated.',
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), PHP_EOL;
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo instanceof PDO && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'SRMS migration 007 failed: ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
