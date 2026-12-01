<?php

declare(strict_types=1);

require_once __DIR__ . '/workflow_helpers.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';

requireSrmsRole('HOSTEL_WARDEN');
$user = getCurrentSrmsUser();
if ($user === null || !srmsCanMutateRoomAllocations($user) || !is_int($user['active_hostel_id'] ?? null)) {
    admissionJson(['status' => 'error', 'message' => 'An active Warden hostel session is required.'], 403);
}
$documentId = filter_var($_GET['document_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if (!is_int($documentId)) {
    admissionJson(['status' => 'error', 'message' => 'Choose a valid admission document.'], 400);
}

try {
    $pdo = getDatabaseConnection();
    $scope = srmsLoadAllocationScope($pdo, $user);
    $hostelId = (int) $user['active_hostel_id'];
    if ($scope['access'] !== 'scoped' || !in_array($hostelId, $scope['hostel_ids'], true)) {
        admissionJson(['status' => 'error', 'message' => 'An active Warden assignment is required.'], 403);
    }
    $group = srmsDemoHostelGroupForId($hostelId);
    if ($group === null) {
        admissionJson(['status' => 'error', 'message' => 'The assigned hostel has no admissions scope.'], 403);
    }
    $statement = $pdo->prepare(
        "SELECT document.storage_key, document.original_name, document.mime_type
         FROM admission_documents document
         INNER JOIN student_admissions admission ON admission.admission_id = document.admission_id
         INNER JOIN hostel_applications application ON application.student_id = admission.student_id
         WHERE document.document_id = :document_id
           AND (
                application.preferred_hostel_id = :preferred_hostel_id
                OR EXISTS (
                    SELECT 1 FROM room_allocations allocation
                    WHERE allocation.application_id = application.application_id
                      AND allocation.hostel_id = :allocated_hostel_id
                      AND allocation.allocation_status = 'ACTIVE'
                      AND allocation.allocation_start_date <= CURRENT_DATE
                      AND (allocation.allocation_end_date IS NULL
                           OR allocation.allocation_end_date >= CURRENT_DATE)
                )
           )
         LIMIT 1"
    );
    $statement->execute([
        ':document_id' => $documentId,
        ':preferred_hostel_id' => $hostelId,
        ':allocated_hostel_id' => $hostelId,
    ]);
    $document = $statement->fetch(PDO::FETCH_ASSOC);
    if (!$document || preg_match('/\A[a-f0-9]{64}\z/', (string) $document['storage_key']) !== 1) {
        admissionJson(['status' => 'error', 'message' => 'The requested document is not available in your assigned hostel.'], 404);
    }
    $path = dirname(__DIR__, 2) . '/private/admission-documents/' . $document['storage_key'];
    if (!is_file($path) || !is_readable($path)) {
        admissionJson(['status' => 'error', 'message' => 'The private admission document is unavailable.'], 404);
    }
    $mimeType = in_array($document['mime_type'], ['application/pdf', 'image/jpeg', 'image/png'], true)
        ? (string) $document['mime_type']
        : 'application/octet-stream';
    $fileName = preg_replace('/[^A-Za-z0-9._-]/', '_', (string) $document['original_name']) ?: 'admission-document';
    header('Content-Type: ' . $mimeType);
    header('Content-Length: ' . (string) filesize($path));
    header('Content-Disposition: inline; filename="' . $fileName . '"');
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($path);
} catch (Throwable $exception) {
    error_log('SRMS admission document access failed: ' . $exception->getMessage());
    admissionJson(['status' => 'error', 'message' => 'Unable to load the admission document.'], 503);
}
