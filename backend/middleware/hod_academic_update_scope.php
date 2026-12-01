<?php

declare(strict_types=1);

/**
 * Return the verified department for HOD-only write operations.
 *
 * The session middleware has already revalidated the active assignment. The
 * portal check prevents another role on the same account from widening these
 * write permissions.
 */
function srmsHodAcademicUpdateDepartment(array $user): ?int
{
    $departmentId = $user['active_department_id'] ?? null;

    if (
        ($user['active_portal'] ?? null) !== 'HOD'
        || !in_array('HOD', $user['roles'] ?? [], true)
        || !is_int($departmentId)
        || $departmentId < 1
    ) {
        return null;
    }

    return $departmentId;
}

function srmsIsValidSemesterGrade(mixed $value, bool $nullable = false): bool
{
    if ($nullable && ($value === null || $value === '')) {
        return true;
    }

    if (!is_string($value) && !is_int($value) && !is_float($value)) {
        return false;
    }

    return preg_match(
        '/\A(?:10(?:\.0{1,2})?|[0-9](?:\.[0-9]{1,2})?)\z/',
        (string) $value,
    ) === 1;
}
