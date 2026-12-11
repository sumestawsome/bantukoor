import { useState } from 'react';
import {
  Building2,
  Check,
  KeyRound,
  Lock,
  Mail,
  MessageSquare,
  ShieldCheck,
  Smartphone,
  UserCog,
} from 'lucide-react';
import {
  Alert,
  Avatar,
  Badge,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Divider,
  Heading,
  Input,
  Text,
  useToast,
} from '@/components/ui';
import { useAuth } from '../contexts/AuthContext';
import api from '../lib/api';
import { getGlobalRoleMeta } from '../lib/statusStyles';

export default function ProfilePage() {
  const { user, activeOrmawa, updateUser } = useAuth();
  const toast = useToast();

  // State Form Profil & Nomor WhatsApp
  const [name, setName] = useState(user?.name || '');
  const [whatsappNumber, setWhatsappNumber] = useState(user?.whatsapp_number || '');
  const [profileSaving, setProfileSaving] = useState(false);
  const [profileAlert, setProfileAlert] = useState(null);

  // State Form Ubah Password
  const [currentPassword, setCurrentPassword] = useState('');
  const [newPassword, setNewPassword] = useState('');
  const [confirmPassword, setConfirmPassword] = useState('');
  const [passwordSaving, setPasswordSaving] = useState(false);
  const [passwordAlert, setPasswordAlert] = useState(null);

  const roleMeta = getGlobalRoleMeta(user?.global_role);
  const divisionName = user?.division?.name || 'Belum terdaftar divisi';
  const ormawaName = activeOrmawa?.name || user?.ormawa?.name || 'Belum terhubung Ormawa';

  const handleSaveProfile = async (e) => {
    e.preventDefault();
    setProfileAlert(null);

    if (!name.trim()) {
      const msg = 'Nama lengkap wajib diisi.';
      setProfileAlert({ variant: 'danger', title: 'Validasi Gagal', message: msg });
      return;
    }

    if (!whatsappNumber.trim()) {
      const msg = 'Nomor WhatsApp wajib diisi untuk mention & DM pengingat otomatis.';
      setProfileAlert({ variant: 'danger', title: 'Validasi Gagal', message: msg });
      return;
    }

    setProfileSaving(true);

    try {
      const res = await api.put('/auth/profile', {
        name: name.trim(),
        whatsapp_number: whatsappNumber.trim(),
      });

      if (res?.data?.success && res?.data?.data) {
        const updatedUser = res.data.data;
        updateUser(updatedUser);
        setName(updatedUser.name || '');
        setWhatsappNumber(updatedUser.whatsapp_number || '');
        const okMsg = res.data.message || 'Profil akun dan nomor WhatsApp berhasil diperbarui.';
        setProfileAlert({ variant: 'success', title: 'Profil Tersimpan', message: okMsg });
        toast.success(okMsg);
      } else {
        const errMsg = res?.data?.message || 'Gagal memperbarui profil.';
        setProfileAlert({ variant: 'danger', title: 'Gagal Simpan', message: errMsg });
        toast.error(errMsg);
      }
    } catch (err) {
      const validationErrors = err.response?.data?.errors;
      const firstErr = validationErrors
        ? Object.values(validationErrors).flat()[0]
        : null;
      const errMsg =
        firstErr ||
        err.response?.data?.message ||
        'Terjadi kesalahan saat menyimpan pembaruan profil.';
      setProfileAlert({ variant: 'danger', title: 'Gagal Simpan', message: errMsg });
      toast.error(errMsg);
    } finally {
      setProfileSaving(false);
    }
  };

  const handleChangePassword = async (e) => {
    e.preventDefault();
    setPasswordAlert(null);

    if (!currentPassword) {
      setPasswordAlert({
        variant: 'danger',
        title: 'Validasi Gagal',
        message: 'Password saat ini wajib diisi.',
      });
      return;
    }

    if (newPassword.length < 6) {
      setPasswordAlert({
        variant: 'danger',
        title: 'Validasi Gagal',
        message: 'Password baru minimal 6 karakter.',
      });
      return;
    }

    if (newPassword !== confirmPassword) {
      setPasswordAlert({
        variant: 'danger',
        title: 'Validasi Gagal',
        message: 'Konfirmasi password baru tidak cocok.',
      });
      return;
    }

    setPasswordSaving(true);

    try {
      const res = await api.put('/auth/password', {
        current_password: currentPassword,
        password: newPassword,
        password_confirmation: confirmPassword,
      });

      if (res?.data?.success) {
        const okMsg = res.data.message || 'Password akun berhasil diperbarui.';
        setPasswordAlert({ variant: 'success', title: 'Password Diperbarui', message: okMsg });
        toast.success(okMsg);
        setCurrentPassword('');
        setNewPassword('');
        setConfirmPassword('');
      } else {
        const errMsg = res?.data?.message || 'Gagal memperbarui password.';
        setPasswordAlert({ variant: 'danger', title: 'Gagal Ubah Password', message: errMsg });
        toast.error(errMsg);
      }
    } catch (err) {
      const validationErrors = err.response?.data?.errors;
      const firstErr = validationErrors
        ? Object.values(validationErrors).flat()[0]
        : null;
      const errMsg =
        firstErr ||
        err.response?.data?.message ||
        'Terjadi kesalahan saat memperbarui password.';
      setPasswordAlert({ variant: 'danger', title: 'Gagal Ubah Password', message: errMsg });
      toast.error(errMsg);
    } finally {
      setPasswordSaving(false);
    }
  };

  return (
    <div className="space-y-6">
      {/* Header Halaman */}
      <div className="flex flex-col sm:flex-row sm:items-end justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
          <div className="flex items-center gap-2 text-[#0C8C5E]">
            <UserCog className="size-4" />
            <Text variant="label" className="text-[#0C8C5E]">
              PENGATURAN AKUN MANDIRI
            </Text>
          </div>
          <Heading level={1} className="mt-1">
            Profil Saya &amp; Keamanan Akun
          </Heading>
          <Text variant="muted" className="mt-1">
            Kelola identitas nama tampilan, nomor WhatsApp aktif untuk notifikasi otomatis, serta
            kata sandi akun Anda.
          </Text>
        </div>

        <Badge variant="outline" size="md" className="rounded-none font-mono tabular-nums">
          ID AKUN #{user?.id || '-'}
        </Badge>
      </div>

      {/* Ringkasan Identitas & Akses */}
      <Card accent="top" className="border-2 border-slate-900 rounded-none shadow-none">
        <CardContent className="p-6 flex flex-col md:flex-row md:items-center justify-between gap-6">
          <div className="flex items-start sm:items-center gap-4">
            <Avatar
              name={user?.name || 'Pengguna'}
              src={user?.avatar_url || ''}
              size="lg"
              tone="primary"
            />
            <div className="space-y-1.5 min-w-0">
              <div className="flex flex-wrap items-center gap-2">
                <Heading level={2} className="text-lg">
                  {user?.name || 'Pengguna BantuKoor'}
                </Heading>
                <Badge
                  variant="neutral"
                  icon={<ShieldCheck className="size-3 text-[#0C8C5E]" />}
                  className={roleMeta.badgeClass}
                >
                  {roleMeta.label}
                </Badge>
              </div>

              <div className="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-600">
                <span className="inline-flex items-center gap-1.5 font-mono">
                  <Mail className="size-3.5 text-slate-400" />
                  <span>{user?.email || '-'}</span>
                </span>
                <span className="inline-flex items-center gap-1.5 font-mono tabular-nums">
                  <Smartphone className="size-3.5 text-[#0C8C5E]" />
                  <span>{user?.whatsapp_number || 'Belum ada nomor WA'}</span>
                </span>
              </div>
            </div>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 shrink-0">
            <div className="px-3 py-2 border border-slate-200 bg-slate-50">
              <Text variant="label" className="text-[10px] text-slate-500">
                Ormawa
              </Text>
              <div className="text-xs font-bold text-slate-900 mt-0.5 flex items-center gap-1.5">
                <Building2 className="size-3.5 text-[#F97316] shrink-0" />
                <span className="truncate max-w-44">{ormawaName}</span>
              </div>
            </div>

            <div className="px-3 py-2 border border-slate-200 bg-slate-50">
              <Text variant="label" className="text-[10px] text-slate-500">
                Divisi Induk
              </Text>
              <div className="text-xs font-bold text-slate-900 mt-0.5 truncate max-w-44">
                {divisionName}
              </div>
            </div>
          </div>
        </CardContent>
      </Card>

      {/* Grid Dua Kolom: Profil & Password */}
      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start">
        {/* Form 1: Informasi Profil & WhatsApp */}
        <Card className="border-2 border-slate-900 rounded-none shadow-none">
          <CardHeader className="border-b border-slate-200">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
              <Smartphone className="size-4 text-[#0C8C5E]" />
              <span>Identitas &amp; Nomor WhatsApp Aktif</span>
            </CardTitle>
          </CardHeader>
          <CardContent className="p-6">
            <form onSubmit={handleSaveProfile} className="space-y-4">
              {profileAlert && (
                <Alert
                  variant={profileAlert.variant}
                  title={profileAlert.title}
                  onClose={() => setProfileAlert(null)}
                >
                  {profileAlert.message}
                </Alert>
              )}

              <Input
                label="Nama Lengkap"
                required
                value={name}
                onChange={(e) => setName(e.target.value)}
                placeholder="Nama lengkap sesuai kepanitiaan"
                leftIcon={<UserCog className="size-4" />}
              />

              <Input
                label="Alamat Email Akun (Read-Only)"
                type="email"
                value={user?.email || ''}
                disabled
                readOnly
                leftIcon={<Mail className="size-4" />}
                className="font-mono"
                hint="Email dikunci sebagai identitas login. Hubungi Super Admin bila perlu perubahan."
              />

              <Input
                label="Nomor WhatsApp Aktif"
                required
                value={whatsappNumber}
                onChange={(e) => setWhatsappNumber(e.target.value)}
                placeholder="0857xxxx atau 62857xxxx"
                leftIcon={<MessageSquare className="size-4 text-[#0C8C5E]" />}
                className="font-mono tabular-nums"
                hint="Nomor ini otomatis dinormalisasi (628xxx) dan digunakan untuk mention grup @628xxx serta DM pengingat H-3 dan H-1."
              />

              <Divider />

              <div className="flex items-center justify-end">
                <Button
                  type="submit"
                  variant="primary"
                  size="md"
                  loading={profileSaving}
                  leftIcon={<Check className="size-4" />}
                >
                  Simpan Perubahan Profil
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>

        {/* Form 2: Ubah Password Mandiri */}
        <Card className="border-2 border-slate-900 rounded-none shadow-none">
          <CardHeader className="border-b border-slate-200">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
              <KeyRound className="size-4 text-[#F97316]" />
              <span>Ubah Kata Sandi (Password)</span>
            </CardTitle>
          </CardHeader>
          <CardContent className="p-6">
            <form onSubmit={handleChangePassword} className="space-y-4">
              {passwordAlert && (
                <Alert
                  variant={passwordAlert.variant}
                  title={passwordAlert.title}
                  onClose={() => setPasswordAlert(null)}
                >
                  {passwordAlert.message}
                </Alert>
              )}

              <Input
                label="Password Saat Ini"
                type="password"
                required
                autoComplete="current-password"
                value={currentPassword}
                onChange={(e) => setCurrentPassword(e.target.value)}
                placeholder="Masukkan password Anda saat ini"
                leftIcon={<Lock className="size-4" />}
              />

              <Input
                label="Password Baru"
                type="password"
                required
                autoComplete="new-password"
                value={newPassword}
                onChange={(e) => setNewPassword(e.target.value)}
                placeholder="Minimal 6 karakter"
                leftIcon={<KeyRound className="size-4" />}
              />

              <Input
                label="Konfirmasi Password Baru"
                type="password"
                required
                autoComplete="new-password"
                value={confirmPassword}
                onChange={(e) => setConfirmPassword(e.target.value)}
                placeholder="Ketik ulang password baru"
                leftIcon={<KeyRound className="size-4" />}
              />

              <Divider />

              <div className="flex items-center justify-end">
                <Button
                  type="submit"
                  variant="black"
                  size="md"
                  loading={passwordSaving}
                  leftIcon={<KeyRound className="size-4" />}
                >
                  Perbarui Password
                </Button>
              </div>
            </form>
          </CardContent>
        </Card>
      </div>
    </div>
  );
}
