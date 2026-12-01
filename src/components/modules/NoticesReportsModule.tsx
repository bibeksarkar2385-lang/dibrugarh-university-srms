import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { fetchNotices, useApiCollection } from '../../services/apiBridge';
import { Notice, AuditLog } from '../../types/srms';
import { ShieldAlert, Bell, FileText, Plus, ShieldCheck, Search, Filter } from 'lucide-react';

export const NoticesReportsModule: React.FC = () => {
  const [activeTab, setActiveTab] = useState<'NOTICES' | 'AUDIT_LOGS'>('NOTICES');
  const [newNoticeModal, setNewNoticeModal] = useState(false);
  const [noticeTitle, setNoticeTitle] = useState('');
  const [noticeContent, setNoticeContent] = useState('');
  const [noticeType, setNoticeType] = useState<Notice['notice_type']>('HOSTEL');

  const notices = useApiCollection<Notice>(fetchNotices, () => db.getNotices());
  const auditLogs = db.getAuditLogs();

  const handleCreateNotice = (e: React.FormEvent) => {
    e.preventDefault();
    if (!noticeTitle.trim() || !noticeContent.trim()) return;

    // Simulate notice creation
    setNewNoticeModal(false);
    setNoticeTitle('');
    setNoticeContent('');
  };

  return (
    <div className="space-y-6">
      {/* Header */}
      <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <h2 className="text-xl font-extrabold text-slate-900 tracking-tight">
            Notices, Circulars & System Audit Trails
          </h2>
          <p className="text-xs text-slate-500 font-mono mt-0.5">
            SQL Tables: <code className="text-slate-700">notices, notifications, audit_logs</code>
          </p>
        </div>

        <div className="flex items-center gap-2">
          <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-xl border border-slate-200">
            <button
              onClick={() => setActiveTab('NOTICES')}
              className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors cursor-pointer ${
                activeTab === 'NOTICES'
                  ? 'bg-white text-slate-900 shadow-sm border border-slate-200'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Official Circulars ({notices.length})
            </button>
            <button
              onClick={() => setActiveTab('AUDIT_LOGS')}
              className={`px-3 py-1.5 text-xs font-semibold rounded-lg transition-colors cursor-pointer ${
                activeTab === 'AUDIT_LOGS'
                  ? 'bg-white text-slate-900 shadow-sm border border-slate-200'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Security Audit Logs ({auditLogs.length})
            </button>
          </div>

          {activeTab === 'NOTICES' && (
            <button
              onClick={() => setNewNoticeModal(true)}
              className="px-3.5 py-2 rounded-xl bg-[#101C36] hover:bg-slate-800 text-white font-bold text-xs uppercase tracking-wider flex items-center gap-1.5 cursor-pointer"
            >
              <Plus className="w-4 h-4 text-amber-400" />
              <span>Publish Notice</span>
            </button>
          )}
        </div>
      </div>

      {activeTab === 'NOTICES' ? (
        /* Notices Grid */
        <div className="space-y-4">
          {notices.map((notice) => (
            <div
              key={notice.notice_id}
              className="p-6 rounded-2xl bg-white border border-slate-200/80 shadow-sm"
            >
              <div className="flex items-center justify-between mb-2">
                <span className="text-[11px] font-mono font-bold px-2.5 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200">
                  {notice.notice_type} NOTICE
                </span>
                <span className="text-xs font-mono text-slate-400">Published: {notice.publish_date}</span>
              </div>

              <h3 className="text-base font-bold text-slate-900 mb-2">{notice.title}</h3>
              <p className="text-xs text-slate-700 leading-relaxed mb-4">{notice.content}</p>

              <div className="pt-3 border-t border-slate-100 flex items-center justify-between text-[11px] font-mono text-slate-500">
                <span>Issued by: <strong className="text-slate-800">{notice.created_by_name}</strong></span>
                <span className="text-emerald-700 font-bold uppercase">Status: {notice.status}</span>
              </div>
            </div>
          ))}
        </div>
      ) : (
        /* Audit Logs Stream */
        <div className="bg-white rounded-2xl border border-slate-200 shadow-sm overflow-hidden">
          <div className="p-4 border-b border-slate-100 flex items-center justify-between">
            <h3 className="text-sm font-bold text-slate-900 font-mono uppercase tracking-wider">
              Immutable System Audit Trail (audit_logs)
            </h3>
            <span className="text-xs font-mono text-slate-400">Real-time IP & Agent Logging</span>
          </div>

          <div className="overflow-x-auto">
            <table className="w-full text-left text-xs font-mono">
              <thead className="bg-slate-50 text-slate-600 uppercase text-[11px] border-b border-slate-200">
                <tr>
                  <th className="py-2.5 px-3">Timestamp</th>
                  <th className="py-2.5 px-3">Action</th>
                  <th className="py-2.5 px-3">Module</th>
                  <th className="py-2.5 px-3">User & Role</th>
                  <th className="py-2.5 px-3">Audit Details</th>
                  <th className="py-2.5 px-3 text-right">IP Address</th>
                </tr>
              </thead>
              <tbody className="divide-y divide-slate-100">
                {auditLogs.map((log) => (
                  <tr key={log.audit_id} className="hover:bg-slate-50 transition-colors">
                    <td className="py-3 px-3 text-slate-500">{log.created_at}</td>
                    <td className="py-3 px-3 font-bold text-blue-700">{log.action}</td>
                    <td className="py-3 px-3 text-slate-700">{log.module}</td>
                    <td className="py-3 px-3">
                      <span className="font-bold text-slate-900">{log.user_name}</span>{' '}
                      <span className="text-slate-400">({log.role})</span>
                    </td>
                    <td className="py-3 px-3 text-slate-600">{log.details}</td>
                    <td className="py-3 px-3 text-right text-slate-500">{log.ip_address}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </div>
      )}

      {/* Publish Notice Modal */}
      {newNoticeModal && (
        <div className="fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-white rounded-2xl max-w-md w-full p-6 text-slate-900 shadow-2xl border border-slate-200">
            <h3 className="text-lg font-bold text-slate-900 mb-1">Publish University Circular</h3>
            <p className="text-xs text-slate-500 mb-4">
              Dispatched across SRMS mobile dashboard and notice boards.
            </p>

            <form onSubmit={handleCreateNotice} className="space-y-4">
              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1">Notice Type</label>
                <select
                  value={noticeType}
                  onChange={(e) => setNoticeType(e.target.value as any)}
                  className="w-full p-2 text-xs border border-slate-300 rounded-lg"
                >
                  <option value="GENERAL">GENERAL</option>
                  <option value="HOSTEL">HOSTEL</option>
                  <option value="ACADEMIC">ACADEMIC</option>
                  <option value="FEE">FEE</option>
                  <option value="SECURITY">SECURITY</option>
                  <option value="EMERGENCY">EMERGENCY</option>
                </select>
              </div>

              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1">Circular Title</label>
                <input
                  type="text"
                  required
                  placeholder="e.g. Winter Vacation Hostel Departure Schedule"
                  value={noticeTitle}
                  onChange={(e) => setNoticeTitle(e.target.value)}
                  className="w-full p-2 text-xs border border-slate-300 rounded-lg"
                />
              </div>

              <div>
                <label className="text-xs font-semibold text-slate-700 block mb-1">Circular Content</label>
                <textarea
                  required
                  rows={4}
                  placeholder="Official notification text..."
                  value={noticeContent}
                  onChange={(e) => setNoticeContent(e.target.value)}
                  className="w-full p-2 text-xs border border-slate-300 rounded-lg"
                />
              </div>

              <div className="flex items-center gap-3 pt-2">
                <button
                  type="button"
                  onClick={() => setNewNoticeModal(false)}
                  className="w-1/2 py-2 rounded-lg text-xs font-semibold text-slate-700 bg-slate-100"
                >
                  Cancel
                </button>
                <button
                  type="submit"
                  className="w-1/2 py-2 rounded-lg text-xs font-bold uppercase tracking-wider bg-[#101C36] text-white hover:bg-slate-800"
                >
                  Publish Circular
                </button>
              </div>
            </form>
          </div>
        </div>
      )}
    </div>
  );
};
