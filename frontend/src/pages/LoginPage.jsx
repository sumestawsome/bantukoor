import { useState } from 'react';
import { Link, useLocation, useNavigate } from 'react-router-dom';
import {
  ArrowRight,
  Layers,
  Lock,
  Mail,
  ShieldCheck,
  Zap,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  Divider,
  Heading,
  Input,
  Text,
  useToast,
} from '@/components/ui';
import { useAuth } from '../contexts/AuthContext';

export default function LoginPage() {
  const navigate = useNavigate();
  const location = useLocation();
  const { login } = useAuth();
  const toast = useToast();

  const rawRedirect = new URLSearchParams(location.search).get('redirect') || '';
  const redirectPath =
    rawRedirect.startsWith('/') &&
      !rawRedirect.startsWith('//') &&
      !rawRedirect.startsWith('/\\')
      ? rawRedirect
      : '/dashboard';
  const hasCustomRedirect = redirectPath !== '/dashboard';

  const [email, setEmail] = useState('');
  const [password, setPassword] = useState('');
  const [isSubmitting, setIsSubmitting] = useState(false);
  const [statusBanner, setStatusBanner] = useState(null);

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!email.trim() || !password) return;

    setIsSubmitting(true);
    setStatusBanner(null);

    const result = await login(email.trim(), password);

    if (result.success) {
      setStatusBanner({
        type: 'success',
        message: result.message || 'Login berhasil',
      });
      toast.success(
        hasCustomRedirect
          ? 'Login berhasil! Mengalihkan kembali ke workspace tugas...'
          : 'Login berhasil! Mengalihkan ke Dashboard...'
      );

      setTimeout(() => {
        navigate(redirectPath, { replace: true });
      }, 1000);
    } else {
      const errMsg = result.message || 'Email atau kata sandi tidak valid.';
      setStatusBanner({
        type: 'error',
        message: errMsg,
      });
      toast.error(errMsg);
      setIsSubmitting(false);
    }
  };

  const applyDemoCredentials = (demoEmail, demoPassword, roleName) => {
    setEmail(demoEmail);
    setPassword(demoPassword);
    setStatusBanner(null);
    toast.info(`Kredensial demo ${roleName} diterapkan.`);
  };

  return (
    <div className="min-h-screen bg-slate-50 text-slate-900 flex items-center justify-center p-4 sm:p-6">
      <Card className="w-full max-w-md border-slate-300">
        <CardContent className="p-6 sm:p-8">
          {/* Header */}
          <div className="border-b border-slate-200 pb-5 mb-6">
            <div className="flex items-center justify-between gap-3 mb-4">
              <div className="flex items-center gap-2.5">
                <div className="size-9 bg-[#0C8C5E] text-white flex items-center justify-center">
                  <Layers className="size-5" />
                </div>
                <div>
                  <Heading level={4} className="text-base leading-none">
                    BantuKoor
                  </Heading>
                  <Text variant="mono" className="text-[10px] uppercase tracking-wider text-slate-500 mt-1">
                    Ormawa Ops Suite
                  </Text>
                </div>
              </div>

              <Badge variant="secondary" icon={<ShieldCheck className="size-3.5" />}>
                Workspace Aktif
              </Badge>
            </div>

            <Heading level={2} className="text-xl">
              Masuk ke Ruang Kerja
            </Heading>
            <Text variant="muted" className="mt-1">
              Kelola job desk kepanitiaan, timeline rilis, dan follow-up WhatsApp divisi.
            </Text>
          </div>

          {/* Banner Respon API */}
          {statusBanner && (
            <Alert
              variant={statusBanner.type === 'success' ? 'success' : 'danger'}
              title={statusBanner.message}
              className="mb-5"
            >
              {statusBanner.type === 'success' && (
                <div className="text-[11px] mt-1">
                  {hasCustomRedirect
                    ? 'Mengalihkan kembali ke Workspace Tugas BantuKoor...'
                    : 'Mengalihkan ke Dashboard BantuKoor...'}
                </div>
              )}
            </Alert>
          )}

          {/* Form Login */}
          <form onSubmit={handleSubmit} className="space-y-4">
            <Input
              id="login-email"
              label="Alamat Email"
              type="email"
              required
              value={email}
              onChange={(e) => setEmail(e.target.value)}
              placeholder="nama@bantukoor.test"
              leftIcon={<Mail className="size-4" />}
            />

            <Input
              id="login-password"
              label="Kata Sandi"
              type="password"
              required
              value={password}
              onChange={(e) => setPassword(e.target.value)}
              placeholder="Masukkan kata sandi"
              leftIcon={<Lock className="size-4" />}
            />

            <Button
              type="submit"
              variant="primary"
              fullWidth
              loading={isSubmitting}
              rightIcon={<ArrowRight className="size-4" />}
              className="uppercase tracking-wider"
            >
              {isSubmitting ? 'Memverifikasi Sesi...' : 'Masuk ke Workspace'}
            </Button>
          </form>

          {/* Quick Demo Login (Hanya tampil pada environment pengembangan lokal) */}
          {import.meta.env.DEV && (
            <>
              <Divider label="QUICK DEMO LOGIN (AKUN SEEDER)" className="mt-6 mb-4" />

              <div className="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <button
                  type="button"
                  onClick={() =>
                    applyDemoCredentials('sumestacreative@gmail.com', 'password123', 'Super Admin')
                  }
                  className="p-2.5 border border-slate-200 hover:border-[#0C8C5E] bg-slate-50 hover:bg-[#0C8C5E]/5 text-left transition-colors cursor-pointer group"
                >
                  <div className="flex items-center gap-1.5 text-xs font-bold text-slate-900 group-hover:text-[#0C8C5E]">
                    <Zap className="size-3.5 text-[#0C8C5E] shrink-0" />
                    <span>Super Admin</span>
                  </div>
                  <Text variant="mono" className="text-[11px] text-slate-500 mt-1 truncate">
                    sumestacreative@gmail.com
                  </Text>
                </button>

                <button
                  type="button"
                  onClick={() =>
                    applyDemoCredentials('cici@humediktif.jaya', 'password123', 'Koor Divisi')
                  }
                  className="p-2.5 border border-slate-200 hover:border-[#F97316] bg-slate-50 hover:bg-[#F97316]/5 text-left transition-colors cursor-pointer group"
                >
                  <div className="flex items-center gap-1.5 text-xs font-bold text-slate-900 group-hover:text-[#F97316]">
                    <Zap className="size-3.5 text-[#F97316] shrink-0" />
                    <span>Cheentya (Koor Divisi)</span>
                  </div>
                  <Text variant="mono" className="text-[11px] text-slate-500 mt-1 truncate">
                    cici@humediktif.jaya
                  </Text>
                </button>
              </div>
            </>
          )}

          {/* Link Registrasi */}
          <div className="mt-6 pt-4 border-t border-slate-100 text-center text-xs text-slate-600">
            Belum terdaftar sebagai panitia?{' '}
            <Link to="/register" className="text-[#0C8C5E] font-bold hover:underline">
              Daftar Akun Baru
            </Link>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
