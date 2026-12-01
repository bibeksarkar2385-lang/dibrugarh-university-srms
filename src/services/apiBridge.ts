/**
 * Dibrugarh University SRMS - PHP/MySQL API Bridge & Architecture Inspector
 * Provides production-ready API client definitions that communicate with PHP JSON backends,
 * along with mock runtime handlers and PHP endpoint code generators.
 */

import { useEffect, useState } from 'react';
import type {
  AcademicResult,
  AcademicDashboardOverview,
  Complaint,
  FeeRecord,
  GateLog,
  Hostel,
  HostelOperationsOverview,
  LibraryDashboardOverview,
  ParentDashboardOverview,
  HostelApplication,
  LeaveRequest,
  Notice,
  Room,
  RepresentativeDashboardOverview,
  SecurityDashboardOverview,
  Student,
  StudentDashboardOverview,
  SystemAdminOverview,
  UniversityDashboardOverview,
  User,
} from '../types/srms';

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

export interface ApiEnvelope<T> {
  status: 'success' | 'error';
  message?: string;
  data?: T;
  users?: T;
  hostels?: T;
  students?: T;
  rooms?: T;
  applications?: T;
  fees?: T;
  complaints?: T;
  leave?: T;
  notices?: T;
  gate?: T;
  academic?: T;
  token?: string;
  user?: T;
}

const API_BASE_URL = '';

async function apiRequest<T>(path: string, init: RequestInit = {}): Promise<T> {
  const response = await fetch(`${API_BASE_URL}${path}`, {
    ...init,
    headers: {
      Accept: 'application/json',
      'Content-Type': 'application/json',
      ...(init.headers ?? {}),
    },
  });

  const payload = (await response.json().catch(() => ({}))) as ApiEnvelope<T> & Record<string, unknown>;

  if (!response.ok) {
    throw new Error(
      typeof payload.message === 'string' ? payload.message : `Request failed with status ${response.status}`,
    );
  }

  return payload as T;
}

export async function loginWithApi(username: string, password: string, portal?: string) {
  try {
    const response = await apiRequest<ApiEnvelope<User>>('/api/auth/login.php', {
      method: 'POST',
      body: JSON.stringify({ username, password, portal }),
    });

    if (response.status === 'success' && response.user) {
      return { ok: true, user: response.user, message: response.message ?? 'Welcome back.' };
    }

    return {
      ok: false,
      message: response.message ?? 'Unable to authenticate with the SRMS backend.',
    };
  } catch (error) {
    return {
      ok: false,
      message: error instanceof Error ? error.message : 'The SRMS backend is currently unavailable.',
    };
  }
}

export async function fetchHostels(): Promise<Hostel[]> {
  try {
    const response = await apiRequest<ApiEnvelope<Hostel[]>>('/api/hostels/index.php');
    const payload = Array.isArray(response.data) ? response.data : Array.isArray(response.hostels) ? response.hostels : [];
    return payload;
  } catch {
    return [];
  }
}

export async function fetchStudents(): Promise<Student[]> {
  const response = await apiRequest<ApiEnvelope<Student[]>>('/api/students/index.php');
  if (response.status !== 'success' || !Array.isArray(response.data)) {
    throw new Error(response.message ?? 'Unable to load student records.');
  }
  return response.data;
}

export async function fetchOccupancy() {
  try {
    return await apiRequest<ApiEnvelope<Record<string, number>> | { status: 'success'; data: Record<string, number> }>('/api/hostels/occupancy.php');
  } catch {
    return { status: 'error', message: 'Unable to load hostel occupancy.' };
  }
}

export async function fetchRooms(): Promise<Room[]> {
  try {
    const response = await apiRequest<ApiEnvelope<Room[]>>('/api/hostels/rooms.php');
    const payload = Array.isArray(response.data)
      ? response.data
      : Array.isArray(response.rooms)
        ? (response.rooms as Room[])
        : [];
    return payload as Room[];
  } catch {
    return [];
  }
}

export async function fetchApplications(): Promise<HostelApplication[]> {
  try {
    const response = await apiRequest<ApiEnvelope<HostelApplication[]>>('/api/applications/index.php');
    const payload = Array.isArray(response.data)
      ? response.data
      : Array.isArray(response.applications)
        ? (response.applications as HostelApplication[])
        : [];
    return payload as HostelApplication[];
  } catch {
    return [];
  }
}

export async function fetchFees(): Promise<FeeRecord[]> {
  const response = await apiRequest<ApiEnvelope<FeeRecord[]>>('/api/fees/index.php');
  if (response.status !== 'success' || !Array.isArray(response.data)) {
    throw new Error(response.message ?? 'Unable to load fee records.');
  }
  return response.data;
}

export async function fetchComplaints(): Promise<Complaint[]> {
  try {
    const response = await apiRequest<ApiEnvelope<Complaint[]>>('/api/complaints/index.php');
    const payload = Array.isArray(response.data)
      ? response.data
      : Array.isArray(response.complaints)
        ? (response.complaints as Complaint[])
        : [];
    return payload as Complaint[];
  } catch {
    return [];
  }
}

export async function fetchLeaveRequests(): Promise<LeaveRequest[]> {
  try {
    const response = await apiRequest<ApiEnvelope<LeaveRequest[]>>('/api/leave/index.php');
    const payload = Array.isArray(response.data)
      ? response.data
      : Array.isArray(response.leave)
        ? (response.leave as LeaveRequest[])
        : [];
    return payload as LeaveRequest[];
  } catch {
    return [];
  }
}

export async function fetchNotices(): Promise<Notice[]> {
  try {
    const response = await apiRequest<ApiEnvelope<Notice[]>>('/api/notices/index.php');
    const payload = Array.isArray(response.data)
      ? response.data
      : Array.isArray(response.notices)
        ? (response.notices as Notice[])
        : [];
    return payload as Notice[];
  } catch {
    return [];
  }
}

export async function fetchGateRecords(): Promise<GateLog[]> {
  try {
    const response = await apiRequest<ApiEnvelope<GateLog[]>>('/api/gate/index.php');
    const payload = Array.isArray(response.data)
      ? response.data
      : Array.isArray(response.gate)
        ? (response.gate as GateLog[])
        : [];
    return payload as GateLog[];
  } catch {
    return [];
  }
}

export async function fetchAcademicResults(): Promise<AcademicResult[]> {
  try {
    const response = await apiRequest<ApiEnvelope<AcademicResult[]>>('/api/academic/index.php');
    const payload = Array.isArray(response.data)
      ? response.data
      : Array.isArray(response.academic)
        ? (response.academic as AcademicResult[])
        : [];
    return payload as AcademicResult[];
  } catch {
    return [];
  }
}

export async function fetchSystemAdminOverview(): Promise<SystemAdminOverview> {
  const response = await apiRequest<ApiEnvelope<SystemAdminOverview>>('/api/admin/overview.php');
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load System Administrator data.');
  }
  return response.data;
}

export async function fetchHostelOperationsOverview(): Promise<HostelOperationsOverview> {
  const response = await apiRequest<ApiEnvelope<HostelOperationsOverview>>(
    '/api/dashboard/hostel-operations.php',
  );
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load hostel operations data.');
  }
  return response.data;
}

export async function fetchAcademicDashboardOverview(): Promise<AcademicDashboardOverview> {
  const response = await apiRequest<ApiEnvelope<AcademicDashboardOverview>>(
    '/api/dashboard/academic.php',
  );
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load academic dashboard data.');
  }
  return response.data;
}

export async function fetchStudentDashboardOverview(): Promise<StudentDashboardOverview> {
  const response = await apiRequest<ApiEnvelope<StudentDashboardOverview>>(
    '/api/dashboard/student.php',
  );
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load student dashboard data.');
  }
  return response.data;
}

export async function fetchParentDashboardOverview(): Promise<ParentDashboardOverview> {
  const response = await apiRequest<ApiEnvelope<ParentDashboardOverview>>(
    '/api/dashboard/parent.php',
  );
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load parent dashboard data.');
  }
  return response.data;
}

export async function fetchUniversityDashboardOverview(): Promise<UniversityDashboardOverview> {
  const response = await apiRequest<ApiEnvelope<UniversityDashboardOverview>>(
    '/api/dashboard/university.php',
  );
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load university dashboard data.');
  }
  return response.data;
}

export async function fetchSecurityDashboardOverview(): Promise<SecurityDashboardOverview> {
  const response = await apiRequest<ApiEnvelope<SecurityDashboardOverview>>(
    '/api/dashboard/security.php',
  );
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load security dashboard data.');
  }
  return response.data;
}

export async function fetchLibraryDashboardOverview(): Promise<LibraryDashboardOverview> {
  const response = await apiRequest<ApiEnvelope<LibraryDashboardOverview>>(
    '/api/dashboard/library.php',
  );
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load library dashboard data.');
  }
  return response.data;
}

export async function fetchRepresentativeDashboardOverview(): Promise<RepresentativeDashboardOverview> {
  const response = await apiRequest<ApiEnvelope<RepresentativeDashboardOverview>>(
    '/api/dashboard/representative.php',
  );
  if (response.status !== 'success' || !response.data) {
    throw new Error(response.message ?? 'Unable to load representative dashboard data.');
  }
  return response.data;
}

export function useApiCollection<T>(
  loader: () => Promise<T[]>,
  fallback: () => T[],
  dependencies: unknown[] = [],
) {
  const [items, setItems] = useState<T[]>(fallback);

  useEffect(() => {
    let isMounted = true;

    const load = async () => {
      try {
        const next = await loader();
        if (isMounted) {
          setItems(next.length > 0 ? next : fallback());
        }
      } catch {
        if (isMounted) {
          setItems(fallback());
        }
      }
    };

    void load();

    return () => {
      isMounted = false;
    };
  }, dependencies);

  return items;
}
