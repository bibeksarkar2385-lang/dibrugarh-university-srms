<?php

declare(strict_types=1);

require_once __DIR__ . '/department_directory.php';

/**
 * Load active departments from the authenticated user's active teaching assignments.
 *
 * @return array<int, array{department_id:int, department_name:string, department_type:string}>
 */
function srmsAcademicDashboardDepartmentOptions(PDO $pdo, int $userId): array
{
    $statement = $pdo->prepare(
        "SELECT DISTINCT department.department_id,
                department.department_name
         FROM teaching_assignments ta
         INNER JOIN staff_profiles sp ON sp.staff_id = ta.staff_id
         INNER JOIN departments department
            ON department.department_id = ta.teaching_department_id
         WHERE sp.user_id = :user_id
           AND sp.status = 'ACTIVE'
           AND ta.status = 'ACTIVE'
           AND department.status = 'ACTIVE'
         ORDER BY department.department_name"
    );
    $statement->execute([':user_id' => $userId]);

    $departments = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $department) {
        $directoryEntry = srmsDepartmentDirectoryEntry($department);
        if ($directoryEntry !== null) {
            $departments[] = $directoryEntry;
        }
    }

    usort(
        $departments,
        static fn (array $left, array $right): int =>
            srmsDepartmentDirectoryOrder($left['department_name'])
            <=> srmsDepartmentDirectoryOrder($right['department_name']),
    );

    return $departments;
}

/**
 * @return int[]
 */
function srmsAcademicDashboardDepartmentIds(PDO $pdo, int $userId): array
{
    return array_column(
        srmsAcademicDashboardDepartmentOptions($pdo, $userId),
        'department_id',
    );
}

/**
 * Resolve the academic dashboard visibility from authenticated roles and
 * server-derived department assignments. Request parameters are never used.
 *
 * @param string[] $roles
 * @param int[] $departmentIds
 * @param int|null $activeDepartmentId
 * @param string|null $activePortal
 * @return array{access:string, department_ids:int[], scope:string, message:string, department_id:int|null}
 */
function srmsResolveAcademicDashboardScope(
    array $roles,
    array $departmentIds,
    ?int $activeDepartmentId = null,
    ?string $activePortal = null,
): array
{
    $effectiveRoles = in_array($activePortal, ['HOD', 'FACULTY'], true)
        ? [$activePortal]
        : $roles;

    if (
        in_array('VICE_CHANCELLOR', $effectiveRoles, true)
        || in_array('REGISTRAR', $effectiveRoles, true)
    ) {
        return [
            'access' => 'university',
            'department_ids' => [],
            'scope' => 'university-wide',
            'message' => '',
            'department_id' => null,
        ];
    }

    if (
        !in_array('HOD', $effectiveRoles, true)
        && !in_array('FACULTY', $effectiveRoles, true)
    ) {
        return [
            'access' => 'denied',
            'department_ids' => [],
            'scope' => '',
            'message' => 'You are not authorized to view the academic dashboard.',
            'department_id' => null,
        ];
    }

    $assignedDepartments = array_values(array_unique(array_filter(
        array_map('intval', $departmentIds),
        static fn (int $departmentId): bool => $departmentId > 0,
    )));

    if ($assignedDepartments === []) {
        return [
            'access' => 'denied',
            'department_ids' => [],
            'scope' => '',
            'message' => 'No active department assignment is configured for this academic account.',
            'department_id' => null,
        ];
    }

    if ($activeDepartmentId === null) {
        return [
            'access' => 'denied',
            'department_ids' => [],
            'scope' => '',
            'message' => 'Select an authorized department by signing in again.',
            'department_id' => null,
        ];
    }

    if (!in_array($activeDepartmentId, $assignedDepartments, true)) {
        return [
            'access' => 'denied',
            'department_ids' => [],
            'scope' => '',
            'message' => 'The selected department is not authorized for this academic account.',
            'department_id' => null,
        ];
    }

    return [
        'access' => 'department',
        'department_ids' => [$activeDepartmentId],
        'scope' => 'selected-department',
        'message' => '',
        'department_id' => $activeDepartmentId,
    ];
}
