import React from 'react';
import { Shield, ChevronDown, Users, KeyRound, BookOpen, UserCheck, HeartHandshake, Eye } from 'lucide-react';

export const EcosystemHierarchy: React.FC = () => {
  return (
    <section id="ecosystem" className="py-24 bg-[#101C36] text-white border-b border-slate-800 relative overflow-hidden">
      {/* Background ambient gradient glow */}
      <div className="absolute top-1/2 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[600px] h-[600px] bg-amber-500/5 rounded-full blur-3xl pointer-events-none" />

      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 relative z-10">
        <div className="text-center max-w-3xl mx-auto mb-16">
          <div className="text-xs font-bold uppercase tracking-widest text-amber-400 font-mono mb-2">
            Governance & Administrative Hierarchy
          </div>
          <h2 className="text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-white leading-tight">
            The Connected University Ecosystem
          </h2>
          <p className="mt-4 text-base sm:text-lg text-slate-300">
            A clear line of statutory accountability and cross-functional connectivity across administrative, academic, and residential spheres.
          </p>
        </div>

        {/* Central Hierarchy Flow with Side Connections */}
        <div className="max-w-4xl mx-auto">
          {/* Level 1: Apex Governance */}
          <div className="flex justify-center">
            <div className="w-full max-w-md p-5 rounded-2xl bg-gradient-to-r from-amber-500/20 via-amber-500/10 to-amber-500/20 border-2 border-amber-400/60 shadow-xl backdrop-blur-md text-center">
              <div className="text-[11px] font-mono uppercase tracking-widest text-amber-400 font-bold">
                Level 1 · Apex Institutional Authority
              </div>
              <h3 className="text-xl font-bold text-white mt-1">Vice-Chancellor & Registrar</h3>
              <p className="text-xs text-slate-300 mt-1">
                University-wide executive jurisdiction, policy approvals, and statutory governance.
              </p>
            </div>
          </div>

          {/* Connector 1 */}
          <div className="flex justify-center my-3 text-amber-400">
            <ChevronDown className="w-6 h-6 animate-pulse" />
          </div>

          {/* Level 2: Chief Warden */}
          <div className="flex justify-center">
            <div className="w-full max-w-md p-5 rounded-2xl bg-[#17152B] border border-blue-500/40 shadow-xl backdrop-blur-md text-center">
              <div className="text-[11px] font-mono uppercase tracking-widest text-blue-400 font-bold">
                Level 2 · Central Hostel Council
              </div>
              <h3 className="text-lg font-bold text-white mt-1">Chief Warden</h3>
              <p className="text-xs text-slate-300 mt-1">
                Central residential allocation policy, warden oversight, mess guidelines, and welfare.
              </p>
            </div>
          </div>

          {/* Connector 2 */}
          <div className="flex justify-center my-3 text-amber-400">
            <ChevronDown className="w-6 h-6 animate-pulse" />
          </div>

          {/* Level 3: Hostel Wardens & Administrators */}
          <div className="flex justify-center">
            <div className="w-full max-w-md p-5 rounded-2xl bg-[#17152B] border border-sky-500/40 shadow-xl backdrop-blur-md text-center">
              <div className="text-[11px] font-mono uppercase tracking-widest text-sky-400 font-bold">
                Level 3 · Residential Hall Wardens
              </div>
              <h3 className="text-lg font-bold text-white mt-1">Hostel Wardens & Administrators</h3>
              <p className="text-xs text-slate-300 mt-1">
                Assigned to each of the 18 hostels. Approves leaves, resolves grievances, and supervises mess.
              </p>
            </div>
          </div>

          {/* Connector 3 */}
          <div className="flex justify-center my-3 text-amber-400">
            <ChevronDown className="w-6 h-6 animate-pulse" />
          </div>

          {/* Level 4: Student Representatives (Prefects & Floor Secretaries) */}
          <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 max-w-2xl mx-auto">
            <div className="p-4 rounded-xl bg-slate-900/90 border border-purple-500/30 text-center">
              <div className="text-[11px] font-mono text-purple-400 font-bold uppercase">Level 4A · Student Leadership</div>
              <h4 className="text-base font-bold text-white mt-0.5">Hostel Prefects</h4>
              <p className="text-[11px] text-slate-400 mt-1">Coordinates hostel activities, night roll calls, and peer representation.</p>
            </div>

            <div className="p-4 rounded-xl bg-slate-900/90 border border-purple-500/30 text-center">
              <div className="text-[11px] font-mono text-purple-400 font-bold uppercase">Level 4B · Floor Vigilance</div>
              <h4 className="text-base font-bold text-white mt-0.5">Floor Secretaries</h4>
              <p className="text-[11px] text-slate-400 mt-1">Floor-level cleanliness, water/electrical complaints, and corridor order.</p>
            </div>
          </div>

          {/* Connector 4 */}
          <div className="flex justify-center my-3 text-amber-400">
            <ChevronDown className="w-6 h-6 animate-pulse" />
          </div>

          {/* Level 5: Residential Students */}
          <div className="flex justify-center">
            <div className="w-full max-w-md p-5 rounded-2xl bg-gradient-to-r from-emerald-950/40 via-emerald-900/30 to-emerald-950/40 border border-emerald-500/40 shadow-xl backdrop-blur-md text-center">
              <div className="text-[11px] font-mono uppercase tracking-widest text-emerald-400 font-bold">
                Level 5 · Core Beneficiaries
              </div>
              <h3 className="text-lg font-bold text-white mt-1">3,400+ Residential Scholars & Students</h3>
              <p className="text-xs text-slate-300 mt-1">
                Postgraduate, research scholars, and undergraduate boarders across all departments.
              </p>
            </div>
          </div>

          {/* Cross-Connected Stakeholder Nodes */}
          <div className="mt-14 pt-10 border-t border-slate-800">
            <div className="text-center text-xs font-mono font-bold uppercase tracking-widest text-amber-400 mb-6">
              Integrated Campus Services & Support Pillars
            </div>

            <div className="grid grid-cols-2 sm:grid-cols-4 gap-4">
              <div className="p-4 rounded-xl bg-slate-900/60 border border-slate-700/60 text-center">
                <HeartHandshake className="w-6 h-6 text-amber-400 mx-auto mb-2" />
                <h5 className="text-xs font-bold text-white">Parents & Guardians</h5>
                <p className="text-[10px] text-slate-400 mt-1">Direct safety updates & verified leave passes</p>
              </div>

              <div className="p-4 rounded-xl bg-slate-900/60 border border-slate-700/60 text-center">
                <Shield className="w-6 h-6 text-rose-400 mx-auto mb-2" />
                <h5 className="text-xs font-bold text-white">Security Guards</h5>
                <p className="text-[10px] text-slate-400 mt-1">Turnstiles, gate movements & shift rosters</p>
              </div>

              <div className="p-4 rounded-xl bg-slate-900/60 border border-slate-700/60 text-center">
                <BookOpen className="w-6 h-6 text-cyan-400 mx-auto mb-2" />
                <h5 className="text-xs font-bold text-white">Library Staff</h5>
                <p className="text-[10px] text-slate-400 mt-1">L. Bezbaroa Library 24x7 study hour tracking</p>
              </div>

              <div className="p-4 rounded-xl bg-slate-900/60 border border-slate-700/60 text-center">
                <Eye className="w-6 h-6 text-indigo-400 mx-auto mb-2" />
                <h5 className="text-xs font-bold text-white">HODs & Faculty</h5>
                <p className="text-[10px] text-slate-400 mt-1">Attendance monitoring & academic standing</p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
};
