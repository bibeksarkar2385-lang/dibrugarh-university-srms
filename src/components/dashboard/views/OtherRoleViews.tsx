import React, { useState } from 'react';
import { db } from '../../../data/mockDatabase';
import {
  Building2,
  Users,
  Shield,
  GraduationCap,
  CalendarCheck,
  CreditCard,
  AlertCircle,
  FileText,
  DoorOpen,
  BookOpen,
  Terminal,
  CheckCircle2,
  XCircle,
  ArrowRight,
  Eye,
  ShieldAlert,
} from 'lucide-react';

// ==========================================
// 1. Vice-Chancellor Dashboard View
// ==========================================
export const ViceChancellorView: React.FC<{ onNavigateTab: (tab: string) => void }> = ({ onNavigateTab }) => {
  const hostels = db.getHostels();
  const students = db.getStudents();
  const fees = db.getFees();
  const complaints = db.getComplaints();

  const totalCap = hostels.reduce((a, b) => a + b.total_capacity, 0);
  const totalOcc = hostels.reduce((a, b) => a + (b.current_occupancy || 0), 0);
  const resolvedComplaints = complaints.filter((c) => c.status === 'RESOLVED').length;

  return (
    <div className="space-y-6">
      <div className="p-6 rounded-2xl bg-gradient-to-r from-[#101C36] via-[#17152B] to-[#D9A441]/40 text-white border border-amber-500/30 shadow-xl">
        <div className="text-[11px] font-mono text-amber-400 uppercase tracking-widest font-semibold mb-1">
          Office of the Vice-Chancellor · Executive University Overview
        </div>
        <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
          Executive Residential & Campus Oversight
        </h1>
        <p className="text-xs text-slate-300 mt-1 max-w-2xl">
          High-level institutional indicators for residential student welfare, research scholar lodging, statutory compliance, and university infrastructure.
        </p>
      </div>

      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 font-mono">
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Residential Hostels</div>
          <div className="text-3xl font-extrabold text-slate-900 tabular-nums">{hostels.length}</div>
          <div className="text-[11px] text-slate-400 mt-1">18 Statutory Halls</div>
        </div>
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Hostel Occupancy</div>
          <div className="text-3xl font-extrabold text-amber-600 tabular-nums">
            {Math.round((totalOcc / totalCap) * 100)}%
          </div>
          <div className="text-[11px] text-slate-400 mt-1">{totalOcc} / {totalCap} Beds</div>
        </div>
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Academic Pass Rate</div>
          <div className="text-3xl font-extrabold text-emerald-600 tabular-nums">98.4%</div>
          <div className="text-[11px] text-slate-400 mt-1">Hostel Scholar Average</div>
        </div>
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Grievance Redressal</div>
          <div className="text-3xl font-extrabold text-blue-700 tabular-nums">
            {resolvedComplaints} of {complaints.length}
          </div>
          <div className="text-[11px] text-slate-400 mt-1">SLA Benchmark: 48h</div>
        </div>
      </div>

      <div className="p-6 rounded-2xl bg-white border border-slate-200 shadow-sm">
        <h3 className="text-sm font-bold text-slate-900 uppercase font-mono tracking-wider mb-3">
          University Statutory Notices & Directives
        </h3>
        <p className="text-xs text-slate-600 mb-4">
          All hostels operate under the Dibrugarh University Residential Hostels Rules & Code of Conduct.
        </p>
        <div className="flex gap-3">
          <button
            onClick={() => onNavigateTab('notices')}
            className="px-4 py-2 rounded-lg bg-[#101C36] text-white text-xs font-bold uppercase tracking-wider hover:bg-slate-800"
          >
            Review Published Circulars
          </button>
        </div>
      </div>
    </div>
  );
};

// ==========================================
// 2. Registrar Dashboard View
// ==========================================
export const RegistrarView: React.FC<{ onNavigateTab: (tab: string) => void }> = ({ onNavigateTab }) => {
  const auditLogs = db.getAuditLogs();
  const students = db.getStudents();

  return (
    <div className="space-y-6">
      <div className="p-6 rounded-2xl bg-[#101C36] text-white border border-slate-700 shadow-xl">
        <div className="text-[11px] font-mono text-amber-400 uppercase tracking-widest font-semibold mb-1">
          Secretariat of the Registrar · Dibrugarh University
        </div>
        <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
          Administrative Records & Audit Inspection
        </h1>
        <p className="text-xs text-slate-300 mt-1">
          Comprehensive compliance monitoring, staff warden appointments, and live audit logs trace from <code className="font-mono text-amber-300">audit_logs</code>.
        </p>
      </div>

      <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
          <div className="flex items-center gap-2">
            <ShieldAlert className="w-5 h-5 text-amber-600" />
            <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
              System Audit Trail (audit_logs Table Trace)
            </h3>
          </div>
          <span className="text-xs font-mono text-slate-400">Total Entries: {auditLogs.length}</span>
        </div>

        <div className="space-y-3">
          {auditLogs.map((log) => (
            <div key={log.audit_id} className="p-3 rounded-xl border border-slate-200 bg-slate-50 text-xs">
              <div className="flex items-center justify-between font-mono font-bold text-slate-900 mb-1">
                <span className="text-blue-700">{log.action}</span>
                <span className="text-slate-400 text-[10px]">{log.created_at}</span>
              </div>
              <div className="text-slate-700">{log.details}</div>
              <div className="mt-1 pt-1 border-t border-slate-200/60 flex items-center justify-between text-[10px] text-slate-500 font-mono">
                <span>User: {log.user_name} ({log.role})</span>
                <span>IP: {log.ip_address}</span>
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
};

// ==========================================
// 3. Hostel Warden Dashboard View
// ==========================================
export const HostelWardenView: React.FC<{ onNavigateTab: (tab: string) => void }> = ({ onNavigateTab }) => {
  const leaves = db.getLeaveRequests();
  const complaints = db.getComplaints().filter((c) => c.hostel_id === 1);
  const students = db.getStudents().filter((s) => s.hostel_name?.includes('PNGB'));

  const handleLeaveDecision = (leaveId: number, decision: 'APPROVED' | 'REJECTED') => {
    db.decideLeave(leaveId, decision, 'Dr. Debasish Sharma (Warden)', `Action taken by Warden on ${new Date().toLocaleDateString()}`);
  };

  return (
    <div className="space-y-6">
      <div className="p-6 rounded-2xl bg-gradient-to-r from-[#101C36] via-[#1E3A8A] to-[#17152B] text-white border border-sky-400/30 shadow-xl">
        <div className="text-[11px] font-mono text-sky-300 uppercase tracking-widest font-semibold mb-1">
          Assigned Hostel: Padmanath Gohain Baruah Boys' Hostel (PNGB)
        </div>
        <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
          Hostel Warden Operations Console
        </h1>
        <p className="text-xs text-slate-300 mt-1">
          Warden In-Charge: <span className="font-bold text-white">Dr. Debasish Sharma</span> · Authorized Capacity: <span className="font-mono text-amber-400 font-bold">180 Beds</span> (168 Occupied)
        </p>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        {/* Pending Outstation Leave Applications */}
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
          <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
              Student Leave Pass Requests
            </h3>
            <span className="text-xs font-mono text-amber-600 font-bold">Warden Sign-off</span>
          </div>

          <div className="space-y-3">
            {leaves.map((l) => (
              <div key={l.leave_id} className="p-4 rounded-xl border border-slate-200 bg-slate-50 text-xs">
                <div className="flex items-center justify-between font-bold text-slate-900 mb-1">
                  <span>{l.student_name} ({l.registration_no})</span>
                  <span className={`text-[10px] px-2 py-0.5 rounded font-mono ${l.status === 'APPROVED' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`}>
                    {l.status}
                  </span>
                </div>
                <div className="text-slate-600 mb-2">{l.reason}</div>
                <div className="text-[11px] text-slate-500 font-mono mb-3">
                  Duration: {l.start_date} to {l.end_date} · Guardian Phone: {l.parent_contact}
                </div>

                {l.status === 'PENDING' && (
                  <div className="flex items-center gap-2 pt-2 border-t border-slate-200">
                    <button
                      onClick={() => handleLeaveDecision(l.leave_id, 'APPROVED')}
                      className="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs flex items-center gap-1 cursor-pointer"
                    >
                      <CheckCircle2 className="w-3.5 h-3.5" />
                      <span>Approve Pass</span>
                    </button>
                    <button
                      onClick={() => handleLeaveDecision(l.leave_id, 'REJECTED')}
                      className="px-3 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs flex items-center gap-1 cursor-pointer"
                    >
                      <XCircle className="w-3.5 h-3.5" />
                      <span>Reject</span>
                    </button>
                  </div>
                )}
              </div>
            ))}
          </div>
        </div>

        {/* Hostel Maintenance Grievances */}
        <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
          <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
              Hostel Grievances & Repairs
            </h3>
            <button
              onClick={() => onNavigateTab('complaints')}
              className="text-xs font-semibold text-blue-700 hover:underline"
            >
              All Grievances →
            </button>
          </div>

          <div className="space-y-3">
            {complaints.map((c) => (
              <div key={c.complaint_id} className="p-3.5 rounded-xl border border-slate-200 bg-slate-50 text-xs">
                <div className="flex items-center justify-between font-bold text-slate-900 mb-1">
                  <span>{c.subject}</span>
                  <span className="text-[10px] font-mono px-2 py-0.5 rounded bg-amber-100 text-amber-800">
                    {c.status}
                  </span>
                </div>
                <p className="text-slate-600 mb-1">{c.description}</p>
                <div className="text-[11px] text-slate-500 font-mono">
                  Room {c.room_number} · Filed by {c.student_name}
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
};

// ==========================================
// 4. Parent Dashboard View
// ==========================================
export const ParentView: React.FC = () => {
  const student = db.getStudents()[0]; // Bibek Sarkar
  const fees = db.getFees().filter((f) => f.student_id === student.student_id);
  const leaves = db.getLeaveRequests().filter((l) => l.student_id === student.student_id);

  return (
    <div className="space-y-6">
      <div className="p-6 rounded-2xl bg-gradient-to-r from-[#101C36] via-[#1E293B] to-[#78350F]/50 text-white border border-amber-600/30 shadow-xl">
        <div className="text-[11px] font-mono text-amber-400 uppercase tracking-widest font-semibold mb-1">
          Parent Connect & Safety Portal · Family Link
        </div>
        <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
          Welcome, Mr. Nityananda Sarkar
        </h1>
        <p className="text-xs text-slate-300 mt-1">
          Monitoring authorized ward: <span className="font-bold text-white font-mono">{student.first_name} {student.last_name}</span> (MCA, Roll {student.roll_no})
        </p>
      </div>

      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 font-mono">
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Ward Gate Status</div>
          <div className="text-2xl font-extrabold text-emerald-700">INSIDE CAMPUS</div>
          <div className="text-[11px] text-slate-400 mt-1">PNGB Hostel Room 204</div>
        </div>
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Hostel Attendance</div>
          <div className="text-3xl font-extrabold text-emerald-600 tabular-nums">96.2%</div>
          <div className="text-[11px] text-slate-400 mt-1">Satisfactory Standing</div>
        </div>
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Academic CGPA</div>
          <div className="text-3xl font-extrabold text-amber-600 tabular-nums">8.84</div>
          <div className="text-[11px] text-slate-400 mt-1">First Class Distinction</div>
        </div>
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Mess Dues Status</div>
          <div className="text-2xl font-extrabold text-amber-600 font-mono">₹3,200 Due</div>
          <div className="text-[11px] text-slate-400 mt-1">Due Date: 15 Nov 2026</div>
        </div>
      </div>

      <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider mb-3">
          Verified Outstation Leaves & Hostel Passes
        </h3>
        <div className="space-y-3">
          {leaves.map((l) => (
            <div key={l.leave_id} className="p-3.5 rounded-xl border border-slate-200 bg-slate-50 text-xs">
              <div className="flex items-center justify-between font-bold text-slate-900 font-mono mb-1">
                <span>{l.start_date} to {l.end_date}</span>
                <span className="text-[10px] px-2 py-0.5 rounded bg-emerald-100 text-emerald-800">
                  {l.status}
                </span>
              </div>
              <p className="text-slate-600">{l.reason}</p>
              <div className="text-[11px] text-slate-500 font-mono mt-1">
                Approved by {l.approved_by}
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
};

// ==========================================
// 5. Head of Department (HOD) & Faculty View
// ==========================================
export const HodView: React.FC = () => {
  const students = db.getStudents().filter((s) => s.department_name.includes('Computer Science'));
  const ncDc = db.getNcDcRecords();

  return (
    <div className="space-y-6">
      <div className="p-6 rounded-2xl bg-gradient-to-r from-[#101C36] via-[#1E1B4B] to-[#312E81] text-white border border-indigo-400/30 shadow-xl">
        <div className="text-[11px] font-mono text-indigo-300 uppercase tracking-widest font-semibold mb-1">
          Centre for Computer Science and Applications (CCSA)
        </div>
        <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
          HOD Academic & Residential Monitoring Portal
        </h1>
        <p className="text-xs text-indigo-100 mt-1">
          Department Head: <span className="font-bold text-white">Prof. Tazid Ali</span> · Programs: MCA, BCA, PGDCA, Ph.D.
        </p>
      </div>

      <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider mb-4">
          Residential Student Academic Overview (v_student_academic_overview)
        </h3>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-600 font-mono uppercase text-[11px] border-b border-slate-200">
              <tr>
                <th className="py-2.5 px-3">Student Name</th>
                <th className="py-2.5 px-3">Reg No</th>
                <th className="py-2.5 px-3">Programme</th>
                <th className="py-2.5 px-3 text-right">SGPA</th>
                <th className="py-2.5 px-3 text-right">CGPA</th>
                <th className="py-2.5 px-3">Hostel</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {students.map((s) => (
                <tr key={s.student_id} className="hover:bg-slate-50">
                  <td className="py-3 px-3 font-semibold text-slate-900">{s.first_name} {s.last_name}</td>
                  <td className="py-3 px-3 font-mono text-slate-600">{s.registration_no}</td>
                  <td className="py-3 px-3">{s.program_name}</td>
                  <td className="py-3 px-3 text-right font-mono font-bold text-slate-900">{s.sgpa}</td>
                  <td className="py-3 px-3 text-right font-mono font-bold text-amber-600">{s.cgpa}</td>
                  <td className="py-3 px-3 text-slate-600">{s.hostel_name} Rm {s.room_number}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};

// ==========================================
// 6. System Administrator View
// ==========================================
export const SystemAdminView: React.FC = () => {
  const auditLogs = db.getAuditLogs();

  return (
    <div className="space-y-6 font-mono">
      <div className="p-6 rounded-2xl bg-[#090D16] text-white border border-emerald-500/30 shadow-xl">
        <div className="text-[11px] text-emerald-400 uppercase tracking-widest font-semibold mb-1">
          Dibrugarh University IT Cell · Database Core Console
        </div>
        <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
          System Administration & RBAC Schema Engine
        </h1>
        <p className="text-xs text-slate-400 mt-1">
          MySQL Schema Status: <span className="text-emerald-400 font-bold">42 Tables · 9 Active Views · InnoDB UTF8MB4</span>
        </p>
      </div>

      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 text-xs">
        <div className="p-4 bg-white border border-slate-200 rounded-xl">
          <div className="text-slate-500">Database Engine</div>
          <div className="text-base font-bold text-slate-900">MySQL 9.6 / 8.0</div>
        </div>
        <div className="p-4 bg-white border border-slate-200 rounded-xl">
          <div className="text-slate-500">Database Tables</div>
          <div className="text-base font-bold text-emerald-700">42 Tables</div>
        </div>
        <div className="p-4 bg-white border border-slate-200 rounded-xl">
          <div className="text-slate-500">Database Views</div>
          <div className="text-base font-bold text-blue-700">9 Views</div>
        </div>
        <div className="p-4 bg-white border border-slate-200 rounded-xl">
          <div className="text-slate-500">Active Roles</div>
          <div className="text-base font-bold text-purple-700">14 Roles (RBAC)</div>
        </div>
      </div>

      <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm text-xs">
        <h3 className="text-sm font-bold text-slate-900 uppercase tracking-wider mb-3">
          Security Auditing Stream
        </h3>
        <div className="space-y-2">
          {auditLogs.slice(0, 5).map((log) => (
            <div key={log.audit_id} className="p-2.5 rounded bg-slate-50 border border-slate-200 flex justify-between items-center">
              <span>[{log.created_at}] {log.user_name} ({log.role}): {log.details}</span>
              <span className="text-slate-400 font-bold">{log.ip_address}</span>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
};
