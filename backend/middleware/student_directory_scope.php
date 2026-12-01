<?php

declare(strict_types=1);

function srmsNormalizeStudentDirectoryMode(array $query): string
{
    $mode = $query['directory_mode'] ?? 'boarders';
    if (!is_string($mode) || !in_array($mode, ['boarders', 'all'], true)) {
        throw new InvalidArgumentException('Invalid directory mode.');
    }

    return $mode;
}

function srmsResolveStudentDirectoryScope(array $user, array $filters): array
{
    $portal = $user['active_portal'] ?? null;
    $roles = is_array($user['roles'] ?? null) ? $user['roles'] : [];

    if (
        in_array($portal, ['VICE_CHANCELLOR', 'REGISTRAR'], true)
        && in_array($portal, $roles, true)
    ) {
        return [
            'access' => 'all',
            'role' => $portal,
            'department_id' => null,
            'hostel_id' => null,
        ];
    }

    if ($portal === 'HOD' && in_array('HOD', $roles, true)) {
        $departmentId = filter_var(
            $user['active_department_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if (!is_int($departmentId)) {
            return ['access' => 'denied', 'code' => 'NO_DIRECTORY_SCOPE'];
        }
        if (
            $filters['department_id'] !== null
            && $filters['department_id'] !== $departmentId
        ) {
            return ['access' => 'denied', 'code' => 'FILTER_OUTSIDE_SCOPE'];
        }

        return [
            'access' => 'scoped',
            'role' => 'HOD',
            'department_id' => $departmentId,
            'hostel_id' => null,
        ];
    }

    if ($portal === 'HOSTEL_WARDEN' && in_array('HOSTEL_WARDEN', $roles, true)) {
        $hostelId = filter_var(
            $user['active_hostel_id'] ?? null,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1]],
        );
        if (!is_int($hostelId)) {
            return ['access' => 'denied', 'code' => 'NO_DIRECTORY_SCOPE'];
        }
        if ($filters['hostel_id'] !== null && $filters['hostel_id'] !== $hostelId) {
            return ['access' => 'denied', 'code' => 'FILTER_OUTSIDE_SCOPE'];
        }

        return [
            'access' => 'scoped',
            'role' => 'HOSTEL_WARDEN',
            'department_id' => null,
            'hostel_id' => $hostelId,
        ];
    }

    if ($portal === 'PARENT' && in_array('PARENT', $roles, true)) {
        return [
            'access' => 'linked',
            'role' => 'PARENT',
            'department_id' => null,
            'hostel_id' => null,
        ];
    }

    return ['access' => 'denied', 'code' => 'ROLE_ACCESS_DENIED'];
}

function srmsNormalizeStudentDirectoryFilters(array $query): array
{
    $readId = static function (string $key) use ($query): ?int {
        if (!array_key_exists($key, $query) || $query[$key] === '') {
            return null;
        }

        $value = $query[$key];
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/', $value)) {
            throw new InvalidArgumentException("Invalid {$key} filter.");
        }

        $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        if (!is_int($id)) {
            throw new InvalidArgumentException("Invalid {$key} filter.");
        }

        return $id;
    };

    $readBoundedInt = static function (string $key, int $default, int $maximum) use ($query): int {
        if (!array_key_exists($key, $query) || $query[$key] === '') {
            return $default;
        }

        $value = $query[$key];
        if (!is_string($value) || !preg_match('/\A[1-9][0-9]*\z/', $value)) {
            throw new InvalidArgumentException("Invalid {$key} value.");
        }

        $number = filter_var(
            $value,
            FILTER_VALIDATE_INT,
            ['options' => ['min_range' => 1, 'max_range' => $maximum]],
        );
        if (!is_int($number)) {
            throw new InvalidArgumentException("Invalid {$key} value.");
        }

        return $number;
    };

    $category = $query['hostel_type'] ?? 'ALL';
    if (!is_string($category)) {
        throw new InvalidArgumentException('Invalid hostel_type filter.');
    }
    $category = strtoupper(trim($category));
    if (!in_array($category, ['ALL', 'BOYS', 'GIRLS', 'MIXED'], true)) {
        throw new InvalidArgumentException('Invalid hostel_type filter.');
    }

    $search = $query['search'] ?? '';
    if (!is_string($search)) {
        throw new InvalidArgumentException('Invalid search value.');
    }
    $search = trim($search);
    if (strlen($search) > 120) {
        throw new InvalidArgumentException('Search must be 120 characters or fewer.');
    }

    $admissionStatus = $query['admission_status'] ?? '';
    if (!is_string($admissionStatus)) {
        throw new InvalidArgumentException('Invalid admission_status filter.');
    }
    $admissionStatus = strtoupper(trim($admissionStatus));
    if (!in_array($admissionStatus, ['', 'PROVISIONAL', 'CONFIRMED', 'REJECTED', 'NO_ADMISSION'], true)) {
        throw new InvalidArgumentException('Invalid admission_status filter.');
    }

    return [
        'department_id' => $readId('department_id'),
        'program_id' => $readId('program_id'),
        'hostel_id' => $readId('hostel_id'),
        'hostel_type' => $category,
        'admission_status' => $admissionStatus,
        'block_id' => $readId('block_id'),
        'floor_id' => $readId('floor_id'),
        'room_id' => $readId('room_id'),
        'search' => $search,
        'page' => $readBoundedInt('page', 1, 1000000),
        'page_size' => $readBoundedInt('page_size', 25, 100),
    ];
}
