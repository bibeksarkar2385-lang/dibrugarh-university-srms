<?php

declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    header('Allow: GET, OPTIONS');
    echo json_encode(['status' => 'error', 'message' => 'Method not allowed.']);
    exit();
}

require_once __DIR__ . '/../../middleware/session.php';
requireAnySrmsRole(['VICE_CHANCELLOR', 'REGISTRAR']);
require_once __DIR__ . '/../../config/database.php';

try {
    $pdo = getDatabaseConnection();

    $summary = $pdo->query(
        "SELECT
            (SELECT COUNT(DISTINCT student.student_id)
             FROM students student
             WHERE student.student_status = 'ACTIVE'
               AND (
                    EXISTS (SELECT 1 FROM student_admissions admission
                            WHERE admission.student_id = student.student_id
                              AND admission.admission_status IN ('PROVISIONAL','CONFIRMED'))
                    OR EXISTS (SELECT 1 FROM room_allocations resident
                               WHERE resident.student_id = student.student_id
                                 AND resident.allocation_status = 'ACTIVE'
                                 AND resident.allocation_start_date <= CURRENT_DATE
                                 AND (resident.allocation_end_date IS NULL OR resident.allocation_end_date >= CURRENT_DATE))
               )) AS total_students,
            (SELECT COUNT(DISTINCT student.student_id)
             FROM students student
             WHERE student.student_status = 'ACTIVE'
               AND (
                    EXISTS (SELECT 1 FROM student_admissions admission
                            WHERE admission.student_id = student.student_id
                              AND admission.admission_status IN ('PROVISIONAL','CONFIRMED'))
                    OR EXISTS (SELECT 1 FROM room_allocations resident
                               WHERE resident.student_id = student.student_id
                                 AND resident.allocation_status = 'ACTIVE'
                                 AND resident.allocation_start_date <= CURRENT_DATE
                                 AND (resident.allocation_end_date IS NULL OR resident.allocation_end_date >= CURRENT_DATE))
               )) AS active_students,
            (SELECT COUNT(*) FROM student_admissions
             WHERE admission_status = 'PROVISIONAL'
               AND verification_status IN ('PENDING','RETURNED')) AS awaiting_verification,
            (SELECT COUNT(*) FROM student_admissions admission
             WHERE admission.admission_status = 'CONFIRMED'
               AND admission.allocation_status = 'ALLOCATED'
               AND EXISTS (SELECT 1 FROM room_allocations allocation
                           WHERE allocation.application_id = (
                               SELECT application_id FROM hostel_applications
                               WHERE student_id = admission.student_id
                               ORDER BY application_id DESC LIMIT 1)
                             AND allocation.allocation_status = 'ACTIVE'
                             AND allocation.allocation_reason = 'WARDEN_ADMISSION')) AS warden_allocated_admissions,
            (SELECT COUNT(*) FROM student_admissions
             WHERE admission_status IN ('PROVISIONAL','CONFIRMED','REJECTED')) AS operational_admissions,
            (SELECT COUNT(*) FROM student_admissions
             WHERE admission_status = 'CONFIRMED'
               AND verification_status = 'VERIFIED'
               AND allocation_status = 'PENDING') AS awaiting_allocation,
            (SELECT COUNT(*) FROM student_admissions
             WHERE admission_status = 'CONFIRMED'
               AND verification_status = 'VERIFIED'
               AND allocation_status = 'ALLOCATED'
               AND EXISTS (SELECT 1 FROM room_allocations allocation
                           WHERE allocation.student_id = student_admissions.student_id
                             AND allocation.allocation_status = 'ACTIVE'
                             AND allocation.allocation_start_date <= CURRENT_DATE
                             AND (allocation.allocation_end_date IS NULL
                                  OR allocation.allocation_end_date >= CURRENT_DATE))) AS completed_admissions,
            (SELECT COUNT(*) FROM hostels WHERE status = 'ACTIVE') AS total_hostels,
            (SELECT COUNT(*) FROM hostels WHERE status = 'ACTIVE') AS active_hostels,
            (SELECT COALESCE(SUM(CASE WHEN hostel.total_capacity > 0
                                      THEN hostel.total_capacity ELSE COALESCE(inventory.room_capacity, 0) END), 0)
             FROM hostels hostel
             LEFT JOIN (SELECT block.hostel_id, SUM(room.capacity) AS room_capacity
                        FROM blocks block
                        INNER JOIN floors floor ON floor.block_id = block.block_id AND floor.status = 'ACTIVE'
                        INNER JOIN rooms room ON room.floor_id = floor.floor_id AND room.status = 'AVAILABLE'
                        WHERE block.status = 'ACTIVE'
                        GROUP BY block.hostel_id) inventory ON inventory.hostel_id = hostel.hostel_id
             WHERE hostel.status = 'ACTIVE') AS total_capacity,
            (SELECT COUNT(DISTINCT ra.allocation_id)
             FROM room_allocations ra
             INNER JOIN rooms r ON r.room_id = ra.room_id AND r.floor_id = ra.floor_id
             INNER JOIN floors f ON f.floor_id = ra.floor_id AND f.block_id = ra.block_id
             INNER JOIN blocks b ON b.block_id = ra.block_id AND b.hostel_id = ra.hostel_id
             INNER JOIN hostels h ON h.hostel_id = ra.hostel_id
             WHERE ra.allocation_status = 'ACTIVE'
               AND ra.allocation_start_date <= CURRENT_DATE
               AND (ra.allocation_end_date IS NULL OR ra.allocation_end_date >= CURRENT_DATE)
               AND EXISTS (SELECT 1 FROM students student
                           WHERE student.student_id = ra.student_id AND student.student_status = 'ACTIVE')
               AND h.status = 'ACTIVE') AS occupied_beds,
            (SELECT COUNT(*) FROM hostel_applications WHERE status = 'PENDING') AS pending_applications,
            (SELECT COUNT(*) FROM complaints WHERE status IN ('OPEN', 'ASSIGNED', 'IN_PROGRESS')) AS open_complaints,
            (SELECT COUNT(*) FROM complaints) AS total_complaints,
            (SELECT COUNT(*) FROM complaints WHERE status IN ('RESOLVED', 'CLOSED')) AS resolved_complaints,
            (SELECT COUNT(*) FROM student_academic_results) AS total_results,
            (SELECT ROUND(AVG(sgpa), 2) FROM student_academic_results WHERE sgpa IS NOT NULL) AS average_sgpa,
            (SELECT ROUND(
                100 * SUM(CASE WHEN result_status IN ('PASS', 'PROMOTED') THEN 1 ELSE 0 END)
                / NULLIF(SUM(CASE WHEN result_status IS NOT NULL THEN 1 ELSE 0 END), 0),
                1
            ) FROM student_academic_results) AS pass_rate"
    )->fetch();

    $finance = $pdo->query(
        "SELECT COALESCE(SUM(fee.amount), 0) AS total_invoiced,
                COALESCE(SUM(GREATEST(
                    fee.amount - GREATEST(COALESCE(payment_totals.paid_amount, 0), 0),
                    0
                )), 0) AS outstanding_amount
         FROM fees fee
         LEFT JOIN (
             SELECT fee_id,
                    SUM(CASE
                        WHEN status = 'SUCCESS' THEN amount
                        WHEN status = 'REFUNDED' THEN -amount
                        ELSE 0
                    END) AS paid_amount
             FROM payments
             GROUP BY fee_id
         ) payment_totals ON payment_totals.fee_id = fee.fee_id
         WHERE fee.status <> 'CANCELLED'"
    )->fetch();

    $hostels = $pdo->query(
        "SELECT h.hostel_id,
                h.hostel_code,
                h.hostel_name,
                h.hostel_type,
                h.status,
                CASE WHEN h.total_capacity > 0 THEN h.total_capacity
                     ELSE COALESCE(inventory.room_capacity, 0) END AS total_capacity,
                COALESCE(inventory.room_count, 0) AS room_count,
                COALESCE(occupancy.occupied_beds, 0) AS occupied_beds,
                CASE
                    WHEN h.total_capacity > 0 OR COALESCE(inventory.room_capacity, 0) > 0
                    THEN ROUND(100 * COALESCE(occupancy.occupied_beds, 0)
                               / CASE WHEN h.total_capacity > 0 THEN h.total_capacity
                                      ELSE inventory.room_capacity END, 1)
                    ELSE NULL
                END AS occupancy_rate
         FROM hostels h
         LEFT JOIN (
             SELECT block.hostel_id, COUNT(DISTINCT room.room_id) AS room_count,
                    SUM(room.capacity) AS room_capacity
             FROM blocks block
             INNER JOIN floors floor ON floor.block_id = block.block_id AND floor.status = 'ACTIVE'
             INNER JOIN rooms room ON room.floor_id = floor.floor_id AND room.status = 'AVAILABLE'
             WHERE block.status = 'ACTIVE'
             GROUP BY block.hostel_id
         ) inventory ON inventory.hostel_id = h.hostel_id
         LEFT JOIN (
             SELECT allocation.hostel_id, COUNT(DISTINCT allocation.allocation_id) AS occupied_beds
             FROM room_allocations allocation
             INNER JOIN students student ON student.student_id = allocation.student_id
                 AND student.student_status = 'ACTIVE'
             WHERE allocation.allocation_status = 'ACTIVE'
               AND allocation.allocation_start_date <= CURRENT_DATE
               AND (allocation.allocation_end_date IS NULL OR allocation.allocation_end_date >= CURRENT_DATE)
             GROUP BY allocation.hostel_id
         ) occupancy ON occupancy.hostel_id = h.hostel_id
         WHERE h.status = 'ACTIVE'
         ORDER BY occupied_beds DESC, h.hostel_name"
    )->fetchAll();

    $departments = $pdo->query(
        "SELECT
            d.department_id,
            d.department_code,
            d.department_name,
            d.status AS department_status,
            COALESCE(hod_accounts.active_hod_accounts, 0) AS active_hod_accounts,
            COALESCE(hod_accounts.hod_names, '') AS hod_names,
            COALESCE(hod_accounts.hod_emails, '') AS hod_emails,
            (SELECT COUNT(*)
             FROM programs p
             INNER JOIN students s ON s.program_id = p.program_id
             WHERE p.department_id = d.department_id
               AND s.student_status = 'ACTIVE'
               AND (EXISTS (SELECT 1 FROM student_admissions admission
                            WHERE admission.student_id = s.student_id
                              AND admission.admission_status IN ('PROVISIONAL','CONFIRMED'))
                    OR EXISTS (SELECT 1 FROM room_allocations resident
                               WHERE resident.student_id = s.student_id
                                 AND resident.allocation_status = 'ACTIVE'
                                 AND resident.allocation_start_date <= CURRENT_DATE
                                 AND (resident.allocation_end_date IS NULL OR resident.allocation_end_date >= CURRENT_DATE)))) AS live_student_count,
            (SELECT COUNT(*)
             FROM student_import_staging sis
             WHERE sis.department_name = d.department_name) AS staged_student_count
         FROM departments d
         LEFT JOIN (
            SELECT ta.teaching_department_id AS department_id,
                   COUNT(DISTINCT u.user_id) AS active_hod_accounts,
                   GROUP_CONCAT(DISTINCT TRIM(CONCAT_WS(' ', sp.first_name, sp.middle_name, sp.last_name))
                                ORDER BY sp.last_name SEPARATOR ', ') AS hod_names,
                   GROUP_CONCAT(DISTINCT u.email ORDER BY u.email SEPARATOR ', ') AS hod_emails
            FROM teaching_assignments ta
            INNER JOIN staff_profiles sp ON sp.staff_id = ta.staff_id
              AND sp.status = 'ACTIVE'
            INNER JOIN users u ON u.user_id = sp.user_id AND u.is_active = 1
            INNER JOIN user_roles ur ON ur.user_id = u.user_id
            INNER JOIN roles role ON role.role_id = ur.role_id AND role.role_name = 'HOD'
            WHERE ta.status = 'ACTIVE'
            GROUP BY ta.teaching_department_id
         ) hod_accounts ON hod_accounts.department_id = d.department_id
         ORDER BY d.department_name"
    )->fetchAll();

    foreach ($departments as &$department) {
        $department['department_id'] = (int) $department['department_id'];
        $department['active_hod_accounts'] = (int) $department['active_hod_accounts'];
        $department['live_student_count'] = (int) $department['live_student_count'];
        $department['staged_student_count'] = (int) $department['staged_student_count'];
        $department['hod_account_status'] = $department['department_status'] !== 'ACTIVE'
            ? 'INACTIVE_DEPARTMENT'
            : ($department['active_hod_accounts'] > 0 ? 'ACTIVE' : 'PENDING');
        $department['department_abbreviation'] = null;
        if ($department['department_id'] === 5) {
            $department['department_name'] = 'Centre for Social Work and Studies';
        } elseif ($department['department_id'] === 13) {
            $department['department_name'] = 'Assamese Department';
        }
        $department['abbreviation_status'] = 'NOT_VERIFIED';
        $department['provisioning_status'] = $department['department_status'] !== 'ACTIVE'
            ? 'NOT_APPLICABLE'
            : ($department['active_hod_accounts'] > 0 ? 'ACCOUNT_LINKED' : 'PENDING_VERIFIED_IDENTITY');
    }
    unset($department);

    $departmentSummary = [
        'total' => count($departments),
        'active' => count(array_filter($departments, static fn (array $d): bool => $d['department_status'] === 'ACTIVE')),
        'inactive' => count(array_filter($departments, static fn (array $d): bool => $d['department_status'] !== 'ACTIVE')),
        'active_hod_accounts' => array_sum(array_column($departments, 'active_hod_accounts')),
        'active_pending_hod_accounts' => count(array_filter($departments, static fn (array $d): bool => $d['hod_account_status'] === 'PENDING')),
    ];

    $parentSummary = $pdo->query(
        "SELECT
            (SELECT COUNT(DISTINCT u.user_id)
             FROM users u
             INNER JOIN user_roles ur ON ur.user_id = u.user_id
             INNER JOIN roles r ON r.role_id = ur.role_id AND r.role_name = 'PARENT'
             WHERE u.is_active = 1) AS active_parent_accounts,
            (SELECT COUNT(DISTINCT relation.student_id)
             FROM parent_student_relationships relation
             INNER JOIN parents parent ON parent.parent_id = relation.parent_id
             INNER JOIN users u ON u.user_id = parent.user_id AND u.is_active = 1
             INNER JOIN user_roles ur ON ur.user_id = u.user_id
             INNER JOIN roles r ON r.role_id = ur.role_id AND r.role_name = 'PARENT') AS linked_students"
    )->fetch(PDO::FETCH_ASSOC);

    $wardenAppointments = $pdo->query(
        "SELECT h.hostel_id, h.hostel_code,
                CASE WHEN h.hostel_code = 'MBCN' THEN 'Pending confirmation'
                     WHEN active_warden.staff_id IS NULL THEN 'No active Warden assignment'
                     ELSE active_warden.warden_name END AS warden_name,
                active_warden.designation,
                active_warden.department_id,
                active_warden.department_name,
                active_warden.department_code,
                active_warden.employee_code,
                active_warden.start_date,
                CASE WHEN active_warden.staff_id IS NULL
                     THEN CASE WHEN h.hostel_code = 'MBCN' THEN 'PENDING_CONFIRMATION' ELSE 'UNASSIGNED' END
                     ELSE 'ACTIVE' END AS appointment_status,
                CASE WHEN active_warden.staff_id IS NULL THEN 0
                     WHEN active_warden.employee_code LIKE 'DEMO-%' THEN 1 ELSE 0 END AS is_demo_record
         FROM hostels h
         LEFT JOIN (
            SELECT wa.hostel_id, wa.staff_id, wa.start_date,
                   sp.employee_code, sp.designation,
                   CONCAT_WS(' ', sp.first_name, sp.middle_name, sp.last_name) AS warden_name,
                   d.department_id, d.department_name, d.department_code
            FROM warden_assignments wa
            INNER JOIN staff_profiles sp ON sp.staff_id = wa.staff_id AND sp.status = 'ACTIVE'
            INNER JOIN users u ON u.user_id = sp.user_id AND u.is_active = 1
            INNER JOIN user_roles ur ON ur.user_id = u.user_id
            INNER JOIN roles role ON role.role_id = ur.role_id AND role.role_name = 'HOSTEL_WARDEN'
            LEFT JOIN departments d ON d.department_id = sp.department_id
            WHERE wa.assignment_type = 'WARDEN'
              AND wa.status = 'ACTIVE'
              AND wa.start_date <= CURRENT_DATE
              AND (wa.end_date IS NULL OR wa.end_date >= CURRENT_DATE)
         ) active_warden ON active_warden.hostel_id = h.hostel_id
         WHERE h.status = 'ACTIVE'
         ORDER BY h.hostel_code"
    )->fetchAll(PDO::FETCH_ASSOC);
    foreach ($wardenAppointments as &$appointment) {
        $appointment['hostel_id'] = (int) $appointment['hostel_id'];
        $appointment['is_demo_record'] = (bool) $appointment['is_demo_record'];
        $appointment['department_id'] = $appointment['department_id'] === null
            ? null
            : (int) $appointment['department_id'];
        $appointment['department_abbreviation'] = match ($appointment['department_id']) {
            5 => 'CSWS',
            9 => 'CSPES',
            default => null,
        };
        if ($appointment['department_id'] === 5) {
            $appointment['department_name'] = 'Centre for Social Work and Studies';
        }
        if ($appointment['employee_code'] === 'DEMO-STAFF-001') {
            $appointment['department_name'] = 'Assamese Department';
        }
    }
    unset($appointment);

    $stagingTotal = (int) $pdo->query(
        'SELECT COUNT(*) FROM student_import_staging'
    )->fetchColumn();

    $admissionStatement = $pdo->query(
        "SELECT admission.admission_id, admission.student_id, admission.admission_code,
                admission.full_name AS student_name, admission.admission_year,
                admission.semester_number, admission.admission_status,
                admission.verification_status, admission.allocation_status,
                admission.hostel_code, admission.created_at,
                department.department_name, program.program_name,
                (SELECT application.application_id
                 FROM hostel_applications application
                 WHERE application.student_id = admission.student_id
                 ORDER BY application.application_id DESC LIMIT 1) AS application_id,
                (SELECT application.status
                 FROM hostel_applications application
                 WHERE application.student_id = admission.student_id
                 ORDER BY application.application_id DESC LIMIT 1) AS application_status,
                (SELECT application.preferred_hostel_id
                 FROM hostel_applications application
                 WHERE application.student_id = admission.student_id
                 ORDER BY application.application_id DESC LIMIT 1) AS hostel_unit_id,
                (SELECT hostel.hostel_name
                 FROM hostel_applications application
                 LEFT JOIN hostels hostel ON hostel.hostel_id = application.preferred_hostel_id
                 WHERE application.student_id = admission.student_id
                 ORDER BY application.application_id DESC LIMIT 1) AS hostel_unit_name,
                (SELECT CASE
                    WHEN EXISTS (
                        SELECT 1 FROM parent_student_relationships relation
                        INNER JOIN parents parent ON parent.parent_id = relation.parent_id
                        INNER JOIN users parent_user ON parent_user.user_id = parent.user_id
                            AND parent_user.is_active = 1
                        INNER JOIN user_roles parent_role_link ON parent_role_link.user_id = parent_user.user_id
                        INNER JOIN roles parent_role ON parent_role.role_id = parent_role_link.role_id
                            AND parent_role.role_name = 'PARENT'
                        WHERE relation.student_id = admission.student_id
                    ) THEN 'ACTIVE_PARENT_ACCOUNT'
                    WHEN EXISTS (SELECT 1 FROM parent_student_relationships relation
                                 WHERE relation.student_id = admission.student_id)
                    THEN 'PARENT_ACCOUNT_NOT_ACTIVE'
                    ELSE 'NOT_LINKED'
                 END) AS parent_account_status,
                (SELECT hostel.hostel_name
                 FROM hostel_applications application
                 INNER JOIN room_allocations allocation ON allocation.application_id = application.application_id
                    AND allocation.allocation_status = 'ACTIVE'
                    AND allocation.allocation_start_date <= CURRENT_DATE
                    AND (allocation.allocation_end_date IS NULL OR allocation.allocation_end_date >= CURRENT_DATE)
                 INNER JOIN hostels hostel ON hostel.hostel_id = allocation.hostel_id
                 WHERE application.student_id = admission.student_id
                 ORDER BY allocation.allocation_start_date DESC, allocation.allocation_id DESC
                 LIMIT 1) AS hostel_name,
                (SELECT room.room_number
                 FROM hostel_applications application
                 INNER JOIN room_allocations allocation ON allocation.application_id = application.application_id
                    AND allocation.allocation_status = 'ACTIVE'
                    AND allocation.allocation_start_date <= CURRENT_DATE
                    AND (allocation.allocation_end_date IS NULL OR allocation.allocation_end_date >= CURRENT_DATE)
                 INNER JOIN rooms room ON room.room_id = allocation.room_id
                 WHERE application.student_id = admission.student_id
                 ORDER BY allocation.allocation_start_date DESC, allocation.allocation_id DESC
                 LIMIT 1) AS room_number,
                (SELECT allocation.bed_number
                 FROM hostel_applications application
                 INNER JOIN room_allocations allocation ON allocation.application_id = application.application_id
                    AND allocation.allocation_status = 'ACTIVE'
                    AND allocation.allocation_start_date <= CURRENT_DATE
                    AND (allocation.allocation_end_date IS NULL OR allocation.allocation_end_date >= CURRENT_DATE)
                 WHERE application.student_id = admission.student_id
                 ORDER BY allocation.allocation_start_date DESC, allocation.allocation_id DESC
                 LIMIT 1) AS bed_number
         FROM student_admissions admission
         INNER JOIN departments department ON department.department_id = admission.department_id
         INNER JOIN programs program ON program.program_code = admission.program_code
         WHERE admission.admission_status IN ('PROVISIONAL','CONFIRMED','REJECTED')
           AND admission.admission_id = (
               SELECT MAX(latest_admission.admission_id)
               FROM student_admissions latest_admission
               WHERE latest_admission.student_id = admission.student_id
           )
         ORDER BY admission.created_at DESC, admission.admission_id DESC
         LIMIT 100"
    );
    $admissions = $admissionStatement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($admissions as &$admission) {
        foreach (['admission_id', 'student_id', 'admission_year', 'semester_number', 'bed_number', 'application_id', 'hostel_unit_id'] as $key) {
            $admission[$key] = $admission[$key] === null ? null : (int) $admission[$key];
        }
    }
    unset($admission);

    $auditStatement = $pdo->query(
        "SELECT log.audit_id, log.action, log.module, log.table_name, log.record_id,
                log.created_at,
                COALESCE(NULLIF(TRIM(CONCAT_WS(' ', staff.first_name, staff.middle_name, staff.last_name)), ''), actor.username) AS actor_name
         FROM audit_logs log
         LEFT JOIN users actor ON actor.user_id = log.user_id
         LEFT JOIN staff_profiles staff ON staff.user_id = actor.user_id
         WHERE log.module IN ('admissions', 'hostels', 'gate')
         ORDER BY log.audit_id DESC
         LIMIT 25"
    );
    $recentWorkflowAudit = $auditStatement->fetchAll(PDO::FETCH_ASSOC);
    foreach ($recentWorkflowAudit as &$auditEvent) {
        $auditEvent['audit_id'] = (int) $auditEvent['audit_id'];
        $auditEvent['record_id'] = $auditEvent['record_id'] === null ? null : (int) $auditEvent['record_id'];
    }
    unset($auditEvent);

    foreach ($summary as $key => $value) {
        if ($key === 'average_sgpa' || $key === 'pass_rate') {
            $summary[$key] = $value === null ? null : (float) $value;
        } else {
            $summary[$key] = (int) $value;
        }
    }
    $summary['total_invoiced'] = (float) $finance['total_invoiced'];
    $summary['outstanding_amount'] = (float) $finance['outstanding_amount'];

    foreach ($hostels as &$hostel) {
        $hostel['hostel_id'] = (int) $hostel['hostel_id'];
        $hostel['total_capacity'] = (int) $hostel['total_capacity'];
        $hostel['room_count'] = (int) $hostel['room_count'];
        $hostel['occupied_beds'] = (int) $hostel['occupied_beds'];
        $hostel['occupancy_rate'] = $hostel['occupancy_rate'] === null
            ? null
            : (float) $hostel['occupancy_rate'];
    }
    unset($hostel);

    echo json_encode([
        'status' => 'success',
        'data' => [
            'summary' => $summary,
            'department_summary' => $departmentSummary,
            'parent_summary' => [
                'active_parent_accounts' => (int) $parentSummary['active_parent_accounts'],
                'linked_students' => (int) $parentSummary['linked_students'],
                'staged_records_without_parent_details' => $stagingTotal,
            ],
            'hostels' => $hostels,
            'departments' => $departments,
            'warden_appointments' => $wardenAppointments,
            'admissions' => $admissions,
            'recent_workflow_audit' => $recentWorkflowAudit,
            'staged_student_count' => $stagingTotal,
            'scope' => 'university-wide',
            'generated_at' => date(DATE_ATOM),
        ],
    ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
} catch (Throwable $exception) {
    error_log('SRMS university dashboard failed: ' . $exception->getMessage());
    http_response_code(503);
    echo json_encode([
        'status' => 'error',
        'message' => 'Unable to load university dashboard data from the database.',
    ]);
}
