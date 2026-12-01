import React, { useState } from 'react';
import { PortalId, RoleType, User } from '../../types/srms';
import { PORTALS } from '../../data/mockDatabase';
import { loginWithApi } from '../../services/apiBridge';
import { UniversityLogo } from '../common/UniversityLogo';
import {
  ArrowLeft,
  Lock,
  User as UserIcon,
  Eye,
  EyeOff,
  ShieldAlert,
  CheckCircle2,
  Sparkles,
  Info,
} from 'lucide-react';

interface PortalLoginProps {
  portalId: PortalId;
  onBackToPortals: () => void;
  onLoginSuccess: (user: User) => void;
}

export const PortalLogin: React.FC<PortalLoginProps> = ({
  portalId,
  onBackToPortals,
  onLoginSuccess,
}) => {
  const portal = PORTALS.find((p) => p.id === portalId) || PORTALS[0];

  const [username, setUsername] = useState(portal.defaultUser.username);
  const [password, setPassword] = useState('password123');
  const [showPassword, setShowPassword] = useState(false);
  const [rememberMe, setRememberMe] = useState(true);
  const [loading, setLoading] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [forgotModalOpen, setForgotModalOpen] = useState(false);

  // Distinct Portal Themes according to design guidelines
  const getThemeStyles = () => {
    switch (portalId) {
      case 'university-authority':
        return {
          bg: 'bg-gradient-to-b from-[#101C36] via-[#17152B] to-[#101C36]',
          card: 'bg-[#101C36]/90 border-amber-500/40 shadow-amber-500/10',
          accent: 'text-amber-400',
          btn: 'bg-amber-400 hover:bg-amber-300 text-[#101C36]',
        };
      case 'chief-warden':
        return {
          bg: 'bg-gradient-to-b from-[#0F172A] via-[#1E293B] to-[#0F172A]',
          card: 'bg-[#172554]/80 border-blue-400/40 shadow-blue-500/10',
          accent: 'text-blue-400',
          btn: 'bg-blue-600 hover:bg-blue-500 text-white',
        };
      case 'student':
        return {
          bg: 'bg-gradient-to-b from-slate-900 via-emerald-950/40 to-slate-900',
          card: 'bg-slate-900/90 border-emerald-500/40 shadow-emerald-500/10',
          accent: 'text-emerald-400',
          btn: 'bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold',
        };
      case 'security':
        return {
          bg: 'bg-black',
          card: 'bg-zinc-950 border-red-500/40 shadow-red-500/10 font-mono',
          accent: 'text-red-400',
          btn: 'bg-red-600 hover:bg-red-500 text-white',
        };
      case 'library':
        return {
          bg: 'bg-gradient-to-b from-slate-900 via-cyan-950/40 to-slate-900',
          card: 'bg-slate-900/90 border-cyan-500/40 shadow-cyan-500/10',
          accent: 'text-cyan-400',
          btn: 'bg-cyan-500 hover:bg-cyan-400 text-slate-950 font-bold',
        };
      case 'academic':
        return {
          bg: 'bg-gradient-to-b from-slate-900 via-indigo-950/40 to-slate-900',
          card: 'bg-slate-900/90 border-indigo-500/40 shadow-indigo-500/10',
          accent: 'text-indigo-400',
          btn: 'bg-indigo-600 hover:bg-indigo-500 text-white',
        };
      case 'system-administrator':
        return {
          bg: 'bg-[#090D16]',
          card: 'bg-[#0F172A] border-slate-700 shadow-slate-500/10 font-mono',
          accent: 'text-emerald-400',
          btn: 'bg-slate-100 hover:bg-white text-slate-900 font-bold',
        };
      default:
        return {
          bg: 'bg-[#101C36]',
          card: 'bg-[#17152B]/90 border-amber-500/30',
          accent: 'text-amber-400',
          btn: 'bg-amber-400 hover:bg-amber-300 text-[#101C36]',
        };
    }
  };

  const theme = getThemeStyles();

  const handleLogin = async (e: React.FormEvent) => {
    e.preventDefault();
    setErrorMessage('');

    if (!username.trim() || !password.trim()) {
      setErrorMessage('Please enter both username and password.');
      return;
    }

    setLoading(true);

    const normalizedUsername = username.trim();
    const normalizedPassword = password.trim();
    const isDemoCredential =
      normalizedUsername.toLowerCase() === portal.defaultUser.username.toLowerCase() &&
      normalizedPassword === 'password123';

    try {
      const apiResult = await loginWithApi(normalizedUsername, normalizedPassword, portal.id);

      if (apiResult.ok && apiResult.user) {
        onLoginSuccess(apiResult.user);
        return;
      }

      if (isDemoCredential) {
        const targetUser: User = {
          user_id: Date.now(),
          username: normalizedUsername,
          email: `${normalizedUsername}@dibru.ac.in`,
          is_active: true,
          role: portal.defaultUser.role,
          display_name: portal.defaultUser.name,
        };

        onLoginSuccess(targetUser);
        return;
      }

      setErrorMessage(apiResult.message || 'Invalid username or password for this portal.');
    } catch (error) {
      if (isDemoCredential) {
        const targetUser: User = {
          user_id: Date.now(),
          username: normalizedUsername,
          email: `${normalizedUsername}@dibru.ac.in`,
          is_active: true,
          role: portal.defaultUser.role,
          display_name: portal.defaultUser.name,
        };

        onLoginSuccess(targetUser);
        return;
      }

      setErrorMessage(error instanceof Error ? error.message : 'Unable to reach the SRMS backend.');
    } finally {
      setLoading(false);
    }
  };

  const handleFillDemo = () => {
    setUsername(portal.defaultUser.username);
    setPassword('password123');
    setErrorMessage('');
  };

  return (
    <div className={`min-h-screen ${theme.bg} text-white flex flex-col justify-between py-8 px-4 sm:px-6 lg:px-8 relative`}>
      {/* Background radial glow */}
      <div
        className="absolute top-1/3 left-1/2 -translate-x-1/2 -translate-y-1/2 w-[500px] h-[500px] rounded-full blur-3xl pointer-events-none opacity-20"
        style={{ backgroundColor: portal.accentColor }}
      />

      {/* Top Header */}
      <div className="max-w-6xl w-full mx-auto flex items-center justify-between pb-6 border-b border-slate-800/80">
        <button
          onClick={onBackToPortals}
          className="flex items-center gap-2 text-xs font-semibold text-slate-300 hover:text-white px-3 py-1.5 rounded-lg bg-slate-800/60 hover:bg-slate-800 border border-slate-700 transition-colors cursor-pointer"
        >
          <ArrowLeft className="w-4 h-4" />
          <span>Back to Portal Selection</span>
        </button>

        <UniversityLogo variant="dark" size="sm" />
      </div>

      {/* Central Login Card */}
      <div className="w-full max-w-md mx-auto my-auto relative z-10 pt-6">
        <div className={`p-7 sm:p-8 rounded-3xl border ${theme.card} shadow-2xl backdrop-blur-xl`}>
          {/* Portal Badge & Title */}
          <div className="text-center mb-6">
            <div className="inline-flex items-center gap-1.5 px-3 py-1 rounded-full text-[11px] font-mono font-semibold uppercase tracking-wider mb-3 bg-white/10 border border-white/10">
              <span className={`w-2 h-2 rounded-full`} style={{ backgroundColor: portal.accentColor }} />
              <span className={theme.accent}>{portal.category}</span>
            </div>
            <h2 className="text-2xl font-extrabold tracking-tight text-white">
              {portal.title}
            </h2>
            <p className="text-xs text-slate-400 mt-1.5 leading-relaxed">
              {portal.description}
            </p>
          </div>

          {/* Quick Demo Fill Shortcut */}
          <div className="mb-5 p-3 rounded-xl bg-slate-800/60 border border-slate-700/80 flex items-center justify-between gap-3">
            <div className="flex items-center gap-2 text-xs text-slate-300">
              <Sparkles className="w-4 h-4 text-amber-400 shrink-0" />
              <div>
                <span className="font-semibold text-white block">Pre-filled Demo Account</span>
                <span className="text-[11px] text-slate-400 font-mono">
                  {portal.defaultUser.name} ({portal.defaultUser.role})
                </span>
              </div>
            </div>
            <button
              type="button"
              onClick={handleFillDemo}
              className="text-xs font-semibold text-amber-400 hover:text-amber-300 bg-amber-400/10 hover:bg-amber-400/20 px-2.5 py-1.5 rounded-lg border border-amber-400/30 transition-colors cursor-pointer whitespace-nowrap shrink-0"
            >
              Fill Demo
            </button>
          </div>

          {/* Error Alert */}
          {errorMessage && (
            <div className="mb-5 p-3 rounded-xl bg-red-950/60 border border-red-500/50 flex items-start gap-2.5 text-xs text-red-200">
              <ShieldAlert className="w-4 h-4 text-red-400 shrink-0 mt-0.5" />
              <span>{errorMessage}</span>
            </div>
          )}

          {/* Login Form */}
          <form onSubmit={handleLogin} className="space-y-4">
            <div>
              <label className="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5 font-mono">
                Username or Official Email
              </label>
              <div className="relative">
                <UserIcon className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                  type="text"
                  required
                  value={username}
                  onChange={(e) => setUsername(e.target.value)}
                  placeholder="e.g. bibek.mca or vc.dibru"
                  className="w-full pl-10 pr-4 py-2.5 rounded-xl bg-slate-900/80 border border-slate-700 text-white placeholder-slate-500 text-sm focus:outline-none focus:border-amber-400 focus:ring-1 focus:ring-amber-400 transition-colors"
                />
              </div>
            </div>

            <div>
              <label className="block text-xs font-semibold uppercase tracking-wider text-slate-300 mb-1.5 font-mono">
                Password
              </label>
              <div className="relative">
                <Lock className="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" />
                <input
                  type={showPassword ? 'text' : 'password'}
                  required
                  value={password}
                  onChange={(e) => setPassword(e.target.value)}
                  placeholder="••••••••"
                  className="w-full pl-10 pr-10 py-2.5 rounded-xl bg-slate-900/80 border border-slate-700 text-white placeholder-slate-500 text-sm focus:outline-none focus:border-amber-400 focus:ring-1 focus:ring-amber-400 transition-colors"
                />
                <button
                  type="button"
                  onClick={() => setShowPassword(!showPassword)}
                  className="absolute right-3.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-200"
                  aria-label={showPassword ? 'Hide password' : 'Show password'}
                >
                  {showPassword ? <EyeOff className="w-4 h-4" /> : <Eye className="w-4 h-4" />}
                </button>
              </div>
            </div>

            <div className="flex items-center justify-between text-xs pt-1">
              <label className="flex items-center gap-2 cursor-pointer text-slate-300 select-none">
                <input
                  type="checkbox"
                  checked={rememberMe}
                  onChange={(e) => setRememberMe(e.target.checked)}
                  className="rounded border-slate-700 bg-slate-900 text-amber-500 focus:ring-amber-400"
                />
                <span>Remember Session</span>
              </label>

              <button
                type="button"
                onClick={() => setForgotModalOpen(true)}
                className="text-slate-400 hover:text-amber-400 transition-colors"
              >
                Forgot Password?
              </button>
            </div>

            <button
              type="submit"
              disabled={loading}
              className={`w-full py-3 rounded-xl text-xs font-bold uppercase tracking-wider transition-all duration-200 flex items-center justify-center gap-2 shadow-lg cursor-pointer mt-2 ${theme.btn} ${
                loading ? 'opacity-70 cursor-not-allowed' : 'active:scale-[0.98]'
              }`}
            >
              {loading ? (
                <>
                  <div className="w-4 h-4 border-2 border-current border-t-transparent rounded-full animate-spin" />
                  <span>Verifying Credentials...</span>
                </>
              ) : (
                <>
                  <CheckCircle2 className="w-4 h-4" />
                  <span>Sign In to {portal.title}</span>
                </>
              )}
            </button>
          </form>

          {/* Audit Notification */}
          <div className="mt-6 pt-4 border-t border-slate-800 text-center text-[10px] font-mono text-slate-500">
            Authorised for roles:{' '}
            <span className="text-slate-400">{portal.allowedRoles.join(', ')}</span>
          </div>
        </div>
      </div>

      {/* Footer Info */}
      <div className="text-center text-xs text-slate-500 pt-6">
        Dibrugarh University Student Residential Management System · Internal Secure Gateway
      </div>

      {/* Forgot Password Modal */}
      {forgotModalOpen && (
        <div className="fixed inset-0 z-50 bg-black/70 backdrop-blur-sm flex items-center justify-center p-4">
          <div className="bg-[#17152B] border border-amber-500/40 rounded-2xl max-w-sm w-full p-6 text-white shadow-2xl">
            <div className="w-10 h-10 rounded-xl bg-amber-400/20 text-amber-400 flex items-center justify-center mb-3">
              <Info className="w-5 h-5" />
            </div>
            <h3 className="text-base font-bold text-white mb-2">Password Reset Assistance</h3>
            <p className="text-xs text-slate-300 leading-relaxed mb-4">
              For security compliance with university residential regulations, password resets for <span className="text-amber-400 font-semibold">{portal.title}</span> must be authenticated via the University IT Cell or Warden Office with physical student ID verification.
            </p>
            <div className="text-xs text-slate-400 font-mono bg-slate-900 p-2.5 rounded-lg mb-5 border border-slate-800">
              Helpline: itcell@dibru.ac.in<br />
              Ext: 2370231 (Ext 108)
            </div>
            <button
              onClick={() => setForgotModalOpen(false)}
              className="w-full py-2.5 rounded-xl text-xs font-bold uppercase tracking-wider bg-amber-400 text-[#101C36] hover:bg-amber-300 transition-colors"
            >
              Understood
            </button>
          </div>
        </div>
      )}
    </div>
  );
};
