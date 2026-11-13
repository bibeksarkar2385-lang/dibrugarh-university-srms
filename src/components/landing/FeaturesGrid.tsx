import React, { useState } from 'react';
import {
  BedDouble,
  Users,
  CalendarCheck,
  GraduationCap,
  CreditCard,
  AlertCircle,
  Clock,
  DoorOpen,
  BookOpen,
  ShieldAlert,
  Smartphone,
  BarChart3,
  Check,
} from 'lucide-react';

interface FeatureItem {
  id: number;
  icon: React.ComponentType<{ className?: string }>;
  title: string;
  tagline: string;
  description: string;
  dbTable: string;
  features: string[];
}

export const FEATURES: FeatureItem[] = [
  {
    id: 1,
    icon: BedDouble,
    title: 'Smart Hostel Allocation',
    tagline: 'Database Trigger Guarded',
    description: 'Automated room allotment checking capacity constraints, distance from home, and academic merit without double-allocation.',
    dbTable: 'room_allocations, v_room_occupancy',
    features: ['Trigger trg_before_room_allocation enforcement', 'Real-time bed availability matrix', 'Automated allotment order slips'],
  },
  {
    id: 2,
    icon: Users,
    title: 'Student Directory & Profiles',
    tagline: 'Comprehensive Student Records',
    description: 'Centralised repository of student biodata, emergency guardian contacts, blood groups, and session enrolments.',
    dbTable: 'students, student_profile_details',
    features: ['Department & program mapping', 'Verification workflow by Warden/Staff', 'Residential status tracking'],
  },
  {
    id: 3,
    icon: CalendarCheck,
    title: 'Hostel Attendance Monitoring',
    tagline: 'Daily Curfew Roll Call',
    description: 'Digital roll call conducted nightly by Prefects and Wardens with timestamps and status categorisation.',
    dbTable: 'hostel_attendance',
    features: ['PRESENT, ABSENT, LATE, ON_LEAVE statuses', 'Automated monthly percentage calculation', 'Instant SMS / email alert to guardians'],
  },
  {
    id: 4,
    icon: GraduationCap,
    title: 'Academic Performance & NC/DC',
    tagline: 'Holistic Scholar Welfare',
    description: 'Tracks semester-wise SGPA, CGPA trends, classroom attendance, and Non-Collegiate / Disciplinary committee records.',
    dbTable: 'student_academic_results, student_nc_dc_records',
    features: ['Automatic view v_student_academic_overview', 'Early academic intervention alerts', 'Disciplinary resolution tracking'],
  },
  {
    id: 5,
    icon: CreditCard,
    title: 'Mess & Hostel Fee Management',
    tagline: 'Transparent Digital Accounting',
    description: 'Real-time calculation of seat rent, electricity dues, and monthly mess advances with instant receipt generation.',
    dbTable: 'fees, payments, receipts, v_student_fee_balance',
    features: ['UPI, Net Banking, and Bank Challan receipts', 'Automated fee balance reconciliation', 'Downloadable PDF-styled cash receipts'],
  },
  {
    id: 6,
    icon: AlertCircle,
    title: 'Complaint & Maintenance Desk',
    tagline: 'SLA-Driven Grievance Redressal',
    description: 'Students lodge maintenance issues across Electrical, Food, Water, and Hygiene with live ticket escalation.',
    dbTable: 'complaints',
    features: ['Warden & estate branch assignment', 'Status transitions: OPEN → IN_PROGRESS → RESOLVED', 'Student verification on resolution'],
  },
  {
    id: 7,
    icon: Clock,
    title: 'Student Leave Pass Management',
    tagline: 'Parent-Verified Digital Outstation',
    description: 'Digital leave request pipeline with guardian contact verification, approval timestamps, and return verification.',
    dbTable: 'leave_requests, v_students_on_leave',
    features: ['Date range validation (end_date >= start_date)', 'Warden approval sign-off', 'Automated gate pass generation'],
  },
  {
    id: 8,
    icon: DoorOpen,
    title: 'Gate Entry & Exit Tracking',
    tagline: '24/7 Campus Turnstile Audit',
    description: 'Instant logging of campus departures and arrivals by security guards with late-entry curfew enforcement.',
    dbTable: 'gate_entry_exit, v_students_currently_outside',
    features: ['Live tracking: INSIDE vs OUTSIDE', 'Curfew overrun alerts after 8:30 PM', 'Real-time security log inspection'],
  },
  {
    id: 9,
    icon: BookOpen,
    title: 'Library Study Tracking',
    tagline: 'Lakshminath Bezbaroa Library Link',
    description: 'Turnstile check-in and check-out tracking student reading hall visits, study duration, and reading habits.',
    dbTable: 'library_visit_logs, v_library_study_summary',
    features: ['QR & barcode scanner simulation', 'Total completed study minutes counter', 'Department-wise study analytics'],
  },
  {
    id: 10,
    icon: ShieldAlert,
    title: 'Security Guard Shift Management',
    tagline: 'Campus Perimeter Vigilance',
    description: 'Assigns security guards across three statutory 8-hour shifts across entrance gates and hostel check-posts.',
    dbTable: 'security_guards, guard_assignments',
    features: ['Shifts: 05:00-13:00, 13:00-21:00, 21:00-05:00', 'Guard duty rosters & attendance', 'Shift hand-over incident logging'],
  },
  {
    id: 11,
    icon: Smartphone,
    title: 'Parent Connect & Safety Updates',
    tagline: 'Direct Family Transparency',
    description: 'Enables parents to track their ward’s hostel room, verified attendance, fee clearance, and outstation leaves.',
    dbTable: 'parents, parent_student_relationships',
    features: ['Authorized ward-only visibility', 'Direct emergency warden contact hotline', 'Instant leave approval transparency'],
  },
  {
    id: 12,
    icon: BarChart3,
    title: 'Reports & Analytical Audits',
    tagline: 'Data-Driven Institutional Planning',
    description: 'Comprehensive audit trails and analytical charts for hostel occupancy, fee collections, and maintenance speed.',
    dbTable: 'audit_logs, academic_semesters',
    features: ['Full MySQL audit_logs trace with IP & user agent', 'Hostel-wise occupancy visualization', 'Executive PDF summaries for Registrar'],
  },
];

export const FeaturesGrid: React.FC = () => {
  const [selectedFeature, setSelectedFeature] = useState<FeatureItem>(FEATURES[0]);

  return (
    <section id="features" className="py-24 bg-slate-50 border-b border-slate-200">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        <div className="text-center max-w-3xl mx-auto mb-16">
          <div className="text-xs font-bold uppercase tracking-widest text-amber-600 font-mono mb-2">
            Comprehensive Functional Architecture
          </div>
          <h2 className="text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-slate-900 leading-tight">
            12 Enterprise Residential Modules
          </h2>
          <p className="mt-4 text-base sm:text-lg text-slate-600">
            Engineered with strict foreign-key integrity and SQL database constraints matching the srms_schema.sql specifications.
          </p>
        </div>

        {/* 12-Card Grid */}
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          {FEATURES.map((feat) => {
            const Icon = feat.icon;
            const isSelected = selectedFeature.id === feat.id;
            return (
              <div
                key={feat.id}
                onClick={() => setSelectedFeature(feat)}
                className={`p-6 rounded-2xl transition-all duration-300 cursor-pointer border ${
                  isSelected
                    ? 'bg-white border-amber-500 shadow-xl ring-2 ring-amber-500/20'
                    : 'bg-white/80 hover:bg-white border-slate-200 hover:border-slate-300 shadow-sm hover:shadow-md'
                }`}
              >
                <div className="flex items-start justify-between mb-4">
                  <div
                    className={`w-12 h-12 rounded-xl flex items-center justify-center transition-colors ${
                      isSelected ? 'bg-[#101C36] text-amber-400' : 'bg-slate-100 text-slate-700'
                    }`}
                  >
                    <Icon className="w-6 h-6" />
                  </div>
                  <span className="text-[11px] font-mono text-slate-400">0{feat.id}</span>
                </div>

                <div className="text-[11px] font-semibold text-amber-600 uppercase tracking-wider font-mono">
                  {feat.tagline}
                </div>
                <h3 className="text-lg font-bold text-slate-900 mt-1 mb-2">{feat.title}</h3>
                <p className="text-xs text-slate-600 leading-relaxed mb-4">{feat.description}</p>

                <div className="pt-3 border-t border-slate-100 space-y-1.5">
                  {feat.features.map((item, idx) => (
                    <div key={idx} className="flex items-center gap-2 text-xs text-slate-700">
                      <Check className="w-3.5 h-3.5 text-emerald-600 shrink-0" />
                      <span>{item}</span>
                    </div>
                  ))}
                </div>

                <div className="mt-4 pt-2 flex items-center justify-between text-[10px] font-mono text-slate-400 border-t border-dashed border-slate-200">
                  <span>SQL:</span>
                  <span className="truncate max-w-[200px] text-slate-500 font-medium">{feat.dbTable}</span>
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
};
