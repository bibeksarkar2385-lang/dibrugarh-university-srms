import React, { useEffect, useState } from 'react';
import { db } from '../../../data/mockDatabase';
import { HostelOperationsDashboard } from './HostelOperationsDashboard';
import { AcademicDashboard } from './AcademicDashboard';
import { ParentDashboard } from './ParentDashboard';
import { UniversityOverviewDashboard } from './UniversityOverviewDashboard';
import { fetchSystemAdminOverview } from '../../../services/apiBridge';
import type { SystemAdminOverview } from '../../../types/srms';
import {
  Building2,
  Users,
  Shield,
  GraduationCap,
  CalendarCheck,
  CreditCard,
  AlertCircle,
  FileText,
  DoorOpen,
  BookOpen,
  Terminal,
  CheckCircle2,
  XCircle,
  ArrowRight,
  Eye,
  ShieldAlert,
  Activity,
  Database,
  RefreshCw,
} from 'lucide-react';

// ==========================================
// 1. Vice-Chancellor Dashboard View
// ==========================================
export const ViceChancellorView: React.FC<{ onNavigateTab: (tab: string) => void }> = ({ onNavigateTab }) => {
  return <UniversityOverviewDashboard role="VICE_CHANCELLOR" onNavigateTab={onNavigateTab} />;
};

// ==========================================
// 2. Registrar Dashboard View
// ==========================================
export const RegistrarView: React.FC<{ onNavigateTab: (tab: string) => void }> = ({ onNavigateTab }) => {
  return <UniversityOverviewDashboard role="REGISTRAR" onNavigateTab={onNavigateTab} />;
};

// ==========================================
// 3. Hostel Warden Dashboard View
// ==========================================
export const HostelWardenView: React.FC<{ onNavigateTab: (tab: string) => void }> = ({ onNavigateTab }) => {
  return <HostelOperationsDashboard onNavigateTab={onNavigateTab} audience="warden" />;
};

// ==========================================
// 4. Parent Dashboard View
// ==========================================
export const ParentView: React.FC = () => {
  return <ParentDashboard />;
};

// ==========================================
// 5. Head of Department (HOD) & Faculty View
// ==========================================
export const HodView: React.FC<{ role: 'HOD' | 'FACULTY' }> = ({ role }) => (
  <AcademicDashboard role={role} />
);

// ==========================================
// 6. System Administrator View
// ==========================================
export const SystemAdminView: React.FC<{ onNavigateTab: (tab: string) => void }> = ({ onNavigateTab }) => {
  const [overview, setOverview] = useState<SystemAdminOverview | null>(null);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchSystemAdminOverview()
      .then((data) => {
        if (active) setOverview(data);
      })
      .catch((error: unknown) => {
        if (active) {
          setOverview(null);
          setErrorMessage(
            error instanceof Error ? error.message : 'Unable to load System Administrator data.',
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

  const numberFormat = new Intl.NumberFormat('en-IN');
  const pageHeader = (
    <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
      <div>
        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-blue-700">
          IT Cell · System administration
        </p>
        <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">
          System Overview
        </h2>
        <p className="mt-1 max-w-2xl text-sm text-slate-500">
          Manage users, permissions, university data and system operations.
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

  if (loading && !overview) {
    return (
      <section className="space-y-6">
        {pageHeader}
        <div className="rounded-2xl border border-slate-200 bg-white p-8 text-sm text-slate-500 shadow-sm">
          Loading live system data…
        </div>
      </section>
    );
  }

  if (!overview) {
    return (
      <section className="space-y-6">
        {pageHeader}
        <div className="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">
          <div className="flex items-start gap-3">
            <ShieldAlert className="mt-0.5 h-5 w-5 shrink-0 text-amber-700" />
            <div>
              <h3 className="font-semibold">Live administrator data is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
              <p className="mt-2 text-xs text-amber-800">
                This dashboard requires a database-authenticated System Administrator session. Demo accounts do not provide access to private system data.
              </p>
            </div>
          </div>
        </div>
      </section>
    );
  }

  const stats = [
    { label: 'Total users', value: overview.summary.total_users, icon: Users, tone: 'blue' },
    { label: 'Active accounts', value: overview.summary.active_accounts, icon: CheckCircle2, tone: 'green' },
    { label: 'Inactive accounts', value: overview.summary.inactive_accounts, icon: XCircle, tone: 'amber' },
    { label: 'Total roles', value: overview.summary.total_roles, icon: Shield, tone: 'violet' },
    { label: 'Departments', value: overview.summary.total_departments, icon: GraduationCap, tone: 'blue' },
    { label: 'Active hostel boarders', value: overview.summary.active_hostel_boarders, icon: Building2, tone: 'green' },
  ];
  const maxRoleCount = Math.max(1, ...overview.role_distribution.map((role) => role.user_count));
  const maxRegistrationCount = Math.max(1, ...overview.registration_trend.map((month) => month.count));
  const maxActivityCount = Math.max(1, ...overview.activity_by_module.map((item) => item.activity_count));
  const toneClasses: Record<string, string> = {
    blue: 'bg-blue-50 text-blue-700',
    green: 'bg-emerald-50 text-emerald-700',
    amber: 'bg-amber-50 text-amber-700',
    violet: 'bg-violet-50 text-violet-700',
  };
  const quickActions = [
    { label: 'Student directory', detail: 'View student records', tab: 'students', icon: Users },
    { label: 'Hostels and rooms', detail: 'Review accommodation', tab: 'hostels', icon: Building2 },
    { label: 'Academic records', detail: 'View results and sessions', tab: 'academics', icon: GraduationCap },
    { label: 'Audit and notices', detail: 'Open published circulars', tab: 'notices', icon: FileText },
  ];

  return (
    <section className="space-y-6">
      {pageHeader}

      <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-3">
        {stats.map((stat) => {
          const Icon = stat.icon;
          return (
            <article key={stat.label} className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
              <div className="flex items-start justify-between gap-3">
                <p className="text-sm font-medium text-slate-500">{stat.label}</p>
                <span className={`rounded-xl p-2 ${toneClasses[stat.tone]}`}>
                  <Icon className="h-4 w-4" />
                </span>
              </div>
              <p className="mt-4 text-3xl font-bold tracking-tight text-slate-950 tabular-nums">
                {numberFormat.format(stat.value)}
              </p>
            </article>
          );
        })}
      </div>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-2">
        <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-5">
            <h3 className="text-base font-semibold text-slate-900">User distribution by role</h3>
            <p className="mt-1 text-xs text-slate-500">Accounts with assigned roles from the database.</p>
          </div>
          {overview.role_distribution.length === 0 ? (
            <p className="py-8 text-center text-sm text-slate-500">No role assignments found.</p>
          ) : (
            <div className="space-y-4">
              {overview.role_distribution.map((role) => (
                <div key={role.role_name}>
                  <div className="mb-1.5 flex items-center justify-between gap-3 text-xs">
                    <span className="font-medium text-slate-700">{role.role_name.replaceAll('_', ' ')}</span>
                    <span className="tabular-nums text-slate-500">{numberFormat.format(role.user_count)}</span>
                  </div>
                  <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                    <div
                      className="h-full rounded-full bg-blue-600"
                      style={{ width: `${(role.user_count / maxRoleCount) * 100}%` }}
                    />
                  </div>
                </div>
              ))}
            </div>
          )}
        </article>

        <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-5">
            <h3 className="text-base font-semibold text-slate-900">User registrations</h3>
            <p className="mt-1 text-xs text-slate-500">Accounts created over the last six months.</p>
          </div>
          {overview.registration_trend.length === 0 ? (
            <p className="py-8 text-center text-sm text-slate-500">No registration history found.</p>
          ) : (
            <div className="flex h-44 items-end justify-around gap-3 border-b border-slate-100 px-2">
              {overview.registration_trend.map((month) => (
                <div key={month.month} className="flex h-full flex-1 flex-col items-center justify-end gap-2">
                  <span className="text-[11px] font-medium tabular-nums text-slate-600">
                    {numberFormat.format(month.count)}
                  </span>
                  <div
                    className="w-full max-w-12 rounded-t-lg bg-blue-500 transition-[height] duration-300"
                    style={{ height: `${(month.count / maxRegistrationCount) * 112}px` }}
                    aria-label={`${month.month}: ${month.count} registrations`}
                  />
                  <span className="pb-2 text-[11px] text-slate-500">{month.month}</span>
                </div>
              ))}
            </div>
          )}
        </article>
      </div>

      <div className="grid grid-cols-1 gap-6 xl:grid-cols-[minmax(0,1.3fr)_minmax(280px,0.7fr)]">
        <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
          <div className="mb-5 flex items-start justify-between gap-3">
            <div>
              <h3 className="text-base font-semibold text-slate-900">Recent system activity</h3>
              <p className="mt-1 text-xs text-slate-500">Audit log records from the database.</p>
            </div>
            <Activity className="h-5 w-5 text-blue-600" />
          </div>
          <div className="overflow-x-auto">
            <table className="w-full min-w-[640px] text-left text-xs">
              <thead>
                <tr className="border-b border-slate-100 text-[11px] uppercase tracking-wide text-slate-500">
                  <th className="pb-3 pr-4 font-semibold">Actor</th>
                  <th className="pb-3 pr-4 font-semibold">Action</th>
                  <th className="pb-3 pr-4 font-semibold">Module</th>
                  <th className="pb-3 font-semibold">Time</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {overview.recent_activity.map((activity) => (
                  <tr key={activity.audit_id} className="hover:bg-slate-50">
                    <td className="py-3 pr-4">
                      <div className="font-medium text-slate-800">{activity.username ?? 'System'}</div>
                      <div className="mt-0.5 text-[10px] text-slate-400">{activity.roles ?? 'No assigned role'}</div>
                    </td>
                    <td className="py-3 pr-4 font-medium text-slate-700">{activity.action}</td>
                    <td className="py-3 pr-4 text-slate-600">{activity.module}</td>
                    <td className="py-3 text-slate-500">{new Date(activity.created_at).toLocaleString()}</td>
                  </tr>
                ))}
              </tbody>
            </table>
            {overview.recent_activity.length === 0 && (
              <p className="py-8 text-center text-sm text-slate-500">No audit activity has been recorded.</p>
            )}
          </div>
        </article>

        <div className="space-y-6">
          <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <div className="mb-4 flex items-center gap-2">
              <Database className="h-5 w-5 text-blue-600" />
              <h3 className="text-base font-semibold text-slate-900">System health</h3>
            </div>
            <div className="space-y-3">
              {[
                ['Database', `${overview.system.database_name} · MySQL ${overview.system.mysql_version}`, true],
                ['Backend API', 'Connected', true],
                ['Frontend', 'Online', true],
                ['Session management', overview.system.session_active ? 'Active' : 'Inactive', overview.system.session_active],
              ].map(([label, detail, healthy]) => (
                <div key={String(label)} className="flex items-start justify-between gap-3 border-b border-slate-100 pb-3 last:border-0 last:pb-0">
                  <div>
                    <p className="text-xs font-medium text-slate-700">{label}</p>
                    <p className="mt-1 break-all text-[11px] text-slate-500">{detail}</p>
                  </div>
                  <span className={`mt-0.5 inline-flex items-center gap-1 text-[11px] font-semibold ${healthy ? 'text-emerald-700' : 'text-amber-700'}`}>
                    <span className={`h-1.5 w-1.5 rounded-full ${healthy ? 'bg-emerald-500' : 'bg-amber-500'}`} />
                    {healthy ? 'Healthy' : 'Check'}
                  </span>
                </div>
              ))}
            </div>
            <p className="mt-4 text-[10px] text-slate-400">
              Updated {new Date(overview.generated_at).toLocaleString()}
            </p>
          </article>

          <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
            <h3 className="text-base font-semibold text-slate-900">Quick access</h3>
            <div className="mt-3 grid grid-cols-1 gap-2">
              {quickActions.map((action) => {
                const Icon = action.icon;
                return (
                  <button
                    key={action.tab}
                    type="button"
                    onClick={() => onNavigateTab(action.tab)}
                    className="flex items-center gap-3 rounded-xl border border-slate-100 p-3 text-left transition hover:border-blue-200 hover:bg-blue-50/50"
                  >
                    <span className="rounded-lg bg-blue-50 p-2 text-blue-700"><Icon className="h-4 w-4" /></span>
                    <span className="min-w-0 flex-1">
                      <span className="block text-xs font-semibold text-slate-800">{action.label}</span>
                      <span className="mt-0.5 block text-[11px] text-slate-500">{action.detail}</span>
                    </span>
                    <ArrowRight className="h-4 w-4 text-slate-400" />
                  </button>
                );
              })}
            </div>
          </article>
        </div>
      </div>

      <article className="rounded-2xl border border-slate-200 bg-white p-5 shadow-sm">
        <div className="mb-5 flex items-start justify-between gap-3">
          <div>
            <h3 className="text-base font-semibold text-slate-900">System activity by module</h3>
            <p className="mt-1 text-xs text-slate-500">Recorded audit events in the last 30 days.</p>
          </div>
          <Activity className="h-5 w-5 text-blue-600" />
        </div>
        {overview.activity_by_module.length === 0 ? (
          <p className="py-8 text-center text-sm text-slate-500">No activity has been recorded in the last 30 days.</p>
        ) : (
          <div className="grid grid-cols-1 gap-x-8 gap-y-4 md:grid-cols-2">
            {overview.activity_by_module.map((item) => (
              <div key={item.module}>
                <div className="mb-1.5 flex items-center justify-between gap-3 text-xs">
                  <span className="font-medium text-slate-700">{item.module}</span>
                  <span className="tabular-nums text-slate-500">{numberFormat.format(item.activity_count)}</span>
                </div>
                <div className="h-2 overflow-hidden rounded-full bg-slate-100">
                  <div
                    className="h-full rounded-full bg-indigo-500"
                    style={{ width: `${(item.activity_count / maxActivityCount) * 100}%` }}
                  />
                </div>
              </div>
            ))}
          </div>
        )}
      </article>
    </section>
  );
};
