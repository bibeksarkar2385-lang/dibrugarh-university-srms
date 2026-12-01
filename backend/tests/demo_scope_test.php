<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../config/demo_scope.php';

$failures = 0;
$checks = 0;

function checkDemoScope(string $name, bool $condition): void
{
    global $failures, $checks;
    $checks++;
    if (!$condition) {
        $failures++;
    }
    printf("%-4s %s\n", $condition ? 'PASS' : 'FAIL', $name);
}

$allHostelIds = srmsDemoHostelIds();
$choices = srmsDemoHostelChoices($allHostelIds);
$choiceCodes = array_column($choices, 'hostel_code');

checkDemoScope('Demo scope exposes three logical hostel choices', count($choices) === 3);
checkDemoScope(
    'Choices are MAHCN, PNGBCN and JCN',
    $choiceCodes === ['MAHCN', 'PNGBCN', 'JCN'],
);
checkDemoScope(
    'PNGBCN retains all three physical hostel IDs',
    $choices[1]['hostel_ids'] === [1, 7, 8],
);
checkDemoScope(
    'Boys and girls categories match the approved logical hostels',
    array_column($choices, 'hostel_type') === ['BOYS', 'BOYS', 'GIRLS'],
);
checkDemoScope(
    'Out-of-scope hostel IDs are rejected',
    !srmsDemoHostelSelectionIdIsValid(18),
);
checkDemoScope(
    'Configured PNGBCN constituent IDs remain in scope',
    srmsDemoHostelSelectionIdIsValid(7) && srmsDemoHostelSelectionIdIsValid(8),
);
checkDemoScope(
    'PNGBCN selection expands only to the caller-visible members',
    srmsDemoResolveHostelSelection(1, [1, 7]) === [1, 7],
);
checkDemoScope(
    'A Warden login selects only the requested assigned physical hostel',
    srmsDemoResolveHostelSelection(7, [1, 7], false) === [7],
);
checkDemoScope(
    'A Warden login cannot replace an unassigned physical hostel with another group member',
    srmsDemoResolveHostelSelection(8, [1, 7], false) === null,
);
checkDemoScope(
    'University group overview can retain its configured PNGBCN grouping',
    srmsDemoResolveHostelSelection(1, [1, 7]) === [1, 7],
);
checkDemoScope(
    'A Warden cannot select a different logical hostel',
    srmsDemoResolveHostelSelection(4, [7], false) === null,
);
checkDemoScope(
    'A Warden selector uses their assigned physical ID when group primary is not assigned',
    srmsDemoHostelChoices([7])[0]['hostel_id'] === 7,
);

$pdo = new PDO('sqlite::memory:');
$pdo->exec(
    'CREATE TABLE hostels (
        hostel_id INTEGER PRIMARY KEY,
        hostel_type TEXT NOT NULL,
        status TEXT NOT NULL
    )'
);
$insert = $pdo->prepare(
    'INSERT INTO hostels (hostel_id, hostel_type, status) VALUES (?, ?, ?)'
);
foreach (SRMS_DEMO_HOSTEL_GROUPS as $group) {
    foreach ($group['hostel_ids'] as $hostelId) {
        $insert->execute([$hostelId, $group['hostel_type'], 'ACTIVE']);
    }
}

srmsDemoAssertHostelConfiguration($pdo);
checkDemoScope('Configured database records pass the live-scope assertion', true);

$pdo->exec("UPDATE hostels SET hostel_type = 'GIRLS' WHERE hostel_id = 7");
try {
    srmsDemoAssertHostelConfiguration($pdo);
    checkDemoScope('A category-mismatched constituent hostel is rejected', false);
} catch (RuntimeException) {
    checkDemoScope('A category-mismatched constituent hostel is rejected', true);
}

printf("\n%d checks, %d failed\n", $checks, $failures);
exit($failures === 0 ? 0 : 1);
