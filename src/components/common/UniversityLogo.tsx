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
  const isLight = variant === 'light';
  const textSize = {
    sm: 'text-sm',
    md: 'text-base',
    lg: 'text-xl',
    xl: 'text-2xl',
  };

  return (
    <div className="flex items-center gap-3">
      {showText && (
        <div className="flex min-w-0 flex-col">
          <div className="flex flex-wrap items-center gap-x-2 gap-y-1">
            <span className={`font-bold tracking-tight leading-none ${isLight ? 'text-slate-900' : 'text-white'} ${textSize[size]}`}>
              Dibrugarh University
            </span>
            <span className="text-[10px] font-semibold text-blue-600 uppercase tracking-widest border border-blue-500/25 px-1.5 py-0.5 rounded bg-blue-500/10">
              SRMS
            </span>
          </div>
          <span className={`text-[11px] tracking-wide leading-tight mt-1 ${isLight ? 'text-slate-500' : 'text-slate-400'}`}>
            Student Residential Management System
          </span>
        </div>
      )}
    </div>
  );
};
