import React, { useEffect, useState } from 'react';
import {
  AlertCircle,
  DoorOpen,
  LogIn,
  LogOut,
  RefreshCw,
  ShieldCheck,
  Users,
} from 'lucide-react';
import { fetchSecurityDashboardOverview } from '../../../services/apiBridge';
import type { SecurityDashboardOverview } from '../../../types/srms';

const panelClass = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';

function formatDateTime(value: string | null): string {
  if (!value) return '—';
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

export const SecurityGuardView: React.FC = () => {
  const [data, setData] = useState<SecurityDashboardOverview | null>(null);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchSecurityDashboardOverview()
      .then((overview) => {
        if (active) setData(overview);
      })
      .catch((error: unknown) => {
        if (active) {
          setData(null);
          setErrorMessage(
            error instanceof Error ? error.message : 'Unable to load security dashboard data.',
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

  const header = (
    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-blue-700">
          Campus security
        </p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">
          Gate Activity
        </h2>
        <p className="mt-1 max-w-2xl text-sm text-slate-500">
          Today’s assigned post and gate movements from the recorded security log.
        </p>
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
        <div className={`${panelClass} text-sm text-slate-500`}>Loading assigned gate activity…</div>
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
              <h3 className="font-semibold">Gate activity is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
            </div>
          </div>
        </div>
      </section>
    );
  }

  const metrics = [
    { label: 'Students inside', value: data.summary.students_inside, icon: LogIn, tone: 'green' },
    { label: 'Students outside', value: data.summary.students_outside, icon: LogOut, tone: 'rose' },
    { label: 'Gate records today', value: data.summary.scans_today, icon: DoorOpen, tone: 'blue' },
  ];
  const metricTone: Record<string, string> = {
    green: 'bg-emerald-50 text-emerald-700',
    rose: 'bg-rose-50 text-rose-700',
    blue: 'bg-blue-50 text-blue-700',
  };

  return (
    <section className="space-y-6">
      {header}

      <article className={panelClass}>
        <div className="flex items-start gap-3">
          <span className="rounded-xl bg-blue-50 p-2.5 text-blue-700">
            <ShieldCheck className="h-5 w-5" />
          </span>
          <div>
            <h3 className="text-base font-semibold text-slate-900">Today’s assigned post</h3>
            <p className="mt-1 text-sm text-slate-600">{data.guard_name}</p>
            <div className="mt-2 flex flex-wrap gap-2">
              {data.assignments.map((assignment) => (
                <span
                  key={`${assignment.guard_id}-${assignment.hostel_id}-${assignment.shift}`}
                  className="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-700"
                >
                  {assignment.hostel_name} · {assignment.shift}
                </span>
              ))}
            </div>
          </div>
        </div>
      </article>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        {metrics.map((metric) => {
          const Icon = metric.icon;
          return (
            <article key={metric.label} className={panelClass}>
              <div className="flex items-start justify-between gap-3">
                <p className="text-sm font-medium text-slate-500">{metric.label}</p>
                <span className={`rounded-xl p-2.5 ${metricTone[metric.tone]}`}>
                  <Icon className="h-5 w-5" />
                </span>
              </div>
              <p className="mt-4 text-3xl font-bold tracking-tight text-slate-950 tabular-nums">
                {new Intl.NumberFormat('en-IN').format(metric.value)}
              </p>
            </article>
          );
        })}
      </div>

      <article className={`${panelClass} overflow-hidden p-0`}>
        <div className="border-b border-slate-100 p-5">
          <div className="flex items-center gap-2">
            <Users className="h-4 w-4 text-slate-500" />
            <h3 className="text-base font-semibold text-slate-900">Recent gate movements</h3>
          </div>
          <p className="mt-1 text-sm text-slate-500">Latest records for today’s assigned hostel posts.</p>
        </div>
        {data.recent_movements.length === 0 ? (
          <p className="p-6 text-center text-sm text-slate-500">No gate movement records are available.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[700px] text-left text-sm">
              <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                  <th className="px-5 py-3 font-medium">Student</th>
                  <th className="px-5 py-3 font-medium">Hostel / room</th>
                  <th className="px-5 py-3 font-medium">Purpose</th>
                  <th className="px-5 py-3 font-medium">Recorded</th>
                  <th className="px-5 py-3 font-medium">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.recent_movements.map((movement) => (
                  <tr key={movement.gate_log_id}>
                    <td className="px-5 py-4">
                      <p className="font-semibold text-slate-900">{movement.student_name}</p>
                      <p className="mt-0.5 text-xs text-slate-500">{movement.registration_no}</p>
                    </td>
                    <td className="px-5 py-4 text-slate-600">
                      {movement.hostel_name}{movement.room_number ? ` · Room ${movement.room_number}` : ''}
                    </td>
                    <td className="max-w-56 truncate px-5 py-4 text-slate-600">{movement.purpose || '—'}</td>
                    <td className="whitespace-nowrap px-5 py-4 text-slate-600">
                      {formatDateTime(movement.exit_time || movement.entry_time)}
                    </td>
                    <td className="px-5 py-4">
                      <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                        {movement.status}
                      </span>
                    </td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </article>

      <p className="text-xs leading-relaxed text-slate-500">
        Gate entry/exit recording is not connected here. This view displays stored records only; it does not authorize or log a movement.
      </p>
    </section>
  );
};
