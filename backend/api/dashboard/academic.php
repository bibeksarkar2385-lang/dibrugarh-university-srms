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
requireAnySrmsRole(['VICE_CHANCELLOR', 'REGISTRAR', 'HOD', 'FACULTY']);
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/academic_dashboard_scope.php';

$department = null;

try {
    $pdo = getDatabaseConnection();
    $user = getCurrentSrmsUser();
    $departmentIds = srmsAcademicDashboardDepartmentIds($pdo, (int) $user['user_id']);
    $scope = srmsResolveAcademicDashboardScope(
        $user['roles'],
        $departmentIds,
        $user['active_department_id'],
        $user['active_portal'],
    );

    if ($scope['access'] === 'denied') {
        srmsSessionJson([
            'status' => 'error',
            'message' => $scope['message'],
        ], 403);
    }

    $isUniversityWide = $scope['access'] === 'university';
    $departmentIds = $scope['department_ids'];
    $departmentPlaceholders = implode(', ', array_fill(0, count($departmentIds), '?'));
    $departmentParams = $departmentIds;
    if (!$isUniversityWide) {
        $departmentStatement = $pdo->prepare(
            "SELECT department_id, department_name
             FROM departments
             WHERE department_id = :department_id
               AND status = 'ACTIVE'
             LIMIT 1"
        );
        $departmentStatement->execute([
            ':department_id' => $scope['department_id'],
        ]);
        $department = $departmentStatement->fetch(PDO::FETCH_ASSOC);
        if (!$department) {
            srmsSessionJson([
                'status' => 'error',
                'message' => 'The active department is unavailable.',
            ], 403);
        }

        $department = srmsDepartmentDirectoryEntry($department);
        if ($department === null) {
            srmsSessionJson([
                'status' => 'error',
                'message' => 'The active department is unavailable.',
            ], 403);
        }
    }

    $studentSummary = $pdo->prepare(
        "SELECT COUNT(*) AS total_students,
                COALESCE(SUM(student.student_status = 'ACTIVE'), 0) AS active_students
         FROM students student
         INNER JOIN programs program ON program.program_id = student.program_id"
        . ($isUniversityWide ? '' : " WHERE program.department_id IN ({$departmentPlaceholders})")
    );
    $studentSummary->execute($departmentParams);
    $studentSummary = $studentSummary->fetch();

    $boarderSummary = $pdo->prepare(
        "SELECT COUNT(DISTINCT student.student_id) AS hostel_boarders
         FROM students student
         INNER JOIN programs program ON program.program_id = student.program_id
         INNER JOIN v_student_residential_status residence
            ON residence.student_id = student.student_id
         WHERE residence.hostel_id IS NOT NULL"
        . ($isUniversityWide ? '' : " AND program.department_id IN ({$departmentPlaceholders})")
    );
    $boarderSummary->execute($departmentParams);
    $boarderSummary = $boarderSummary->fetch();

    $resultSummary = $pdo->prepare(
        "SELECT COUNT(*) AS total_results,
                ROUND(AVG(result.sgpa), 2) AS average_sgpa,
                ROUND(
                    100 * SUM(CASE WHEN result.result_status IN ('PASS', 'PROMOTED') THEN 1 ELSE 0 END)
                    / NULLIF(SUM(CASE WHEN result.result_status IS NOT NULL THEN 1 ELSE 0 END), 0),
                    1
                ) AS pass_rate
         FROM student_academic_results result
         INNER JOIN students student ON student.student_id = result.student_id
         INNER JOIN programs program ON program.program_id = student.program_id"
        . ($isUniversityWide ? '' : " WHERE program.department_id IN ({$departmentPlaceholders})")
    );
    $resultSummary->execute($departmentParams);
    $resultSummary = $resultSummary->fetch();

    $attendanceSummary = null;
    if ($user['active_portal'] !== 'HOD') {
        $attendanceSummary = $pdo->prepare(
            "SELECT COUNT(*) AS recorded_attendance,
                    ROUND(
                        100 * SUM(CASE WHEN attendance.attendance_status IN ('PRESENT', 'LATE') THEN 1 ELSE 0 END)
                        / NULLIF(COUNT(*), 0),
                        1
                    ) AS attendance_rate
             FROM student_academic_attendance attendance
             INNER JOIN students student ON student.student_id = attendance.student_id
             INNER JOIN programs program ON program.program_id = student.program_id
             WHERE attendance.attendance_date >= DATE_SUB(CURRENT_DATE, INTERVAL 30 DAY)"
            . ($isUniversityWide ? '' : " AND program.department_id IN ({$departmentPlaceholders})")
        );
        $attendanceSummary->execute($departmentParams);
        $attendanceSummary = $attendanceSummary->fetch();
    }

    $disciplinarySummary = $pdo->prepare(
        "SELECT COUNT(*) AS active_records
         FROM student_nc_dc_records record
         INNER JOIN students student ON student.student_id = record.student_id
         INNER JOIN programs program ON program.program_id = student.program_id
         WHERE record.status = 'ACTIVE'"
        . ($isUniversityWide ? '' : " AND program.department_id IN ({$departmentPlaceholders})")
    );
    $disciplinarySummary->execute($departmentParams);
    $disciplinarySummary = $disciplinarySummary->fetch();

    $departments = $pdo->prepare(
        "SELECT department.department_id,
                department.department_name,
                COUNT(DISTINCT CASE WHEN student.student_status = 'ACTIVE' THEN student.student_id END) AS active_students,
                ROUND(AVG(result.sgpa), 2) AS average_sgpa
         FROM departments department
         LEFT JOIN programs program ON program.department_id = department.department_id
         LEFT JOIN students student ON student.program_id = program.program_id
         LEFT JOIN student_academic_results result ON result.student_id = student.student_id
         WHERE department.status = 'ACTIVE'"
        . ($isUniversityWide ? '' : " AND department.department_id IN ({$departmentPlaceholders})")
        . " GROUP BY department.department_id, department.department_name
            ORDER BY active_students DESC, department.department_name"
        . ($isUniversityWide ? ' LIMIT 8' : '')
    );
    $departments->execute($departmentParams);
    $departments = $departments->fetchAll();
    foreach ($departments as &$departmentRow) {
        $departmentRow['department_name'] =
            srmsCanonicalDepartmentName((string) $departmentRow['department_name'])
            ?? $departmentRow['department_name'];
    }
    unset($departmentRow);

    $semesters = $pdo->prepare(
        "SELECT semester.semester_id,
                semester.academic_year,
                semester.semester_number,
                COUNT(result.result_id) AS result_count,
                ROUND(AVG(result.sgpa), 2) AS average_sgpa,
                ROUND(
                    100 * SUM(CASE WHEN result.result_status IN ('PASS', 'PROMOTED') THEN 1 ELSE 0 END)
                    / NULLIF(SUM(CASE WHEN result.result_status IS NOT NULL THEN 1 ELSE 0 END), 0),
                    1
                ) AS pass_rate
         FROM academic_semesters semester
         LEFT JOIN student_academic_results result ON result.semester_id = semester.semester_id
         LEFT JOIN students student ON student.student_id = result.student_id
         LEFT JOIN programs program ON program.program_id = student.program_id"
        . ($isUniversityWide ? '' : " WHERE program.department_id IN ({$departmentPlaceholders})")
        . " GROUP BY semester.semester_id, semester.academic_year, semester.semester_number
            ORDER BY semester.academic_year DESC, semester.semester_number DESC
            LIMIT 8"
    );
    $semesters->execute($departmentParams);
    $semesters = $semesters->fetchAll();

    $recentResults = [];
    $recentNcDcRecords = [];
    if (!$isUniversityWide) {
        $recentResultStatement = $pdo->prepare(
            "SELECT student.registration_no,
                    CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name,
                    program.program_name,
                    semester.academic_year,
                    semester.semester_number,
                    result.sgpa,
                    result.cgpa,
                    result.result_status
             FROM student_academic_results result
             INNER JOIN students student ON student.student_id = result.student_id
             INNER JOIN programs program ON program.program_id = student.program_id
             INNER JOIN academic_semesters semester ON semester.semester_id = result.semester_id
             WHERE program.department_id = :department_id
               AND semester.semester_id = (
                   SELECT latest_semester.semester_id
                   FROM academic_semesters latest_semester
                   INNER JOIN student_academic_results latest_result
                       ON latest_result.semester_id = latest_semester.semester_id
                   INNER JOIN students latest_student
                       ON latest_student.student_id = latest_result.student_id
                   INNER JOIN programs latest_program
                       ON latest_program.program_id = latest_student.program_id
                   WHERE latest_program.department_id = :latest_department_id
                   ORDER BY latest_semester.academic_year DESC,
                            latest_semester.semester_number DESC,
                            latest_result.result_id DESC
                   LIMIT 1
               )
             ORDER BY student.registration_no
             LIMIT 10"
        );
        $recentResultStatement->execute([
            ':department_id' => $scope['department_id'],
            ':latest_department_id' => $scope['department_id'],
        ]);
        $recentResults = $recentResultStatement->fetchAll(PDO::FETCH_ASSOC);

        $ncDcStatement = $pdo->prepare(
            "SELECT record.record_type,
                    record.effective_date,
                    record.academic_session,
                    record.reason,
                    record.status,
                    student.registration_no,
                    CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name
             FROM student_nc_dc_records record
             INNER JOIN students student ON student.student_id = record.student_id
             INNER JOIN programs program ON program.program_id = student.program_id
             WHERE program.department_id = :department_id
               AND record.status = 'ACTIVE'
             ORDER BY record.effective_date DESC, record.record_id DESC
             LIMIT 10"
        );
        $ncDcStatement->execute([
            ':department_id' => $scope['department_id'],
        ]);
        $recentNcDcRecords = $ncDcStatement->fetchAll(PDO::FETCH_ASSOC);
    }

    foreach ($departments as &$departmentRow) {
        $departmentRow['department_id'] = (int) $departmentRow['department_id'];
        $departmentRow['active_students'] = (int) $departmentRow['active_students'];
        $departmentRow['average_sgpa'] = $departmentRow['average_sgpa'] === null
            ? null
            : (float) $departmentRow['average_sgpa'];
    }
    unset($departmentRow);

    foreach ($semesters as &$semester) {
        $semester['semester_id'] = (int) $semester['semester_id'];
        $semester['semester_number'] = (int) $semester['semester_number'];
        $semester['result_count'] = (int) $semester['result_count'];
        $semester['average_sgpa'] = $semester['average_sgpa'] === null
            ? null
            : (float) $semester['average_sgpa'];
        $semester['pass_rate'] = $semester['pass_rate'] === null
            ? null
            : (float) $semester['pass_rate'];
    }
    unset($semester);

    $summary = [
        'total_students' => (int) $studentSummary['total_students'],
        'active_students' => (int) $studentSummary['active_students'],
        'hostel_boarders' => (int) $boarderSummary['hostel_boarders'],
        'total_results' => (int) $resultSummary['total_results'],
        'average_sgpa' => $resultSummary['average_sgpa'] === null
            ? null
            : (float) $resultSummary['average_sgpa'],
        'pass_rate' => $resultSummary['pass_rate'] === null
            ? null
            : (float) $resultSummary['pass_rate'],
        'active_nc_dc_records' => (int) $disciplinarySummary['active_records'],
    ];
    if ($attendanceSummary !== null) {
        $summary['attendance_rate_30_days'] = $attendanceSummary['attendance_rate'] === null
            ? null
            : (float) $attendanceSummary['attendance_rate'];
        $summary['attendance_records_30_days'] = (int) $attendanceSummary['recorded_attendance'];
    }

    echo json_encode([
        'status' => 'success',
        'data' => [
            'summary' => $summary,
            'departments' => $departments,
            'recent_semesters' => $semesters,
            'department' => $department,
            'recent_results' => $recentResults,
            'recent_nc_dc_records' => $recentNcDcRecords,
            'scope' => $scope['scope'],
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS academic dashboard failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load academic dashboard data from the database.',
    ]);
}
