import React from 'react';
import { ArrowRight, Shield, Building2, Users, BookOpen, Clock, ChevronDown } from 'lucide-react';

interface HeroSectionProps {
  onOpenPortals: () => void;
  onExplore: () => void;
}

export const HeroSection: React.FC<HeroSectionProps> = ({ onOpenPortals, onExplore }) => {
  return (
    <section id="hero" className="relative min-h-screen flex items-center justify-center overflow-hidden pt-20 pb-16">
      {/* Authentic Dibrugarh University Main Entrance Photograph as Backdrop */}
      <div className="absolute inset-0 z-0">
        <img
          src="/assets/images/university/du_main_gate.jpg"
          alt="Dibrugarh University Main Entrance Gate, Assam"
          className="w-full h-full object-cover object-center scale-105 transition-transform duration-1000 ease-out"
          referrerPolicy="no-referrer"
        />
        {/* Cinematic Dual Gradient Scrim (Apple & Railway inspired) */}
        <div className="absolute inset-0 bg-gradient-to-t from-[#101C36] via-[#101C36]/80 to-[#101C36]/60 backdrop-blur-[1px]" />
        {/* Ambient Academic Gold lighting overlay */}
        <div className="absolute inset-0 bg-[radial-gradient(ellipse_at_top,_var(--tw-gradient-stops))] from-amber-500/15 via-transparent to-transparent pointer-events-none" />
      </div>

      {/* Hero Content */}
      <div className="relative z-10 max-w-5xl mx-auto px-4 sm:px-6 lg:px-8 text-center flex flex-col items-center">
        {/* Institutional Trust Kicker (Natural typography, no pseudo-pill) */}
        <div className="inline-flex items-center gap-2 text-xs font-semibold tracking-widest uppercase text-amber-400 mb-6 drop-shadow">
          <span>Dibrugarh University</span>
          <span className="text-amber-400/40" aria-hidden="true">·</span>
          <span>Estd. 1965</span>
          <span className="text-amber-400/40" aria-hidden="true">·</span>
          <span>Assam, India</span>
        </div>

        {/* Cinematic Main Headline */}
        <h1 className="text-4xl sm:text-5xl md:text-6xl lg:text-7xl font-extrabold tracking-tight text-white leading-[1.08] max-w-4xl drop-shadow-md">
          One University.{' '}
          <span className="bg-gradient-to-r from-amber-200 via-amber-400 to-amber-500 bg-clip-text text-transparent">
            One Connected
          </span>{' '}
          Residential Ecosystem.
        </h1>

        {/* Supporting Text */}
        <p className="mt-6 text-base sm:text-lg md:text-xl text-slate-200/90 max-w-2xl font-normal leading-relaxed drop-shadow">
          An intelligent residential management platform connecting students, hostels, university administration and campus services through one secure digital ecosystem.
        </p>

        {/* Action Buttons */}
        <div className="mt-9 flex flex-col sm:flex-row items-center gap-4 w-full sm:w-auto">
          <button
            onClick={onOpenPortals}
            className="w-full sm:w-auto flex items-center justify-center gap-2.5 px-8 py-3.5 rounded-xl text-sm font-bold uppercase tracking-wider text-[#101C36] bg-gradient-to-r from-amber-300 via-amber-400 to-amber-500 hover:from-amber-200 hover:to-amber-400 transition-all shadow-2xl hover:shadow-amber-400/30 transform hover:-translate-y-0.5 active:translate-y-0 cursor-pointer"
          >
            <Shield className="w-4 h-4 text-[#101C36]" />
            <span>Access Portal</span>
            <ArrowRight className="w-4 h-4 text-[#101C36]" />
          </button>

          <button
            onClick={onExplore}
            className="w-full sm:w-auto flex items-center justify-center gap-2 px-7 py-3.5 rounded-xl text-sm font-semibold text-slate-100 bg-white/10 hover:bg-white/15 border border-white/20 hover:border-amber-400/40 backdrop-blur-md transition-all cursor-pointer"
          >
            <span>Explore SRMS Architecture</span>
          </button>
        </div>

        {/* Key Statistics Strip (Tabular Numerals & High Scannability) */}
        <div className="mt-14 w-full max-w-4xl grid grid-cols-2 md:grid-cols-4 gap-3 sm:gap-4 p-4 sm:p-5 rounded-2xl bg-[#17152B]/75 border border-amber-500/20 backdrop-blur-md shadow-2xl">
          <div className="flex flex-col items-center justify-center p-3 text-center">
            <div className="flex items-center gap-1.5 text-amber-400 mb-1">
              <Building2 className="w-4 h-4" />
              <span className="text-xl sm:text-2xl font-extrabold font-mono text-white tabular-nums">18</span>
            </div>
            <span className="text-xs text-slate-300 font-medium">Residential Hostels</span>
            <span className="text-[10px] text-slate-400">Boys & Girls Halls</span>
          </div>

          <div className="flex flex-col items-center justify-center p-3 text-center border-l border-slate-700/60">
            <div className="flex items-center gap-1.5 text-amber-400 mb-1">
              <Users className="w-4 h-4" />
              <span className="text-xl sm:text-2xl font-extrabold font-mono text-white tabular-nums">3,400+</span>
            </div>
            <span className="text-xs text-slate-300 font-medium">Boarders & Scholars</span>
            <span className="text-[10px] text-slate-400">Active Resident Roster</span>
          </div>

          <div className="flex flex-col items-center justify-center p-3 text-center border-l md:border-l border-slate-700/60">
            <div className="flex items-center gap-1.5 text-amber-400 mb-1">
              <BookOpen className="w-4 h-4" />
              <span className="text-xl sm:text-2xl font-extrabold font-mono text-white tabular-nums">34</span>
            </div>
            <span className="text-xs text-slate-300 font-medium">Academic Depts</span>
            <span className="text-[10px] text-slate-400">CCSA, DUIET, Arts, Sci</span>
          </div>

          <div className="flex flex-col items-center justify-center p-3 text-center border-l border-slate-700/60">
            <div className="flex items-center gap-1.5 text-amber-400 mb-1">
              <Clock className="w-4 h-4" />
              <span className="text-xl sm:text-2xl font-extrabold font-mono text-white tabular-nums">24/7</span>
            </div>
            <span className="text-xs text-slate-300 font-medium">Turnstile Security</span>
            <span className="text-[10px] text-slate-400">Live Gate Tracking</span>
          </div>
        </div>

        {/* Scroll Cue Indicator */}
        <button
          onClick={onExplore}
          className="mt-10 text-slate-400 hover:text-amber-400 transition-colors flex flex-col items-center gap-1 cursor-pointer animate-bounce"
          aria-label="Scroll to learn more"
        >
          <span className="text-[11px] font-mono tracking-wider uppercase">Scroll to Discover</span>
          <ChevronDown className="w-4 h-4" />
        </button>
      </div>
    </section>
  );
};
