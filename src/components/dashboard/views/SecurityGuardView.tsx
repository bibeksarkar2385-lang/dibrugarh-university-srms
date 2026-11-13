import React, { useState } from 'react';
import { db } from '../../../data/mockDatabase';
import {
  DoorOpen,
  QrCode,
  ShieldAlert,
  Search,
  CheckCircle2,
  Clock,
  User,
  ArrowRight,
  LogOut,
  LogIn,
} from 'lucide-react';

export const SecurityGuardView: React.FC = () => {
  const [studentSearch, setStudentSearch] = useState('');
  const [selectedPurpose, setSelectedPurpose] = useState('Central Library study session');
  const [scanMessage, setScanMessage] = useState<string | null>(null);

  const students = db.getStudents();
  const gateLogs = db.getGateLogs();

  const insideCount = gateLogs.filter((g) => g.status === 'INSIDE').length;
  const outsideCount = gateLogs.filter((g) => g.status === 'OUTSIDE').length;

  const handleRecordMovement = (studentId: number, type: 'ENTRY' | 'EXIT') => {
    const student = students.find((s) => s.student_id === studentId);
    if (!student) return;

    db.recordGateMovement(studentId, type, selectedPurpose, 'Dinesh Sonowal (Gate 1 Guard)');
    setScanMessage(`Turnstile ${type} authorized: ${student.first_name} ${student.last_name} (${student.registration_no})`);
    setTimeout(() => setScanMessage(null), 4000);
  };

  const filteredStudents = students.filter(
    (s) =>
      s.first_name.toLowerCase().includes(studentSearch.toLowerCase()) ||
      s.last_name.toLowerCase().includes(studentSearch.toLowerCase()) ||
      s.registration_no.toLowerCase().includes(studentSearch.toLowerCase())
  );

  return (
    <div className="space-y-6">
      {/* Header Banner */}
      <div className="p-6 rounded-2xl bg-zinc-950 text-white border border-red-500/30 shadow-xl">
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <div className="text-[11px] font-mono text-red-400 uppercase tracking-widest font-semibold mb-1">
              Main Campus Gate 1 & Hostel Perimeter Turnstiles
            </div>
            <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight font-mono">
              Campus Security & Gate Turnstile Terminal
            </h1>
            <p className="text-xs text-zinc-400 mt-1">
              Active Shift: <span className="text-zinc-200 font-mono font-bold">13:00 - 21:00 (Afternoon Shift)</span> · Guard In-Charge: <span className="text-zinc-200 font-bold">Dinesh Sonowal</span>
            </p>
          </div>

          <div className="flex items-center gap-3">
            <div className="px-3.5 py-2 rounded-xl bg-zinc-900 border border-zinc-800 text-xs font-mono">
              <span className="text-zinc-500 block text-[10px]">Curfew Deadline:</span>
              <span className="text-amber-400 font-bold">20:30 hrs (8:30 PM)</span>
            </div>
          </div>
        </div>
      </div>

      {/* Turnstile Counters */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4 font-mono">
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Students Inside</div>
          <div className="text-3xl font-extrabold text-emerald-600 tabular-nums">{insideCount}</div>
          <div className="text-[11px] text-slate-400 mt-1">Safe inside residential zone</div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Students Outside Gate</div>
          <div className="text-3xl font-extrabold text-rose-600 tabular-nums">{outsideCount}</div>
          <div className="text-[11px] text-slate-400 mt-1">Curfew tracking active</div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Turnstile Scans Today</div>
          <div className="text-3xl font-extrabold text-blue-700 tabular-nums">{gateLogs.length}</div>
          <div className="text-[11px] text-slate-400 mt-1">Verified Movements</div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Turnstile Health</div>
          <div className="text-2xl font-extrabold text-emerald-600">ONLINE</div>
          <div className="text-[11px] text-slate-400 mt-1">NFC/Barcode/QR Ready</div>
        </div>
      </div>

      {/* Turnstile QR / Barcode Scanner Simulator */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {/* Left 7 Cols: Quick Student Movement Logger */}
        <div className="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
          <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <div className="flex items-center gap-2">
              <QrCode className="w-5 h-5 text-red-600" />
              <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
                Turnstile ID / Barcode Movement Logger
              </h3>
            </div>
            <span className="text-[11px] font-mono text-slate-400">View: gate_entry_exit</span>
          </div>

          {/* Scanner Feedback Toast */}
          {scanMessage && (
            <div className="mb-4 p-3 rounded-xl bg-emerald-50 border border-emerald-400/60 text-emerald-900 text-xs font-mono flex items-center gap-2">
              <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
              <span>{scanMessage}</span>
            </div>
          )}

          {/* Search student */}
          <div className="mb-4">
            <label className="text-xs font-semibold text-slate-700 block mb-1">
              Search Resident by Registration No or Name
            </label>
            <div className="relative">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                placeholder="e.g. DU/MCA/2024/042 or Bibek..."
                value={studentSearch}
                onChange={(e) => setStudentSearch(e.target.value)}
                className="w-full pl-9 pr-4 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-red-500 font-mono"
              />
            </div>
          </div>

          <div className="mb-4">
            <label className="text-xs font-semibold text-slate-700 block mb-1">
              Movement Purpose / Destination
            </label>
            <select
              value={selectedPurpose}
              onChange={(e) => setSelectedPurpose(e.target.value)}
              className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-red-500"
            >
              <option value="Central Library study session">Lakshminath Bezbaroa Central Library</option>
              <option value="Academic Dept Lab / Lectures">Academic Department Laboratory / Seminar</option>
              <option value="University Chowk Market / Essentials">University Chowk Market (Provisions)</option>
              <option value="Sports Pavilion / Gym">University Sports Pavilion / Ground</option>
              <option value="Medical Emergency / University Health Centre">University Health Centre</option>
            </select>
          </div>

          {/* Quick Click Students List */}
          <div className="space-y-2 max-h-60 overflow-y-auto">
            {filteredStudents.slice(0, 4).map((s) => (
              <div
                key={s.student_id}
                className="p-3 rounded-xl border border-slate-200 bg-slate-50 flex items-center justify-between text-xs"
              >
                <div>
                  <div className="font-bold text-slate-900 font-mono">
                    {s.first_name} {s.last_name}
                  </div>
                  <div className="text-[11px] text-slate-500 font-mono">
                    {s.registration_no} · {s.hostel_name} Room {s.room_number}
                  </div>
                </div>

                <div className="flex items-center gap-2">
                  <button
                    onClick={() => handleRecordMovement(s.student_id, 'EXIT')}
                    className="px-2.5 py-1.5 rounded-lg text-[11px] font-bold uppercase tracking-wider bg-rose-600 hover:bg-rose-500 text-white flex items-center gap-1 cursor-pointer"
                  >
                    <LogOut className="w-3 h-3" />
                    <span>Exit (Out)</span>
                  </button>
                  <button
                    onClick={() => handleRecordMovement(s.student_id, 'ENTRY')}
                    className="px-2.5 py-1.5 rounded-lg text-[11px] font-bold uppercase tracking-wider bg-emerald-600 hover:bg-emerald-500 text-white flex items-center gap-1 cursor-pointer"
                  >
                    <LogIn className="w-3 h-3" />
                    <span>Entry (In)</span>
                  </button>
                </div>
              </div>
            ))}
          </div>
        </div>

        {/* Right 5 Cols: Live Gate Activity Stream */}
        <div className="lg:col-span-5 bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
          <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
            <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
              Live Gate Movements Log
            </h3>
            <span className="text-[11px] font-mono text-emerald-600 font-bold">Real-time Stream</span>
          </div>

          <div className="space-y-3 max-h-96 overflow-y-auto">
            {gateLogs.map((log) => (
              <div
                key={log.gate_log_id}
                className="p-3 rounded-xl border border-slate-200 bg-slate-50/70 text-xs"
              >
                <div className="flex items-center justify-between font-bold text-slate-900 font-mono">
                  <span>{log.student_name}</span>
                  <span
                    className={`text-[10px] px-2 py-0.5 rounded ${
                      log.status === 'INSIDE'
                        ? 'bg-emerald-100 text-emerald-800'
                        : 'bg-rose-100 text-rose-800'
                    }`}
                  >
                    {log.status}
                  </span>
                </div>
                <div className="text-[11px] text-slate-600 mt-0.5">{log.purpose}</div>
                <div className="text-[10px] font-mono text-slate-400 mt-2 flex items-center justify-between">
                  <span>{log.entry_time ? `In: ${log.entry_time}` : `Out: ${log.exit_time}`}</span>
                  <span>{log.room_number ? `Rm ${log.room_number}` : ''}</span>
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
};
