import React, { useState } from 'react';
import { db } from '../../../data/mockDatabase';
import {
  BedDouble,
  GraduationCap,
  CalendarCheck,
  CreditCard,
  FileText,
  AlertCircle,
  BookOpen,
  DoorOpen,
  CheckCircle2,
  Clock,
  ArrowRight,
  ShieldCheck,
  Receipt,
  Download,
} from 'lucide-react';

interface StudentViewProps {
  onNavigateTab: (tabId: string) => void;
}

export const StudentView: React.FC<StudentViewProps> = ({ onNavigateTab }) => {
  const [payModalOpen, setPayModalOpen] = useState(false);
  const [receiptModal, setReceiptModal] = useState<any>(null);
  const [leaveModalOpen, setLeaveModalOpen] = useState(false);
  const [complaintModalOpen, setComplaintModalOpen] = useState(false);

  // Form states
  const [leaveStart, setLeaveStart] = useState('');
  const [leaveEnd, setLeaveEnd] = useState('');
  const [leaveReason, setLeaveReason] = useState('');

  const [compType, setCompType] = useState<'ELECTRICAL' | 'FOOD' | 'WATER' | 'HYGIENE' | 'OTHER'>('ELECTRICAL');
  const [compSubject, setCompSubject] = useState('');
  const [compDesc, setCompDesc] = useState('');

  const student = db.getStudents()[0]; // Bibek Sarkar
  const fees = db.getFees().filter((f) => f.student_id === student.student_id);
  const complaints = db.getComplaints().filter((c) => c.student_id === student.student_id);
  const leaves = db.getLeaveRequests().filter((l) => l.student_id === student.student_id);
  const libraryLogs = db.getLibraryLogs().filter((l) => l.student_id === student.student_id);

  const pendingFee = fees.find((f) => f.status === 'PENDING');
  const totalStudyMinutes = libraryLogs.reduce((acc, l) => acc + (l.duration_minutes || 0), 0);

  const handlePayFee = () => {
    if (!pendingFee) return;
    const res = db.payFee(pendingFee.fee_id, pendingFee.amount, 'UPI');
    if (res) {
      setPayModalOpen(false);
      setReceiptModal({
        ...res,
        feeDescription: pendingFee.description,
        studentName: `${student.first_name} ${student.last_name}`,
        registrationNo: student.registration_no,
      });
    }
  };

  const handleApplyLeave = (e: React.FormEvent) => {
    e.preventDefault();
    if (!leaveStart || !leaveEnd || !leaveReason) return;
    db.addLeaveRequest({
      student_id: student.student_id,
      student_name: `${student.first_name} ${student.last_name}`,
      registration_no: student.registration_no,
      hostel_name: student.hostel_name || "Padmanath Gohain Baruah Boys' Hostel",
      room_number: student.room_number || '204',
      start_date: leaveStart,
      end_date: leaveEnd,
      reason: leaveReason,
      parent_contact: '+91 94351 28940',
    });
    setLeaveModalOpen(false);
    setLeaveReason('');
  };

  const handleFileComplaint = (e: React.FormEvent) => {
    e.preventDefault();
    if (!compSubject || !compDesc) return;
    db.addComplaint({
      student_id: student.student_id,
      student_name: `${student.first_name} ${student.last_name}`,
      hostel_id: 1,
      hostel_name: student.hostel_name || "Padmanath Gohain Baruah Boys' Hostel",
      room_number: student.room_number || '204',
      complaint_type: compType,
      subject: compSubject,
      description: compDesc,
    });
    setComplaintModalOpen(false);
    setCompSubject('');
    setCompDesc('');
  };

  return (
    <div className="space-y-6">
      {/* Student Profile Lockup Header */}
      <div className="p-6 rounded-2xl bg-gradient-to-r from-[#101C36] via-[#17152B] to-[#1E3A8A] text-white shadow-xl border border-amber-500/20">
        <div className="flex flex-col md:flex-row md:items-center justify-between gap-4">
          <div className="flex items-center gap-4">
            <div className="w-14 h-14 rounded-2xl bg-amber-400 text-[#101C36] font-extrabold text-2xl flex items-center justify-center shrink-0 shadow-lg">
              {student.first_name.charAt(0)}
            </div>
            <div>
              <div className="text-[11px] font-mono text-amber-400 uppercase tracking-widest font-semibold">
                Student Self-Service Portal · MCA 3rd Semester
              </div>
              <h1 className="text-2xl sm:text-3xl font-extrabold tracking-tight">
                Welcome back, {student.first_name} {student.last_name}
              </h1>
              <div className="flex flex-wrap items-center gap-2 sm:gap-3 text-xs text-slate-300 mt-1">
                <span>Reg No: <code className="font-mono text-amber-300 font-semibold">{student.registration_no}</code></span>
                <span>·</span>
                <span>Roll: <code className="font-mono text-slate-200">{student.roll_no}</code></span>
                <span>·</span>
                <span className="text-emerald-400 font-semibold flex items-center gap-1">
                  <ShieldCheck className="w-3.5 h-3.5" />
                  Profile Verified
                </span>
              </div>
            </div>
          </div>

          <div className="flex items-center gap-2.5">
            <button
              onClick={() => setLeaveModalOpen(true)}
              className="px-4 py-2.5 rounded-xl bg-amber-400 hover:bg-amber-300 text-[#101C36] font-bold text-xs uppercase tracking-wider transition-colors shadow-lg cursor-pointer"
            >
              Apply for Leave
            </button>
            <button
              onClick={() => setComplaintModalOpen(true)}
              className="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white font-semibold text-xs transition-colors cursor-pointer"
            >
              Lodge Grievance
            </button>
          </div>
        </div>
      </div>

      {/* 4 Cards Quick Status Overview */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
        {/* Allocated Room */}
        <div className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between text-slate-500 mb-2">
            <span className="text-xs font-semibold">Allocated Room</span>
            <BedDouble className="w-4 h-4 text-blue-700" />
          </div>
          <div>
            <div className="text-2xl sm:text-3xl font-extrabold font-mono text-slate-900 tabular-nums">
              Room {student.room_number}
            </div>
            <div className="text-[11px] text-slate-500 mt-1 truncate">
              {student.hostel_name}
            </div>
          </div>
        </div>

        {/* Academic Standing */}
        <div className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between text-slate-500 mb-2">
            <span className="text-xs font-semibold">Academic CGPA</span>
            <GraduationCap className="w-4 h-4 text-amber-600" />
          </div>
          <div>
            <div className="text-2xl sm:text-3xl font-extrabold font-mono text-slate-900 tabular-nums">
              {student.cgpa} <span className="text-xs font-normal text-slate-500">/ 10.0</span>
            </div>
            <div className="text-[11px] text-slate-500 mt-1">
              Latest SGPA: <span className="font-bold font-mono text-slate-900">{student.sgpa}</span> (Distinction)
            </div>
          </div>
        </div>

        {/* Hostel Attendance Rate */}
        <div className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between text-slate-500 mb-2">
            <span className="text-xs font-semibold">Hostel Roll Call</span>
            <CalendarCheck className="w-4 h-4 text-emerald-600" />
          </div>
          <div>
            <div className="text-2xl sm:text-3xl font-extrabold font-mono text-emerald-600 tabular-nums">
              96.2%
            </div>
            <div className="text-[11px] text-slate-500 mt-1">
              31 of 32 sessions attended
            </div>
          </div>
        </div>

        {/* Turnstile Status & Library */}
        <div className="p-5 rounded-2xl bg-white border border-slate-200/80 shadow-sm flex flex-col justify-between">
          <div className="flex items-center justify-between text-slate-500 mb-2">
            <span className="text-xs font-semibold">Campus Gate Status</span>
            <DoorOpen className="w-4 h-4 text-emerald-600" />
          </div>
          <div>
            <div className="text-2xl sm:text-3xl font-extrabold font-mono text-emerald-700">
              INSIDE
            </div>
            <div className="text-[11px] text-slate-500 mt-1">
              Library Study: <span className="font-bold font-mono text-slate-900">{totalStudyMinutes}m</span> logged
            </div>
          </div>
        </div>
      </div>

      {/* Main Content Split: Fee Due & Actions vs Activity Feed */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6">
        {/* Left 7 Cols: Dues & Leave Requests */}
        <div className="lg:col-span-7 space-y-6">
          {/* Fee Statement Card */}
          <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <div className="flex items-center gap-2">
                <CreditCard className="w-4 h-4 text-amber-600" />
                <h3 className="text-sm font-bold text-slate-900 uppercase font-mono tracking-wider">
                  Mess & Hostel Fee Invoices
                </h3>
              </div>
              <span className="text-xs font-mono text-slate-500">View: v_student_fee_balance</span>
            </div>

            <div className="space-y-3">
              {fees.map((fee) => (
                <div
                  key={fee.fee_id}
                  className="p-4 rounded-xl border border-slate-200 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 bg-slate-50/50"
                >
                  <div>
                    <div className="flex items-center gap-2">
                      <span className="text-xs font-bold text-slate-900">{fee.description}</span>
                      <span
                        className={`text-[10px] font-mono px-2 py-0.5 rounded font-semibold ${
                          fee.status === 'PAID'
                            ? 'bg-emerald-100 text-emerald-800'
                            : 'bg-amber-100 text-amber-800'
                        }`}
                      >
                        {fee.status}
                      </span>
                    </div>
                    <div className="text-[11px] text-slate-500 font-mono mt-1">
                      Academic Session: {fee.academic_year} · Due: {fee.due_date}
                    </div>
                  </div>

                  <div className="flex items-center gap-3 self-end sm:self-auto">
                    <div className="text-right">
                      <div className="text-base font-extrabold font-mono text-slate-900 tabular-nums">
                        ₹{fee.amount.toLocaleString()}
                      </div>
                    </div>

                    {fee.status === 'PENDING' ? (
                      <button
                        onClick={() => setPayModalOpen(true)}
                        className="px-3.5 py-1.5 rounded-lg text-xs font-bold uppercase tracking-wider bg-emerald-600 hover:bg-emerald-500 text-white shadow-sm transition-colors cursor-pointer"
                      >
                        Pay Online
                      </button>
                    ) : (
                      <button
                        onClick={() =>
                          setReceiptModal({
                            receiptNumber: 'DU-REC-2026-881920',
                            amount: fee.amount,
                            paidAt: '2026-08-15',
                            method: 'ONLINE NETBANKING',
                            feeDescription: fee.description,
                            studentName: `${student.first_name} ${student.last_name}`,
                            registrationNo: student.registration_no,
                          })
                        }
                        className="px-3 py-1.5 rounded-lg text-xs font-semibold text-slate-700 bg-white border border-slate-300 hover:bg-slate-50 flex items-center gap-1.5 cursor-pointer"
                      >
                        <Receipt className="w-3.5 h-3.5 text-slate-500" />
                        <span>Receipt</span>
                      </button>
                    )}
                  </div>
                </div>
              ))}
            </div>
          </div>

          {/* Active Leave Passes */}
          <div className="bg-white p-6 rounded-2xl border border-slate-200/80 shadow-sm">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-4">
              <div className="flex items-center gap-2">
                <FileText className="w-4 h-4 text-blue-600" />
                <h3 className="text-sm font-bold text-slate-900 uppercase font-mono tracking-wider">
                  Outstation Leave Passes ({leaves.length})
                </h3>
              </div>
              <button
                onClick={() => setLeaveModalOpen(true)}
                className="text-xs font-semibold text-blue-700 hover:underline cursor-pointer"
              >
                + New Leave Request
              </button>
            </div>

            <div className="space-y-3">
              {leaves.map((leave) => (
                <div key={leave.leave_id} className="p-4 rounded-xl border border-slate-200 bg-slate-50/50">
                  <div className="flex items-center justify-between gap-2">
                    <span className="font-mono text-xs font-bold text-slate-900">
                      {leave.start_date} → {leave.end_date}
                    </span>
                    <span
                      className={`text-[10px] font-mono px-2 py-0.5 rounded font-bold ${
                        leave.status === 'APPROVED'
                          ? 'bg-emerald-100 text-emerald-800'
                          : 'bg-amber-100 text-amber-800'
                      }`}
                    >
                      {leave.status}
                    </span>
                  </div>
                  <p className="text-xs text-slate-600 mt-1.5">{leave.reason}</p>
                  {leave.remarks && (
                    <div className="text-[11px] text-slate-500 font-mono mt-2 pt-2 border-t border-slate-200 flex items-center justify-between">
                      <span>Warden Remark: {leave.remarks}</span>
                      <span className="text-emerald-700 font-bold">{leave.approved_by}</span>
                    </div>
                  )}
                </div>
              ))}
            </div>
          </div>
        </div>

        {/* Right 5 Cols: Complaints & Library Study Tracking */}
        <div className="lg:col-span-5 space-y-6">
          {/* Complaints Tracker */}
          <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-3">
              <div className="flex items-center gap-2">
                <AlertCircle className="w-4 h-4 text-amber-600" />
                <h3 className="text-xs font-bold text-slate-900 uppercase font-mono tracking-wider">
                  My Maintenance Tickets
                </h3>
              </div>
              <button
                onClick={() => setComplaintModalOpen(true)}
                className="text-xs font-semibold text-blue-700 hover:underline cursor-pointer"
              >
                + Lodge Ticket
              </button>
            </div>

            <div className="space-y-3">
              {complaints.map((c) => (
                <div key={c.complaint_id} className="p-3.5 rounded-xl border border-slate-200 bg-slate-50 text-xs">
                  <div className="flex items-center justify-between mb-1">
                    <span className="font-bold text-slate-900">{c.subject}</span>
                    <span className="text-[10px] font-mono px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">
                      {c.status}
                    </span>
                  </div>
                  <p className="text-[11px] text-slate-600 mb-2">{c.description}</p>
                  <div className="text-[10px] font-mono text-slate-500 flex items-center justify-between pt-2 border-t border-slate-200">
                    <span>Assigned: {c.assigned_to || 'Pending Warden Review'}</span>
                    <span>{c.complaint_type}</span>
                  </div>
                </div>
              ))}
            </div>
          </div>

          {/* Lakshminath Bezbaroa Library Summary */}
          <div className="bg-white p-5 rounded-2xl border border-slate-200/80 shadow-sm">
            <div className="flex items-center justify-between pb-3 border-b border-slate-100 mb-3">
              <div className="flex items-center gap-2">
                <BookOpen className="w-4 h-4 text-cyan-600" />
                <h3 className="text-xs font-bold text-slate-900 uppercase font-mono tracking-wider">
                  Central Library Study Sessions
                </h3>
              </div>
              <span className="text-[11px] font-mono font-bold text-cyan-700">
                Total: {totalStudyMinutes} Mins
              </span>
            </div>

            <div className="space-y-2.5">
              {libraryLogs.map((log) => (
                <div key={log.visit_id} className="p-3 rounded-xl bg-cyan-50/40 border border-cyan-200/60 text-xs">
                  <div className="flex items-center justify-between font-semibold text-slate-900">
                    <span>Reading Hall Check-in</span>
                    <span className="font-mono text-cyan-800 font-bold">
                      {log.duration_minutes ? `${log.duration_minutes} Minutes` : 'Currently Inside'}
                    </span>
                  </div>
                  <div className="text-[11px] text-slate-500 font-mono mt-1">
                    Entry: {log.entry_time} · Method: {log.entry_method}
                  </div>
                </div>
              ))}
            </div>
          </div>
        </div>
      </div>

      {/* Online Fee Payment Modal */}
      {payModalOpen && pendingFee && (
        <div className="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 text-slate-900 shadow-2xl border border-slate-200">
            <h3 className="text-lg font-bold text-slate-900 mb-1">DU SRMS Online Payment Gateway</h3>
            <p className="text-xs text-slate-500 mb-4">
              Settling {pendingFee.description}
            </p>

            <div className="p-4 rounded-xl bg-slate-50 border border-slate-200 mb-4 font-mono">
              <div className="text-xs text-slate-500">Payable Amount</div>
              <div className="text-3xl font-extrabold text-slate-900">
                ₹{pendingFee.amount.toLocaleString()}
              </div>
              <div className="text-[11px] text-slate-400 mt-1">
                Linked Student: {student.first_name} {student.last_name} ({student.registration_no})
              </div>
            </div>

            <div className="space-y-2 mb-6">
              <label className="text-xs font-semibold text-slate-700 block">Select Payment Mode</label>
              <div className="grid grid-cols-3 gap-2 text-xs font-mono font-bold">
                <div className="p-2.5 rounded-lg border-2 border-emerald-500 bg-emerald-50/50 text-center text-emerald-800">
                  UPI / QR
                </div>
                <div className="p-2.5 rounded-lg border border-slate-200 text-center text-slate-600">
                  Debit Card
                </div>
                <div className="p-2.5 rounded-lg border border-slate-200 text-center text-slate-600">
                  NetBanking
                </div>
              </div>
            </div>

            <div className="flex items-center gap-3">
              <button
                onClick={() => setPayModalOpen(false)}
                className="w-1/2 py-2.5 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200"
              >
                Cancel
              </button>
              <button
                onClick={handlePayFee}
                className="w-1/2 py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider bg-emerald-600 text-white hover:bg-emerald-500 shadow-lg"
              >
                Confirm ₹{pendingFee.amount}
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Generated Printable Receipt Modal */}
      {receiptModal && (
        <div className="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-lg w-full p-6 text-slate-900 shadow-2xl border border-slate-200">
            <div className="text-center pb-4 border-b border-slate-200">
              <div className="text-xs font-mono font-bold text-amber-600 uppercase">Dibrugarh University</div>
              <h3 className="text-base font-bold text-slate-900">Official Residential Electronic Receipt</h3>
              <div className="text-xs font-mono text-slate-400 mt-0.5">Receipt #{receiptModal.receiptNumber}</div>
            </div>

            <div className="my-4 space-y-2.5 text-xs font-mono">
              <div className="flex justify-between">
                <span className="text-slate-500">Student Name:</span>
                <span className="font-bold text-slate-900">{receiptModal.studentName}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-500">Registration No:</span>
                <span className="font-bold text-slate-900">{receiptModal.registrationNo}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-500">Purpose / Description:</span>
                <span className="text-slate-900">{receiptModal.feeDescription}</span>
              </div>
              <div className="flex justify-between">
                <span className="text-slate-500">Payment Mode:</span>
                <span className="text-slate-900">{receiptModal.method}</span>
              </div>
              <div className="flex justify-between pt-2 border-t border-slate-200 text-sm">
                <span className="font-bold text-slate-900">Total Paid:</span>
                <span className="font-extrabold text-emerald-700">₹{receiptModal.amount.toLocaleString()}</span>
              </div>
            </div>

            <div className="flex items-center gap-3 mt-6">
              <button
                onClick={() => setReceiptModal(null)}
                className="w-full py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider bg-[#101C36] text-white hover:bg-slate-800"
              >
                Close & Done
              </button>
            </div>
          </div>
        </div>
      )}

      {/* Leave Application Modal */}
      {leaveModalOpen && (
        <div className="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 text-slate-900 shadow-2xl border border-slate-200">
            <h3 className="text-lg font-bold text-slate-900 mb-1">Apply for Residential Outstation Leave</h3>
            <p className="text-xs text-slate-500 mb-4">
              Subject to Warden approval and guardian telephonic consent.
            </p>

            <form onSubmit={handleApplyLeave} className="space-y-4">
              <div className="grid grid-cols-2 gap-3">
                <div>
                  <label className="text-xs font-semibold text-slate-700 block mb-1">Start Date</label>
                  <input
                    type="date"
                    required
                    value={leaveStart}
                    onChange={(e) => setLeaveStart(e.target.value)}
                    className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500"
                  />
                </div>
                <div>
                  <label className="text-xs font-semibold text-slate-700 block mb-1">Return Date</label>
                  <input
                    type="date"
                    required
                    value={leaveEnd}
                    onChange={(e) => setLeaveEnd(e.target.value)}
                    className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500"
                  />
                </div>
              </div>

              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1">Reason for Leave</label>
                <textarea
                  required
                  rows={3}
                  placeholder="Detail academic conference, home visit, or medical necessity..."
                  value={leaveReason}
                  onChange={(e) => setLeaveReason(e.target.value)}
                  className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500"
                />
              </div>

              <div className="flex items-center gap-3 pt-2">
                <button
                  type="button"
                  onClick={() => setLeaveModalOpen(false)}
                  className="w-1/2 py-2 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="w-1/2 py-2 rounded-lg text-xs font-bold uppercase tracking-wider bg-amber-400 hover:bg-amber-300 text-[#101C36]"
                >
                  Submit Application
                </button>
              </div>
            </form>
          </div>
        </div>
      )}

      {/* Complaint Filing Modal */}
      {complaintModalOpen && (
        <div className="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 text-slate-900 shadow-2xl border border-slate-200">
            <h3 className="text-lg font-bold text-slate-900 mb-1">Lodge Maintenance Grievance</h3>
            <p className="text-xs text-slate-500 mb-4">
              Directly routed to Hostel Warden & University Estate Engineering Branch.
            </p>

            <form onSubmit={handleFileComplaint} className="space-y-4">
              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1">Category</label>
                <select
                  value={compType}
                  onChange={(e) => setCompType(e.target.value as any)}
                  className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500"
                >
                  <option value="ELECTRICAL">Electrical (Fan, light, geyser, switch)</option>
                  <option value="FOOD">Food & Mess Catering</option>
                  <option value="WATER">Drinking Water & Plumbing</option>
                  <option value="HYGIENE">Sanitation & Housekeeping</option>
                  <option value="OTHER">Other Infrastructure</option>
                </select>
              </div>

              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1">Subject</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Bathroom tap leaking"
                  value={compSubject}
                  onChange={(e) => setCompSubject(e.target.value)}
                  className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500"
                />
              </div>

              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1">Detailed Description</label>
                <textarea
                  required
                  rows={3}
                  placeholder="Provide exact room or floor location and issue urgency..."
                  value={compDesc}
                  onChange={(e) => setCompDesc(e.target.value)}
                  className="w-full p-2 text-xs border border-slate-300 rounded-lg focus:outline-none focus:border-amber-500"
                />
              </div>

              <div className="flex items-center gap-3 pt-2">
                <button
                  type="button"
                  onClick={() => setComplaintModalOpen(false)}
                  className="w-1/2 py-2 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="w-1/2 py-2 rounded-lg text-xs font-bold uppercase tracking-wider bg-rose-600 hover:bg-rose-500 text-white"
                >
                  Submit Ticket
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
