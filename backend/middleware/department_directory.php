<?php

declare(strict_types=1);

const SRMS_APPROVED_DEPARTMENT_NAMES = [
    'Department of Anthropology',
    'Department of Applied Geology',
    'Department of Applied Psychology',
    'Department of Assamese',
    'Department of Bodo',
    'Department of Chemistry',
    'Department of Commerce',
    'Department of Computer Science and Engineering (DUIET)',
    'Department of Electronics and Communication Engineering (DUIET)',
    'Department of Mechanical Engineering',
    'Department of Petroleum Engineering (DUIET)',
    'Department of Economics',
    'Department of Education',
    'Department of English',
    'Department of Geography',
    'Department of History',
    'Department of Life Sciences',
    'Department of Mathematics',
    'Department of Petroleum Technology',
    'Department of Pharmaceutical Sciences',
    'Department of Physics',
    'Department of Political Science',
    'Department of Sociology',
    'Department of Statistics',
    'Centre for Atmospheric Studies',
    'Centre for Biotechnology and Bioinformatics',
    'Centre for Computer Science and Applications',
    'Centre for Distance and Online Education',
    'Dr. Bhupen Hazarika Centre for Studies in Performing Arts',
    'Centre for Juridical Studies',
    'Centre for Library and Information Science Studies',
    'Centre for Management Studies',
    'Centre for Social Work Studies',
    'Centre for Studies in Journalism and Mass Communication',
    'Centre for Studies in Languages',
    'Centre for Studies in Philosophy',
    'Centre for Studies in Physical Education and Sports',
    'Centre for Tea and Agro Studies',
    "UGC's Centre for Women's Studies",
];

/**
 * Convert known legacy department labels to their approved display names.
 */
function srmsCanonicalDepartmentName(string $departmentName): ?string
{
    $normalizedName = strtolower(trim(
        preg_replace('/\s+/', ' ', $departmentName) ?? $departmentName,
    ));

    $legacyNames = [
        'mathematics' => 'Department of Mathematics',
        'department of computer science & engineering, duiet'
            => 'Department of Computer Science and Engineering (DUIET)',
        'department of electronics & communication engineering, duiet'
            => 'Department of Electronics and Communication Engineering (DUIET)',
        'department of petroleum engineering, duiet'
            => 'Department of Petroleum Engineering (DUIET)',
        'centre for studies in biotechnology and bioinformatics'
            => 'Centre for Biotechnology and Bioinformatics',
    ];

    foreach (SRMS_APPROVED_DEPARTMENT_NAMES as $approvedName) {
        if (strtolower($approvedName) === $normalizedName) {
            return $approvedName;
        }
    }

    return $legacyNames[$normalizedName] ?? null;
}

/**
 * @return array{department_id:int, department_name:string, department_type:string}|null
 */
function srmsDepartmentDirectoryEntry(array $department): ?array
{
    $departmentId = filter_var(
        $department['department_id'] ?? null,
        FILTER_VALIDATE_INT,
        ['options' => ['min_range' => 1]],
    );
    $departmentName = srmsCanonicalDepartmentName(
        (string) ($department['department_name'] ?? ''),
    );

    if (!is_int($departmentId) || $departmentName === null) {
        return null;
    }

    return [
        'department_id' => $departmentId,
        'department_name' => $departmentName,
        'department_type' => str_starts_with($departmentName, 'Centre ')
            || str_starts_with($departmentName, "UGC's Centre ")
                ? 'Centre'
                : 'Department',
    ];
}

function srmsDepartmentDirectoryOrder(string $departmentName): int
{
    $order = array_search(
        $departmentName,
        SRMS_APPROVED_DEPARTMENT_NAMES,
        true,
    );

    return is_int($order) ? $order : PHP_INT_MAX;
}
