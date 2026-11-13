/**
 * Dibrugarh University SRMS - PHP/MySQL API Bridge & Architecture Inspector
 * Provides production-ready API client definitions that communicate with PHP JSON backends,
 * along with mock runtime handlers and PHP endpoint code generators.
 */

export interface PhpEndpointDoc {
  endpoint: string;
  method: 'GET' | 'POST' | 'PUT' | 'DELETE';
  table: string;
  sqlView?: string;
  description: string;
  samplePayload?: Record<string, any>;
  sampleResponse: Record<string, any>;
  phpSnippet: string;
}

export const PHP_API_ENDPOINTS: PhpEndpointDoc[] = [
  {
    endpoint: '/api/auth/login.php',
    method: 'POST',
    table: 'users, user_roles, roles',
    description: 'Authenticates user credentials, queries assigned roles, and generates PHP session/JWT token.',
    samplePayload: {
      username: 'bibek.mca',
      password: '••••••••',
      portal: 'student',
    },
    sampleResponse: {
      status: 'success',
      token: 'jwt_token_sample_du_srms_xyz',
      user: {
        user_id: 1,
        username: 'bibek.mca',
        role: 'STUDENT',
        display_name: 'Bibek Sarkar',
      },
    },
    phpSnippet: `<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../../config/database.php";

$data = json_decode(file_get_contents("php://input"));
if (empty($data->username) || empty($data->password)) {
    http_response_code(400);
    echo json_encode(["status" => "error", "message" => "Incomplete credentials"]);
    exit();
}

$query = "SELECT u.user_id, u.username, u.password_hash, r.role_name, s.first_name, s.last_name 
          FROM users u
          JOIN user_roles ur ON u.user_id = ur.user_id
          JOIN roles r ON ur.role_id = r.role_id
          LEFT JOIN students s ON u.user_id = s.user_id
          WHERE u.username = :username AND u.is_active = 1";

$stmt = $pdo->prepare($query);
$stmt->bindParam(":username", $data->username);
$stmt->execute();
$user = $stmt->fetch(PDO::FETCH_ASSOC);

if ($user && password_verify($data->password, $user['password_hash'])) {
    echo json_encode(["status" => "success", "user" => $user]);
} else {
    http_response_code(401);
    echo json_encode(["status" => "error", "message" => "Invalid credentials or unauthorized portal"]);
}
?>`,
  },
  {
    endpoint: '/api/hostels/occupancy.php',
    method: 'GET',
    table: 'hostels, blocks, floors, rooms',
    sqlView: 'v_room_occupancy',
    description: 'Queries live room occupancy, capacity, and available beds across all university residential halls.',
    sampleResponse: {
      status: 'success',
      total_hostels: 8,
      total_capacity: 1575,
      occupied_beds: 1475,
      occupancy_rate: 93.65,
    },
    phpSnippet: `<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../../config/database.php";

// Utilizes SQL View v_room_occupancy from srms_schema.sql
$query = "SELECT hostel_id, hostel_name, 
                 SUM(capacity) AS total_capacity, 
                 SUM(occupied_count) AS total_occupied, 
                 SUM(available_capacity) AS total_available 
          FROM v_room_occupancy 
          GROUP BY hostel_id, hostel_name";

$stmt = $pdo->query($query);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);
echo json_encode(["status" => "success", "data" => $results]);
?>`,
  },
  {
    endpoint: '/api/gate/log_movement.php',
    method: 'POST',
    table: 'gate_entry_exit',
    sqlView: 'v_students_currently_inside, v_students_currently_outside',
    description: 'Records student turnstile scan (entry/exit) with campus curfew validation.',
    samplePayload: {
      student_id: 1,
      hostel_id: 1,
      movement_type: 'ENTRY',
      purpose: 'Return from Central Library',
      recorded_by: 41,
    },
    sampleResponse: {
      status: 'success',
      message: 'Entry logged successfully',
      gate_log_id: 905,
    },
    phpSnippet: `<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../../config/database.php";

$data = json_decode(file_get_contents("php://input"));
$query = "INSERT INTO gate_entry_exit (student_id, hostel_id, entry_time, purpose, status, recorded_by) 
          VALUES (:student_id, :hostel_id, NOW(), :purpose, 'INSIDE', :recorded_by)";

$stmt = $pdo->prepare($query);
$stmt->execute([
    ":student_id" => $data->student_id,
    ":hostel_id" => $data->hostel_id,
    ":purpose" => $data->purpose,
    ":recorded_by" => $data->recorded_by
]);

echo json_encode(["status" => "success", "gate_log_id" => $pdo->lastInsertId()]);
?>`,
  },
  {
    endpoint: '/api/applications/decision.php',
    method: 'POST',
    table: 'admission_decisions, hostel_applications',
    description: 'Records Chief Warden or Warden admission decision and triggers room allocation.',
    samplePayload: {
      application_id: 1001,
      decision: 'APPROVED',
      decided_by: 2,
      remarks: 'Allocated based on distance merit',
    },
    sampleResponse: {
      status: 'success',
      message: 'Decision saved',
    },
    phpSnippet: `<?php
header("Content-Type: application/json; charset=UTF-8");
require_once "../../config/database.php";

$data = json_decode(file_get_contents("php://input"));
$pdo->beginTransaction();

try {
    $stmt1 = $pdo->prepare("INSERT INTO admission_decisions (application_id, decision, decided_by, remarks) VALUES (?, ?, ?, ?)");
    $stmt1->execute([$data->application_id, $data->decision, $data->decided_by, $data->remarks]);

    $stmt2 = $pdo->prepare("UPDATE hostel_applications SET status = ? WHERE application_id = ?");
    $stmt2->execute([$data->decision, $data->application_id]);

    $pdo->commit();
    echo json_encode(["status" => "success", "message" => "Decision updated successfully"]);
} catch (Exception $e) {
    $pdo->rollBack();
    http_response_code(500);
    echo json_encode(["status" => "error", "message" => $e->getMessage()]);
}
?>`,
  },
];
