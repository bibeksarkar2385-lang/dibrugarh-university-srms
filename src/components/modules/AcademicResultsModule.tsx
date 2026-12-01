import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { fetchAcademicResults, fetchStudents, useApiCollection } from '../../services/apiBridge';
import { GraduationCap, AlertTriangle, CheckCircle2, TrendingUp, Award } from 'lucide-react';

export const AcademicResultsModule: React.FC = () => {
  const students = useApiCollection(fetchStudents, () => db.getStudents());
  const ncDcRecords = db.getNcDcRecords();
  const results = useApiCollection(fetchAcademicResults, () => db.getAcademicResults());

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Academic Monitoring & Disciplinary Records
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Tables & Views: <code className="text-slate-700">student_academic_results, student_nc_dc_records, v_student_academic_overview</code>
          </p>
        </div>
      </div>

      {/* Disciplinary Standing Alert */}
      {ncDcRecords.length > 0 && (
        <div className="p-4 rounded-xl bg-amber-50 border border-amber-300 text-amber-900 text-xs">
          <div className="flex items-center gap-2 font-bold mb-1">
            <AlertTriangle className="w-4 h-4 text-amber-600" />
            <span>Active Statutory Non-Collegiate (NC) / Disciplinary (DC) Records</span>
          </div>
          <p className="text-amber-800 leading-relaxed mb-3">
            In compliance with Dibrugarh University Examination Regulations, candidates with below 75% classroom attendance are classified Non-Collegiate (NC) and require departmental condonation.
          </p>

          <div className="space-y-2">
            {ncDcRecords.map((r) => (
              <div key={r.record_id} className="p-3 bg-white rounded-lg border border-amber-200 flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2">
                <div>
                  <span className="font-bold text-slate-900">{r.student_name} ({r.registration_no})</span>
                  <span className="text-slate-500 ml-2">[{r.record_type} Notice]</span>
                  <p className="text-slate-600 mt-0.5">{r.reason}</p>
                </div>
                <span className="text-[10px] font-mono font-bold px-2 py-0.5 rounded bg-amber-100 text-amber-800">
                  {r.status}
                </span>
              </div>
            ))}
          </div>
        </div>
      )}

      {/* Student Academic Standing Table */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
          <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
            Residential Scholar Performance Overview (v_student_academic_overview)
          </h3>
          <span className="text-xs font-mono text-slate-500 font-bold">{students.length} Scholars</span>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-600 font-mono uppercase text-[11px] border-b border-slate-200">
              <tr>
                <th className="py-3 px-4">Student</th>
                <th className="py-3 px-4">Registration No</th>
                <th className="py-3 px-4">Programme & Dept</th>
                <th className="py-3 px-4 text-right">Latest SGPA</th>
                <th className="py-3 px-4 text-right">Cumulative CGPA</th>
                <th className="py-3 px-4 text-center">Division Standing</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {students.map((s) => {
                const isFirstClass = (s.cgpa || 0) >= 8.0;
                return (
                  <tr key={s.student_id} className="hover:bg-slate-50 transition-colors">
                    <td className="py-3.5 px-4 font-bold text-slate-900">
                      <div>{s.first_name} {s.last_name}</div>
                      <div className="text-[10px] text-slate-500 font-mono">{s.hostel_name}</div>
                    </td>
                    <td className="py-3.5 px-4 font-mono font-semibold text-slate-700">
                      {s.registration_no}
                    </td>
                    <td className="py-3.5 px-4">
                      <div className="font-medium text-slate-900">{s.program_name}</div>
                      <div className="text-[10px] text-slate-500">{s.department_name}</div>
                    </td>
                    <td className="py-3.5 px-4 text-right font-mono font-bold text-slate-900 tabular-nums">
                      {s.sgpa || '8.50'}
                    </td>
                    <td className="py-3.5 px-4 text-right font-mono font-extrabold text-amber-600 tabular-nums">
                      {s.cgpa || '8.20'}
                    </td>
                    <td className="py-3.5 px-4 text-center">
                      <span
                        className={`text-[10px] font-mono font-bold px-2 py-0.5 rounded ${
                          isFirstClass
                            ? 'bg-emerald-100 text-emerald-800'
                            : 'bg-blue-100 text-blue-800'
                        }`}
                      >
                        {isFirstClass ? 'First Class with Distinction' : 'First Class'}
                      </span>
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
