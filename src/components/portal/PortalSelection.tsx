import React from 'react';
import { PORTALS, PortalMeta } from '../../data/mockDatabase';
import { PortalId } from '../../types/srms';
import {
  Building2,
  Shield,
  KeyRound,
  GraduationCap,
  Users,
  HeartHandshake,
  ShieldAlert,
  BookOpen,
  Eye,
  Terminal,
  ArrowRight,
  ArrowLeft,
} from 'lucide-react';
import { UniversityLogo } from '../common/UniversityLogo';

interface PortalSelectionProps {
  onSelectPortal: (portalId: PortalId) => void;
  onBackToHome: () => void;
}

const ICON_MAP: Record<PortalId, React.ComponentType<{ className?: string }>> = {
  'university-authority': Building2,
  'chief-warden': Shield,
  'hostel-administration': KeyRound,
  'representatives': Users,
  'student': GraduationCap,
  'parent': HeartHandshake,
  'security': ShieldAlert,
  'library': BookOpen,
  'academic': Eye,
  'system-administrator': Terminal,
};

export const PortalSelection: React.FC<PortalSelectionProps> = ({
  onSelectPortal,
  onBackToHome,
}) => {
  return (
    <div className="min-h-screen bg-[#101C36] text-white py-12 px-4 sm:px-6 lg:px-8 relative overflow-hidden">
      {/* Background ambient lighting */}
      <div className="absolute top-0 right-1/4 w-96 h-96 bg-amber-500/10 rounded-full blur-3xl pointer-events-none" />
      <div className="absolute bottom-0 left-1/4 w-96 h-96 bg-blue-600/10 rounded-full blur-3xl pointer-events-none" />

      <div className="max-w-7xl mx-auto relative z-10">
        {/* Top bar with back button & University branding */}
        <div className="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 pb-8 mb-8 border-b border-slate-800">
          <div className="flex items-center gap-4">
            <button
              onClick={onBackToHome}
              className="flex items-center gap-2 px-3 py-2 text-xs font-semibold rounded-lg bg-slate-800/80 hover:bg-slate-700 text-slate-300 hover:text-white transition-colors cursor-pointer border border-slate-700"
            >
              <ArrowLeft className="w-4 h-4" />
              <span>Back to Public Website</span>
            </button>
            <span className="text-slate-600 hidden sm:inline">|</span>
            <span className="text-xs text-amber-400 font-mono hidden sm:inline">
              Role-Based Access Control (RBAC)
            </span>
          </div>

          <UniversityLogo variant="dark" size="sm" />
        </div>

        {/* Header Title */}
        <div className="text-center max-w-3xl mx-auto mb-12">
          <div className="text-xs font-bold uppercase tracking-widest text-amber-400 font-mono mb-2">
            Dibrugarh University SRMS Authentication Hub
          </div>
          <h1 className="text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-white">
            Welcome to Dibrugarh University SRMS
          </h1>
          <p className="mt-3 text-base text-slate-300">
            Select your authorised access portal to continue. Each administrative tier receives dedicated credentials, specialized workflows, and data security boundaries.
          </p>
        </div>

        {/* 10 Dedicated Portal Cards Grid (Railway & Lay's visual inspiration) */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-5 gap-4 sm:gap-5">
          {PORTALS.map((portal: PortalMeta) => {
            const Icon = ICON_MAP[portal.id] || Shield;
            return (
              <div
                key={portal.id}
                onClick={() => onSelectPortal(portal.id)}
                className="group p-5 rounded-2xl bg-[#17152B]/90 hover:bg-[#1f1b3b] border border-slate-700/80 hover:border-amber-400/60 transition-all duration-300 cursor-pointer flex flex-col justify-between shadow-lg hover:shadow-2xl hover:-translate-y-1"
                style={{
                  boxShadow: `0 10px 25px -10px rgba(0, 0, 0, 0.5)`,
                }}
              >
                <div>
                  {/* Icon & Category */}
                  <div className="flex items-center justify-between mb-3">
                    <div
                      className="w-11 h-11 rounded-xl flex items-center justify-center transition-transform group-hover:scale-110 shadow-md"
                      style={{
                        backgroundColor: `${portal.accentColor}20`,
                        color: portal.accentColor,
                        border: `1px solid ${portal.accentColor}40`,
                      }}
                    >
                      <Icon className="w-5 h-5" />
                    </div>
                    <span className="text-[10px] font-mono text-slate-400">
                      Tier 0{PORTALS.indexOf(portal) + 1}
                    </span>
                  </div>

                  <div className="text-[10px] font-mono uppercase tracking-wider text-amber-400/90 font-semibold mb-1">
                    {portal.category}
                  </div>

                  <h3 className="text-base font-bold text-white group-hover:text-amber-300 transition-colors mb-2 leading-snug">
                    {portal.title}
                  </h3>

                  <p className="text-xs text-slate-300/80 leading-relaxed line-clamp-3 mb-4">
                    {portal.description}
                  </p>
                </div>

                <div className="pt-3 border-t border-slate-800/80">
                  <div className="flex items-center justify-between text-xs font-semibold text-slate-300 group-hover:text-amber-400 transition-colors">
                    <span>Enter Portal</span>
                    <ArrowRight className="w-4 h-4 transform group-hover:translate-x-1 transition-transform" />
                  </div>
                </div>
              </div>
            );
          })}
        </div>

        {/* Security & Multi-Role Advisory Note */}
        <div className="mt-12 p-4 rounded-xl bg-slate-900/60 border border-slate-800 text-center text-xs text-slate-400 max-w-2xl mx-auto flex items-center justify-center gap-2">
          <Shield className="w-4 h-4 text-amber-400 shrink-0" />
          <span>
            Credentials are verified against MySQL <code className="text-slate-200 font-mono">users</code> and <code className="text-slate-200 font-mono">user_roles</code>. Unauthorised portal logins are recorded in <code className="text-slate-200 font-mono">audit_logs</code>.
          </span>
        </div>
      </div>
    </div>
  );
};
