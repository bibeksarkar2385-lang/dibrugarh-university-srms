import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { fetchComplaints, useApiCollection } from '../../services/apiBridge';
import { Complaint } from '../../types/srms';
import { AlertCircle, CheckCircle2, Clock, Wrench, Plus, Filter, User } from 'lucide-react';

export const ComplaintsModule: React.FC = () => {
  const [statusFilter, setStatusFilter] = useState('ALL');
  const [typeFilter, setTypeFilter] = useState('ALL');
  const [resolveModalOpen, setResolveModalOpen] = useState(false);
  const [selectedComp, setSelectedComp] = useState<Complaint | null>(null);
  const [resolutionRemarks, setResolutionRemarks] = useState('');

  const complaints = useApiCollection<Complaint>(fetchComplaints, () => db.getComplaints());

  const filtered = complaints.filter((c) => {
    const matchesStatus = statusFilter === 'ALL' || c.status === statusFilter;
    const matchesType = typeFilter === 'ALL' || c.complaint_type === typeFilter;
    return matchesStatus && matchesType;
  });

  const handleResolve = () => {
    if (!selectedComp || !resolutionRemarks.trim()) return;
    db.resolveComplaint(selectedComp.complaint_id, 'Dr. Debasish Sharma (Warden)', resolutionRemarks);
    setResolveModalOpen(false);
    setSelectedComp(null);
    setResolutionRemarks('');
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Grievance & Maintenance Redressal Desk
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Table: <code className="text-slate-700">complaints (ELECTRICAL, FOOD, WATER, HYGIENE, OTHER)</code>
          </p>
        </div>

        <div className="flex items-center gap-2 text-xs font-mono">
          <span className="px-3 py-1.5 rounded-lg bg-rose-50 border border-rose-200 text-rose-800 font-bold">
            Open: {complaints.filter((c) => c.status === 'OPEN' || c.status === 'IN_PROGRESS').length}
          </span>
          <span className="px-3 py-1.5 rounded-lg bg-emerald-50 border border-emerald-200 text-emerald-800 font-bold">
            Resolved: {complaints.filter((c) => c.status === 'RESOLVED').length}
          </span>
        </div>
      </div>

      {/* Filter Toolbar */}
      <div className="p-4 rounded-xl bg-white border border-slate-200 shadow-sm flex flex-wrap items-center gap-4 text-xs font-mono">
        <div>
          <label className="text-slate-500 block mb-1">Status Filter</label>
          <select
            value={statusFilter}
            onChange={(e) => setStatusFilter(e.target.value)}
            className="p-2 border border-slate-300 rounded-lg bg-white"
          >
            <option value="ALL">All Statuses</option>
            <option value="OPEN">OPEN</option>
            <option value="IN_PROGRESS">IN_PROGRESS</option>
            <option value="RESOLVED">RESOLVED</option>
          </select>
        </div>

        <div>
          <label className="text-slate-500 block mb-1">Category Filter</label>
          <select
            value={typeFilter}
            onChange={(e) => setTypeFilter(e.target.value)}
            className="p-2 border border-slate-300 rounded-lg bg-white"
          >
            <option value="ALL">All Categories</option>
            <option value="ELECTRICAL">ELECTRICAL</option>
            <option value="FOOD">FOOD</option>
            <option value="WATER">WATER</option>
            <option value="HYGIENE">HYGIENE</option>
            <option value="OTHER">OTHER</option>
          </select>
        </div>
      </div>

      {/* Complaints List */}
      <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
        {filtered.map((c) => (
          <div
            key={c.complaint_id}
            className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between"
          >
            <div>
              <div className="flex items-center justify-between mb-2">
                <span className="text-[11px] font-mono font-bold px-2 py-0.5 rounded bg-slate-100 text-slate-700">
                  {c.complaint_type}
                </span>
                <span
                  className={`text-[10px] font-mono px-2 py-0.5 rounded font-bold ${
                    c.status === 'RESOLVED'
                      ? 'bg-emerald-100 text-emerald-800'
                      : c.status === 'IN_PROGRESS'
                      ? 'bg-amber-100 text-amber-800'
                      : 'bg-rose-100 text-rose-800'
                  }`}
                >
                  {c.status}
                </span>
              </div>

              <h3 className="text-sm font-bold text-slate-900 mb-1">{c.subject}</h3>
              <p className="text-xs text-slate-600 leading-relaxed mb-4">{c.description}</p>
            </div>

            <div className="pt-3 border-t border-slate-100 text-xs">
              <div className="text-[11px] text-slate-500 font-mono mb-2">
                Location: {c.hostel_name} · Room {c.room_number}<br />
                Resident: {c.student_name} · Filed: {c.complaint_date}
              </div>

              {c.status === 'RESOLVED' ? (
                <div className="p-2.5 rounded-lg bg-emerald-50 text-emerald-900 font-mono text-[11px]">
                  <span className="font-bold">Resolved by {c.resolved_by}:</span> {c.resolution_remarks}
                </div>
              ) : (
                <div className="flex items-center justify-between pt-1">
                  <span className="text-[11px] text-amber-700 font-mono">
                    Assigned: {c.assigned_to || 'Pending Warden Roster'}
                  </span>
                  <button
                    onClick={() => {
                      setSelectedComp(c);
                      setResolutionRemarks('Inspection completed and repair executed.');
                      setResolveModalOpen(true);
                    }}
                    className="px-3 py-1 rounded-lg text-xs font-bold uppercase tracking-wider bg-emerald-600 hover:bg-emerald-500 text-white cursor-pointer"
                  >
                    Mark Resolved
                  </button>
                </div>
              )}
            </div>
          </div>
        ))}
      </div>

      {/* Resolve Modal */}
      {resolveModalOpen && selectedComp && (
        <div className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 text-slate-900 shadow-2xl border border-slate-200">
            <h3 className="text-lg font-bold text-slate-900 mb-1">Confirm Grievance Resolution</h3>
            <p className="text-xs text-slate-500 mb-4">
              Ticket #{selectedComp.complaint_id}: {selectedComp.subject}
            </p>

            <div className="mb-4">
              <label className="text-xs font-semibold text-slate-700 block mb-1">
                Resolution Remarks & Contractor Notes
              </label>
              <textarea
                rows={3}
                value={resolutionRemarks}
                onChange={(e) => setResolutionRemarks(e.target.value)}
                className="w-full p-2.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500 font-mono"
              />
            </div>

            <div className="flex items-center gap-3">
              <button
                onClick={() => setResolveModalOpen(false)}
                className="w-1/2 py-2 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100"
              >
                Cancel
              </button>
              <button
                onClick={handleResolve}
                className="w-1/2 py-2 rounded-lg text-xs font-bold uppercase tracking-wider bg-emerald-600 hover:bg-emerald-500 text-white"
              >
                Close Ticket
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
