<?php

declare(strict_types=1);

require_once __DIR__ . '/allocation_scope.php';
require_once __DIR__ . '/academic_dashboard_scope.php';

function srmsAssertStudentProfileAccess(PDO $pdo, int $studentId, array $user): void
{
    $activePortal = $user['active_portal'] ?? null;
    if (
        in_array($activePortal, ['SYSTEM_ADMIN', 'VICE_CHANCELLOR', 'REGISTRAR'], true)
        || (
            $activePortal === null
            && array_intersect(['SYSTEM_ADMIN', 'VICE_CHANCELLOR', 'REGISTRAR'], $user['roles']) !== []
        )
    ) {
        return;
    }

    if ($activePortal !== 'HOD' && !in_array('HOD', $user['roles'], true)) {
        srmsSessionJson(['success' => false, 'message' => 'You are not authorized to view student profiles.'], 403);
    }

    $departmentIds = srmsAcademicDashboardDepartmentIds(
        $pdo,
        (int) $user['user_id'],
    );
    $scope = srmsResolveAcademicDashboardScope(
        $user['roles'],
        $departmentIds,
        $user['active_department_id'],
        $activePortal,
    );
    if ($scope['access'] === 'denied') {
        srmsSessionJson([
            'success' => false,
            'message' => $scope['message'],
        ], 403);
    }

    $params = [':student_id' => $studentId];
    $departmentScope = srmsIdScopePredicate(
        'p.department_id',
        $scope['department_ids'],
        'profile_department_',
        $params
    );
    $access = $pdo->prepare(
        "SELECT 1
         FROM students s
         INNER JOIN programs p ON p.program_id = s.program_id
         WHERE s.student_id = :student_id
           AND {$departmentScope}
         LIMIT 1"
    );
    $access->execute($params);
    if (!$access->fetchColumn()) {
        srmsSessionJson(['success' => false, 'message' => 'Student profile not found.'], 404);
    }
}
