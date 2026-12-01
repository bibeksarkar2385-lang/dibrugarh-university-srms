<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');

function publicHostelResponse(array $payload, int $status = 200): void
{
    http_response_code($status);
    echo json_encode(
        $payload,
        JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE
    );
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    publicHostelResponse([
        'status' => 'error',
        'message' => 'Method not allowed.'
    ], 405);
}

require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../config/demo_scope.php';

try {
    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);

    $choices = srmsDemoHostelChoices(srmsDemoHostelIds());
    $hostelIds = srmsDemoHostelIds();
    $placeholders = implode(',', array_fill(0, count($hostelIds), '?'));
    $statement = $pdo->prepare(
        "SELECT h.hostel_id, h.total_capacity,
                COALESCE(occupancy.occupied_beds, 0) AS current_occupancy
         FROM hostels h
         LEFT JOIN (
             SELECT hostel_id, SUM(occupied_count) AS occupied_beds
             FROM v_room_occupancy
             GROUP BY hostel_id
         ) occupancy ON occupancy.hostel_id = h.hostel_id
         WHERE h.hostel_id IN ({$placeholders})
           AND h.status = 'ACTIVE'"
    );
    $statement->execute($hostelIds);
    $hostelRows = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $hostelRows[(int) $row['hostel_id']] = $row;
    }

    $hostels = [];
    $totalCapacity = 0;
    $capacitySpecified = true;
    $currentOccupancy = 0;
    foreach ($choices as $choice) {
        $capacity = 0;
        $groupCapacitySpecified = true;
        $occupancy = 0;
        foreach ($choice['hostel_ids'] as $hostelId) {
            $row = $hostelRows[$hostelId] ?? null;
            if ($row === null) {
                throw new RuntimeException("Configured demo hostel ID {$hostelId} is unavailable.");
            }
            if ($row['total_capacity'] === null) {
                $groupCapacitySpecified = false;
            } else {
                $capacity += (int) $row['total_capacity'];
            }
            $occupancy += (int) $row['current_occupancy'];
        }
        if (!$groupCapacitySpecified) {
            $capacitySpecified = false;
        } else {
            $totalCapacity += $capacity;
        }
        $currentOccupancy += $occupancy;
        $hostels[] = [
            'hostel_code' => $choice['hostel_code'],
            'hostel_name' => $choice['hostel_name'],
            'hostel_type' => $choice['hostel_type'],
            'total_capacity' => $groupCapacitySpecified ? $capacity : null,
            'current_occupancy' => $occupancy,
            'constituent_hostels' => count($choice['hostel_ids']),
            'hostel_ids' => $choice['hostel_ids'],
        ];
    }

    publicHostelResponse([
        'status' => 'success',
        'message' => 'Demo hostel overview retrieved successfully.',
        'data' => $hostels,
        'total' => count($hostels),
        'summary' => [
            'total_hostels' => count($hostels),
            'total_capacity' => $capacitySpecified ? $totalCapacity : null,
            'current_occupancy' => $currentOccupancy,
            'available_beds' => $capacitySpecified
                ? max(0, $totalCapacity - $currentOccupancy)
                : null,
        ],
    ]);

} catch (Throwable $exception) {
    error_log(
        'SRMS public hostel directory error: ' .
        $exception->getMessage()
    );

    publicHostelResponse([
        'status' => 'error',
        'message' => 'Unable to retrieve the hostel directory.'
    ], 503);
}
