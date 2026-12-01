<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respondJson(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    exit();
}

require_once __DIR__ . '/../../middleware/session.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    respondJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['STUDENT']);

require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();
    $currentUser = getCurrentSrmsUser();
    if ($currentUser === null) {
        respondJson(['status' => 'error', 'message' => 'Authentication is required.'], 401);
    }
    $userId = (int) $currentUser['user_id'];

    // Get student_id for this user
    $stmtStu = $pdo->prepare('SELECT student_id, first_name, last_name, roll_no, registration_no FROM students WHERE user_id = :uid LIMIT 1');
    $stmtStu->execute([':uid' => $userId]);
    $student = $stmtStu->fetch(PDO::FETCH_ASSOC);

    if (!$student) {
        respondJson(['status' => 'error', 'message' => 'No student record linked to your account.'], 404);
    }

    $studentId = (int) $student['student_id'];

    // Fetch active allocation
    $sql = "SELECT
                ra.allocation_id,
                ra.allocation_start_date,
                ra.allocation_end_date,
                ra.allocation_status,
                ra.remarks,
                r.room_number,
                r.room_type,
                r.capacity AS room_capacity,
                f.floor_name,
                b.block_name,
                h.hostel_name,
                h.hostel_id,
                h.hostel_code,
                h.hostel_type,
                h.address AS hostel_address
            FROM room_allocations ra
            JOIN rooms r         ON r.room_id    = ra.room_id
            JOIN floors f        ON f.floor_id   = r.floor_id
            JOIN blocks b        ON b.block_id   = f.block_id
            JOIN hostels h       ON h.hostel_id  = b.hostel_id
            WHERE ra.student_id = :sid
              AND ra.allocation_status = 'ACTIVE'
            ORDER BY ra.created_at DESC
            LIMIT 1";

    $stmtAlloc = $pdo->prepare($sql);
    $stmtAlloc->execute([':sid' => $studentId]);
    $allocation = $stmtAlloc->fetch(PDO::FETCH_ASSOC);

    respondJson([
        'status' => 'success',
        'data'   => [
            'student'    => [
                'student_id'      => $studentId,
                'name'            => trim($student['first_name'] . ' ' . $student['last_name']),
                'roll_no'         => $student['roll_no'],
                'registration_no' => $student['registration_no'],
            ],
            'allocation' => $allocation ?: null,
        ],
    ]);

} catch (Throwable $e) {
    error_log('SRMS my-allocation.php error: ' . $e->getMessage());
    respondJson(['status' => 'error', 'message' => 'Unable to load your allocation details.'], 503);
}
