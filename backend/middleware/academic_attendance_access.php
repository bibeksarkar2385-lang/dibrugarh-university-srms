<?php

declare(strict_types=1);

/**
 * HOD portal workflows use manual semester calculations, not online marking.
 */
function srmsOnlineAttendanceAccessAllowed(array $user): bool
{
    return !(
        ($user['active_portal'] ?? null) === 'HOD'
        && in_array('HOD', $user['roles'] ?? [], true)
    );
}
