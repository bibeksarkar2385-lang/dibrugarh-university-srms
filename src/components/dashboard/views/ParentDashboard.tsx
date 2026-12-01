import React, { useEffect, useState } from 'react';
import {
  AlertCircle,
  BedDouble,
  CalendarCheck,
  CreditCard,
  FileText,
  GraduationCap,
  RefreshCw,
  ShieldCheck,
  ShieldQuestion,
} from 'lucide-react';
import { fetchParentDashboardOverview } from '../../../services/apiBridge';
import type { ParentDashboardOverview } from '../../../types/srms';

const panelClass = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';

function formatCurrency(value: number): string {
  return new Intl.NumberFormat('en-IN', {
    style: 'currency',
    currency: 'INR',
    maximumFractionDigits: 0,
  }).format(value);
}

function formatDate(value: string): string {
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? value
    : date.toLocaleDateString('en-IN', { day: 'numeric', month: 'short', year: 'numeric' });
}

function formatStatus(value: string): string {
  return value.toLocaleLowerCase().replaceAll('_', ' ').replace(/^./, (letter) => letter.toUpperCase());
}

export const ParentDashboard: React.FC = () => {
  const [data, setData] = useState<ParentDashboardOverview | null>(null);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchParentDashboardOverview()
      .then((overview) => {
        if (active) setData(overview);
      })
      .catch((error: unknown) => {
        if (active) {
          setData(null);
          setErrorMessage(
            error instanceof Error ? error.message : 'Unable to load parent dashboard data.',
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
          Parent connect
        </p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">
          {data ? `Welcome, ${data.parent_name}` : 'Family Overview'}
        </h2>
        <p className="mt-1 max-w-2xl text-sm text-slate-500">
          Live academic, residential and wellbeing information for students linked to your account.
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
        <div className={`${panelClass} text-sm text-slate-500`}>Loading linked student records…</div>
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
              <h3 className="font-semibold">Parent dashboard data is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
            </div>
          </div>
        </div>
      </section>
    );
  }

  return (
    <section className="space-y-6">
      {header}

      {data.students.length === 0 ? (
        <div className={`${panelClass} text-sm text-slate-500`}>
          No students are currently linked to this parent account.
        </div>
      ) : (
        <div className="space-y-5">
          {data.students.map((student) => {
            const fullName = [student.first_name, student.middle_name, student.last_name]
              .filter(Boolean)
              .join(' ');
            const metrics = [
              {
                label: 'Accommodation',
                value: student.room_number ? `Room ${student.room_number}` : 'Not allocated',
                detail: [student.hostel_name, student.block_name].filter(Boolean).join(' · ') || 'No active room assignment',
                icon: BedDouble,
                tone: 'blue',
              },
              {
                label: 'Latest CGPA',
                value: student.cgpa === null ? '—' : student.cgpa.toFixed(2),
                detail: student.academic_year
                  ? `${student.academic_year} · Semester ${student.semester_number}`
                  : 'No result recorded',
                icon: GraduationCap,
                tone: 'violet',
              },
              {
                label: 'Hostel attendance',
                value: student.hostel_attendance_rate_30_days === null
                  ? '—'
                  : `${student.hostel_attendance_rate_30_days.toFixed(1)}%`,
                detail: `${student.hostel_attendance_sessions_30_days} recorded sessions · last 30 days`,
                icon: CalendarCheck,
                tone: 'green',
              },
              {
                label: 'Outstanding fees',
                value: formatCurrency(student.outstanding_amount),
                detail: 'Current recorded balance',
                icon: CreditCard,
                tone: 'amber',
              },
            ];
            const metricTone: Record<string, string> = {
              blue: 'bg-blue-50 text-blue-700',
              violet: 'bg-violet-50 text-violet-700',
              green: 'bg-emerald-50 text-emerald-700',
              amber: 'bg-amber-50 text-amber-700',
            };

            return (
              <article key={student.student_id} className="space-y-4">
                <div className={`${panelClass} flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between`}>
                  <div>
                    <h3 className="text-lg font-semibold text-slate-950">{fullName}</h3>
                    <p className="mt-1 text-sm text-slate-500">
                      {student.program_name} · {student.department_name}
                    </p>
                    <p className="mt-1 text-xs text-slate-500">
                      Registration {student.registration_no}{student.roll_no ? ` · Roll ${student.roll_no}` : ''}
                    </p>
                  </div>
                  <div className="flex items-center gap-2 text-sm text-slate-600">
                    {student.current_gate_status === 'INSIDE'
                      ? <ShieldCheck className="h-4 w-4 text-emerald-600" />
                      : <ShieldQuestion className="h-4 w-4 text-slate-500" />}
                    <span>
                      {student.current_gate_status
                        ? `Latest gate record: ${formatStatus(student.current_gate_status)}`
                        : 'No gate record'}
                    </span>
                  </div>
                </div>
                <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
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
                        <p className="mt-4 text-2xl font-bold tracking-tight text-slate-950 tabular-nums">
                          {metric.value}
                        </p>
                        <p className="mt-1 text-xs text-slate-500">{metric.detail}</p>
                      </article>
                    );
                  })}
                </div>
              </article>
            );
          })}
        </div>
      )}

      <article className={panelClass}>
        <div className="mb-4 flex items-center gap-2">
          <FileText className="h-4 w-4 text-blue-700" />
          <h3 className="text-base font-semibold text-slate-900">Recent leave requests</h3>
        </div>
        {data.recent_leaves.length === 0 ? (
          <p className="py-6 text-center text-sm text-slate-500">No linked leave requests are recorded.</p>
        ) : (
          <div className="divide-y divide-slate-100">
            {data.recent_leaves.map((leave) => (
              <div key={leave.leave_id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                <div>
                  <p className="text-sm font-medium text-slate-800">{leave.student_name} · {leave.reason}</p>
                  <p className="mt-0.5 text-xs text-slate-500">
                    {formatDate(leave.start_date)} – {formatDate(leave.end_date)}
                  </p>
                </div>
                <span className="w-fit rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                  {formatStatus(leave.status)}
                </span>
              </div>
            ))}
          </div>
        )}
      </article>
    </section>
  );
};
