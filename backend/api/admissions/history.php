<?php

declare(strict_types=1);

require_once __DIR__ . '/common.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    admissionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(admissionStaffRoles());
$user = getCurrentSrmsUser();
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

    $statement = $pdo->prepare(
        "SELECT h.event_type, h.created_at,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', staff.first_name, staff.middle_name, staff.last_name)), ''), 'Staff member') AS actor_name
         FROM student_admission_history h
         INNER JOIN users u ON u.user_id = h.performed_by
         LEFT JOIN staff_profiles staff ON staff.user_id = u.user_id
         WHERE h.admission_id = :admission_id
         ORDER BY h.created_at, h.history_id"
    );
    $statement->execute([':admission_id' => $record['admission_id']]);
    admissionJson(['status' => 'success', 'data' => $statement->fetchAll(PDO::FETCH_ASSOC)]);
} catch (Throwable $exception) {
    error_log('SRMS admission history lookup failed: ' . $exception->getMessage());
    admissionJson(['status' => 'error', 'message' => 'Unable to load admission history.'], 503);
}
