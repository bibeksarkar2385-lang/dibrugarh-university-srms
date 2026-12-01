import React, { useEffect, useState } from 'react';
import {
  AlertCircle,
  BookOpen,
  Clock3,
  RefreshCw,
  Users,
} from 'lucide-react';
import { fetchLibraryDashboardOverview } from '../../../services/apiBridge';
import type { LibraryDashboardOverview } from '../../../types/srms';

const panelClass = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';

function formatNumber(value: number): string {
  return new Intl.NumberFormat('en-IN').format(value);
}

function formatDateTime(value: string): string {
  const date = new Date(value);
  return Number.isNaN(date.getTime()) ? value : date.toLocaleString();
}

function formatDuration(minutes: number | null): string {
  if (minutes === null) return '—';
  const hours = Math.floor(minutes / 60);
  const remainder = minutes % 60;
  return hours > 0 ? `${hours}h ${remainder}m` : `${remainder}m`;
}

export const LibraryStaffView: React.FC = () => {
  const [data, setData] = useState<LibraryDashboardOverview | null>(null);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchLibraryDashboardOverview()
      .then((overview) => {
        if (active) setData(overview);
      })
      .catch((error: unknown) => {
        if (active) {
          setData(null);
          setErrorMessage(
            error instanceof Error ? error.message : 'Unable to load library dashboard data.',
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
          Library services
        </p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">
          Library Activity
        </h2>
        <p className="mt-1 max-w-2xl text-sm text-slate-500">
          Student visits and recorded study durations from the library access log.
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
        <div className={`${panelClass} text-sm text-slate-500`}>Loading library visit records…</div>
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
              <h3 className="font-semibold">Library data is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
            </div>
          </div>
        </div>
      </section>
    );
  }

  const summary = data.summary;
  const metrics = [
    { label: 'Currently inside', value: formatNumber(summary.visitors_inside), detail: 'Open visit records', icon: Users, tone: 'cyan' },
    { label: 'Visits today', value: formatNumber(summary.visits_today), detail: `${formatNumber(summary.unique_visitors_today)} unique students`, icon: BookOpen, tone: 'blue' },
    { label: 'Study time', value: formatDuration(summary.study_minutes_30_days), detail: 'Recorded in the last 30 days', icon: Clock3, tone: 'violet' },
  ];
  const metricTone: Record<string, string> = {
    cyan: 'bg-cyan-50 text-cyan-700',
    blue: 'bg-blue-50 text-blue-700',
    violet: 'bg-violet-50 text-violet-700',
  };

  return (
    <section className="space-y-6">
      {header}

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
              <p className="mt-4 text-3xl font-bold tracking-tight text-slate-950 tabular-nums">{metric.value}</p>
              <p className="mt-1 text-xs text-slate-500">{metric.detail}</p>
            </article>
          );
        })}
      </div>

      <article className={`${panelClass} overflow-hidden p-0`}>
        <div className="border-b border-slate-100 p-5">
          <div className="flex items-center gap-2">
            <BookOpen className="h-4 w-4 text-cyan-700" />
            <h3 className="text-base font-semibold text-slate-900">Recent library visits</h3>
          </div>
          <p className="mt-1 text-sm text-slate-500">Latest check-in records and recorded session durations.</p>
        </div>
        {data.recent_visits.length === 0 ? (
          <p className="p-6 text-center text-sm text-slate-500">No library visits are recorded.</p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[700px] text-left text-sm">
              <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                  <th className="px-5 py-3 font-medium">Student</th>
                  <th className="px-5 py-3 font-medium">Department</th>
                  <th className="px-5 py-3 font-medium">Check-in</th>
                  <th className="px-5 py-3 font-medium">Duration</th>
                  <th className="px-5 py-3 font-medium">Method</th>
                  <th className="px-5 py-3 font-medium">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {data.recent_visits.map((visit) => (
                  <tr key={visit.visit_id}>
                    <td className="px-5 py-4">
                      <p className="font-semibold text-slate-900">{visit.student_name}</p>
                      <p className="mt-0.5 text-xs text-slate-500">{visit.registration_no}</p>
                    </td>
                    <td className="px-5 py-4 text-slate-600">{visit.department_name}</td>
                    <td className="whitespace-nowrap px-5 py-4 text-slate-600">{formatDateTime(visit.entry_time)}</td>
                    <td className="px-5 py-4 tabular-nums text-slate-600">{formatDuration(visit.duration_minutes)}</td>
                    <td className="px-5 py-4 text-slate-600">{visit.entry_method}</td>
                    <td className="px-5 py-4">
                      <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                        {visit.visit_status}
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
        Library check-in/check-out scanning is not connected here. This view displays stored visit records only.
      </p>
    </section>
  );
};
