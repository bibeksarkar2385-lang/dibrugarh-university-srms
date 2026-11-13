import React from 'react';
import { db } from '../../../data/mockDatabase';
import {
  Building2,
  Users,
  BedDouble,
  AlertCircle,
  FileText,
  DoorOpen,
  TrendingUp,
  CreditCard,
  CheckCircle2,
  Clock,
  ArrowRight,
} from 'lucide-react';

interface ChiefWardenViewProps {
  onNavigateTab: (tabId: string) => void;
}

export const ChiefWardenView: React.FC<ChiefWardenViewProps> = ({ onNavigateTab }) => {
  const hostels = db.getHostels();
  const applications = db.getApplications();
  const complaints = db.getComplaints();
  const leaves = db.getLeaveRequests();
  const gateLogs = db.getGateLogs();
  const fees = db.getFees();

  const totalCapacity = hostels.reduce((acc, h) => acc + h.total_capacity, 0);
  const totalOccupied = hostels.reduce((acc, h) => acc + (h.current_occupancy || 0), 0);
  const occupancyRate = Math.round((totalOccupied / totalCapacity) * 100);
  const availableBeds = totalCapacity - totalOccupied;

  const pendingApps = applications.filter((a) => a.status === 'PENDING').length;
  const openComplaints = complaints.filter((c) => c.status === 'OPEN' || c.status === 'IN_PROGRESS').length;
  const approvedLeaves = leaves.filter((l) => l.status === 'APPROVED').length;
  const studentsOutside = gateLogs.filter((g) => g.status === 'OUTSIDE').length;

  return (
    <div className="space-y-6">
      {/* Welcome & Council Banner */}
      <div className="p-6 rounded-2xl bg-gradient-to-r from-[#101C36] via-[#17152B] to-[#273F73] text-white shadow-xl border border-amber-500/20">
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div>
            <div className="text-[11px] font-mono text-amber-400 uppercase tracking-widest font-semibold mb-1">
              Central Hostel Management Council · Flagship Executive Dashboard
            </div>
            <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
              Chief Warden Operations Console
            </h1>
            <p className="text-xs text-slate-300 mt-1 max-w-xl">
              Real-time oversight of all 18 Dibrugarh University residential halls, room allocations, student welfare, turnstile gate movements, and disciplinary standing.
            </p>
          </div>

          <div className="flex items-center gap-3">
            <button
              onClick={() => onNavigateTab('applications')}
              className="px-4 py-2.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-[#101C36] font-bold text-xs uppercase tracking-wider transition-colors shadow-lg flex items-center gap-2 cursor-pointer"
            >
              <FileText className="w-4 h-4" />
              <span>Review Applications ({pendingApps})</span>
            </button>
            <button
              onClick={() => onNavigateTab('allocations')}
              className="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white font-semibold text-xs transition-colors cursor-pointer"
            >
              Allocate Rooms
            </button>
          </div>
        </div>
      </div>

      {/* KPI Metrics Grid (Strictly Tabular Numerals) */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
        {/* Metric 1 */}
        <div className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between text-slate-500 mb-2">
            <span className="text-xs font-semibold">Total Hostels</span>
            <Building2 className="w-4 h-4 text-blue-700" />
          </div>
          <div>
            <div className="text-3xl font-extrabold font-mono text-slate-900 tabular-nums">
              {hostels.length}
            </div>
            <div className="text-[11px] text-slate-500 mt-1 flex items-center gap-1.5">
              <span className="font-semibold text-emerald-700">100% Operational</span>
              <span>· Boys & Girls</span>
            </div>
          </div>
        </div>

        {/* Metric 2 */}
        <div className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between text-slate-500 mb-2">
            <span className="text-xs font-semibold">Occupancy Rate</span>
            <TrendingUp className="w-4 h-4 text-amber-600" />
          </div>
          <div>
            <div className="text-3xl font-extrabold font-mono text-slate-900 tabular-nums">
              {occupancyRate}%
            </div>
            <div className="text-[11px] text-slate-500 mt-1">
              <span className="font-semibold text-slate-800 tabular-nums">{totalOccupied}</span> / {totalCapacity} Beds Active
            </div>
          </div>
        </div>

        {/* Metric 3 */}
        <div className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between text-slate-500 mb-2">
            <span className="text-xs font-semibold">Vacant / Available Beds</span>
            <BedDouble className="w-4 h-4 text-emerald-600" />
          </div>
          <div>
            <div className="text-3xl font-extrabold font-mono text-emerald-600 tabular-nums">
              {availableBeds}
            </div>
            <div className="text-[11px] text-slate-500 mt-1">
              Available for pending allotment
            </div>
          </div>
        </div>

        {/* Metric 4 */}
        <div className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between text-slate-500 mb-2">
            <span className="text-xs font-semibold">Curfew Tracking (Outside)</span>
            <DoorOpen className="w-4 h-4 text-rose-600" />
          </div>
          <div>
            <div className="text-3xl font-extrabold font-mono text-rose-600 tabular-nums">
              {studentsOutside}
            </div>
            <div className="text-[11px] text-slate-500 mt-1">
              Scholars currently outside gate
            </div>
          </div>
        </div>
      </div>

      {/* 2-Column Split: Hostel Capacity Matrix & Urgent Attention Queue */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {/* Left 7 Cols: Hostel-Wise Occupancy Matrix */}
        <div className="lg:col-span-7 bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm">
          <div className="flex items-center justify-between mb-4">
            <div>
              <h3 className="text-base font-bold text-slate-900">
                Hostel-Wise Occupancy & Capacity Index
              </h3>
              <p className="text-xs text-slate-500 mt-0.5">
                SQL View: <code className="font-mono text-slate-700">v_room_occupancy</code>
              </p>
            </div>
            <button
              onClick={() => onNavigateTab('hostels')}
              className="text-xs font-semibold text-blue-700 hover:text-blue-800 flex items-center gap-1 cursor-pointer"
            >
              <span>View All</span>
              <ArrowRight className="w-3.5 h-3.5" />
            </button>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs">
              <thead className="bg-slate-50 text-slate-600 font-semibold uppercase tracking-wider font-mono border-b border-slate-200">
                <tr>
                  <th className="py-2.5 px-3">Hostel Name</th>
                  <th className="py-2.5 px-3">Type</th>
                  <th className="py-2.5 px-3 text-right">Capacity</th>
                  <th className="py-2.5 px-3 text-right">Occupied</th>
                  <th className="py-2.5 px-3 text-right">Available</th>
                  <th className="py-2.5 px-3 text-right">Load</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {hostels.map((h) => {
                  const pct = Math.round(((h.current_occupancy || 0) / h.total_capacity) * 100);
                  const avail = h.total_capacity - (h.current_occupancy || 0);
                  return (
                    <tr key={h.hostel_id} className="hover:bg-slate-50/80 transition-colors">
                      <td className="py-3 px-3 font-semibold text-slate-900">
                        {h.hostel_name}
                      </td>
                      <td className="py-3 px-3">
                        <span
                          className={`text-[10px] font-semibold px-2 py-0.5 rounded ${
                            h.hostel_type === 'BOYS'
                              ? 'bg-blue-50 text-blue-700'
                              : 'bg-rose-50 text-rose-700'
                          }`}
                        >
                          {h.hostel_type}
                        </span>
                      </td>
                      <td className="py-3 px-3 text-right font-mono tabular-nums text-slate-700">
                        {h.total_capacity}
                      </td>
                      <td className="py-3 px-3 text-right font-mono tabular-nums font-bold text-slate-900">
                        {h.current_occupancy}
                      </td>
                      <td className="py-3 px-3 text-right font-mono tabular-nums text-emerald-600 font-bold">
                        {avail}
                      </td>
                      <td className="py-3 px-3 text-right">
                        <div className="flex items-center justify-end gap-2">
                          <span className="font-mono text-xs tabular-nums text-slate-700">{pct}%</span>
                          <div className="w-12 h-1.5 bg-slate-200 rounded-full overflow-hidden">
                            <div
                              className="h-full bg-amber-500 rounded-full"
                              style={{ width: `${pct}%` }}
                            />
                          </div>
                        </div>
                      </td>
                    </tr>
                  );
                })}
              </tbody>
            </table>
          </div>
        </div>

        {/* Right 5 Cols: Urgent Action Queues & Grievances */}
        <div className="lg:col-span-5 space-y-6">
          {/* Pending Applications Card */}
          <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <FileText className="w-4 h-4 text-amber-600" />
                <h4 className="text-xs font-bold uppercase tracking-wider text-slate-900 font-mono">
                  Pending Applications ({pendingApps})
                </h4>
              </div>
              <button
                onClick={() => onNavigateTab('applications')}
                className="text-[11px] font-semibold text-blue-700 hover:underline"
              >
                Decide All →
              </button>
            </div>

            <div className="space-y-3 mt-3">
              {applications
                .filter((a) => a.status === 'PENDING')
                .map((app) => (
                  <div
                    key={app.application_id}
                    className="p-3 rounded-xl bg-amber-50/50 border border-amber-200/60 text-xs"
                  >
                    <div className="flex items-center justify-between font-bold text-slate-900">
                      <span>{app.student_name}</span>
                      <span className="font-mono text-amber-700">{app.registration_no}</span>
                    </div>
                    <p className="text-[11px] text-slate-600 mt-1 line-clamp-2">{app.reason}</p>
                    <div className="mt-2 pt-2 border-t border-amber-200/40 flex items-center justify-between text-[10px] text-slate-500 font-mono">
                      <span>Home Distance: {app.distance_from_home_km} km</span>
                      <span className="text-amber-800 font-bold">Merit: {app.academic_score}%</span>
                    </div>
                  </div>
                ))}
            </div>
          </div>

          {/* Active Maintenance Complaints Card */}
          <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100">
              <div className="flex items-center gap-2">
                <AlertCircle className="w-4 h-4 text-rose-600" />
                <h4 className="text-xs font-bold uppercase tracking-wider text-slate-900 font-mono">
                  Active Grievances ({openComplaints})
                </h4>
              </div>
              <button
                onClick={() => onNavigateTab('complaints')}
                className="text-[11px] font-semibold text-blue-700 hover:underline"
              >
                Grievance Desk →
              </button>
            </div>

            <div className="space-y-3 mt-3">
              {complaints.slice(0, 2).map((c) => (
                <div key={c.complaint_id} className="p-3 rounded-xl bg-slate-50 border border-slate-200 text-xs">
                  <div className="flex items-center justify-between mb-1">
                    <span className="font-semibold text-slate-900">{c.subject}</span>
                    <span className="text-[10px] font-mono px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 font-bold">
                      {c.complaint_type}
                    </span>
                  </div>
                  <div className="text-[11px] text-slate-500">
                    {c.hostel_name} · Room {c.room_number} · Filed by {c.student_name}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </div>
    </div>
  );
};
