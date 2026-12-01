<?php

/**
 * SRMS – 14 Role Demonstration Accounts Provisioning
 * Creates local demonstration accounts for all 14 university portals.
 * Generates unique initial passwords and sets must_change_password = 1.
 */

declare(strict_types=1);

// CLI-only: administrative scripts must never run from a web request
// (php -S router, Apache/nginx, or require() from another script over HTTP).
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../config/database.php';

function generateSecurePassword(int $length = 16): string
{
    $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()-_=+';
    $password = '';
    $max = strlen($chars) - 1;
    for ($i = 0; $i < $length; $i++) {
        $password .= $chars[random_int(0, $max)];
    }
    return $password;
}

try {
    $pdo = getDatabaseConnection();

    $demoRoles = [
        ['email' => 'vc@dibru.ac.in',              'portal' => 'VICE_CHANCELLOR',         'name' => 'Prof. J. Hazarika (Vice-Chancellor)'],
        ['email' => 'registrar@dibru.ac.in',       'portal' => 'REGISTRAR',                'name' => 'Dr. P. Sonowal (Registrar)'],
        ['email' => 'chiefwarden@dibru.ac.in',      'portal' => 'CHIEF_WARDEN',            'name' => 'Dr. K. Deka (Chief Warden)'],
        ['email' => 'associatewarden@dibru.ac.in', 'portal' => 'ASSOCIATE_CHIEF_WARDEN',   'name' => 'Dr. R. Saikia (Assoc. Chief Warden)'],
        ['email' => 'warden@dibru.ac.in',          'portal' => 'HOSTEL_WARDEN',           'name' => 'Dr. Debasish Sharma (Warden PNGB)'],
        ['email' => 'prefect@dibru.ac.in',         'portal' => 'PREFECT',                 'name' => 'Arjun Das (Student Prefect)'],
        ['email' => 'floorsecretary@dibru.ac.in',  'portal' => 'FLOOR_SECRETARY',         'name' => 'Rahul Sharma (Floor Secretary)'],
        ['email' => 'student.demo@dibru.ac.in',    'portal' => 'STUDENT',                 'name' => 'Arjun Das (Resident Student)'],
        ['email' => 'parent.demo@dibru.ac.in',     'portal' => 'PARENT',                  'name' => 'Mr. B. K. Das (Parent/Guardian)'],
        ['email' => 'security@dibru.ac.in',        'portal' => 'SECURITY_GUARD',          'name' => 'B. Bora (Main Gate Security)'],
        ['email' => 'librarystaff@dibru.ac.in',    'portal' => 'LIBRARY_STAFF',           'name' => 'M. Dutta (Central Library Staff)'],
        ['email' => 'faculty.demo@dibru.ac.in',    'portal' => 'FACULTY',                 'name' => 'Dr. A. Baruah (Faculty Computer Science)'],
        ['email' => 'hod.demo@dibru.ac.in',        'portal' => 'HOD',                     'name' => 'Prof. S. Borah (HOD Computer Science)'],
        ['email' => 'admin@dibru.ac.in',           'portal' => 'SYSTEM_ADMIN',            'name' => 'Campus IT System Administrator'],
    ];

    $rolesStmt = $pdo->query('SELECT role_id, role_name FROM roles');
    $rolesMap = [];
    foreach ($rolesStmt->fetchAll() as $row) {
        $rolesMap[$row['role_name']] = (int) $row['role_id'];
    }

    $credentials = [];

    $pdo->beginTransaction();

    foreach ($demoRoles as $item) {
        $email = strtolower($item['email']);
        $portal = $item['portal'];
        $roleId = $rolesMap[$portal] ?? null;

        if (!$roleId) {
            throw new RuntimeException("Role {$portal} not found in database.");
        }

        // Check if user already exists
        $userCheck = $pdo->prepare('SELECT user_id FROM users WHERE email = :email LIMIT 1');
        $userCheck->execute([':email' => $email]);
        $existingUser = $userCheck->fetch(PDO::FETCH_ASSOC);

        if ($existingUser) {
            $userId = (int) $existingUser['user_id'];
            echo "User already exists: {$email} (User ID: {$userId})" . PHP_EOL;

            // Ensure role assignment exists
            $assignCheck = $pdo->prepare('SELECT 1 FROM user_roles WHERE user_id = :user_id AND role_id = :role_id');
            $assignCheck->execute([':user_id' => $userId, ':role_id' => $roleId]);
            if (!$assignCheck->fetch()) {
                $roleInsert = $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)');
                $roleInsert->execute([':user_id' => $userId, ':role_id' => $roleId]);
            }
            continue;
        }

        // Generate unique initial password
        $plainPassword = generateSecurePassword(16);
        $hash = password_hash($plainPassword, PASSWORD_DEFAULT);

        // Insert new user
        $insert = $pdo->prepare(
            'INSERT INTO users (username, password_hash, email, is_active, must_change_password)
             VALUES (:username, :password_hash, :email, 1, 1)'
        );
        $insert->execute([
            ':username' => $email,
            ':password_hash' => $hash,
            ':email' => $email,
        ]);
        $userId = (int) $pdo->lastInsertId();

        // Assign role
        $roleInsert = $pdo->prepare('INSERT INTO user_roles (user_id, role_id) VALUES (:user_id, :role_id)');
        $roleInsert->execute([':user_id' => $userId, ':role_id' => $roleId]);

        // Role-specific relational linkage
        if ($portal === 'HOSTEL_WARDEN') {
            // Check if staff profile exists
            $spCheck = $pdo->prepare('SELECT staff_id FROM staff_profiles WHERE email = :email LIMIT 1');
            $spCheck->execute([':email' => $email]);
            $staff = $spCheck->fetch(PDO::FETCH_ASSOC);
            if (!$staff) {
                $spInsert = $pdo->prepare(
                    'INSERT INTO staff_profiles (user_id, employee_code, first_name, last_name, email, designation, joining_date, status)
                     VALUES (:user_id, :emp_code, :first_name, :last_name, :email, :designation, CURRENT_DATE, "ACTIVE")'
                );
                $spInsert->execute([
                    ':user_id' => $userId,
                    ':emp_code' => 'EMP-WARDEN01',
                    ':first_name' => 'Debasish',
                    ':last_name' => 'Sharma',
                    ':email' => $email,
                    ':designation' => 'Hostel Warden (PNGB)',
                ]);
                $staffId = (int) $pdo->lastInsertId();

                // Assign to Hostel 1 (Padmanath Gohain Baruah Boys Hostel)
                $waInsert = $pdo->prepare(
                    'INSERT INTO warden_assignments (staff_id, hostel_id, assignment_type, start_date, status)
                     VALUES (:staff_id, 1, "WARDEN", CURRENT_DATE, "ACTIVE")'
                );
                $waInsert->execute([':staff_id' => $staffId]);
            }
        } elseif ($portal === 'ASSOCIATE_CHIEF_WARDEN') {
            $spCheck = $pdo->prepare('SELECT staff_id FROM staff_profiles WHERE email = :email LIMIT 1');
            $spCheck->execute([':email' => $email]);
            $staff = $spCheck->fetch(PDO::FETCH_ASSOC);
            if (!$staff) {
                $spInsert = $pdo->prepare(
                    'INSERT INTO staff_profiles (user_id, employee_code, first_name, last_name, email, designation, joining_date, status)
                     VALUES (:user_id, :emp_code, :first_name, :last_name, :email, :designation, CURRENT_DATE, "ACTIVE")'
                );
                $spInsert->execute([
                    ':user_id' => $userId,
                    ':emp_code' => 'EMP-ACW01',
                    ':first_name' => 'Ratul',
                    ':last_name' => 'Saikia',
                    ':email' => $email,
                    ':designation' => 'Associate Chief Warden',
                ]);
                $staffId = (int) $pdo->lastInsertId();

                $waInsert = $pdo->prepare(
                    'INSERT INTO warden_assignments (staff_id, hostel_id, assignment_type, start_date, status)
                     VALUES (:staff_id, 1, "ASSISTANT_WARDEN", CURRENT_DATE, "ACTIVE")'
                );
                $waInsert->execute([':staff_id' => $staffId]);
            }
        } elseif ($portal === 'STUDENT') {
            // Link user_id to student_id = 1 if not linked
            $stuCheck = $pdo->query('SELECT student_id, user_id FROM students WHERE student_id = 1')->fetch();
            if ($stuCheck && empty($stuCheck['user_id'])) {
                $stuUpdate = $pdo->prepare('UPDATE students SET user_id = :user_id WHERE student_id = 1');
                $stuUpdate->execute([':user_id' => $userId]);
            }
        }

        $credentials[] = [
            'user_id' => $userId,
            'email' => $email,
            'portal' => $portal,
            'name' => $item['name'],
            'initial_password' => $plainPassword,
            'must_change_password' => true,
            'created_at' => date(DATE_ATOM),
        ];

        echo "Created: {$email} ({$portal}) -> Password generated." . PHP_EOL;
    }

    $pdo->commit();

    // Persist credentials report securely
    $credFile = __DIR__ . '/../../database/backups/demo_provisioning_credentials.json';
    file_put_contents($credFile, json_encode($credentials, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
    echo PHP_EOL . "Demonstration accounts successfully provisioned." . PHP_EOL;
    echo "Saved credentials report to: {$credFile}" . PHP_EOL;

} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Provisioning error: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
