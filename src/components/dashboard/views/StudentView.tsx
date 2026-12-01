import React, { useEffect, useState } from 'react';
import {
  AlertCircle,
  ArrowRight,
  BedDouble,
  BookOpen,
  CalendarCheck,
  CheckCircle2,
  Clock3,
  CreditCard,
  FileText,
  GraduationCap,
  RefreshCw,
  ShieldCheck,
  ShieldQuestion,
  Wrench,
} from 'lucide-react';
import { fetchStudentDashboardOverview } from '../../../services/apiBridge';
import type { StudentDashboardOverview } from '../../../types/srms';

interface StudentViewProps {
  onNavigateTab: (tabId: string) => void;
}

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

export const StudentView: React.FC<StudentViewProps> = ({ onNavigateTab }) => {
  const [data, setData] = useState<StudentDashboardOverview | null>(null);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchStudentDashboardOverview()
      .then((overview) => {
        if (active) setData(overview);
      })
      .catch((error: unknown) => {
        if (active) {
          setData(null);
          setErrorMessage(
            error instanceof Error ? error.message : 'Unable to load student dashboard data.',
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
          Student self-service
        </p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">
          {data ? `Welcome, ${data.student.first_name}` : 'Student Overview'}
        </h2>
        <p className="mt-1 max-w-2xl text-sm text-slate-500">
          Your accommodation, academic progress and residential records in one place.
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
        <div className={`${panelClass} text-sm text-slate-500`}>Loading your live records…</div>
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
              <h3 className="font-semibold">Your dashboard data is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
            </div>
          </div>
        </div>
      </section>
    );
  }

  const { student, summary } = data;
  const fullName = [student.first_name, student.middle_name, student.last_name].filter(Boolean).join(' ');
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
      value: summary.hostel_attendance_rate_30_days === null
        ? '—'
        : `${summary.hostel_attendance_rate_30_days.toFixed(1)}%`,
      detail: `${summary.hostel_attendance_sessions_30_days} recorded sessions · last 30 days`,
      icon: CalendarCheck,
      tone: 'green',
    },
    {
      label: 'Outstanding fees',
      value: formatCurrency(summary.outstanding_amount),
      detail: `${summary.invoice_count} active fee records`,
      icon: CreditCard,
      tone: 'amber',
    },
    {
      label: 'Open requests',
      value: String(summary.active_complaints + summary.pending_leave_requests),
      detail: `${summary.active_complaints} complaints · ${summary.pending_leave_requests} leave requests`,
      icon: Wrench,
      tone: 'rose',
    },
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

      <article className="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
        <div className="flex min-w-0 items-center gap-4">
          <div className="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-blue-50 text-lg font-bold text-blue-800">
            {student.first_name.charAt(0)}
          </div>
          <div className="min-w-0">
            <p className="truncate text-base font-semibold text-slate-950">{fullName}</p>
            <p className="mt-0.5 text-sm text-slate-500">
              {student.program_name} · {student.department_name}
            </p>
            <p className="mt-0.5 text-xs text-slate-500">
              Registration {student.registration_no}{student.roll_no ? ` · Roll ${student.roll_no}` : ''}
            </p>
          </div>
        </div>
        <div className="flex items-center gap-2 text-sm">
          {student.profile_verified ? (
            <CheckCircle2 className="h-4 w-4 text-emerald-600" />
          ) : (
            <ShieldQuestion className="h-4 w-4 text-amber-600" />
          )}
          <span className={student.profile_verified ? 'text-emerald-700' : 'text-amber-700'}>
            {student.profile_verified ? 'Profile verified' : 'Profile verification pending'}
          </span>
          <span className="ml-2 rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-600">
            {formatStatus(student.student_status)}
          </span>
        </div>
      </article>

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
              <p className="mt-4 text-2xl font-bold tracking-tight text-slate-950 tabular-nums">
                {metric.value}
              </p>
              <p className="mt-1 text-xs text-slate-500">{metric.detail}</p>
            </article>
          );
        })}
      </div>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <article className={panelClass}>
          <div className="mb-4 flex items-center justify-between gap-3">
            <div className="flex items-center gap-2">
              <FileText className="h-4 w-4 text-blue-700" />
              <h3 className="text-base font-semibold text-slate-900">Recent leave requests</h3>
            </div>
            <button
              type="button"
              onClick={() => onNavigateTab('leave')}
              className="inline-flex items-center gap-1 text-sm font-semibold text-blue-700 hover:text-blue-900"
            >
              View leave
              <ArrowRight className="h-4 w-4" />
            </button>
          </div>
          {data.recent_leaves.length === 0 ? (
            <p className="py-6 text-center text-sm text-slate-500">No leave requests recorded.</p>
          ) : (
            <div className="divide-y divide-slate-100">
              {data.recent_leaves.map((leave) => (
                <div key={leave.leave_id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                  <div>
                    <p className="text-sm font-medium text-slate-800">{leave.reason}</p>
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

        <article className={panelClass}>
          <div className="mb-4 flex items-center justify-between gap-3">
            <div className="flex items-center gap-2">
              <AlertCircle className="h-4 w-4 text-amber-700" />
              <h3 className="text-base font-semibold text-slate-900">Recent complaints</h3>
            </div>
            <button
              type="button"
              onClick={() => onNavigateTab('complaints')}
              className="inline-flex items-center gap-1 text-sm font-semibold text-blue-700 hover:text-blue-900"
            >
              View complaints
              <ArrowRight className="h-4 w-4" />
            </button>
          </div>
          {data.recent_complaints.length === 0 ? (
            <p className="py-6 text-center text-sm text-slate-500">No complaints recorded.</p>
          ) : (
            <div className="divide-y divide-slate-100">
              {data.recent_complaints.map((complaint) => (
                <div key={complaint.complaint_id} className="flex flex-col gap-2 py-3 sm:flex-row sm:items-center sm:justify-between">
                  <div className="min-w-0">
                    <p className="truncate text-sm font-medium text-slate-800">{complaint.subject}</p>
                    <p className="mt-0.5 text-xs text-slate-500">
                      {formatStatus(complaint.complaint_type)} · {formatDate(complaint.complaint_date)}
                    </p>
                  </div>
                  <span className="w-fit rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600">
                    {formatStatus(complaint.status)}
                  </span>
                </div>
              ))}
            </div>
          )}
        </article>
      </div>

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <button
          type="button"
          onClick={() => onNavigateTab('fees')}
          className={`${panelClass} flex items-center justify-between text-left transition hover:border-blue-200 hover:shadow-md`}
        >
          <span>
            <span className="block font-semibold text-slate-900">Fee statement</span>
            <span className="mt-1 block text-xs text-slate-500">Review invoices and recorded payments</span>
          </span>
          <CreditCard className="h-5 w-5 text-blue-700" />
        </button>
        <div className={`${panelClass} flex items-center gap-3`}>
          <span className="rounded-xl bg-cyan-50 p-2.5 text-cyan-700">
            <BookOpen className="h-5 w-5" />
          </span>
          <div>
            <p className="font-semibold text-slate-900">Library activity</p>
            <p className="mt-1 text-xs text-slate-500">
              {summary.library_minutes_30_days} minutes recorded in the last 30 days
            </p>
          </div>
        </div>
        <div className={`${panelClass} flex items-center gap-3`}>
          <span className={`rounded-xl p-2.5 ${
            summary.current_gate_status === 'INSIDE'
              ? 'bg-emerald-50 text-emerald-700'
              : 'bg-slate-100 text-slate-600'
          }`}>
            {summary.current_gate_status ? <ShieldCheck className="h-5 w-5" /> : <Clock3 className="h-5 w-5" />}
          </span>
          <div>
            <p className="font-semibold text-slate-900">Latest gate record</p>
            <p className="mt-1 text-xs text-slate-500">
              {summary.current_gate_status
                ? `${formatStatus(summary.current_gate_status)}${summary.gate_last_recorded_at ? ` · ${formatDate(summary.gate_last_recorded_at)}` : ''}`
                : 'No gate record available'}
            </p>
          </div>
        </div>
      </div>
    </section>
  );
};
