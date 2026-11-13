import React from 'react';

interface LogoProps {
  size?: 'sm' | 'md' | 'lg' | 'xl';
  showText?: boolean;
  variant?: 'light' | 'dark';
}

export const UniversityLogo: React.FC<LogoProps> = ({
  size = 'md',
  showText = true,
  variant = 'light',
}) => {
  const sizeClasses = {
    sm: 'w-8 h-8',
    md: 'w-11 h-11',
    lg: 'w-16 h-16',
    xl: 'w-24 h-24',
  };

  const isLight = variant === 'light';

  return (
    <div className="flex items-center gap-3">
      {/* Official Dibrugarh University Vector Crest Emblem */}
      <div className={`relative ${sizeClasses[size]} shrink-0 transition-transform duration-300 hover:scale-105`}>
        <svg
          viewBox="0 0 120 120"
          className="w-full h-full drop-shadow-md"
          fill="none"
          xmlns="http://www.w3.org/2000/svg"
        >
          {/* Outer Academic Gold Ring */}
          <circle cx="60" cy="60" r="58" fill="#101C36" stroke="#D9A441" strokeWidth="3" />
          <circle cx="60" cy="60" r="52" fill="none" stroke="#F2D99A" strokeWidth="1" strokeDasharray="2 2" />

          {/* Traditional Assamese Motif Ring Pattern */}
          <circle cx="60" cy="60" r="46" fill="#17152B" stroke="#D9A441" strokeWidth="1.5" />

          {/* Central Heraldic Shield */}
          <path
            d="M36 34 H84 V68 C84 84 60 96 60 96 C60 96 36 84 36 68 Z"
            fill="#273F73"
            stroke="#D9A441"
            strokeWidth="2"
          />

          {/* River Brahmaputra Waves in Upper Assam */}
          <path
            d="M40 70 Q50 65 60 70 T80 70"
            stroke="#67E8F9"
            strokeWidth="2"
            fill="none"
            strokeLinecap="round"
          />
          <path
            d="M42 76 Q51 72 60 76 T78 76"
            stroke="#38BDF8"
            strokeWidth="1.5"
            fill="none"
            strokeLinecap="round"
          />

          {/* Open Book of Universal Knowledge */}
          <path
            d="M45 52 C50 48 57 49 60 52 C63 49 70 48 75 52 V64 C70 60 63 61 60 64 C57 61 50 60 45 64 Z"
            fill="#F8FAFC"
            stroke="#D9A441"
            strokeWidth="1.2"
          />
          <line x1="60" y1="52" x2="60" y2="64" stroke="#101C36" strokeWidth="1" />

          {/* Torch of Enlightenment (Pradeep) */}
          <path
            d="M58 40 C56 36 60 32 60 30 C60 32 64 36 62 40 Z"
            fill="#F59E0B"
          />
          <circle cx="60" cy="36" r="2" fill="#FEF08A" />

          {/* Sunburst Rays of Wisdom */}
          <circle cx="60" cy="30" r="1.5" fill="#D9A441" />
          <line x1="60" y1="26" x2="60" y2="23" stroke="#D9A441" strokeWidth="1.5" />
          <line x1="53" y1="28" x2="51" y2="26" stroke="#D9A441" strokeWidth="1" />
          <line x1="67" y1="28" x2="69" y2="26" stroke="#D9A441" strokeWidth="1" />

          {/* Estd. 1965 Badge */}
          <rect x="42" y="86" width="36" height="10" rx="3" fill="#D9A441" />
          <text
            x="60"
            y="93.5"
            textAnchor="middle"
            fill="#101C36"
            fontSize="6.5"
            fontWeight="bold"
            letterSpacing="0.5"
            fontFamily="sans-serif"
          >
            ESTD. 1965
          </text>
        </svg>
      </div>

      {showText && (
        <div className="flex flex-col">
          <div className="flex items-center gap-2">
            <span
              className={`font-bold tracking-tight leading-none ${
                isLight ? 'text-slate-900' : 'text-white'
              } ${size === 'lg' ? 'text-xl' : size === 'sm' ? 'text-sm' : 'text-base'}`}
            >
              Dibrugarh University
            </span>
            <span className="text-[11px] font-semibold text-amber-500 uppercase tracking-widest border border-amber-500/30 px-1.5 py-0.5 rounded bg-amber-500/10">
              SRMS
            </span>
          </div>
          <span
            className={`text-[11px] tracking-wide leading-tight mt-0.5 ${
              isLight ? 'text-slate-500' : 'text-slate-400'
            }`}
          >
            Student Residential Management System · Assam, India
          </span>
        </div>
      )}
    </div>
  );
};
