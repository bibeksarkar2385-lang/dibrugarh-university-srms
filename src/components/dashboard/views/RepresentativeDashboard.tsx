import React, { useEffect, useState } from 'react';
import {
  AlertCircle,
  BedDouble,
  CalendarCheck,
  DoorOpen,
  RefreshCw,
  Users,
} from 'lucide-react';
import { fetchRepresentativeDashboardOverview } from '../../../services/apiBridge';
import type { RepresentativeDashboardOverview, RoleType } from '../../../types/srms';

interface RepresentativeDashboardProps {
  role: Extract<RoleType, 'PREFECT' | 'FLOOR_SECRETARY'>;
}

const panelClass = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';

function formatNumber(value: number): string {
  return new Intl.NumberFormat('en-IN').format(value);
}

function formatStatus(value: string): string {
  return value.toLocaleLowerCase().replaceAll('_', ' ').replace(/^./, (letter) => letter.toUpperCase());
}

export const RepresentativeDashboard: React.FC<RepresentativeDashboardProps> = ({ role }) => {
  const [data, setData] = useState<RepresentativeDashboardOverview | null>(null);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchRepresentativeDashboardOverview()
      .then((overview) => {
        if (active) setData(overview);
      })
      .catch((error: unknown) => {
        if (active) {
          setData(null);
          setErrorMessage(
            error instanceof Error ? error.message : 'Unable to load representative dashboard data.',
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

  const title = role === 'PREFECT' ? 'Floor Representative Overview' : 'Floor Operations Overview';
  const header = (
    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-blue-700">
          Hostel floor services
        </p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">{title}</h2>
        <p className="mt-1 max-w-2xl text-sm text-slate-500">
          Occupancy, attendance and open complaint counts limited to your active floor assignments.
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
        <div className={`${panelClass} text-sm text-slate-500`}>Loading your assigned floor records…</div>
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
              <h3 className="font-semibold">Floor data is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
            </div>
          </div>
        </div>
      </section>
    );
  }

  const summary = data.summary;
  const metrics = [
    { label: 'Assigned floors', value: formatNumber(summary.assigned_floors), icon: DoorOpen, tone: 'blue' },
    { label: 'Occupied beds', value: formatNumber(summary.occupied_beds), detail: `of ${formatNumber(summary.total_capacity)} capacity`, icon: BedDouble, tone: 'violet' },
    { label: 'Available beds', value: formatNumber(summary.available_beds), detail: `${formatNumber(summary.room_count)} rooms`, icon: BedDouble, tone: 'green' },
    { label: 'Attendance today', value: formatNumber(summary.students_recorded_today), detail: 'Assigned-floor records', icon: CalendarCheck, tone: 'amber' },
    { label: 'Open complaints', value: formatNumber(summary.open_complaints), detail: 'For current floor residents', icon: AlertCircle, tone: 'rose' },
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
              <p className="mt-4 text-3xl font-bold tracking-tight text-slate-950 tabular-nums">{metric.value}</p>
              {metric.detail && <p className="mt-1 text-xs text-slate-500">{metric.detail}</p>}
            </article>
          );
        })}
      </div>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <article className={panelClass}>
          <div className="mb-5 flex items-center gap-2">
            <BedDouble className="h-4 w-4 text-blue-700" />
            <h3 className="text-base font-semibold text-slate-900">Assigned floor occupancy</h3>
          </div>
          {data.floors.length === 0 ? (
            <p className="py-6 text-center text-sm text-slate-500">No room records are available for the assigned floors.</p>
          ) : (
            <div className="space-y-4">
              {data.floors.map((floor) => {
                const occupancy = floor.total_capacity > 0
                  ? (floor.occupied_beds / floor.total_capacity) * 100
                  : 0;
                return (
                  <div key={floor.floor_id}>
                    <div className="mb-1.5 flex items-center justify-between gap-3 text-sm">
                      <span className="truncate font-medium text-slate-700">
                        {floor.hostel_name} · {floor.block_name} · {floor.floor_name}
                      </span>
                      <span className="shrink-0 font-semibold tabular-nums text-slate-900">
                        {occupancy.toFixed(1)}%
                      </span>
                    </div>
                    <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                      <div className="h-full rounded-full bg-blue-600" style={{ width: `${Math.min(100, occupancy)}%` }} />
                    </div>
                    <p className="mt-1 text-xs text-slate-500">
                      {formatNumber(floor.occupied_beds)} occupied · {formatNumber(floor.available_beds)} available · {formatNumber(floor.room_count)} rooms
                    </p>
                  </div>
                );
              })}
            </div>
          )}
        </article>

        <article className={panelClass}>
          <div className="mb-5 flex items-center gap-2">
            <Users className="h-4 w-4 text-amber-700" />
            <h3 className="text-base font-semibold text-slate-900">Today’s attendance records</h3>
          </div>
          {data.today_attendance.length === 0 ? (
            <p className="py-6 text-center text-sm text-slate-500">No attendance entries have been recorded today.</p>
          ) : (
            <div className="divide-y divide-slate-100">
              {data.today_attendance.map((item) => (
                <div key={item.attendance_status} className="flex items-center justify-between gap-3 py-3">
                  <span className="text-sm font-medium text-slate-700">{formatStatus(item.attendance_status)}</span>
                  <span className="text-sm font-semibold tabular-nums text-slate-900">
                    {formatNumber(item.student_count)}
                  </span>
                </div>
              ))}
            </div>
          )}
        </article>
      </div>
    </section>
  );
};
