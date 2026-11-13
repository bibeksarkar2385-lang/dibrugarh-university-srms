import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { Student } from '../../types/srms';
import { Search, Filter, User, Building, GraduationCap, Phone, Mail, ShieldCheck, Eye, X } from 'lucide-react';

export const StudentDirectoryModule: React.FC = () => {
  const [searchTerm, setSearchTerm] = useState('');
  const [hostelFilter, setHostelFilter] = useState('ALL');
  const [selectedStudent, setSelectedStudent] = useState<Student | null>(null);

  const students = db.getStudents();
  const hostels = db.getHostels();

  const filtered = students.filter((s) => {
    const matchesSearch =
      s.first_name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      s.last_name.toLowerCase().includes(searchTerm.toLowerCase()) ||
      s.registration_no.toLowerCase().includes(searchTerm.toLowerCase()) ||
      s.program_name.toLowerCase().includes(searchTerm.toLowerCase());

    const matchesHostel =
      hostelFilter === 'ALL' || (s.hostel_name && s.hostel_name.includes(hostelFilter));

    return matchesSearch && matchesHostel;
  });

  return (
    <div className="space-y-6">
      {/* Module Title & Stats */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Student Residential Directory
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Tables: <code className="text-slate-700">students, student_profile_details, programs</code>
          </p>
        </div>

        <div className="flex items-center gap-2 text-xs font-mono">
          <span className="px-3 py-1.5 rounded-lg bg-white border border-slate-200 text-slate-700 font-bold">
            Total Enrolled: {students.length}
          </span>
          <span className="px-3 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold">
            Hostellers: {students.filter((s) => s.residential_status === 'HOSTELLER').length}
          </span>
        </div>
      </div>

      {/* Filter and Search Bar */}
      <div className="p-4 rounded-xl bg-white border border-slate-200 shadow-sm flex flex-col md:flex-row items-center justify-between gap-4">
        <div className="relative w-full md:w-80">
          <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
          <input
            type="text"
            placeholder="Search by student name, Reg No, or course..."
            value={searchTerm}
            onChange={(e) => setSearchTerm(e.target.value)}
            className="w-full pl-9 pr-4 py-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500"
          />
        </div>

        <div className="flex items-center gap-2 w-full md:w-auto">
          <Filter className="w-4 h-4 text-slate-400 shrink-0" />
          <select
            value={hostelFilter}
            onChange={(e) => setHostelFilter(e.target.value)}
            className="p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500 bg-white"
          >
            <option value="ALL">All Residential Halls</option>
            {hostels.map((h) => (
              <option key={h.hostel_id} value={h.hostel_code}>
                {h.hostel_name}
              </option>
            ))}
          </select>
        </div>
      </div>

      {/* Student Roster Table */}
      <div className="bg-white rounded-2xl border border-slate-200/80 shadow-sm overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-600 font-mono uppercase text-[11px] border-b border-slate-200">
              <tr>
                <th className="py-3 px-4">Student Name</th>
                <th className="py-3 px-4">Registration No</th>
                <th className="py-3 px-4">Programme / Dept</th>
                <th className="py-3 px-4">Residential Hall</th>
                <th className="py-3 px-4 text-right">CGPA</th>
                <th className="py-3 px-4 text-center">Status</th>
                <th className="py-3 px-4 text-right">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filtered.map((s) => (
                <tr key={s.student_id} className="hover:bg-slate-50/80 transition-colors">
                  <td className="py-3 px-4 font-bold text-slate-900">
                    <div className="flex items-center gap-2.5">
                      <div className="w-8 h-8 rounded-lg bg-[#101C36] text-amber-400 font-bold flex items-center justify-center shrink-0">
                        {s.first_name.charAt(0)}
                      </div>
                      <div>
                        <div>{s.first_name} {s.last_name}</div>
                        <div className="text-[10px] text-slate-400 font-mono">{s.phone}</div>
                      </div>
                    </div>
                  </td>
                  <td className="py-3 px-4 font-mono font-semibold text-slate-700">
                    {s.registration_no}
                  </td>
                  <td className="py-3 px-4">
                    <div className="text-slate-900 font-medium">{s.program_name}</div>
                    <div className="text-[10px] text-slate-500">{s.department_name}</div>
                  </td>
                  <td className="py-3 px-4">
                    {s.residential_status === 'HOSTELLER' ? (
                      <div>
                        <div className="font-semibold text-slate-900">{s.hostel_name}</div>
                        <div className="text-[10px] font-mono text-emerald-700 font-bold">Room {s.room_number}</div>
                      </div>
                    ) : (
                      <span className="text-slate-400 font-mono text-[11px]">Non-Hosteller</span>
                    )}
                  </td>
                  <td className="py-3 px-4 text-right font-mono font-bold text-slate-900 tabular-nums">
                    {s.cgpa || 'N/A'}
                  </td>
                  <td className="py-3 px-4 text-center">
                    <span className="text-[10px] font-semibold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200">
                      {s.student_status}
                    </span>
                  </td>
                  <td className="py-3 px-4 text-right">
                    <button
                      onClick={() => setSelectedStudent(s)}
                      className="px-2.5 py-1.5 rounded-lg text-xs font-semibold text-blue-700 hover:bg-blue-50 border border-blue-200 inline-flex items-center gap-1 cursor-pointer"
                    >
                      <Eye className="w-3.5 h-3.5" />
                      <span>Profile</span>
                    </button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Student Details Drawer / Modal */}
      {selectedStudent && (
        <div className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 text-slate-900 shadow-2xl border border-slate-200">
            <div className="flex items-center justify-between pb-3 border-b border-slate-200">
              <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-xl bg-[#101C36] text-amber-400 font-bold flex items-center justify-center text-lg">
                  {selectedStudent.first_name.charAt(0)}
                </div>
                <div>
                  <h3 className="text-base font-bold text-slate-900">
                    {selectedStudent.first_name} {selectedStudent.last_name}
                  </h3>
                  <div className="text-xs font-mono text-slate-500">{selectedStudent.registration_no}</div>
                </div>
              </div>
              <button
                onClick={() => setSelectedStudent(null)}
                className="p-1 text-slate-400 hover:text-slate-700"
              >
                <X className="w-5 h-5" />
              </button>
            </div>

            <div className="my-4 space-y-3 text-xs">
              <div className="p-3 bg-slate-50 rounded-xl border border-slate-200 grid grid-cols-2 gap-3">
                <div>
                  <span className="text-slate-500 block">Programme</span>
                  <span className="font-semibold text-slate-900">{selectedStudent.program_name}</span>
                </div>
                <div>
                  <span className="text-slate-500 block">Department</span>
                  <span className="font-semibold text-slate-900">{selectedStudent.department_name}</span>
                </div>
                <div>
                  <span className="text-slate-500 block">Gender / DOB</span>
                  <span className="font-semibold text-slate-900">{selectedStudent.gender} · {selectedStudent.date_of_birth}</span>
                </div>
                <div>
                  <span className="text-slate-500 block">Academic Standing</span>
                  <span className="font-mono font-bold text-amber-600">CGPA: {selectedStudent.cgpa} (SGPA: {selectedStudent.sgpa})</span>
                </div>
              </div>

              <div className="p-3 bg-amber-50/50 rounded-xl border border-amber-200/60">
                <div className="text-[11px] font-mono font-bold text-amber-800 uppercase mb-1">
                  Residential Hostel Allotment
                </div>
                <div className="font-bold text-slate-900">{selectedStudent.hostel_name}</div>
                <div className="text-xs font-mono text-slate-600 mt-0.5">
                  Room: {selectedStudent.room_number} · Status: Active Hosteller
                </div>
              </div>

              <div className="space-y-1.5 font-mono text-[11px]">
                <div className="flex items-center gap-2 text-slate-600">
                  <Phone className="w-3.5 h-3.5 text-slate-400" />
                  <span>{selectedStudent.phone}</span>
                </div>
                <div className="flex items-center gap-2 text-slate-600">
                  <Mail className="w-3.5 h-3.5 text-slate-400" />
                  <span>{selectedStudent.email}</span>
                </div>
              </div>
            </div>

            <button
              onClick={() => setSelectedStudent(null)}
              className="w-full mt-4 py-2 rounded-xl text-xs font-bold uppercase tracking-wider bg-[#101C36] text-white hover:bg-slate-800"
            >
              Close Record
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
