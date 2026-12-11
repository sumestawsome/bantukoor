import { Suspense, lazy } from 'react';
import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom';
import { Loader2 } from 'lucide-react';
import { AuthProvider, useAuth } from './contexts/AuthContext';
import { Card, CardContent, Skeleton, ToastProvider } from '@/components/ui';
import DashboardLayout from './components/layout/DashboardLayout';
import LandingPage from './pages/LandingPage';
import LoginPage from './pages/LoginPage';

const CalendarPage = lazy(() => import('./pages/CalendarPage'));
const DashboardPage = lazy(() => import('./pages/DashboardPage'));
const DesignSystemPage = lazy(() => import('./pages/DesignSystemPage'));
const EventsPage = lazy(() => import('./pages/EventsPage'));
const MembersPage = lazy(() => import('./pages/MembersPage'));
const ProfilePage = lazy(() => import('./pages/ProfilePage'));
const ReferencesPage = lazy(() => import('./pages/ReferencesPage'));
const RegisterPage = lazy(() => import('./pages/RegisterPage'));
const SettingsPage = lazy(() => import('./pages/SettingsPage'));
const TasksPage = lazy(() => import('./pages/TasksPage'));
const TaskWorkspacePage = lazy(() => import('./pages/TaskWorkspacePage'));

function FullScreenLoader() {
  return (
    <div className="min-h-screen bg-neutral-50 flex items-center justify-center p-6">
      <div className="bg-white border border-neutral-200 px-6 py-4 flex items-center gap-3 text-xs font-mono uppercase tracking-wider text-neutral-700">
        <Loader2 className="size-4 animate-spin text-primary" />
        <span>Memverifikasi Sesi BantuKoor...</span>
      </div>
    </div>
  );
}

function PageRouteFallback() {
  return (
    <div className="space-y-4">
      <Card>
        <CardContent className="p-6 space-y-3">
          <Skeleton variant="text" lines={2} />
        </CardContent>
      </Card>
      <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
        <Skeleton variant="card" className="h-32" />
        <Skeleton variant="card" className="h-32" />
        <Skeleton variant="card" className="h-32" />
      </div>
    </div>
  );
}

function RequireAuth({ children }) {
  const { token, isLoading } = useAuth();
  if (isLoading) {
    return <FullScreenLoader />;
  }
  if (!token) {
    return <Navigate to="/login" replace />;
  }
  return children;
}

function RequireSuperAdmin({ children }) {
  const { user, isLoading } = useAuth();
  if (isLoading) {
    return <FullScreenLoader />;
  }
  const isAdmin = user?.global_role === 'super_admin' || user?.role === 'super_admin';
  if (!isAdmin) {
    return <Navigate to="/dashboard" replace />;
  }
  return children;
}

export default function App() {
  return (
    <BrowserRouter>
      <ToastProvider>
        <AuthProvider>
          <Suspense fallback={<PageRouteFallback />}>
            <Routes>
            <Route path="/" element={<LandingPage />} />
            <Route path="/login" element={<LoginPage />} />
            <Route path="/register" element={<RegisterPage />} />

            {/* Landing Page Workspace PIC Tugas */}
            <Route path="/jobdesk/:scopeSlug/:picSlug/:taskNumber" element={<TaskWorkspacePage />} />
            <Route path="/jobdesk/:scopeSlug/:picSlug/:taskNumber/hasil" element={<TaskWorkspacePage isHasil={true} />} />

            <Route
              path="/dashboard"
              element={
                <RequireAuth>
                  <DashboardLayout />
                </RequireAuth>
              }
            >
              <Route index element={<DashboardPage section="overview" />} />
              <Route path="workspaces" element={<DashboardPage section="workspaces" />} />
              <Route path="tasks" element={<TasksPage />} />
              <Route path="calendar" element={<CalendarPage />} />
              <Route path="events" element={<EventsPage />} />
              <Route path="members" element={<MembersPage />} />
              <Route path="references" element={<ReferencesPage />} />
              <Route path="profile" element={<ProfilePage />} />
              <Route path="settings" element={<SettingsPage />} />
              <Route
                path="design-system"
                element={
                  <RequireSuperAdmin>
                    <DesignSystemPage />
                  </RequireSuperAdmin>
                }
              />
            </Route>

            <Route path="*" element={<Navigate to="/" replace />} />
            </Routes>
          </Suspense>
        </AuthProvider>
      </ToastProvider>
    </BrowserRouter>
  );
}
