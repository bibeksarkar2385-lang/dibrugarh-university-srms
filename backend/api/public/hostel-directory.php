<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/warden_hostel_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';
srmsSendCorsHeaders();

function publicHostelDirectoryResponse(array $payload, int $status = 200): void
{
    srmsSessionJson($payload, $status);
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    publicHostelDirectoryResponse([
        'status' => 'error',
        'message' => 'Method not allowed.',
    ], 405);
}

require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);

    $wardenLoginContext = ($_GET['context'] ?? '') === 'warden_login';
    if (SRMS_DEMO_SCOPE_ENABLED && $wardenLoginContext) {
        $hostelIds = srmsDemoHostelIds();
        $placeholders = implode(',', array_fill(0, count($hostelIds), '?'));
        $statement = $pdo->prepare(
            "SELECT hostel_id, hostel_code, hostel_name, hostel_type
             FROM hostels
             WHERE status = 'ACTIVE' AND hostel_id IN ({$placeholders})
             ORDER BY hostel_code"
        );
        $statement->execute($hostelIds);
        $hostels = [];
        foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $hostel) {
            $hostels[] = [
                'hostel_id' => (int) $hostel['hostel_id'],
                'hostel_code' => (string) $hostel['hostel_code'],
                'hostel_name' => srmsCleanHostelDisplayName(
                    (string) $hostel['hostel_code'],
                    (string) $hostel['hostel_name'],
                ),
                'hostel_type' => (string) $hostel['hostel_type'],
            ];
        }

        publicHostelDirectoryResponse([
            'status' => 'success',
            'data' => ['hostels' => $hostels],
            'total' => count($hostels),
        ]);
    }

    if (SRMS_DEMO_SCOPE_ENABLED) {
        $hostels = array_map(
            static fn (array $group): array => [
                'hostel_code' => $group['hostel_code'],
                'hostel_id' => $group['hostel_id'],
                'hostel_name' => $group['hostel_name'],
                'hostel_type' => $group['hostel_type'],
                'hostel_ids' => $group['hostel_ids'],
            ],
            srmsDemoHostelChoices(srmsDemoHostelIds()),
        );

        publicHostelDirectoryResponse([
            'status' => 'success',
            'data' => ['hostels' => $hostels],
            'total' => count($hostels),
        ]);
    }

    $statement = $pdo->query(
        "SELECT hostel_id, hostel_code, hostel_name
         FROM hostels
         WHERE status = 'ACTIVE'
         ORDER BY hostel_name, hostel_id"
    );
    $hostels = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $hostel) {
        $hostels[] = [
            'hostel_id' => (int) $hostel['hostel_id'],
            'hostel_name' => srmsCleanHostelDisplayName(
                (string) $hostel['hostel_code'],
                (string) $hostel['hostel_name'],
            ),
        ];
    }

    publicHostelDirectoryResponse([
        'status' => 'success',
        'data' => ['hostels' => $hostels],
        'total' => count($hostels),
    ]);
} catch (Throwable $exception) {
    error_log('SRMS public hostel directory error: ' . $exception->getMessage());
    publicHostelDirectoryResponse([
        'status' => 'error',
        'message' => 'Unable to retrieve the hostel directory.',
    ], 503);
}
