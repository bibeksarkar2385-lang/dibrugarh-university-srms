import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { fetchApplications, useApiCollection } from '../../services/apiBridge';
import { HostelApplication } from '../../types/srms';
import { ClipboardList, CheckCircle2, XCircle, Search, Filter, ShieldCheck, User } from 'lucide-react';

export const HostelApplicationsModule: React.FC = () => {
  const [filter, setFilter] = useState<'ALL' | 'PENDING' | 'APPROVED' | 'REJECTED'>('ALL');
  const [selectedApp, setSelectedApp] = useState<HostelApplication | null>(null);
  const [decisionModalOpen, setDecisionModalOpen] = useState(false);
  const [decisionType, setDecisionType] = useState<'APPROVED' | 'REJECTED'>('APPROVED');
  const [remarks, setRemarks] = useState('');

  const applications = useApiCollection<HostelApplication>(fetchApplications, () => db.getApplications());

  const filtered = applications.filter((app) => {
    if (filter === 'ALL') return true;
    return app.status === filter;
  });

  const handleOpenDecision = (app: HostelApplication, type: 'APPROVED' | 'REJECTED') => {
    setSelectedApp(app);
    setDecisionType(type);
    setRemarks(type === 'APPROVED' ? 'Approved based on distance and merit ranking.' : 'Rejected due to seat unavailability.');
    setDecisionModalOpen(true);
  };

  const handleConfirmDecision = () => {
    if (!selectedApp) return;
    db.decideApplication(selectedApp.application_id, decisionType, remarks, 'Chief Warden Council');
    setDecisionModalOpen(false);
    setSelectedApp(null);
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Hostel Admission Applications Pipeline
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Tables: <code className="text-slate-700">hostel_applications, admission_decisions</code>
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

      {/* Applications Table */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-600 font-mono uppercase text-[11px] border-b border-slate-200">
              <tr>
                <th className="py-3 px-4">Applicant</th>
                <th className="py-3 px-4">Preferred Hostel</th>
                <th className="py-3 px-4">Distance & Merit</th>
                <th className="py-3 px-4">Reason</th>
                <th className="py-3 px-4 text-center">Status</th>
                <th className="py-3 px-4 text-right">Council Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {filtered.map((app) => (
                <tr key={app.application_id} className="hover:bg-slate-50/80 transition-colors">
                  <td className="py-3.5 px-4 font-bold text-slate-900">
                    <div>{app.student_name}</div>
                    <div className="text-[10px] text-slate-500 font-mono">{app.registration_no}</div>
                  </td>
                  <td className="py-3.5 px-4 font-medium text-slate-800">
                    {app.preferred_hostel_name}
                  </td>
                  <td className="py-3.5 px-4 font-mono text-slate-600">
                    <div>{app.distance_from_home_km ? `${app.distance_from_home_km} km` : 'N/A'}</div>
                    <div className="text-[10px] text-amber-700 font-bold">
                      {app.academic_score ? `Score: ${app.academic_score}%` : ''}
                    </div>
                  </td>
                  <td className="py-3.5 px-4 max-w-xs text-slate-600 text-xs">
                    <p className="line-clamp-2">{app.reason}</p>
                    {app.remarks && (
                      <p className="text-[10px] text-emerald-700 font-mono mt-1 font-semibold">
                        Remarks: {app.remarks}
                      </p>
                    )}
                  </td>
                  <td className="py-3.5 px-4 text-center">
                    <span
                      className={`text-[10px] font-mono px-2 py-0.5 rounded font-bold ${
                        app.status === 'APPROVED'
                          ? 'bg-emerald-100 text-emerald-800'
                          : app.status === 'REJECTED'
                          ? 'bg-rose-100 text-rose-800'
                          : 'bg-amber-100 text-amber-800'
                      }`}
                    >
                      {app.status}
                    </span>
                  </td>
                  <td className="py-3.5 px-4 text-right">
                    {app.status === 'PENDING' ? (
                      <div className="flex items-center justify-end gap-1.5">
                        <button
                          onClick={() => handleOpenDecision(app, 'APPROVED')}
                          className="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white font-bold text-[11px] flex items-center gap-1 cursor-pointer"
                        >
                          <CheckCircle2 className="w-3 h-3" />
                          <span>Approve</span>
                        </button>
                        <button
                          onClick={() => handleOpenDecision(app, 'REJECTED')}
                          className="px-2.5 py-1 rounded bg-rose-600 hover:bg-rose-500 text-white font-bold text-[11px] flex items-center gap-1 cursor-pointer"
                        >
                          <XCircle className="w-3 h-3" />
                          <span>Reject</span>
                        </button>
                      </div>
                    ) : (
                      <span className="text-[11px] font-mono text-slate-400">Decision Recorded</span>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Decision Modal */}
      {decisionModalOpen && selectedApp && (
        <div className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 text-slate-900 shadow-2xl border border-slate-200">
            <h3 className="text-lg font-bold text-slate-900 mb-1">
              {decisionType === 'APPROVED' ? 'Confirm Hostel Admission Approval' : 'Reject Hostel Application'}
            </h3>
            <p className="text-xs text-slate-500 mb-4">
              Recording decision for {selectedApp.student_name} ({selectedApp.registration_no})
            </p>

            <div className="mb-4">
              <label className="text-xs font-semibold text-slate-700 block mb-1">
                Official Remarks & Allotment Instructions
              </label>
              <textarea
                rows={3}
                value={remarks}
                onChange={(e) => setRemarks(e.target.value)}
                className="w-full p-2.5 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500 font-mono"
              />
            </div>

            <div className="flex items-center gap-3">
              <button
                onClick={() => setDecisionModalOpen(false)}
                className="w-1/2 py-2 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100"
              >
                Cancel
              </button>
              <button
                onClick={handleConfirmDecision}
                className={`w-1/2 py-2 rounded-lg text-xs font-bold uppercase tracking-wider text-white ${
                  decisionType === 'APPROVED' ? 'bg-emerald-600 hover:bg-emerald-500' : 'bg-rose-600 hover:bg-rose-500'
                }`}
              >
                Confirm {decisionType}
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
};
