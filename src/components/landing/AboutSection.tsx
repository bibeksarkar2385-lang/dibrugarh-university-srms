import React from 'react';
import { Shield, Users, Building, GraduationCap, CheckCircle2 } from 'lucide-react';

export const AboutSection: React.FC = () => {
  return (
    <section id="about" className="py-24 bg-white border-b border-slate-200">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        {/* Section Header */}
        <div className="text-center max-w-3xl mx-auto mb-16">
          <div className="text-xs font-bold uppercase tracking-widest text-amber-600 font-mono mb-2">
            Institutional Purpose & Vision
          </div>
          <h2 className="text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-slate-900 leading-tight">
            Redefining the University Residential Experience.
          </h2>
          <p className="mt-4 text-base sm:text-lg text-slate-600 leading-relaxed">
            Established under the Assam Act VIII of 1965, Dibrugarh University manages 18 sprawling residential complexes. SRMS replaces fragmented paper logbooks and manual registers with an integrated, state-of-the-art enterprise system.
          </p>
        </div>

        {/* 2-Column Split: Visual Narrative & Campus Architecture */}
        <div className="grid grid-cols-1 lg:grid-cols-12 gap-12 items-stretch">
          {/* Left Column: Authentic Dibrugarh University Photo Lockup */}
          <div className="lg:col-span-5 flex flex-col justify-between">
            <div className="relative rounded-2xl overflow-hidden shadow-2xl border border-slate-200 group">
              <img
                src="/assets/images/university/du_administrative_building.jpg"
                alt="Dibrugarh University Bhupen Hazarika Administrative Building"
                className="w-full h-80 object-cover group-hover:scale-105 transition-transform duration-700"
                referrerPolicy="no-referrer"
              />
              <div className="absolute inset-0 bg-gradient-to-t from-slate-950/80 via-transparent to-transparent flex items-end p-5">
                <div className="text-white">
                  <div className="text-xs font-mono font-medium text-amber-400">Main Campus · Rajabheta</div>
                  <div className="text-sm font-bold">Administrative & Academic Secretariat</div>
                </div>
              </div>
            </div>

            <div className="mt-6 p-5 rounded-xl bg-slate-50 border border-slate-200">
              <div className="flex items-center gap-3">
                <div className="w-10 h-10 rounded-lg bg-[#101C36] flex items-center justify-center text-amber-400 shrink-0">
                  <GraduationCap className="w-5 h-5" />
                </div>
                <div>
                  <h4 className="text-sm font-bold text-slate-900">MCA Final-Year Capstone Architecture</h4>
                  <p className="text-xs text-slate-500 mt-0.5">
                    Engineered to integrate seamlessly with the existing MySQL database (42 production tables & 9 analytical views).
                  </p>
                </div>
              </div>
            </div>
          </div>

          {/* Right Column: Stakeholder Matrix */}
          <div className="lg:col-span-7 flex flex-col justify-center">
            <h3 className="text-2xl font-bold text-slate-900 tracking-tight mb-4">
              A Unified Ecosystem Connecting Every Campus Stakeholder
            </h3>
            <p className="text-slate-600 text-sm leading-relaxed mb-6">
              Unlike commercial off-the-shelf software, SRMS is tailored specifically to Dibrugarh University’s statutory residential bylaws, warden committees, prefect leadership structure, and safety protocols.
            </p>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="p-4 rounded-xl border border-slate-200 hover:border-amber-500/40 transition-colors bg-white hover:bg-slate-50/50">
                <div className="flex items-center gap-2.5 font-semibold text-slate-900 text-sm mb-1.5">
                  <Building className="w-4 h-4 text-blue-700" />
                  <span>Central Administration</span>
                </div>
                <p className="text-xs text-slate-600 leading-normal">
                  Vice-Chancellor & Registrar monitor university-wide occupancy, policy compliance, and audit logs.
                </p>
              </div>

              <div className="p-4 rounded-xl border border-slate-200 hover:border-amber-500/40 transition-colors bg-white hover:bg-slate-50/50">
                <div className="flex items-center gap-2.5 font-semibold text-slate-900 text-sm mb-1.5">
                  <Users className="w-4 h-4 text-amber-600" />
                  <span>Hostel Wardens & Council</span>
                </div>
                <p className="text-xs text-slate-600 leading-normal">
                  Daily night roll call, room allotments, leave approvals, maintenance grievances, and mess management.
                </p>
              </div>

              <div className="p-4 rounded-xl border border-slate-200 hover:border-amber-500/40 transition-colors bg-white hover:bg-slate-50/50">
                <div className="flex items-center gap-2.5 font-semibold text-slate-900 text-sm mb-1.5">
                  <Shield className="w-4 h-4 text-rose-600" />
                  <span>Campus Turnstile Security</span>
                </div>
                <p className="text-xs text-slate-600 leading-normal">
                  Real-time entry/exit logging with QR and barcode ID verification to maintain campus safety.
                </p>
              </div>

              <div className="p-4 rounded-xl border border-slate-200 hover:border-amber-500/40 transition-colors bg-white hover:bg-slate-50/50">
                <div className="flex items-center gap-2.5 font-semibold text-slate-900 text-sm mb-1.5">
                  <CheckCircle2 className="w-4 h-4 text-emerald-600" />
                  <span>Scholars & Guardian Connect</span>
                </div>
                <p className="text-xs text-slate-600 leading-normal">
                  Transparent student portal for meal dues, leave passes, and direct parent notifications.
                </p>
              </div>
            </div>
          </div>
        </div>
      </div>
    </section>
  );
};
