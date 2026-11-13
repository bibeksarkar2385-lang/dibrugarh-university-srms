import React, { useState } from 'react';
import { db } from '../../../data/mockDatabase';
import {
  BookOpen,
  QrCode,
  Users,
  Clock,
  Search,
  CheckCircle2,
  LogIn,
  LogOut,
  Sparkles,
} from 'lucide-react';

export const LibraryStaffView: React.FC = () => {
  const [studentSearch, setStudentSearch] = useState('');
  const [scanToast, setScanToast] = useState<string | null>(null);

  const students = db.getStudents();
  const libraryLogs = db.getLibraryLogs();

  const insideLogs = libraryLogs.filter((l) => l.visit_status === 'INSIDE');
  const totalCompletedMins = libraryLogs.reduce((acc, l) => acc + (l.duration_minutes || 0), 0);

  const handleScan = (studentId: number) => {
    const student = students.find((s) => s.student_id === studentId);
    if (!student) return;

    const res = db.recordLibraryScan(studentId, 'QR');
    if (res?.action === 'CHECK_IN') {
      setScanToast(`Check-In Approved: ${student.first_name} ${student.last_name} entering 2nd Floor Reading Hall.`);
    } else if (res?.action === 'CHECK_OUT') {
      setScanToast(`Check-Out Completed: ${student.first_name} ${student.last_name}. Study Session: ${res.duration} minutes.`);
    }
    setTimeout(() => setScanToast(null), 4000);
  };

  const filteredStudents = students.filter(
    (s) =>
      s.first_name.toLowerCase().includes(studentSearch.toLowerCase()) ||
      s.last_name.toLowerCase().includes(studentSearch.toLowerCase()) ||
      s.registration_no.toLowerCase().includes(studentSearch.toLowerCase())
  );

  return (
    <div className="space-y-6">
      {/* Banner */}
      <div className="p-6 rounded-2xl bg-gradient-to-r from-[#101C36] via-[#164E63] to-[#0E7490] text-white border border-cyan-500/30 shadow-xl">
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <div className="text-[11px] font-mono text-cyan-300 uppercase tracking-widest font-semibold mb-1">
              Lakshminath Bezbaroa Central Library · Reading Hall Access Desk
            </div>
            <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
              Library Check-In & Study Duration Terminal
            </h1>
            <p className="text-xs text-cyan-100 mt-1 max-w-xl">
              Automated logging of student study hours, reading hall capacity, and digital card/QR turnstile entries.
            </p>
          </div>

          <div className="flex items-center gap-2">
            <span className="text-xs font-mono bg-cyan-950/60 border border-cyan-400/40 px-3 py-1.5 rounded-lg text-cyan-300">
              Total Reading Hall Capacity: 250 Seats
            </span>
          </div>
        </div>
      </div>

      {/* KPI Stats */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 font-mono">
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Currently Inside Hall</div>
          <div className="text-3xl font-extrabold text-cyan-600 tabular-nums">{insideLogs.length}</div>
          <div className="text-[11px] text-slate-400 mt-1">Active studying scholars</div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Available Reading Seats</div>
          <div className="text-3xl font-extrabold text-emerald-600 tabular-nums">
            {250 - insideLogs.length}
          </div>
          <div className="text-[11px] text-slate-400 mt-1">Air-conditioned 2nd floor</div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Total Logged Study Time</div>
          <div className="text-3xl font-extrabold text-blue-700 tabular-nums">
            {totalCompletedMins}m
          </div>
          <div className="text-[11px] text-slate-400 mt-1">
            View: v_library_study_summary
          </div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Total Visits Recorded</div>
          <div className="text-3xl font-extrabold text-slate-900 tabular-nums">
            {libraryLogs.length}
          </div>
          <div className="text-[11px] text-slate-400 mt-1">Today's scan entries</div>
        </div>
      </div>

      {/* Main Terminal Scanner */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {/* Left 7 Cols: Check-In / Check-Out Simulator */}
        <div className="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
          <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <div className="flex items-center gap-2">
              <QrCode className="w-5 h-5 text-cyan-600" />
              <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
                Digital ID & QR Access Scanner
              </h3>
            </div>
            <span className="text-[11px] font-mono text-slate-400">Turnstile Scanner</span>
          </div>

          {scanToast && (
            <div className="mb-4 p-3 rounded-xl bg-cyan-50 border border-cyan-400/60 text-cyan-900 text-xs font-mono flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 text-cyan-600 shrink-0" />
              <span>{scanToast}</span>
            </div>
          )}

          <div className="mb-4">
            <label className="text-xs font-semibold text-slate-700 block mb-1">
              Scan or Search Student for Library Access
            </label>
            <div className="relative">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                placeholder="Scan Barcode or type Name / Reg No..."
                value={studentSearch}
                onChange={(e) => setStudentSearch(e.target.value)}
                className="w-full pl-9 pr-4 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-cyan-500 font-mono"
              />
            </div>
          </div>

          <div className="space-y-2.5">
            {filteredStudents.map((s) => {
              const isInside = insideLogs.some((l) => l.student_id === s.student_id);
              return (
                <div
                  key={s.student_id}
                  className="p-3 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-between text-xs"
                >
                  <div>
                    <div className="font-bold text-slate-900 font-mono">
                      {s.first_name} {s.last_name}
                    </div>
                    <div className="text-[11px] text-slate-500 font-mono">
                      {s.registration_no} · {s.department_name}
                    </div>
                  </div>

                  <button
                    onClick={() => handleScan(s.student_id)}
                    className={`px-3 py-1.5 rounded-lg text-xs font-bold uppercase tracking-wider flex items-center gap-1.5 transition-colors cursor-pointer ${
                      isInside
                        ? 'bg-amber-500 hover:bg-amber-400 text-slate-950 shadow-sm'
                        : 'bg-cyan-600 hover:bg-cyan-500 text-white shadow-sm'
                    }`}
                  >
                    {isInside ? (
                      <>
                        <LogOut className="w-3.5 h-3.5" />
                        <span>Check Out</span>
                      </>
                    ) : (
                      <>
                        <LogIn className="w-3.5 h-3.5" />
                        <span>Check In</span>
                      </>
                    )}
                  </button>
                </div>
              );
            })}
          </div>
        </div>

        {/* Right 5 Cols: Active Visitors & Session Logs */}
        <div className="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
          <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
              Recent Library Logins
            </h3>
            <span className="text-[11px] font-mono text-cyan-600 font-bold">L. Bezbaroa</span>
          </div>

          <div className="space-y-3 max-h-96 overflow-y-auto">
            {libraryLogs.map((log) => (
              <div key={log.visit_id} className="p-3 rounded-xl border border-slate-200 bg-slate-50/70 text-xs">
                <div className="flex items-center justify-between font-bold text-slate-900 font-mono">
                  <span>{log.student_name}</span>
                  <span
                    className={`text-[10px] px-2 py-0.5 rounded ${
                      log.visit_status === 'INSIDE'
                        ? 'bg-cyan-100 text-cyan-800'
                        : 'bg-slate-200 text-slate-700'
                    }`}
                  >
                    {log.visit_status}
                  </span>
                </div>
                <div className="text-[11px] text-slate-600 mt-0.5">{log.department_name}</div>
                <div className="text-[10px] font-mono text-slate-400 mt-2 flex items-center justify-between">
                  <span>{log.entry_time}</span>
                  <span className="font-bold text-cyan-700">
                    {log.duration_minutes ? `${log.duration_minutes} Mins` : 'Active'}
                  </span>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
};
