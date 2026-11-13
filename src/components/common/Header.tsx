import React, { useState, useEffect } from 'react';
import { UniversityLogo } from './UniversityLogo';
import { Menu, X, Shield, ArrowRight, Code } from 'lucide-react';

interface HeaderProps {
  onOpenPortals: () => void;
  onOpenApiDocs?: () => void;
  activeSection?: string;
}

export const Header: React.FC<HeaderProps> = ({
  onOpenPortals,
  onOpenApiDocs,
  activeSection = 'home',
}) => {
  const [isScrolled, setIsScrolled] = useState(false);
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);

  useEffect(() => {
    const handleScroll = () => {
      setIsScrolled(window.scrollY > 20);
    };
    window.addEventListener('scroll', handleScroll);
    return () => window.removeEventListener('scroll', handleScroll);
  }, []);

  const scrollTo = (id: string) => {
    setMobileMenuOpen(false);
    const element = document.getElementById(id);
    if (element) {
      element.scrollIntoView({ behavior: 'smooth' });
    }
  };

  return (
    <header
      className={`fixed top-0 left-0 right-0 z-50 transition-all duration-300 ${
        isScrolled
          ? 'bg-[#101C36]/90 backdrop-blur-md border-b border-amber-500/20 py-3 shadow-xl'
          : 'bg-gradient-to-b from-[#101C36]/90 to-transparent py-5'
      }`}
    >
      <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 flex items-center justify-between gap-8">
        {/* Zone 1: Single element brand wordmark */}
        <div className="shrink-0 cursor-pointer" onClick={() => scrollTo('hero')}>
          <UniversityLogo variant="dark" size="md" />
        </div>

        {/* Zone 2: 4-5 clean single-line nav links */}
        <nav className="hidden lg:flex items-center gap-5 xl:gap-6 text-sm font-medium text-slate-300">
          <button
            onClick={() => scrollTo('about')}
            className="hover:text-amber-400 transition-colors whitespace-nowrap shrink-0 text-left cursor-pointer"
          >
            About SRMS
          </button>
          <button
            onClick={() => scrollTo('features')}
            className="hover:text-amber-400 transition-colors whitespace-nowrap shrink-0 text-left cursor-pointer"
          >
            Platform Features
          </button>
          <button
            onClick={() => scrollTo('hostels')}
            className="hover:text-amber-400 transition-colors whitespace-nowrap shrink-0 text-left cursor-pointer"
          >
            Residential Halls
          </button>
          <button
            onClick={() => scrollTo('ecosystem')}
            className="hover:text-amber-400 transition-colors whitespace-nowrap shrink-0 text-left cursor-pointer"
          >
            Campus Ecosystem
          </button>
          {onOpenApiDocs && (
            <button
              onClick={onOpenApiDocs}
              className="flex items-center gap-1.5 text-xs text-amber-400/90 hover:text-amber-300 transition-colors bg-amber-400/10 px-2.5 py-1 rounded border border-amber-400/20 cursor-pointer whitespace-nowrap shrink-0"
              title="Inspect PHP JSON REST Endpoints & MySQL Schema"
            >
              <Code className="w-3.5 h-3.5" />
              <span>PHP / MySQL API</span>
            </button>
          )}
        </nav>

        {/* Zone 3: 1 primary action */}
        <div className="hidden sm:flex items-center gap-2 shrink-0">
          <button
            onClick={onOpenPortals}
            className="flex items-center gap-1.5 px-4 py-2 rounded-lg text-xs font-semibold uppercase tracking-wider text-[#101C36] bg-amber-400 hover:bg-amber-300 transition-all shadow-lg hover:shadow-amber-400/25 active:scale-95 cursor-pointer whitespace-nowrap shrink-0"
          >
            <Shield className="w-3.5 h-3.5 text-[#101C36]" />
            <span>Login to Portal</span>
            <ArrowRight className="w-3.5 h-3.5 ml-0.5" />
          </button>
        </div>

        {/* Mobile menu button */}
        <div className="flex lg:hidden items-center gap-2">
          <button
            onClick={onOpenPortals}
            className="px-3 py-1.5 rounded text-xs font-semibold text-[#101C36] bg-amber-400 hover:bg-amber-300"
          >
            Portals
          </button>
          <button
            onClick={() => setMobileMenuOpen(!mobileMenuOpen)}
            className="p-2 text-slate-300 hover:text-white rounded-lg focus:outline-none"
            aria-label="Toggle Navigation Menu"
          >
            {mobileMenuOpen ? <X className="w-6 h-6" /> : <Menu className="w-6 h-6" />}
          </button>
        </div>
      </div>

      {/* Mobile drawer */}
      {mobileMenuOpen && (
        <div className="lg:hidden bg-[#101C36] border-b border-amber-500/20 px-6 py-5 space-y-4">
          <button
            onClick={() => scrollTo('about')}
            className="block w-full text-left py-2 text-base font-medium text-slate-200 hover:text-amber-400"
          >
            About SRMS
          </button>
          <button
            onClick={() => scrollTo('features')}
            className="block w-full text-left py-2 text-base font-medium text-slate-200 hover:text-amber-400"
          >
            Platform Features
          </button>
          <button
            onClick={() => scrollTo('hostels')}
            className="block w-full text-left py-2 text-base font-medium text-slate-200 hover:text-amber-400"
          >
            Residential Halls
          </button>
          <button
            onClick={() => scrollTo('ecosystem')}
            className="block w-full text-left py-2 text-base font-medium text-slate-200 hover:text-amber-400"
          >
            Campus Ecosystem
          </button>
          {onOpenApiDocs && (
            <button
              onClick={() => {
                setMobileMenuOpen(false);
                onOpenApiDocs();
              }}
              className="flex items-center gap-2 py-2 text-sm text-amber-400"
            >
              <Code className="w-4 h-4" />
              <span>PHP / MySQL API Inspector</span>
            </button>
          )}
          <button
            onClick={() => {
              setMobileMenuOpen(false);
              onOpenPortals();
            }}
            className="w-full mt-3 py-3 rounded-lg text-sm font-semibold uppercase tracking-wider text-[#101C36] bg-amber-400 hover:bg-amber-300 flex items-center justify-center gap-2"
          >
            <Shield className="w-4 h-4" />
            <span>Select Access Portal</span>
          </button>
        </div>
      )}
    </header>
  );
};
