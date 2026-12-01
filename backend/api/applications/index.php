<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

require_once __DIR__ . '/../../middleware/session.php';
require_once __DIR__ . '/../../middleware/academic_dashboard_scope.php';
srmsSendCorsHeaders();

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET, OPTIONS');
    srmsSessionJson(['status' => 'error', 'message' => 'Method not allowed.'], 405);
}

requireSrmsRole('HOD');
$user = getCurrentSrmsUser();
if ($user === null || ($user['active_portal'] ?? null) !== 'HOD') {
    srmsSessionJson(['status' => 'error', 'message' => 'An active HOD session is required.'], 403);
}

try {
    $pdo = getDatabaseConnection();
    $departmentIds = srmsAcademicDashboardDepartmentIds($pdo, (int) $user['user_id']);
    $activeDepartmentId = filter_var(
        $user['active_department_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]],
    );
    $scope = srmsResolveAcademicDashboardScope(
        $user['roles'],
        $departmentIds,
        is_int($activeDepartmentId) ? $activeDepartmentId : null,
        'HOD',
    );
    if ($scope['access'] === 'denied' || !is_int($scope['department_id'])) {
        srmsSessionJson([
            'status' => 'error',
            'message' => $scope['message'] ?: 'No authorized department scope is available.',
        ], 403);
    }

    $statement = $pdo->prepare(
        "SELECT application.application_id,
                application.student_id,
                application.application_date,
                application.status,
                application.updated_at,
                application.preferred_hostel_id AS hostel_unit_id,
                CONCAT_WS(' ', student.first_name, student.middle_name, student.last_name) AS student_name,
                student.registration_no,
                department.department_name,
                hostel.hostel_name AS preferred_hostel_name,
                admission.admission_status,
                admission.verification_status,
                admission.allocation_status,
                admission.verification_reason,
                GREATEST(
                    COALESCE(application.updated_at, application.created_at),
                    COALESCE(latest_decision.decision_date, application.created_at)
                ) AS last_updated,
                (
                    SELECT GROUP_CONCAT(
                        DISTINCT NULLIF(TRIM(CONCAT_WS(' ', warden.first_name, warden.middle_name, warden.last_name)), '')
                        ORDER BY warden.last_name, warden.first_name
                        SEPARATOR ', '
                    )
                    FROM warden_assignments assignment
                    INNER JOIN staff_profiles warden ON warden.staff_id = assignment.staff_id
                    WHERE assignment.hostel_id = application.preferred_hostel_id
                      AND assignment.assignment_type = 'WARDEN'
                      AND assignment.status = 'ACTIVE'
                      AND assignment.start_date <= CURRENT_DATE
                      AND (assignment.end_date IS NULL OR assignment.end_date >= CURRENT_DATE)
                      AND warden.status = 'ACTIVE'
                ) AS assigned_warden
         FROM hostel_applications application
         INNER JOIN students student ON student.student_id = application.student_id
         INNER JOIN programs program ON program.program_id = student.program_id
         INNER JOIN departments department ON department.department_id = program.department_id
         LEFT JOIN hostels hostel ON hostel.hostel_id = application.preferred_hostel_id
         LEFT JOIN student_admissions admission ON admission.student_id = student.student_id
         LEFT JOIN (
             SELECT decision.application_id, decision.decision_date
             FROM admission_decisions decision
             INNER JOIN (
                 SELECT application_id, MAX(decision_id) AS decision_id
                 FROM admission_decisions
                 GROUP BY application_id
             ) latest ON latest.decision_id = decision.decision_id
         ) latest_decision ON latest_decision.application_id = application.application_id
         WHERE department.department_id = :department_id
         ORDER BY COALESCE(application.updated_at, application.created_at) DESC,
                  application.application_id DESC"
    );
    $statement->execute([':department_id' => $scope['department_id']]);
    $applications = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $applicationId = (int) $row['application_id'];
        $applications[] = [
            'application_id' => $applicationId,
            'application_reference' => 'HOSTEL-' . str_pad((string) $applicationId, 8, '0', STR_PAD_LEFT),
            'student_id' => (int) $row['student_id'],
            'student_name' => (string) $row['student_name'],
            'registration_no' => $row['registration_no'],
            'department_name' => (string) $row['department_name'],
            'preferred_hostel_name' => $row['preferred_hostel_name'],
            'hostel_unit_id' => (int) $row['hostel_unit_id'],
            'application_date' => $row['application_date'],
            'status' => $row['status'],
            'admission_status' => $row['admission_status'],
            'verification_status' => $row['verification_status'],
            'allocation_status' => $row['allocation_status'],
            'verification_reason' => $row['verification_reason'],
            'assigned_warden' => $row['assigned_warden'],
            'last_updated' => $row['last_updated'],
        ];
    }

    srmsSessionJson([
        'status' => 'success',
        'data' => $applications,
        'total' => count($applications),
    ]);
} catch (Throwable $exception) {
    error_log('SRMS HOD application list failed: ' . $exception->getMessage());
    srmsSessionJson([
        'status' => 'error',
        'message' => 'Unable to load applications for the authorized department.',
    ], 503);
}
