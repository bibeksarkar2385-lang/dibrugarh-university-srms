import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { FeeRecord } from '../../types/srms';
import { CreditCard, CheckCircle2, Clock, Receipt, Plus, Search, Filter } from 'lucide-react';

export const FeesPaymentsModule: React.FC = () => {
  const [payModalFee, setPayModalFee] = useState<FeeRecord | null>(null);
  const [receiptModal, setReceiptModal] = useState<any>(null);

  const fees = db.getFees();

  const totalBilled = fees.reduce((a, b) => a + b.amount, 0);
  const totalCollected = fees.reduce((a, b) => a + b.paid_amount, 0);
  const totalOutstanding = totalBilled - totalCollected;

  const handlePay = (fee: FeeRecord) => {
    const res = db.payFee(fee.fee_id, fee.amount, 'UPI');
    if (res) {
      setPayModalFee(null);
      setReceiptModal({
        ...res,
        feeDescription: fee.description,
        studentName: fee.student_name,
        registrationNo: fee.registration_no,
      });
    }
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Mess & Hostel Fees Accounting
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Tables: <code className="text-slate-700">fees, payments, receipts, v_student_fee_balance</code>
          </p>
        </div>
      </div>

      {/* Financial Overview Cards */}
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 font-mono">
        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Total Invoiced Amount</div>
          <div className="text-2xl sm:text-3xl font-extrabold text-slate-900 tabular-nums">
            ₹{totalBilled.toLocaleString()}
          </div>
          <div className="text-[11px] text-slate-400 mt-1">Hostel Rent & Mess Bills</div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Collections Realized</div>
          <div className="text-2xl sm:text-3xl font-extrabold text-emerald-600 tabular-nums">
            ₹{totalCollected.toLocaleString()}
          </div>
          <div className="text-[11px] text-slate-400 mt-1">
            {Math.round((totalCollected / totalBilled) * 100)}% Recovery Rate
          </div>
        </div>

        <div className="p-5 rounded-2xl bg-white border border-slate-200 shadow-sm">
          <div className="text-xs text-slate-500 mb-1">Outstanding Receivables</div>
          <div className="text-2xl sm:text-3xl font-extrabold text-amber-600 tabular-nums">
            ₹{totalOutstanding.toLocaleString()}
          </div>
          <div className="text-[11px] text-slate-400 mt-1">Due within November</div>
        </div>
      </div>

      {/* Invoices Ledger Table */}
      <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
        <div className="p-4 border-b border-slate-100 flex items-center justify-between">
          <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
            Student Fee Statements Ledger
          </h3>
          <span className="text-xs font-mono text-slate-500 font-bold">{fees.length} Invoices</span>
        </div>

        <div className="overflow-x-auto">
          <table className="w-full text-left text-xs">
            <thead className="bg-slate-50 text-slate-600 font-mono uppercase text-[11px] border-b border-slate-200">
              <tr>
                <th className="py-3 px-4">Resident Scholar</th>
                <th className="py-3 px-4">Fee Category</th>
                <th className="py-3 px-4">Description / Session</th>
                <th className="py-3 px-4 text-right">Invoiced</th>
                <th className="py-3 px-4 text-right">Paid</th>
                <th className="py-3 px-4 text-center">Status</th>
                <th className="py-3 px-4 text-right">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-slate-100">
              {fees.map((fee) => (
                <tr key={fee.fee_id} className="hover:bg-slate-50 transition-colors">
                  <td className="py-3.5 px-4 font-bold text-slate-900">
                    <div>{fee.student_name}</div>
                    <div className="text-[10px] text-slate-500 font-mono">{fee.registration_no}</div>
                  </td>
                  <td className="py-3.5 px-4">
                    <span className="text-[10px] font-mono px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold">
                      {fee.fee_type}
                    </span>
                  </td>
                  <td className="py-3.5 px-4 text-slate-600">
                    <div>{fee.description}</div>
                    <div className="text-[10px] text-slate-400 font-mono">Due: {fee.due_date}</div>
                  </td>
                  <td className="py-3.5 px-4 text-right font-mono font-bold text-slate-900 tabular-nums">
                    ₹{fee.amount.toLocaleString()}
                  </td>
                  <td className="py-3.5 px-4 text-right font-mono font-bold text-emerald-700 tabular-nums">
                    ₹{fee.paid_amount.toLocaleString()}
                  </td>
                  <td className="py-3.5 px-4 text-center">
                    <span
                      className={`text-[10px] font-mono px-2 py-0.5 rounded font-bold ${
                        fee.status === 'PAID'
                          ? 'bg-emerald-100 text-emerald-800'
                          : fee.status === 'PARTIAL'
                          ? 'bg-blue-100 text-blue-800'
                          : 'bg-amber-100 text-amber-800'
                      }`}
                    >
                      {fee.status}
                    </span>
                  </td>
                  <td className="py-3.5 px-4 text-right">
                    {fee.status === 'PAID' ? (
                      <button
                        onClick={() =>
                          setReceiptModal({
                            receiptNumber: 'DU-REC-2026-881920',
                            amount: fee.amount,
                            paidAt: '2026-08-15',
                            method: 'ONLINE NETBANKING',
                            feeDescription: fee.description,
                            studentName: fee.student_name,
                            registrationNo: fee.registration_no,
                          })
                        }
                        className="px-2.5 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-semibold inline-flex items-center gap-1 cursor-pointer"
                      >
                        <Receipt className="w-3.5 h-3.5" />
                        <span>Receipt</span>
                      </button>
                    ) : (
                      <button
                        onClick={() => handlePay(fee)}
                        className="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-bold uppercase tracking-wider cursor-pointer"
                      >
                        Pay Now
                      </button>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* Printable Receipt Modal */}
      {receiptModal && (
        <div className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 text-slate-900 shadow-2xl border border-slate-200 font-mono">
            <div className="text-center pb-3 border-b border-slate-200">
              <div className="text-xs font-bold text-amber-600">DIBRUGARH UNIVERSITY</div>
              <h4 className="text-sm font-bold text-slate-900">Hostel Electronic Receipt</h4>
              <div className="text-[10px] text-slate-400">Receipt #{receiptModal.receiptNumber}</div>
            </div>

            <div className="my-4 space-y-2 text-xs">
              <div className="flex justify-between">
                <span className="text-slate-500">Student:</span>
                <span className="font-bold">{receiptModal.studentName}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-500">Reg No:</span>
                <span className="font-bold">{receiptModal.registrationNo}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-500">Description:</span>
                <span>{receiptModal.feeDescription}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-500">Mode:</span>
                <span>{receiptModal.method}</span>
              </div>
              <div className="flex justify-between pt-2 border-t border-slate-200 text-sm font-bold">
                <span>Amount Paid:</span>
                <span className="text-emerald-700">₹{receiptModal.amount.toLocaleString()}</span>
              </div>
            </div>

            <button
              onClick={() => setReceiptModal(null)}
              className="w-full mt-2 py-2 rounded-xl text-xs font-bold uppercase tracking-wider bg-[#101C36] text-white hover:bg-slate-800"
            >
              Close
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
