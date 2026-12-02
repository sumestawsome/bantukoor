import { useEffect, useState } from 'react';
import {
  Check,
  Clock,
  Eye,
  Globe,
  Key,
  MessageSquare,
  Paperclip,
  RefreshCw,
  Send,
  Server,
  Settings,
  Shield,
  Sliders,
  Terminal,
  Users,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Checkbox,
  CodeBlock,
  ConfirmDialog,
  CopyButton,
  Divider,
  EmptyState,
  FileUploadZone,
  Heading,
  IconButton,
  Input,
  Modal,
  SearchInput,
  Select,
  Skeleton,
  StatusDot,
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeaderCell,
  TableRow,
  Tabs,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';
import { useAuth } from '../contexts/AuthContext';
import api from '../lib/api';
import { canManageMembers } from '../lib/permissions';

const PROVIDER_OPTIONS = [
  {
    value: 'green_api',
    label: 'Green-API (Gratis Tanpa Watermark & Support File - Rekomendasi)',
  },
  { value: 'gowa', label: 'VPS Mandiri (GOWA Open API)' },
  { value: 'fonnte', label: 'Fonnte WhatsApp API (Live)' },
  { value: 'simulation', label: 'Simulasi Lokal (Catat Log tanpa Menembak API)' },
];

function getLogStatusVariant(status) {
  if (status === 'sent') return 'success';
  if (status === 'simulated') return 'primary';
  return 'danger';
}

export default function SettingsPage() {
  const { user } = useAuth();
  const toast = useToast();
  const canManage = canManageMembers(user);

  const [loading, setLoading] = useState(true);
  const [saving, setSaving] = useState(false);
  const [testingSend, setTestingSend] = useState(false);
  const [testingSendFile, setTestingSendFile] = useState(false);
  const [runningReminder, setRunningReminder] = useState(false);

  const [notice, setNotice] = useState(null); // { type: 'success' | 'error', text: '' }

  // Settings State
  const [settings, setSettings] = useState({
    provider: 'green_api',
    env_mode: 'sandbox',
    gowa_base_url: 'https://wa.sumestawsome.xyz',
    gowa_basic_user: 'bantukoor',
    gowa_basic_pass_masked: '••••••••',
    has_gowa_pass: true,
    gowa_device_id: 'bacba13d-220a-4338-bd87-d5d4ba433f62',
    green_api_url: 'https://7107.api.greenapi.com',
    green_api_media_url: 'https://7107.api.greenapi.com',
    green_api_id_instance: '710722801308',
    green_api_token_instance_masked: '',
    has_green_api_token: false,
    cron_secret_token: 'bantukoor-cron-2026',
    cron_url: '',
    fonnte_token_masked: '',
    has_fonnte_token: false,
    sandbox_group_id: '',
    division_group_id: '',
    reminder_enabled: true,
    reminder_hour: '12:00',
    events: [],
  });

  // Input password / token baru
  const [newGowaPassInput, setNewGowaPassInput] = useState('');
  const [newGreenTokenInput, setNewGreenTokenInput] = useState('');
  const [newTokenInput, setNewTokenInput] = useState('');

  // Modal Daftar Grup WhatsApp
  const [groupsModalOpen, setGroupsModalOpen] = useState(false);
  const [groupsLoading, setGroupsLoading] = useState(false);
  const [groupsList, setGroupsList] = useState([]);
  const [groupSearchQuery, setGroupSearchQuery] = useState('');
  const [groupNotice, setGroupNotice] = useState(null);

  // Confirm Live Reminder Dispatch
  const [liveReminderConfirmOpen, setLiveReminderConfirmOpen] = useState(false);

  // Test Send State
  const [testSendTab, setTestSendTab] = useState('text'); // 'text' | 'file'
  const [testTargetType, setTestTargetType] = useState('sandbox'); // 'sandbox' | 'division' | 'custom'
  const [testCustomTarget, setTestCustomTarget] = useState('');
  const [testMessage, setTestMessage] = useState(
    '🔔 *UJI COBA WHATSAPP GATEWAY - BANTUKOOR*\n\nHalo rekan-rekan! Ini adalah pesan uji coba koneksi gateway WhatsApp dari BantuKoor. Koneksi berjalan dengan baik! ✅'
  );
  const [testResult, setTestResult] = useState(null);

  // Test Send File State
  const [testFile, setTestFile] = useState(null);
  const [testFileCaption, setTestFileCaption] = useState(
    '📎 *UJI COBA PENGIRIMAN FILE - BANTUKOOR*\nBerikut lampiran dokumen/gambar uji coba dari sistem BantuKoor.'
  );
  const [testFileResult, setTestFileResult] = useState(null);

  // Reminder Engine Simulation State
  const [reminderResult, setReminderResult] = useState(null);

  // Logs State
  const [logs, setLogs] = useState([]);
  const [loadingLogs, setLoadingLogs] = useState(false);
  const [activeLogModal, setActiveLogModal] = useState(null);

  useEffect(() => {
    let cancelled = false;

    Promise.all([
      api.get('/settings/whatsapp'),
      api.get('/whatsapp-logs').catch(() => ({ data: { data: [] } })),
    ])
      .then(([settingsRes, logsRes]) => {
        if (cancelled) return;
        if (settingsRes?.data?.data) {
          setSettings(settingsRes.data.data);
        }
        if (Array.isArray(logsRes?.data?.data)) {
          setLogs(logsRes.data.data);
        }
      })
      .catch((err) => {
        if (!cancelled) {
          setNotice({
            type: 'error',
            text: err.response?.data?.message || 'Gagal memuat pengaturan WhatsApp.',
          });
        }
      })
      .finally(() => {
        if (!cancelled) {
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, []);

  const refreshLogsOnly = async () => {
    setLoadingLogs(true);
    try {
      const res = await api.get('/whatsapp-logs');
      if (Array.isArray(res?.data?.data)) {
        setLogs(res.data.data);
      }
    } catch {
      // silently ignore
    } finally {
      setLoadingLogs(false);
    }
  };

  const handleRefreshAll = async () => {
    setLoading(true);
    try {
      const [settingsRes, logsRes] = await Promise.all([
        api.get('/settings/whatsapp'),
        api.get('/whatsapp-logs').catch(() => ({ data: { data: [] } })),
      ]);

      if (settingsRes?.data?.data) {
        setSettings(settingsRes.data.data);
      }
      if (Array.isArray(logsRes?.data?.data)) {
        setLogs(logsRes.data.data);
      }
      toast.success('Pengaturan dan log berhasil disegarkan.');
    } catch (err) {
      const msg = err.response?.data?.message || 'Gagal memuat pengaturan WhatsApp.';
      setNotice({ type: 'error', text: msg });
      toast.error(msg);
    } finally {
      setLoading(false);
    }
  };

  const handleFetchGroups = async () => {
    setGroupsModalOpen(true);
    setGroupsLoading(true);
    setGroupNotice(null);

    try {
      const res = await api.get('/settings/whatsapp/groups');
      if (Array.isArray(res?.data?.data)) {
        setGroupsList(res.data.data);
      } else {
        setGroupsList([]);
      }
    } catch (err) {
      setGroupNotice({
        type: 'error',
        text: err.response?.data?.message || 'Gagal memuat daftar grup dari gateway WhatsApp.',
      });
    } finally {
      setGroupsLoading(false);
    }
  };

  const handleSaveSettings = async (e) => {
    e.preventDefault();
    if (!canManage) return;

    setSaving(true);
    setNotice(null);

    const payload = {
      provider: settings.provider,
      env_mode: settings.env_mode,
      gowa_base_url: settings.gowa_base_url,
      gowa_basic_user: settings.gowa_basic_user,
      gowa_device_id: settings.gowa_device_id,
      green_api_url: settings.green_api_url,
      green_api_media_url: settings.green_api_media_url,
      green_api_id_instance: settings.green_api_id_instance,
      cron_secret_token: settings.cron_secret_token,
      sandbox_group_id: settings.sandbox_group_id,
      division_group_id: settings.division_group_id,
      reminder_enabled: settings.reminder_enabled,
      reminder_hour: settings.reminder_hour,
    };

    if (newGowaPassInput.trim()) {
      payload.gowa_basic_pass = newGowaPassInput.trim();
    }

    if (newGreenTokenInput.trim()) {
      payload.green_api_token_instance = newGreenTokenInput.trim();
    }

    if (newTokenInput.trim()) {
      payload.fonnte_token = newTokenInput.trim();
    }

    try {
      const res = await api.post('/settings/whatsapp', payload);
      if (res?.data?.data) {
        setSettings(res.data.data);
        setNewGowaPassInput('');
        setNewGreenTokenInput('');
        setNewTokenInput('');
        const okMsg = 'Pengaturan WhatsApp Gateway dan Reminder Engine berhasil disimpan!';
        setNotice({ type: 'success', text: okMsg });
        toast.success(okMsg);
      }
    } catch (err) {
      const errMsg = err.response?.data?.message || 'Gagal menyimpan pengaturan WhatsApp.';
      setNotice({ type: 'error', text: errMsg });
      toast.error(errMsg);
    } finally {
      setSaving(false);
    }
  };

  const handleTestSendFile = async () => {
    if (!testFile) {
      toast.warning('Pilih file yang akan dikirim terlebih dahulu.');
      return;
    }

    setTestingSendFile(true);
    setTestFileResult(null);

    const formData = new FormData();
    formData.append('target_type', testTargetType);
    if (testTargetType === 'custom') {
      formData.append('custom_target', testCustomTarget);
    }
    formData.append('file', testFile);
    if (testFileCaption.trim()) {
      formData.append('caption', testFileCaption.trim());
    }

    try {
      const res = await api.post('/settings/whatsapp/test-send-file', formData, {
        headers: { 'Content-Type': 'multipart/form-data' },
      });

      const resultData = res?.data?.data || null;
      setTestFileResult(resultData);
      if (resultData?.success) {
        toast.success('Berkas uji coba berhasil diproses!');
      } else {
        toast.error(resultData?.error || 'Pengiriman berkas gagal.');
      }
      refreshLogsOnly();
    } catch (err) {
      const errMsg = err.response?.data?.message || 'Gagal mengirim file uji coba.';
      setTestFileResult({ success: false, error: errMsg });
      toast.error(errMsg);
    } finally {
      setTestingSendFile(false);
    }
  };

  const handleTestSend = async () => {
    setTestingSend(true);
    setTestResult(null);

    try {
      const res = await api.post('/settings/whatsapp/test-send', {
        target_type: testTargetType,
        custom_target: testTargetType === 'custom' ? testCustomTarget : null,
        message: testMessage,
      });

      const resultData = res?.data?.data || null;
      setTestResult(resultData);
      if (resultData?.success) {
        toast.success('Pesan uji coba berhasil diproses!');
      } else {
        toast.error(resultData?.error || 'Pengiriman pesan gagal.');
      }
      refreshLogsOnly();
    } catch (err) {
      const errMsg = err.response?.data?.message || 'Gagal mengirim pesan uji coba.';
      setTestResult({ success: false, error: errMsg });
      toast.error(errMsg);
    } finally {
      setTestingSend(false);
    }
  };

  const handleRunReminder = async (dryRun = true) => {
    setRunningReminder(true);
    setReminderResult(null);

    try {
      const res = await api.post('/settings/whatsapp/run-reminders', {
        dry_run: dryRun,
      });

      setReminderResult(res?.data?.data || null);
      if (dryRun) {
        toast.info('Pratinjau reminder (Dry Run) selesai dijalankan.');
      } else {
        toast.success('Reminder Live Dispatch berhasil dijalankan!');
        refreshLogsOnly();
      }
    } catch (err) {
      const errMsg = err.response?.data?.message || 'Gagal menjalankan proses reminder.';
      setReminderResult({ success: false, message: errMsg });
      toast.error(errMsg);
    } finally {
      setRunningReminder(false);
    }
  };

  const filteredGroups = groupsList.filter((g) => {
    const q = groupSearchQuery.toLowerCase().trim();
    if (!q) return true;
    return g.name?.toLowerCase().includes(q) || g.jid?.toLowerCase().includes(q);
  });

  const computedCronUrl =
    settings.cron_url ||
    `${window.location.origin}/api/cron/reminders?token=${settings.cron_secret_token || 'bantukoor-cron-2026'}`;

  const testTargetOptions = [
    {
      value: 'sandbox',
      label: `Grup Sandbox (${settings.sandbox_group_id || 'Belum diisi'})`,
    },
    {
      value: 'division',
      label: `Grup Divisi (${settings.division_group_id || 'Belum diisi'})`,
    },
    {
      value: 'custom',
      label: 'Target Kustom (No HP / ID Grup)',
    },
  ];

  const testSendTabs = [
    {
      key: 'text',
      label: 'Kirim Pesan Teks',
      icon: <Send className="size-3.5" />,
    },
    {
      key: 'file',
      label: 'Kirim File / Gambar / Dokumen',
      icon: <Paperclip className="size-3.5" />,
    },
  ];

  if (loading) {
    return (
      <div className="space-y-6">
        <Card>
          <CardContent className="p-6 space-y-3">
            <Text variant="mono" className="text-[#0C8C5E]">
              Memuat Pengaturan WhatsApp & Log...
            </Text>
            <Skeleton variant="text" lines={3} />
          </CardContent>
        </Card>
        <Skeleton variant="card" className="h-64" />
      </div>
    );
  }

  return (
    <div className="space-y-8">
      {/* Header Halaman */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
          <div className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider text-[#0C8C5E] font-bold">
            <Settings className="size-4" />
            <span>Integrasi Gateway & Pengingat Otomatis</span>
          </div>
          <Heading level={1} className="mt-1">
            Pengaturan WhatsApp Gateway & Reminder Engine
          </Heading>
          <Text variant="muted" className="mt-1 max-w-3xl leading-relaxed">
            Kelola konfigurasi <strong>Green-API</strong>,{' '}
            <strong>VPS Mandiri (GOWA REST API)</strong>, atau <strong>Fonnte</strong>, arsitektur
            mode pengiriman (Sandbox vs Production), jadwal cron pengingat harian pukul 12.00 WITA,
            serta penarik daftar ID grup otomatis.
          </Text>
        </div>

        <IconButton
          variant="white"
          size="md"
          icon={<RefreshCw className="size-4" />}
          onClick={handleRefreshAll}
          label="Segarkan data pengaturan"
          className="self-start sm:self-auto"
        />
      </div>

      {notice && (
        <Alert
          variant={notice.type === 'success' ? 'success' : 'danger'}
          title={notice.type === 'success' ? 'Berhasil' : 'Perhatian'}
          onClose={() => setNotice(null)}
        >
          {notice.text}
        </Alert>
      )}

      {/* SECTION 1: FORM PENGATURAN WHATSAPP & MODE LINGKUNGAN */}
      <Card>
        <CardHeader className="bg-slate-50 flex flex-wrap items-center justify-between gap-3">
          <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
            <Sliders className="size-4 text-[#0C8C5E]" />
            <span>Konfigurasi WhatsApp Gateway Provider</span>
          </CardTitle>
          <div className="flex items-center gap-2 text-xs font-mono">
            <Text variant="muted">Mode Saat Ini:</Text>
            <Badge variant={settings.env_mode === 'sandbox' ? 'warning' : 'success'}>
              {settings.env_mode === 'sandbox' ? 'Sandbox (Uji Coba)' : 'Production (Grup Resmi)'}
            </Badge>
          </div>
        </CardHeader>

        <CardContent className="p-6">
          <form onSubmit={handleSaveSettings} className="space-y-6">
            {/* Mode Lingkungan Switcher */}
            <div>
              <Text variant="label" className="mb-2 block">
                Mode Lingkungan Pengiriman WhatsApp
              </Text>
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <label
                  className={`p-4 border cursor-pointer flex items-start gap-3 transition-colors ${
                    settings.env_mode === 'sandbox'
                      ? 'border-amber-500 bg-amber-50/50'
                      : 'border-slate-200 bg-white hover:border-slate-400'
                  }`}
                >
                  <input
                    type="radio"
                    name="env_mode"
                    value="sandbox"
                    checked={settings.env_mode === 'sandbox'}
                    onChange={() => setSettings({ ...settings, env_mode: 'sandbox' })}
                    className="mt-1 accent-[#0C8C5E]"
                  />
                  <div>
                    <div className="text-xs font-bold text-slate-900">
                      Mode Sandbox (Rekomendasi Pengujian)
                    </div>
                    <Text variant="muted" className="text-[11px] mt-1 leading-relaxed">
                      Seluruh pesan (tugas acara maupun divisi) dialihkan ke satu{' '}
                      <strong>Grup Sandbox</strong> khusus dengan awalan header{' '}
                      <code>[SANDBOX MODE | Target Production: ...]</code>. Mencegah spam ke grup
                      resmi panitia saat pengembangan.
                    </Text>
                  </div>
                </label>

                <label
                  className={`p-4 border cursor-pointer flex items-start gap-3 transition-colors ${
                    settings.env_mode === 'production'
                      ? 'border-[#0C8C5E] bg-[#0C8C5E]/5'
                      : 'border-slate-200 bg-white hover:border-slate-400'
                  }`}
                >
                  <input
                    type="radio"
                    name="env_mode"
                    value="production"
                    checked={settings.env_mode === 'production'}
                    onChange={() => setSettings({ ...settings, env_mode: 'production' })}
                    className="mt-1 accent-[#0C8C5E]"
                  />
                  <div>
                    <div className="text-xs font-bold text-slate-900">
                      Mode Production (Operasional Nyata)
                    </div>
                    <Text variant="muted" className="text-[11px] mt-1 leading-relaxed">
                      Pesan dikirimkan langsung ke masing-masing{' '}
                      <strong>ID Grup WhatsApp Acara Kepanitiaan</strong> terkait atau Grup Divisi
                      resmi. Pastikan seluruh panitia siap menerima notifikasi.
                    </Text>
                  </div>
                </label>
              </div>
            </div>

            {/* Pemilih Provider WhatsApp */}
            <div className="border border-slate-300 p-4 bg-slate-50/70 space-y-4">
              <div>
                <Select
                  label="Pilihan Provider WhatsApp Gateway"
                  value={settings.provider}
                  onChange={(e) => setSettings({ ...settings, provider: e.target.value })}
                  options={PROVIDER_OPTIONS}
                  wrapperClassName="w-full md:w-[460px]"
                  hint={
                    settings.provider === 'green_api'
                      ? 'Menggunakan gateway Green-API (green-api.com). Gratis tanpa watermark, mendukung kirim teks, file/dokumen/gambar, dan penarikan daftar grup otomatis.'
                      : settings.provider === 'gowa'
                      ? 'Menggunakan server VPS mandiri (go-whatsapp-web-multidevice). Gratis, tanpa batas kuota harian, dan mendukung penarikan daftar grup.'
                      : settings.provider === 'fonnte'
                      ? 'Menggunakan layanan cloud pihak ketiga Fonnte API dengan kuota pesan berbayar/terbatas.'
                      : 'Seluruh pesan hanya dicatat di tabel riwayat log lokal tanpa dikirimkan ke WhatsApp.'
                  }
                />
              </div>

              {/* FIELD KHUSUS GREEN-API */}
              {settings.provider === 'green_api' && (
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t border-slate-200 bg-white p-4">
                  <Input
                    label="ID Instance Green-API"
                    leftIcon={<Server className="size-3.5 text-[#0C8C5E]" />}
                    value={settings.green_api_id_instance || ''}
                    onChange={(e) =>
                      setSettings({ ...settings, green_api_id_instance: e.target.value })
                    }
                    placeholder="Contoh: 710722801308"
                    className="font-mono"
                    hint="ID instance WhatsApp yang terdaftar di konsol Green-API."
                  />

                  <div className="space-y-1.5">
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700 flex items-center gap-1.5">
                        <Key className="size-3.5 text-[#0C8C5E]" />
                        <span>API Token Instance Green-API</span>
                      </span>
                      <StatusDot
                        tone={settings.has_green_api_token ? 'success' : 'warning'}
                        pulse={Boolean(settings.has_green_api_token)}
                        label={
                          settings.has_green_api_token
                            ? `Tersimpan (${settings.green_api_token_instance_masked || '••••••••'})`
                            : 'Belum Terisi'
                        }
                      />
                    </div>
                    <Input
                      type="password"
                      value={newGreenTokenInput}
                      onChange={(e) => setNewGreenTokenInput(e.target.value)}
                      placeholder="Tempel API Token Instance baru jika ingin mengganti..."
                      className="font-mono"
                    />
                  </div>

                  <Input
                    type="url"
                    label="Base API URL (Teks & Grup)"
                    leftIcon={<Globe className="size-3.5 text-[#0C8C5E]" />}
                    value={settings.green_api_url || ''}
                    onChange={(e) => setSettings({ ...settings, green_api_url: e.target.value })}
                    placeholder="https://7107.api.greenapi.com"
                    className="font-mono"
                    hint="Default Klaster: https://7107.api.greenapi.com (atau https://api.green-api.com)."
                  />

                  <Input
                    type="url"
                    label="Media Upload API URL (File & Gambar)"
                    leftIcon={<Paperclip className="size-3.5 text-[#0C8C5E]" />}
                    value={settings.green_api_media_url || ''}
                    onChange={(e) =>
                      setSettings({ ...settings, green_api_media_url: e.target.value })
                    }
                    placeholder="https://7107.api.greenapi.com"
                    className="font-mono"
                    hint="Default Klaster: https://7107.api.greenapi.com (atau https://media.green-api.com)."
                  />
                </div>
              )}

              {/* FIELD KHUSUS GOWA VPS */}
              {settings.provider === 'gowa' && (
                <div className="grid grid-cols-1 md:grid-cols-2 gap-4 pt-4 border-t border-slate-200 bg-white p-4">
                  <Input
                    type="url"
                    label="Base URL Gateway VPS (GOWA)"
                    leftIcon={<Globe className="size-3.5 text-[#0C8C5E]" />}
                    value={settings.gowa_base_url || ''}
                    onChange={(e) => setSettings({ ...settings, gowa_base_url: e.target.value })}
                    placeholder="https://wa.sumestawsome.xyz"
                    className="font-mono"
                    hint="URL endpoint REST API GOWA yang berjalan di server VPS."
                  />

                  <Input
                    label="Device ID (Perangkat Terhubung)"
                    leftIcon={<Server className="size-3.5 text-[#0C8C5E]" />}
                    value={settings.gowa_device_id || ''}
                    onChange={(e) => setSettings({ ...settings, gowa_device_id: e.target.value })}
                    placeholder="bacba13d-220a-4338-bd87-d5d4ba433f62"
                    className="font-mono"
                    hint="Header X-Device-Id untuk multi-device routing."
                  />

                  <Input
                    label="HTTP Basic Auth Username"
                    leftIcon={<Shield className="size-3.5 text-[#0C8C5E]" />}
                    value={settings.gowa_basic_user || ''}
                    onChange={(e) => setSettings({ ...settings, gowa_basic_user: e.target.value })}
                    placeholder="bantukoor"
                    className="font-mono"
                  />

                  <div className="space-y-1.5">
                    <div className="flex items-center justify-between gap-2">
                      <span className="text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700 flex items-center gap-1.5">
                        <Key className="size-3.5 text-[#0C8C5E]" />
                        <span>HTTP Basic Auth Password</span>
                      </span>
                      <StatusDot
                        tone={settings.has_gowa_pass ? 'success' : 'warning'}
                        label={settings.has_gowa_pass ? 'Tersimpan' : 'Belum Terisi'}
                      />
                    </div>
                    <Input
                      type="password"
                      value={newGowaPassInput}
                      onChange={(e) => setNewGowaPassInput(e.target.value)}
                      placeholder="Ketik password baru jika ingin mengubah..."
                      className="font-mono"
                    />
                  </div>
                </div>
              )}

              {/* FIELD KHUSUS FONNTE */}
              {settings.provider === 'fonnte' && (
                <div className="pt-4 border-t border-slate-200 bg-white p-4 space-y-2">
                  <div className="flex flex-wrap items-center justify-between gap-2 max-w-md">
                    <Text variant="label">Token API Fonnte</Text>
                    <StatusDot
                      tone={settings.has_fonnte_token ? 'success' : 'warning'}
                      label={settings.fonnte_token_masked || 'Belum Terisi'}
                    />
                  </div>
                  <Input
                    value={newTokenInput}
                    onChange={(e) => setNewTokenInput(e.target.value)}
                    placeholder="Tempel token Fonnte baru jika ingin mengganti..."
                    className="font-mono"
                    wrapperClassName="max-w-md"
                  />
                </div>
              )}
            </div>

            {/* Group IDs & Helper Daftar Grup */}
            <div className="space-y-4">
              <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2">
                <Text variant="label">Alamat Tujuan Grup WhatsApp (ID @g.us)</Text>

                <Button
                  type="button"
                  variant="black"
                  size="sm"
                  onClick={handleFetchGroups}
                  leftIcon={<Users className="size-3.5 text-[#F97316]" />}
                  className="self-start sm:self-auto"
                >
                  Muat Daftar Grup WA ({settings.provider === 'green_api' ? 'Green-API' : 'VPS'})
                </Button>
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
                <Input
                  label="ID Grup WhatsApp Sandbox (Uji Coba)"
                  value={settings.sandbox_group_id || ''}
                  onChange={(e) => setSettings({ ...settings, sandbox_group_id: e.target.value })}
                  placeholder="Contoh: 120363406824082148@g.us"
                  className="font-mono"
                  hint="ID grup penampung seluruh pesan saat Mode Sandbox aktif."
                />

                <Input
                  label="ID Grup WhatsApp Divisi (Production Fallback)"
                  value={settings.division_group_id || ''}
                  onChange={(e) => setSettings({ ...settings, division_group_id: e.target.value })}
                  placeholder="Contoh: 120363024859999888@g.us"
                  className="font-mono"
                  hint="ID grup resmi Divisi Humas & Media Kreatif (digunakan untuk tugas divisi atau jika acara belum diatur)."
                />
              </div>
            </div>

            {/* Pengaturan Cron Reminder Harian & URL HTTP Cron */}
            <div className="p-4 bg-slate-50 border border-slate-200 space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-3">
                <div>
                  <div className="text-xs font-bold text-slate-900">
                    Jadwal Reminder Engine Harian (Cron Job)
                  </div>
                  <Text variant="muted" className="text-[11px] mt-0.5">
                    Secara otomatis merangkum tugas yang mendekati deadline (H-7, H-5, H-3, H-1,
                    Hari-H, Overdue) per grup WhatsApp.
                  </Text>
                </div>

                <Checkbox
                  checked={Boolean(settings.reminder_enabled)}
                  onChange={(checked) => setSettings({ ...settings, reminder_enabled: checked })}
                  label={
                    <span className="font-mono font-bold">
                      {settings.reminder_enabled ? 'AKTIF' : 'NONAKTIF'}
                    </span>
                  }
                />
              </div>

              <div className="flex flex-wrap items-center gap-3 pt-1 text-xs">
                <Text variant="mono" className="text-slate-600">
                  Jam Eksekusi Harian:
                </Text>
                <Input
                  value={settings.reminder_hour}
                  onChange={(e) => setSettings({ ...settings, reminder_hour: e.target.value })}
                  placeholder="12:00"
                  wrapperClassName="w-28"
                  className="h-8 font-mono text-xs"
                />
                <Text variant="muted" className="text-[11px]">
                  WITA (Asia/Makassar)
                </Text>
              </div>

              <Divider label="URL Pemicu HTTP Cron" />

              {/* Kotak URL Pemicu HTTP Cron Eksternal */}
              <div className="space-y-3">
                <div className="flex items-center gap-1.5 text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700">
                  <Globe className="size-3.5 text-[#0C8C5E]" />
                  <span>URL Pemicu HTTP Cron Job (Cron-Job.org / cPanel / Webhook)</span>
                </div>
                <Text variant="muted" className="text-[11px]">
                  Gunakan URL ini di layanan seperti <strong>cron-job.org</strong>, EasyCron, atau
                  cPanel untuk memicu reminder harian otomatis tepat pukul 12.00 WITA.
                </Text>

                <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                  <div className="flex-1 bg-white border border-slate-300 px-3 py-2 text-xs font-mono text-slate-800 break-all select-all">
                    {computedCronUrl}
                  </div>
                  <CopyButton
                    value={computedCronUrl}
                    label="Salin URL Cron"
                    copiedLabel="URL Cron Tersalin"
                    variant="black"
                    size="md"
                    onCopied={() => toast.success('URL Cron berhasil disalin ke clipboard!')}
                  />
                </div>

                <div className="grid grid-cols-1 md:grid-cols-2 gap-4 items-end pt-1">
                  <Input
                    label="Secret Token Cron (Proteksi Endpoint)"
                    value={settings.cron_secret_token || ''}
                    onChange={(e) => setSettings({ ...settings, cron_secret_token: e.target.value })}
                    placeholder="bantukoor-cron-2026"
                    className="font-mono"
                  />

                  <CodeBlock
                    title="Contoh Pemicu cPanel / Terminal"
                    language="bash"
                    code={`curl -s -X POST "${computedCronUrl}"`}
                    onCopied={() => toast.success('Perintah cURL tersalin!')}
                  />
                </div>
              </div>
            </div>

            {/* Ringkasan Status Grup Tiap Acara */}
            <div className="space-y-2">
              <Text variant="label">
                Status ID Grup WhatsApp Acara Kepanitiaan (Dinamis)
              </Text>
              {settings.events && settings.events.length > 0 ? (
                <Table>
                  <TableHead>
                    <TableRow>
                      <TableHeaderCell>Nama Acara</TableHeaderCell>
                      <TableHeaderCell>Status</TableHeaderCell>
                      <TableHeaderCell>ID Grup WhatsApp (Production)</TableHeaderCell>
                      <TableHeaderCell>Label Grup</TableHeaderCell>
                      <TableHeaderCell className="text-right">Progres</TableHeaderCell>
                    </TableRow>
                  </TableHead>
                  <TableBody>
                    {settings.events.map((ev) => (
                      <TableRow key={ev.id}>
                        <TableCell className="font-bold text-slate-900">{ev.name}</TableCell>
                        <TableCell>
                          <Badge variant="neutral">{ev.status}</Badge>
                        </TableCell>
                        <TableCell className="font-mono">
                          {ev.whatsapp_group_id ? (
                            <span className="text-[#0C8C5E] font-bold">
                              {ev.whatsapp_group_id}
                            </span>
                          ) : (
                            <Text variant="muted" className="italic">
                              Belum diatur
                            </Text>
                          )}
                        </TableCell>
                        <TableCell className="text-slate-600">
                          {ev.whatsapp_group_name || '-'}
                        </TableCell>
                        <TableCell className="text-right font-mono tabular-nums font-bold text-slate-800">
                          {ev.progress_percentage || 0}%
                        </TableCell>
                      </TableRow>
                    ))}
                  </TableBody>
                </Table>
              ) : (
                <EmptyState
                  icon={<Users className="size-5" />}
                  title="Belum ada acara terdaftar di sistem"
                  description="Buat acara di menu Acara Kepanitiaan untuk menghubungkan grup WhatsApp."
                />
              )}
            </div>

            {/* Tombol Simpan */}
            {canManage && (
              <div className="flex justify-end pt-4 border-t border-slate-200">
                <Button
                  type="submit"
                  variant="primary"
                  size="md"
                  loading={saving}
                  leftIcon={<Check className="size-4" />}
                >
                  Simpan Seluruh Pengaturan
                </Button>
              </div>
            )}
          </form>
        </CardContent>
      </Card>

      {/* SECTION 2: SIMULASI REMINDER ENGINE (H-7 S.D. OVERDUE) */}
      <Card>
        <CardHeader className="bg-slate-50 flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
            <Clock className="size-4 text-[#F97316]" />
            <span>Simulasi Reminder Engine (H-7, H-5, H-3, H-1, Hari-H, Overdue)</span>
          </CardTitle>
          <Badge variant="neutral">Cron Terjadwal: 12:00 WITA</Badge>
        </CardHeader>

        <CardContent className="p-6 space-y-6">
          <Alert variant="info" title="Cara Kerja Mesin Pengingat">
            <ul className="list-disc list-inside space-y-1">
              <li>
                <strong>Cron Harian 12:00 WITA:</strong> Memindai seluruh tugas aktif yang memiliki
                tenggat waktu, mengelompokkan tugas per Acara / Divisi, dan menyusun pesan rekap
                ringkas.
              </li>
              <li>
                <strong>Milestone Valid:</strong> <code>[OVERDUE]</code> (lewat tenggat),{' '}
                <code>[HARI-H]</code> (hari ini), <code>[H-1]</code> (besok), <code>[H-3]</code> (3
                hari lagi), <code>[H-5]</code> (5 hari lagi), <code>[H-7]</code> (1 minggu lagi).
              </li>
              <li>
                <strong>Anti-Spam Cerdas:</strong> Tugas yang sudah pernah diingatkan pada tanggal
                hari ini untuk milestone yang sama tidak akan dikirim ulang.
              </li>
              <li>
                <strong>Pemicu Instan:</strong> Tugas baru/edit yang dibuat dengan tenggat mendesak
                (H-7, H-5, H-3, H-1, Hari-H, atau Overdue) langsung dikirim saat itu juga tanpa
                menunggu jam 12 siang.
              </li>
            </ul>
          </Alert>

          <div className="flex flex-wrap items-center gap-3">
            <Button
              variant="black"
              size="md"
              onClick={() => handleRunReminder(true)}
              loading={runningReminder}
              leftIcon={<Terminal className="size-4" />}
            >
              Pratinjau Reminder (Dry Run - Tanpa Kirim)
            </Button>

            {canManage && (
              <Button
                variant="secondary"
                size="md"
                onClick={() => setLiveReminderConfirmOpen(true)}
                loading={runningReminder}
                leftIcon={<Send className="size-4" />}
              >
                Jalankan & Kirim Reminder Sekarang (Live Dispatch)
              </Button>
            )}
          </div>

          {/* Hasil Simulasi / Pratinjau */}
          {reminderResult && (
            <div className="border border-slate-300 p-4 bg-slate-50/70 space-y-4">
              <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
                <div className="text-xs font-mono font-bold text-slate-900 flex items-center gap-2">
                  <span>Hasil Eksekusi:</span>
                  <Badge variant={reminderResult.dry_run ? 'warning' : 'success'}>
                    {reminderResult.dry_run
                      ? 'Dry Run (Pratinjau Saja)'
                      : 'Live Dispatch (Terkirim)'}
                  </Badge>
                </div>
                <Text variant="mono" className="text-xs tabular-nums">
                  Tugas Masuk Milestone: <strong>{reminderResult.tasks_count || 0}</strong> | Total
                  Grup: <strong>{reminderResult.groups_count || 0}</strong> | Dilewati Anti-Spam:{' '}
                  <strong>{reminderResult.skipped_anti_spam || 0}</strong>
                </Text>
              </div>

              {reminderResult.dispatches && reminderResult.dispatches.length > 0 ? (
                <div className="space-y-4">
                  {reminderResult.dispatches.map((d, idx) => (
                    <Card key={idx} className="border border-slate-300">
                      <CardContent className="p-4 space-y-2">
                        <div className="flex flex-wrap items-center justify-between gap-2 text-xs">
                          <div className="font-bold text-slate-900">
                            {d.context_label}{' '}
                            <span className="font-mono text-slate-500">
                              ({d.target || 'Target Kosong'})
                            </span>
                          </div>
                          <div className="flex items-center gap-2">
                            <Badge variant="neutral">
                              {d.tasks_count} tugas | {d.status}
                            </Badge>
                            <CopyButton
                              value={d.message_preview || ''}
                              label="Salin Pesan"
                              copiedLabel="Tersalin!"
                              size="sm"
                              onCopied={() => toast.success('Pesan reminder berhasil disalin!')}
                            />
                          </div>
                        </div>

                        <CodeBlock
                          title="Pratinjau Pesan WhatsApp"
                          language="text"
                          code={d.message_preview || ''}
                          onCopied={() => toast.success('Pesan reminder berhasil disalin!')}
                        />
                      </CardContent>
                    </Card>
                  ))}
                </div>
              ) : (
                <Alert variant="info">
                  {reminderResult.message ||
                    'Tidak ada tugas yang masuk dalam milestone reminder hari ini.'}
                </Alert>
              )}
            </div>
          )}
        </CardContent>
      </Card>

      {/* SECTION 3: FORM UJI COBA KIRIM PESAN & FILE CEPAT */}
      <Card>
        <CardHeader className="bg-slate-50 flex flex-wrap items-center justify-between gap-2">
          <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
            <Send className="size-4 text-[#0C8C5E]" />
            <span>Uji Coba Pengiriman WhatsApp Gateway (Teks & File)</span>
          </CardTitle>
          <Badge variant="outline">
            Provider Aktif: {settings.provider?.toUpperCase()}
          </Badge>
        </CardHeader>

        <CardContent className="p-6 space-y-5">
          <Tabs
            variant="underline"
            activeTab={testSendTab}
            onChange={setTestSendTab}
            tabs={testSendTabs}
          />

          {/* Target Selector (Shared between text & file) */}
          <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
            <Select
              label="Pilih Target Pengiriman"
              value={testTargetType}
              onChange={(e) => setTestTargetType(e.target.value)}
              options={testTargetOptions}
            />

            {testTargetType === 'custom' && (
              <div className="md:col-span-2">
                <Input
                  label="Nomor HP / ID Grup Kustom"
                  value={testCustomTarget}
                  onChange={(e) => setTestCustomTarget(e.target.value)}
                  placeholder="08123456789 atau 120363...@g.us"
                  className="font-mono"
                />
              </div>
            )}
          </div>

          {/* TAB 1: KIRIM PESAN TEKS */}
          {testSendTab === 'text' && (
            <div className="space-y-4">
              <Textarea
                label="Isi Pesan Uji Coba"
                rows={3}
                value={testMessage}
                onChange={(e) => setTestMessage(e.target.value)}
                className="font-mono"
              />

              <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                <Text variant="mono" className="text-[11px]">
                  Catatan: Pesan akan otomatis diberi prefix [SANDBOX MODE] jika mode sandbox aktif.
                </Text>

                <Button
                  variant="primary"
                  size="md"
                  onClick={handleTestSend}
                  loading={testingSend}
                  leftIcon={<Send className="size-3.5" />}
                >
                  Kirim Pesan Uji Coba
                </Button>
              </div>

              {testResult && (
                <Alert
                  variant={testResult.success ? 'success' : 'danger'}
                  title={testResult.success ? 'Pesan Berhasil Diproses!' : 'Pengiriman Gagal!'}
                >
                  <div className="font-mono text-[11px] space-y-0.5">
                    <div>Status: {testResult.status || 'failed'}</div>
                    <div>Target: {testResult.target}</div>
                    {testResult.error && (
                      <div className="font-bold mt-1">Error: {testResult.error}</div>
                    )}
                  </div>
                </Alert>
              )}
            </div>
          )}

          {/* TAB 2: KIRIM FILE / DOKUMEN / GAMBAR */}
          {testSendTab === 'file' && (
            <div className="space-y-4">
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <FileUploadZone
                  label="Pilih Berkas / File Lampiran (Maks 10 MB)"
                  hint="Mendukung berkas PDF, DOCX, ZIP, PNG, JPG, dan berkas umum lainnya."
                  file={testFile}
                  onFileSelect={setTestFile}
                />

                <Textarea
                  label="Keterangan / Caption Berkas (Opsional)"
                  rows={5}
                  value={testFileCaption}
                  onChange={(e) => setTestFileCaption(e.target.value)}
                  placeholder="Tuliskan keterangan berkas di sini..."
                  className="font-mono"
                />
              </div>

              <div className="flex flex-wrap items-center justify-between gap-3 pt-2">
                <Text variant="mono" className="text-[11px]">
                  Pengiriman berkas didukung penuh oleh <strong>Green-API</strong> dan{' '}
                  <strong>GOWA VPS</strong>.
                </Text>

                <Button
                  variant="primary"
                  size="md"
                  onClick={handleTestSendFile}
                  loading={testingSendFile}
                  disabled={!testFile}
                  leftIcon={<Paperclip className="size-3.5" />}
                >
                  Kirim Berkas Uji Coba
                </Button>
              </div>

              {testFileResult && (
                <Alert
                  variant={testFileResult.success ? 'success' : 'danger'}
                  title={
                    testFileResult.success
                      ? 'Berkas Berhasil Terkirim!'
                      : 'Pengiriman Berkas Gagal!'
                  }
                >
                  <div className="font-mono text-[11px] space-y-0.5">
                    <div>Status: {testFileResult.status || 'failed'}</div>
                    <div>Target: {testFileResult.target}</div>
                    {testFileResult.error && (
                      <div className="font-bold mt-1">Error: {testFileResult.error}</div>
                    )}
                  </div>
                </Alert>
              )}
            </div>
          )}
        </CardContent>
      </Card>

      {/* SECTION 4: RIWAYAT LOG WHATSAPP */}
      <Card>
        <CardHeader className="bg-slate-50 flex items-center justify-between gap-2">
          <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
            <MessageSquare className="size-4 text-slate-700" />
            <span>Riwayat Pengiriman WhatsApp (30 Terakhir)</span>
          </CardTitle>
          <IconButton
            variant="white"
            size="sm"
            icon={<RefreshCw className={`size-3.5 ${loadingLogs ? 'animate-spin' : ''}`} />}
            onClick={refreshLogsOnly}
            loading={loadingLogs}
            label="Segarkan log pengiriman"
          />
        </CardHeader>

        <CardContent className="p-0">
          {logs.length === 0 ? (
            <div className="p-6">
              <EmptyState
                icon={<MessageSquare className="size-6" />}
                title="Belum ada catatan log pengiriman"
                description="Riwayat pesan WhatsApp keluar akan tampil otomatis di sini."
              />
            </div>
          ) : (
            <Table>
              <TableHead>
                <TableRow>
                  <TableHeaderCell>Waktu (WITA)</TableHeaderCell>
                  <TableHeaderCell>Provider</TableHeaderCell>
                  <TableHeaderCell>Tipe</TableHeaderCell>
                  <TableHeaderCell>Milestone</TableHeaderCell>
                  <TableHeaderCell>Status</TableHeaderCell>
                  <TableHeaderCell>Penerima</TableHeaderCell>
                  <TableHeaderCell>Ringkasan Pesan</TableHeaderCell>
                  <TableHeaderCell className="text-right">Aksi</TableHeaderCell>
                </TableRow>
              </TableHead>
              <TableBody>
                {logs.map((log) => {
                  const dateStr = log.sent_at || log.created_at;
                  const formattedTime = dateStr
                    ? new Date(dateStr).toLocaleString('id-ID', {
                        day: '2-digit',
                        month: 'short',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit',
                      })
                    : '-';

                  return (
                    <TableRow key={log.id}>
                      <TableCell className="font-mono text-[11px] tabular-nums text-slate-600 whitespace-nowrap">
                        {formattedTime}
                      </TableCell>
                      <TableCell className="font-mono text-[11px] uppercase font-bold text-slate-700">
                        {log.provider || 'gowa'}
                      </TableCell>
                      <TableCell className="font-mono text-[11px] uppercase font-semibold text-slate-600">
                        {log.type}
                      </TableCell>
                      <TableCell>
                        {log.milestone ? (
                          <Badge variant="neutral">{log.milestone}</Badge>
                        ) : (
                          <Text variant="muted">-</Text>
                        )}
                      </TableCell>
                      <TableCell className="whitespace-nowrap">
                        <Badge variant={getLogStatusVariant(log.status)}>{log.status}</Badge>
                      </TableCell>
                      <TableCell
                        className="font-mono text-[11px] text-slate-800 max-w-[150px] truncate"
                        title={log.recipient}
                      >
                        {log.recipient}
                      </TableCell>
                      <TableCell
                        className="text-slate-600 max-w-[280px] truncate"
                        title={log.message}
                      >
                        {log.message?.slice(0, 70)}...
                      </TableCell>
                      <TableCell className="text-right whitespace-nowrap">
                        <Button
                          variant="white"
                          size="sm"
                          onClick={() => setActiveLogModal(log)}
                          leftIcon={<Eye className="size-3" />}
                        >
                          Lihat Pesan
                        </Button>
                      </TableCell>
                    </TableRow>
                  );
                })}
              </TableBody>
            </Table>
          )}
        </CardContent>
      </Card>

      {/* MODAL PENARIK DAFTAR GRUP WHATSAPP */}
      <Modal
        isOpen={groupsModalOpen}
        onClose={() => setGroupsModalOpen(false)}
        title="Pilih Grup untuk Dijadikan Sandbox atau Salin ID @g.us"
        subtitle={`DAFTAR GRUP WHATSAPP DARI ${
          settings.provider === 'green_api' ? 'GREEN-API' : 'VPS (GOWA)'
        }`}
        size="xl"
        footer={
          <div className="w-full flex items-center justify-between gap-2">
            <Text variant="mono" className="text-xs">
              Total Grup: {filteredGroups.length} grup
            </Text>
            <Button variant="white" size="sm" onClick={() => setGroupsModalOpen(false)}>
              Tutup
            </Button>
          </div>
        }
      >
        <div className="space-y-4">
          <div className="flex flex-wrap items-center gap-3">
            <SearchInput
              value={groupSearchQuery}
              onChange={(val) => setGroupSearchQuery(val)}
              onClear={() => setGroupSearchQuery('')}
              placeholder="Cari nama grup atau ID JID..."
              className="flex-1 min-w-[220px]"
            />

            <Button
              variant="white"
              size="sm"
              onClick={handleFetchGroups}
              loading={groupsLoading}
              leftIcon={<RefreshCw className="size-3.5" />}
            >
              Muat Ulang
            </Button>
          </div>

          {groupNotice && <Alert variant="danger">{groupNotice.text}</Alert>}

          <div className="max-h-[55vh] overflow-y-auto space-y-2 pr-1">
            {groupsLoading ? (
              <div className="space-y-3 py-4">
                <Text variant="mono" className="text-xs text-center block text-[#0C8C5E]">
                  Menghubungi Server{' '}
                  {settings.provider === 'green_api' ? 'Green-API' : 'VPS GOWA'}...
                </Text>
                <Skeleton variant="card" />
                <Skeleton variant="card" />
              </div>
            ) : filteredGroups.length === 0 ? (
              <EmptyState
                icon={<Users className="size-6" />}
                title={
                  groupSearchQuery
                    ? 'Grup tidak ditemukan'
                    : 'Tidak ada grup WhatsApp yang ditemukan'
                }
                description={
                  groupSearchQuery
                    ? 'Tidak ada grup yang sesuai dengan kata kunci pencarian.'
                    : 'Pastikan akun WhatsApp pada instance sudah tergabung di dalam grup.'
                }
              />
            ) : (
              filteredGroups.map((g, idx) => (
                <Card key={g.jid || idx} className="hover:border-slate-900">
                  <CardContent className="p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div className="min-w-0 flex-1">
                      <div className="text-xs font-bold text-slate-900 truncate">{g.name}</div>
                      <Text variant="mono" className="text-[11px] truncate mt-0.5 block">
                        {g.jid}
                      </Text>
                      {g.topic && (
                        <Text variant="muted" className="text-[11px] italic truncate mt-0.5 block">
                          {g.topic}
                        </Text>
                      )}
                    </div>

                    <div className="flex flex-wrap items-center gap-2 shrink-0">
                      <Button
                        variant="secondary"
                        size="sm"
                        onClick={() => {
                          setSettings((prev) => ({ ...prev, sandbox_group_id: g.jid }));
                          setGroupsModalOpen(false);
                          const msg = `ID Grup "${g.name}" (${g.jid}) berhasil dipilih sebagai Grup Sandbox. Jangan lupa klik "Simpan Seluruh Pengaturan"!`;
                          setNotice({ type: 'success', text: msg });
                          toast.success('Grup Sandbox dipilih.');
                        }}
                      >
                        Pilih sbg Sandbox
                      </Button>

                      <Button
                        variant="black"
                        size="sm"
                        onClick={() => {
                          setSettings((prev) => ({ ...prev, division_group_id: g.jid }));
                          setGroupsModalOpen(false);
                          const msg = `ID Grup "${g.name}" (${g.jid}) berhasil dipilih sebagai Grup Divisi. Jangan lupa klik "Simpan Seluruh Pengaturan"!`;
                          setNotice({ type: 'success', text: msg });
                          toast.success('Grup Divisi dipilih.');
                        }}
                      >
                        Pilih sbg Divisi
                      </Button>

                      <CopyButton
                        value={g.jid}
                        label="Salin ID"
                        copiedLabel="Tersalin"
                        size="sm"
                        onCopied={() => toast.success(`ID Grup ${g.jid} berhasil disalin!`)}
                      />
                    </div>
                  </CardContent>
                </Card>
              ))
            )}
          </div>
        </div>
      </Modal>

      {/* MODAL DETAIL PESAN LOG */}
      <Modal
        isOpen={Boolean(activeLogModal)}
        onClose={() => setActiveLogModal(null)}
        title={`Detail Pengiriman WhatsApp #${activeLogModal?.id || ''}`}
        subtitle="LOG WHATSAPP GATEWAY"
        size="lg"
        footer={
          <Button variant="white" size="sm" onClick={() => setActiveLogModal(null)}>
            Tutup
          </Button>
        }
      >
        {activeLogModal && (
          <div className="space-y-4">
            <div className="grid grid-cols-2 gap-2 text-xs font-mono bg-slate-50 p-3 border border-slate-200">
              <div>
                Provider: <strong>{activeLogModal.provider?.toUpperCase()}</strong>
              </div>
              <div>
                Tipe: <strong>{activeLogModal.type}</strong>
              </div>
              <div>
                Status: <strong>{activeLogModal.status}</strong>
              </div>
              <div>
                Mode: <strong>{activeLogModal.environment}</strong>
              </div>
              <div className="col-span-2">
                Target: <strong>{activeLogModal.recipient}</strong>
              </div>
            </div>

            <CodeBlock
              title="Teks Pesan Lengkap"
              language="text"
              code={activeLogModal.message || ''}
              onCopied={() => toast.success('Teks pesan berhasil disalin!')}
            />

            {activeLogModal.response_payload && (
              <CodeBlock
                title="Response Payload"
                language="json"
                code={activeLogModal.response_payload}
                onCopied={() => toast.success('Payload berhasil disalin!')}
              />
            )}
          </div>
        )}
      </Modal>

      {/* KONFIRMASI LIVE DISPATCH REMINDER */}
      <ConfirmDialog
        isOpen={liveReminderConfirmOpen}
        onClose={() => !runningReminder && setLiveReminderConfirmOpen(false)}
        onConfirm={() => {
          setLiveReminderConfirmOpen(false);
          handleRunReminder(false);
        }}
        title="Konfirmasi Kirim Reminder Sekarang"
        description="PENTING: Apakah Anda yakin ingin mengirim pesan reminder sekarang ke grup WhatsApp sesuai mode pengiriman aktif?"
        variant="warning"
        confirmLabel="Ya, Kirim Reminder"
        loading={runningReminder}
      />
    </div>
  );
}
