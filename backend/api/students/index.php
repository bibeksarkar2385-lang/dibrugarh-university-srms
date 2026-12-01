<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
srmsSendCorsHeaders();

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

$eligibleRequested = ($_GET['eligible_for_allocation'] ?? '') === '1';
if ($eligibleRequested) {
    requireAnySrmsRole(['HOSTEL_WARDEN']);
} else {
    requireAnySrmsRole(['SYSTEM_ADMIN', 'REGISTRAR', 'CHIEF_WARDEN', 'HOSTEL_WARDEN', 'HOD']);
}
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../middleware/allocation_scope.php';
require_once __DIR__ . '/../../middleware/academic_dashboard_scope.php';
require_once __DIR__ . '/../../config/demo_scope.php';
$currentUser = getCurrentSrmsUser();
if ($eligibleRequested && !srmsCanMutateRoomAllocations($currentUser ?? [])) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'message' => 'Only an assigned Hostel Warden can search allocation candidates.']);
    exit();
}
$roles = match ($currentUser['active_portal']) {
    'HOD' => ['HOD'],
    'HOSTEL_WARDEN' => ['HOSTEL_WARDEN'],
    default => $currentUser['roles'],
};

try {
    $pdo = getDatabaseConnection();
    srmsDemoAssertHostelConfiguration($pdo);
    $demoVisibleHostelIds = SRMS_DEMO_SCOPE_ENABLED
        ? srmsDemoHostelIds()
        : [];
    if ($eligibleRequested) {
        $hostelIdInput = $_GET['hostel_id'] ?? '';
        if (
            !is_string($hostelIdInput)
            || !preg_match('/\A[1-9][0-9]*\z/', $hostelIdInput)
        ) {
            http_response_code(400);
            echo json_encode(['status' => 'error', 'message' => 'A valid hostel_id is required.']);
            exit();
        }
        $hostelId = (int) $hostelIdInput;
        $currentUser = getCurrentSrmsUser();

        if (
            SRMS_DEMO_SCOPE_ENABLED
            && !srmsDemoHostelSelectionIdIsValid($hostelId)
        ) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'The selected hostel is outside the approved demo scope.']);
            exit();
        }

        if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $currentUser['roles']) !== []) {
            $scope = srmsLoadAllocationScope($pdo, $currentUser);
            if (
                $scope['access'] === 'denied'
                || (
                    $scope['access'] === 'scoped'
                    && !SRMS_DEMO_SCOPE_ENABLED
                    && !in_array($hostelId, $scope['hostel_ids'], true)
                )
            ) {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => 'You are not assigned to this hostel.']);
                exit();
            }
            if (SRMS_DEMO_SCOPE_ENABLED && $scope['access'] === 'scoped') {
                $demoVisibleHostelIds = srmsDemoVisibleHostelIds($scope['hostel_ids']);
            }
        }

        $selectedHostelIds = SRMS_DEMO_SCOPE_ENABLED
            ? srmsDemoResolveHostelSelection(
                $hostelId,
                $demoVisibleHostelIds,
                ($currentUser['active_portal'] ?? null) !== 'HOSTEL_WARDEN',
            )
            : [$hostelId];
        if ($selectedHostelIds === null || $selectedHostelIds === []) {
            http_response_code(403);
            echo json_encode(['status' => 'error', 'message' => 'You are not assigned to the selected hostel.']);
            exit();
        }
        $hostelPlaceholders = implode(',', array_fill(0, count($selectedHostelIds), '?'));
        $hostelStatement = $pdo->prepare(
            "SELECT DISTINCT hostel_type
             FROM hostels
             WHERE hostel_id IN ({$hostelPlaceholders})
               AND status = 'ACTIVE'"
        );
        $hostelStatement->execute($selectedHostelIds);
        $hostelTypes = $hostelStatement->fetchAll(PDO::FETCH_COLUMN);
        if (
            $hostelTypes === []
            || count(array_unique($hostelTypes)) !== 1
            || !is_string($hostelTypes[0])
        ) {
            http_response_code(404);
            echo json_encode(['status' => 'error', 'message' => 'The selected hostel is unavailable.']);
            exit();
        }
        $hostelType = $hostelTypes[0];

        $genderCondition = match ($hostelType) {
            'BOYS' => "AND s.gender = 'MALE'",
            'GIRLS' => "AND s.gender = 'FEMALE'",
            'MIXED' => "AND s.gender IN ('MALE', 'FEMALE', 'OTHER')",
            default => "AND 1 = 0",
        };
        $eligibleStatement = $pdo->prepare(
            "SELECT s.student_id, s.registration_no, s.roll_no,
                    s.first_name, s.middle_name, s.last_name, s.gender,
                    p.program_name, d.department_name,
                    (
                        SELECT approved_application.preferred_hostel_id
                        FROM hostel_applications approved_application
                        WHERE approved_application.student_id = s.student_id
                          AND approved_application.status = 'APPROVED'
                        ORDER BY approved_application.application_id DESC
                        LIMIT 1
                    ) AS preferred_hostel_id
             FROM students s
             INNER JOIN programs p ON p.program_id = s.program_id
             INNER JOIN departments d ON d.department_id = p.department_id
             WHERE s.student_status = 'ACTIVE'
               {$genderCondition}
               AND (
                   SELECT COUNT(*)
                   FROM student_session_enrolments se
                   WHERE se.student_id = s.student_id
                     AND se.status = 'ACTIVE'
                     AND (se.start_date IS NULL OR se.start_date <= CURRENT_DATE)
                     AND (se.end_date IS NULL OR se.end_date >= CURRENT_DATE)
                     AND NULLIF(TRIM(se.academic_session), '') IS NOT NULL
               ) = 1
               AND NOT EXISTS (
                   SELECT 1
                   FROM room_allocations ra
                   WHERE ra.student_id = s.student_id
                     AND ra.allocation_status = 'ACTIVE'
                     AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
               )
               AND (
                   NOT EXISTS (
                       SELECT 1
                       FROM student_admissions workflow_admission
                       WHERE workflow_admission.student_id = s.student_id
                   )
                   OR EXISTS (
                       SELECT 1
                       FROM student_admissions workflow_admission
                       INNER JOIN hostel_applications workflow_application
                           ON workflow_application.student_id = workflow_admission.student_id
                       WHERE workflow_admission.student_id = s.student_id
                         AND workflow_admission.admission_status = 'CONFIRMED'
                         AND workflow_admission.verification_status = 'VERIFIED'
                         AND workflow_admission.allocation_status = 'PENDING'
                         AND workflow_application.status = 'APPROVED'
                         AND workflow_application.preferred_hostel_id = :eligible_hostel_id
                   )
               )
             ORDER BY s.registration_no"
        );
        $eligibleStatement->execute([':eligible_hostel_id' => $hostelId]);
        $eligibleStudents = $eligibleStatement->fetchAll(PDO::FETCH_ASSOC);
        foreach ($eligibleStudents as &$eligibleStudent) {
            $eligibleStudent['student_id'] = (int) $eligibleStudent['student_id'];
            if ($eligibleStudent['preferred_hostel_id'] !== null) {
                $eligibleStudent['preferred_hostel_id'] = (int) $eligibleStudent['preferred_hostel_id'];
            }
        }
        unset($eligibleStudent);

        echo json_encode([
            'status' => 'success',
            'data' => $eligibleStudents,
            'total' => count($eligibleStudents),
        ], JSON_UNESCAPED_SLASHES);
        exit();
    }

    $hostelIds = null;
    $departmentIds = null;
    if (!in_array('SYSTEM_ADMIN', $roles, true)
        && !in_array('REGISTRAR', $roles, true)
        && !in_array('CHIEF_WARDEN', $roles, true)) {
        $userId = (int) ($_SESSION['user_id'] ?? 0);
        if (in_array('HOD', $roles, true)) {
            $departmentIds = srmsAcademicDashboardDepartmentIds($pdo, $userId);
            $scope = srmsResolveAcademicDashboardScope(
                $currentUser['roles'],
                $departmentIds,
                $currentUser['active_department_id'],
                $currentUser['active_portal'],
            );
            if ($scope['access'] === 'denied') {
                http_response_code(403);
                echo json_encode(['status' => 'error', 'message' => $scope['message']]);
                exit();
            }
            $departmentIds = $scope['department_ids'];
        }

        if (in_array('HOSTEL_WARDEN', $roles, true)) {
            if ($currentUser['active_portal'] === 'HOSTEL_WARDEN') {
                $hostelIds = [$currentUser['active_hostel_id']];
            } else {
                $hostelIds = [];
                $statement = $pdo->prepare(
                    "SELECT DISTINCT wa.hostel_id
                     FROM warden_assignments wa
                     INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
                     INNER JOIN hostels h ON h.hostel_id = wa.hostel_id
                     WHERE sp.user_id = :user_id
                       AND sp.status = 'ACTIVE'
                       AND wa.assignment_type = 'WARDEN'
                       AND wa.status = 'ACTIVE'
                       AND wa.start_date <= CURRENT_DATE
                       AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)
                       AND h.status = 'ACTIVE'"
                );
                $statement->execute([':user_id' => $userId]);
                $hostelIds = array_merge($hostelIds, array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN)));
            }

            $hostelIds = array_values(array_unique($hostelIds));
            if ($hostelIds === []) {
                http_response_code(403);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No active hostel assignment is configured for this account.',
                ]);
                exit();
            }
        }
        if (SRMS_DEMO_SCOPE_ENABLED) {
            $hostelIds = srmsDemoVisibleHostelIds($hostelIds);
            if ($hostelIds === []) {
                http_response_code(403);
                echo json_encode([
                    'status' => 'error',
                    'message' => 'No approved demo hostel is assigned to this account.',
                ]);
                exit();
            }
            $demoVisibleHostelIds = $hostelIds;
        }
    } elseif (SRMS_DEMO_SCOPE_ENABLED) {
        $demoVisibleHostelIds = srmsDemoHostelIds();
    }

    $whereConditions = [];
    $params = [];
    if ($hostelIds !== null) {
        $placeholders = [];
        foreach ($hostelIds as $index => $hostelId) {
            $placeholder = ':hostel_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $hostelId;
        }
        $whereConditions[] = 'residence.hostel_id IN (' . implode(', ', $placeholders) . ')';
    }
    if ($departmentIds !== null) {
        $placeholders = [];
        foreach ($departmentIds as $index => $departmentId) {
            $placeholder = ':department_' . $index;
            $placeholders[] = $placeholder;
            $params[$placeholder] = $departmentId;
        }
        $whereConditions[] = 'p.department_id IN (' . implode(', ', $placeholders) . ')';
    }
    $where = $whereConditions === [] ? '' : ' WHERE ' . implode(' AND ', $whereConditions);

    $residentialDemoJoin = '';
    if (SRMS_DEMO_SCOPE_ENABLED) {
        $demoHostelPlaceholders = [];
        foreach ($demoVisibleHostelIds as $index => $demoHostelId) {
            $placeholder = ':demo_hostel_' . $index;
            $demoHostelPlaceholders[] = $placeholder;
            $params[$placeholder] = $demoHostelId;
        }
        $residentialDemoJoin = ' AND residence.hostel_id IN ('
            . implode(',', $demoHostelPlaceholders)
            . ')';
    }

    $query = "SELECT s.student_id, s.user_id, s.registration_no, s.roll_no,
                     s.program_id, p.program_name, d.department_name,
                     s.first_name, s.middle_name, s.last_name, s.date_of_birth,
                     s.gender, s.phone, s.email, s.admission_date, s.student_status,
                     CASE WHEN residence.hostel_id IS NULL THEN 'NON_HOSTELLER' ELSE 'HOSTELLER' END AS residential_status,
                     residence.hostel_id, residence.hostel_name, residence.room_number,
                     academic.highest_recorded_cgpa AS cgpa,
                     academic.highest_recorded_sgpa AS sgpa,
                     enrolment.academic_session,
                     COALESCE(profile.profile_verified, 0) AS profile_verified,
                     account.is_active AS account_is_active
              FROM students s
              INNER JOIN programs p ON p.program_id = s.program_id
              INNER JOIN departments d ON d.department_id = p.department_id
              LEFT JOIN v_student_residential_status residence ON residence.student_id = s.student_id"
              . $residentialDemoJoin . "
              LEFT JOIN v_student_academic_overview academic ON academic.student_id = s.student_id
              LEFT JOIN student_profile_details profile ON profile.student_id = s.student_id
              LEFT JOIN users account ON account.user_id = s.user_id
              LEFT JOIN (
                  SELECT student_id, MAX(academic_session) AS academic_session
                  FROM student_session_enrolments
                  WHERE status = 'ACTIVE'
                  GROUP BY student_id
              ) enrolment ON enrolment.student_id = s.student_id" . $where . '
              ORDER BY s.registration_no';

    $statement = $pdo->prepare($query);
    $statement->execute($params);
    $students = $statement->fetchAll();

    $summary = [
        'total_students' => count($students),
        'active_hostel_boarders' => 0,
        'pending_verification' => 0,
        'active_accounts' => 0,
        'inactive_accounts' => 0,
        'students_without_allocation' => 0,
    ];

    foreach ($students as &$student) {
        $student['student_id'] = (int) $student['student_id'];
        $student['user_id'] = $student['user_id'] === null ? null : (int) $student['user_id'];
        $student['program_id'] = (int) $student['program_id'];
        $student['hostel_id'] = $student['hostel_id'] === null ? null : (int) $student['hostel_id'];
        $student['cgpa'] = $student['cgpa'] === null ? null : (float) $student['cgpa'];
        $student['sgpa'] = $student['sgpa'] === null ? null : (float) $student['sgpa'];
        $student['profile_verified'] = (bool) $student['profile_verified'];
        $student['account_is_active'] = $student['account_is_active'] === null
            ? null
            : (bool) $student['account_is_active'];

        if ($student['residential_status'] === 'HOSTELLER') {
            $summary['active_hostel_boarders']++;
        } else {
            $summary['students_without_allocation']++;
        }
        if (!$student['profile_verified']) {
            $summary['pending_verification']++;
        }
        if ($student['account_is_active'] === true) {
            $summary['active_accounts']++;
        } elseif ($student['account_is_active'] === false) {
            $summary['inactive_accounts']++;
        }
    }
    unset($student);

    echo json_encode([
        'status' => 'success',
        'data' => $students,
        'summary' => $summary,
        'total' => count($students),
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS student directory failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load student records from the database.',
    ]);
}
