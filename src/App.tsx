import React, { useState } from 'react';
import { User, RoleType, PortalId } from './types/srms';
import { PORTALS } from './data/mockDatabase';
import { Header } from './components/common/Header';
import { Footer } from './components/common/Footer';
import { HeroSection } from './components/landing/HeroSection';
import { AboutSection } from './components/landing/AboutSection';
import { FeaturesGrid } from './components/landing/FeaturesGrid';
import { EcosystemHierarchy } from './components/landing/EcosystemHierarchy';
import { ResidentialHallsShowcase } from './components/landing/ResidentialHallsShowcase';
import { PortalSelection } from './components/portal/PortalSelection';
import { PortalLogin } from './components/portal/PortalLogin';
import { DashboardShell } from './components/dashboard/DashboardShell';
import { PhpApiModal } from './components/common/PhpApiModal';

// Dashboard Role Views
import { ChiefWardenView } from './components/dashboard/views/ChiefWardenView';
import { StudentView } from './components/dashboard/views/StudentView';
import { SecurityGuardView } from './components/dashboard/views/SecurityGuardView';
import { LibraryStaffView } from './components/dashboard/views/LibraryStaffView';
import { RepresentativeDashboard } from './components/dashboard/views/RepresentativeDashboard';
import {
  ViceChancellorView,
  RegistrarView,
  HostelWardenView,
  ParentView,
  HodView,
  SystemAdminView,
} from './components/dashboard/views/OtherRoleViews';

// Functional Modules
import { StudentDirectoryModule } from './components/modules/StudentDirectoryModule';
import { HostelRoomsModule } from './components/modules/HostelRoomsModule';
import { HostelApplicationsModule } from './components/modules/HostelApplicationsModule';
import { RoomAllocationModule } from './components/modules/RoomAllocationModule';
import { AttendanceModule } from './components/modules/AttendanceModule';
import { ComplaintsModule } from './components/modules/ComplaintsModule';
import { FeesPaymentsModule } from './components/modules/FeesPaymentsModule';
import { LeaveManagementModule } from './components/modules/LeaveManagementModule';
import { AcademicResultsModule } from './components/modules/AcademicResultsModule';
import { NoticesReportsModule } from './components/modules/NoticesReportsModule';

type ScreenState = 'LANDING' | 'PORTAL_SELECTION' | 'PORTAL_LOGIN' | 'DASHBOARD';

export default function App() {
  const [screen, setScreen] = useState<ScreenState>('LANDING');
  const [selectedPortal, setSelectedPortal] = useState<PortalId>('chief-warden');
  const [currentUser, setCurrentUser] = useState<User>({
    user_id: 1,
    username: 'chief.warden',
    email: 'chiefwarden@dibru.ac.in',
    is_active: true,
    role: 'CHIEF_WARDEN',
    display_name: 'Prof. Pranjal Pratim Borah',
  });
  const [dashboardTab, setDashboardTab] = useState<string>('dashboard');
  const [apiModalOpen, setApiModalOpen] = useState(false);

  // Navigation handlers
  const handleOpenPortals = () => {
    setScreen('PORTAL_SELECTION');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const handleSelectPortal = (portalId: PortalId) => {
    setSelectedPortal(portalId);
    setScreen('PORTAL_LOGIN');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const handleLoginSuccess = (user: User) => {
    setCurrentUser(user);
    setDashboardTab('dashboard');
    setScreen('DASHBOARD');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  };

  const handleSwitchRole = (newRole: RoleType) => {
    const portal = PORTALS.find((p) => p.allowedRoles.includes(newRole)) || PORTALS[0];
    setCurrentUser({
      user_id: Date.now(),
      username: portal.defaultUser.username,
      email: `${portal.defaultUser.username}@dibru.ac.in`,
      is_active: true,
      role: newRole,
      display_name: portal.defaultUser.name,
    });
    setDashboardTab('dashboard');
  };

  const handleLogout = () => {
    setScreen('PORTAL_SELECTION');
  };

  // Render content according to screen state
  if (screen === 'PORTAL_SELECTION') {
    return (
      <>
        <PortalSelection
          onSelectPortal={handleSelectPortal}
          onBackToHome={() => {
            setScreen('LANDING');
            window.scrollTo({ top: 0, behavior: 'smooth' });
          }}
        />
        <PhpApiModal isOpen={apiModalOpen} onClose={() => setApiModalOpen(false)} />
      </>
    );
  }

  if (screen === 'PORTAL_LOGIN') {
    return (
      <>
        <PortalLogin
          portalId={selectedPortal}
          onBackToPortals={() => setScreen('PORTAL_SELECTION')}
          onLoginSuccess={handleLoginSuccess}
        />
        <PhpApiModal isOpen={apiModalOpen} onClose={() => setApiModalOpen(false)} />
      </>
    );
  }

  if (screen === 'DASHBOARD') {
    // Determine which view/module to render based on activeTab and current role
    const renderDashboardContent = () => {
      // If activeTab is 'dashboard', render specific role view
      if (dashboardTab === 'dashboard') {
        switch (currentUser.role) {
          case 'CHIEF_WARDEN':
            return <ChiefWardenView onNavigateTab={(tab) => setDashboardTab(tab)} />;
          case 'STUDENT':
            return <StudentView onNavigateTab={(tab) => setDashboardTab(tab)} />;
          case 'SECURITY_GUARD':
            return <SecurityGuardView />;
          case 'LIBRARY_STAFF':
            return <LibraryStaffView />;
          case 'VICE_CHANCELLOR':
            return <ViceChancellorView onNavigateTab={(tab) => setDashboardTab(tab)} />;
          case 'REGISTRAR':
            return <RegistrarView onNavigateTab={(tab) => setDashboardTab(tab)} />;
          case 'WARDEN':
          case 'HOSTEL_ADMIN':
            return <HostelWardenView onNavigateTab={(tab) => setDashboardTab(tab)} />;
          case 'PREFECT':
          case 'FLOOR_SECRETARY':
            return <RepresentativeDashboard role={currentUser.role} />;
          case 'PARENT':
            return <ParentView />;
          case 'HOD':
            return <HodView role="HOD" />;
          case 'FACULTY':
            return <HodView role="FACULTY" />;
          case 'SYSTEM_ADMIN':
            return <SystemAdminView onNavigateTab={(tab) => setDashboardTab(tab)} />;
          default:
            return <ChiefWardenView onNavigateTab={(tab) => setDashboardTab(tab)} />;
        }
      }

      // Functional Modules Navigation
      switch (dashboardTab) {
        case 'students':
          return <StudentDirectoryModule />;
        case 'hostels':
          return <HostelRoomsModule />;
        case 'applications':
          return <HostelApplicationsModule />;
        case 'allocations':
          return <RoomAllocationModule />;
        case 'attendance':
          return <AttendanceModule />;
        case 'academics':
          return <AcademicResultsModule />;
        case 'fees':
          return <FeesPaymentsModule />;
        case 'complaints':
          return <ComplaintsModule />;
        case 'leave':
          return <LeaveManagementModule />;
        case 'security':
          return <SecurityGuardView />;
        case 'library':
          return <LibraryStaffView />;
        case 'notices':
          return <NoticesReportsModule />;
        default:
          return <ChiefWardenView onNavigateTab={(tab) => setDashboardTab(tab)} />;
      }
    };

    return (
      <>
        <DashboardShell
          currentUser={currentUser}
          onLogout={handleLogout}
          onSwitchRole={handleSwitchRole}
          activeTab={dashboardTab}
          onSelectTab={(tabId) => setDashboardTab(tabId)}
          onOpenApiDocs={() => setApiModalOpen(true)}
        >
          {renderDashboardContent()}
        </DashboardShell>
        <PhpApiModal isOpen={apiModalOpen} onClose={() => setApiModalOpen(false)} />
      </>
    );
  }

  // Default: Public University Landing Page
  return (
    <div className="min-h-screen bg-slate-50 flex flex-col font-sans selection:bg-amber-400 selection:text-slate-950">
      <Header
        onOpenPortals={handleOpenPortals}
        onOpenApiDocs={() => setApiModalOpen(true)}
      />

      <main className="flex-1">
        <HeroSection
          onOpenPortals={handleOpenPortals}
          onExplore={() => {
            const el = document.getElementById('about');
            if (el) el.scrollIntoView({ behavior: 'smooth' });
          }}
        />
        <AboutSection />
        <FeaturesGrid />
        <ResidentialHallsShowcase />
        <EcosystemHierarchy />
      </main>

      <Footer
        onOpenPortals={handleOpenPortals}
        onOpenApiDocs={() => setApiModalOpen(true)}
      />

      <PhpApiModal isOpen={apiModalOpen} onClose={() => setApiModalOpen(false)} />
    </div>
  );
}
