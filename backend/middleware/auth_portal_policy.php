<?php

declare(strict_types=1);

/**
 * Public portal families resolve only to roles explicitly supported by SRMS.
 *
 * @return string[]
 */
function srmsAuthPortalRoleCandidates(string $portal): array
{
    $families = [
        'VC_PORTAL' => ['VICE_CHANCELLOR', 'REGISTRAR'],
        'HOD_PORTAL' => ['HOD', 'FACULTY'],
        'WARDEN_PORTAL' => [
            'HOSTEL_WARDEN',
            'ASSOCIATE_CHIEF_WARDEN',
            'CHIEF_WARDEN',
        ],
        'PARENT_PORTAL' => ['PARENT'],
    ];

    return $families[$portal] ?? [];
}

function srmsAuthPortalFamily(string $portal): ?string
{
    return match ($portal) {
        'VC_PORTAL' => 'VC',
        'HOD_PORTAL' => 'HOD',
        'WARDEN_PORTAL' => 'WARDEN',
        'PARENT_PORTAL' => 'PARENT',
        default => null,
    };
}
