import { useState } from 'react';
import { Link, useNavigate } from 'react-router-dom';
import {
  ArrowRight,
  Layers,
  Lock,
  Mail,
  Phone,
  User,
  UserPlus,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  Heading,
  Input,
  Text,
  useToast,
} from '@/components/ui';
import { useAuth } from '../contexts/AuthContext';

export default function RegisterPage() {
  const navigate = useNavigate();
  const { register } = useAuth();
  const toast = useToast();

  const [formData, setFormData] = useState({
    name: '',
    whatsapp_number: '',
    email: '',
    password: '',
    password_confirmation: '',
  });

  const [fieldErrors, setFieldErrors] = useState({});
  const [statusBanner, setStatusBanner] = useState(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleChange = (e) => {
    const { name, value } = e.target;
    setFormData((prev) => ({ ...prev, [name]: value }));
    if (fieldErrors[name]) {
      setFieldErrors((prev) => {
        const next = { ...prev };
        delete next[name];
        return next;
      });
    }
  };

  const normalizeWhatsapp = (raw) => {
    const digits = raw.trim().replace(/\D/g, '');
    if (digits.startsWith('08')) {
      return `628${digits.slice(2)}`;
    }
    if (digits.startsWith('8')) {
      return `62${digits}`;
    }
    return digits;
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setFieldErrors({});
    setStatusBanner(null);

    if (formData.password !== formData.password_confirmation) {
      setFieldErrors({
        password_confirmation: ['Konfirmasi kata sandi tidak cocok dengan kata sandi.'],
      });
      setStatusBanner({
        type: 'error',
        message: 'Konfirmasi kata sandi tidak sesuai.',
      });
      toast.error('Konfirmasi kata sandi tidak sesuai.');
      return;
    }

    setIsSubmitting(true);

    const payload = {
      name: formData.name.trim(),
      whatsapp_number: normalizeWhatsapp(formData.whatsapp_number),
      email: formData.email.trim(),
      password: formData.password,
      password_confirmation: formData.password_confirmation,
    };

    const result = await register(payload);

    if (result.success) {
      setStatusBanner({
        type: 'success',
        message: result.message || 'Pendaftaran akun berhasil.',
      });
      toast.success('Akun berhasil didaftarkan!');

      setTimeout(() => {
        if (result.data?.token) {
          navigate('/dashboard', { replace: true });
        } else {
          navigate('/login', { replace: true });
        }
      }, 1200);
    } else {
      const errMsg = result.message || 'Pendaftaran gagal. Periksa kembali isian formulir.';
      setFieldErrors(result.errors || {});
      setStatusBanner({
        type: 'error',
        message: errMsg,
      });
      toast.error(errMsg);
      setIsSubmitting(false);
    }
  };

  const getFieldError = (field) => {
    const errs = fieldErrors[field];
    return Array.isArray(errs) && errs.length > 0 ? errs[0] : '';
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

              <Badge variant="secondary" icon={<UserPlus className="size-3.5" />}>
                Registrasi Panitia
              </Badge>
            </div>

            <Heading level={2} className="text-xl">
              Daftar Akun Baru
            </Heading>
            <Text variant="muted" className="mt-1">
              Lengkapi identitas dan nomor WhatsApp aktif untuk koordinasi job desk.
            </Text>
          </div>

          {/* Banner Respon API */}
          {statusBanner && (
            <Alert
              variant={statusBanner.type === 'success' ? 'success' : 'danger'}
              title={statusBanner.message}
              className="mb-5"
            >
              {statusBanner.type === 'success'
                ? 'Menyiapkan sesi ruang kerja Anda...'
                : null}
            </Alert>
          )}

          {/* Form Registrasi */}
          <form onSubmit={handleSubmit} className="space-y-3.5">
            <Input
              id="reg-name"
              label="Nama Lengkap"
              name="name"
              required
              value={formData.name}
              onChange={handleChange}
              placeholder="Contoh: Kadek Agus Pratama"
              leftIcon={<User className="size-4" />}
              error={getFieldError('name')}
            />

            <Input
              id="reg-wa"
              label="Nomor WhatsApp (Format 628...)"
              name="whatsapp_number"
              required
              value={formData.whatsapp_number}
              onChange={handleChange}
              placeholder="6281234567890"
              leftIcon={<Phone className="size-4" />}
              error={getFieldError('whatsapp_number')}
              hint="Awalan 08 akan dinormalisasi otomatis ke format 628."
            />

            <Input
              id="reg-email"
              label="Alamat Email"
              type="email"
              name="email"
              required
              value={formData.email}
              onChange={handleChange}
              placeholder="nama@bantukoor.test"
              leftIcon={<Mail className="size-4" />}
              error={getFieldError('email')}
            />

            <Input
              id="reg-password"
              label="Kata Sandi"
              type="password"
              name="password"
              required
              minLength={6}
              value={formData.password}
              onChange={handleChange}
              placeholder="Minimal 6 karakter"
              leftIcon={<Lock className="size-4" />}
              error={getFieldError('password')}
            />

            <Input
              id="reg-password-confirm"
              label="Konfirmasi Kata Sandi"
              type="password"
              name="password_confirmation"
              required
              value={formData.password_confirmation}
              onChange={handleChange}
              placeholder="Ulangi kata sandi"
              leftIcon={<Lock className="size-4" />}
              error={getFieldError('password_confirmation')}
            />

            <Button
              type="submit"
              variant="primary"
              fullWidth
              loading={isSubmitting}
              rightIcon={<ArrowRight className="size-4" />}
              className="mt-2 uppercase tracking-wider"
            >
              {isSubmitting ? 'Mendaftarkan Akun...' : 'Daftar Akun Baru'}
            </Button>
          </form>

          {/* Tautan kembali ke Login */}
          <div className="mt-6 pt-4 border-t border-slate-100 text-center text-xs text-slate-600">
            Sudah punya akun?{' '}
            <Link to="/login" className="text-[#0C8C5E] font-bold hover:underline">
              Kembali ke Login
            </Link>
          </div>
        </CardContent>
      </Card>
    </div>
  );
}
