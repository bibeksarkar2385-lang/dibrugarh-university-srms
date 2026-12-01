import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { fetchLeaveRequests, useApiCollection } from '../../services/apiBridge';
import { LeaveRequest } from '../../types/srms';
import { FileText, CheckCircle2, XCircle, Phone, Calendar, UserCheck } from 'lucide-react';

export const LeaveManagementModule: React.FC = () => {
  const [filter, setFilter] = useState<'ALL' | 'PENDING' | 'APPROVED' | 'REJECTED'>('ALL');
  const leaves = useApiCollection<LeaveRequest>(fetchLeaveRequests, () => db.getLeaveRequests());

  const filtered = leaves.filter((l) => {
    if (filter === 'ALL') return true;
    return l.status === filter;
  });

  const handleDecision = (leaveId: number, decision: 'APPROVED' | 'REJECTED') => {
    db.decideLeave(
      leaveId,
      decision,
      'Hostel Warden Board',
      `Processed via SRMS Leave Management on ${new Date().toLocaleDateString()}`
    );
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Outstation Leave Pass Management
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Table & View: <code className="text-slate-700">leave_requests, v_students_on_leave</code>
          </p>
        </div>

        {/* Filter buttons */}
        <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-xl border border-slate-200">
          {(['ALL', 'PENDING', 'APPROVED', 'REJECTED'] as const).map((st) => (
            <button
              key={st}
              onClick={() => setFilter(st)}
              className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors cursor-pointer ${
                filter === st
                  ? 'bg-white text-slate-900 shadow-sm border border-slate-200'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              {st}
            </button>
          ))}
        </div>
      </div>

      {/* Leave Passes Cards */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        {filtered.map((leave) => (
          <div
            key={leave.leave_id}
            className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between"
          >
            <div>
              <div className="flex items-center justify-between mb-2">
                <span className="font-bold text-slate-900 text-sm">
                  {leave.student_name}
                </span>
                <span
                  className={`text-[10px] font-mono px-2 py-0.5 rounded font-bold ${
                    leave.status === 'APPROVED'
                      ? 'bg-emerald-100 text-emerald-800'
                      : leave.status === 'REJECTED'
                      ? 'bg-rose-100 text-rose-800'
                      : 'bg-amber-100 text-amber-800'
                  }`}
                >
                  {leave.status}
                </span>
              </div>

              <div className="text-[11px] text-slate-500 font-mono mb-2">
                {leave.registration_no} · {leave.hostel_name} Room {leave.room_number}
              </div>

              <p className="text-xs text-slate-700 leading-relaxed mb-3">
                {leave.reason}
              </p>

              <div className="p-3 bg-slate-50 rounded-xl border border-slate-100 text-xs font-mono space-y-1 mb-4">
                <div className="flex items-center justify-between text-slate-600">
                  <span>Leave Duration:</span>
                  <span className="font-bold text-slate-900">{leave.start_date} to {leave.end_date}</span>
                </div>
                {leave.parent_contact && (
                  <div className="flex items-center justify-between text-slate-600">
                    <span>Parent Contact:</span>
                    <span className="text-slate-800">{leave.parent_contact}</span>
                  </div>
                )}
                {leave.approved_by && (
                  <div className="flex items-center justify-between text-emerald-700 pt-1 border-t border-slate-200/60">
                    <span>Approved by:</span>
                    <span className="font-bold">{leave.approved_by}</span>
                  </div>
                )}
              </div>
            </div>

            {leave.status === 'PENDING' && (
              <div className="flex items-center gap-2 pt-2 border-t border-slate-100">
                <button
                  onClick={() => handleDecision(leave.leave_id, 'APPROVED')}
                  className="flex-1 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-xs flex items-center justify-center gap-1 cursor-pointer"
                >
                  <CheckCircle2 className="w-3.5 h-3.5" />
                  <span>Approve Leave</span>
                </button>
                <button
                  onClick={() => handleDecision(leave.leave_id, 'REJECTED')}
                  className="flex-1 py-1.5 rounded-lg bg-rose-600 hover:bg-rose-500 text-white font-bold text-xs flex items-center justify-center gap-1 cursor-pointer"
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
  );
};
