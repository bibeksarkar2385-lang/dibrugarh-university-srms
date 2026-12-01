import React, { useEffect, useMemo, useState } from 'react';
import {
  AlertCircle,
  CheckCircle2,
  Clock3,
  CreditCard,
  RefreshCw,
  Search,
} from 'lucide-react';
import { fetchFees } from '../../services/apiBridge';
import type { FeeRecord } from '../../types/srms';

const panelClass = 'rounded-2xl border border-slate-200 bg-white p-5 shadow-sm';
type FeeStatusFilter = 'ALL' | FeeRecord['status'];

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

export const FeesPaymentsModule: React.FC = () => {
  const [fees, setFees] = useState<FeeRecord[]>([]);
  const [errorMessage, setErrorMessage] = useState('');
  const [loading, setLoading] = useState(true);
  const [refreshKey, setRefreshKey] = useState(0);
  const [search, setSearch] = useState('');
  const [statusFilter, setStatusFilter] = useState<FeeStatusFilter>('ALL');

  useEffect(() => {
    let active = true;
    setLoading(true);
    setErrorMessage('');

    fetchFees()
      .then((records) => {
        if (active) setFees(records);
      })
      .catch((error: unknown) => {
        if (active) {
          setFees([]);
          setErrorMessage(error instanceof Error ? error.message : 'Unable to load fee records.');
        }
      })
      .finally(() => {
        if (active) setLoading(false);
      });

    return () => {
      active = false;
    };
  }, [refreshKey]);

  const totalBilled = fees.reduce((total, fee) => total + fee.amount, 0);
  const totalCollected = fees.reduce((total, fee) => total + fee.paid_amount, 0);
  const totalOutstanding = fees.reduce(
    (total, fee) => total + Math.max(0, fee.amount - fee.paid_amount),
    0,
  );
  const collectionRate = totalBilled > 0 ? (totalCollected / totalBilled) * 100 : null;

  const visibleFees = useMemo(() => {
    const normalizedSearch = search.trim().toLocaleLowerCase();
    return fees.filter((fee) => {
      const matchesStatus = statusFilter === 'ALL' || fee.status === statusFilter;
      const searchText =
        `${fee.student_name} ${fee.registration_no} ${fee.fee_type} ${fee.description ?? ''}`.toLocaleLowerCase();
      return matchesStatus && (!normalizedSearch || searchText.includes(normalizedSearch));
    });
  }, [fees, search, statusFilter]);

  const metrics = [
    { label: 'Total invoiced', value: errorMessage ? '—' : formatCurrency(totalBilled), detail: errorMessage || `${fees.length} fee records`, icon: CreditCard, tone: 'blue' },
    { label: 'Payments recorded', value: errorMessage ? '—' : formatCurrency(totalCollected), detail: errorMessage || (collectionRate === null ? 'No invoices recorded' : `${collectionRate.toFixed(1)}% collected`), icon: CheckCircle2, tone: 'green' },
    { label: 'Outstanding balance', value: errorMessage ? '—' : formatCurrency(totalOutstanding), detail: errorMessage || 'Remaining across current records', icon: Clock3, tone: 'amber' },
  ];
  const metricTone: Record<string, string> = {
    blue: 'bg-blue-50 text-blue-700',
    green: 'bg-emerald-50 text-emerald-700',
    amber: 'bg-amber-50 text-amber-700',
  };

  return (
    <section className="space-y-6">
      <div className="flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between">
        <div>
          <p className="text-xs font-semibold uppercase tracking-[0.16em] text-blue-700">Finance</p>
          <h2 className="mt-2 text-2xl font-bold tracking-tight text-slate-950 sm:text-3xl">
            Fees & Payments
          </h2>
          <p className="mt-1 max-w-2xl text-sm text-slate-500">
            Fee balances are calculated from invoices and recorded successful or refunded payments.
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

      {errorMessage && (
        <div className="rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm text-amber-950">
          <div className="flex items-start gap-3">
            <AlertCircle className="mt-0.5 h-5 w-5 shrink-0 text-amber-700" />
            <div>
              <h3 className="font-semibold">Live fee data is unavailable</h3>
              <p className="mt-1 leading-relaxed">{errorMessage}</p>
            </div>
          </div>
        </div>
      )}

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
              <p className="mt-4 text-2xl font-bold tracking-tight text-slate-950 tabular-nums">
                {metric.value}
              </p>
              <p className="mt-1 text-xs text-slate-500">{metric.detail}</p>
            </article>
          );
        })}
      </div>

      <article className={`${panelClass} overflow-hidden p-0`}>
        <div className="flex flex-col gap-4 border-b border-slate-100 p-5 lg:flex-row lg:items-center lg:justify-between">
          <div>
            <h3 className="text-base font-semibold text-slate-900">Fee ledger</h3>
            <p className="mt-1 text-sm text-slate-500">
              Showing {visibleFees.length} of {fees.length} accessible records
            </p>
          </div>
          <div className="flex flex-col gap-3 sm:flex-row">
            <label className="relative block">
              <span className="sr-only">Search fee records</span>
              <Search className="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
              <input
                type="search"
                value={search}
                onChange={(event) => setSearch(event.target.value)}
                placeholder="Search student or fee…"
                className="w-full rounded-xl border border-slate-200 bg-white py-2.5 pl-9 pr-3 text-sm text-slate-700 outline-none transition placeholder:text-slate-400 focus:border-blue-400 focus:ring-2 focus:ring-blue-100 sm:w-64"
              />
            </label>
            <label>
              <span className="sr-only">Filter by payment status</span>
              <select
                value={statusFilter}
                onChange={(event) => setStatusFilter(event.target.value as FeeStatusFilter)}
                className="w-full rounded-xl border border-slate-200 bg-white px-3 py-2.5 text-sm text-slate-700 outline-none focus:border-blue-400 focus:ring-2 focus:ring-blue-100 sm:w-44"
              >
                <option value="ALL">All statuses</option>
                <option value="PENDING">Pending</option>
                <option value="PARTIAL">Partially paid</option>
                <option value="PAID">Paid</option>
                <option value="CANCELLED">Cancelled</option>
              </select>
            </label>
          </div>
        </div>

        {loading && fees.length === 0 ? (
          <p className="p-6 text-sm text-slate-500">Loading live fee records…</p>
        ) : !errorMessage && visibleFees.length === 0 ? (
          <p className="p-6 text-sm text-slate-500">
            {fees.length === 0 ? 'No fee records are available.' : 'No records match these filters.'}
          </p>
        ) : (
          <div className="overflow-x-auto">
            <table className="w-full min-w-[850px] text-left text-sm">
              <thead className="bg-slate-50 text-xs uppercase tracking-wide text-slate-500">
                <tr>
                  <th className="px-5 py-3 font-medium">Student</th>
                  <th className="px-5 py-3 font-medium">Fee details</th>
                  <th className="px-5 py-3 text-right font-medium">Invoiced</th>
                  <th className="px-5 py-3 text-right font-medium">Paid</th>
                  <th className="px-5 py-3 text-right font-medium">Balance</th>
                  <th className="px-5 py-3 font-medium">Due date</th>
                  <th className="px-5 py-3 font-medium">Status</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {visibleFees.map((fee) => (
                  <tr key={fee.fee_id} className="transition-colors hover:bg-slate-50/80">
                    <td className="px-5 py-4">
                      <p className="font-semibold text-slate-900">{fee.student_name}</p>
                      <p className="mt-0.5 text-xs text-slate-500">{fee.registration_no}</p>
                    </td>
                    <td className="px-5 py-4">
                      <p className="font-medium text-slate-800">{fee.description || fee.fee_type.replaceAll('_', ' ')}</p>
                      <p className="mt-0.5 text-xs text-slate-500">
                        {fee.fee_type.replaceAll('_', ' ')}{fee.academic_year ? ` · ${fee.academic_year}` : ''}
                      </p>
                    </td>
                    <td className="px-5 py-4 text-right tabular-nums text-slate-700">
                      {formatCurrency(fee.amount)}
                    </td>
                    <td className="px-5 py-4 text-right tabular-nums text-emerald-700">
                      {formatCurrency(fee.paid_amount)}
                    </td>
                    <td className="px-5 py-4 text-right font-semibold tabular-nums text-slate-900">
                      {formatCurrency(Math.max(0, fee.amount - fee.paid_amount))}
                    </td>
                    <td className="px-5 py-4 text-slate-600">
                      {fee.due_date ? formatDate(fee.due_date) : '—'}
                    </td>
                    <td className="px-5 py-4">
                      <span
                        className={`inline-flex rounded-full px-2.5 py-1 text-xs font-semibold ${
                          fee.status === 'PAID'
                            ? 'bg-emerald-50 text-emerald-700'
                            : fee.status === 'PARTIAL'
                              ? 'bg-blue-50 text-blue-700'
                              : fee.status === 'CANCELLED'
                                ? 'bg-slate-100 text-slate-600'
                                : 'bg-amber-50 text-amber-800'
                        }`}
                      >
                        {fee.status.toLocaleLowerCase().replace(/^./, (value) => value.toUpperCase())}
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
        Payment processing and receipt issuance are not connected in this application. No payment is initiated or simulated from this ledger.
      </p>
    </section>
  );
};
