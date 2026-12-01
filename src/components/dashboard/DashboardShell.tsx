import React, { useState } from 'react';
import { User, RoleType } from '../../types/srms';
import { UniversityLogo } from '../common/UniversityLogo';
import {
  LayoutDashboard,
  Building2,
  Users,
  BedDouble,
  ClipboardList,
  CalendarCheck,
  AlertCircle,
  CreditCard,
  DoorOpen,
  BookOpen,
  ShieldAlert,
  Bell,
  Search,
  LogOut,
  ChevronDown,
  Menu,
  X,
  FileText,
  GraduationCap,
  Sparkles,
  HeartHandshake,
  Terminal,
  Code,
} from 'lucide-react';

interface DashboardShellProps {
  currentUser: User;
  onLogout: () => void;
  onSwitchRole: (newRole: RoleType) => void;
  activeTab: string;
  onSelectTab: (tabId: string) => void;
  onOpenApiDocs?: () => void;
  children: React.ReactNode;
}

interface NavItem {
  id: string;
  label: string;
  icon: React.ComponentType<{ className?: string }>;
  badge?: string | number;
  roles?: RoleType[]; // If undefined, available to all
}

const ALL_NAV_ITEMS: NavItem[] = [
  { id: 'dashboard', label: 'Overview Dashboard', icon: LayoutDashboard },
  {
    id: 'students',
    label: 'Student Directory',
    icon: Users,
    roles: ['VICE_CHANCELLOR', 'REGISTRAR', 'CHIEF_WARDEN', 'WARDEN', 'HOSTEL_ADMIN', 'PREFECT', 'SYSTEM_ADMIN'],
  },
  {
    id: 'hostels',
    label: 'Hostels & Rooms',
    icon: Building2,
    roles: ['VICE_CHANCELLOR', 'REGISTRAR', 'CHIEF_WARDEN', 'WARDEN', 'HOSTEL_ADMIN', 'PREFECT', 'FLOOR_SECRETARY', 'SYSTEM_ADMIN'],
  },
  {
    id: 'applications',
    label: 'Hostel Applications',
    icon: ClipboardList,
    roles: ['REGISTRAR', 'CHIEF_WARDEN', 'WARDEN', 'HOSTEL_ADMIN', 'SYSTEM_ADMIN'],
  },
  {
    id: 'allocations',
    label: 'Room Allocations',
    icon: BedDouble,
    roles: ['CHIEF_WARDEN', 'WARDEN', 'HOSTEL_ADMIN', 'SYSTEM_ADMIN'],
  },
  {
    id: 'attendance',
    label: 'Hostel Attendance',
    icon: CalendarCheck,
    roles: ['CHIEF_WARDEN', 'WARDEN', 'HOSTEL_ADMIN', 'PREFECT', 'FLOOR_SECRETARY', 'SYSTEM_ADMIN'],
  },
  {
    id: 'academics',
    label: 'Academics & NC/DC',
    icon: GraduationCap,
    roles: ['VICE_CHANCELLOR', 'REGISTRAR', 'FACULTY', 'HOD', 'STUDENT', 'PARENT', 'SYSTEM_ADMIN'],
  },
  {
    id: 'fees',
    label: 'Fees & Payments',
    icon: CreditCard,
    roles: ['VICE_CHANCELLOR', 'REGISTRAR', 'CHIEF_WARDEN', 'HOSTEL_ADMIN', 'STUDENT', 'PARENT', 'SYSTEM_ADMIN'],
  },
  {
    id: 'complaints',
    label: 'Complaints Desk',
    icon: AlertCircle,
    roles: ['CHIEF_WARDEN', 'WARDEN', 'HOSTEL_ADMIN', 'PREFECT', 'FLOOR_SECRETARY', 'STUDENT', 'SYSTEM_ADMIN'],
  },
  {
    id: 'leave',
    label: 'Leave Management',
    icon: FileText,
    roles: ['CHIEF_WARDEN', 'WARDEN', 'PREFECT', 'STUDENT', 'PARENT', 'SYSTEM_ADMIN'],
  },
  {
    id: 'security',
    label: 'Gate & Perimeter',
    icon: DoorOpen,
    roles: ['CHIEF_WARDEN', 'WARDEN', 'SECURITY_GUARD', 'SYSTEM_ADMIN'],
  },
  {
    id: 'library',
    label: 'Library Study Logs',
    icon: BookOpen,
    roles: ['VICE_CHANCELLOR', 'CHIEF_WARDEN', 'LIBRARY_STAFF', 'STUDENT', 'SYSTEM_ADMIN'],
  },
  {
    id: 'notices',
    label: 'Circulars & Audit Logs',
    icon: ShieldAlert,
    roles: ['VICE_CHANCELLOR', 'REGISTRAR', 'CHIEF_WARDEN', 'WARDEN', 'SYSTEM_ADMIN'],
  },
];

const ALL_ROLES: { role: RoleType; label: string; badge: string }[] = [
  { role: 'CHIEF_WARDEN', label: 'Chief Warden', badge: 'Flagship Council' },
  { role: 'VICE_CHANCELLOR', label: 'Vice-Chancellor', badge: 'Executive' },
  { role: 'REGISTRAR', label: 'Registrar', badge: 'Administration' },
  { role: 'WARDEN', label: 'Hostel Warden', badge: 'Hall Admin' },
  { role: 'HOSTEL_ADMIN', label: 'Hostel Administrator', badge: 'Operations' },
  { role: 'PREFECT', label: 'Hostel Prefect', badge: 'Student Lead' },
  { role: 'FLOOR_SECRETARY', label: 'Floor Secretary', badge: 'Floor Rep' },
  { role: 'STUDENT', label: 'Student', badge: 'Self-Service' },
  { role: 'PARENT', label: 'Parent (Guardian)', badge: 'Family Link' },
  { role: 'SECURITY_GUARD', label: 'Security Guard', badge: 'Gate Post' },
  { role: 'LIBRARY_STAFF', label: 'Library Staff', badge: 'Central Library' },
  { role: 'FACULTY', label: 'Faculty Member', badge: 'Academic' },
  { role: 'HOD', label: 'Head of Department', badge: 'Department' },
  { role: 'SYSTEM_ADMIN', label: 'System Administrator', badge: 'IT Cell' },
];

export const DashboardShell: React.FC<DashboardShellProps> = ({
  currentUser,
  onLogout,
  onSwitchRole,
  activeTab,
  onSelectTab,
  onOpenApiDocs,
  children,
}) => {
  const [sidebarOpen, setSidebarOpen] = useState(true);
  const [mobileMenuOpen, setMobileMenuOpen] = useState(false);
  const [roleDropdownOpen, setRoleDropdownOpen] = useState(false);
  const [notificationOpen, setNotificationOpen] = useState(false);
  const [searchQuery, setSearchQuery] = useState('');

  // Filter navigation items accessible to current role
  const accessibleNavItems = ALL_NAV_ITEMS.filter((item) => {
    if (!item.roles) return true;
    return item.roles.includes(currentUser.role);
  });
  const activePage = accessibleNavItems.find((item) => item.id === activeTab)?.label ?? 'Dashboard';

  return (
    <div className="min-h-screen bg-du-bg text-slate-900 flex flex-col font-sans">
      {/* Top Application Bar */}
      <header className="sticky top-0 z-40 bg-white text-slate-900 border-b border-slate-200 shadow-sm">
        <div className="px-4 sm:px-6 lg:px-8 py-3 flex items-center justify-between gap-4">
          {/* Left: Mobile Toggle & Wordmark */}
          <div className="flex items-center gap-3">
            <button
              onClick={() => {
                if (window.innerWidth < 1024) {
                  setMobileMenuOpen(!mobileMenuOpen);
                } else {
                  setSidebarOpen(!sidebarOpen);
                }
              }}
              className="p-2 text-slate-500 hover:text-du-navy rounded-xl hover:bg-slate-100 transition-colors cursor-pointer"
              aria-label="Toggle Navigation Sidebar"
            >
              <Menu className="w-5 h-5" />
            </button>

            <div className="cursor-pointer" onClick={() => onSelectTab('dashboard')}>
              <UniversityLogo variant="light" size="sm" />
            </div>
          </div>

          {/* Center: Global Search Bar */}
          <div className="hidden md:flex items-center flex-1 max-w-md mx-6">
            <div className="relative w-full">
              <Search className="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" />
              <input
                type="text"
                placeholder="Search students, hostels, rooms..."
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
                className="w-full pl-9 pr-4 py-2 rounded-xl bg-slate-50 border border-slate-200 text-sm text-slate-800 placeholder-slate-400 focus:outline-none focus:border-du-blue focus:ring-2 focus:ring-blue-100 transition-colors"
              />
            </div>
          </div>

          {/* Right Controls: Fast Role Switcher, Notifications, API Docs, User Profile */}
          <div className="flex items-center gap-2 sm:gap-3">
            {/* Quick Fast Persona Switcher (Crucial for evaluation!) */}
            <div className="relative">
              <button
                onClick={() => setRoleDropdownOpen(!roleDropdownOpen)}
                className="flex items-center gap-1.5 px-2.5 py-2 rounded-xl bg-blue-50 hover:bg-blue-100 border border-blue-100 text-blue-700 text-xs font-semibold cursor-pointer transition-colors"
                title="Switch between the 14 persona roles"
              >
                <Sparkles className="w-3.5 h-3.5 text-blue-600" />
                <span className="hidden sm:inline">Role:</span>
                <span className="font-bold text-du-navy max-w-[120px] truncate">
                  {currentUser.role.replace(/_/g, ' ')}
                </span>
                <ChevronDown className="w-3.5 h-3.5 text-blue-600" />
              </button>

              {roleDropdownOpen && (
                <div className="absolute right-0 mt-2 w-72 max-h-96 overflow-y-auto rounded-xl bg-white border border-slate-200 shadow-2xl p-2 z-50">
                  <div className="px-3 py-1.5 text-[10px] font-mono uppercase tracking-wider text-blue-700 font-bold border-b border-slate-100">
                    Switch Active Persona (14 Roles)
                  </div>
                  <div className="space-y-1 mt-1">
                    {ALL_ROLES.map((r) => (
                      <button
                        key={r.role}
                        onClick={() => {
                          onSwitchRole(r.role);
                          setRoleDropdownOpen(false);
                        }}
                        className={`w-full text-left px-3 py-2 rounded-lg text-xs flex items-center justify-between transition-colors ${
                          currentUser.role === r.role
                            ? 'bg-blue-50 text-blue-700 font-bold border border-blue-100'
                            : 'text-slate-600 hover:bg-slate-50'
                        }`}
                      >
                        <div>
                          <div className="font-medium text-slate-900">{r.label}</div>
                          <div className="text-[10px] text-slate-400 font-mono">{r.role}</div>
                        </div>
                        <span className="text-[9px] px-1.5 py-0.5 rounded bg-slate-100 text-slate-500">
                          {r.badge}
                        </span>
                      </button>
                    ))}
                  </div>
                </div>
              )}
            </div>

            {/* PHP/MySQL API Inspector Modal Trigger */}
            {onOpenApiDocs && (
              <button
                onClick={onOpenApiDocs}
                className="hidden xl:flex items-center gap-1 px-2.5 py-2 rounded-xl bg-white text-slate-600 hover:text-du-navy border border-slate-200 text-xs font-mono transition-colors"
                title="View PHP JSON endpoints and SQL schema"
              >
                <Code className="w-3.5 h-3.5 text-blue-600" />
                <span>API Specs</span>
              </button>
            )}

            {/* Notifications Button */}
            <div className="relative">
              <button
                onClick={() => setNotificationOpen(!notificationOpen)}
                className="p-2 text-slate-500 hover:text-du-navy rounded-xl hover:bg-slate-100 transition-colors relative cursor-pointer"
                aria-label="View Notifications"
              >
                <Bell className="w-4 h-4" />
              </button>

              {notificationOpen && (
                <div className="absolute right-0 mt-2 w-72 rounded-xl bg-white text-slate-900 border border-slate-200 shadow-2xl p-4 z-50">
                  <h4 className="text-sm font-semibold text-slate-900">Notifications</h4>
                  <p className="mt-2 text-xs leading-relaxed text-slate-500">
                    Notification records are not yet connected to a persistent API.
                  </p>
                  <div className="mt-3 pt-2 border-t border-slate-100 text-center">
                    <button
                      onClick={() => {
                        onSelectTab('notices');
                        setNotificationOpen(false);
                      }}
                      className="text-xs font-semibold text-blue-700 hover:text-blue-800"
                    >
                      View All University Circulars →
                    </button>
                  </div>
                </div>
              )}
            </div>

            {/* Logout Button */}
            <button
              onClick={onLogout}
              className="p-2 text-slate-500 hover:text-red-700 hover:bg-red-50 rounded-xl transition-colors cursor-pointer"
              title="Sign Out to Portal Selection"
            >
              <LogOut className="w-4 h-4" />
            </button>
          </div>
        </div>
      </header>

      {/* Main Workspace Body */}
      <div className="flex-1 flex overflow-hidden">
        {/* Desktop Collapsible Sidebar */}
        <aside
          className={`hidden lg:flex flex-col bg-du-navy text-white border-r border-slate-800 transition-all duration-300 ${
            sidebarOpen ? 'w-64' : 'w-20'
          }`}
        >
          {/* User profile capsule in sidebar */}
          <div className="p-4 border-b border-white/10 flex items-center gap-3">
            <div className="w-10 h-10 rounded-xl bg-white/10 text-white font-bold flex items-center justify-center shrink-0">
              {currentUser.display_name.charAt(0)}
            </div>
            {sidebarOpen && (
              <div className="min-w-0 flex-1">
                <div className="text-xs font-bold text-white truncate">
                  {currentUser.display_name}
                </div>
                <div className="text-[10px] font-mono text-blue-200 font-semibold truncate">
                  {currentUser.role.replace(/_/g, ' ')}
                </div>
              </div>
            )}
          </div>

          {/* Navigation Links */}
          <nav className="flex-1 overflow-y-auto p-3 space-y-1">
            {accessibleNavItems.map((item) => {
              const Icon = item.icon;
              const isActive = activeTab === item.id;
              return (
                <button
                  key={item.id}
                  onClick={() => onSelectTab(item.id)}
                  className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-semibold transition-all duration-200 cursor-pointer ${
                    isActive
                      ? 'bg-blue-600 text-white shadow-sm'
                      : 'text-slate-300 hover:text-white hover:bg-white/10'
                  }`}
                  title={item.label}
                >
                  <Icon className={`w-4 h-4 shrink-0 ${isActive ? 'text-white' : 'text-slate-400'}`} />
                  {sidebarOpen && (
                    <span className="flex-1 text-left truncate">{item.label}</span>
                  )}
                  {sidebarOpen && item.badge && (
                    <span className="text-[10px] px-1.5 py-0.5 rounded font-mono font-bold bg-white/10 text-blue-100">
                      {item.badge}
                    </span>
                  )}
                </button>
              );
            })}
          </nav>

          {/* Sidebar Footer Information */}
          {sidebarOpen && (
            <div className="p-3 border-t border-white/10 text-[10px] text-slate-300 font-mono">
              <div>Dibrugarh University</div>
              <div className="text-slate-400">Student Residential Management</div>
            </div>
          )}
        </aside>

        {/* Mobile Navigation Drawer */}
        {mobileMenuOpen && (
          <div className="lg:hidden fixed inset-0 z-50 bg-black/60 backdrop-blur-sm flex">
            <div className="w-72 bg-du-navy text-white h-full p-4 flex flex-col shadow-2xl">
              <div className="flex items-center justify-between pb-4 border-b border-slate-200">
                <UniversityLogo variant="dark" size="sm" />
                <button
                  onClick={() => setMobileMenuOpen(false)}
                  className="p-1 text-slate-300 hover:text-white"
                >
                  <X className="w-5 h-5" />
                </button>
              </div>

              <div className="py-3 border-b border-white/10 flex items-center gap-3">
                <div className="w-9 h-9 rounded-lg bg-white/10 text-white font-bold flex items-center justify-center shrink-0">
                  {currentUser.display_name.charAt(0)}
                </div>
                <div className="truncate">
                  <div className="text-xs font-bold text-white">{currentUser.display_name}</div>
                  <div className="text-[10px] font-mono text-blue-200">{currentUser.role}</div>
                </div>
              </div>

              <nav className="flex-1 overflow-y-auto py-3 space-y-1">
                {accessibleNavItems.map((item) => {
                  const Icon = item.icon;
                  const isActive = activeTab === item.id;
                  return (
                    <button
                      key={item.id}
                      onClick={() => {
                        onSelectTab(item.id);
                        setMobileMenuOpen(false);
                      }}
                      className={`w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-xs font-semibold ${
                        isActive
                          ? 'bg-blue-600 text-white'
                          : 'text-slate-300 hover:bg-white/10'
                      }`}
                    >
                      <Icon className={`w-4 h-4 ${isActive ? 'text-white' : 'text-slate-400'}`} />
                      <span className="flex-1 text-left">{item.label}</span>
                      {item.badge && (
                        <span className="text-[10px] px-1.5 py-0.5 rounded bg-white/10 text-blue-100">
                          {item.badge}
                        </span>
                      )}
                    </button>
                  );
                })}
              </nav>

              <div className="pt-3 border-t border-white/10">
                <button
                  onClick={onLogout}
                  className="w-full py-2.5 rounded-lg text-xs font-bold text-white bg-red-600 hover:bg-red-500 flex items-center justify-center gap-2"
                >
                  <LogOut className="w-4 h-4" />
                  <span>Log Out to Portals</span>
                </button>
              </div>
            </div>
          </div>
        )}

        {/* Primary Main Content Viewport */}
        <main className="flex-1 overflow-y-auto p-4 sm:p-6 lg:p-8 bg-du-bg">
          {/* Breadcrumb strip */}
          <div className="mb-6 border-b border-slate-200 pb-4">
            <div className="flex items-center gap-2 text-xs text-slate-500 mb-2">
              <span>SRMS</span>
              <span>/</span>
              <span className="capitalize">{currentUser.role.toLowerCase().replace(/_/g, ' ')}</span>
              <span>/</span>
              <span className="text-slate-600">{activePage}</span>
            </div>
            <div className="flex flex-col gap-1 sm:flex-row sm:items-end sm:justify-between">
              <h1 className="text-xl sm:text-2xl font-bold tracking-tight text-slate-900">{activePage}</h1>
              <p className="text-xs text-slate-500">Dibrugarh University · SRMS workspace</p>
            </div>
          </div>

          {/* Child Viewport */}
          {children}
        </main>
      </div>
    </div>
  );
};
