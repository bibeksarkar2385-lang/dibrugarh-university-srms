<?php

declare(strict_types=1);

function srmsStudentEligibleForHostel(?string $gender, ?string $hostelType): bool
{
    $gender = strtoupper(trim((string) $gender));
    $hostelType = strtoupper(trim((string) $hostelType));

    if (!in_array($gender, ['MALE', 'FEMALE', 'OTHER'], true)) {
        return false;
    }

    return match ($hostelType) {
        'BOYS' => $gender === 'MALE',
        'GIRLS' => $gender === 'FEMALE',
        'MIXED' => true,
        default => false,
    };
}

function srmsHostelEligibilitySql(string $studentAlias, string $hostelTypeExpression): string
{
    if (!preg_match('/\A[a-z][a-z0-9_]*\z/', $studentAlias)) {
        throw new InvalidArgumentException('Invalid student SQL alias.');
    }
    if (!preg_match('/\A[a-z][a-z0-9_]*\.[a-z][a-z0-9_]*\z/', $hostelTypeExpression)) {
        throw new InvalidArgumentException('Invalid hostel category SQL expression.');
    }

    $genderExpression = "UPPER(TRIM(COALESCE({$studentAlias}.gender, '')))";

    return "(
        ({$genderExpression} = 'MALE' AND {$hostelTypeExpression} = 'BOYS')
        OR ({$genderExpression} = 'FEMALE' AND {$hostelTypeExpression} = 'GIRLS')
        OR (
            {$genderExpression} IN ('MALE', 'FEMALE', 'OTHER')
            AND {$hostelTypeExpression} = 'MIXED'
        )
    )";
}

function srmsAssertStudentEligibleForHostel(?string $gender, ?string $hostelType): void
{
    $normalizedGender = strtoupper(trim((string) $gender));
    $normalizedHostelType = strtoupper(trim((string) $hostelType));

    if (!in_array($normalizedGender, ['MALE', 'FEMALE', 'OTHER'], true)) {
        throw new InvalidArgumentException(
            'The student has no recognized gender classification in the student master record. Verify it before allocating a hostel.'
        );
    }

    if (!in_array($normalizedHostelType, ['BOYS', 'GIRLS', 'MIXED'], true)) {
        throw new InvalidArgumentException('The selected hostel has no recognized eligibility category.');
    }

    if (!srmsStudentEligibleForHostel($normalizedGender, $normalizedHostelType)) {
        throw new InvalidArgumentException(
            'The student does not meet the eligibility requirements for the selected hostel category.'
        );
    }
}
