<?php

declare(strict_types=1);

/**
 * Resolve NC/DC report access from the active, authenticated portal.
 *
 * @return array{allowed:bool,scope:string,department_id:?int,message:string}
 */
function srmsResolveNcDcReportScope(array $user, ?int $requestedDepartmentId = null): array
{
    $roles = $user['roles'] ?? [];
    $activePortal = $user['active_portal'] ?? null;

    if ($activePortal === 'HOD' && in_array('HOD', $roles, true)) {
        $departmentId = $user['active_department_id'] ?? null;
        if (!is_int($departmentId) || $departmentId < 1) {
            return [
                'allowed' => false,
                'scope' => '',
                'department_id' => null,
                'message' => 'An active authorized HOD department is required.',
            ];
        }
        if ($requestedDepartmentId !== null && $requestedDepartmentId !== $departmentId) {
            return [
                'allowed' => false,
                'scope' => '',
                'department_id' => null,
                'message' => 'You are not authorized to view another department.',
            ];
        }

        return [
            'allowed' => true,
            'scope' => 'department',
            'department_id' => $departmentId,
            'message' => '',
        ];
    }

    if ($activePortal === 'VICE_CHANCELLOR' && in_array('VICE_CHANCELLOR', $roles, true)) {
        return [
            'allowed' => true,
            'scope' => $requestedDepartmentId === null ? 'university-wide' : 'department',
            'department_id' => $requestedDepartmentId,
            'message' => '',
        ];
    }

    return [
        'allowed' => false,
        'scope' => '',
        'department_id' => null,
        'message' => 'You are not authorized to view NC/DC reports.',
    ];
}
