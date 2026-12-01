<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, OPTIONS');
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit();
}

require_once __DIR__ . '/../../middleware/session.php';
requireAnySrmsRole([
    'VICE_CHANCELLOR',
    'REGISTRAR',
    'CHIEF_WARDEN',
    'ASSOCIATE_CHIEF_WARDEN',
    'HOSTEL_WARDEN',
    'STUDENT',
    'PARENT',
    'SYSTEM_ADMIN',
]);
require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();
    $currentUser = getCurrentSrmsUser();
    if ($currentUser === null) {
        http_response_code(401);
        echo json_encode(['status' => 'error', 'message' => 'Authentication is required.']);
        exit();
    }
    $roles = $currentUser['roles'];
    $params = [];
    $scope = '';
    $where = [];

    if (in_array('SYSTEM_ADMIN', $roles, true)
        || in_array('REGISTRAR', $roles, true)
        || in_array('VICE_CHANCELLOR', $roles, true)
        || in_array('CHIEF_WARDEN', $roles, true)) {
        $scope = 'university';
    } else {
        $userId = (int) $currentUser['user_id'];
        $scopeClauses = [];

        if (in_array('STUDENT', $roles, true)) {
            $scopeClauses[] = 's.user_id = :student_user_id';
            $params[':student_user_id'] = $userId;
        }

        if (in_array('PARENT', $roles, true)) {
            $scopeClauses[] = 'EXISTS (
                SELECT 1
                FROM parent_student_relationships psr
                INNER JOIN parents parent_profile ON parent_profile.parent_id = psr.parent_id
                WHERE psr.student_id = s.student_id
                  AND parent_profile.user_id = :parent_user_id
                  AND parent_profile.status = \'ACTIVE\'
            )';
            $params[':parent_user_id'] = $userId;
        }

        $assignmentTypes = [];
        if (in_array('HOSTEL_WARDEN', $roles, true)) {
            $assignmentTypes[] = 'WARDEN';
        }
        if (in_array('ASSOCIATE_CHIEF_WARDEN', $roles, true)) {
            $assignmentTypes[] = 'ASSISTANT_WARDEN';
        }

        if ($assignmentTypes !== []) {
            if ($currentUser['active_portal'] === 'HOSTEL_WARDEN') {
                $hostelIds = [$currentUser['active_hostel_id']];
            } else {
                $typePlaceholders = [];
                $assignmentParams = [':user_id' => $userId];
                foreach ($assignmentTypes as $index => $assignmentType) {
                    $placeholder = ':assignment_type_' . $index;
                    $typePlaceholders[] = $placeholder;
                    $assignmentParams[$placeholder] = $assignmentType;
                }

                $assignmentStatement = $pdo->prepare(
                    "SELECT DISTINCT wa.hostel_id
                     FROM warden_assignments wa
                     INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
                     INNER JOIN hostels h ON h.hostel_id = wa.hostel_id
                     WHERE sp.user_id = :user_id
                       AND sp.status = 'ACTIVE'
                       AND wa.assignment_type IN (" . implode(', ', $typePlaceholders) . ")
                       AND wa.status = 'ACTIVE'
                       AND wa.start_date <= CURRENT_DATE
                       AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)
                       AND h.status = 'ACTIVE'"
                );
                $assignmentStatement->execute($assignmentParams);
                $hostelIds = array_map('intval', $assignmentStatement->fetchAll(PDO::FETCH_COLUMN));
            }

            if ($hostelIds === []) {
                http_response_code(403);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No active hostel assignment is configured for this account.',
                ]);
                exit();
            }

            $placeholders = [];
            foreach ($hostelIds as $index => $hostelId) {
                $placeholder = ':hostel_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = $hostelId;
            }
            $scopeClauses[] = 'residence.hostel_id IN (' . implode(', ', $placeholders) . ')';
        }

        if ($scopeClauses === []) {
            http_response_code(403);
            echo json_encode([
                'status' => 'error',
                'message' => 'No student or hostel scope is configured for this account.',
            ]);
            exit();
        }

        $scope = $assignmentTypes !== [] ? 'assigned_hostels' : 'linked_students';
        $where = ['(' . implode(' OR ', $scopeClauses) . ')'];
    }

    $yearFilter = $_GET['academic_year'] ?? '';
    $typeFilter = $_GET['fee_type'] ?? '';
    $statusFilter = $_GET['status'] ?? '';
    foreach (['academic_year' => $yearFilter, 'fee_type' => $typeFilter, 'status' => $statusFilter] as $filterName => $filterValue) {
        if (!is_string($filterValue) || strlen($filterValue) > 50) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => "Invalid {$filterName} filter."]);
            exit();
        }
    }

    if ($yearFilter !== '') {
        $where[] = 'fee.academic_year = :academic_year';
        $params[':academic_year'] = $yearFilter;
    }
    if ($typeFilter !== '') {
        $where[] = 'fee.fee_type = :fee_type';
        $params[':fee_type'] = strtoupper($typeFilter);
    }
    if ($statusFilter !== '') {
        $statusFilter = strtoupper($statusFilter);
        if (!in_array($statusFilter, ['PENDING', 'PARTIAL', 'PAID', 'CANCELLED'], true)) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'Invalid fee status filter.']);
            exit();
        }
        $where[] = "CASE
            WHEN fee.status = 'CANCELLED' THEN 'CANCELLED'
            WHEN GREATEST(COALESCE(payment_totals.paid_amount, 0), 0) >= fee.amount THEN 'PAID'
            WHEN GREATEST(COALESCE(payment_totals.paid_amount, 0), 0) > 0 THEN 'PARTIAL'
            ELSE 'PENDING'
        END = :fee_status";
        $params[':fee_status'] = $statusFilter;
    }

    $query = "SELECT fee.fee_id,
                     s.student_id,
                     CONCAT_WS(' ', s.first_name, s.middle_name, s.last_name) AS student_name,
                     s.registration_no,
                     s.roll_no,
                     d.department_name,
                     residence.hostel_name,
                     residence.hostel_id AS current_hostel_id,
                     residence.block_name AS current_block_name,
                     residence.room_number AS current_room_number,
                     residence.allocation_status AS current_allocation_status,
                     residence.residential_status AS current_residential_status,
                     fee.fee_type,
                     fee.academic_year,
                     fee.description,
                     fee.amount,
                     GREATEST(COALESCE(payment_totals.paid_amount, 0), 0) AS paid_amount,
                     GREATEST(fee.amount - GREATEST(COALESCE(payment_totals.paid_amount, 0), 0), 0) AS amount_due,
                     fee.due_date,
                     (SELECT p.payment_date
                      FROM payments p
                      WHERE p.fee_id = fee.fee_id AND p.status = 'SUCCESS'
                      ORDER BY p.payment_date DESC, p.payment_id DESC
                      LIMIT 1) AS last_payment_date,
                     (SELECT p.transaction_reference
                      FROM payments p
                      WHERE p.fee_id = fee.fee_id AND p.status = 'SUCCESS'
                      ORDER BY p.payment_date DESC, p.payment_id DESC
                      LIMIT 1) AS payment_reference,
                     CASE
                         WHEN fee.status = 'CANCELLED' THEN 'CANCELLED'
                         WHEN GREATEST(COALESCE(payment_totals.paid_amount, 0), 0) >= fee.amount THEN 'PAID'
                         WHEN GREATEST(COALESCE(payment_totals.paid_amount, 0), 0) > 0 THEN 'PARTIAL'
                         ELSE 'PENDING'
                     END AS status
              FROM fees fee
              INNER JOIN students s ON s.student_id = fee.student_id
              INNER JOIN programs pr ON pr.program_id = s.program_id
              INNER JOIN departments d ON d.department_id = pr.department_id
              LEFT JOIN v_student_residential_status residence ON residence.student_id = s.student_id
              LEFT JOIN (
                  SELECT fee_id,
                         SUM(CASE
                             WHEN status = 'SUCCESS' THEN amount
                             WHEN status = 'REFUNDED' THEN -amount
                             ELSE 0
                         END) AS paid_amount
                  FROM payments
                  GROUP BY fee_id
              ) payment_totals ON payment_totals.fee_id = fee.fee_id
              WHERE " . implode(' AND ', $where === [] ? ['1=1'] : $where) . "
              ORDER BY fee.due_date IS NULL, fee.due_date, fee.fee_id DESC";

    $statement = $pdo->prepare($query);
    $statement->execute($params);
    $fees = $statement->fetchAll();

    foreach ($fees as &$fee) {
        $fee['fee_id'] = (int) $fee['fee_id'];
        $fee['student_id'] = (int) $fee['student_id'];
        $fee['amount'] = (float) $fee['amount'];
        $fee['paid_amount'] = (float) $fee['paid_amount'];
        $fee['amount_due'] = (float) $fee['amount_due'];
    }
    unset($fee);

    $billableFees = array_filter($fees, static fn (array $fee): bool => $fee['status'] !== 'CANCELLED');
    $totals = [
        'total' => array_sum(array_column($billableFees, 'amount')),
        'paid' => array_sum(array_column($billableFees, 'paid_amount')),
        'due' => array_sum(array_column($billableFees, 'amount_due')),
        'pending_count' => count(array_filter(
            $billableFees,
            static fn (array $fee): bool => in_array($fee['status'], ['PENDING', 'PARTIAL'], true)
        )),
    ];

    echo json_encode([
        'status' => 'success',
        'data' => $fees,
        'fees' => $fees,
        'totals' => $totals,
        'filters' => [
            'academic_years' => array_values(array_unique(array_filter(array_column($fees, 'academic_year')))),
            'fee_types' => array_values(array_unique(array_filter(array_column($fees, 'fee_type')))),
            'statuses' => array_values(array_unique(array_column($fees, 'status'))),
        ],
        'total' => count($fees),
        'scope' => $scope,
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS fee ledger failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load fee records from the database.',
    ]);
}
