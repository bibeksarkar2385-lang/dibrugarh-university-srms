import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { CalendarCheck, Check, Clock, UserX, AlertCircle, Save } from 'lucide-react';

export const AttendanceModule: React.FC = () => {
  const [selectedDate, setSelectedDate] = useState('2026-11-12');
  const [selectedHostel, setSelectedHostel] = useState('PNGB');
  const [attendanceState, setAttendanceState] = useState<Record<number, 'PRESENT' | 'ABSENT' | 'LATE' | 'ON_LEAVE'>>({
    1: 'PRESENT',
    2: 'PRESENT',
    3: 'PRESENT',
    4: 'PRESENT',
    5: 'LATE',
  });
  const [savedToast, setSavedToast] = useState(false);

  const students = db.getStudents().filter((s) => s.residential_status === 'HOSTELLER');

  const handleStatusChange = (studentId: number, status: 'PRESENT' | 'ABSENT' | 'LATE' | 'ON_LEAVE') => {
    setAttendanceState((prev) => ({
      ...prev,
      [studentId]: status,
    }));
  };

  const handleSaveRoster = () => {
    setSavedToast(true);
    setTimeout(() => setSavedToast(false), 3000);
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Daily Hostel Roll Call & Attendance Marking
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Table: <code className="text-slate-700">hostel_attendance (PRESENT, ABSENT, LATE, ON_LEAVE)</code>
          </p>
        </div>

        <button
          onClick={handleSaveRoster}
          className="px-4 py-2 rounded-xl bg-amber-400 hover:bg-amber-300 text-[#101C36] font-bold text-xs uppercase tracking-wider flex items-center gap-2 shadow-sm cursor-pointer"
        >
          <Save className="w-4 h-4" />
          <span>Save Roll Call to DB</span>
        </button>
      </div>

      {savedToast && (
        <div className="p-3 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs font-mono flex items-center gap-2">
          <Check className="w-4 h-4 text-emerald-600" />
          <span>Roll call records for {selectedDate} saved successfully to hostel_attendance table!</span>
        </div>
      )}

      {/* Date & Filter bar */}
      <div className="p-4 rounded-xl bg-white border border-slate-200 shadow-sm flex flex-wrap items-center gap-4 text-xs font-mono">
        <div>
          <label className="text-slate-500 block mb-1">Roll Call Date</label>
          <input
            type="date"
            value={selectedDate}
            onChange={(e) => setSelectedDate(e.target.value)}
            className="p-2 border border-slate-300 rounded-lg bg-white"
          >
          </input>
        </div>

        <div>
          <label className="text-slate-500 block mb-1">Hostel Hall</label>
          <select
            value={selectedHostel}
            onChange={(e) => setSelectedHostel(e.target.value)}
            className="p-2 border border-slate-300 rounded-lg bg-white"
          >
            <option value="PNGB">Padmanath Gohain Baruah Boys' Hostel</option>
            <option value="MD">Maniram Dewan Boys' Hostel</option>
            <option value="JOY">Joymoti Girls' Hostel</option>
            <option value="AH">Aidew Handique Girls' Hostel</option>
          </select>
        </div>

        <div>
          <label className="text-slate-500 block mb-1">Curfew Session</label>
          <span className="p-2 border border-slate-200 rounded-lg bg-slate-50 block font-bold text-slate-700">
            Night Roll Call (21:00 - 21:30 hrs)
          </span>
        </div>
      </div>

      {/* Attendance Roster Grid */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-600 font-mono uppercase text-[11px] border-b border-slate-200">
              <tr>
                <th className="py-3 px-4">Resident Scholar</th>
                <th className="py-3 px-4">Room No</th>
                <th className="py-3 px-4">Programme</th>
                <th className="py-3 px-4 text-center">Status Selection</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {students.map((s) => {
                const currentStatus = attendanceState[s.student_id] || 'PRESENT';
                return (
                  <tr key={s.student_id} className="hover:bg-slate-50 transition-colors">
                    <td className="py-3 px-4 font-bold text-slate-900">
                      <div>{s.first_name} {s.last_name}</div>
                      <div className="text-[10px] text-slate-500 font-mono">{s.registration_no}</div>
                    </td>
                    <td className="py-3 px-4 font-mono font-bold text-slate-800">
                      Room {s.room_number || '204'}
                    </td>
                    <td className="py-3 px-4 text-slate-600">
                      {s.program_name}
                    </td>
                    <td className="py-3 px-4">
                      <div className="flex items-center justify-center gap-1.5">
                        {(['PRESENT', 'ABSENT', 'LATE', 'ON_LEAVE'] as const).map((st) => (
                          <button
                            key={st}
                            type="button"
                            onClick={() => handleStatusChange(s.student_id, st)}
                            className={`px-2.5 py-1 rounded text-[11px] font-mono font-bold transition-all cursor-pointer ${
                              currentStatus === st
                                ? st === 'PRESENT'
                                  ? 'bg-emerald-600 text-white shadow-sm'
                                  : st === 'ABSENT'
                                  ? 'bg-rose-600 text-white shadow-sm'
                                  : st === 'LATE'
                                  ? 'bg-amber-500 text-slate-950 shadow-sm'
                                  : 'bg-blue-600 text-white shadow-sm'
                                : 'bg-slate-100 hover:bg-slate-200 text-slate-600'
                            }`}
                          >
                            {st}
                          </button>
                        ))}
                      </div>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};
