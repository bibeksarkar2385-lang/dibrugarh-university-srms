<?php

declare(strict_types=1);

require_once __DIR__ . '/common.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

requireAnySrmsRole(admissionStaffRoles());
$user = getCurrentSrmsUser();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $code = $_GET['code'] ?? '';
    if (!is_string($code) || !admissionCodeIsValid($code)) {
        admissionJson(['status' => 'error', 'message' => 'A valid provisional admission code is required.'], 400);
    }

    try {
        $pdo = getDatabaseConnection();
        $record = admissionRecord($pdo, strtoupper($code));
        if ($record === null) {
            admissionJson(['status' => 'error', 'message' => 'No admission record was found for that code.'], 404);
        }
        if (!admissionHasHostelAccess($pdo, $user, (string) $record['hostel_code'], (int) $record['student_id'])) {
            admissionJson(['status' => 'error', 'message' => 'This admission is outside your assigned hostel scope.'], 403);
        }

        admissionJson(['status' => 'success', 'data' => $record]);
    } catch (Throwable $exception) {
        error_log('SRMS admission lookup failed: ' . $exception->getMessage());
        admissionJson(['status' => 'error', 'message' => 'Unable to search admission records.'], 503);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST, OPTIONS');
    admissionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsCsrfToken();
$input = admissionInput();

$fullName = trim((string) ($input['full_name'] ?? ''));
$email = strtolower(trim((string) ($input['email'] ?? '')));
$phone = trim((string) ($input['phone'] ?? ''));
$parentName = trim((string) ($input['parent_name'] ?? ''));
$parentPhone = trim((string) ($input['parent_phone'] ?? ''));
$hostelCode = strtoupper(trim((string) ($input['hostel_code'] ?? '')));
$admissionInformation = trim((string) ($input['admission_information'] ?? ''));
$programCode = strtoupper(trim((string) ($input['program_code'] ?? '')));
$departmentIdInput = $input['department_id'] ?? null;
$semesterInput = $input['semester_number'] ?? null;
$yearInput = $input['admission_year'] ?? null;

$errors = [];
$year = filter_var($yearInput, FILTER_VALIDATE_INT);
$departmentId = filter_var($departmentIdInput, FILTER_VALIDATE_INT);
$semester = filter_var($semesterInput, FILTER_VALIDATE_INT);
$currentYear = (int) date('Y');
if ($year === false || $year < 2000 || $year > $currentYear + 1) {
    $errors['admission_year'] = 'Choose a valid admission year.';
}
if ($departmentId === false || $departmentId < 1) {
    $errors['department_id'] = 'Choose a valid department.';
}
if ($semester === false || $semester < 1 || $semester > 10) {
    $errors['semester_number'] = 'Semester must be between 1 and 10.';
}
if ($fullName === '' || strlen($fullName) > 200) {
    $errors['full_name'] = 'Enter a student name up to 200 characters.';
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
    $errors['email'] = 'Enter a valid student email address.';
}
if ($phone === '' || strlen($phone) > 20 || preg_match('/\A[0-9+(). -]{6,20}\z/', $phone) !== 1) {
    $errors['phone'] = 'Enter a valid student phone number.';
}
if ($parentName === '' || strlen($parentName) > 200) {
    $errors['parent_name'] = 'Enter a parent or guardian name.';
}
if ($parentPhone === '' || strlen($parentPhone) > 30 || preg_match('/\A[0-9+(). -]{6,30}\z/', $parentPhone) !== 1) {
    $errors['parent_phone'] = 'Enter a valid parent or guardian phone number.';
}
if ($programCode === '' || strlen($programCode) > 30) {
    $errors['program_code'] = 'Choose a valid programme.';
}
if ($hostelCode === '') {
    $errors['hostel_code'] = 'Choose a supported hostel.';
}
if (strlen($admissionInformation) > 4000) {
    $errors['admission_information'] = 'Admission information must not exceed 4,000 characters.';
}
if ($errors !== []) {
    admissionJson(['status' => 'error', 'message' => 'Review the highlighted admission fields.', 'errors' => $errors], 422);
}

$nameParts = preg_split('/\s+/', $fullName, -1, PREG_SPLIT_NO_EMPTY) ?: [];
$firstName = array_shift($nameParts) ?? '';
$lastName = count($nameParts) > 0 ? array_pop($nameParts) : '';
$middleName = $nameParts === [] ? null : implode(' ', $nameParts);
if (strlen($firstName) > 100 || strlen($lastName) > 100 || ($middleName !== null && strlen($middleName) > 100)) {
    admissionJson(['status' => 'error', 'message' => 'The student name is too long for the student record fields.'], 422);
}

try {
    $pdo = getDatabaseConnection();
    if (!admissionHasHostelAccess($pdo, $user, $hostelCode)) {
        admissionJson(['status' => 'error', 'message' => 'The selected hostel is not available in your assigned scope.'], 403);
    }

    $programmeStatement = $pdo->prepare(
        "SELECT p.program_id, p.program_code, p.program_name, d.department_id
         FROM programs p
         INNER JOIN departments d ON d.department_id = p.department_id
         WHERE p.program_code = :program_code
           AND p.status = 'ACTIVE'
           AND d.status = 'ACTIVE'
         LIMIT 1"
    );
    $programmeStatement->execute([':program_code' => $programCode]);
    $programme = $programmeStatement->fetch(PDO::FETCH_ASSOC);
    if (!$programme || (int) $programme['department_id'] !== $departmentId) {
        admissionJson(['status' => 'error', 'message' => 'The selected programme is not active in that department.'], 422);
    }

    $pdo->beginTransaction();
    $duplicate = $pdo->prepare(
        'SELECT student_id FROM students WHERE email = :email LIMIT 1 FOR UPDATE'
    );
    $duplicate->execute([':email' => $email]);
    if ($duplicate->fetchColumn() !== false) {
        $pdo->rollBack();
        admissionJson(['status' => 'error', 'message' => 'A student record already uses this email address.'], 409);
    }

    $sequence = $pdo->prepare(
        'INSERT INTO admission_sequences (admission_year, program_code, last_serial)
         VALUES (:year, :program_code, 0)
         ON DUPLICATE KEY UPDATE program_code = VALUES(program_code)'
    );
    $sequence->execute([':year' => $year, ':program_code' => $programCode]);
    $readSequence = $pdo->prepare(
        'SELECT last_serial FROM admission_sequences
         WHERE admission_year = :year AND program_code = :program_code
         FOR UPDATE'
    );
    $readSequence->execute([':year' => $year, ':program_code' => $programCode]);
    $serial = (int) $readSequence->fetchColumn() + 1;
    if ($serial > 99999) {
        $pdo->rollBack();
        admissionJson(['status' => 'error', 'message' => 'The admission serial limit has been reached for this programme and year.'], 409);
    }

    $admissionCode = buildAdmissionCode((int) $year, $programCode, $serial);
    $updateSequence = $pdo->prepare(
        'UPDATE admission_sequences SET last_serial = :serial
         WHERE admission_year = :year AND program_code = :program_code'
    );
    $updateSequence->execute([
        ':serial' => $serial,
        ':year' => $year,
        ':program_code' => $programCode,
    ]);

    $studentInsert = $pdo->prepare(
        "INSERT INTO students
            (registration_no, roll_no, program_id, first_name, middle_name, last_name,
             phone, email, admission_date, student_status)
         VALUES (NULL, NULL, :program_id, :first_name, :middle_name, :last_name,
                 :phone, :email, CURRENT_DATE, 'ACTIVE')"
    );
    $studentInsert->execute([
        ':program_id' => (int) $programme['program_id'],
        ':first_name' => $firstName,
        ':middle_name' => $middleName,
        ':last_name' => $lastName,
        ':phone' => $phone,
        ':email' => $email,
    ]);
    $studentId = (int) $pdo->lastInsertId();

    $admissionInsert = $pdo->prepare(
        "INSERT INTO student_admissions
            (student_id, admission_year, program_code, serial_number, admission_code,
             full_name, department_id, semester_number, student_email, student_phone,
             parent_name, parent_phone, hostel_code, admission_information,
             admission_status, registration_status, created_by)
         VALUES
            (:student_id, :year, :program_code, :serial, :code, :full_name,
             :department_id, :semester, :email, :phone, :parent_name, :parent_phone,
             :hostel_code, :admission_information, 'PROVISIONAL', 'PENDING', :created_by)"
    );
    $admissionInsert->execute([
        ':student_id' => $studentId,
        ':year' => $year,
        ':program_code' => $programCode,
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

    $history = $pdo->prepare(
        "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
         VALUES (:admission_id, 'ADMISSION_CREATED', :details, :performed_by)"
    );
    $history->execute([
        ':admission_id' => $admissionId,
        ':details' => json_encode([
            'admission_code' => $admissionCode,
            'admission_status' => 'PROVISIONAL',
            'registration_status' => 'PENDING',
        ], JSON_THROW_ON_ERROR),
        ':performed_by' => (int) $user['user_id'],
    ]);
    $pdo->commit();

    admissionJson([
        'status' => 'success',
        'message' => 'Provisional admission created.',
        'data' => [
            'student_id' => $studentId,
            'admission_code' => $admissionCode,
            'admission_year' => (int) $year,
            'programme' => $programme['program_name'],
            'programme_code' => $programCode,
            'admission_status' => 'PROVISIONAL',
            'registration_status' => 'PENDING',
        ],
    ], 201);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($exception->getCode() === '23000') {
        admissionJson(['status' => 'error', 'message' => 'A duplicate admission or official identifier already exists.'], 409);
    }
    error_log('SRMS provisional admission failed: ' . $exception->getMessage());
    admissionJson(['status' => 'error', 'message' => 'Unable to create the provisional admission.'], 503);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('SRMS provisional admission failed: ' . $exception->getMessage());
    admissionJson(['status' => 'error', 'message' => 'Unable to create the provisional admission.'], 503);
}
