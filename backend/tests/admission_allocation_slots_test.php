<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../api/admissions/workflow_helpers.php';

$checks = 0;
$failures = 0;
$check = static function (string $name, bool $passed) use (&$checks, &$failures): void {
    $checks++;
    if (!$passed) {
        $failures++;
    }
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
};

$check('first bed slot is chosen in an empty room', srmsAdmissionNextBedNumber(3, []) === 1);
$check('occupied first slot is skipped', srmsAdmissionNextBedNumber(3, [1]) === 2);
$check('a vacant lower slot is reused after a transfer', srmsAdmissionNextBedNumber(3, [2, 3]) === 1);
$check('legacy allocation without a bed number reserves a real capacity slot', srmsAdmissionNextBedNumber(3, [2], 1) === 3);
$check('unknown allocation and explicit slots cannot overfill a room', srmsAdmissionNextBedNumber(2, [1], 2) === null);
$check('a full room returns no bed', srmsAdmissionNextBedNumber(2, [1, 2]) === null);
$check('out-of-range legacy bed numbers reserve an unknown capacity slot', srmsAdmissionNextBedNumber(2, [99]) === 2);
$check('the available bed list excludes occupied slots', srmsAdmissionAvailableBedNumbers(4, [2, 4]) === [1, 3]);
$check('the available bed list reserves slots for legacy allocations without a bed number', srmsAdmissionAvailableBedNumbers(3, [2], 1) === [3]);
$check('an invalid occupied slot is conservatively counted against capacity', srmsAdmissionAvailableBedNumbers(2, [0, 1]) === []);
$check('zero-capacity room is not allocatable', srmsAdmissionNextBedNumber(0, []) === null);

printf("\n%d checks, %d failed\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
