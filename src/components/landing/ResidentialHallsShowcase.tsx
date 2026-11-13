import React, { useState } from 'react';
import { db } from '../../data/mockDatabase';
import { Hostel } from '../../types/srms';
import { Building, Users, MapPin, User, CheckCircle2 } from 'lucide-react';

export const ResidentialHallsShowcase: React.FC = () => {
  const [filter, setFilter] = useState<'ALL' | 'BOYS' | 'GIRLS'>('ALL');
  const hostels = db.getHostels();

  const filteredHostels = hostels.filter((h) => {
    if (filter === 'ALL') return true;
    return h.hostel_type === filter;
  });

  return (
    <section id="hostels" className="py-24 bg-white border-b border-slate-200">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8">
        {/* Section Header */}
        <div className="flex flex-col md:flex-row md:items-end justify-between mb-12 gap-6">
          <div>
            <div className="text-xs font-bold uppercase tracking-widest text-amber-600 font-mono mb-2">
              Residential Infrastructure
            </div>
            <h2 className="text-3xl sm:text-4xl lg:text-5xl font-extrabold tracking-tight text-slate-900">
              Dibrugarh University Residential Halls
            </h2>
            <p className="mt-3 text-slate-600 text-sm sm:text-base max-w-2xl">
              Housing thousands of postgraduate, doctoral, and undergraduate scholars across heritage and modern residential blocks.
            </p>
          </div>

          {/* Interactive Filter Control (Clean Segmented Tab Buttons) */}
          <div className="flex items-center gap-1 p-1 bg-slate-100 rounded-xl self-start md:self-auto border border-slate-200">
            <button
              onClick={() => setFilter('ALL')}
              className={`px-4 py-2 text-xs font-semibold rounded-lg transition-colors cursor-pointer whitespace-nowrap ${
                filter === 'ALL'
                  ? 'bg-white text-slate-900 shadow-sm border border-slate-200/60'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              All Halls ({hostels.length})
            </button>
            <button
              onClick={() => setFilter('BOYS')}
              className={`px-4 py-2 text-xs font-semibold rounded-lg transition-colors cursor-pointer whitespace-nowrap ${
                filter === 'BOYS'
                  ? 'bg-white text-slate-900 shadow-sm border border-slate-200/60'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Boys' Hostels
            </button>
            <button
              onClick={() => setFilter('GIRLS')}
              className={`px-4 py-2 text-xs font-semibold rounded-lg transition-colors cursor-pointer whitespace-nowrap ${
                filter === 'GIRLS'
                  ? 'bg-white text-slate-900 shadow-sm border border-slate-200/60'
                  : 'text-slate-600 hover:text-slate-900'
              }`}
            >
              Girls' Hostels
            </button>
          </div>
        </div>

        {/* Feature Hero Card with Real Photo */}
        <div className="mb-10 rounded-2xl overflow-hidden border border-slate-200 shadow-md bg-slate-900 relative">
          <div className="grid grid-cols-1 lg:grid-cols-12 items-stretch">
            <div className="lg:col-span-7 h-64 lg:h-96 relative">
              <img
                src="/assets/images/university/du_hostel_campus.jpg"
                alt="Dibrugarh University Student Hostel Residential Hall Campus"
                className="w-full h-full object-cover"
                referrerPolicy="no-referrer"
              />
              <div className="absolute inset-0 bg-gradient-to-t from-slate-950/80 via-transparent to-transparent lg:hidden" />
            </div>

            <div className="lg:col-span-5 p-6 lg:p-8 flex flex-col justify-center text-white bg-[#101C36]">
              <div className="text-xs font-mono text-amber-400 font-semibold uppercase tracking-wider mb-2">
                Featured Residential Block
              </div>
              <h3 className="text-2xl font-bold text-white mb-2">
                Padmanath Gohain Baruah Boys' Hostel
              </h3>
              <p className="text-xs text-slate-300 leading-relaxed mb-6">
                Historic flagship hall named in honour of Padmanath Gohain Baruah, pioneer president of Asam Sahitya Sabha. Accommodates postgraduate MCA, Science, and Humanities scholars with extensive study halls and high-speed campus LAN.
              </p>

              <div className="grid grid-cols-2 gap-4 pt-4 border-t border-slate-700/80 text-xs">
                <div>
                  <span className="text-slate-400 block text-[11px]">Authorized Capacity</span>
                  <span className="text-lg font-bold font-mono text-amber-400 tabular-nums">180 Beds</span>
                </div>
                <div>
                  <span className="text-slate-400 block text-[11px]">Warden In-Charge</span>
                  <span className="font-semibold text-slate-200">Dr. Debasish Sharma</span>
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Grid of Residential Halls */}
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-6">
          {filteredHostels.map((hostel) => {
            const occupancyRate = Math.round(((hostel.current_occupancy || 0) / hostel.total_capacity) * 100);
            return (
              <div
                key={hostel.hostel_id}
                className="p-5 rounded-2xl border border-slate-200 hover:border-amber-500/40 bg-white hover:shadow-lg transition-all duration-300 flex flex-col justify-between"
              >
                <div>
                  <div className="flex items-center justify-between gap-2 mb-3">
                    <span className="text-[11px] font-mono font-bold text-slate-500 bg-slate-100 px-2 py-0.5 rounded">
                      {hostel.hostel_code}
                    </span>
                    <span
                      className={`text-[11px] font-semibold px-2 py-0.5 rounded ${
                        hostel.hostel_type === 'BOYS'
                          ? 'bg-blue-50 text-blue-700'
                          : 'bg-rose-50 text-rose-700'
                      }`}
                    >
                      {hostel.hostel_type === 'BOYS' ? "Boys' Hostel" : "Girls' Hostel"}
                    </span>
                  </div>

                  <h3 className="text-base font-bold text-slate-900 leading-snug mb-2">
                    {hostel.hostel_name}
                  </h3>
                  <p className="text-xs text-slate-600 line-clamp-2 mb-4">
                    {hostel.description}
                  </p>

                  <div className="flex items-center gap-1.5 text-xs text-slate-500 mb-4">
                    <MapPin className="w-3.5 h-3.5 text-amber-600 shrink-0" />
                    <span className="truncate">{hostel.address}</span>
                  </div>
                </div>

                <div className="pt-4 border-t border-slate-100 space-y-2">
                  <div className="flex items-center justify-between text-xs">
                    <span className="text-slate-500 flex items-center gap-1.5">
                      <Users className="w-3.5 h-3.5 text-slate-400" />
                      Occupancy:
                    </span>
                    <span className="font-mono font-semibold text-slate-900 tabular-nums">
                      {hostel.current_occupancy} / {hostel.total_capacity} ({occupancyRate}%)
                    </span>
                  </div>

                  {/* Occupancy bar */}
                  <div className="w-full h-1.5 bg-slate-100 rounded-full overflow-hidden">
                    <div
                      className="h-full bg-amber-500 rounded-full"
                      style={{ width: `${occupancyRate}%` }}
                    />
                  </div>

                  <div className="flex items-center justify-between text-[11px] text-slate-500 pt-1">
                    <span className="flex items-center gap-1">
                      <User className="w-3 h-3 text-slate-400" />
                      {hostel.warden_name}
                    </span>
                    <span className="text-emerald-700 font-semibold flex items-center gap-1">
                      <CheckCircle2 className="w-3 h-3 text-emerald-600" />
                      Active
                    </span>
                  </div>
                </div>
              </div>
            );
          })}
        </div>
      </div>
    </section>
  );
};
