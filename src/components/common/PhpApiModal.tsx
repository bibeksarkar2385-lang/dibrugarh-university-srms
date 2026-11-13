import React, { useState } from 'react';
import { PHP_API_ENDPOINTS, PhpEndpointDoc } from '../../services/apiBridge';
import { Code, Database, X, Copy, Check, ExternalLink, ShieldCheck } from 'lucide-react';

interface PhpApiModalProps {
  isOpen: boolean;
  onClose: () => void;
}

export const PhpApiModal: React.FC<PhpApiModalProps> = ({ isOpen, onClose }) => {
  const [selectedEndpoint, setSelectedEndpoint] = useState<PhpEndpointDoc>(PHP_API_ENDPOINTS[0]);
  const [copied, setCopied] = useState(false);

  if (!isOpen) return null;

  const handleCopy = () => {
    navigator.clipboard.writeText(selectedEndpoint.phpSnippet);
    setCopied(true);
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <div className="fixed inset-0 z-50 bg-black/75 backdrop-blur-md flex items-center justify-center p-3 sm:p-6">
      <div className="bg-[#101C36] text-white rounded-3xl max-w-5xl w-full max-h-[90vh] flex flex-col border border-amber-500/40 shadow-2xl overflow-hidden font-mono">
        {/* Modal Top Bar */}
        <div className="p-5 border-b border-slate-800 flex items-center justify-between bg-[#17152B]">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-amber-400/20 text-amber-400 flex items-center justify-center">
              <Database className="w-5 h-5" />
            </div>
            <div>
              <div className="text-xs font-bold text-amber-400 uppercase tracking-widest">
                Dibrugarh University SRMS · MCA Major Project
              </div>
              <h3 className="text-base font-bold text-white">
                PHP REST API & MySQL Database Architecture Bridge
              </h3>
            </div>
          </div>

          <button
            onClick={onClose}
            className="p-2 text-slate-400 hover:text-white rounded-lg hover:bg-slate-800 transition-colors"
          >
            <X className="w-5 h-5" />
          </button>
        </div>

        {/* Database Specification Banner */}
        <div className="bg-slate-900/90 px-6 py-3 border-b border-slate-800 flex flex-wrap items-center justify-between gap-3 text-xs text-slate-300">
          <div className="flex items-center gap-4">
            <span>Database: <strong className="text-amber-400">srms_hostel_management</strong></span>
            <span>·</span>
            <span>Tables: <strong className="text-emerald-400">42 Tables</strong></span>
            <span>·</span>
            <span>Views: <strong className="text-blue-400">9 Views</strong></span>
          </div>
          <div className="text-[11px] text-slate-400">
            Source Schema: <code className="text-slate-200">srms_schema(1).sql</code>
          </div>
        </div>

        {/* Modal Body */}
        <div className="flex-1 overflow-hidden grid grid-cols-1 md:grid-cols-12">
          {/* Left 4 Cols: Endpoints List */}
          <div className="md:col-span-4 border-r border-slate-800 p-4 overflow-y-auto space-y-2 bg-[#101C36]/60">
            <div className="text-[10px] text-slate-400 font-bold uppercase tracking-wider mb-2">
              PHP REST Endpoints
            </div>
            {PHP_API_ENDPOINTS.map((ep) => (
              <button
                key={ep.endpoint}
                onClick={() => setSelectedEndpoint(ep)}
                className={`w-full text-left p-3 rounded-xl transition-all cursor-pointer border ${
                  selectedEndpoint.endpoint === ep.endpoint
                    ? 'bg-amber-400/15 border-amber-400/60 text-white shadow-md'
                    : 'bg-slate-900/60 border-slate-800 text-slate-300 hover:bg-slate-800'
                }`}
              >
                <div className="flex items-center gap-2 mb-1">
                  <span
                    className={`text-[9px] font-bold px-1.5 py-0.5 rounded ${
                      ep.method === 'POST' ? 'bg-emerald-950 text-emerald-400' : 'bg-blue-950 text-blue-400'
                    }`}
                  >
                    {ep.method}
                  </span>
                  <span className="text-xs font-bold text-white truncate">{ep.endpoint}</span>
                </div>
                <div className="text-[10px] text-slate-400 line-clamp-1">{ep.description}</div>
              </button>
            ))}

            <div className="mt-4 p-3 rounded-xl bg-slate-900/90 border border-slate-800 text-[11px] text-slate-400 space-y-1">
              <div className="font-bold text-slate-300">Statutory MySQL Views:</div>
              <ul className="list-disc pl-4 space-y-0.5 text-[10px] text-slate-400">
                <li>v_current_student_allocations</li>
                <li>v_room_occupancy</li>
                <li>v_student_academic_overview</li>
                <li>v_student_fee_balance</li>
                <li>v_students_currently_inside</li>
                <li>v_students_currently_outside</li>
                <li>v_students_on_leave</li>
                <li>v_library_study_summary</li>
              </ul>
            </div>
          </div>

          {/* Right 8 Cols: Code Snippet & SQL Mapping */}
          <div className="md:col-span-8 p-5 overflow-y-auto space-y-4 bg-[#0B132B]">
            <div>
              <div className="flex items-center justify-between mb-1">
                <span className="text-xs text-amber-400 font-bold">{selectedEndpoint.method} {selectedEndpoint.endpoint}</span>
                <button
                  onClick={handleCopy}
                  className="px-3 py-1 rounded-lg text-xs font-semibold bg-amber-400 text-[#101C36] hover:bg-amber-300 flex items-center gap-1.5 transition-colors cursor-pointer"
                >
                  {copied ? <Check className="w-3.5 h-3.5" /> : <Copy className="w-3.5 h-3.5" />}
                  <span>{copied ? 'Copied' : 'Copy PHP'}</span>
                </button>
              </div>
              <p className="text-xs text-slate-300 font-sans">{selectedEndpoint.description}</p>
            </div>

            <div className="grid grid-cols-2 gap-3 text-xs">
              <div className="p-3 rounded-xl bg-slate-900 border border-slate-800">
                <span className="text-slate-500 block text-[10px]">Underlying SQL Tables</span>
                <span className="text-emerald-400 font-bold">{selectedEndpoint.table}</span>
              </div>
              <div className="p-3 rounded-xl bg-slate-900 border border-slate-800">
                <span className="text-slate-500 block text-[10px]">Associated SQL View</span>
                <span className="text-blue-400 font-bold">{selectedEndpoint.sqlView || 'Direct Table Query'}</span>
              </div>
            </div>

            {/* PHP Source Code Box */}
            <div>
              <div className="text-[10px] text-slate-400 font-bold uppercase tracking-wider mb-1">
                PHP Backend Implementation (PDO & JSON REST)
              </div>
              <pre className="p-4 rounded-xl bg-black/80 border border-slate-800 text-slate-200 text-xs overflow-x-auto leading-relaxed">
                <code>{selectedEndpoint.phpSnippet}</code>
              </pre>
            </div>

            {/* JSON Response Sample */}
            <div>
              <div className="text-[10px] text-slate-400 font-bold uppercase tracking-wider mb-1">
                Sample JSON Response (200 OK)
              </div>
              <pre className="p-3 rounded-xl bg-black/60 border border-slate-800 text-emerald-400 text-xs overflow-x-auto">
                <code>{JSON.stringify(selectedEndpoint.sampleResponse, null, 2)}</code>
              </pre>
            </div>
          </div>
        </div>

        {/* Modal Bottom Bar */}
        <div className="p-4 bg-[#17152B] border-t border-slate-800 flex items-center justify-between text-xs text-slate-400 font-sans">
          <span>Designed for seamless integration with existing PHP backend scripts and Apache/Nginx web server.</span>
          <button
            onClick={onClose}
            className="px-4 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-xs font-semibold"
          >
            Done
          </button>
        </div>
      </div>
    </div>
  );
};
