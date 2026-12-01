<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../api/admissions/common.php';

$failures = 0;
$checks = 0;

function admissionCheck(string $name, bool $condition): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
    }
    printf("%-4s %s\n", $condition ? 'PASS' : 'FAIL', $name);
}

admissionCheck(
    'formats year, programme code and padded serial',
    buildAdmissionCode(2025, 'MCA', 2) === '25MCA00002'
);
admissionCheck(
    'formats a full five-digit serial',
    buildAdmissionCode(2026, 'MCA', 12345) === '26MCA12345'
);
admissionCheck(
    'accepts the provisional-code shape',
    admissionCodeIsValid('25MCA00002')
);
admissionCheck(
    'rejects a short serial',
    !admissionCodeIsValid('25MCA0002')
);
admissionCheck(
    'rejects a code with unsupported characters',
    !admissionCodeIsValid('25MCA/00002')
);

try {
    $pdo = getDatabaseConnection();
    $options = admissionHostelOptions($pdo, [
        'user_id' => 0,
        'roles' => ['SYSTEM_ADMIN'],
    ]);
    $codes = array_column($options, 'code');
    sort($codes);
    admissionCheck(
        'offers only the configured MAHCN, PNGBCN and JCN hostel choices',
        $codes === ['JCN', 'MAHCN', 'PNGBCN']
    );
    $pngbcn = array_values(array_filter($options, static fn (array $option): bool => $option['code'] === 'PNGBCN'));
    admissionCheck(
        'maps PNGBCN to the existing A/B/C hostel rows',
        count($pngbcn) === 1 && count($pngbcn[0]['hostel_ids']) === 3
    );
    $jcn = array_values(array_filter($options, static fn (array $option): bool => $option['code'] === 'JCN'));
    admissionCheck(
        'maps JCN to its existing girls hostel row',
        count($jcn) === 1 && $jcn[0]['hostel_ids'] === [2]
    );
} catch (Throwable $exception) {
    admissionCheck('loads options from the configured SRMS database', false);
    fwrite(STDERR, $exception->getMessage() . PHP_EOL);
}

printf("\n%d checks, %d failed\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
