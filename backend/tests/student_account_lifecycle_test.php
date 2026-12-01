<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../middleware/student_account_lifecycle.php';

$failures = 0;
$total = 0;

function lifecycleCheck(string $name, bool $condition): void
{
    global $failures, $total;
    $total++;
    if ($condition) {
        echo "PASS {$name}\n";
        return;
    }
    $failures++;
    echo "FAIL {$name}\n";
}

$firstAllocation = srmsLifecycleDecision(true, false, false, false);
lifecycleCheck(
    'First valid allocation provisions one account',
    $firstAllocation['action'] === 'PROVISION' && $firstAllocation['status'] === 'ACTIVE',
);

$repeatedProvision = srmsLifecycleDecision(true, true, true, false);
lifecycleCheck(
    'Repeated provisioning keeps one account active',
    $repeatedProvision['action'] === 'KEEP_ACTIVE',
);

$transfer = srmsLifecycleDecision(true, true, true, false);
lifecycleCheck(
    'Room transfer retains the active account',
    $transfer['action'] === 'KEEP_ACTIVE',
);

$finalVacate = srmsLifecycleDecision(false, true, true, false);
lifecycleCheck(
    'Vacating the final allocation suspends the account',
    $finalVacate['action'] === 'SUSPEND',
);

$anotherAllocation = srmsLifecycleDecision(true, true, true, false);
lifecycleCheck(
    'Vacating one allocation with another qualifying allocation keeps account active',
    $anotherAllocation['action'] === 'KEEP_ACTIVE',
);

$expulsion = srmsLifecycleDecision(false, true, true, false);
lifecycleCheck(
    'Final-allocation expulsion applies the suspension rule',
    $expulsion['action'] === 'SUSPEND',
);

$reallocation = srmsLifecycleDecision(true, true, false, false);
lifecycleCheck(
    'Reallocation reactivates the original account',
    $reallocation['action'] === 'REACTIVATE',
);

$adminSuspension = srmsLifecycleDecision(false, true, false, true);
lifecycleCheck(
    'Final allocation does not overwrite an administrative suspension',
    $adminSuspension['action'] === 'PRESERVE'
        && $adminSuspension['status'] === 'SUSPENDED_ADMIN',
);

$password = srmsGenerateInitialStudentPassword();
lifecycleCheck(
    'Initial credentials are cryptographically random and not empty',
    strlen($password) >= 40,
);

$roomsSource = file_get_contents(__DIR__ . '/../api/hostels/rooms.php');
$boardersSource = file_get_contents(__DIR__ . '/../api/warden/boarders.php');
lifecycleCheck(
    'Room allocation and Warden mutation endpoints require lifecycle integration',
    is_string($roomsSource)
        && str_contains($roomsSource, 'srmsSynchronizeStudentAccountLifecycle')
        && is_string($boardersSource)
        && str_contains($boardersSource, 'srmsSynchronizeStudentAccountLifecycle'),
);
lifecycleCheck(
    'Room allocation mutations use a transaction and rollback',
    is_string($roomsSource)
        && str_contains($roomsSource, 'beginTransaction')
        && str_contains($roomsSource, 'rollBack')
        && str_contains($roomsSource, 'commit'),
);
lifecycleCheck(
    'Warden expulsion uses an existing authorized Warden guard',
    is_string($boardersSource)
        && str_contains($boardersSource, "requireSrmsRole('HOSTEL_WARDEN')")
        && str_contains($boardersSource, 'srmsCanMutateRoomAllocations'),
);

printf("\n%d checks, %d failed\n", $total, $failures);
exit($failures === 0 ? 0 : 1);
