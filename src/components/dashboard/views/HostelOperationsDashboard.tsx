import React, { useEffect, useState } from 'react';
import {
  AlertCircle,
  ArrowRight,
  BedDouble,
  Building2,
  ClipboardList,
  RefreshCw,
  Users,
} from 'lucide-react';
import { fetchHostelOperationsOverview } from '../../../services/apiBridge';
import type { HostelOperationsOverview } from '../../../types/srms';

interface HostelOperationsDashboardProps {
  onNavigateTab: (tab: string) => void;
  audience: 'chief-warden' | 'warden';
}

const panelClass = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';

function formatNumber(value: number): string {
  return new Intl.NumberFormat('en-IN').format(value);
}

function formatDate(value: string): string {
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleDateString();
}

export const HostelOperationsDashboard: React.FC<HostelOperationsDashboardProps> = ({
  onNavigateTab,
  audience,
}) => {
  const [data, setData] = useState<HostelOperationsOverview | null>(null);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchHostelOperationsOverview()
      .then((overview) => {
        if (active) setData(overview);
      })
      .catch((error: unknown) => {
        if (active) {
          setData(null);
          setErrorMessage(
            error instanceof Error ? error.message : 'Unable to load hostel operations data.',
          );
        }
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [refreshKey]);

  const title = audience === 'chief-warden' ? 'Hostel Administration' : 'Hostel Operations';
  const subtitle =
    audience === 'chief-warden'
      ? 'Monitor accommodation, student welfare and hostel operations across authorised halls.'
      : 'Monitor accommodation, attendance and student welfare for your assigned hostel.';

  const header = (
    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-blue-700">
          Residential operations
        </p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">{title}</h2>
        <p className="mt-1 max-w-2xl text-sm text-slate-500">{subtitle}</p>
      </div>
      <button
        type="button"
        onClick={() => setRefreshKey((key) => key + 1)}
        disabled={loading}
        className="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-blue-200 hover:text-blue-700 disabled:cursor-not-allowed disabled:opacity-60"
      >
        <RefreshCw className={`h-4 w-4 ${loading ? 'animate-spin' : ''}`} />
        Refresh data
      </button>
    </div>
  );

  if (loading && !data) {
    return (
      <section className="space-y-6">
        {header}
        <div className={`${panelClass} text-sm text-slate-500`}>Loading live hostel records…</div>
      </section>
    );
  }

  if (!data) {
    return (
      <section className="space-y-6">
        {header}
        <div className="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">
          <div className="flex items-start gap-3">
            <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-amber-700" />
            <div>
              <h3 className="font-semibold">Live hostel data is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
              <p className="mt-2 text-xs text-amber-800">
                Warden access requires an authenticated account with an active hostel assignment.
              </p>
            </div>
          </div>
        </div>
      </section>
    );
  }

  const metrics = [
    { label: 'Total hostels', value: data.summary.total_hostels, icon: Building2, tone: 'blue' },
    { label: 'Active boarders', value: data.summary.total_boarders, icon: Users, tone: 'green' },
    { label: 'Occupied rooms', value: data.summary.occupied_rooms, icon: BedDouble, tone: 'violet' },
    { label: 'Available rooms', value: data.summary.available_rooms, icon: BedDouble, tone: 'green' },
    { label: 'Pending applications', value: data.summary.pending_applications, icon: ClipboardList, tone: 'amber' },
    { label: 'Active complaints', value: data.summary.active_complaints, icon: AlertCircle, tone: 'rose' },
  ];
  const metricTone: Record<string, string> = {
    blue: 'bg-blue-50 text-blue-700',
    green: 'bg-emerald-50 text-emerald-700',
    violet: 'bg-violet-50 text-violet-700',
    amber: 'bg-amber-50 text-amber-700',
    rose: 'bg-rose-50 text-rose-700',
  };
  const maxApplications = Math.max(1, ...data.application_trend.map((month) => month.count));
  const maxComplaintCount = Math.max(1, ...data.complaint_statuses.map((item) => item.complaint_count));
  const totalAttendance = data.today_attendance.reduce((total, item) => total + item.student_count, 0);

  return (
    <section className="space-y-6">
      {header}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {metrics.map((metric) => {
          const Icon = metric.icon;
          return (
            <article key={metric.label} className={panelClass}>
              <div className="flex items-start justify-between gap-3">
                <p className="text-sm font-medium text-slate-500">{metric.label}</p>
                <span className={`rounded-xl p-2 ${metricTone[metric.tone]}`}>
                  <Icon className="h-4 w-4" />
                </span>
              </div>
              <p className="mt-4 text-3xl font-bold tracking-tight text-slate-950 tabular-nums">
                {formatNumber(metric.value)}
              </p>
            </article>
          );
        })}
      </div>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1.3fr)_minmax(280px,0.7fr)]">
        <article className={panelClass}>
          <div className="mb-5">
            <h3 className="text-base font-semibold text-slate-900">Hostel occupancy</h3>
            <p className="mt-1 text-xs text-slate-500">
              Current allocations and room capacity from the database.
            </p>
          </div>
          {data.hostels.length === 0 ? (
            <p className="py-8 text-center text-sm text-slate-500">No hostels are available in this scope.</p>
          ) : (
            <div className="space-y-5">
              {data.hostels.map((hostel) => {
                const occupancyRate = hostel.total_capacity > 0
                  ? Math.min(100, (hostel.current_occupancy / hostel.total_capacity) * 100)
                  : 0;
                return (
                  <div key={hostel.hostel_id}>
                    <div className="flex flex-col gap-2 sm:flex-row sm:items-start sm:justify-between">
                      <div className="min-w-0">
                        <div className="flex flex-wrap items-center gap-2">
                          <h4 className="text-sm font-semibold text-slate-900">{hostel.hostel_name}</h4>
                          <span className="rounded-full bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">
                            {hostel.hostel_code}
                          </span>
                          <span className={`rounded-full px-2 py-0.5 text-[10px] font-semibold ${
                            hostel.status === 'ACTIVE'
                              ? 'bg-emerald-50 text-emerald-700'
                              : hostel.status === 'MAINTENANCE'
                                ? 'bg-amber-50 text-amber-700'
                                : 'bg-slate-100 text-slate-600'
                          }`}>
                            {hostel.status}
                          </span>
                        </div>
                        <p className="mt-1 text-xs text-slate-500">
                          {hostel.hostel_type} · Warden: {hostel.warden_name || 'No active assignment'}
                        </p>
                      </div>
                      <p className="shrink-0 text-xs font-semibold tabular-nums text-slate-700">
                        {formatNumber(hostel.current_occupancy)} / {formatNumber(hostel.total_capacity)} beds
                      </p>
                    </div>
                    <div className="mt-3 h-2 overflow-hidden rounded-full bg-slate-100">
                      <div
                        className="h-full rounded-full bg-blue-600 transition-[width] duration-300"
                        style={{ width: `${occupancyRate}%` }}
                        aria-label={`${Math.round(occupancyRate)} percent occupancy`}
                      />
                    </div>
                    <div className="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-[11px] text-slate-500">
                      <span>{formatNumber(hostel.occupied_rooms)} occupied rooms</span>
                      <span>{formatNumber(hostel.available_rooms)} rooms with availability</span>
                      <span>{formatNumber(hostel.total_rooms)} total rooms</span>
                    </div>
                  </div>
                );
              })}
            </div>
          )}
        </article>

        <div className="space-y-6">
          <article className={panelClass}>
            <h3 className="text-base font-semibold text-slate-900">Applications by month</h3>
            <p className="mt-1 text-xs text-slate-500">Six-month application history.</p>
            {data.application_trend.length === 0 ? (
              <p className="py-8 text-center text-sm text-slate-500">No application history found.</p>
            ) : (
              <div className="mt-5 flex h-36 items-end justify-around gap-2 border-b border-slate-100">
                {data.application_trend.map((month) => (
                  <div key={month.month} className="flex h-full flex-1 flex-col items-center justify-end gap-2">
                    <span className="text-[10px] tabular-nums text-slate-500">{month.count}</span>
                    <div
                      className="w-full max-w-10 rounded-t-md bg-blue-500"
                      style={{ height: `${(month.count / maxApplications) * 88}px` }}
                      aria-label={`${month.month}: ${month.count} applications`}
                    />
                    <span className="pb-2 text-[10px] text-slate-500">{month.month}</span>
                  </div>
                ))}
              </div>
            )}
          </article>

          <article className={panelClass}>
            <h3 className="text-base font-semibold text-slate-900">Today’s attendance</h3>
            <p className="mt-1 text-xs text-slate-500">{formatNumber(totalAttendance)} recorded boarders.</p>
            {data.today_attendance.length === 0 ? (
              <p className="py-6 text-center text-sm text-slate-500">No attendance records for today.</p>
            ) : (
              <div className="mt-4 space-y-3">
                {data.today_attendance.map((item) => (
                  <div key={item.attendance_status} className="flex items-center justify-between gap-3 text-xs">
                    <span className="text-slate-600">{item.attendance_status.replaceAll('_', ' ')}</span>
                    <span className="font-semibold tabular-nums text-slate-900">{formatNumber(item.student_count)}</span>
                  </div>
                ))}
              </div>
            )}
          </article>
        </div>
      </div>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <article className={panelClass}>
          <div className="mb-4 flex items-center justify-between gap-3">
            <div>
              <h3 className="text-base font-semibold text-slate-900">Pending applications</h3>
              <p className="mt-1 text-xs text-slate-500">Live application records requiring review.</p>
            </div>
            <button type="button" onClick={() => onNavigateTab('applications')} className="text-xs font-semibold text-blue-700 hover:text-blue-800">
              Open applications <ArrowRight className="ml-1 inline h-3.5 w-3.5" />
            </button>
          </div>
          <div className="overflow-x-auto">
            <table className="w-full min-w-[560px] text-left text-xs">
              <thead>
                <tr className="border-b border-slate-100 text-[11px] uppercase tracking-wide text-slate-500">
                  <th className="pb-3 pr-4 font-semibold">Student</th>
                  <th className="pb-3 pr-4 font-semibold">Preferred hostel</th>
                  <th className="pb-3 font-semibold">Applied</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.pending_applications.map((application) => (
                  <tr key={application.application_id} className="hover:bg-slate-50">
                    <td className="py-3 pr-4">
                      <p className="font-medium text-slate-800">{application.student_name}</p>
                      <p className="mt-0.5 text-[10px] text-slate-500">{application.registration_no}</p>
                    </td>
                    <td className="py-3 pr-4 text-slate-600">{application.preferred_hostel_name || 'No preference'}</td>
                    <td className="py-3 text-slate-500">{formatDate(application.application_date)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {data.pending_applications.length === 0 && (
              <p className="py-8 text-center text-sm text-slate-500">No pending applications.</p>
            )}
          </div>
        </article>

        <article className={panelClass}>
          <div className="mb-4">
            <h3 className="text-base font-semibold text-slate-900">Complaints by status</h3>
            <p className="mt-1 text-xs text-slate-500">Counts by status and recent open work.</p>
          </div>
          {data.complaint_statuses.length === 0 ? (
            <p className="py-5 text-sm text-slate-500">No complaint records found.</p>
          ) : (
            <div className="mb-4 grid grid-cols-2 gap-3">
              {data.complaint_statuses.map((item) => (
                <div key={item.status} className="rounded-xl bg-slate-50 p-3">
                  <p className="text-[10px] font-semibold uppercase tracking-wide text-slate-500">{item.status.replaceAll('_', ' ')}</p>
                  <p className="mt-1 text-lg font-bold tabular-nums text-slate-900">{formatNumber(item.complaint_count)}</p>
                  <div className="mt-2 h-1.5 overflow-hidden rounded-full bg-slate-200">
                    <div className="h-full rounded-full bg-blue-500" style={{ width: `${(item.complaint_count / maxComplaintCount) * 100}%` }} />
                  </div>
                </div>
              ))}
            </div>
          )}
          <div className="space-y-3">
            {data.active_complaints.map((complaint) => (
              <div key={complaint.complaint_id} className="rounded-xl border border-slate-100 p-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="text-xs font-semibold text-slate-800">{complaint.subject}</p>
                  <span className="rounded-full bg-amber-50 px-2 py-0.5 text-[10px] font-semibold text-amber-700">{complaint.status}</span>
                </div>
                <p className="mt-1 text-[11px] text-slate-500">
                  {complaint.hostel_name} · {complaint.student_name} · {complaint.complaint_type}
                </p>
              </div>
            ))}
            {data.active_complaints.length === 0 && (
              <p className="py-4 text-center text-sm text-slate-500">No active complaints.</p>
            )}
          </div>
        </article>
      </div>

      <article className={panelClass}>
        <div className="mb-4 flex items-center justify-between gap-3">
          <div>
            <h3 className="text-base font-semibold text-slate-900">Recent room allocations</h3>
            <p className="mt-1 text-xs text-slate-500">Current allocations, newest start date first.</p>
          </div>
          <button type="button" onClick={() => onNavigateTab('allocations')} className="text-xs font-semibold text-blue-700 hover:text-blue-800">
            View allocations <ArrowRight className="ml-1 inline h-3.5 w-3.5" />
          </button>
        </div>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[620px] text-left text-xs">
            <thead>
              <tr className="border-b border-slate-100 text-[11px] uppercase tracking-wide text-slate-500">
                <th className="pb-3 pr-4 font-semibold">Student</th>
                <th className="pb-3 pr-4 font-semibold">Hostel</th>
                <th className="pb-3 pr-4 font-semibold">Room</th>
                <th className="pb-3 font-semibold">Start date</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {data.recent_allocations.map((allocation) => (
                <tr key={allocation.allocation_id} className="hover:bg-slate-50">
                  <td className="py-3 pr-4">
                    <p className="font-medium text-slate-800">{allocation.student_name}</p>
                    <p className="mt-0.5 text-[10px] text-slate-500">{allocation.registration_no}</p>
                  </td>
                  <td className="py-3 pr-4 text-slate-600">{allocation.hostel_name}</td>
                  <td className="py-3 pr-4 font-medium text-slate-700">{allocation.room_number}</td>
                  <td className="py-3 text-slate-500">{formatDate(allocation.allocation_start_date)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          {data.recent_allocations.length === 0 && (
            <p className="py-8 text-center text-sm text-slate-500">No active room allocations.</p>
          )}
        </div>
      </article>
      <p className="text-right text-[10px] text-slate-400">
        {data.scope === 'university' ? 'University-wide data' : 'Restricted to active hostel assignments'} · Updated {new Date(data.generated_at).toLocaleString()}
      </p>
    </section>
  );
};
