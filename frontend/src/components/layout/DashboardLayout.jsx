import { useState } from 'react';
import { NavLink, Outlet, useNavigate } from 'react-router-dom';
import {
  Building2,
  Calendar,
  ClipboardList,
  Flag,
  FolderOpen,
  Layers,
  LayoutDashboard,
  LogOut,
  Menu,
  Palette,
  Settings,
  Shield,
  UserCog,
  Users,
  X,
} from 'lucide-react';
import {
  Avatar,
  Badge,
  Button,
  Heading,
  IconButton,
  StatusDot,
  Text,
} from '@/components/ui';
import { useAuth } from '../../contexts/AuthContext';
import { ROLE_LABELS } from '../../lib/statusStyles';

const NAV_ITEMS = [
  { label: 'Dashboard', to: '/dashboard', icon: LayoutDashboard, end: true },
  { label: 'Ruang Kerja', to: '/dashboard/workspaces', icon: Building2 },
  { label: 'Job Desk', to: '/dashboard/tasks', icon: ClipboardList },
  { label: 'Kalender', to: '/dashboard/calendar', icon: Calendar },
  { label: 'Acara', to: '/dashboard/events', icon: Flag },
  { label: 'Anggota', to: '/dashboard/members', icon: Users },
  { label: 'Bank Referensi', to: '/dashboard/references', icon: FolderOpen },
  { label: 'Profil Saya', to: '/dashboard/profile', icon: UserCog },
  { label: 'Pengaturan WA', to: '/dashboard/settings', icon: Settings },
];

export default function DashboardLayout({ children }) {
  const navigate = useNavigate();
  const { user, activeOrmawa, logout } = useAuth();
  const [sidebarOpen, setSidebarOpen] = useState(false);

  const ormawaBadgeName =
    activeOrmawa?.short_name || activeOrmawa?.name || 'FORKOM KIP';
  const divisionName = user?.division?.name || 'Humas & Media Kreatif';
  const roleLabel = ROLE_LABELS[user?.global_role] || 'Anggota';
  const isSuperAdminUser =
    user?.global_role === 'super_admin' || user?.role === 'super_admin';

  const visibleNavItems = isSuperAdminUser
    ? [
      ...NAV_ITEMS,
      { label: 'UI Kit / Design System', to: '/dashboard/design-system', icon: Palette },
    ]
    : NAV_ITEMS;

  const handleLogout = async () => {
    await logout();
    navigate('/login', { replace: true });
  };

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900 flex">
      {/* Backdrop Mobile */}
      {sidebarOpen && (
        <div
          className="fixed inset-0 z-30 bg-slate-950/40 lg:hidden"
          onClick={() => setSidebarOpen(false)}
        />
      )}

      {/* Sidebar Kiri Sticky */}
      <aside
        className={
          sidebarOpen
            ? 'fixed inset-y-0 left-0 z-40 w-64 bg-white border-r border-slate-200 flex flex-col justify-between lg:sticky lg:top-0 lg:h-screen'
            : 'hidden lg:flex lg:sticky lg:top-0 lg:h-screen w-64 shrink-0 bg-white border-r border-slate-200 flex-col justify-between'
        }
      >
        <div className="overflow-y-auto">
          {/* Brand Logo */}
          <div className="h-16 px-5 border-b border-slate-200 flex items-center justify-between">
            <div className="flex items-center gap-2.5">
              <div className="size-8 bg-[#0C8C5E] text-white flex items-center justify-center shrink-0">
                <Layers className="size-4" />
              </div>
              <div>
                <Heading level={4} className="leading-none">
                  BantuKoor
                </Heading>
                <Text variant="mono" className="text-[10px] uppercase tracking-wider text-slate-500 mt-0.5">
                  Workspace v1.0
                </Text>
              </div>
            </div>

            <IconButton
              variant="white"
              size="sm"
              icon={<X className="size-4" />}
              label="Tutup navigasi"
              onClick={() => setSidebarOpen(false)}
              className="lg:hidden"
            />
          </div>

          {/* Badge Ruang Kerja Aktif */}
          <div className="p-4 border-b border-slate-200 bg-slate-50/70">
            <Text variant="label" className="text-[10px] text-slate-500 mb-1.5">
              Ruang Kerja Aktif
            </Text>
            <div className="px-2.5 py-2 bg-[#F97316]/10 border border-[#F97316]/30 text-[#C2410C]">
              <div className="text-xs font-bold truncate">{ormawaBadgeName}</div>
              <Text variant="mono" className="text-[10px] text-slate-700 mt-0.5 truncate">
                Divisi {divisionName}
              </Text>
            </div>
          </div>

          {/* Menu Navigasi */}
          <nav className="p-3 space-y-1" aria-label="Navigasi Utama">
            {visibleNavItems.map((item) => {
              const IconComponent = item.icon;
              return (
                <NavLink
                  key={item.to}
                  to={item.to}
                  end={item.end}
                  onClick={() => setSidebarOpen(false)}
                  className={({ isActive }) =>
                    isActive
                      ? 'flex items-center gap-2.5 px-3 py-2.5 text-xs font-bold bg-[#0C8C5E]/10 text-[#0C8C5E] border-l-2 border-[#0C8C5E]'
                      : 'flex items-center gap-2.5 px-3 py-2.5 text-xs font-medium text-slate-600 hover:text-slate-900 hover:bg-slate-100 border-l-2 border-transparent transition-colors'
                  }
                >
                  <IconComponent className="size-4 shrink-0" />
                  <span>{item.label}</span>
                </NavLink>
              );
            })}
          </nav>
        </div>

        {/* Profil Pengguna Aktif & Logout */}
        <div className="p-4 border-t border-slate-200 bg-white space-y-3">
          <div className="flex items-center gap-2.5">
            <Avatar name={user?.name || 'Pengguna'} src={user?.avatar_url || ''} size="md" tone="black" />
            <div className="min-w-0 flex-1">
              <div className="text-xs font-bold text-slate-900 truncate">
                {user?.name || 'Pengguna'}
              </div>
              <Badge variant="neutral" size="sm" icon={<Shield className="size-2.5 text-[#0C8C5E]" />} className="mt-1">
                {roleLabel}
              </Badge>
            </div>
          </div>

          <Button
            variant="white"
            size="sm"
            fullWidth
            leftIcon={<LogOut className="size-3.5" />}
            onClick={handleLogout}
          >
            Keluar Sesi
          </Button>
        </div>
      </aside>

      {/* Kolom Konten Utama */}
      <div className="flex-1 min-w-0 flex flex-col">
        {/* Topbar */}
        <header className="sticky top-0 z-20 h-16 bg-white border-b border-slate-200 px-4 lg:px-6 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            <IconButton
              variant="white"
              size="sm"
              icon={<Menu className="size-4" />}
              label="Buka navigasi"
              onClick={() => setSidebarOpen(true)}
              className="lg:hidden"
            />

            <div className="min-w-0 flex items-center gap-2.5">
              <StatusDot label="LIVE API SYNC" tone="primary" pulse />
              <Text variant="muted" className="hidden sm:inline truncate">
                {activeOrmawa?.name || 'Forum Komunikasi Mahasiswa KIP Kuliah Undiksha'}
              </Text>
            </div>
          </div>

          <div className="flex items-center gap-3">
            <div className="hidden md:block text-right">
              <div className="text-xs font-semibold text-slate-900">
                {user?.name || 'Pengguna'}
              </div>
              <Text variant="mono" className="text-[11px] text-slate-500">
                {user?.email || '-'}
              </Text>
            </div>

            <Button
              variant="white"
              size="sm"
              leftIcon={<LogOut className="size-3.5" />}
              onClick={handleLogout}
            >
              Logout
            </Button>
          </div>
        </header>

        {/* Konten Halaman */}
        <main className="flex-1 min-w-0 p-4 lg:p-6 max-w-7xl w-full mx-auto">
          {children || <Outlet />}
        </main>
      </div>
    </div>
  );
}
