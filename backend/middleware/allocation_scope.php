<?php

declare(strict_types=1);

/**
 * Access policy for student room-allocation details
 * (used by GET /api/hostels/rooms.php?view=allocations).
 *
 * Default-deny. Student names, registration numbers and room details are only
 * returned for rows the caller is entitled to see:
 *
 *   SYSTEM_ADMIN, CHIEF_WARDEN,
 *   VICE_CHANCELLOR ................... all hostels
 *   HOSTEL_WARDEN,
 *   ASSOCIATE_CHIEF_WARDEN ............ only hostels with an ACTIVE, in-date
 *                                       warden_assignments row for that user
 *   STUDENT ........................... only their own allocation
 *   PARENT ............................ only linked wards' allocations
 *   every other role .................. denied (403)
 *
 * This file performs no database work at include time and has no side effects.
 */

const SRMS_ALLOCATION_FULL_ACCESS_ROLES = ['SYSTEM_ADMIN', 'CHIEF_WARDEN', 'VICE_CHANCELLOR'];
const SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES = ['HOSTEL_WARDEN', 'ASSOCIATE_CHIEF_WARDEN'];

/**
 * Room-allocation mutations are reserved for an authenticated Warden portal
 * session; monitoring roles do not inherit mutation authority.
 *
 * @param array{active_portal?:string|null,roles?:string[]} $user
 */
function srmsCanMutateRoomAllocations(array $user): bool
{
    return ($user['active_portal'] ?? null) === 'HOSTEL_WARDEN'
        && in_array('HOSTEL_WARDEN', $user['roles'] ?? [], true);
}

/**
 * @param int[]|mixed[] $ids
 * @return int[] positive, unique integers only
 */
function srmsCleanIds(array $ids): array
{
    $clean = [];
    foreach ($ids as $id) {
        if (is_int($id) || (is_string($id) && ctype_digit($id))) {
            $value = (int) $id;
            if ($value > 0) {
                $clean[$value] = $value;
            }
        }
    }

    return array_values($clean);
}

/**
 * Build a bound IN predicate for server-derived identifier scopes.
 *
 * @param int[] $ids
 * @param array<string, int> $params
 */
function srmsIdScopePredicate(
    string $column,
    array $ids,
    string $prefix,
    array &$params
): string {
    if ($ids === []) {
        return '1 = 0';
    }

    $placeholders = [];
    foreach (array_values($ids) as $index => $id) {
        $placeholder = ':' . $prefix . $index;
        $placeholders[] = $placeholder;
        $params[$placeholder] = (int) $id;
    }

    return $column . ' IN (' . implode(', ', $placeholders) . ')';
}

/**
 * Pure policy decision (no database access), so it can be unit-tested.
 *
 * @param string[] $roles            roles assigned to the user (from the database)
 * @param int[]    $wardenHostelIds  hostels with an active assignment for the user
 * @param int[]    $ownStudentIds    student row(s) linked to the user account
 * @param int[]    $wardStudentIds   students linked to the user as parent/guardian
 * @param string|null $activePortal authenticated portal selected in the session
 * @param int|null $activeHostelId  verified Warden portal hostel context
 *
 * @return array{access:string, hostel_ids:int[], student_ids:int[], code:string, message:string}
 */
function srmsResolveAllocationScope(
    array $roles,
    array $wardenHostelIds,
    array $ownStudentIds,
    array $wardStudentIds,
    ?string $activePortal = null,
    ?int $activeHostelId = null,
): array {
    $effectiveRoles = match ($activePortal) {
        'HOD' => ['HOD'],
        'HOSTEL_WARDEN' => ['HOSTEL_WARDEN'],
        default => $roles,
    };
    $denied = static fn (string $code, string $message): array => [
        'access' => 'denied',
        'hostel_ids' => [],
        'student_ids' => [],
        'code' => $code,
        'message' => $message,
    ];

    if (array_intersect(SRMS_ALLOCATION_FULL_ACCESS_ROLES, $effectiveRoles) !== []) {
        return [
            'access' => 'all',
            'hostel_ids' => [],
            'student_ids' => [],
            'code' => '',
            'message' => '',
        ];
    }

    $hasHostelRole = array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $effectiveRoles) !== [];
    $isStudent = in_array('STUDENT', $effectiveRoles, true);
    $isParent = in_array('PARENT', $effectiveRoles, true);

    if (!$hasHostelRole && !$isStudent && !$isParent) {
        return $denied(
            'ROLE_ACCESS_DENIED',
            'You are not authorized to view room allocation details.'
        );
    }

    // Only ids that belong to a role the user actually holds are ever used.
    $hostelIds = $hasHostelRole ? srmsCleanIds($wardenHostelIds) : [];
    if ($activePortal === 'HOSTEL_WARDEN') {
        $hostelIds = $activeHostelId !== null
            && in_array($activeHostelId, $hostelIds, true)
            ? [$activeHostelId]
            : [];
    }
    $studentIds = array_merge(
        $isStudent ? srmsCleanIds($ownStudentIds) : [],
        $isParent ? srmsCleanIds($wardStudentIds) : []
    );
    $studentIds = array_values(array_unique($studentIds));

    if ($hostelIds === [] && $studentIds === []) {
        return $denied(
            'NO_ALLOCATION_SCOPE',
            'No active hostel assignment or linked student record is configured for this account.'
        );
    }

    return [
        'access' => 'scoped',
        'hostel_ids' => $hostelIds,
        'student_ids' => $studentIds,
        'code' => '',
        'message' => '',
    ];
}

/**
 * Loads the user's scope from MySQL (read-only SELECTs) and applies the policy.
 *
 * @param array{user_id:int, roles:string[]} $user  as returned by getCurrentSrmsUser()
 */
function srmsLoadAllocationScope(PDO $pdo, array $user): array
{
    $userId = (int) $user['user_id'];
    $activePortal = $user['active_portal'] ?? null;
    $roles = match ($activePortal) {
        'HOD' => ['HOD'],
        'HOSTEL_WARDEN' => ['HOSTEL_WARDEN'],
        default => $user['roles'],
    };

    $wardenHostelIds = [];
    if (array_intersect(SRMS_ALLOCATION_HOSTEL_SCOPED_ROLES, $roles) !== []) {
        $assignmentParams = [':user_id' => $userId];
        $assignmentTypeCondition = $activePortal === 'HOSTEL_WARDEN'
            ? " AND wa.assignment_type = 'WARDEN'"
            : '';

        $statement = $pdo->prepare(
            "SELECT DISTINCT wa.hostel_id
             FROM warden_assignments wa
             INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id
             INNER JOIN hostels h ON h.hostel_id = wa.hostel_id
             WHERE sp.user_id = :user_id
               AND sp.status = 'ACTIVE'
               AND wa.status = 'ACTIVE'
               AND wa.start_date <= CURRENT_DATE
               AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)
               AND h.status = 'ACTIVE'
               " . $assignmentTypeCondition
        );
        $statement->execute($assignmentParams);
        $wardenHostelIds = $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    $ownStudentIds = [];
    if (in_array('STUDENT', $roles, true)) {
        $statement = $pdo->prepare(
            'SELECT student_id FROM students WHERE user_id = :user_id'
        );
        $statement->execute([':user_id' => $userId]);
        $ownStudentIds = $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    $wardStudentIds = [];
    if (in_array('PARENT', $roles, true)) {
        $statement = $pdo->prepare(
            "SELECT psr.student_id
             FROM parents p
             INNER JOIN parent_student_relationships psr ON psr.parent_id = p.parent_id
             WHERE p.user_id = :user_id
               AND p.status = 'ACTIVE'"
        );
        $statement->execute([':user_id' => $userId]);
        $wardStudentIds = $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    return srmsResolveAllocationScope(
        $roles,
        $wardenHostelIds,
        $ownStudentIds,
        $wardStudentIds,
        $activePortal,
        isset($user['active_hostel_id']) && is_int($user['active_hostel_id'])
            ? $user['active_hostel_id']
            : null,
    );
}


/**
 * Fetches allocation rows for an already-resolved scope. Fails closed:
 * it never builds an unfiltered query unless the scope is explicitly 'all',
 * and it never trusts request parameters (scope comes only from the session user).
 *
 * @param array{access:string, hostel_ids:int[], student_ids:int[]} $scope
 * @return array<int, array<string, mixed>>
 */
function srmsFetchAllocations(PDO $pdo, array $scope): array
{
    $sql = "SELECT allocation.allocation_id, allocation.student_id,
                   allocation.registration_no, allocation.student_name,
                   allocation.hostel_id, hostel.hostel_code, allocation.hostel_name,
                   allocation.block_id, allocation.block_name, allocation.floor_id,
                   allocation.floor_name, allocation.room_id, allocation.room_number,
                   room_allocation.bed_number, allocation.allocation_start_date
            FROM v_current_student_allocations allocation
            INNER JOIN hostels hostel ON hostel.hostel_id = allocation.hostel_id
            LEFT JOIN room_allocations room_allocation
              ON room_allocation.allocation_id = allocation.allocation_id";
    $params = [];

    if ($scope['access'] === 'scoped') {
        $clauses = [];

        if ($scope['hostel_ids'] !== []) {
            $placeholders = [];
            foreach (array_values($scope['hostel_ids']) as $index => $hostelId) {
                $placeholder = ':scope_hostel_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = (int) $hostelId;
            }
            $clauses[] = 'allocation.hostel_id IN (' . implode(', ', $placeholders) . ')';
        }

        if ($scope['student_ids'] !== []) {
            $placeholders = [];
            foreach (array_values($scope['student_ids']) as $index => $studentId) {
                $placeholder = ':scope_student_' . $index;
                $placeholders[] = $placeholder;
                $params[$placeholder] = (int) $studentId;
            }
            $clauses[] = 'allocation.student_id IN (' . implode(', ', $placeholders) . ')';
        }

        if ($clauses === []) {
            return []; // scoped but empty: never fall through to an unfiltered query
        }

        $sql .= ' WHERE ' . implode(' OR ', $clauses);
    } elseif ($scope['access'] !== 'all') {
        throw new LogicException('Allocation scope was not authorised.');
    }

    $sql .= ' ORDER BY allocation.hostel_id, allocation.room_number, allocation.registration_no';

    $statement = $pdo->prepare($sql);
    $statement->execute($params);
    $rows = $statement->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$row) {
        foreach (['allocation_id', 'student_id', 'hostel_id', 'block_id', 'floor_id', 'room_id'] as $key) {
            $row[$key] = (int) $row[$key];
        }
        $row['bed_number'] = $row['bed_number'] === null ? null : (int) $row['bed_number'];
    }
    unset($row);

    return $rows;
}
