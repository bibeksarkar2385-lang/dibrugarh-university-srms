/**
 * Dibrugarh University SRMS - Enterprise Mock Database & Persistence Engine
 * Grounded in srms_schema_8a55809f.sql and Dibrugarh University real campus entities
 */

import {
  Hostel,
  Block,
  Floor,
  Room,
  Student,
  StudentProfileDetails,
  HostelApplication,
  RoomAllocation,
  HostelAttendance,
  FeeRecord,
  Payment,
  Complaint,
  LeaveRequest,
  GateLog,
  LibraryVisitLog,
  Notice,
  NotificationItem,
  AcademicResult,
  NcDcRecord,
  AuditLog,
  GuardAssignment,
  User,
  PortalId,
  RoleType,
} from '../types/srms';

export interface PortalMeta {
  id: PortalId;
  title: string;
  category: string;
  description: string;
  allowedRoles: RoleType[];
  accentColor: string;
  badgeBg: string;
  defaultUser: {
    username: string;
    role: RoleType;
    name: string;
    designation: string;
  };
}

export const PORTALS: PortalMeta[] = [
  {
    id: 'university-authority',
    title: 'University Authority Portal',
    category: 'Institutional Governance',
    description: 'Centralised institutional oversight and university residential administration for the Vice-Chancellor & Registrar.',
    allowedRoles: ['VICE_CHANCELLOR', 'REGISTRAR'],
    accentColor: '#D9A441',
    badgeBg: 'bg-amber-500/10 text-amber-500 border-amber-500/30',
    defaultUser: {
      username: 'vc.dibru',
      role: 'VICE_CHANCELLOR',
      name: 'Prof. Jiten Hazarika',
      designation: 'Vice-Chancellor, Dibrugarh University',
    },
  },
  {
    id: 'chief-warden',
    title: 'Chief Warden Portal',
    category: 'Central Hostel Council',
    description: 'Manage university hostels, residential allocation policy, hostel administration, and student welfare.',
    allowedRoles: ['CHIEF_WARDEN'],
    accentColor: '#273F73',
    badgeBg: 'bg-blue-600/10 text-blue-500 border-blue-500/30',
    defaultUser: {
      username: 'chief.warden',
      role: 'CHIEF_WARDEN',
      name: 'Prof. Pranjal Pratim Borah',
      designation: 'Chief Warden, Dibrugarh University',
    },
  },
  {
    id: 'hostel-administration',
    title: 'Hostel Administration Portal',
    category: 'Hostel Wardens & Supervisors',
    description: 'Manage assigned hostels, rooms, residents, daily roll calls, complaints, and student leave approvals.',
    allowedRoles: ['WARDEN', 'HOSTEL_ADMIN'],
    accentColor: '#0284C7',
    badgeBg: 'bg-sky-500/10 text-sky-500 border-sky-500/30',
    defaultUser: {
      username: 'warden.pngb',
      role: 'WARDEN',
      name: 'Dr. Debasish Sharma',
      designation: "Warden, Padmanath Gohain Baruah Boys' Hostel",
    },
  },
  {
    id: 'representatives',
    title: 'Hostel Representatives Portal',
    category: 'Student Leadership',
    description: 'Manage assigned floor responsibilities, prefect duties, student coordination, and peer grievance reporting.',
    allowedRoles: ['PREFECT', 'FLOOR_SECRETARY'],
    accentColor: '#8B5CF6',
    badgeBg: 'bg-purple-500/10 text-purple-500 border-purple-500/30',
    defaultUser: {
      username: 'prefect.pngb',
      role: 'PREFECT',
      name: 'Abhishek Kashyap',
      designation: 'Hostel Prefect (PNGB Hall)',
    },
  },
  {
    id: 'student',
    title: 'Student Residential Portal',
    category: 'Student Self-Service',
    description: 'Access allocated hostel room, attendance records, mess balance, online fee payments, gate passes, and complaints.',
    allowedRoles: ['STUDENT'],
    accentColor: '#10B981',
    badgeBg: 'bg-emerald-500/10 text-emerald-500 border-emerald-500/30',
    defaultUser: {
      username: 'bibek.mca',
      role: 'STUDENT',
      name: 'Bibek Sarkar',
      designation: 'Student, MCA 3rd Semester (DU/MCA/2024/042)',
    },
  },
  {
    id: 'parent',
    title: 'Parent Connect Portal',
    category: 'Family Welfare Link',
    description: "Stay connected with your ward's residential life, hostel attendance, leave permissions, and mess fee statements.",
    allowedRoles: ['PARENT'],
    accentColor: '#F59E0B',
    badgeBg: 'bg-amber-600/10 text-amber-600 border-amber-600/30',
    defaultUser: {
      username: 'parent.sarkar',
      role: 'PARENT',
      name: 'Mr. Nityananda Sarkar',
      designation: 'Father of Bibek Sarkar (MCA)',
    },
  },
  {
    id: 'security',
    title: 'Campus Security Portal',
    category: 'Gate & Perimeter Monitoring',
    description: 'Manage hostel entry and exit turnstiles, scan student QR/Barcodes, track late arrivals, and verify shift logs.',
    allowedRoles: ['SECURITY_GUARD'],
    accentColor: '#EF4444',
    badgeBg: 'bg-rose-500/10 text-rose-500 border-rose-500/30',
    defaultUser: {
      username: 'guard.gate1',
      role: 'SECURITY_GUARD',
      name: 'Dinesh Sonowal',
      designation: 'Main Campus & Hostel Gate 1 Supervisor',
    },
  },
  {
    id: 'library',
    title: 'Library Management Portal',
    category: 'Lakshminath Bezbaroa Library',
    description: 'Track student reading hall check-in/out, log study hours, manage reading hall capacity, and review visit history.',
    allowedRoles: ['LIBRARY_STAFF'],
    accentColor: '#06B6D4',
    badgeBg: 'bg-cyan-500/10 text-cyan-500 border-cyan-500/30',
    defaultUser: {
      username: 'library.staff',
      role: 'LIBRARY_STAFF',
      name: 'Pabitra Sarmah',
      designation: 'Assistant Librarian, Central Library',
    },
  },
  {
    id: 'academic',
    title: 'Academic Monitoring Portal',
    category: 'Faculty & Department HODs',
    description: 'Monitor residential student academic performance, SGPA/CGPA trends, lecture attendance, and NC/DC records.',
    allowedRoles: ['FACULTY', 'HOD'],
    accentColor: '#6366F1',
    badgeBg: 'bg-indigo-500/10 text-indigo-500 border-indigo-500/30',
    defaultUser: {
      username: 'hod.ccsa',
      role: 'HOD',
      name: 'Prof. Tazid Ali',
      designation: 'Head, Centre for Computer Science and Applications',
    },
  },
  {
    id: 'system-administrator',
    title: 'System Administration Portal',
    category: 'IT Infrastructure & Security',
    description: 'Manage user credentials, database schema sync, role-based permissions, system audit logs, and security policies.',
    allowedRoles: ['SYSTEM_ADMIN'],
    accentColor: '#64748B',
    badgeBg: 'bg-slate-500/10 text-slate-500 border-slate-500/30',
    defaultUser: {
      username: 'admin.srms',
      role: 'SYSTEM_ADMIN',
      name: 'Deepak Kakoty',
      designation: 'Senior System Administrator, University IT Cell',
    },
  },
];

// Initial Master Data
export const INITIAL_HOSTELS: Hostel[] = [
  {
    hostel_id: 1,
    hostel_code: 'PNGB-BH',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    hostel_type: 'BOYS',
    address: 'East Campus, Near University Playground, Dibrugarh University, 786004',
    description: 'One of the oldest premier residential hostels for postgraduate and MCA students, featuring spacious courtyard and library hall.',
    total_capacity: 180,
    current_occupancy: 168,
    status: 'ACTIVE',
    warden_name: 'Dr. Debasish Sharma',
  },
  {
    hostel_id: 2,
    hostel_code: 'MD-BH',
    hostel_name: "Maniram Dewan Boys' Hostel",
    hostel_type: 'BOYS',
    address: 'Near Faculty Quarters, North Campus, Dibrugarh University, 786004',
    description: 'Modern residential hostel accommodating engineering and research scholars with high-speed campus LAN.',
    total_capacity: 210,
    current_occupancy: 198,
    status: 'ACTIVE',
    warden_name: 'Dr. Utpal Sharma',
  },
  {
    hostel_id: 3,
    hostel_code: 'JOY-GH',
    hostel_name: "Joymoti Girls' Hostel",
    hostel_type: 'GIRLS',
    address: 'South Campus, Behind Central Library, Dibrugarh University, 786004',
    description: 'Premier girls hostel equipped with 24/7 CCTV surveillance, solar water heaters, study lounge, and indoor badminton court.',
    total_capacity: 220,
    current_occupancy: 212,
    status: 'ACTIVE',
    warden_name: 'Dr. Rupali Phukan',
  },
  {
    hostel_id: 4,
    hostel_code: 'AH-GH',
    hostel_name: "Aidew Handique Girls' Hostel",
    hostel_type: 'GIRLS',
    address: 'South Campus Avenue, Dibrugarh University, 786004',
    description: 'Named after pioneer Assamese actress Aidew Handique, housing science and social science postgraduate scholars.',
    total_capacity: 190,
    current_occupancy: 178,
    status: 'ACTIVE',
    warden_name: 'Dr. Mridula Dutta',
  },
  {
    hostel_id: 5,
    hostel_code: 'BL-BH',
    hostel_name: "Bir Lachit Boys' Hostel",
    hostel_type: 'BOYS',
    address: 'West Campus, Near DUIET Complex, Dibrugarh University, 786004',
    description: 'Dedicated residential facility predominantly housing DUIET engineering undergraduates with sports facilities.',
    total_capacity: 240,
    current_occupancy: 226,
    status: 'ACTIVE',
    warden_name: 'Dr. Parag Borah',
  },
  {
    hostel_id: 6,
    hostel_code: 'CS-GH',
    hostel_name: "Chandraprabha Saikiani Girls' Hostel",
    hostel_type: 'GIRLS',
    address: 'Girls Hostel Complex, South Campus, Dibrugarh University, 786004',
    description: 'Eco-friendly hostel facility with lush green lawn, organic waste compost, and student recreation center.',
    total_capacity: 200,
    current_occupancy: 185,
    status: 'ACTIVE',
    warden_name: 'Dr. Binita Devi',
  },
  {
    hostel_id: 7,
    hostel_code: 'BPR-BH',
    hostel_name: "Bishnu Prasad Rabha Boys' Hostel",
    hostel_type: 'BOYS',
    address: 'East Campus, Dibrugarh University, 786004',
    description: 'Historic hostel hall housing senior master degree candidates with dedicated common hall and cultural room.',
    total_capacity: 160,
    current_occupancy: 154,
    status: 'ACTIVE',
    warden_name: 'Dr. Anup Saikia',
  },
  {
    hostel_id: 8,
    hostel_code: 'NL-BH',
    hostel_name: "Nilachal Boys' Hostel",
    hostel_type: 'BOYS',
    address: 'North-East Corner, Dibrugarh University, 786004',
    description: 'Newly renovated block with modern sanitary fittings, RO drinking water plant, and solar lighting.',
    total_capacity: 175,
    current_occupancy: 160,
    status: 'ACTIVE',
    warden_name: 'Dr. Ratan Barman',
  },
];

export const INITIAL_ROOMS: Room[] = [
  {
    room_id: 101,
    floor_id: 1,
    room_number: '101',
    room_type: 'DOUBLE',
    capacity: 2,
    occupied: 2,
    status: 'FULL',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    block_name: 'Block A',
    floor_name: 'Ground Floor',
  },
  {
    room_id: 102,
    floor_id: 1,
    room_number: '102',
    room_type: 'DOUBLE',
    capacity: 2,
    occupied: 1,
    status: 'AVAILABLE',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    block_name: 'Block A',
    floor_name: 'Ground Floor',
  },
  {
    room_id: 204,
    floor_id: 2,
    room_number: '204',
    room_type: 'DOUBLE',
    capacity: 2,
    occupied: 2,
    status: 'FULL',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    block_name: 'Block B',
    floor_name: 'First Floor',
  },
  {
    room_id: 205,
    floor_id: 2,
    room_number: '205',
    room_type: 'TRIPLE',
    capacity: 3,
    occupied: 2,
    status: 'AVAILABLE',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    block_name: 'Block B',
    floor_name: 'First Floor',
  },
  {
    room_id: 308,
    floor_id: 3,
    room_number: '308',
    room_type: 'DOUBLE',
    capacity: 2,
    occupied: 2,
    status: 'FULL',
    hostel_name: "Maniram Dewan Boys' Hostel",
    block_name: 'Main Block',
    floor_name: 'Second Floor',
  },
  {
    room_id: 112,
    floor_id: 4,
    room_number: '112',
    room_type: 'DOUBLE',
    capacity: 2,
    occupied: 2,
    status: 'FULL',
    hostel_name: "Joymoti Girls' Hostel",
    block_name: 'G-Block',
    floor_name: 'Ground Floor',
  },
  {
    room_id: 115,
    floor_id: 4,
    room_number: '115',
    room_type: 'DOUBLE',
    capacity: 2,
    occupied: 0,
    status: 'AVAILABLE',
    hostel_name: "Joymoti Girls' Hostel",
    block_name: 'G-Block',
    floor_name: 'Ground Floor',
  },
  {
    room_id: 105,
    floor_id: 5,
    room_number: '105',
    room_type: 'SINGLE',
    capacity: 1,
    occupied: 1,
    status: 'FULL',
    hostel_name: "Aidew Handique Girls' Hostel",
    block_name: 'West Wing',
    floor_name: 'Ground Floor',
  },
  {
    room_id: 201,
    floor_id: 5,
    room_number: '201',
    room_type: 'DOUBLE',
    capacity: 2,
    occupied: 1,
    status: 'AVAILABLE',
    hostel_name: "Aidew Handique Girls' Hostel",
    block_name: 'West Wing',
    floor_name: 'First Floor',
  },
];

export const INITIAL_STUDENTS: Student[] = [
  {
    student_id: 1,
    registration_no: 'DU/MCA/2024/042',
    roll_no: 'MCA-24-42',
    program_id: 1,
    program_name: 'Master of Computer Applications (MCA)',
    department_name: 'Centre for Computer Science and Applications',
    first_name: 'Bibek',
    middle_name: '',
    last_name: 'Sarkar',
    date_of_birth: '2001-08-14',
    gender: 'MALE',
    phone: '+91 94351 28940',
    email: 'bibeksarkar2385@gmail.com',
    admission_date: '2024-08-01',
    student_status: 'ACTIVE',
    residential_status: 'HOSTELLER',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    room_number: '204',
    cgpa: 8.84,
    sgpa: 9.12,
  },
  {
    student_id: 2,
    registration_no: 'DU/MAT/2025/019',
    roll_no: 'MAT-25-19',
    program_id: 2,
    program_name: 'M.Sc. Mathematics',
    department_name: 'Department of Mathematics',
    first_name: 'Ananya',
    middle_name: 'Priya',
    last_name: 'Borah',
    date_of_birth: '2002-11-20',
    gender: 'FEMALE',
    phone: '+91 98640 45210',
    email: 'ananya.borah@dibru.ac.in',
    admission_date: '2025-07-25',
    student_status: 'ACTIVE',
    residential_status: 'HOSTELLER',
    hostel_name: "Joymoti Girls' Hostel",
    room_number: '112',
    cgpa: 9.25,
    sgpa: 9.4,
  },
  {
    student_id: 3,
    registration_no: 'DU/DUIET/2023/105',
    roll_no: 'DUIET-23-CSE-105',
    program_id: 3,
    program_name: 'B.Tech Computer Science & Engineering',
    department_name: 'Dibrugarh University Institute of Engineering and Technology',
    first_name: 'Rituraj',
    middle_name: '',
    last_name: 'Gogoi',
    date_of_birth: '2003-04-12',
    gender: 'MALE',
    phone: '+91 91012 34567',
    email: 'rituraj.gogoi@dibru.ac.in',
    admission_date: '2023-08-10',
    student_status: 'ACTIVE',
    residential_status: 'HOSTELLER',
    hostel_name: "Maniram Dewan Boys' Hostel",
    room_number: '308',
    cgpa: 8.42,
    sgpa: 8.6,
  },
  {
    student_id: 4,
    registration_no: 'DU/MCA/2025/008',
    roll_no: 'MCA-25-08',
    program_id: 1,
    program_name: 'Master of Computer Applications (MCA)',
    department_name: 'Centre for Computer Science and Applications',
    first_name: 'Priyadarshini',
    middle_name: '',
    last_name: 'Saikia',
    date_of_birth: '2002-09-05',
    gender: 'FEMALE',
    phone: '+91 97061 98765',
    email: 'priyadarshini.s@dibru.ac.in',
    admission_date: '2025-08-01',
    student_status: 'ACTIVE',
    residential_status: 'HOSTELLER',
    hostel_name: "Aidew Handique Girls' Hostel",
    room_number: '105',
    cgpa: 8.7,
    sgpa: 8.9,
  },
  {
    student_id: 5,
    registration_no: 'DU/ECO/2024/071',
    roll_no: 'ECO-24-71',
    program_id: 4,
    program_name: 'M.A. Economics',
    department_name: 'Department of Economics',
    first_name: 'Debashish',
    middle_name: 'Kumar',
    last_name: 'Hazarika',
    date_of_birth: '2001-12-19',
    gender: 'MALE',
    phone: '+91 88765 43210',
    email: 'debashish.h@dibru.ac.in',
    admission_date: '2024-07-20',
    student_status: 'ACTIVE',
    residential_status: 'HOSTELLER',
    hostel_name: "Bir Lachit Boys' Hostel",
    room_number: '102',
    cgpa: 7.95,
    sgpa: 8.1,
  },
  {
    student_id: 6,
    registration_no: 'DU/PHY/2025/031',
    roll_no: 'PHY-25-31',
    program_id: 5,
    program_name: 'M.Sc. Physics',
    department_name: 'Department of Physics',
    first_name: 'Pallabi',
    middle_name: '',
    last_name: 'Nath',
    date_of_birth: '2002-06-22',
    gender: 'FEMALE',
    phone: '+91 94012 87654',
    email: 'pallabi.nath@dibru.ac.in',
    admission_date: '2025-08-05',
    student_status: 'ACTIVE',
    residential_status: 'NON_HOSTELLER',
    cgpa: 8.3,
    sgpa: 8.5,
  },
];

export const INITIAL_APPLICATIONS: HostelApplication[] = [
  {
    application_id: 1001,
    student_id: 6,
    student_name: 'Pallabi Nath',
    registration_no: 'DU/PHY/2025/031',
    preferred_hostel_id: 3,
    preferred_hostel_name: "Joymoti Girls' Hostel",
    application_date: '2026-11-02',
    reason: 'Permanent residence is in Sivasagar (approx 85km from university). Daily commuting by bus takes 4.5 hours round trip, severely affecting laboratory hours.',
    status: 'PENDING',
    distance_from_home_km: 85,
    academic_score: 83.5,
  },
  {
    application_id: 1002,
    student_id: 4,
    student_name: 'Priyadarshini Saikia',
    registration_no: 'DU/MCA/2025/008',
    preferred_hostel_id: 4,
    preferred_hostel_name: "Aidew Handique Girls' Hostel",
    application_date: '2025-08-03',
    reason: 'From Lakhimpur district. First year MCA residential quota application.',
    status: 'APPROVED',
    remarks: 'Approved by Chief Warden based on distance and merit ranking.',
    distance_from_home_km: 120,
    academic_score: 88.2,
  },
  {
    application_id: 1003,
    student_id: 1,
    student_name: 'Bibek Sarkar',
    registration_no: 'DU/MCA/2024/042',
    preferred_hostel_id: 1,
    preferred_hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    application_date: '2024-08-05',
    reason: 'MCA candidate from Dhemaji district. Need residential accommodation for extended lab sessions.',
    status: 'APPROVED',
    remarks: 'Allocated Room 204 Block B by Warden Board.',
    distance_from_home_km: 110,
    academic_score: 89.4,
  },
];

export const INITIAL_COMPLAINTS: Complaint[] = [
  {
    complaint_id: 501,
    student_id: 1,
    student_name: 'Bibek Sarkar',
    hostel_id: 1,
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    room_number: '204',
    complaint_type: 'ELECTRICAL',
    subject: 'Ceiling fan regulator sparking and not speed regulating',
    description: 'The ceiling fan speed regulator in Room 204 Block B emits minor sparks when switched to position 3. Needs urgent replacement before short circuit.',
    complaint_date: '2026-11-10 14:30:00',
    status: 'IN_PROGRESS',
    assigned_to: 'Biren Kalita (Electrician, DU Estate Branch)',
  },
  {
    complaint_id: 502,
    student_id: 2,
    student_name: 'Ananya Borah',
    hostel_id: 3,
    hostel_name: "Joymoti Girls' Hostel",
    room_number: '112',
    complaint_type: 'WATER',
    subject: 'Hot water geyser tripping in Ground Floor washroom 2',
    description: 'The solar auxiliary geyser trips the MCB after 5 minutes of operation.',
    complaint_date: '2026-11-09 09:15:00',
    status: 'OPEN',
  },
  {
    complaint_id: 503,
    student_id: 3,
    student_name: 'Rituraj Gogoi',
    hostel_id: 2,
    hostel_name: "Maniram Dewan Boys' Hostel",
    room_number: '308',
    complaint_type: 'FOOD',
    subject: 'Request for dietary review: increase protein/dal quality in dinner',
    description: 'Mess committee meeting noted consensus for incorporating salad and thicker dal in dinner menu.',
    complaint_date: '2026-11-06 20:45:00',
    status: 'RESOLVED',
    assigned_to: 'Hostel Mess Secretary',
    resolved_by: 'Dr. Utpal Sharma (Warden)',
    resolved_at: '2026-11-08 11:00:00',
    resolution_remarks: 'Reviewed with Mess Contractor. New vegetable vendor and dal recipe implemented from Nov 8.',
  },
  {
    complaint_id: 504,
    student_id: 5,
    student_name: 'Debashish Hazarika',
    hostel_id: 5,
    hostel_name: "Bir Lachit Boys' Hostel",
    room_number: '102',
    complaint_type: 'HYGIENE',
    subject: 'Corridor dustbins overflowing on First Floor',
    description: 'Corridor bins have not been cleared by housekeeping team since yesterday afternoon.',
    complaint_date: '2026-11-11 11:20:00',
    status: 'ASSIGNED',
    assigned_to: 'Estate Sanitation Supervisor',
  },
];

export const INITIAL_LEAVE_REQUESTS: LeaveRequest[] = [
  {
    leave_id: 701,
    student_id: 1,
    student_name: 'Bibek Sarkar',
    registration_no: 'DU/MCA/2024/042',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    room_number: '204',
    start_date: '2026-11-14',
    end_date: '2026-11-17',
    reason: 'Family wedding ceremony at hometown (Dhemaji). Parent consent verified via phone.',
    application_date: '2026-11-11 16:00:00',
    status: 'APPROVED',
    approved_by: 'Dr. Debasish Sharma (Warden)',
    approval_date: '2026-11-12 10:15:00',
    remarks: 'Approved. Expected gate return before 8:00 PM on Nov 17.',
    parent_contact: '+91 94350 12345',
  },
  {
    leave_id: 702,
    student_id: 3,
    student_name: 'Rituraj Gogoi',
    registration_no: 'DU/DUIET/2023/105',
    hostel_name: "Maniram Dewan Boys' Hostel",
    room_number: '308',
    start_date: '2026-11-18',
    end_date: '2026-11-20',
    reason: 'Attending IEEE Student Conference at IIT Guwahati to present research paper.',
    application_date: '2026-11-12 09:30:00',
    status: 'PENDING',
    parent_contact: '+91 94352 98765',
  },
  {
    leave_id: 703,
    student_id: 2,
    student_name: 'Ananya Borah',
    registration_no: 'DU/MAT/2025/019',
    hostel_name: "Joymoti Girls' Hostel",
    room_number: '112',
    start_date: '2026-11-05',
    end_date: '2026-11-07',
    reason: 'Medical appointment and dental checkup in Guwahati.',
    application_date: '2026-11-03 14:00:00',
    status: 'APPROVED',
    approved_by: 'Dr. Rupali Phukan (Warden)',
    approval_date: '2026-11-04 11:00:00',
    remarks: 'Returned safely on Nov 7 at 17:45 hrs.',
    parent_contact: '+91 98640 11223',
  },
];

export const INITIAL_GATE_LOGS: GateLog[] = [
  {
    gate_log_id: 901,
    student_id: 1,
    student_name: 'Bibek Sarkar',
    registration_no: 'DU/MCA/2024/042',
    hostel_id: 1,
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    room_number: '204',
    entry_time: '2026-11-12 13:45:00',
    exit_time: '2026-11-12 09:30:00',
    purpose: 'CCSA Lab practical & seminar presentation',
    status: 'INSIDE',
    recorded_by: 'Dinesh Sonowal (Guard)',
    remarks: 'Routine academic departure & return',
  },
  {
    gate_log_id: 902,
    student_id: 3,
    student_name: 'Rituraj Gogoi',
    registration_no: 'DU/DUIET/2023/105',
    hostel_id: 2,
    hostel_name: "Maniram Dewan Boys' Hostel",
    room_number: '308',
    exit_time: '2026-11-12 16:30:00',
    purpose: 'University central cafeteria & Bezbaroa Library discussion room',
    status: 'OUTSIDE',
    recorded_by: 'Dinesh Sonowal (Guard)',
  },
  {
    gate_log_id: 903,
    student_id: 2,
    student_name: 'Ananya Borah',
    registration_no: 'DU/MAT/2025/019',
    hostel_id: 3,
    hostel_name: "Joymoti Girls' Hostel",
    room_number: '112',
    entry_time: '2026-11-12 17:15:00',
    exit_time: '2026-11-12 14:00:00',
    purpose: 'Mathematics Department colloquium',
    status: 'INSIDE',
    recorded_by: 'Pratima Gogoi (Security Staff)',
  },
  {
    gate_log_id: 904,
    student_id: 5,
    student_name: 'Debashish Hazarika',
    registration_no: 'DU/ECO/2024/071',
    hostel_id: 5,
    hostel_name: "Bir Lachit Boys' Hostel",
    room_number: '102',
    exit_time: '2026-11-12 17:00:00',
    purpose: 'Book purchase at University Chowk market',
    status: 'OUTSIDE',
    recorded_by: 'Manoj Deka (Guard)',
  },
];

export const INITIAL_FEES: FeeRecord[] = [
  {
    fee_id: 301,
    student_id: 1,
    student_name: 'Bibek Sarkar',
    registration_no: 'DU/MCA/2024/042',
    fee_type: 'HOSTEL_FEE',
    academic_year: '2026-2027',
    description: 'Hostel Seat Rent, Electricity & Amenities (Autumn Semester 2026)',
    amount: 7200.0,
    paid_amount: 7200.0,
    due_date: '2026-08-31',
    status: 'PAID',
  },
  {
    fee_id: 302,
    student_id: 1,
    student_name: 'Bibek Sarkar',
    registration_no: 'DU/MCA/2024/042',
    fee_type: 'MESS_FEE',
    academic_year: '2026-2027',
    description: 'Monthly Mess Advance & Dining Charges (November 2026)',
    amount: 3200.0,
    paid_amount: 0.0,
    due_date: '2026-11-15',
    status: 'PENDING',
  },
  {
    fee_id: 303,
    student_id: 2,
    student_name: 'Ananya Borah',
    registration_no: 'DU/MAT/2025/019',
    fee_type: 'HOSTEL_FEE',
    academic_year: '2026-2027',
    description: 'Hostel Annual Admission & Room Rent',
    amount: 7200.0,
    paid_amount: 7200.0,
    due_date: '2026-08-31',
    status: 'PAID',
  },
  {
    fee_id: 304,
    student_id: 3,
    student_name: 'Rituraj Gogoi',
    registration_no: 'DU/DUIET/2023/105',
    fee_type: 'MESS_FEE',
    academic_year: '2026-2027',
    description: 'Hostel Mess Fee (October - November 2026)',
    amount: 6400.0,
    paid_amount: 3200.0,
    due_date: '2026-11-10',
    status: 'PARTIAL',
  },
];

export const INITIAL_NOTICES: Notice[] = [
  {
    notice_id: 801,
    title: 'Hostel Night Curfew Timings & Winter Schedule Regulations',
    content: 'All residents of Dibrugarh University hostels are hereby notified that the winter entry curfew timing will take effect from 15th November 2026. Entry gates will close promptly at 8:30 PM for all residential complexes. Any student requiring late entry for laboratory experiments or academic projects must obtain prior written permission countersigned by their HOD and respective Warden.',
    notice_type: 'HOSTEL',
    created_by_name: 'Prof. Pranjal Pratim Borah (Chief Warden)',
    publish_date: '2026-11-10',
    status: 'PUBLISHED',
  },
  {
    notice_id: 802,
    title: 'Autumn Semester End-Term Examination Schedule Announcement',
    content: 'The Office of the Controller of Examinations announces that the final semester theory and practical examinations for MCA, M.Sc, M.A, and B.Tech programmes will commence on 10th December 2026. Detailed room and invigilation rosters are available on the university academic portal.',
    notice_type: 'ACADEMIC',
    created_by_name: 'Office of the Controller of Examinations',
    publish_date: '2026-11-08',
    status: 'PUBLISHED',
  },
  {
    notice_id: 803,
    title: 'Monthly Mess Dues Clearance Notice for November 2026',
    content: 'All residential students are requested to clear their November mess dues through the online SRMS payment portal on or before 15th November 2026 to avoid late surcharge fees.',
    notice_type: 'FEE',
    created_by_name: 'Hostel Mess Management Committee',
    publish_date: '2026-11-05',
    status: 'PUBLISHED',
  },
  {
    notice_id: 804,
    title: 'Lakshminath Bezbaroa Central Library 24x7 Reading Hall Access',
    content: 'In view of upcoming university examinations, the 2nd Floor Air-Conditioned Reading Hall of Lakshminath Bezbaroa Central Library will operate 24x7 for bona-fide residential scholars with digital QR/Barcode ID scan at the entry turnstile.',
    notice_type: 'GENERAL',
    created_by_name: 'Librarian, Dibrugarh University',
    publish_date: '2026-11-02',
    status: 'PUBLISHED',
  },
];

export const INITIAL_NOTIFICATIONS: NotificationItem[] = [
  {
    notification_id: 1,
    user_id: 1,
    title: 'Mess Fee Due Reminder',
    message: 'Your mess fee invoice of ₹3,200 for November 2026 is due on 15 Nov 2026.',
    notification_type: 'FEE_DUE',
    is_read: false,
    created_at: '2026-11-12 08:30:00',
  },
  {
    notification_id: 2,
    user_id: 1,
    title: 'Leave Request Approved',
    message: 'Your leave application for Nov 14 - Nov 17 has been approved by Warden Dr. Debasish Sharma.',
    notification_type: 'LEAVE_APPROVAL',
    is_read: false,
    created_at: '2026-11-12 10:20:00',
  },
  {
    notification_id: 3,
    user_id: 1,
    title: 'Complaint Update',
    message: 'Complaint #501 (Electrical - Fan regulator) has been marked IN_PROGRESS and assigned to Biren Kalita.',
    notification_type: 'COMPLAINT_UPDATE',
    is_read: true,
    created_at: '2026-11-11 15:45:00',
  },
];

export const INITIAL_LIBRARY_LOGS: LibraryVisitLog[] = [
  {
    visit_id: 401,
    student_id: 1,
    student_name: 'Bibek Sarkar',
    registration_no: 'DU/MCA/2024/042',
    department_name: 'Centre for Computer Science and Applications',
    entry_time: '2026-11-12 10:15:00',
    exit_time: '2026-11-12 13:10:00',
    entry_method: 'QR',
    exit_method: 'QR',
    visit_status: 'COMPLETED',
    duration_minutes: 175,
    remarks: 'Studied Advanced Database Systems & MCA Project',
  },
  {
    visit_id: 402,
    student_id: 2,
    student_name: 'Ananya Borah',
    registration_no: 'DU/MAT/2025/019',
    department_name: 'Department of Mathematics',
    entry_time: '2026-11-12 14:00:00',
    entry_method: 'BARCODE',
    visit_status: 'INSIDE',
    remarks: 'Reading Hall 1 (Mathematics reference section)',
  },
  {
    visit_id: 403,
    student_id: 3,
    student_name: 'Rituraj Gogoi',
    registration_no: 'DU/DUIET/2023/105',
    department_name: 'Dibrugarh University Institute of Engineering and Technology',
    entry_time: '2026-11-11 18:30:00',
    exit_time: '2026-11-11 21:45:00',
    entry_method: 'CARD',
    exit_method: 'CARD',
    visit_status: 'COMPLETED',
    duration_minutes: 195,
  },
];

export const INITIAL_AUDIT_LOGS: AuditLog[] = [
  {
    audit_id: 601,
    user_name: 'Prof. Pranjal Pratim Borah',
    role: 'CHIEF_WARDEN',
    action: 'APPROVE_HOSTEL_APPLICATION',
    module: 'Hostel Applications',
    table_name: 'hostel_applications',
    record_id: 1002,
    details: 'Approved hostel admission for Priyadarshini Saikia (DU/MCA/2025/008) in Aidew Handique Girls Hostel.',
    ip_address: '14.139.215.12',
    created_at: '2026-11-12 09:20:14',
  },
  {
    audit_id: 602,
    user_name: 'Dr. Debasish Sharma',
    role: 'WARDEN',
    action: 'APPROVE_LEAVE',
    module: 'Leave Management',
    table_name: 'leave_requests',
    record_id: 701,
    details: 'Approved home visit leave for student Bibek Sarkar (DU/MCA/2024/042).',
    ip_address: '14.139.215.45',
    created_at: '2026-11-12 10:15:30',
  },
  {
    audit_id: 603,
    user_name: 'Dinesh Sonowal',
    role: 'SECURITY_GUARD',
    action: 'GATE_ENTRY_RECORDED',
    module: 'Campus Security',
    table_name: 'gate_entry_exit',
    record_id: 901,
    details: 'Logged turnstile entry for Bibek Sarkar at PNGB Hostel gate.',
    ip_address: '10.20.4.11',
    created_at: '2026-11-12 13:45:02',
  },
  {
    audit_id: 604,
    user_name: 'Deepak Kakoty',
    role: 'SYSTEM_ADMIN',
    action: 'SCHEMA_BACKUP_VERIFY',
    module: 'System Administration',
    table_name: 'srms_hostel_management',
    record_id: 1,
    details: 'Nightly database snapshot verified: 42 tables and 9 views operational.',
    ip_address: '14.139.215.2',
    created_at: '2026-11-12 04:00:00',
  },
];

export const INITIAL_NC_DC_RECORDS: NcDcRecord[] = [
  {
    record_id: 201,
    student_id: 5,
    student_name: 'Debashish Hazarika',
    registration_no: 'DU/ECO/2024/071',
    record_type: 'NC', // Non-Collegiate
    effective_date: '2026-10-15',
    academic_session: '2026-2027',
    reason: 'Attendance fell to 68% in Macroeconomics-II (below statutory 75% collegiate minimum requirement).',
    reference_number: 'DU/ACAD/NC/2026/184',
    status: 'ACTIVE',
    issued_by_name: 'HOD, Department of Economics',
    resolution_remarks: 'Warning issued. Required to submit compensatory academic assignment before 25 Nov 2026.',
  },
];

export const INITIAL_ACADEMIC_RESULTS: AcademicResult[] = [
  {
    result_id: 1,
    student_id: 1,
    semester_number: 1,
    academic_year: '2024-2025',
    sgpa: 8.65,
    cgpa: 8.65,
    result_status: 'PASS',
    remarks: 'First Class with Distinction',
  },
  {
    result_id: 2,
    student_id: 1,
    semester_number: 2,
    academic_year: '2024-2025',
    sgpa: 9.12,
    cgpa: 8.84,
    result_status: 'PASS',
    remarks: 'Outstanding performance in Algorithms & Operating Systems',
  },
  {
    result_id: 3,
    student_id: 2,
    semester_number: 1,
    academic_year: '2025-2026',
    sgpa: 9.4,
    cgpa: 9.25,
    result_status: 'PASS',
    remarks: 'Rank 1 in Department of Mathematics',
  },
];

export const INITIAL_GUARDS: GuardAssignment[] = [
  {
    assignment_id: 1,
    guard_name: 'Dinesh Sonowal',
    guard_code: 'SEC-DU-041',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    assignment_date: '2026-11-12',
    shift: '05:00-13:00',
    status: 'COMPLETED',
    phone: '+91 94358 11223',
  },
  {
    assignment_id: 2,
    guard_name: 'Bhaskar Saikia',
    guard_code: 'SEC-DU-055',
    hostel_name: "Padmanath Gohain Baruah Boys' Hostel (PNGB)",
    assignment_date: '2026-11-12',
    shift: '13:00-21:00',
    status: 'SCHEDULED',
    phone: '+91 98540 22334',
  },
  {
    assignment_id: 3,
    guard_name: 'Pratima Gogoi',
    guard_code: 'SEC-DU-082',
    hostel_name: "Joymoti Girls' Hostel",
    assignment_date: '2026-11-12',
    shift: '13:00-21:00',
    status: 'SCHEDULED',
    phone: '+91 97060 33445',
  },
];

// In-Memory & LocalStorage State Store
class DatabaseService {
  private hostels: Hostel[] = INITIAL_HOSTELS;
  private rooms: Room[] = INITIAL_ROOMS;
  private students: Student[] = INITIAL_STUDENTS;
  private applications: HostelApplication[] = INITIAL_APPLICATIONS;
  private complaints: Complaint[] = INITIAL_COMPLAINTS;
  private leaveRequests: LeaveRequest[] = INITIAL_LEAVE_REQUESTS;
  private gateLogs: GateLog[] = INITIAL_GATE_LOGS;
  private fees: FeeRecord[] = INITIAL_FEES;
  private notices: Notice[] = INITIAL_NOTICES;
  private notifications: NotificationItem[] = INITIAL_NOTIFICATIONS;
  private libraryLogs: LibraryVisitLog[] = INITIAL_LIBRARY_LOGS;
  private auditLogs: AuditLog[] = INITIAL_AUDIT_LOGS;
  private ncDcRecords: NcDcRecord[] = INITIAL_NC_DC_RECORDS;
  private academicResults: AcademicResult[] = INITIAL_ACADEMIC_RESULTS;
  private guardAssignments: GuardAssignment[] = INITIAL_GUARDS;

  constructor() {
    this.loadFromStorage();
  }

  private loadFromStorage() {
    try {
      const stored = localStorage.getItem('du_srms_database_v1');
      if (stored) {
        const parsed = JSON.parse(stored);
        if (parsed.hostels) this.hostels = parsed.hostels;
        if (parsed.rooms) this.rooms = parsed.rooms;
        if (parsed.students) this.students = parsed.students;
        if (parsed.applications) this.applications = parsed.applications;
        if (parsed.complaints) this.complaints = parsed.complaints;
        if (parsed.leaveRequests) this.leaveRequests = parsed.leaveRequests;
        if (parsed.gateLogs) this.gateLogs = parsed.gateLogs;
        if (parsed.fees) this.fees = parsed.fees;
        if (parsed.notices) this.notices = parsed.notices;
        if (parsed.notifications) this.notifications = parsed.notifications;
        if (parsed.libraryLogs) this.libraryLogs = parsed.libraryLogs;
        if (parsed.auditLogs) this.auditLogs = parsed.auditLogs;
      }
    } catch {
      // Fallback to initial seed
    }
  }

  private saveToStorage() {
    try {
      const data = {
        hostels: this.hostels,
        rooms: this.rooms,
        students: this.students,
        applications: this.applications,
        complaints: this.complaints,
        leaveRequests: this.leaveRequests,
        gateLogs: this.gateLogs,
        fees: this.fees,
        notices: this.notices,
        notifications: this.notifications,
        libraryLogs: this.libraryLogs,
        auditLogs: this.auditLogs,
      };
      localStorage.setItem('du_srms_database_v1', JSON.stringify(data));
    } catch {
      // Ignore storage errors
    }
  }

  // Getters
  getHostels() { return [...this.hostels]; }
  getRooms() { return [...this.rooms]; }
  getStudents() { return [...this.students]; }
  getApplications() { return [...this.applications]; }
  getComplaints() { return [...this.complaints]; }
  getLeaveRequests() { return [...this.leaveRequests]; }
  getGateLogs() { return [...this.gateLogs]; }
  getFees() { return [...this.fees]; }
  getNotices() { return [...this.notices]; }
  getNotifications() { return [...this.notifications]; }
  getLibraryLogs() { return [...this.libraryLogs]; }
  getAuditLogs() { return [...this.auditLogs]; }
  getNcDcRecords() { return [...this.ncDcRecords]; }
  getAcademicResults() { return [...this.academicResults]; }
  getGuardAssignments() { return [...this.guardAssignments]; }

  // Action methods
  addApplication(app: Omit<HostelApplication, 'application_id' | 'status'>) {
    const newApp: HostelApplication = {
      ...app,
      application_id: Date.now(),
      status: 'PENDING',
    };
    this.applications = [newApp, ...this.applications];
    this.addAuditLog('SUBMIT_APPLICATION', 'Hostel Applications', 'hostel_applications', newApp.application_id, `Application submitted by ${newApp.student_name}`);
    this.saveToStorage();
    return newApp;
  }

  decideApplication(application_id: number, decision: 'APPROVED' | 'REJECTED', remarks: string, decided_by_name: string) {
    this.applications = this.applications.map((app) =>
      app.application_id === application_id
        ? { ...app, status: decision, remarks }
        : app
    );
    this.addAuditLog('DECIDE_APPLICATION', 'Hostel Applications', 'admission_decisions', application_id, `${decision} application for ID ${application_id} by ${decided_by_name}`);
    this.saveToStorage();
  }

  addComplaint(complaint: Omit<Complaint, 'complaint_id' | 'complaint_date' | 'status'>) {
    const newComp: Complaint = {
      ...complaint,
      complaint_id: Date.now(),
      complaint_date: new Date().toISOString().replace('T', ' ').substring(0, 19),
      status: 'OPEN',
    };
    this.complaints = [newComp, ...this.complaints];
    this.addAuditLog('CREATE_COMPLAINT', 'Complaints', 'complaints', newComp.complaint_id, `Complaint filed: ${newComp.subject}`);
    this.saveToStorage();
    return newComp;
  }

  resolveComplaint(complaint_id: number, resolved_by: string, remarks: string) {
    this.complaints = this.complaints.map((c) =>
      c.complaint_id === complaint_id
        ? {
            ...c,
            status: 'RESOLVED',
            resolved_by,
            resolved_at: new Date().toISOString().replace('T', ' ').substring(0, 19),
            resolution_remarks: remarks,
          }
        : c
    );
    this.addAuditLog('RESOLVE_COMPLAINT', 'Complaints', 'complaints', complaint_id, `Complaint #${complaint_id} resolved by ${resolved_by}`);
    this.saveToStorage();
  }

  addLeaveRequest(req: Omit<LeaveRequest, 'leave_id' | 'application_date' | 'status'>) {
    const newReq: LeaveRequest = {
      ...req,
      leave_id: Date.now(),
      application_date: new Date().toISOString().replace('T', ' ').substring(0, 19),
      status: 'PENDING',
    };
    this.leaveRequests = [newReq, ...this.leaveRequests];
    this.addAuditLog('APPLY_LEAVE', 'Leave Management', 'leave_requests', newReq.leave_id, `Leave requested by ${newReq.student_name}`);
    this.saveToStorage();
    return newReq;
  }

  decideLeave(leave_id: number, decision: 'APPROVED' | 'REJECTED', approved_by: string, remarks: string) {
    this.leaveRequests = this.leaveRequests.map((l) =>
      l.leave_id === leave_id
        ? {
            ...l,
            status: decision,
            approved_by,
            approval_date: new Date().toISOString().replace('T', ' ').substring(0, 19),
            remarks,
          }
        : l
    );
    this.addAuditLog('DECIDE_LEAVE', 'Leave Management', 'leave_requests', leave_id, `Leave #${leave_id} ${decision} by ${approved_by}`);
    this.saveToStorage();
  }

  recordGateMovement(student_id: number, type: 'ENTRY' | 'EXIT', purpose: string, recorded_by: string) {
    const student = this.students.find((s) => s.student_id === student_id);
    if (!student) return null;

    const now = new Date().toISOString().replace('T', ' ').substring(0, 19);

    if (type === 'EXIT') {
      const newLog: GateLog = {
        gate_log_id: Date.now(),
        student_id,
        student_name: `${student.first_name} ${student.last_name}`,
        registration_no: student.registration_no,
        hostel_id: 1,
        hostel_name: student.hostel_name || "Padmanath Gohain Baruah Boys' Hostel",
        room_number: student.room_number || '204',
        exit_time: now,
        purpose,
        status: 'OUTSIDE',
        recorded_by,
      };
      this.gateLogs = [newLog, ...this.gateLogs];
      this.addAuditLog('GATE_EXIT', 'Campus Security', 'gate_entry_exit', newLog.gate_log_id, `Gate Exit recorded for ${student.first_name} ${student.last_name}`);
      this.saveToStorage();
      return newLog;
    } else {
      // Find active outside log or create new entry
      const existing = this.gateLogs.find((g) => g.student_id === student_id && g.status === 'OUTSIDE');
      if (existing) {
        this.gateLogs = this.gateLogs.map((g) =>
          g.gate_log_id === existing.gate_log_id
            ? { ...g, entry_time: now, status: 'INSIDE', remarks: 'Returned to campus' }
            : g
        );
      } else {
        const newLog: GateLog = {
          gate_log_id: Date.now(),
          student_id,
          student_name: `${student.first_name} ${student.last_name}`,
          registration_no: student.registration_no,
          hostel_id: 1,
          hostel_name: student.hostel_name || "Padmanath Gohain Baruah Boys' Hostel",
          room_number: student.room_number || '204',
          entry_time: now,
          purpose,
          status: 'INSIDE',
          recorded_by,
        };
        this.gateLogs = [newLog, ...this.gateLogs];
      }
      this.addAuditLog('GATE_ENTRY', 'Campus Security', 'gate_entry_exit', Date.now(), `Gate Entry recorded for ${student.first_name} ${student.last_name}`);
      this.saveToStorage();
      return true;
    }
  }

  recordLibraryScan(student_id: number, method: 'QR' | 'BARCODE' | 'CARD' = 'QR') {
    const student = this.students.find((s) => s.student_id === student_id);
    if (!student) return null;

    const now = new Date().toISOString().replace('T', ' ').substring(0, 19);
    const existing = this.libraryLogs.find((l) => l.student_id === student_id && l.visit_status === 'INSIDE');

    if (existing) {
      // Check-out
      const entryDate = new Date(existing.entry_time);
      const exitDate = new Date();
      const diffMins = Math.max(1, Math.round((exitDate.getTime() - entryDate.getTime()) / 60000));

      this.libraryLogs = this.libraryLogs.map((l) =>
        l.visit_id === existing.visit_id
          ? {
              ...l,
              exit_time: now,
              exit_method: method,
              visit_status: 'COMPLETED',
              duration_minutes: diffMins,
            }
          : l
      );
      this.addAuditLog('LIBRARY_CHECKOUT', 'Library Management', 'library_visit_logs', existing.visit_id, `Checked out: ${student.first_name} ${student.last_name} (${diffMins} mins)`);
      this.saveToStorage();
      return { action: 'CHECK_OUT', duration: diffMins };
    } else {
      // Check-in
      const newLog: LibraryVisitLog = {
        visit_id: Date.now(),
        student_id,
        student_name: `${student.first_name} ${student.last_name}`,
        registration_no: student.registration_no,
        department_name: student.department_name,
        entry_time: now,
        entry_method: method,
        visit_status: 'INSIDE',
      };
      this.libraryLogs = [newLog, ...this.libraryLogs];
      this.addAuditLog('LIBRARY_CHECKIN', 'Library Management', 'library_visit_logs', newLog.visit_id, `Checked in: ${student.first_name} ${student.last_name} at Reading Hall`);
      this.saveToStorage();
      return { action: 'CHECK_IN' };
    }
  }

  payFee(fee_id: number, amount: number, method: 'UPI' | 'CARD' | 'BANK_TRANSFER' | 'CASH' = 'UPI') {
    const fee = this.fees.find((f) => f.fee_id === fee_id);
    if (!fee) return null;

    const receiptNo = `DU-REC-${new Date().getFullYear()}-${Math.floor(100000 + Math.random() * 900000)}`;

    this.fees = this.fees.map((f) =>
      f.fee_id === fee_id
        ? {
            ...f,
            paid_amount: f.amount,
            status: 'PAID',
          }
        : f
    );

    this.addAuditLog('FEE_PAYMENT', 'Fees and Payments', 'payments', fee_id, `Payment received ₹${amount} via ${method}. Receipt #${receiptNo}`);
    this.saveToStorage();

    return {
      receiptNumber: receiptNo,
      amount,
      paidAt: new Date().toISOString(),
      method,
    };
  }

  private addAuditLog(action: string, module: string, table_name: string, record_id: number, details: string) {
    const log: AuditLog = {
      audit_id: Date.now(),
      user_name: 'Current Session User',
      role: 'AUTHENTICATED',
      action,
      module,
      table_name,
      record_id,
      details,
      ip_address: '14.139.215.10',
      created_at: new Date().toISOString().replace('T', ' ').substring(0, 19),
    };
    this.auditLogs = [log, ...this.auditLogs.slice(0, 99)];
  }

  resetToDefault() {
    localStorage.removeItem('du_srms_database_v1');
    this.hostels = INITIAL_HOSTELS;
    this.rooms = INITIAL_ROOMS;
    this.students = INITIAL_STUDENTS;
    this.applications = INITIAL_APPLICATIONS;
    this.complaints = INITIAL_COMPLAINTS;
    this.leaveRequests = INITIAL_LEAVE_REQUESTS;
    this.gateLogs = INITIAL_GATE_LOGS;
    this.fees = INITIAL_FEES;
    this.notices = INITIAL_NOTICES;
    this.notifications = INITIAL_NOTIFICATIONS;
    this.libraryLogs = INITIAL_LIBRARY_LOGS;
    this.auditLogs = INITIAL_AUDIT_LOGS;
  }
}

export const db = new DatabaseService();
