import React, { useEffect, useState } from 'react';
import {
  AlertCircle,
  ArrowRight,
  BedDouble,
  Building2,
  ClipboardList,
  CreditCard,
  GraduationCap,
  RefreshCw,
  Users,
} from 'lucide-react';
import { fetchUniversityDashboardOverview } from '../../../services/apiBridge';
import type { UniversityDashboardOverview } from '../../../types/srms';

interface UniversityOverviewDashboardProps {
  role: 'VICE_CHANCELLOR' | 'REGISTRAR';
  onNavigateTab: (tab: string) => void;
}

const panelClass = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';

function formatNumber(value: number): string {
  return new Intl.NumberFormat('en-IN').format(value);
}

function formatCurrency(value: number): string {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 0,
  }).format(value);
}

export const UniversityOverviewDashboard: React.FC<UniversityOverviewDashboardProps> = ({
  role,
  onNavigateTab,
}) => {
  const [data, setData] = useState<UniversityDashboardOverview | null>(null);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchUniversityDashboardOverview()
      .then((overview) => {
        if (active) setData(overview);
      })
      .catch((error: unknown) => {
        if (active) {
          setData(null);
          setErrorMessage(
            error instanceof Error ? error.message : 'Unable to load university dashboard data.',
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

  const executive = role === 'VICE_CHANCELLOR';
  const title = executive ? 'Executive Overview' : 'University Records Overview';
  const header = (
    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-blue-700">
          {executive ? 'Office of the Vice-Chancellor' : 'Secretariat of the Registrar'}
        </p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">{title}</h2>
        <p className="mt-1 max-w-2xl text-sm text-slate-500">
          University-wide student, residential, finance and academic indicators from current records.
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
        <div className={`${panelClass} text-sm text-slate-500`}>Loading live university records…</div>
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
              <h3 className="font-semibold">University data is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
            </div>
          </div>
        </div>
      </section>
    );
  }

  const summary = data.summary;
  const occupancyRate = summary.total_capacity > 0
    ? `${((summary.occupied_beds / summary.total_capacity) * 100).toFixed(1)}%`
    : '—';
  const metrics = [
    { label: 'Active students', value: formatNumber(summary.active_students), detail: `${formatNumber(summary.total_students)} total records`, icon: Users, tone: 'blue' },
    { label: 'Residential hostels', value: formatNumber(summary.active_hostels), detail: `${formatNumber(summary.total_hostels)} total halls`, icon: Building2, tone: 'violet' },
    { label: 'Bed occupancy', value: occupancyRate, detail: `${formatNumber(summary.occupied_beds)} / ${formatNumber(summary.total_capacity)} beds`, icon: BedDouble, tone: 'green' },
    { label: 'Outstanding fees', value: formatCurrency(summary.outstanding_amount), detail: `From ${formatCurrency(summary.total_invoiced)} invoiced`, icon: CreditCard, tone: 'amber' },
    { label: 'Pending applications', value: formatNumber(summary.pending_applications), detail: 'Hostel applications', icon: ClipboardList, tone: 'blue' },
    { label: 'Open complaints', value: formatNumber(summary.open_complaints), detail: `${formatNumber(summary.resolved_complaints)} resolved or closed of ${formatNumber(summary.total_complaints)}`, icon: AlertCircle, tone: 'rose' },
  ];
  const metricTone: Record<string, string> = {
    blue: 'bg-blue-50 text-blue-700',
    violet: 'bg-violet-50 text-violet-700',
    green: 'bg-emerald-50 text-emerald-700',
    amber: 'bg-amber-50 text-amber-700',
    rose: 'bg-rose-50 text-rose-700',
  };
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
                <span className={`rounded-xl p-2.5 ${metricTone[metric.tone]}`}>
                  <Icon className="h-5 w-5" />
                </span>
              </div>
              <p className="mt-4 text-2xl font-bold tracking-tight text-slate-950 tabular-nums">{metric.value}</p>
              <p className="mt-1 text-xs text-slate-500">{metric.detail}</p>
            </article>
          );
        })}
      </div>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <article className={panelClass}>
          <div className="mb-5">
            <h3 className="text-base font-semibold text-slate-900">Residential occupancy</h3>
            <p className="mt-1 text-sm text-slate-500">Recorded residents compared with each hall’s configured capacity.</p>
          </div>
          {data.hostels.length === 0 ? (
            <p className="py-8 text-center text-sm text-slate-500">No hostel records are available.</p>
          ) : (
            <div className="space-y-4">
              {data.hostels.map((hostel) => (
                <div key={hostel.hostel_id}>
                  <div className="mb-1.5 flex items-center justify-between gap-3 text-sm">
                    <span className="truncate font-medium text-slate-700">{hostel.hostel_name}</span>
                    <span className="shrink-0 font-semibold tabular-nums text-slate-900">
                      {hostel.occupancy_rate === null ? '—' : `${hostel.occupancy_rate.toFixed(1)}%`}
                    </span>
                  </div>
                  <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                    <div
                      className="h-full rounded-full bg-blue-600"
                      style={{
                        width: `${Math.min(100, hostel.occupancy_rate ?? 0)}%`,
                      }}
                    />
                  </div>
                  <p className="mt-1 text-xs text-slate-500">
                    {formatNumber(hostel.occupied_beds)} occupied of {formatNumber(hostel.total_capacity)} beds
                    {' · '}{formatNumber(hostel.room_count)} rooms
                  </p>
                </div>
              ))}
            </div>
          )}
        </article>

        <article className={panelClass}>
          <div className="mb-5 flex items-start justify-between gap-3">
            <div>
              <h3 className="text-base font-semibold text-slate-900">Academic snapshot</h3>
              <p className="mt-1 text-sm text-slate-500">Aggregate outcomes from recorded semester results.</p>
            </div>
            <span className="rounded-xl bg-violet-50 p-2.5 text-violet-700">
              <GraduationCap className="h-5 w-5" />
            </span>
          </div>
          <div className="grid grid-cols-2 gap-4">
            <div className="rounded-xl bg-slate-50 p-4">
              <p className="text-xs font-medium text-slate-500">Results recorded</p>
              <p className="mt-2 text-2xl font-bold tabular-nums text-slate-950">{formatNumber(summary.total_results)}</p>
            </div>
            <div className="rounded-xl bg-slate-50 p-4">
              <p className="text-xs font-medium text-slate-500">Average SGPA</p>
              <p className="mt-2 text-2xl font-bold tabular-nums text-slate-950">
                {summary.average_sgpa === null ? '—' : summary.average_sgpa.toFixed(2)}
              </p>
            </div>
            <div className="col-span-2 rounded-xl bg-slate-50 p-4">
              <div className="flex items-center justify-between gap-3">
                <p className="text-xs font-medium text-slate-500">Pass / promotion rate</p>
                <p className="text-sm font-bold tabular-nums text-slate-950">
                  {summary.pass_rate === null ? '—' : `${summary.pass_rate.toFixed(1)}%`}
                </p>
              </div>
              <div className="mt-2 h-2 overflow-hidden rounded-full bg-slate-200">
                <div
                  className="h-full rounded-full bg-emerald-600"
                  style={{ width: `${Math.min(100, summary.pass_rate ?? 0)}%` }}
                />
              </div>
            </div>
          </div>
          <div className="mt-5 flex flex-wrap gap-2">
            <button type="button" onClick={() => onNavigateTab('students')} className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
              Student records <ArrowRight className="h-3.5 w-3.5" />
            </button>
            <button type="button" onClick={() => onNavigateTab('hostels')} className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
              Hostel records <ArrowRight className="h-3.5 w-3.5" />
            </button>
            <button type="button" onClick={() => onNavigateTab('fees')} className="inline-flex items-center gap-1 rounded-lg border border-slate-200 px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
              Fee ledger <ArrowRight className="h-3.5 w-3.5" />
            </button>
          </div>
        </article>
      </div>
    </section>
  );
};
