<?php

declare(strict_types=1);

require_once __DIR__ . '/../../middleware/session.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
srmsSendCorsHeaders();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

function demoJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function demoBody(): array
{
    $raw = file_get_contents('php://input');
    $data = json_decode($raw === false ? '' : $raw, true);
    return is_array($data) ? $data : [];
}

function demoField(array $body, string $key, int $limit, bool $required = true): ?string
{
    $value = trim((string) ($body[$key] ?? ''));
    if ($value === '' && !$required) {
        return null;
    }
    if ($value === '' || mb_strlen($value) > $limit) {
        throw new InvalidArgumentException("Enter a valid {$key} (maximum {$limit} characters).");
    }
    return $value;
}

function demoRoleName(string $role): string
{
    return match ($role) {
        'VC' => 'vc', 'HOD' => 'hod', 'WARDEN' => 'warden', 'PARENT' => 'parent',
        default => throw new DomainException('Unknown demonstration role.'),
    };
}

function demoLoadIdentity(PDO $pdo, bool $required = true): ?array
{
    startSrmsSession();
    $role = (string) ($_SESSION['srms_demo_role'] ?? '');
    $loginId = (string) ($_SESSION['srms_demo_login_id'] ?? '');
    if ($role === '' || $loginId === '') {
        if ($required) {
            demoJson(['success' => false, 'message' => 'Start a Demonstration Mode session first.'], 401);
        }
        return null;
    }

    if ($role === 'PARENT') {
        $statement = $pdo->prepare(
            'SELECT p.parent_id, p.login_id, p.display_name, p.student_id, s.full_name
             FROM demo_parent_accounts p JOIN demo_students s ON s.student_id = p.student_id
             WHERE p.login_id = :login_id LIMIT 1'
        );
        $statement->execute([':login_id' => $loginId]);
        $record = $statement->fetch();
        if (!$record) {
            $_SESSION = [];
            session_regenerate_id(true);
            if ($required) demoJson(['success' => false, 'message' => 'The linked demonstration parent account no longer exists.'], 401);
            return null;
        }
        return [
            'user_id' => 990000 + (int) $record['parent_id'],
            'login_id' => $record['login_id'],
            'display_name' => $record['display_name'],
            'role_code' => 'PARENT',
            'role' => 'parent',
            'student_id' => (int) $record['student_id'],
            'email' => $record['login_id'],
        ];
    }

    $statement = $pdo->prepare(
        'SELECT user_id, role_code, login_id, display_name, department_name, designation
         FROM demo_users WHERE login_id = :login_id AND role_code = :role LIMIT 1'
    );
    $statement->execute([':login_id' => $loginId, ':role' => $role]);
    $record = $statement->fetch();
    if (!$record) {
        $_SESSION = [];
        session_regenerate_id(true);
        if ($required) demoJson(['success' => false, 'message' => 'The demonstration profile no longer exists.'], 401);
        return null;
    }
    $record['user_id'] = (int) $record['user_id'];
    $record['role'] = demoRoleName($role);
    $record['email'] = $record['login_id'];
    if ($role === 'WARDEN') {
        $assigned = $pdo->prepare('SELECT hostel_code FROM demo_warden_assignments WHERE user_id = :user_id ORDER BY hostel_code');
        $assigned->execute([':user_id' => $record['user_id']]);
        $record['assigned_hostel_codes'] = array_column($assigned->fetchAll(), 'hostel_code');
    }
    return $record;
}

function demoWardenHostel(PDO $pdo, array $identity, string $hostelCode): void
{
    if ($identity['role'] !== 'warden') {
        demoJson(['success' => false, 'message' => 'Only demonstration Wardens may manage room allocation.'], 403);
    }
    $check = $pdo->prepare('SELECT 1 FROM demo_warden_assignments WHERE user_id = :user_id AND hostel_code = :hostel_code');
    $check->execute([':user_id' => (int) $identity['user_id'], ':hostel_code' => $hostelCode]);
    if (!$check->fetchColumn()) {
        demoJson(['success' => false, 'message' => 'This demonstration hostel is outside the selected Warden assignment.'], 403);
    }
}

function demoEligibleStudent(PDO $pdo, int $studentId, string $hostelCode): array
{
    $query = $pdo->prepare(
        "SELECT s.student_id, s.full_name, s.admission_code, s.hostel_code
         FROM demo_students s
         WHERE s.student_id = :student_id AND s.hostel_code = :hostel_code
           AND s.admission_status = 'APPROVED'
           AND NOT EXISTS (SELECT 1 FROM demo_allocations a WHERE a.student_id = s.student_id AND a.allocation_status = 'ACTIVE')
         LIMIT 1"
    );
    $query->execute([':student_id' => $studentId, ':hostel_code' => $hostelCode]);
    $student = $query->fetch();
    if (!$student) {
        demoJson(['success' => false, 'message' => 'Choose an approved, unallocated demonstration student for this hostel.'], 409);
    }
    return $student;
}

function demoStudentRows(PDO $pdo, ?array $hostelCodes = null): array
{
    $where = '';
    $parameters = [];
    if ($hostelCodes !== null) {
        if ($hostelCodes === []) return [];
        $marks = [];
        foreach (array_values($hostelCodes) as $index => $code) {
            $key = ':hostel_' . $index;
            $marks[] = $key;
            $parameters[$key] = $code;
        }
        $where = 'WHERE s.hostel_code IN (' . implode(',', $marks) . ')';
    }
    $sql = "SELECT s.student_id, s.admission_code, s.full_name, s.department_name, s.programme_name,
                   s.contact_phone, s.contact_email, s.parent_name, s.parent_relationship,
                   s.parent_phone, s.parent_email, s.hostel_code, h.hostel_name,
                   s.admission_status, s.warden_status, s.rejection_reason, s.created_at,
                   p.login_id AS parent_login_id,
                   a.allocation_id, a.allocation_status, a.allocated_at,
                   b.bed_number, r.room_number, f.floor_name
            FROM demo_students s
            JOIN demo_hostels h ON h.hostel_code = s.hostel_code
            LEFT JOIN demo_parent_accounts p ON p.student_id = s.student_id
            LEFT JOIN demo_allocations a ON a.student_id = s.student_id AND a.allocation_status = 'ACTIVE'
            LEFT JOIN demo_beds b ON b.bed_id = a.bed_id
            LEFT JOIN demo_rooms r ON r.room_id = b.room_id
            LEFT JOIN demo_floors f ON f.floor_id = r.floor_id
            {$where}
            ORDER BY s.created_at DESC, s.student_id DESC";
    $query = $pdo->prepare($sql);
    $query->execute($parameters);
    return $query->fetchAll();
}

function demoParentStudent(PDO $pdo, int $studentId): ?array
{
    $query = $pdo->prepare(
        "SELECT s.student_id, s.admission_code, s.full_name, s.department_name, s.programme_name,
                s.parent_phone, s.hostel_code, h.hostel_name, s.admission_status, s.warden_status,
                p.login_id AS parent_login_id, a.allocation_id, a.allocation_status,
                a.allocated_at, b.bed_number, r.room_number, f.floor_name
         FROM demo_students s JOIN demo_hostels h ON h.hostel_code=s.hostel_code
         JOIN demo_parent_accounts p ON p.student_id=s.student_id
         LEFT JOIN demo_allocations a ON a.student_id=s.student_id AND a.allocation_status='ACTIVE'
         LEFT JOIN demo_beds b ON b.bed_id=a.bed_id
         LEFT JOIN demo_rooms r ON r.room_id=b.room_id
         LEFT JOIN demo_floors f ON f.floor_id=r.floor_id
         WHERE s.student_id=:student_id AND p.login_id=:login_id LIMIT 1"
    );
    $query->execute([':student_id' => $studentId, ':login_id' => (string) ($_SESSION['srms_demo_login_id'] ?? '')]);
    return $query->fetch() ?: null;
}

function demoActivity(PDO $pdo, ?array $hostelCodes = null, int $limit = 20): array
{
    $limit = max(1, min(50, $limit));
    $where = '';
    $parameters = [];
    if ($hostelCodes !== null) {
        if ($hostelCodes === []) return [];
        $marks = [];
        foreach (array_values($hostelCodes) as $index => $code) {
            $key = ':activity_hostel_' . $index;
            $marks[] = $key;
            $parameters[$key] = $code;
        }
        $where = 'WHERE a.hostel_code IN (' . implode(',', $marks) . ') OR a.hostel_code IS NULL';
    }
    $query = $pdo->prepare(
        "SELECT a.activity_id, a.actor_role, a.activity_type, a.message, a.created_at, a.hostel_code,
                s.admission_code, s.full_name
         FROM demo_activity a LEFT JOIN demo_students s ON s.student_id = a.student_id
         {$where} ORDER BY a.created_at DESC, a.activity_id DESC LIMIT {$limit}"
    );
    $query->execute($parameters);
    return $query->fetchAll();
}

function demoHostelSummary(PDO $pdo): array
{
    $query = $pdo->query(
        "SELECT h.hostel_code, h.hostel_name, h.is_assigned,
                COUNT(DISTINCT b.bed_id) AS total_beds,
                SUM(CASE WHEN b.status = 'OCCUPIED' THEN 1 ELSE 0 END) AS occupied_beds,
                SUM(CASE WHEN b.status = 'AVAILABLE' THEN 1 ELSE 0 END) AS available_beds,
                COUNT(DISTINCT f.floor_id) AS floor_count,
                COUNT(DISTINCT r.room_id) AS room_count
         FROM demo_hostels h
         LEFT JOIN demo_floors f ON f.hostel_code = h.hostel_code
         LEFT JOIN demo_rooms r ON r.floor_id = f.floor_id
         LEFT JOIN demo_beds b ON b.room_id = r.room_id
         GROUP BY h.hostel_code, h.hostel_name, h.is_assigned
         ORDER BY h.hostel_code"
    );
    return $query->fetchAll();
}

try {
    if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'POST'], true)) {
        demoJson(['success' => false, 'message' => 'Method not allowed.'], 405);
    }
    $method = $_SERVER['REQUEST_METHOD'];
    $body = $method === 'POST' ? demoBody() : [];
    $action = $method === 'POST' ? (string) ($body['action'] ?? '') : (string) ($_GET['action'] ?? '');

    $pdo = getDemoDatabaseConnection();
    startSrmsSession();

    if ($action === 'options' && $method === 'GET') {
        $wardens = $pdo->query("SELECT login_id, display_name FROM demo_users WHERE role_code = 'WARDEN' ORDER BY display_name")->fetchAll();
        $parents = $pdo->query('SELECT login_id, display_name FROM demo_parent_accounts ORDER BY display_name')->fetchAll();
        demoJson([
            'success' => true,
            'data' => [
                'roles' => [
                    ['role' => 'VC', 'name' => 'Vice-Chancellor'],
                    ['role' => 'HOD', 'name' => 'Head of Department'],
                    ['role' => 'WARDEN', 'name' => 'Warden'],
                    ['role' => 'PARENT', 'name' => 'Parent / Guardian'],
                ],
                'wardens' => $wardens,
                'parents' => $parents,
            ],
            'csrf_token' => getSrmsCsrfToken(),
        ]);
    }

    if ($action === 'login' && $method === 'POST') {
        $role = strtoupper(trim((string) ($body['role'] ?? '')));
        $loginId = trim((string) ($body['login_id'] ?? ''));
        if (!in_array($role, ['VC', 'HOD', 'WARDEN', 'PARENT'], true) || $loginId === '') {
            demoJson(['success' => false, 'message' => 'Choose a demonstration role and profile.'], 422);
        }
        if ($role === 'PARENT') {
            $check = $pdo->prepare('SELECT 1 FROM demo_parent_accounts WHERE login_id = :login_id');
        } else {
            $check = $pdo->prepare('SELECT 1 FROM demo_users WHERE login_id = :login_id AND role_code = :role');
            $check->bindValue(':role', $role);
        }
        $check->bindValue(':login_id', $loginId);
        $check->execute();
        if (!$check->fetchColumn()) demoJson(['success' => false, 'message' => 'That demonstration profile is not available.'], 403);

        $_SESSION = [];
        session_regenerate_id(true);
        $_SESSION['srms_demo_role'] = $role;
        $_SESSION['srms_demo_login_id'] = $loginId;
        $identity = demoLoadIdentity($pdo);
        demoJson(['success' => true, 'user' => [
            'user_id' => $identity['user_id'],
            'username' => $identity['login_id'],
            'email' => $identity['email'],
            'display_name' => $identity['display_name'],
            'active_portal' => $identity['role_code'],
            'active_department_id' => null,
            'active_hostel_id' => null,
            'department_name' => $identity['department_name'] ?? null,
            'designation' => $identity['designation'] ?? null,
            'assigned_hostel_codes' => $identity['assigned_hostel_codes'] ?? [],
            'demonstration_mode' => true,
        ], 'csrf_token' => getSrmsCsrfToken()]);
    }

    if ($action === 'session' && $method === 'GET') {
        $identity = demoLoadIdentity($pdo, false);
        if (!$identity) demoJson(['success' => true, 'authenticated' => false, 'user' => null]);
        $assignments = $identity['assigned_hostel_codes'] ?? [];
        demoJson(['success' => true, 'authenticated' => true, 'user' => [
            'user_id' => $identity['user_id'],
            'username' => $identity['login_id'],
            'email' => $identity['email'],
            'display_name' => $identity['display_name'],
            'active_portal' => $identity['role_code'],
            'active_department_id' => null,
            'active_hostel_id' => null,
            'department_name' => $identity['department_name'] ?? null,
            'designation' => $identity['designation'] ?? null,
            'assigned_hostel_codes' => $assignments,
            'demonstration_mode' => true,
        ], 'csrf_token' => getSrmsCsrfToken()]);
    }

    if ($action === 'logout' && $method === 'POST') {
        requireSrmsCsrfToken();
        $_SESSION = [];
        session_regenerate_id(true);
        demoJson(['success' => true]);
    }

    $identity = demoLoadIdentity($pdo);
    $role = (string) $identity['role'];
    if ($method === 'POST') requireSrmsCsrfToken();

    if ($action === 'dashboard' && $method === 'GET') {
        if ($role === 'parent') {
            $student = demoParentStudent($pdo, (int) $identity['student_id']);
            if (!$student) demoJson(['success' => false, 'message' => 'No linked demonstration student exists.'], 404);
            demoJson(['success' => true, 'data' => ['student' => $student, 'activity' => []], 'csrf_token' => getSrmsCsrfToken()]);
        }

        $assignedCodes = null;
        if ($role === 'warden') $assignedCodes = $identity['assigned_hostel_codes'] ?? [];
        $students = demoStudentRows($pdo, $assignedCodes);
        $hostels = demoHostelSummary($pdo);
        $activity = demoActivity($pdo, $assignedCodes);
        $pending = array_values(array_filter($students, static fn(array $student): bool => $student['admission_status'] === 'PENDING'));
        $eligible = array_values(array_filter($students, static fn(array $student): bool =>
            $student['admission_status'] === 'APPROVED' && $student['allocation_id'] === null
        ));
        $visibleHostels = $role === 'warden'
            ? array_values(array_filter($hostels, static fn(array $hostel): bool => in_array($hostel['hostel_code'], $assignedCodes ?? [], true)))
            : $hostels;
        demoJson(['success' => true, 'data' => [
            'identity' => $identity,
            'hostels' => $visibleHostels,
            'students' => $students,
            'pending' => $pending,
            'eligible_students' => $eligible,
            'activity' => $activity,
            'summary' => [
                'students' => count($students), 'pending' => count($pending),
                'approved' => count(array_filter($students, static fn(array $s): bool => $s['admission_status'] === 'APPROVED')),
                'allocations' => count(array_filter($students, static fn(array $s): bool => $s['allocation_id'] !== null)),
            ],
        ], 'csrf_token' => getSrmsCsrfToken()]);
    }

    if ($action === 'floors' && $method === 'GET') {
        $hostelCode = strtoupper(trim((string) ($_GET['hostel_code'] ?? '')));
        $studentId = (int) ($_GET['student_id'] ?? 0);
        demoWardenHostel($pdo, $identity, $hostelCode);
        demoEligibleStudent($pdo, $studentId, $hostelCode);
        $query = $pdo->prepare('SELECT floor_id, floor_name, sort_order FROM demo_floors WHERE hostel_code = :hostel_code ORDER BY sort_order, floor_id');
        $query->execute([':hostel_code' => $hostelCode]);
        demoJson(['success' => true, 'data' => $query->fetchAll(), 'csrf_token' => getSrmsCsrfToken()]);
    }

    if ($action === 'rooms' && $method === 'GET') {
        $hostelCode = strtoupper(trim((string) ($_GET['hostel_code'] ?? '')));
        $studentId = (int) ($_GET['student_id'] ?? 0);
        $floorId = (int) ($_GET['floor_id'] ?? 0);
        demoWardenHostel($pdo, $identity, $hostelCode);
        demoEligibleStudent($pdo, $studentId, $hostelCode);
        $query = $pdo->prepare(
            "SELECT r.room_id, r.room_number, r.capacity, f.floor_id, f.floor_name,
                    COUNT(b.bed_id) AS total_beds,
                    SUM(CASE WHEN b.status = 'AVAILABLE' AND a.allocation_id IS NULL THEN 1 ELSE 0 END) AS available_beds
             FROM demo_rooms r JOIN demo_floors f ON f.floor_id = r.floor_id
             LEFT JOIN demo_beds b ON b.room_id = r.room_id
             LEFT JOIN demo_allocations a ON a.bed_id = b.bed_id AND a.allocation_status = 'ACTIVE'
             WHERE r.floor_id = :floor_id AND f.hostel_code = :hostel_code
             GROUP BY r.room_id, r.room_number, r.capacity, f.floor_id, f.floor_name
             HAVING available_beds > 0 ORDER BY r.room_number"
        );
        $query->execute([':floor_id' => $floorId, ':hostel_code' => $hostelCode]);
        demoJson(['success' => true, 'data' => $query->fetchAll(), 'csrf_token' => getSrmsCsrfToken()]);
    }

    if ($action === 'beds' && $method === 'GET') {
        $hostelCode = strtoupper(trim((string) ($_GET['hostel_code'] ?? '')));
        $studentId = (int) ($_GET['student_id'] ?? 0);
        $roomId = (int) ($_GET['room_id'] ?? 0);
        demoWardenHostel($pdo, $identity, $hostelCode);
        demoEligibleStudent($pdo, $studentId, $hostelCode);
        $query = $pdo->prepare(
            "SELECT b.bed_id, b.bed_number
             FROM demo_beds b JOIN demo_rooms r ON r.room_id = b.room_id
             JOIN demo_floors f ON f.floor_id = r.floor_id
             LEFT JOIN demo_allocations a ON a.bed_id = b.bed_id AND a.allocation_status = 'ACTIVE'
             WHERE b.room_id = :room_id AND f.hostel_code = :hostel_code
               AND b.status = 'AVAILABLE' AND a.allocation_id IS NULL
             ORDER BY b.bed_number"
        );
        $query->execute([':room_id' => $roomId, ':hostel_code' => $hostelCode]);
        demoJson(['success' => true, 'data' => $query->fetchAll(), 'csrf_token' => getSrmsCsrfToken()]);
    }

    if ($action === 'create-student' && $method === 'POST') {
        if ($role !== 'hod') demoJson(['success' => false, 'message' => 'Only the demonstration HOD may submit an application.'], 403);
        $name = demoField($body, 'full_name', 150);
        $department = demoField($body, 'department_name', 180);
        $programme = demoField($body, 'programme_name', 150);
        $phone = demoField($body, 'contact_phone', 30);
        $email = demoField($body, 'contact_email', 150, false);
        $parent = demoField($body, 'parent_name', 150);
        $relationship = demoField($body, 'parent_relationship', 50);
        $parentPhone = demoField($body, 'parent_phone', 30);
        $parentEmail = demoField($body, 'parent_email', 150, false);
        $hostelCode = strtoupper(demoField($body, 'hostel_code', 20));
        if (!str_starts_with(mb_strtoupper($name), 'DEMO')) $name = 'DEMO — ' . $name;
        if (!str_starts_with(mb_strtoupper($parent), 'DEMO')) $parent = 'DEMO — ' . $parent;
        foreach (['student' => $email, 'parent / guardian' => $parentEmail] as $label => $address) {
            if ($address !== null && !str_ends_with(mb_strtolower($address), '.test')) {
                demoJson(['success' => false, 'message' => "Use a fictional {$label} email ending in .test."], 422);
            }
        }
        foreach (['student' => $phone, 'parent / guardian' => $parentPhone] as $label => $number) {
            if (!preg_match('/^0{6,15}$/D', $number)) {
                demoJson(['success' => false, 'message' => "Use a simulated {$label} phone made of 6–15 zeroes."], 422);
            }
        }
        $validHostel = $pdo->prepare("SELECT 1 FROM demo_hostels WHERE hostel_code = :code AND is_assigned = 1");
        $validHostel->execute([':code' => $hostelCode]);
        if (!$validHostel->fetchColumn()) demoJson(['success' => false, 'message' => 'Choose a configured demonstration hostel with a Warden assignment.'], 422);

        $pdo->beginTransaction();
        try {
            $admissionCode = 'DEMO-ADM-' . date('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $insert = $pdo->prepare(
                "INSERT INTO demo_students
                 (admission_code, full_name, department_name, programme_name, contact_phone, contact_email,
                  parent_name, parent_relationship, parent_phone, parent_email, hostel_code, admission_status, warden_status, created_by_user_id)
                 VALUES (:admission_code,:full_name,:department_name,:programme_name,:contact_phone,:contact_email,
                         :parent_name,:parent_relationship,:parent_phone,:parent_email,:hostel_code,'PENDING','PENDING',:creator)"
            );
            $insert->execute([
                ':admission_code' => $admissionCode, ':full_name' => $name, ':department_name' => $department,
                ':programme_name' => $programme, ':contact_phone' => $phone, ':contact_email' => $email,
                ':parent_name' => $parent, ':parent_relationship' => $relationship, ':parent_phone' => $parentPhone,
                ':parent_email' => $parentEmail, ':hostel_code' => $hostelCode, ':creator' => (int) $identity['user_id'],
            ]);
            $studentId = (int) $pdo->lastInsertId();
            $parentLogin = 'DEMO-PARENT-' . strtoupper(bin2hex(random_bytes(4)));
            $parentInsert = $pdo->prepare('INSERT INTO demo_parent_accounts (login_id, display_name, student_id) VALUES (:login_id,:display_name,:student_id)');
            $parentInsert->execute([':login_id' => $parentLogin, ':display_name' => $parent, ':student_id' => $studentId]);
            $activity = $pdo->prepare("INSERT INTO demo_activity (student_id, hostel_code, actor_role, activity_type, message) VALUES (:student_id,:hostel,'HOD','APPLICATION_SUBMITTED',:message)");
            $activity->execute([':student_id' => $studentId, ':hostel' => $hostelCode, ':message' => "{$name} — {$admissionCode} forwarded to the {$hostelCode} demo Warden queue."]);
            $pdo->commit();
            demoJson(['success' => true, 'data' => [
                'student' => ['student_id' => $studentId, 'admission_code' => $admissionCode, 'full_name' => $name, 'hostel_code' => $hostelCode],
                'parent' => ['login_id' => $parentLogin],
            ], 'csrf_token' => getSrmsCsrfToken()], 201);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    if ($action === 'decision' && $method === 'POST') {
        if ($role !== 'warden') demoJson(['success' => false, 'message' => 'Only a demonstration Warden may decide an application.'], 403);
        $studentId = (int) ($body['student_id'] ?? 0);
        $decision = strtoupper(trim((string) ($body['decision'] ?? '')));
        $reason = trim((string) ($body['reason'] ?? ''));
        if (!in_array($decision, ['ACCEPT', 'REJECT'], true) || ($decision === 'REJECT' && ($reason === '' || mb_strlen($reason) > 500))) {
            demoJson(['success' => false, 'message' => 'Choose accept or provide a rejection reason of up to 500 characters.'], 422);
        }
        $pdo->beginTransaction();
        try {
            $studentQuery = $pdo->prepare('SELECT student_id, full_name, hostel_code, admission_status FROM demo_students WHERE student_id = :student_id FOR UPDATE');
            $studentQuery->execute([':student_id' => $studentId]);
            $student = $studentQuery->fetch();
            if (!$student) demoJson(['success' => false, 'message' => 'Demonstration application not found.'], 404);
            demoWardenHostel($pdo, $identity, $student['hostel_code']);
            if ($student['admission_status'] !== 'PENDING') demoJson(['success' => false, 'message' => 'This demonstration application was already reviewed.'], 409);
            $status = $decision === 'ACCEPT' ? 'APPROVED' : 'REJECTED';
            $wardenStatus = $decision === 'ACCEPT' ? 'ACCEPTED' : 'REJECTED';
            $update = $pdo->prepare('UPDATE demo_students SET admission_status=:status, warden_status=:warden_status, rejection_reason=:reason WHERE student_id=:student_id');
            $update->execute([':status' => $status, ':warden_status' => $wardenStatus, ':reason' => $decision === 'REJECT' ? $reason : null, ':student_id' => $studentId]);
            $activity = $pdo->prepare('INSERT INTO demo_activity (student_id,hostel_code,actor_role,activity_type,message) VALUES (:student_id,:hostel,\'WARDEN\',:type,:message)');
            $activity->execute([':student_id' => $studentId, ':hostel' => $student['hostel_code'], ':type' => $wardenStatus, ':message' => $decision === 'ACCEPT' ? $student['full_name'] . ' approved for demo room allocation.' : $student['full_name'] . ' rejected: ' . $reason]);
            $pdo->commit();
            demoJson(['success' => true, 'data' => ['student_id' => $studentId, 'admission_status' => $status], 'csrf_token' => getSrmsCsrfToken()]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    if ($action === 'allocate' && $method === 'POST') {
        if ($role !== 'warden') demoJson(['success' => false, 'message' => 'Only a demonstration Warden may allocate rooms.'], 403);
        $studentId = (int) ($body['student_id'] ?? 0);
        $bedId = (int) ($body['bed_id'] ?? 0);
        $pdo->beginTransaction();
        try {
            $student = $pdo->prepare('SELECT student_id, full_name, hostel_code, admission_status FROM demo_students WHERE student_id=:student_id FOR UPDATE');
            $student->execute([':student_id' => $studentId]);
            $studentRow = $student->fetch();
            if (!$studentRow || $studentRow['admission_status'] !== 'APPROVED') demoJson(['success' => false, 'message' => 'The student must have Warden-approved admission before allocation.'], 409);
            demoWardenHostel($pdo, $identity, $studentRow['hostel_code']);
            $existing = $pdo->prepare("SELECT 1 FROM demo_allocations WHERE student_id=:student_id AND allocation_status='ACTIVE'");
            $existing->execute([':student_id' => $studentId]);
            if ($existing->fetchColumn()) demoJson(['success' => false, 'message' => 'This student already has an active demo allocation.'], 409);

            $bed = $pdo->prepare(
                "SELECT b.bed_id, b.room_id, b.bed_number, b.status, r.capacity, r.room_number, f.floor_name, f.hostel_code,
                        (SELECT COUNT(*) FROM demo_beds rb LEFT JOIN demo_allocations ra ON ra.bed_id=rb.bed_id AND ra.allocation_status='ACTIVE' WHERE rb.room_id=r.room_id AND (rb.status='OCCUPIED' OR ra.allocation_id IS NOT NULL)) AS occupied_count
                 FROM demo_beds b JOIN demo_rooms r ON r.room_id=b.room_id JOIN demo_floors f ON f.floor_id=r.floor_id
                 WHERE b.bed_id=:bed_id FOR UPDATE"
            );
            $bed->execute([':bed_id' => $bedId]);
            $bedRow = $bed->fetch();
            if (!$bedRow || $bedRow['hostel_code'] !== $studentRow['hostel_code']) demoJson(['success' => false, 'message' => 'The selected demo bed does not belong to the student’s assigned hostel unit.'], 403);
            if ($bedRow['status'] !== 'AVAILABLE' || (int) $bedRow['occupied_count'] >= (int) $bedRow['capacity']) demoJson(['success' => false, 'message' => 'The selected demo bed is occupied or the room is at capacity.'], 409);
            $bedUpdate = $pdo->prepare("UPDATE demo_beds SET status='OCCUPIED' WHERE bed_id=:bed_id AND status='AVAILABLE'");
            $bedUpdate->execute([':bed_id' => $bedId]);
            if ($bedUpdate->rowCount() !== 1) demoJson(['success' => false, 'message' => 'The demo bed was just allocated. Refresh and choose another bed.'], 409);
            $insert = $pdo->prepare("INSERT INTO demo_allocations (student_id,bed_id,allocation_status) VALUES (:student_id,:bed_id,'ACTIVE')");
            $insert->execute([':student_id' => $studentId, ':bed_id' => $bedId]);
            $activity = $pdo->prepare('INSERT INTO demo_activity (student_id,hostel_code,actor_role,activity_type,message) VALUES (:student_id,:hostel,\'WARDEN\',\'ROOM_ALLOCATED\',:message)');
            $activity->execute([':student_id' => $studentId, ':hostel' => $studentRow['hostel_code'], ':message' => $studentRow['full_name'] . ' allocated ' . $bedRow['room_number'] . ' bed ' . $bedRow['bed_number'] . '.']);
            $pdo->commit();
            demoJson(['success' => true, 'data' => [
                'student_id' => $studentId, 'hostel_code' => $studentRow['hostel_code'],
                'room_number' => $bedRow['room_number'], 'floor_name' => $bedRow['floor_name'], 'bed_number' => (int) $bedRow['bed_number'],
            ], 'csrf_token' => getSrmsCsrfToken()]);
        } catch (Throwable $exception) {
            if ($pdo->inTransaction()) $pdo->rollBack();
            throw $exception;
        }
    }

    demoJson(['success' => false, 'message' => 'Unknown demonstration API action.'], 404);
} catch (InvalidArgumentException | DomainException $exception) {
    demoJson(['success' => false, 'message' => $exception->getMessage()], 422);
} catch (Throwable $exception) {
    error_log('SRMS demo API: ' . $exception->getMessage());
    demoJson(['success' => false, 'message' => 'Demonstration service is unavailable. Confirm the srms_demo database migration has been run.'], 503);
}
