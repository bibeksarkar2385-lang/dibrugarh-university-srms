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
  hostel_name?: string;
  room_number?: string;
  cgpa?: number;
  sgpa?: number;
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
  academic_year: string;
  description: string;
  amount: number;
  paid_amount: number;
  due_date: string;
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
