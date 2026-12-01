<?php

declare(strict_types=1);

require_once __DIR__ . '/workflow_helpers.php';
require_once __DIR__ . '/../../middleware/student_account_lifecycle.php';
require_once __DIR__ . '/../../includes/parent_accounts.php';

srmsSendCorsHeaders();
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}
if (!in_array($_SERVER['REQUEST_METHOD'], ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    admissionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsRole('HOD');
$user = getCurrentSrmsUser();
if ($user === null || ($user['active_portal'] ?? null) !== 'HOD') {
    admissionJson(['status' => 'error', 'message' => 'An active HOD portal session is required.'], 403);
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $pdo = getDatabaseConnection();
        $departmentId = srmsAdmissionHodDepartmentId($pdo, $user);
        $departmentStatement = $pdo->prepare('SELECT department_id, department_name FROM departments WHERE department_id = :id');
        $departmentStatement->execute([':id' => $departmentId]);
        $department = $departmentStatement->fetch(PDO::FETCH_ASSOC);
        $programmes = $pdo->prepare(
            "SELECT program_id, program_code, program_name
             FROM programs WHERE department_id = :department_id AND status = 'ACTIVE'
             ORDER BY program_name"
        );
        $programmes->execute([':department_id' => $departmentId]);
        admissionJson([
            'status' => 'success',
            'data' => [
                'department' => $department,
                'programmes' => $programmes->fetchAll(PDO::FETCH_ASSOC),
                'hostels' => srmsAdmissionQuotaOptions($pdo, $departmentId),
            ],
        ]);
    } catch (Throwable $exception) {
        error_log('SRMS HOD admission options failed: ' . $exception->getMessage());
        admissionJson(['status' => 'error', 'message' => 'Unable to load options for the authorized department.'], 503);
    }
}

requireSrmsCsrfToken();
$isMultipart = str_starts_with(strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? '')), 'multipart/form-data');
$input = $isMultipart ? $_POST : admissionInput();
$fullName = trim((string) ($input['full_name'] ?? ''));
$email = strtolower(trim((string) ($input['email'] ?? '')));
$phone = trim((string) ($input['phone'] ?? ''));
$gender = strtoupper(trim((string) ($input['gender'] ?? '')));
$dateOfBirth = trim((string) ($input['date_of_birth'] ?? ''));
$programId = filter_var($input['program_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$semester = filter_var($input['semester_number'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 10]]);
$year = filter_var($input['admission_year'] ?? date('Y'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 2000, 'max_range' => (int) date('Y') + 1]]);
$hostelCode = strtoupper(trim((string) ($input['hostel_code'] ?? '')));
$parentName = trim((string) ($input['parent_name'] ?? ''));
$parentRelationship = trim((string) ($input['parent_relationship'] ?? ''));
$parentPhone = trim((string) ($input['parent_phone'] ?? ''));
$normalizedParentMobile = srmsNormalizeParentMobile($parentPhone);
$parentEmail = strtolower(trim((string) ($input['parent_email'] ?? '')));
$admissionInformation = trim((string) ($input['admission_information'] ?? ''));

$nameParts = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$firstName = array_shift($nameParts) ?? '';
$lastName = count($nameParts) > 0 ? array_pop($nameParts) : '';
$middleName = $nameParts === [] ? null : implode(' ', $nameParts);
$dob = DateTimeImmutable::createFromFormat('!Y-m-d', $dateOfBirth);
$today = new DateTimeImmutable('today');
$errors = [];
if ($fullName === '' || strlen($fullName) > 200 || strlen($firstName) > 100 || strlen($lastName) > 100 || ($middleName !== null && strlen($middleName) > 100)) {
    $errors['full_name'] = 'Enter a student name within the supported length.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    $errors['email'] = 'Enter a valid student email address.';
}
if ($phone === '' || strlen($phone) > 20 || preg_match('/\A[0-9+(). -]{6,20}\z/', $phone) !== 1) {
    $errors['phone'] = 'Enter a valid student phone number.';
}
if (!in_array($gender, ['MALE', 'FEMALE', 'OTHER'], true)) {
    $errors['gender'] = 'Choose a recognized gender.';
}
if ($dob === false || $dob->format('Y-m-d') !== $dateOfBirth || $dob > $today) {
    $errors['date_of_birth'] = 'Enter a valid date of birth.';
}
if ($programId === false) {
	$errors['program_id'] = 'Choose an active programme.';
}
if ($semester === false) {
	$errors['semester_number'] = 'Choose a semester from 1 to 10.';
}
if ($year === false) {
	$errors['admission_year'] = 'Choose a valid admission year.';
}
if ($hostelCode === '') {
    $errors['hostel_code'] = 'Choose a hostel from the department quota.';
}
if ($parentName === '' || strlen($parentName) > 150) {
    $errors['parent_name'] = 'Enter a parent or guardian name.';
}
if ($parentRelationship === '' || strlen($parentRelationship) > 50) {
    $errors['parent_relationship'] = 'Enter the relationship to the student.';
}
if ($normalizedParentMobile === null || strlen($parentPhone) > 30 || preg_match('/\A[0-9+(). -]{6,30}\z/', $parentPhone) !== 1) {
    $errors['parent_phone'] = 'Enter a valid Indian 10-digit parent or guardian mobile number.';
}
if ($parentEmail !== '' && (!filter_var($parentEmail, FILTER_VALIDATE_EMAIL) || strlen($parentEmail) > 150)) {
    $errors['parent_email'] = 'Enter a valid parent email address or leave it blank.';
}
if (strlen($admissionInformation) > 4000) {
    $errors['admission_information'] = 'Additional admission information must not exceed 4,000 characters.';
}
if ($errors !== []) {
    admissionJson(['status' => 'error', 'message' => 'Review the highlighted admission fields.', 'errors' => $errors], 422);
}

$documentType = trim((string) ($input['document_type'] ?? 'Admission document'));
if ($documentType === '' || strlen($documentType) > 100) {
    admissionJson(['status' => 'error', 'message' => 'Enter a document type up to 100 characters.'], 422);
}
$uploads = [];
$totalUploadBytes = 0;
if (isset($_FILES['documents']) && is_array($_FILES['documents']['name'] ?? null)) {
    $count = count($_FILES['documents']['name']);
    if ($count > 10) {
        admissionJson(['status' => 'error', 'message' => 'Upload no more than 10 admission documents at a time.'], 422);
    }
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    for ($index = 0; $index < $count; $index++) {
        $error = (int) ($_FILES['documents']['error'][$index] ?? UPLOAD_ERR_NO_FILE);
        if ($error === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $tmpName = (string) ($_FILES['documents']['tmp_name'][$index] ?? '');
        $originalName = basename((string) ($_FILES['documents']['name'][$index] ?? ''));
        $size = (int) ($_FILES['documents']['size'][$index] ?? 0);
        if ($error !== UPLOAD_ERR_OK || $tmpName === '' || !is_uploaded_file($tmpName) || $size < 1 || $size > 10 * 1024 * 1024) {
            admissionJson(['status' => 'error', 'message' => 'Each document must be a valid upload no larger than 10 MB.'], 422);
        }
        $mimeType = $finfo->file($tmpName) ?: '';
        if (!in_array($mimeType, ['application/pdf', 'image/jpeg', 'image/png'], true)) {
            admissionJson(['status' => 'error', 'message' => 'Admission documents must be PDF, JPEG, or PNG files.'], 422);
        }
        $totalUploadBytes += $size;
        if ($totalUploadBytes > 30 * 1024 * 1024) {
            admissionJson(['status' => 'error', 'message' => 'The combined document upload cannot exceed 30 MB.'], 422);
        }
        $uploads[] = [
            'tmp_name' => $tmpName,
            'original_name' => substr($originalName, 0, 255),
            'size' => $size,
            'mime_type' => $mimeType,
        ];
    }
}
if ($uploads === []) {
    admissionJson(['status' => 'error', 'message' => 'Upload at least one admission document for Warden verification.'], 422);
}

$movedFiles = [];
$parentMobileLockName = null;
$parentMobileLockAcquired = false;
try {
    $pdo = getDatabaseConnection();
    $departmentId = srmsAdmissionHodDepartmentId($pdo, $user);
    $departmentNameStatement = $pdo->prepare('SELECT department_name FROM departments WHERE department_id = :id AND status = \'ACTIVE\'');
    $departmentNameStatement->execute([':id' => $departmentId]);
    $departmentName = $departmentNameStatement->fetchColumn();
    if (!is_string($departmentName)) {
        throw new RuntimeException('The authorized department is no longer active.');
    }

    $programStatement = $pdo->prepare(
        "SELECT program_id, program_code, program_name
         FROM programs
         WHERE program_id = :program_id AND department_id = :department_id AND status = 'ACTIVE'
         LIMIT 1"
    );
    $programStatement->execute([':program_id' => $programId, ':department_id' => $departmentId]);
    $program = $programStatement->fetch(PDO::FETCH_ASSOC);
    if (!$program) {
        admissionJson(['status' => 'error', 'message' => 'The selected programme is not active in your authorized department.'], 403);
    }

    $quotaMatches = array_values(array_filter(
        srmsAdmissionQuotaOptions($pdo, $departmentId),
        static fn (array $option): bool => $option['code'] === $hostelCode,
    ));
    if ($quotaMatches === []) {
        admissionJson(['status' => 'error', 'message' => 'The selected hostel is not in the approved quota for your department.'], 403);
    }
    $quotaOption = $quotaMatches[0];
    if (($quotaOption['is_selectable'] ?? false) !== true) {
        admissionJson([
            'status' => 'error',
            'code' => 'HOSTEL_UNIT_QUOTA_UNAVAILABLE',
            'message' => $quotaOption['quota_message'] ?? 'The selected physical hostel unit has no available approved quota.',
        ], 409);
    }

    $selectedHostelId = filter_var(
        $quotaOption['hostel_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]],
    );
    $selectedGroup = is_int($selectedHostelId)
        ? srmsDemoHostelGroupForId($selectedHostelId)
        : null;
    if (
        !is_int($selectedHostelId)
        || $selectedGroup === null
        || ($quotaOption['hostel_ids'] ?? null) !== [$selectedHostelId]
        || strtoupper((string) ($quotaOption['code'] ?? '')) !== $hostelCode
    ) {
        admissionJson(['status' => 'error', 'message' => 'The selected hostel is not supported.'], 422);
    }
    $expectedQuotaCode = match ($quotaOption['quota_scope'] ?? null) {
        'UNIT' => $hostelCode,
        'PARENT' => strtoupper((string) $selectedGroup['hostel_code']),
        default => '',
    };
    if (
        $expectedQuotaCode === ''
        || strtoupper((string) ($quotaOption['quota_code'] ?? '')) !== $expectedQuotaCode
    ) {
        admissionJson(['status' => 'error', 'message' => 'The selected hostel quota mapping is invalid.'], 422);
    }
    $hostelType = $pdo->prepare(
        "SELECT hostel_type FROM hostels
         WHERE hostel_id = :hostel_id AND hostel_code = :hostel_code AND status = 'ACTIVE'"
    );
    $hostelType->execute([':hostel_id' => $selectedHostelId, ':hostel_code' => $hostelCode]);
    $selectedHostelType = $hostelType->fetchColumn();
    if (!is_string($selectedHostelType)) {
        admissionJson(['status' => 'error', 'message' => 'The selected physical hostel unit is not active.'], 403);
    }
    if (!srmsStudentEligibleForHostel($gender, $selectedHostelType)) {
        admissionJson(['status' => 'error', 'message' => 'The student does not meet the selected hostel gender eligibility.'], 422);
    }

    $pdo->beginTransaction();
    $quotaLock = $pdo->prepare(
        "SELECT quota_id, hostel_code, quota_limit, reserved_seats, status
         FROM department_hostel_quotas
         WHERE department_id = :department_id AND hostel_code = :hostel_code
         FOR UPDATE"
    );
    $quotaLock->execute([':department_id' => $departmentId, ':hostel_code' => $hostelCode]);
    $quota = $quotaLock->fetch(PDO::FETCH_ASSOC);
    $lockedQuotaCode = $hostelCode;
    if (!$quota && $hostelCode !== strtoupper((string) $selectedGroup['hostel_code'])) {
        $lockedQuotaCode = strtoupper((string) $selectedGroup['hostel_code']);
        $quotaLock->execute([':department_id' => $departmentId, ':hostel_code' => $lockedQuotaCode]);
        $quota = $quotaLock->fetch(PDO::FETCH_ASSOC);
    }
    if (
        !$quota
        || $lockedQuotaCode !== $expectedQuotaCode
        || strtoupper((string) ($quota['hostel_code'] ?? '')) !== $expectedQuotaCode
        || strtoupper((string) ($quota['status'] ?? '')) !== 'APPROVED'
        || (int) $quota['reserved_seats'] >= (int) $quota['quota_limit']
    ) {
        throw new RuntimeException('The approved department hostel quota is exhausted.');
    }

    $duplicate = $pdo->prepare('SELECT student_id FROM students WHERE email = :email LIMIT 1 FOR UPDATE');
    $duplicate->execute([':email' => $email]);
    if ($duplicate->fetchColumn() !== false) {
        throw new RuntimeException('A student record already uses this email address.');
    }

    $studentInsert = $pdo->prepare(
        "INSERT INTO students
            (registration_no, roll_no, program_id, first_name, middle_name, last_name,
             date_of_birth, gender, phone, email, admission_date, student_status)
         VALUES (NULL, NULL, :program_id, :first_name, :middle_name, :last_name,
                 :date_of_birth, :gender, :phone, :email, CURRENT_DATE, 'ACTIVE')"
    );
    $studentInsert->execute([
        ':program_id' => (int) $program['program_id'],
        ':first_name' => $firstName,
        ':middle_name' => $middleName,
        ':last_name' => $lastName,
        ':date_of_birth' => $dateOfBirth,
        ':gender' => $gender,
        ':phone' => $phone,
        ':email' => $email,
    ]);
    $studentId = (int) $pdo->lastInsertId();

    $sequenceInsert = $pdo->prepare(
        'INSERT INTO admission_sequences (admission_year, program_code, last_serial)
         VALUES (:year, :program_code, 0)
         ON DUPLICATE KEY UPDATE program_code = VALUES(program_code)'
    );
    $sequenceInsert->execute([':year' => $year, ':program_code' => $program['program_code']]);
    $sequenceLock = $pdo->prepare(
        'SELECT last_serial FROM admission_sequences
         WHERE admission_year = :year AND program_code = :program_code FOR UPDATE'
    );
    $sequenceLock->execute([':year' => $year, ':program_code' => $program['program_code']]);
    $serial = (int) $sequenceLock->fetchColumn() + 1;
    if ($serial > 99999) {
        throw new RuntimeException('The provisional admission code sequence is full for this programme and year.');
    }
    $admissionCode = buildAdmissionCode((int) $year, (string) $program['program_code'], $serial);
    $sequenceUpdate = $pdo->prepare(
        'UPDATE admission_sequences SET last_serial = :serial
         WHERE admission_year = :year AND program_code = :program_code'
    );
    $sequenceUpdate->execute([':serial' => $serial, ':year' => $year, ':program_code' => $program['program_code']]);

    $admissionInsert = $pdo->prepare(
        "INSERT INTO student_admissions
            (student_id, admission_year, program_code, serial_number, admission_code,
             full_name, department_id, semester_number, student_email, student_phone,
             parent_name, parent_phone, hostel_code, admission_information,
             admission_status, registration_status, verification_status, allocation_status, created_by)
         VALUES
            (:student_id, :year, :program_code, :serial, :code, :full_name, :department_id,
             :semester, :email, :phone, :parent_name, :parent_phone, :hostel_code,
             :admission_information, 'PROVISIONAL', 'PENDING', 'PENDING', 'PENDING', :created_by)"
    );
    $admissionInsert->execute([
        ':student_id' => $studentId,
        ':year' => $year,
        ':program_code' => $program['program_code'],
        ':serial' => $serial,
        ':code' => $admissionCode,
        ':full_name' => $fullName,
        ':department_id' => $departmentId,
        ':semester' => $semester,
        ':email' => $email,
        ':phone' => $phone,
        ':parent_name' => $parentName,
        ':parent_phone' => $parentPhone,
        ':hostel_code' => $hostelCode,
        ':admission_information' => $admissionInformation === '' ? null : $admissionInformation,
        ':created_by' => (int) $user['user_id'],
    ]);
    $admissionId = (int) $pdo->lastInsertId();

    // Keep the student eligible for existing academic and room-transfer
    // workflows by linking them to the configured session for their admission
    // year. The session dates are read from the academic calendar, never
    // fabricated from request data.
    $sessionLookup = $pdo->prepare(
        "SELECT academic_year, MIN(start_date) AS session_start,
                MAX(end_date) AS session_end
         FROM academic_semesters
         WHERE LEFT(academic_year, 4) = :admission_year
         GROUP BY academic_year
         ORDER BY academic_year DESC
         LIMIT 1"
    );
    $sessionLookup->execute([':admission_year' => (string) $year]);
    $academicSession = $sessionLookup->fetch(PDO::FETCH_ASSOC);
    if ($academicSession) {
        $sessionEnd = $academicSession['session_end'];
        $sessionStatus = is_string($sessionEnd) && $sessionEnd < date('Y-m-d')
            ? 'COMPLETED'
            : 'ACTIVE';
        $sessionInsert = $pdo->prepare(
            'INSERT INTO student_session_enrolments
                (student_id, academic_session, enrolment_type, start_date, end_date,
                 status, source_reference, remarks)
             VALUES (:student_id, :academic_session, \'REGULAR\', :start_date, :end_date,
                     :status, :source_reference, \'Created with provisional admission.\')'
        );
        $sessionInsert->execute([
            ':student_id' => $studentId,
            ':academic_session' => (string) $academicSession['academic_year'],
            ':start_date' => $academicSession['session_start'],
            ':end_date' => $sessionEnd,
            ':status' => $sessionStatus,
            ':source_reference' => $admissionCode,
        ]);
    }

    $hostelApplication = $pdo->prepare(
        "INSERT INTO hostel_applications
            (student_id, preferred_hostel_id, application_date, reason, status)
         VALUES (:student_id, :hostel_id, CURRENT_DATE, :reason, 'PENDING')"
    );
    $hostelApplication->execute([
        ':student_id' => $studentId,
        ':hostel_id' => (int) $quotaOption['hostel_id'],
        ':reason' => 'Provisional admission ' . $admissionCode,
    ]);
    $applicationId = (int) $pdo->lastInsertId();

    $quotaReserve = $pdo->prepare(
        "UPDATE department_hostel_quotas
         SET reserved_seats = reserved_seats + 1
         WHERE quota_id = :quota_id AND status = 'APPROVED' AND reserved_seats < quota_limit"
    );
    $quotaReserve->execute([':quota_id' => (int) $quota['quota_id']]);
    if ($quotaReserve->rowCount() !== 1) {
        throw new RuntimeException('The approved department hostel quota was reserved by another registration.');
    }

    $parentLoginId = $normalizedParentMobile;
    $parentId = null;
    $parentLoginStatus = 'CREATED';
    $parentNeedsPasswordChange = true;
    $parentHasNormalizedPhone = srmsParentHasNormalizedPhoneColumn($pdo);
    $parentMobileLockName = srmsParentMobileLockName($normalizedParentMobile);
    srmsAcquireParentMobileLock($pdo, $parentMobileLockName);
    $parentMobileLockAcquired = true;
    $existing = srmsFindParentByMobile($pdo, $normalizedParentMobile, $parentHasNormalizedPhone);

    if ($existing !== null) {
        $parentId = (int) $existing['parent_id'];
        $parentUserId = (int) $existing['user_id'];
        srmsAssertParentUsernameAvailable($pdo, $parentLoginId, $parentUserId);

        if ($parentHasNormalizedPhone) {
            $pdo->prepare(
                'UPDATE parents SET normalized_phone = :normalized_phone WHERE parent_id = :parent_id'
            )->execute([
                ':normalized_phone' => $normalizedParentMobile,
                ':parent_id' => $parentId,
            ]);
        }

        $isInactivePendingAccount = $existing['parent_status'] === 'INACTIVE'
            && (int) $existing['is_active'] !== 1;
        if ($isInactivePendingAccount) {
            $passwordHash = password_hash($dateOfBirth, PASSWORD_DEFAULT);
            if ($passwordHash === false) {
                throw new RuntimeException('Parent credentials could not be secured.');
            }
            $pdo->prepare(
                "UPDATE users
                 SET username = :username, password_hash = :password_hash,
                     is_active = 1, must_change_password = 1,
                     failed_login_attempts = 0, locked_until = NULL, updated_at = NOW()
                 WHERE user_id = :user_id"
            )->execute([
                ':username' => $parentLoginId,
                ':password_hash' => $passwordHash,
                ':user_id' => $parentUserId,
            ]);
            $pdo->prepare(
                "UPDATE parents SET status = 'ACTIVE' WHERE parent_id = :parent_id"
            )->execute([':parent_id' => $parentId]);
            $pdo->prepare(
                'DELETE FROM parent_account_setup_tokens WHERE user_id = :user_id AND used_at IS NULL'
            )->execute([':user_id' => $parentUserId]);
            $parentLoginStatus = 'ACTIVATED';
            $parentNeedsPasswordChange = true;
        } elseif ($existing['parent_status'] === 'INACTIVE' && (int) $existing['is_active'] === 1) {
            $pdo->prepare(
                'UPDATE users SET username = :username, updated_at = NOW() WHERE user_id = :user_id'
            )->execute([
                ':username' => $parentLoginId,
                ':user_id' => $parentUserId,
            ]);
            $pdo->prepare(
                "UPDATE parents SET status = 'ACTIVE' WHERE parent_id = :parent_id"
            )->execute([':parent_id' => $parentId]);
            $parentLoginStatus = 'LINKED_EXISTING';
            $parentNeedsPasswordChange = (bool) $existing['must_change_password'];
        } else {
            if ($existing['parent_status'] === 'ACTIVE' && (int) $existing['is_active'] === 1) {
                $pdo->prepare(
                    'UPDATE users SET username = :username, updated_at = NOW() WHERE user_id = :user_id'
                )->execute([
                    ':username' => $parentLoginId,
                    ':user_id' => $parentUserId,
                ]);
                $parentLoginStatus = 'LINKED_EXISTING';
                $parentNeedsPasswordChange = (bool) $existing['must_change_password'];
            } else {
                $parentLoginStatus = 'LINKED_INACTIVE';
                $parentNeedsPasswordChange = (bool) $existing['must_change_password'];
            }
        }
    } else {
        srmsAssertParentUsernameAvailable($pdo, $parentLoginId);
        $passwordHash = password_hash($dateOfBirth, PASSWORD_DEFAULT);
        if ($passwordHash === false) {
            throw new RuntimeException('Parent credentials could not be secured.');
        }

        $userInsert = $pdo->prepare(
            'INSERT INTO users (username, password_hash, email, is_active, must_change_password)
             VALUES (:username, :password_hash, :email, 1, 1)'
        );
        $userInsert->execute([
            ':username' => $parentLoginId,
            ':password_hash' => $passwordHash,
            ':email' => $parentEmail === '' ? null : $parentEmail,
        ]);
        $parentUserId = (int) $pdo->lastInsertId();
        $parentRole = $pdo->query("SELECT role_id FROM roles WHERE role_name = 'PARENT' LIMIT 1")->fetchColumn();
        if ($parentRole === false) {
            throw new RuntimeException('The Parent portal role is not configured.');
        }
        $roleInsert = $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)');
        $roleInsert->execute([':user_id' => $parentUserId, ':role_id' => (int) $parentRole]);

        if ($parentHasNormalizedPhone) {
            $parentInsert = $pdo->prepare(
                "INSERT INTO parents
                    (user_id, parent_name, relationship, phone, normalized_phone, email, status)
                 VALUES (:user_id, :parent_name, :relationship, :phone, :normalized_phone, :email, 'ACTIVE')"
            );
            $parentInsert->execute([
                ':user_id' => $parentUserId,
                ':parent_name' => $parentName,
                ':relationship' => $parentRelationship,
                ':phone' => $parentPhone,
                ':normalized_phone' => $normalizedParentMobile,
                ':email' => $parentEmail === '' ? null : $parentEmail,
            ]);
        } else {
            $parentInsert = $pdo->prepare(
                "INSERT INTO parents (user_id, parent_name, relationship, phone, email, status)
                 VALUES (:user_id, :parent_name, :relationship, :phone, :email, 'ACTIVE')"
            );
            $parentInsert->execute([
                ':user_id' => $parentUserId,
                ':parent_name' => $parentName,
                ':relationship' => $parentRelationship,
                ':phone' => $parentPhone,
                ':email' => $parentEmail === '' ? null : $parentEmail,
            ]);
        }
        $parentId = (int) $pdo->lastInsertId();
    }

    $relationship = $pdo->prepare(
        'INSERT INTO parent_student_relationships
            (parent_id, student_id, relationship_type, is_primary_contact)
         VALUES (:parent_id, :student_id, :relationship, 1)'
    );
    $relationship->execute([
        ':parent_id' => $parentId,
        ':student_id' => $studentId,
        ':relationship' => $parentRelationship,
    ]);

    $profile = $pdo->prepare(
        'INSERT INTO student_profile_details
            (student_id, emergency_contact_name, emergency_contact_relationship, emergency_contact_phone)
         VALUES (:student_id, :parent_name, :relationship, :parent_phone)'
    );
    $profile->execute([
        ':student_id' => $studentId,
        ':parent_name' => $parentName,
        ':relationship' => $parentRelationship,
        ':parent_phone' => $parentPhone,
    ]);

    $documentRoot = dirname(__DIR__, 2) . '/private/admission-documents';
    if (!is_dir($documentRoot) && !mkdir($documentRoot, 0700, true) && !is_dir($documentRoot)) {
        throw new RuntimeException('Private admission document storage is unavailable.');
    }
    @chmod($documentRoot, 0700);
    $documentInsert = $pdo->prepare(
        "INSERT INTO admission_documents
            (admission_id, document_type, original_name, storage_key, mime_type, file_size, uploaded_by)
         VALUES (:admission_id, :document_type, :original_name, :storage_key, :mime_type, :file_size, :uploaded_by)"
    );
    foreach ($uploads as $upload) {
        $storageKey = bin2hex(random_bytes(32));
        $destination = $documentRoot . '/' . $storageKey;
        if (!move_uploaded_file($upload['tmp_name'], $destination)) {
            throw new RuntimeException('An admission document could not be stored safely.');
        }
        chmod($destination, 0600);
        $movedFiles[] = $destination;
        $documentInsert->execute([
            ':admission_id' => $admissionId,
            ':document_type' => $documentType,
            ':original_name' => $upload['original_name'],
            ':storage_key' => $storageKey,
            ':mime_type' => $upload['mime_type'],
            ':file_size' => $upload['size'],
            ':uploaded_by' => (int) $user['user_id'],
        ]);
    }

    $history = $pdo->prepare(
        "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
         VALUES (:admission_id, 'ADMISSION_CREATED', :details, :performed_by)"
    );
    $history->execute([
        ':admission_id' => $admissionId,
        ':details' => json_encode([
            'admission_code' => $admissionCode,
            'department_id' => $departmentId,
            'program_code' => $program['program_code'],
            'hostel_code' => $hostelCode,
            'document_count' => count($uploads),
            'parent_account_status' => $parentLoginStatus,
        ], JSON_THROW_ON_ERROR),
        ':performed_by' => (int) $user['user_id'],
    ]);

    $audit = $pdo->prepare(
        "INSERT INTO audit_logs
            (user_id, action, module, table_name, record_id, new_values)
         VALUES
            (:user_id, 'HOD_SUBMIT_ADMISSION', 'admissions', 'student_admissions', :record_id, :new_values)"
    );
    $audit->execute([
        ':user_id' => (int) $user['user_id'],
        ':record_id' => $admissionId,
        ':new_values' => json_encode([
            'student_id' => $studentId,
            'admission_code' => $admissionCode,
            'application_id' => $applicationId,
            'department_id' => $departmentId,
            'hostel_id' => (int) $quotaOption['hostel_id'],
            'quota_code' => $expectedQuotaCode,
            'parent_id' => $parentId,
            'document_count' => count($uploads),
        ], JSON_THROW_ON_ERROR),
    ]);

    $pdo->commit();
    if ($parentMobileLockAcquired && $parentMobileLockName !== null) {
        try {
            srmsReleaseParentMobileLock($pdo, $parentMobileLockName);
        } catch (Throwable $lockException) {
            error_log('SRMS Parent mobile lock release failed: ' . $lockException->getMessage());
        }
        $parentMobileLockAcquired = false;
    }
    $saved = $pdo->prepare(
        "SELECT admission.admission_id, admission.student_id, admission.admission_code,
                admission.admission_year, admission.admission_status, admission.verification_status,
                admission.allocation_status, admission.hostel_code, admission.full_name,
                department.department_name, program.program_name,
                CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name
         FROM student_admissions admission
         INNER JOIN departments department ON department.department_id = admission.department_id
         INNER JOIN programs program ON program.program_code = admission.program_code
         INNER JOIN students student ON student.student_id = admission.student_id
         WHERE admission.admission_id = :admission_id"
    );
    $saved->execute([':admission_id' => $admissionId]);
    admissionJson([
        'status' => 'success',
            'message' => 'Admission submitted and pending Warden verification. Parent access has been created or linked.',
        'data' => [
            'student' => $saved->fetch(PDO::FETCH_ASSOC),
            'parent' => [
                'login_id' => $parentLoginId,
                'activation_status' => $parentLoginStatus,
                'must_change_password' => $parentNeedsPasswordChange,
                'initial_password_method' => in_array($parentLoginStatus, ['CREATED', 'ACTIVATED'], true)
                    ? 'student_date_of_birth'
                    : null,
            ],
            'documents' => count($uploads),
            'allocation' => null,
            'allocation_exception' => false,
        ],
    ], 201);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($parentMobileLockAcquired && $parentMobileLockName !== null && isset($pdo)) {
        try {
            srmsReleaseParentMobileLock($pdo, $parentMobileLockName);
        } catch (Throwable) {
        }
    }
    foreach ($movedFiles as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    if ($exception->getCode() === '23000') {
        admissionJson(['status' => 'error', 'message' => 'A duplicate student, parent, or admission identifier already exists.'], 409);
    }
    error_log('SRMS HOD admission submission failed: ' . $exception->getMessage());
    admissionJson(['status' => 'error', 'message' => 'Unable to save the admission and related records.'], 503);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($parentMobileLockAcquired && $parentMobileLockName !== null && isset($pdo)) {
        try {
            srmsReleaseParentMobileLock($pdo, $parentMobileLockName);
        } catch (Throwable) {
        }
    }
    foreach ($movedFiles as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    $message = $exception->getMessage();
    $status = 422;
    if (str_contains($message, 'quota is exhausted') || str_contains($message, 'reserved by another registration')) {
        $status = 409;
    }
    if (str_contains($message, 'already uses this email')) {
        $status = 409;
    }
    if (str_contains($message, 'authorized department')) {
        $status = 403;
    }
    if ($status === 422) {
        error_log('SRMS HOD admission validation failed: ' . $message);
    }
    admissionJson(['status' => 'error', 'message' => $status === 422 ? $message : $message], $status);
}
