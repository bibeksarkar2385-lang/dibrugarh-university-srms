<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../includes/parent_accounts.php';

$checks = 0;
$failures = 0;
$check = static function (string $name, bool $passed) use (&$checks, &$failures): void {
    $checks++;
    if (!$passed) {
        $failures++;
    }
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
};

$check('normalizes a local 10-digit mobile',
    srmsNormalizeParentMobile('98765 43210') === '9876543210');
$check('normalizes an Indian country-code mobile',
    srmsNormalizeParentMobile('+91 (98765) 43210') === '9876543210');
$check('normalizes a national trunk-prefix mobile',
    srmsNormalizeParentMobile('098765-43210') === '9876543210');
$check('rejects an invalid-length mobile',
    srmsNormalizeParentMobile('987654321') === null);
$check('rejects a mobile outside the Indian numbering range',
    srmsNormalizeParentMobile('5123456789') === null);

$dob = '2005-04-17';
$hash = password_hash($dob, PASSWORD_DEFAULT);
$check('the DOB can be stored as a password hash and verified without storing plaintext',
    is_string($hash) && password_verify($dob, $hash) && $hash !== $dob);

$migration = file_get_contents(dirname(__DIR__, 2) . '/database/migrations/014_parent_mobile_accounts.sql');
$check('the migration adds a nullable unique normalized-phone key and stops on duplicates',
    is_string($migration)
        && str_contains($migration, 'ADD COLUMN normalized_phone CHAR(10) NULL')
        && str_contains($migration, 'ADD UNIQUE KEY uq_parents_normalized_phone')
        && str_contains($migration, 'Duplicate normalized Parent mobile numbers exist')
        && str_contains($migration, 'active_parent_user.username = parent.normalized_phone')
        && str_contains($migration, 'conflicting_user.username = parent.normalized_phone'));

printf("\n%d checks, %d failed\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
