/**
 * Dibrugarh University Student Residential Management System (SRMS)
 * Type definitions precisely matching srms_schema_8a55809f.sql
 */

export type RoleType =
  | 'VICE_CHANCELLOR'
  | 'REGISTRAR'
  | 'CHIEF_WARDEN'
  | 'WARDEN'
  | 'HOSTEL_ADMIN'
  | 'PREFECT'
  | 'FLOOR_SECRETARY'
  | 'STUDENT'
  | 'PARENT'
  | 'SECURITY_GUARD'
  | 'LIBRARY_STAFF'
  | 'FACULTY'
  | 'HOD'
  | 'SYSTEM_ADMIN';

export type PortalId =
  | 'university-authority'
  | 'chief-warden'
  | 'hostel-administration'
  | 'representatives'
  | 'student'
  | 'parent'
  | 'security'
  | 'library'
  | 'academic'
  | 'system-administrator';

export interface User {
  user_id: number;
  username: string;
  email: string;
  is_active: boolean;
  role: RoleType;
  display_name: string;
  avatar_url?: string;
  assigned_hostel_id?: number;
  assigned_floor_id?: number;
}

export interface Hostel {
  hostel_id: number;
  hostel_code: string;
  hostel_name: string;
  hostel_type: 'BOYS' | 'GIRLS' | 'MIXED';
  address: string;
  description: string;
  total_capacity: number;
  status: 'ACTIVE' | 'INACTIVE' | 'MAINTENANCE';
  warden_name?: string;
  current_occupancy?: number;
}

export interface Block {
  block_id: number;
  hostel_id: number;
  block_code: string;
  block_name: string;
  description?: string;
  status: 'ACTIVE' | 'INACTIVE' | 'MAINTENANCE';
}

export interface Floor {
  floor_id: number;
  block_id: number;
  floor_number: number;
  floor_name: string;
  description?: string;
  status: 'ACTIVE' | 'INACTIVE' | 'MAINTENANCE';
}

export interface Room {
  room_id: number;
  floor_id: number;
  room_number: string;
  room_type: 'SINGLE' | 'DOUBLE' | 'TRIPLE' | 'OTHER';
  capacity: number;
  occupied: number;
  description?: string;
  status: 'AVAILABLE' | 'FULL' | 'MAINTENANCE' | 'INACTIVE';
  hostel_name?: string;
  block_name?: string;
  floor_name?: string;
}

export interface Student {
  student_id: number;
  user_id?: number;
  registration_no: string;
  roll_no: string;
  program_id: number;
  program_name: string;
  department_name: string;
  first_name: string;
  middle_name?: string;
  last_name: string;
  date_of_birth: string;
  gender: 'MALE' | 'FEMALE' | 'OTHER';
  phone: string;
  email: string;
  admission_date: string;
  student_status: 'ACTIVE' | 'GRADUATED' | 'SUSPENDED' | 'WITHDRAWN';
  residential_status?: 'HOSTELLER' | 'NON_HOSTELLER';
  hostel_id?: number;
  hostel_name?: string;
  room_number?: string;
  cgpa?: number;
  sgpa?: number;
  academic_session?: string;
  profile_verified?: boolean;
  account_is_active?: boolean | null;
}

export interface StudentProfileDetails {
  student_id: number;
  permanent_address: string;
  correspondence_address: string;
  emergency_contact_name: string;
  emergency_contact_relationship: string;
  emergency_contact_phone: string;
  blood_group: string;
  profile_verified: boolean;
  verified_by?: number;
  verified_at?: string;
}

export interface HostelApplication {
  application_id: number;
  student_id: number;
  student_name: string;
  registration_no: string;
  preferred_hostel_id: number;
  preferred_hostel_name: string;
  application_date: string;
  reason: string;
  status: 'PENDING' | 'APPROVED' | 'REJECTED' | 'CANCELLED';
  remarks?: string;
  distance_from_home_km?: number;
  academic_score?: number;
}

export interface RoomAllocation {
  allocation_id: number;
  student_id: number;
  student_name: string;
  registration_no: string;
  hostel_id: number;
  hostel_name: string;
  block_id: number;
  block_name: string;
  floor_id: number;
  floor_name: string;
  room_id: number;
  room_number: string;
  application_id?: number;
  allocation_start_date: string;
  allocation_end_date?: string;
  allocation_status: 'ACTIVE' | 'ENDED' | 'CANCELLED';
  allocation_reason?: string;
  remarks?: string;
  allocated_by: number;
}

export interface HostelAttendance {
  attendance_id: number;
  student_id: number;
  student_name: string;
  registration_no: string;
  hostel_id: number;
  hostel_name: string;
  room_number: string;
  attendance_date: string;
  check_in_time?: string;
  check_out_time?: string;
  attendance_status: 'PRESENT' | 'ABSENT' | 'LATE' | 'ON_LEAVE';
  remarks?: string;
  recorded_by?: number;
}

export interface FeeRecord {
  fee_id: number;
  student_id: number;
  student_name: string;
  registration_no: string;
  fee_type: 'HOSTEL_FEE' | 'MESS_FEE' | 'SECURITY_DEPOSIT' | 'OTHER';
  academic_year: string | null;
  description: string | null;
  amount: number;
  paid_amount: number;
  due_date: string | null;
  status: 'PENDING' | 'PARTIAL' | 'PAID' | 'CANCELLED';
}

export interface Payment {
  payment_id: number;
  fee_id: number;
  student_id: number;
  amount: number;
  payment_date: string;
  payment_method: 'CASH' | 'UPI' | 'CARD' | 'BANK_TRANSFER' | 'ONLINE';
  transaction_reference: string;
  status: 'SUCCESS' | 'FAILED' | 'REFUNDED';
  receipt_number?: string;
  remarks?: string;
}

export interface Complaint {
  complaint_id: number;
  student_id: number;
  student_name: string;
  hostel_id: number;
  hostel_name: string;
  room_number: string;
  complaint_type: 'ELECTRICAL' | 'FOOD' | 'WATER' | 'HYGIENE' | 'OTHER';
  subject: string;
  description: string;
  complaint_date: string;
  status: 'OPEN' | 'ASSIGNED' | 'IN_PROGRESS' | 'RESOLVED' | 'CLOSED' | 'REJECTED';
  assigned_to?: string;
  resolved_by?: string;
  resolved_at?: string;
  resolution_remarks?: string;
}

export interface LeaveRequest {
  leave_id: number;
  student_id: number;
  student_name: string;
  registration_no: string;
  hostel_name: string;
  room_number: string;
  start_date: string;
  end_date: string;
  reason: string;
  application_date: string;
  status: 'PENDING' | 'APPROVED' | 'REJECTED' | 'CANCELLED';
  approved_by?: string;
  approval_date?: string;
  remarks?: string;
  parent_contact?: string;
}

export interface GateLog {
  gate_log_id: number;
  student_id: number;
  student_name: string;
  registration_no: string;
  hostel_id: number;
  hostel_name: string;
  room_number: string;
  entry_time?: string;
  exit_time?: string;
  purpose: string;
  status: 'INSIDE' | 'OUTSIDE' | 'COMPLETED';
  recorded_by?: string;
  remarks?: string;
}

export interface LibraryVisitLog {
  visit_id: number;
  student_id: number;
  student_name: string;
  registration_no: string;
  department_name: string;
  entry_time: string;
  exit_time?: string;
  entry_method: 'QR' | 'BARCODE' | 'MANUAL' | 'CARD';
  exit_method?: 'QR' | 'BARCODE' | 'MANUAL' | 'CARD';
  visit_status: 'INSIDE' | 'COMPLETED' | 'FLAGGED';
  duration_minutes?: number;
  remarks?: string;
}

export interface Notice {
  notice_id: number;
  title: string;
  content: string;
  notice_type: 'GENERAL' | 'HOSTEL' | 'ACADEMIC' | 'FEE' | 'SECURITY' | 'EMERGENCY';
  created_by_name: string;
  publish_date: string;
  expiry_date?: string;
  status: 'DRAFT' | 'PUBLISHED' | 'EXPIRED' | 'ARCHIVED';
  target_audience?: string;
}

export interface NotificationItem {
  notification_id: number;
  user_id: number;
  notice_id?: number;
  title: string;
  message: string;
  notification_type: string;
  is_read: boolean;
  created_at: string;
}

export interface AcademicResult {
  result_id: number;
  student_id: number;
  semester_number: number;
  academic_year: string;
  sgpa: number;
  cgpa: number;
  result_status: 'PASS' | 'FAIL' | 'PROMOTED' | 'WITHHELD';
  remarks?: string;
}

export interface NcDcRecord {
  record_id: number;
  student_id: number;
  student_name: string;
  registration_no: string;
  record_type: 'NC' | 'DC'; // Non-Collegiate (attendance shortage) or Disciplinary Committee
  effective_date: string;
  academic_session: string;
  reason: string;
  reference_number: string;
  status: 'ACTIVE' | 'REVOKED' | 'EXPIRED';
  issued_by_name: string;
  resolution_remarks?: string;
}

export interface AuditLog {
  audit_id: number;
  user_name: string;
  role: string;
  action: string;
  module: string;
  table_name: string;
  record_id: number;
  details: string;
  ip_address: string;
  created_at: string;
}

export interface GuardAssignment {
  assignment_id: number;
  guard_name: string;
  guard_code: string;
  hostel_name: string;
  assignment_date: string;
  shift: '05:00-13:00' | '13:00-21:00' | '21:00-05:00';
  status: 'SCHEDULED' | 'COMPLETED' | 'CANCELLED';
  phone: string;
}

export interface SystemAdminOverview {
  summary: {
    total_users: number;
    active_accounts: number;
    inactive_accounts: number;
    total_roles: number;
    total_departments: number;
    active_hostel_boarders: number;
  };
  role_distribution: Array<{ role_name: string; user_count: number }>;
  registration_trend: Array<{ month: string; count: number }>;
  activity_by_module: Array<{ module: string; activity_count: number }>;
  recent_activity: Array<{
    audit_id: number;
    action: string;
    module: string;
    table_name: string | null;
    record_id: number | null;
    ip_address: string | null;
    created_at: string;
    username: string | null;
    roles: string | null;
  }>;
  system: {
    database_name: string;
    mysql_version: string;
    session_active: boolean;
  };
  generated_at: string;
}

export interface HostelOperationsOverview {
  summary: {
    total_hostels: number;
    total_boarders: number;
    occupied_rooms: number;
    available_rooms: number;
    pending_applications: number;
    active_complaints: number;
  };
  hostels: Array<{
    hostel_id: number;
    hostel_code: string;
    hostel_name: string;
    hostel_type: 'BOYS' | 'GIRLS' | 'MIXED';
    total_capacity: number;
    status: 'ACTIVE' | 'INACTIVE' | 'MAINTENANCE';
    total_rooms: number;
    occupied_rooms: number;
    available_rooms: number;
    current_occupancy: number;
    warden_name: string | null;
  }>;
  pending_applications: Array<{
    application_id: number;
    student_id: number;
    registration_no: string;
    student_name: string;
    preferred_hostel_id: number;
    preferred_hostel_name: string | null;
    application_date: string;
    reason: string | null;
    status: 'PENDING';
  }>;
  active_complaints: Array<{
    complaint_id: number;
    student_id: number;
    registration_no: string;
    student_name: string;
    hostel_id: number;
    hostel_name: string;
    complaint_type: string;
    subject: string;
    description: string;
    complaint_date: string;
    status: string;
  }>;
  application_trend: Array<{ month: string; count: number }>;
  complaint_statuses: Array<{ status: string; complaint_count: number }>;
  today_attendance: Array<{ attendance_status: string; student_count: number }>;
  recent_allocations: Array<{
    allocation_id: number;
    student_id: number;
    registration_no: string;
    student_name: string;
    hostel_id: number;
    hostel_name: string;
    room_number: string;
    allocation_start_date: string;
  }>;
  scope: 'university' | 'assigned_hostels';
  generated_at: string;
}

export interface AcademicDashboardOverview {
  summary: {
    total_students: number;
    active_students: number;
    total_results: number;
    average_sgpa: number | null;
    pass_rate: number | null;
    attendance_rate_30_days: number | null;
    attendance_records_30_days: number;
    active_nc_dc_records: number;
  };
  departments: Array<{
    department_id: number;
    department_name: string;
    active_students: number;
    average_sgpa: number | null;
  }>;
  recent_semesters: Array<{
    semester_id: number;
    academic_year: string;
    semester_number: number;
    result_count: number;
    average_sgpa: number | null;
    pass_rate: number | null;
  }>;
  scope: 'university-wide';
  generated_at: string;
}

export interface StudentDashboardOverview {
  student: {
    student_id: number;
    registration_no: string;
    roll_no: string | null;
    first_name: string;
    middle_name: string | null;
    last_name: string | null;
    student_status: Student['student_status'];
    program_name: string;
    department_name: string;
    profile_verified: boolean;
    hostel_name: string | null;
    block_name: string | null;
    room_number: string | null;
    sgpa: number | null;
    cgpa: number | null;
    semester_number: number | null;
    academic_year: string | null;
  };
  summary: {
    invoice_count: number;
    invoiced_amount: number;
    outstanding_amount: number;
    hostel_attendance_rate_30_days: number | null;
    hostel_attendance_sessions_30_days: number;
    current_gate_status: string | null;
    gate_last_recorded_at: string | null;
    gate_purpose: string | null;
    library_minutes_30_days: number;
    pending_leave_requests: number;
    active_complaints: number;
  };
  recent_leaves: Array<{
    leave_id: number;
    start_date: string;
    end_date: string;
    status: LeaveRequest['status'];
    reason: string;
    remarks: string | null;
  }>;
  recent_complaints: Array<{
    complaint_id: number;
    subject: string;
    complaint_type: Complaint['complaint_type'];
    status: Complaint['status'];
    complaint_date: string;
    resolution_remarks: string | null;
  }>;
  generated_at: string;
}

export interface ParentDashboardOverview {
  parent_name: string;
  students: Array<{
    student_id: number;
    registration_no: string;
    roll_no: string | null;
    first_name: string;
    middle_name: string | null;
    last_name: string | null;
    student_status: Student['student_status'];
    program_name: string;
    department_name: string;
    hostel_name: string | null;
    block_name: string | null;
    room_number: string | null;
    sgpa: number | null;
    cgpa: number | null;
    semester_number: number | null;
    academic_year: string | null;
    hostel_attendance_rate_30_days: number | null;
    hostel_attendance_sessions_30_days: number;
    outstanding_amount: number;
    current_gate_status: string | null;
    pending_leave_requests: number;
    active_complaints: number;
  }>;
  recent_leaves: Array<{
    leave_id: number;
    student_id: number;
    student_name: string;
    start_date: string;
    end_date: string;
    status: LeaveRequest['status'];
    reason: string;
    remarks: string | null;
  }>;
  generated_at: string;
}

export interface UniversityDashboardOverview {
  summary: {
    total_students: number;
    active_students: number;
    total_hostels: number;
    active_hostels: number;
    total_capacity: number;
    occupied_beds: number;
    pending_applications: number;
    open_complaints: number;
    total_complaints: number;
    resolved_complaints: number;
    total_results: number;
    average_sgpa: number | null;
    pass_rate: number | null;
    total_invoiced: number;
    outstanding_amount: number;
  };
  hostels: Array<{
    hostel_id: number;
    hostel_code: string;
    hostel_name: string;
    hostel_type: Hostel['hostel_type'];
    status: Hostel['status'];
    total_capacity: number;
    room_count: number;
    occupied_beds: number;
    occupancy_rate: number | null;
  }>;
  scope: 'university-wide';
  generated_at: string;
}

export interface SecurityDashboardOverview {
  guard_name: string;
  assignments: Array<{
    guard_id: number;
    guard_name: string;
    hostel_id: number;
    hostel_name: string;
    shift: string;
    assignment_status: 'SCHEDULED' | 'COMPLETED';
  }>;
  summary: {
    students_inside: number;
    students_outside: number;
    scans_today: number;
  };
  recent_movements: Array<{
    gate_log_id: number;
    student_id: number;
    student_name: string;
    registration_no: string;
    hostel_name: string;
    room_number: string | null;
    entry_time: string | null;
    exit_time: string | null;
    purpose: string | null;
    status: 'INSIDE' | 'OUTSIDE' | 'COMPLETED';
  }>;
  generated_at: string;
}

export interface LibraryDashboardOverview {
  summary: {
    visitors_inside: number;
    visits_today: number;
    unique_visitors_today: number;
    study_minutes_30_days: number;
  };
  recent_visits: Array<{
    visit_id: number;
    student_id: number;
    student_name: string;
    registration_no: string;
    department_name: string;
    entry_time: string;
    exit_time: string | null;
    entry_method: LibraryVisitLog['entry_method'];
    visit_status: LibraryVisitLog['visit_status'];
    duration_minutes: number | null;
  }>;
  generated_at: string;
}

export interface RepresentativeDashboardOverview {
  summary: {
    assigned_floors: number;
    room_count: number;
    total_capacity: number;
    occupied_beds: number;
    available_beds: number;
    students_recorded_today: number;
    open_complaints: number;
  };
  floors: Array<{
    floor_id: number;
    floor_name: string;
    block_id: number;
    block_name: string;
    hostel_id: number;
    hostel_name: string;
    room_count: number;
    total_capacity: number;
    occupied_beds: number;
    available_beds: number;
  }>;
  today_attendance: Array<{
    attendance_status: HostelAttendance['attendance_status'];
    student_count: number;
  }>;
  scope: 'assigned_floors';
  generated_at: string;
}
