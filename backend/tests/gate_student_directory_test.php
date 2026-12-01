<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require __DIR__ . '/../middleware/gate_student_directory.php';

$checks = [
    'An unmatched entry is an open entry and means inside' =>
        srmsGateHistoryMovementStatus([
            'status' => 'INSIDE',
            'entry_time' => '2026-03-01 09:00:00',
            'exit_time' => null,
        ]) === 'ENTRY_OPEN'
        && srmsGateCurrentStatus([
            'status' => 'INSIDE',
            'entry_time' => '2026-03-01 09:00:00',
            'exit_time' => null,
        ]) === 'INSIDE',
    'An INSIDE row with both timestamps is inconsistent, not completed' =>
        srmsGateHistoryMovementStatus([
            'status' => 'INSIDE',
            'entry_time' => '2026-03-01 09:00:00',
            'exit_time' => '2026-03-01 10:00:00',
        ]) === 'INCONSISTENT',
    'An OUTSIDE row without an exit timestamp is incomplete and unknown' =>
        srmsGateHistoryMovementStatus([
            'status' => 'OUTSIDE',
            'entry_time' => '2026-03-01 09:00:00',
            'exit_time' => null,
        ]) === 'INCOMPLETE'
        && srmsGateCurrentStatus([
            'status' => 'OUTSIDE',
            'entry_time' => '2026-03-01 09:00:00',
            'exit_time' => null,
        ]) === 'UNKNOWN',
    'A valid unmatched exit means outside' =>
        srmsGateHistoryMovementStatus([
            'status' => 'OUTSIDE',
            'entry_time' => null,
            'exit_time' => '2026-03-01 10:00:00',
        ]) === 'AWAITING_RETURN'
        && srmsGateCurrentStatus([
            'status' => 'OUTSIDE',
            'entry_time' => null,
            'exit_time' => '2026-03-01 10:00:00',
        ]) === 'OUTSIDE',
    'A completed historical movement does not invent a current state' =>
        srmsGateHistoryMovementStatus([
            'status' => 'COMPLETED',
            'entry_time' => '2026-03-01 09:00:00',
            'exit_time' => '2026-03-01 10:00:00',
        ]) === 'COMPLETED'
        && srmsGateCurrentStatus([
            'status' => 'COMPLETED',
            'entry_time' => '2026-03-01 09:00:00',
            'exit_time' => '2026-03-01 10:00:00',
        ]) === 'UNKNOWN',
    'Duration is present only for a valid ordered timestamp pair' =>
        srmsGateMovementDurationSeconds([
            'entry_time' => '2026-03-01 09:00:00',
            'exit_time' => '2026-03-01 10:30:00',
        ]) === 5400
        && srmsGateMovementDurationSeconds([
            'entry_time' => '2026-03-01 10:00:00',
            'exit_time' => '2026-03-01 09:00:00',
        ]) === null,
];

$failures = 0;
foreach ($checks as $description => $passed) {
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $description);
    $failures += $passed ? 0 : 1;
}

printf("\n%d checks, %d failed\n", count($checks), $failures);
exit($failures === 0 ? 0 : 1);
