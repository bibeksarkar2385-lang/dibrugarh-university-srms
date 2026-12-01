<?php

declare(strict_types=1);

/**
 * Validate optional manual attendance figures without classifying NC/DC status.
 *
 * @return array{classes_conducted:?int,classes_attended:?int,attendance_percentage:?float}
 */
function srmsNormalizeNcDcAttendanceMetrics(
    mixed $classesConducted,
    mixed $classesAttended,
    mixed $attendancePercentage,
): array {
    $blank = static fn (mixed $value): bool => $value === null || $value === '';
    $conducted = null;
    $attended = null;

    if (!$blank($classesConducted)) {
        $conducted = filter_var($classesConducted, FILTER_VALIDATE_INT);
    }
    if (!$blank($classesAttended)) {
        $attended = filter_var($classesAttended, FILTER_VALIDATE_INT);
    }

    if (($conducted === null) !== ($attended === null)) {
        throw new InvalidArgumentException('Enter both total classes and classes attended.');
    }
    if (
        ($conducted !== null && ($conducted === false || $conducted < 0 || $conducted > 10000))
        || ($attended !== null && ($attended === false || $attended < 0))
    ) {
        throw new InvalidArgumentException('Class counts must be whole numbers within the supported range.');
    }
    if ($conducted !== null && $attended !== null && $attended > $conducted) {
        throw new InvalidArgumentException('Classes attended cannot exceed total classes conducted.');
    }

    $enteredPercentage = null;
    if (!$blank($attendancePercentage)) {
        if (
            !is_string($attendancePercentage)
            && !is_int($attendancePercentage)
            && !is_float($attendancePercentage)
        ) {
            throw new InvalidArgumentException('Enter a valid attendance percentage from 0 to 100.');
        }
        $percentageString = (string) $attendancePercentage;
        if (
            preg_match('/\A(?:100(?:\.0{1,2})?|[0-9]{1,2}(?:\.[0-9]{1,2})?)\z/', $percentageString) !== 1
        ) {
            throw new InvalidArgumentException('Enter a valid attendance percentage from 0 to 100.');
        }
        $enteredPercentage = (float) $percentageString;
    }

    $calculatedPercentage = $conducted !== null && $conducted > 0
        ? round(($attended / $conducted) * 100, 2)
        : null;
    if (
        $calculatedPercentage !== null
        && $enteredPercentage !== null
        && abs($calculatedPercentage - $enteredPercentage) > 0.01
    ) {
        throw new InvalidArgumentException('The entered percentage does not match the class counts.');
    }

    return [
        'classes_conducted' => $conducted === false ? null : $conducted,
        'classes_attended' => $attended === false ? null : $attended,
        'attendance_percentage' => $calculatedPercentage ?? $enteredPercentage,
    ];
}

/**
 * Return the optional structured NC/DC details stored in the audit event.
 *
 * @return array<string, mixed>
 */
function srmsNcDcAuditMetadata(?string $json): array
{
    if ($json === null || $json === '') {
        return [];
    }

    $decoded = json_decode($json, true);
    return is_array($decoded) ? $decoded : [];
}
