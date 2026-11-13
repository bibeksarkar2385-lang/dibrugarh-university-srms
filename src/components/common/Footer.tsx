import React from 'react';
import { UniversityLogo } from './UniversityLogo';
import { Phone, Mail, MapPin, ExternalLink, ShieldCheck, Heart } from 'lucide-react';

interface FooterProps {
  onOpenPortals: () => void;
  onOpenApiDocs?: () => void;
}

export const Footer: React.FC<FooterProps> = ({ onOpenPortals, onOpenApiDocs }) => {
  return (
    <footer className="bg-[#101C36] text-slate-300 border-t border-slate-800">
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-14">
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-10">
          {/* Col 1: University Identity */}
          <div className="space-y-4">
            <UniversityLogo variant="dark" size="md" />
            <p className="text-xs text-slate-400 leading-relaxed">
              Dibrugarh University Student Residential Management System (SRMS). An enterprise digital ecosystem connecting 18 hostels, 3,400+ scholars, wardens, administration, and campus security.
            </p>
            <div className="pt-2 flex items-center gap-2 text-xs text-amber-400/90 font-mono">
              <ShieldCheck className="w-4 h-4 text-amber-400" />
              <span>Grounded in srms_schema.sql (42 Tables · 9 Views)</span>
            </div>
          </div>

          {/* Col 2: Residential Portals */}
          <div>
            <h4 className="text-xs font-bold uppercase tracking-wider text-amber-400 mb-4 font-mono">
              Authorised Portals
            </h4>
            <ul className="space-y-2 text-xs text-slate-400">
              <li>
                <button onClick={onOpenPortals} className="hover:text-amber-300 transition-colors cursor-pointer text-left">
                  University Administration Portal (VC & Registrar)
                </button>
              </li>
              <li>
                <button onClick={onOpenPortals} className="hover:text-amber-300 transition-colors cursor-pointer text-left">
                  Chief Warden Central Council
                </button>
              </li>
              <li>
                <button onClick={onOpenPortals} className="hover:text-amber-300 transition-colors cursor-pointer text-left">
                  Hostel Warden & Admin Workspace
                </button>
              </li>
              <li>
                <button onClick={onOpenPortals} className="hover:text-amber-300 transition-colors cursor-pointer text-left">
                  Student Residential Self-Service
                </button>
              </li>
              <li>
                <button onClick={onOpenPortals} className="hover:text-amber-300 transition-colors cursor-pointer text-left">
                  Parent Connect & Safety Portal
                </button>
              </li>
              <li>
                <button onClick={onOpenPortals} className="hover:text-amber-300 transition-colors cursor-pointer text-left">
                  Turnstile Security & Gate Control
                </button>
              </li>
              <li>
                <button onClick={onOpenPortals} className="hover:text-amber-300 transition-colors cursor-pointer text-left">
                  Lakshminath Bezbaroa Library Terminal
                </button>
              </li>
            </ul>
          </div>

          {/* Col 3: Academic Links & Official Info */}
          <div>
            <h4 className="text-xs font-bold uppercase tracking-wider text-amber-400 mb-4 font-mono">
              University Links
            </h4>
            <ul className="space-y-2 text-xs text-slate-400">
              <li>
                <a
                  href="https://www.dibru.ac.in"
                  target="_blank"
                  rel="noreferrer"
                  className="hover:text-amber-300 transition-colors inline-flex items-center gap-1.5"
                >
                  <span>Dibrugarh University Main Portal</span>
                  <ExternalLink className="w-3 h-3 text-slate-500" />
                </a>
              </li>
              <li>
                <a
                  href="https://www.dibru.ac.in/amenities-infrastructure/hostels"
                  target="_blank"
                  rel="noreferrer"
                  className="hover:text-amber-300 transition-colors inline-flex items-center gap-1.5"
                >
                  <span>Hostel Guidelines & Rules</span>
                  <ExternalLink className="w-3 h-3 text-slate-500" />
                </a>
              </li>
              <li>
                <a
                  href="https://www.dibru.ac.in/university-campus"
                  target="_blank"
                  rel="noreferrer"
                  className="hover:text-amber-300 transition-colors inline-flex items-center gap-1.5"
                >
                  <span>Campus Map & Facilities</span>
                  <ExternalLink className="w-3 h-3 text-slate-500" />
                </a>
              </li>
              {onOpenApiDocs && (
                <li>
                  <button
                    onClick={onOpenApiDocs}
                    className="hover:text-amber-300 transition-colors cursor-pointer text-left text-amber-400/80 font-medium"
                  >
                    PHP / MySQL Schema & API Documentation
                  </button>
                </li>
              )}
              <li className="pt-2 text-slate-400">
                <span className="font-semibold text-slate-300">Centre for Computer Science and Applications</span>
                <p className="text-[11px] text-slate-500 mt-0.5">MCA Major Project · Academic Year 2026</p>
              </li>
            </ul>
          </div>

          {/* Col 4: Campus Coordinates & Emergency */}
          <div>
            <h4 className="text-xs font-bold uppercase tracking-wider text-amber-400 mb-4 font-mono">
              Campus Contact & Help
            </h4>
            <div className="space-y-2.5 text-xs text-slate-400">
              <div className="flex items-start gap-2.5">
                <MapPin className="w-4 h-4 text-amber-400 shrink-0 mt-0.5" />
                <span>NH-37, Rajabheta, Dibrugarh, Assam 786004, India</span>
              </div>
              <div className="flex items-center gap-2.5">
                <Phone className="w-4 h-4 text-amber-400 shrink-0" />
                <span>+91 373 2370231 (Hostel Office)</span>
              </div>
              <div className="flex items-center gap-2.5">
                <Mail className="w-4 h-4 text-amber-400 shrink-0" />
                <span>srms@dibru.ac.in / chiefwarden@dibru.ac.in</span>
              </div>
              <div className="p-3 bg-red-950/40 border border-red-900/60 rounded-lg mt-3">
                <div className="text-[11px] font-bold text-red-400 uppercase tracking-wide">
                  24/7 Security & Anti-Ragging Cell
                </div>
                <div className="text-xs text-slate-300 font-mono mt-0.5">
                  1800-180-5522 · Guard Desk: Ext 404
                </div>
              </div>
            </div>
          </div>
        </div>

        {/* Bottom Bar */}
        <div className="mt-12 pt-6 border-t border-slate-800/80 flex flex-col sm:flex-row items-center justify-between gap-4 text-xs text-slate-500">
          <div>
            © {new Date().getFullYear()} Dibrugarh University, Assam. All Rights Reserved. Student Residential Management System (SRMS).
          </div>
          <div className="flex items-center gap-4 text-[11px]">
            <span>MCA Major Project</span>
            <span>·</span>
            <span>PHP & MySQL Architecture</span>
            <span>·</span>
            <span>Govt. of Assam State University</span>
          </div>
        </div>
      </div>
    </footer>
  );
};
