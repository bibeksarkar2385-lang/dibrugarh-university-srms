import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { BedDouble, CheckCircle2, AlertTriangle, ShieldCheck, UserPlus, Search } from 'lucide-react';

export const RoomAllocationModule: React.FC = () => {
  const [selectedStudentId, setSelectedStudentId] = useState<number>(6); // Non-hosteller Pallabi Nath
  const [selectedRoomId, setSelectedRoomId] = useState<number>(102);
  const [allotmentReason, setAllotmentReason] = useState('Merit admission autumn semester');
  const [validationError, setValidationError] = useState<string | null>(null);
  const [successToast, setSuccessToast] = useState<string | null>(null);

  const students = db.getStudents();
  const rooms = db.getRooms();
  const hostels = db.getHostels();

  // Active allocations
  const activeAllocations = students
    .filter((s) => s.residential_status === 'HOSTELLER')
    .map((s, idx) => ({
      allocation_id: 101 + idx,
      student_id: s.student_id,
      student_name: `${s.first_name} ${s.last_name}`,
      registration_no: s.registration_no,
      hostel_name: s.hostel_name,
      room_number: s.room_number,
      allocation_start_date: s.admission_date,
      allocation_status: 'ACTIVE',
    }));

  const handleAllocate = (e: React.FormEvent) => {
    e.preventDefault();
    setValidationError(null);
    setSuccessToast(null);

    const student = students.find((s) => s.student_id === selectedStudentId);
    const room = rooms.find((r) => r.room_id === selectedRoomId);

    if (!student || !room) return;

    // Trigger check 1: trg_before_student_allocation
    if (student.residential_status === 'HOSTELLER') {
      setValidationError(
        `SQL Trigger [trg_before_student_allocation] Violated: Student ${student.first_name} ${student.last_name} already has an active room allocation.`
      );
      return;
    }

    // Trigger check 2: trg_before_room_allocation
    if (room.occupied >= room.capacity) {
      setValidationError(
        `SQL Trigger [trg_before_room_allocation] Violated: Room ${room.room_number} capacity exceeded (${room.occupied}/${room.capacity} occupied).`
      );
      return;
    }

    // Simulate successful allocation
    setSuccessToast(
      `Room Allocated Successfully! ${student.first_name} ${student.last_name} assigned to Room ${room.room_number} (${room.hostel_name}). Database constraints validated.`
    );
  };

  return (
    <div className="space-y-6">
      {/* Module Title */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Room Allocation & Capacity Enforcement
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Triggers: <code className="text-slate-700">trg_before_room_allocation, trg_before_student_allocation</code>
          </p>
        </div>
      </div>

      {/* Allocation Form Card */}
      <div className="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm">
        <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider mb-4 flex items-center gap-2">
          <UserPlus className="w-4 h-4 text-amber-600" />
          <span>New Room Allocation Order</span>
        </h3>

        {validationError && (
          <div className="mb-4 p-3.5 rounded-xl bg-rose-50 border border-rose-300 text-rose-800 text-xs font-mono flex items-start gap-2.5">
            <AlertTriangle className="w-4 h-4 text-rose-600 shrink-0 mt-0.5" />
            <div>
              <div className="font-bold">Database Constraint Protection Active</div>
              <div className="mt-0.5">{validationError}</div>
            </div>
          </div>
        )}

        {successToast && (
          <div className="mb-4 p-3.5 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-800 text-xs font-mono flex items-center gap-2.5">
            <CheckCircle2 className="w-4 h-4 text-emerald-600 shrink-0" />
            <span>{successToast}</span>
          </div>
        )}

        <form onSubmit={handleAllocate} className="grid grid-cols-1 md:grid-cols-3 gap-4">
          <div>
            <label className="text-xs font-semibold text-slate-700 block mb-1">
              Select Student (Candidate)
            </label>
            <select
              value={selectedStudentId}
              onChange={(e) => setSelectedStudentId(Number(e.target.value))}
              className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500 bg-white"
            >
              {students.map((s) => (
                <option key={s.student_id} value={s.student_id}>
                  {s.first_name} {s.last_name} ({s.registration_no}) - {s.residential_status}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="text-xs font-semibold text-slate-700 block mb-1">
              Target Room (Hostel & Capacity)
            </label>
            <select
              value={selectedRoomId}
              onChange={(e) => setSelectedRoomId(Number(e.target.value))}
              className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500 bg-white font-mono"
            >
              {rooms.map((r) => (
                <option key={r.room_id} value={r.room_id}>
                  Rm {r.room_number} ({r.hostel_name?.split(' ')[0]}) - {r.occupied}/{r.capacity} Beds
                </option>
              ))}
            </select>
          </div>

          <div className="flex items-end">
            <button
              type="submit"
              className="w-full py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider bg-amber-400 hover:bg-amber-300 text-[#101C36] shadow-sm transition-colors cursor-pointer"
            >
              Execute Allotment Order
            </button>
          </div>
        </form>
      </div>

      {/* Active Room Allocations View */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
          <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
            Active Student Allocations (View: v_current_student_allocations)
          </h3>
          <span className="text-xs font-mono text-slate-500 font-bold">
            {activeAllocations.length} Active Records
          </span>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-600 font-mono uppercase text-[11px] border-b border-slate-200">
              <tr>
                <th className="py-3 px-4">Allocation ID</th>
                <th className="py-3 px-4">Resident Scholar</th>
                <th className="py-3 px-4">Residential Hall</th>
                <th className="py-3 px-4">Room No</th>
                <th className="py-3 px-4">Effective Date</th>
                <th className="py-3 px-4 text-center">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {activeAllocations.map((a) => (
                <tr key={a.allocation_id} className="hover:bg-slate-50 transition-colors">
                  <td className="py-3 px-4 font-mono font-bold text-slate-500">
                    #ALLOT-{a.allocation_id}
                  </td>
                  <td className="py-3 px-4 font-bold text-slate-900">
                    <div>{a.student_name}</div>
                    <div className="text-[10px] text-slate-500 font-mono">{a.registration_no}</div>
                  </td>
                  <td className="py-3 px-4 font-medium text-slate-800">{a.hostel_name}</td>
                  <td className="py-3 px-4 font-mono font-bold text-emerald-700">
                    Room {a.room_number}
                  </td>
                  <td className="py-3 px-4 font-mono text-slate-600">{a.allocation_start_date}</td>
                  <td className="py-3 px-4 text-center">
                    <span className="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200">
                      ACTIVE
                    </span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
};
