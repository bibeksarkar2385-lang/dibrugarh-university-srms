<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__, 2);
$sources = [
    'session' => file_get_contents($root . '/backend/api/auth/session.php'),
    'shell' => file_get_contents($root . '/SRMS/assets/js/shell.js'),
    'hod' => file_get_contents($root . '/SRMS/dashboards/hod.html'),
    'warden' => file_get_contents($root . '/SRMS/dashboards/warden.html'),
    'warden_api' => file_get_contents($root . '/backend/api/admissions/warden.php'),
    'vc' => file_get_contents($root . '/SRMS/dashboards/vc.html'),
    'parent' => file_get_contents($root . '/SRMS/dashboards/parent.html'),
    'parent_api' => file_get_contents($root . '/backend/api/dashboard/parent.php'),
    'demo_api' => file_get_contents($root . '/backend/api/demo/index.php'),
    'demo_js' => file_get_contents($root . '/SRMS/assets/js/demo-mode.js'),
    'database' => file_get_contents($root . '/backend/config/database.php'),
    'demo_schema' => file_get_contents($root . '/database/migrations/demo_srms.sql'),
    'login' => file_get_contents($root . '/SRMS/login.html'),
];

$checks = [
    'production authentication sessions do not enter the separate demo database' =>
        str_contains($sources['session'], "'demonstration_mode' => false"),
    'interactive demo shell carries the full simulated-data warning' =>
        str_contains($sources['shell'], 'user.demonstration_mode === true')
        && str_contains($sources['shell'], 'NOT OFFICIAL UNIVERSITY RECORDS'),
    'demo database connection has a fixed srms_demo DSN' =>
        str_contains($sources['database'], 'function getDemoDatabaseConnection(): PDO')
        && str_contains($sources['database'], 'dbname=srms_demo'),
    'demo API uses only the separate connection and session identity' =>
        str_contains($sources['demo_api'], 'getDemoDatabaseConnection()')
        && !str_contains($sources['demo_api'], 'getDatabaseConnection()')
        && str_contains($sources['demo_api'], "'demonstration_mode' => true"),
    'demo migration creates its own schema and leaves production unselected' =>
        str_contains($sources['demo_schema'], 'CREATE DATABASE IF NOT EXISTS srms_demo')
        && str_contains($sources['demo_schema'], "USE srms_demo;")
        && !preg_match('/^\\s*USE\\s+srms_hostel_management/im', $sources['demo_schema']),
    'demo login exposes fictional role profiles without replacing live login' =>
        str_contains($sources['login'], 'interactive-demo-start')
        && str_contains($sources['login'], 'S.auth.loginDemo')
        && str_contains($sources['demo_js'], 'S.api.get("demo"'),
    'polling helper skips hidden pages and prevents overlapping requests' =>
        str_contains($sources['shell'], 'document.hidden')
        && str_contains($sources['shell'], 'if (running')
        && str_contains($sources['shell'], 'Math.max(5000'),
    'HOD review modal uses requested title and actions' =>
        str_contains($sources['hod'], '"Verify Student Details"')
        && str_contains($sources['hod'], '"Go Back and Edit"')
        && str_contains($sources['hod'], '"Confirm and Forward to Warden"'),
    'HOD confirmation displays the requested student and parent fields' =>
        str_contains($sources['hod'], '["Student name", formData.get("full_name")]')
        && str_contains($sources['hod'], '["Contact number", formData.get("phone")]')
        && str_contains($sources['hod'], '["Department", activeDepartmentName]')
        && str_contains($sources['hod'], '["Programme", programField?.selectedOptions?.[0]?.textContent')
        && str_contains($sources['hod'], '["Preferred hostel", hostelField?.selectedOptions?.[0]?.textContent')
        && str_contains($sources['hod'], '["Parent/guardian contact", formData.get("parent_phone")]'),
    'HOD sends the database request only after confirmation and guards duplicate clicks' =>
        strpos($sources['hod'], 'const confirmed = await S.confirm(') < strpos($sources['hod'], 'const result = await S.api.upload("admissionHod", formData)')
        && str_contains($sources['hod'], 'if (!form || admissionSubmitting) return;')
        && str_contains($sources['hod'], 'if (!confirmed) return;'),
    'HOD success uses the committed provisional admission ID and setup link' =>
        str_contains($sources['hod'], 'Provisional admission ID ${S.esc(saved.admission_code')
        && str_contains($sources['hod'], 'data.parent?.password_setup_url')
        && str_contains($sources['hod'], 'loadApplications()'),
    'Warden notification derives pending cases from the database response' =>
        str_contains($sources['warden'], 'const admissions = data.admissions || []')
        && str_contains($sources['warden'], 'admission.admission_status === "PROVISIONAL"')
        && str_contains($sources['warden'], 'admission.application_status === "PENDING"'),
    'Warden notification shows the active physical hostel unit' =>
        str_contains($sources['warden'], 'data.hostel?.hostel_code')
        && str_contains($sources['warden_api'], '\'hostel_code\' => $physicalHostelCode'),
    'Warden admissions continue through the authenticated database API' =>
        str_contains($sources['warden'], 'S.api.get("admissionWarden")')
        && str_contains($sources['warden'], 'S.api.post("admissionWarden", payload)'),
    'demo Warden workflow enforces cascading selections and Warden scope' =>
        str_contains($sources['demo_js'], 'studentSelect.addEventListener("change"')
        && str_contains($sources['demo_api'], 'demoWardenHostel($pdo, $identity, $hostelCode)')
        && str_contains($sources['demo_api'], "b.status = 'AVAILABLE'"),
    'demo allocation is transactional and guards student and bed duplicates' =>
        str_contains($sources['demo_api'], 'if ($role !== \'warden\')')
        && str_contains($sources['demo_api'], 'beginTransaction()')
        && str_contains($sources['demo_api'], 'allocation_status=\'ACTIVE\''),
    'demo parent response is limited to its linked student' =>
        str_contains($sources['demo_api'], 'demoParentStudent($pdo, (int) $identity[\'student_id\'])')
        && str_contains($sources['demo_api'], 'p.login_id=:login_id'),
    'VC dashboard polls its authorised university dashboard API' =>
        str_contains($sources['vc'], 'S.startPolling(loadData, 5000)')
        && str_contains($sources['vc'], 'S.api.get("dashboardUniversity")'),
    'HOD dashboard polls its authorised student and application APIs' =>
        str_contains($sources['hod'], 'S.startPolling(')
        && str_contains($sources['hod'], 'Promise.all([loadStudents(), loadApplications()])'),
    'Parent dashboard polls data through the linked-ward API' =>
        str_contains($sources['parent'], 'S.startPolling(')
        && str_contains($sources['parent'], 'S.api.get("myWard", "")')
        && str_contains($sources['parent_api'], 'parent_student_relationships'),
    'all workflow dashboards expose manual refresh controls' =>
        str_contains($sources['hod'], 'hod-refresh-workflow')
        && str_contains($sources['warden'], 'refresh-admissions')
        && str_contains($sources['vc'], 'vc-refresh-dashboard')
        && str_contains($sources['parent'], 'parent-refresh-dashboard'),
];

$failures = 0;
foreach ($checks as $name => $passed) {
    printf("%-4s %s\n", $passed ? 'PASS' : 'FAIL', $name);
    if (!$passed) {
        $failures++;
    }
}

printf("\n%d checks, %d failed\n", count($checks), $failures);
exit($failures === 0 ? 0 : 1);
