<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function respondWithJson(array $payload, int $status = 200): void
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
    respondWithJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireAnySrmsRole(['VICE_CHANCELLOR', 'REGISTRAR', 'HOD']);

$pageInput = $_GET['page'] ?? '1';
$pageSizeInput = $_GET['page_size'] ?? '25';
$page = is_string($pageInput) && preg_match('/\A[1-9][0-9]{0,6}\z/', $pageInput)
    ? (int) $pageInput
    : 0;
$pageSize = is_string($pageSizeInput) && preg_match('/\A[0-9]{1,3}\z/', $pageSizeInput)
    ? (int) $pageSizeInput
    : 0;

if ($page < 1 || $page > 1000000 || !in_array($pageSize, [10, 25, 50, 100], true)) {
    respondWithJson([
        'status' => 'error',
        'message' => 'Page must be a positive integer and page_size must be 10, 25, 50, or 100.',
    ], 400);
}

$search = $_GET['search'] ?? '';
$department = $_GET['department'] ?? '';
$programme = $_GET['programme'] ?? '';
$academicSession = $_GET['academic_session'] ?? '';
if (!is_string($search) || !is_string($department) || !is_string($programme) || !is_string($academicSession)
    || strlen($search) > 200 || strlen($department) > 255 || strlen($programme) > 255 || strlen($academicSession) > 20) {
    respondWithJson(['status' => 'error', 'message' => 'One or more filter values are invalid.'], 400);
}

$search = trim($search);
$department = trim($department);
$programme = trim($programme);
$academicSession = trim($academicSession);

require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();

    $user = getCurrentSrmsUser();
    $scopeDepartmentNames = [];
    $scopeDepartmentId = null;

    if ($user['active_portal'] === 'HOD') {
        $scopeStatement = $pdo->prepare(
            "SELECT department_name
             FROM departments
             WHERE department_id = :department_id
               AND status = 'ACTIVE'
             LIMIT 1"
        );
        $scopeStatement->execute([
            ':department_id' => $user['active_department_id'],
        ]);
        $scopeDepartment = $scopeStatement->fetchColumn();
        if (!is_string($scopeDepartment) || $scopeDepartment === '') {
            respondWithJson(['status' => 'error', 'message' => 'No department assignment is configured for this HOD account.'], 403);
        }
        $scopeDepartmentId = (int) $user['active_department_id'];
        $scopeDepartmentNames = [$scopeDepartment];
    }

    $scopeConditions = [];
    $scopeParameters = [];
    if ($scopeDepartmentNames !== []) {
        $placeholders = [];
        foreach ($scopeDepartmentNames as $index => $departmentName) {
            $placeholder = ':scope_department_' . $index;
            $placeholders[] = $placeholder;
            $scopeParameters[$placeholder] = $departmentName;
        }
        $scopeConditions[] = 'sis.department_name IN (' . implode(', ', $placeholders) . ')';
        if ($scopeDepartmentId !== null) {
            $scopeConditions[] = 'NOT EXISTS (
                SELECT 1
                FROM departments duplicate_department
                WHERE duplicate_department.department_name = sis.department_name
                  AND duplicate_department.status = \'ACTIVE\'
                  AND duplicate_department.department_id <> :scope_department_id
            )';
            $scopeParameters[':scope_department_id'] = $scopeDepartmentId;
        }
    }

    $scopeWhere = $scopeConditions === [] ? '' : ' WHERE ' . implode(' AND ', $scopeConditions);
    $totalStatement = $pdo->prepare(
        'SELECT COUNT(*) FROM student_import_staging sis' . $scopeWhere
    );
    $totalStatement->execute($scopeParameters);
    $totalRecords = (int) $totalStatement->fetchColumn();
    $departmentStatement = $pdo->prepare(
        'SELECT DISTINCT sis.department_name FROM student_import_staging sis' . $scopeWhere . ' ORDER BY sis.department_name'
    );
    $departmentStatement->execute($scopeParameters);
    $departments = $departmentStatement->fetchAll(PDO::FETCH_COLUMN);
    $sessionStatement = $pdo->prepare(
        'SELECT DISTINCT sis.academic_session FROM student_import_staging sis' . $scopeWhere . ' ORDER BY sis.academic_session'
    );
    $sessionStatement->execute($scopeParameters);
    $academicSessions = $sessionStatement->fetchAll(PDO::FETCH_COLUMN);
    $programmeStatement = $pdo->prepare(
        'SELECT DISTINCT sis.programme_name FROM student_import_staging sis' . $scopeWhere . ' ORDER BY sis.programme_name'
    );
    $programmeStatement->execute($scopeParameters);
    $programmes = $programmeStatement->fetchAll(PDO::FETCH_COLUMN);

    $conditions = $scopeConditions;
    $parameters = $scopeParameters;
    if ($scopeDepartmentNames !== []) {
        if ($scopeDepartmentId !== null) {
            $conditions[] = '(s.student_id IS NULL OR live_department.department_id = :live_scope_department_id)';
            $parameters[':live_scope_department_id'] = $scopeDepartmentId;
        } else {
            $liveDepartmentPlaceholders = [];
            foreach ($scopeDepartmentNames as $index => $departmentName) {
                $placeholder = ':live_scope_department_' . $index;
                $liveDepartmentPlaceholders[] = $placeholder;
                $parameters[$placeholder] = $departmentName;
            }
            $conditions[] = '(s.student_id IS NULL OR live_department.department_name IN ('
                . implode(', ', $liveDepartmentPlaceholders) . '))';
        }
    }
    if ($search !== '') {
        $conditions[] = '(sis.student_name LIKE :search_name OR sis.email LIKE :search_email OR sis.phone LIKE :search_phone OR sis.course_code LIKE :search_code OR sis.programme_name LIKE :search_prog OR s.registration_no LIKE :search_registration OR s.roll_no LIKE :search_roll)';
        $searchTerm = '%' . $search . '%';
        $parameters[':search_name'] = $searchTerm;
        $parameters[':search_email'] = $searchTerm;
        $parameters[':search_phone'] = $searchTerm;
        $parameters[':search_code'] = $searchTerm;
        $parameters[':search_prog'] = $searchTerm;
        $parameters[':search_registration'] = $searchTerm;
        $parameters[':search_roll'] = $searchTerm;
    }
    if ($department !== '') {
        $conditions[] = 'sis.department_name = :department';
        $parameters[':department'] = $department;
    }
    if ($programme !== '') {
        $conditions[] = 'sis.programme_name = :programme';
        $parameters[':programme'] = $programme;
    }
    if ($academicSession !== '') {
        $conditions[] = 'sis.academic_session = :academic_session';
        $parameters[':academic_session'] = $academicSession;
    }
    $joinClause = ' FROM student_import_staging sis
        LEFT JOIN students s
          ON s.email = sis.email
         AND (SELECT COUNT(*) FROM students s2 WHERE s2.email = sis.email) = 1
        LEFT JOIN programs p ON p.program_code = sis.course_code
        LEFT JOIN programs student_program ON student_program.program_id = s.program_id
        LEFT JOIN departments live_department ON live_department.department_id = student_program.department_id';
    $where = $conditions === [] ? '' : ' WHERE ' . implode(' AND ', $conditions);

    $countStatement = $pdo->prepare(
        'SELECT COUNT(*)' . $joinClause . $where
    );
    $countStatement->execute($parameters);
    $filteredRecords = (int) $countStatement->fetchColumn();
    $totalPages = max(1, (int) ceil($filteredRecords / $pageSize));
    $page = min($page, $totalPages);
    $offset = ($page - 1) * $pageSize;

    $statusStatement = $pdo->prepare(
        'SELECT
            SUM(CASE WHEN s.student_id IS NOT NULL THEN 1 ELSE 0 END) AS imported_count,
            SUM(CASE WHEN s.student_id IS NULL THEN 1 ELSE 0 END) AS pending_count,
            SUM(CASE WHEN p.program_id IS NOT NULL THEN 1 ELSE 0 END) AS valid_count,
            SUM(CASE WHEN p.program_id IS NULL THEN 1 ELSE 0 END) AS invalid_count
         ' . $joinClause . $where
    );
    $statusStatement->execute($parameters);
    $statusCounts = $statusStatement->fetch(PDO::FETCH_ASSOC) ?: [];

    $recordsStatement = $pdo->prepare(
        'SELECT sis.excel_serial_no, sis.student_name, sis.email, sis.phone, sis.gender,
                sis.programme_name, sis.course_code, sis.department_name, sis.academic_session,
                sis.hostel_name, sis.source_file, sis.staged_at,
                s.student_id, s.registration_no, s.roll_no,
                CASE WHEN s.student_id IS NOT NULL THEN \'IMPORTED\' ELSE \'PENDING\' END AS import_status,
                CASE WHEN p.program_id IS NOT NULL THEN \'VALID\' ELSE \'INVALID\' END AS validation_status'
        . $joinClause . $where . '
         ORDER BY sis.excel_serial_no
         LIMIT :page_size OFFSET :offset'
    );
    foreach ($parameters as $name => $value) {
        $recordsStatement->bindValue($name, $value, PDO::PARAM_STR);
    }
    $recordsStatement->bindValue(':page_size', $pageSize, PDO::PARAM_INT);
    $recordsStatement->bindValue(':offset', $offset, PDO::PARAM_INT);
    $recordsStatement->execute();

    $records = $recordsStatement->fetchAll();
    foreach ($records as &$record) {
        $record['excel_serial_no'] = (int) $record['excel_serial_no'];
    }
    unset($record);

    respondWithJson([
        'status' => 'success',
        'data' => [
            'records' => $records,
            'total_records' => $totalRecords,
            'filtered_records' => $filteredRecords,
            'departments' => $departments,
            'programmes' => $programmes,
            'academic_sessions' => $academicSessions,
            'page' => $page,
            'page_size' => $pageSize,
            'total_pages' => $totalPages,
            'imported_count' => (int) ($statusCounts['imported_count'] ?? 0),
            'pending_count' => (int) ($statusCounts['pending_count'] ?? 0),
            'valid_count' => (int) ($statusCounts['valid_count'] ?? 0),
            'invalid_count' => (int) ($statusCounts['invalid_count'] ?? 0),
        ],
    ]);
} catch (Throwable $exception) {
    error_log('SRMS staged student import query failed: ' . $exception->getMessage());
    respondWithJson([
        'status' => 'error',
        'message' => 'Unable to load staged student records from the database.',
    ], 503);
}
