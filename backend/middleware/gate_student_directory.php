<?php

declare(strict_types=1);

function srmsGateMovementValiditySql(string $alias): string
{
    if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $alias)) {
        throw new InvalidArgumentException('Invalid gate movement SQL alias.');
    }

    return "(
        ({$alias}.status = 'INSIDE'
            AND {$alias}.entry_time IS NOT NULL
            AND {$alias}.exit_time IS NULL)
        OR ({$alias}.status = 'OUTSIDE'
            AND {$alias}.exit_time IS NOT NULL
            AND ({$alias}.entry_time IS NULL OR {$alias}.entry_time <= {$alias}.exit_time))
        OR ({$alias}.status = 'COMPLETED'
            AND {$alias}.entry_time IS NOT NULL
            AND {$alias}.exit_time IS NOT NULL
            AND {$alias}.entry_time <= {$alias}.exit_time)
    )";
}

function srmsGateMovementStatusSql(string $alias): string
{
    if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $alias)) {
        throw new InvalidArgumentException('Invalid gate movement SQL alias.');
    }

    return "CASE
        WHEN {$alias}.status = 'INSIDE'
            AND {$alias}.entry_time IS NOT NULL
            AND {$alias}.exit_time IS NULL THEN 'ENTRY_OPEN'
        WHEN {$alias}.status = 'INSIDE'
            AND ({$alias}.entry_time IS NULL OR {$alias}.exit_time IS NULL)
            THEN 'INCOMPLETE'
        WHEN {$alias}.status = 'INSIDE' THEN 'INCONSISTENT'
        WHEN {$alias}.status = 'OUTSIDE'
            AND {$alias}.exit_time IS NOT NULL
            AND ({$alias}.entry_time IS NULL OR {$alias}.entry_time <= {$alias}.exit_time)
            THEN 'AWAITING_RETURN'
        WHEN {$alias}.status = 'OUTSIDE'
            AND {$alias}.exit_time IS NULL THEN 'INCOMPLETE'
        WHEN {$alias}.status = 'OUTSIDE' THEN 'INCONSISTENT'
        WHEN {$alias}.status = 'COMPLETED'
            AND {$alias}.entry_time IS NOT NULL
            AND {$alias}.exit_time IS NOT NULL
            AND {$alias}.entry_time <= {$alias}.exit_time THEN 'COMPLETED'
        WHEN {$alias}.status = 'COMPLETED'
            AND ({$alias}.entry_time IS NULL OR {$alias}.exit_time IS NULL)
            THEN 'INCOMPLETE'
        WHEN {$alias}.status = 'COMPLETED' THEN 'INCONSISTENT'
        ELSE 'INCONSISTENT'
    END";
}

function srmsGateTimestampIsValid($value): bool
{
    if (!is_string($value) || !preg_match('/\A\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}\z/', $value)) {
        return false;
    }

    $timestamp = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
    $errors = DateTimeImmutable::getLastErrors();

    return $timestamp !== false
        && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))
        && $timestamp->format('Y-m-d H:i:s') === $value;
}

function srmsGateHistoryMovementStatus(array $movement): string
{
    $status = $movement['status'] ?? null;
    $entry = $movement['entry_time'] ?? null;
    $exit = $movement['exit_time'] ?? null;
    $entryValid = srmsGateTimestampIsValid($entry);
    $exitValid = srmsGateTimestampIsValid($exit);

    if ($status === 'INSIDE') {
        if ($entryValid && $exit === null) {
            return 'ENTRY_OPEN';
        }
        return $entry === null || $exit === null ? 'INCOMPLETE' : 'INCONSISTENT';
    }

    if ($status === 'OUTSIDE') {
        if (!$exitValid) {
            return 'INCOMPLETE';
        }
        if ($entry !== null && !$entryValid) {
            return 'INCOMPLETE';
        }
        return $entryValid && $entry > $exit ? 'INCONSISTENT' : 'AWAITING_RETURN';
    }

    if ($status === 'COMPLETED') {
        if (!$entryValid || !$exitValid) {
            return 'INCOMPLETE';
        }
        return $entry <= $exit ? 'COMPLETED' : 'INCONSISTENT';
    }

    return 'INCONSISTENT';
}

function srmsGateCurrentStatus(?array $movement): string
{
    if ($movement === null) {
        return 'UNKNOWN';
    }

    return match (srmsGateHistoryMovementStatus($movement)) {
        'ENTRY_OPEN' => 'INSIDE',
        'AWAITING_RETURN' => 'OUTSIDE',
        default => 'UNKNOWN',
    };
}

function srmsGateMovementDurationSeconds(array $movement): ?int
{
    $entry = $movement['entry_time'] ?? null;
    $exit = $movement['exit_time'] ?? null;
    if (!srmsGateTimestampIsValid($entry) || !srmsGateTimestampIsValid($exit) || $entry > $exit) {
        return null;
    }

    $entryTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $entry);
    $exitTime = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $exit);
    if ($entryTime === false || $exitTime === false) {
        return null;
    }

    return $exitTime->getTimestamp() - $entryTime->getTimestamp();
}
