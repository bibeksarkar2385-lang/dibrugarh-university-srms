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
        error_log('SRMS registration lookup failed: ' . $exception->getMessage());
        admissionJson(['status' => 'error', 'message' => 'Unable to search admission records.'], 503);
    }
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: GET, POST, OPTIONS');
    admissionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsCsrfToken();
$input = admissionInput();
$code = strtoupper(trim((string) ($input['admission_code'] ?? '')));
$registration = trim((string) ($input['registration_no'] ?? ''));
$registrationConfirmation = trim((string) ($input['registration_no_confirmation'] ?? ''));
$roll = trim((string) ($input['roll_no'] ?? ''));
$rollConfirmation = trim((string) ($input['roll_no_confirmation'] ?? ''));

if (!admissionCodeIsValid($code)) {
    admissionJson(['status' => 'error', 'message' => 'A valid provisional admission code is required.'], 422);
}
if ($registration === '' || strlen($registration) > 50 || $registration !== $registrationConfirmation) {
    admissionJson(['status' => 'error', 'message' => 'Enter and verify the official registration number.'], 422);
}
if ($roll === '' || strlen($roll) > 50 || $roll !== $rollConfirmation) {
    admissionJson(['status' => 'error', 'message' => 'Enter and verify the official roll number.'], 422);
}

try {
    $pdo = getDatabaseConnection();
    $pdo->beginTransaction();
    $lookup = $pdo->prepare(
        'SELECT admission_id, student_id, hostel_code, registration_status, admission_status
         FROM student_admissions WHERE admission_code = :code FOR UPDATE'
    );
    $lookup->execute([':code' => $code]);
    $admission = $lookup->fetch(PDO::FETCH_ASSOC);
    if (!$admission) {
        $pdo->rollBack();
        admissionJson(['status' => 'error', 'message' => 'No admission record was found for that code.'], 404);
    }
    if (!admissionHasHostelAccess($pdo, $user, (string) $admission['hostel_code'], (int) $admission['student_id'])) {
        $pdo->rollBack();
        admissionJson(['status' => 'error', 'message' => 'This admission is outside your assigned hostel scope.'], 403);
    }
    if ($admission['registration_status'] !== 'PENDING') {
        $pdo->rollBack();
        admissionJson(['status' => 'error', 'message' => 'Registration details have already been completed and cannot be overwritten.'], 409);
    }
    if (in_array($admission['admission_status'], ['REJECTED', 'CANCELLED'], true)) {
        $pdo->rollBack();
        admissionJson(['status' => 'error', 'message' => 'Registration cannot be completed for a rejected or cancelled admission.'], 409);
    }

    $updateStudent = $pdo->prepare(
        'UPDATE students SET registration_no = :registration_no, roll_no = :roll_no
         WHERE student_id = :student_id'
    );
    $updateStudent->execute([
        ':registration_no' => $registration,
        ':roll_no' => $roll,
        ':student_id' => (int) $admission['student_id'],
    ]);

    $updateAdmission = $pdo->prepare(
        "UPDATE student_admissions
         SET registration_status = 'COMPLETED',
             registration_updated_at = CURRENT_TIMESTAMP,
             updated_by = :updated_by
         WHERE admission_id = :admission_id AND registration_status = 'PENDING'"
    );
    $updateAdmission->execute([
        ':updated_by' => (int) $user['user_id'],
        ':admission_id' => (int) $admission['admission_id'],
    ]);
    if ($updateAdmission->rowCount() !== 1) {
        $pdo->rollBack();
        admissionJson(['status' => 'error', 'message' => 'Registration details were updated by another request. Reload the record.'], 409);
    }

    $history = $pdo->prepare(
        "INSERT INTO student_admission_history (admission_id, event_type, details, performed_by)
         VALUES (:admission_id, 'REGISTRATION_UPDATED', :details, :performed_by)"
    );
    $history->execute([
        ':admission_id' => (int) $admission['admission_id'],
        ':details' => json_encode([
            'registration_status' => 'COMPLETED',
            'registration_no' => $registration,
            'roll_no' => $roll,
        ], JSON_THROW_ON_ERROR),
        ':performed_by' => (int) $user['user_id'],
    ]);
    $pdo->commit();

    admissionJson([
        'status' => 'success',
        'message' => 'Official registration and roll numbers have been recorded.',
        'data' => admissionRecord($pdo, $code),
    ]);
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($exception->getCode() === '23000') {
        admissionJson(['status' => 'error', 'message' => 'That official registration number or roll number is already assigned.'], 409);
    }
    error_log('SRMS registration update failed: ' . $exception->getMessage());
    admissionJson(['status' => 'error', 'message' => 'Unable to update registration details.'], 503);
} catch (Throwable $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('SRMS registration update failed: ' . $exception->getMessage());
    admissionJson(['status' => 'error', 'message' => 'Unable to update registration details.'], 503);
}
