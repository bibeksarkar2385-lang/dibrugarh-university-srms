<?php

declare(strict_types=1);

const SRMS_DEMO_SCOPE_ENABLED = true;

const SRMS_DEMO_HOSTEL_GROUPS = [
    'MAHCN' => [
        'hostel_id' => 4,
        'hostel_ids' => [4],
        'hostel_name' => 'Mafijuddin Ahmed Hazarika Chatra Nivas',
        'hostel_type' => 'BOYS',
    ],
    'PNGBCN' => [
        'hostel_id' => 1,
        'hostel_ids' => [1, 7, 8],
        'hostel_name' => 'Padmanath Gohain Baruah Chatra Nivas',
        'hostel_type' => 'BOYS',
    ],
    'JCN' => [
        'hostel_id' => 2,
        'hostel_ids' => [2],
        'hostel_name' => 'Joymati Chatri Nivas',
        'hostel_type' => 'GIRLS',
    ],
];

/**
 * @return int[]
 */
function srmsDemoHostelIds(): array
{
    if (!SRMS_DEMO_SCOPE_ENABLED) {
        return [];
    }

    $hostelIds = [];
    foreach (SRMS_DEMO_HOSTEL_GROUPS as $group) {
        array_push($hostelIds, ...$group['hostel_ids']);
    }

    return array_values(array_unique($hostelIds));
}

function srmsDemoAssertHostelConfiguration(PDO $pdo): void
{
    if (!SRMS_DEMO_SCOPE_ENABLED) {
        return;
    }

    $hostelIds = srmsDemoHostelIds();
    $placeholders = implode(',', array_fill(0, count($hostelIds), '?'));
    $statement = $pdo->prepare(
        "SELECT hostel_id, hostel_type, status
         FROM hostels
         WHERE hostel_id IN ({$placeholders})"
    );
    $statement->execute($hostelIds);

    $records = [];
    foreach ($statement->fetchAll(PDO::FETCH_ASSOC) as $record) {
        $records[(int) $record['hostel_id']] = $record;
    }

    foreach (SRMS_DEMO_HOSTEL_GROUPS as $group) {
        foreach ($group['hostel_ids'] as $hostelId) {
            $record = $records[$hostelId] ?? null;
            if (
                $record === null
                || $record['status'] !== 'ACTIVE'
                || $record['hostel_type'] !== $group['hostel_type']
            ) {
                throw new RuntimeException(
                    "Configured demo hostel ID {$hostelId} is missing, inactive, or has an unexpected category."
                );
            }
        }
    }
}

/**
 * @return array{hostel_code:string,hostel_id:int,hostel_ids:int[],hostel_name:string,hostel_type:string}|null
 */
function srmsDemoHostelGroupForId(int $hostelId): ?array
{
    if (!SRMS_DEMO_SCOPE_ENABLED) {
        return null;
    }

    foreach (SRMS_DEMO_HOSTEL_GROUPS as $hostelCode => $group) {
        if (in_array($hostelId, $group['hostel_ids'], true)) {
            return ['hostel_code' => $hostelCode] + $group;
        }
    }

    return null;
}

function srmsDemoHostelSelectionIdIsValid(int $hostelId): bool
{
    if (!SRMS_DEMO_SCOPE_ENABLED) {
        return true;
    }

    return srmsDemoHostelGroupForId($hostelId) !== null;
}

/**
 * @param int[]|null $assignedHostelIds
 * @return int[]
 */
function srmsDemoVisibleHostelIds(?array $assignedHostelIds = null): array
{
    if (!SRMS_DEMO_SCOPE_ENABLED) {
        return $assignedHostelIds ?? [];
    }

    $demoHostelIds = srmsDemoHostelIds();
    if ($assignedHostelIds === null) {
        return $demoHostelIds;
    }

    return array_values(array_intersect(
        $demoHostelIds,
        array_values(array_unique(array_map('intval', $assignedHostelIds))),
    ));
}

/**
 * @param int[] $visibleHostelIds
 * @return array<int, array{hostel_code:string,hostel_id:int,hostel_ids:int[],hostel_name:string,hostel_type:string}>
 */
function srmsDemoHostelChoices(array $visibleHostelIds): array
{
    if (!SRMS_DEMO_SCOPE_ENABLED) {
        return [];
    }

    $choices = [];
    foreach (SRMS_DEMO_HOSTEL_GROUPS as $hostelCode => $group) {
        $members = array_values(array_intersect($group['hostel_ids'], $visibleHostelIds));
        if ($members === []) {
            continue;
        }

        $choices[] = [
            'hostel_code' => $hostelCode,
            'hostel_id' => in_array($group['hostel_id'], $members, true)
                ? $group['hostel_id']
                : $members[0],
            'hostel_ids' => $members,
            'hostel_name' => $group['hostel_name'],
            'hostel_type' => $group['hostel_type'],
        ];
    }

    return $choices;
}

/**
 * Resolve a selected logical hostel to its backing master IDs without
 * widening an authenticated Warden's assigned-hostel scope.
 *
 * @param int[] $visibleHostelIds
 * @return int[]|null
 */
function srmsDemoResolveHostelSelection(
    int $selectedHostelId,
    array $visibleHostelIds,
    bool $expandGroup = true,
): ?array {
    if (!SRMS_DEMO_SCOPE_ENABLED) {
        return in_array($selectedHostelId, $visibleHostelIds, true)
            ? [$selectedHostelId]
            : null;
    }

    $group = srmsDemoHostelGroupForId($selectedHostelId);
    if ($group === null) {
        return null;
    }

    $ids = $expandGroup ? $group['hostel_ids'] : [$selectedHostelId];
    $resolved = array_values(array_intersect($ids, $visibleHostelIds));

    return $resolved === [] ? null : $resolved;
}
