import { useEffect, useState } from 'react';
import {
  Activity,
  Bot,
  Check,
  Clock,
  ExternalLink,
  Eye,
  Globe,
  Key,
  Lock,
  MessageSquare,
  Paperclip,
  Play,
  RefreshCw,
  Send,
  Server,
  Settings,
  Shield,
  Sliders,
  Sparkles,
  Terminal,
  Trash2,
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
import { cachedGet } from '../lib/queryCache';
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
  if (status === 'blocked_by_allowlist') return 'warning';
  return 'danger';
}

function getAiStatusBadgeVariant(uiBadge) {
  if (uiBadge === 'ACTIVE') return 'success';
  if (uiBadge === 'READY') return 'primary';
  if (uiBadge === 'STANDBY') return 'neutral';
  if (uiBadge === 'RATE LIMITED' || uiBadge === 'NOT CONFIGURED') return 'warning';
  if (uiBadge === 'DISABLED') return 'outline';
  return 'danger';
}

const AI_SIM_PROVIDER_OPTIONS = [
  { value: 'auto', label: 'Auto Provider Selection (Gemini -> Groq -> Fallback)' },
  { value: 'gemini', label: 'Test Gemini Saja (Probe/Run Gemini)' },
  { value: 'groq', label: 'Test Groq Saja (Probe/Run Groq)' },
];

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
    cron_secret_token: '',
    cron_url: '',
    wa_webhook_secret: '',
    webhook_url: '',
    groq_api_key_masked: '',
    has_groq_api_key: false,
    groq_model: 'openai/gpt-oss-120b',
    groq_enabled: true,
    gemini_api_key_masked: '',
    has_gemini_api_key: false,
    gemini_model: 'gemini-3.5-flash-lite',
    gemini_enabled: true,
    ai_health_check_interval_minutes: 15,
    ai_overview: null,
    fonnte_token_masked: '',
    has_fonnte_token: false,
    sandbox_group_id: '120363432766465224@g.us',
    division_group_id: '',
    reminder_enabled: true,
    reminder_hour: '12:00',
    strict_allowlist_enabled: true,
    allowed_targets: '120363432766465224@g.us',
    events: [],
  });

  // Input password / token baru
  const [newGowaPassInput, setNewGowaPassInput] = useState('');
  const [newGreenTokenInput, setNewGreenTokenInput] = useState('');
  const [newTokenInput, setNewTokenInput] = useState('');
  const [newGroqKeyInput, setNewGroqKeyInput] = useState('');
  const [newGeminiKeyInput, setNewGeminiKeyInput] = useState('');

  // Dual AI Provider Management States
  const [testingAiProvider, setTestingAiProvider] = useState(null);
  const [checkingAllAi, setCheckingAllAi] = useState(false);
  const [deleteAiKeyTarget, setDeleteAiKeyTarget] = useState(null);
  const [deletingAiKey, setDeletingAiKey] = useState(false);

  // Simulator Chat Bot 2-Arah State
  const [botSimMessage, setBotSimMessage] = useState('!bantukoor bantu');
  const [botSimQuoted, setBotSimQuoted] = useState('');
  const [botSimGroupId, setBotSimGroupId] = useState('120363432766465224@g.us');
  const [botSimProviderMode, setBotSimProviderMode] = useState('auto');
  const [botSimSendToWa, setBotSimSendToWa] = useState(false);
  const [botSimRunning, setBotSimRunning] = useState(false);
  const [botSimResult, setBotSimResult] = useState(null);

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
      cachedGet('/settings/whatsapp', { ttlMs: 10000 }),
      cachedGet('/whatsapp-logs', { ttlMs: 10000 }).catch(() => ({ data: { data: [] } })),
    ])
      .then(([settingsRes, logsRes]) => {
        if (cancelled) return;
        if (settingsRes?.data?.data) {
          const loaded = settingsRes.data.data;
          setSettings({
            ...loaded,
            sandbox_group_id: loaded.sandbox_group_id || '120363432766465224@g.us',
            allowed_targets: loaded.allowed_targets || '120363432766465224@g.us',
            groq_model: loaded.groq_model || 'openai/gpt-oss-120b',
            gemini_model: loaded.gemini_model || 'gemini-3.5-flash-lite',
          });
          setBotSimGroupId(loaded.sandbox_group_id || '120363432766465224@g.us');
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

    const params = {
      provider: settings.provider,
    };

    if (settings.provider === 'green_api') {
      if (settings.green_api_url?.trim()) {
        params.green_api_url = settings.green_api_url.trim();
      }
      if (settings.green_api_id_instance?.trim()) {
        params.green_api_id_instance = settings.green_api_id_instance.trim();
      }
      if (newGreenTokenInput.trim()) {
        params.green_api_token_instance = newGreenTokenInput.trim();
      }
    } else if (settings.provider === 'gowa') {
      if (settings.gowa_base_url?.trim()) {
        params.gowa_base_url = settings.gowa_base_url.trim();
      }
      if (settings.gowa_basic_user?.trim()) {
        params.gowa_basic_user = settings.gowa_basic_user.trim();
      }
      if (settings.gowa_device_id?.trim()) {
        params.gowa_device_id = settings.gowa_device_id.trim();
      }
      if (newGowaPassInput.trim()) {
        params.gowa_basic_pass = newGowaPassInput.trim();
      }
    }

    try {
      const res = await api.get('/settings/whatsapp/groups', { params });
      if (Array.isArray(res?.data?.data)) {
        setGroupsList(res.data.data);
      } else {
        setGroupsList([]);
      }
    } catch (err) {
      setGroupsList([]);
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
      wa_webhook_secret: settings.wa_webhook_secret,
      groq_model: settings.groq_model || 'openai/gpt-oss-120b',
      groq_enabled: Boolean(settings.groq_enabled),
      gemini_model: settings.gemini_model || 'gemini-3.5-flash-lite',
      gemini_enabled: Boolean(settings.gemini_enabled),
      ai_health_check_interval_minutes: Number(settings.ai_health_check_interval_minutes) || 15,
      sandbox_group_id: settings.sandbox_group_id,
      division_group_id: settings.division_group_id,
      reminder_enabled: settings.reminder_enabled,
      reminder_hour: settings.reminder_hour,
      strict_allowlist_enabled: Boolean(settings.strict_allowlist_enabled),
      allowed_targets: settings.allowed_targets,
    };

    if (newGowaPassInput.trim()) {
      payload.gowa_basic_pass = newGowaPassInput.trim();
    }

    if (newGreenTokenInput.trim()) {
      payload.green_api_token_instance = newGreenTokenInput.trim();
    }

    if (newGroqKeyInput.trim()) {
      payload.groq_api_key = newGroqKeyInput.trim();
    }

    if (newGeminiKeyInput.trim()) {
      payload.gemini_api_key = newGeminiKeyInput.trim();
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
        setNewGroqKeyInput('');
        setNewGeminiKeyInput('');
        const okMsg = 'Pengaturan WhatsApp Gateway dan AI Provider berhasil disimpan!';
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
    (settings.cron_secret_token
      ? `${window.location.origin}/api/cron/reminders?token=${encodeURIComponent(settings.cron_secret_token)}`
      : `${window.location.origin}/api/cron/reminders?token=BELUM_DIKONFIGURASI`);

  const computedWebhookUrl =
    settings.webhook_url ||
    (settings.wa_webhook_secret
      ? `${window.location.origin}/api/webhooks/whatsapp/green-api?secret=${encodeURIComponent(settings.wa_webhook_secret)}`
      : `${window.location.origin}/api/webhooks/whatsapp/green-api?secret=BELUM_DIKONFIGURASI`);

  const handleSimulateBot = async (overrideMessage = null) => {
    const messageToRun = typeof overrideMessage === 'string' ? overrideMessage : botSimMessage;
    if (!messageToRun.trim()) {
      toast.warning('Ketik perintah bot terlebih dahulu.');
      return;
    }

    if (typeof overrideMessage === 'string') {
      setBotSimMessage(overrideMessage);
    }

    setBotSimRunning(true);
    setBotSimResult(null);

    try {
      const res = await api.post('/settings/whatsapp/simulate-bot', {
        message: messageToRun,
        quoted_message: botSimQuoted.trim() || null,
        group_id: botSimGroupId.trim() || '120363432766465224@g.us',
        provider_mode: botSimProviderMode,
        dry_run: true,
        send_to_whatsapp: Boolean(botSimSendToWa),
      });

      setBotSimResult(res?.data?.data || null);
      toast.success(
        botSimSendToWa
          ? 'Simulasi bot selesai & balasan dikirim ke grup WA.'
          : 'Simulasi dry-run bot selesai diproses.'
      );
      if (botSimSendToWa) {
        refreshLogsOnly();
      }
    } catch (err) {
      const errMsg = err.response?.data?.message || 'Gagal menjalankan simulator bot WhatsApp.';
      setBotSimResult({ processed: false, reply: errMsg });
      toast.error(errMsg);
    } finally {
      setBotSimRunning(false);
    }
  };

  const handleTestAiProvider = async (provider) => {
    setTestingAiProvider(provider);
    try {
      const res = await api.post('/settings/ai/test-provider', { provider });
      const data = res?.data?.data;
      if (data?.ai_overview) {
        setSettings((prev) => ({ ...prev, ai_overview: data.ai_overview }));
      }
      if (data?.probe?.success) {
        toast.success(res?.data?.message || `Koneksi ${provider.toUpperCase()} siap.`);
      } else {
        toast.warning(data?.probe?.error || res?.data?.message || `Koneksi ${provider.toUpperCase()} gagal.`);
      }
    } catch (err) {
      toast.error(err.response?.data?.message || `Gagal menguji provider ${provider.toUpperCase()}.`);
    } finally {
      setTestingAiProvider(null);
    }
  };

  const handleCheckAllAiProviders = async () => {
    setCheckingAllAi(true);
    try {
      const res = await api.post('/settings/ai/check-all');
      const data = res?.data?.data;
      if (data?.ai_overview) {
        setSettings((prev) => ({ ...prev, ai_overview: data.ai_overview }));
      }
      toast.success(res?.data?.message || 'Pemeriksaan seluruh provider AI selesai.');
    } catch (err) {
      toast.error(err.response?.data?.message || 'Gagal memeriksa kesehatan provider AI.');
    } finally {
      setCheckingAllAi(false);
    }
  };

  const handleConfirmDeleteAiKey = async () => {
    if (!deleteAiKeyTarget) return;
    setDeletingAiKey(true);
    try {
      const res = await api.delete('/settings/ai/key', {
        data: { provider: deleteAiKeyTarget },
      });
      const data = res?.data?.data;
      setSettings((prev) => ({
        ...prev,
        [`has_${deleteAiKeyTarget}_api_key`]: false,
        [`${deleteAiKeyTarget}_api_key_masked`]: null,
        ai_overview: data?.ai_overview || prev.ai_overview,
      }));
      toast.success(res?.data?.message || `API Key ${deleteAiKeyTarget.toUpperCase()} dihapus.`);
      setDeleteAiKeyTarget(null);
    } catch (err) {
      toast.error(err.response?.data?.message || 'Gagal menghapus API key AI.');
    } finally {
      setDeletingAiKey(false);
    }
  };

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
    <div className="space-y-8 min-w-0">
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
                  className={`p-4 border cursor-pointer flex items-start gap-3 transition-colors ${settings.env_mode === 'sandbox'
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
                  className={`p-4 border cursor-pointer flex items-start gap-3 transition-colors ${settings.env_mode === 'production'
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
                    <div className="flex flex-wrap items-center justify-between gap-2">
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
                    <div className="flex flex-wrap items-center justify-between gap-2">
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

              {/* Penguncian Strict Allowlist Grup WhatsApp */}
              <div className="p-4 border-2 border-slate-900 bg-amber-50/50 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div className="flex items-center gap-2">
                    <Lock className="size-4 text-[#F97316]" />
                    <span className="text-xs font-bold text-slate-900">
                      Strict WhatsApp Allowlist Lock (Proteksi Kuota Uji Coba)
                    </span>
                  </div>
                  <Badge variant={settings.strict_allowlist_enabled ? 'warning' : 'neutral'}>
                    {settings.strict_allowlist_enabled ? 'TERKUNCI' : 'NONAKTIF'}
                  </Badge>
                </div>

                <Checkbox
                  checked={Boolean(settings.strict_allowlist_enabled)}
                  onChange={(checked) =>
                    setSettings({ ...settings, strict_allowlist_enabled: checked })
                  }
                  label="Kunci seluruh pengiriman pesan & file hanya ke grup allowlist (blokir grup lain & japri @c.us)"
                />

                <Input
                  label="Daftar ID Grup Allowlist (@g.us, pisahkan koma jika lebih dari satu)"
                  value={settings.allowed_targets || ''}
                  onChange={(e) => setSettings({ ...settings, allowed_targets: e.target.value })}
                  placeholder="120363432766465224@g.us"
                  className="font-mono tabular-nums"
                  hint="Setiap upaya kirim di luar daftar ini otomatis ditolak dan dicatat sebagai blocked_by_allowlist di log."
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

              {settings.is_super_admin && (
                <>
                  <Divider label="URL Pemicu HTTP Cron" />

                  {/* Kotak URL Pemicu HTTP Cron Eksternal */}
                  <div className="space-y-3 min-w-0">
                    <div className="flex items-center gap-1.5 text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700">
                      <Globe className="size-3.5 text-[#0C8C5E]" />
                      <span>URL Pemicu HTTP Cron Job (Cron-Job.org / cPanel / Webhook)</span>
                    </div>
                    <Text variant="muted" className="text-[11px]">
                      Gunakan URL ini di layanan seperti <strong>cron-job.org</strong>, EasyCron, atau
                      cPanel untuk memicu reminder harian otomatis tepat pukul 12.00 WITA.
                    </Text>

                    <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 min-w-0">
                      <div className="flex-1 min-w-0 bg-white border border-slate-300 px-3 py-2 text-xs font-mono text-slate-800 break-all select-all">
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

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 items-end pt-1 [&>*]:min-w-0">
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

                  <Divider label="Webhook Bot 2-Arah Green-API & Secret" />

                  {/* Konfigurasi Webhook Green-API */}
                  <div className="space-y-4 min-w-0">
                    <div className="flex items-center gap-1.5 text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700">
                      <Sparkles className="size-3.5 text-[#F97316]" />
                      <span>Endpoint Webhook Green-API (Untuk Bot 2-Arah HTTPS cPanel)</span>
                    </div>
                    <Text variant="muted" className="text-[11px]">
                      Pasang URL berikut pada dashboard Green-API (Notifications &gt; Incoming
                      Webhook URL) setelah deploy ke server HTTPS agar perintah <code>!bantukoor</code>{' '}
                      / <code>!bk</code> dan tanya-jawab AI aktif di grup.
                    </Text>

                    <div className="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 min-w-0">
                      <div className="flex-1 min-w-0 bg-white border border-slate-300 px-3 py-2 text-xs font-mono text-slate-800 break-all select-all">
                        {computedWebhookUrl}
                      </div>
                      <CopyButton
                        value={computedWebhookUrl}
                        label="Salin URL Webhook"
                        copiedLabel="Webhook Tersalin"
                        variant="black"
                        size="md"
                        onCopied={() => toast.success('URL Webhook Green-API berhasil disalin!')}
                      />
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-2 gap-4 pt-1 [&>*]:min-w-0">
                      <Input
                        label="Secret Token Webhook"
                        value={settings.wa_webhook_secret || ''}
                        onChange={(e) =>
                          setSettings({ ...settings, wa_webhook_secret: e.target.value })
                        }
                        placeholder="bantukoor-webhook-2026"
                        className="font-mono"
                        hint="Dikirim via ?secret=... atau header X-Webhook-Secret."
                      />

                      <Input
                        type="number"
                        min={5}
                        max={1440}
                        label="Interval Health Check AI (Menit)"
                        value={settings.ai_health_check_interval_minutes ?? 15}
                        onChange={(e) =>
                          setSettings({
                            ...settings,
                            ai_health_check_interval_minutes: e.target.value,
                          })
                        }
                        className="font-mono tabular-nums"
                        hint="Default: 15 menit via php artisan ai:health-check."
                      />
                    </div>
                  </div>
                </>
              )}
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

      {/* SECTION 1B: AI ASSISTANT & PROVIDER MANAGEMENT (GEMINI + GROQ DUAL ARCHITECTURE) */}
      {user?.global_role === 'super_admin' && (
        <Card>
          <CardHeader className="bg-slate-50 flex flex-wrap items-center justify-between gap-2">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
              <Sparkles className="size-4 text-[#F97316]" />
              <span>AI Assistant &amp; Provider Management (Gemini + Groq Failover)</span>
            </CardTitle>
            <div className="flex items-center gap-2">
              <Badge variant="primary">
                ACTIVE:{' '}
                {(settings.ai_overview?.active_provider || 'NONE').toUpperCase()}
              </Badge>
              <Button
                type="button"
                variant="black"
                size="sm"
                onClick={handleCheckAllAiProviders}
                loading={checkingAllAi}
                leftIcon={<Activity className="size-3.5 text-[#0C8C5E]" />}
              >
                Check All Providers
              </Button>
            </div>
          </CardHeader>

          <CardContent className="p-6 space-y-6">
            {/* Overview Status Grid */}
            <div className="grid grid-cols-2 md:grid-cols-4 gap-3 bg-slate-50 border border-slate-200 p-4 text-xs">
              <div>
                <Text variant="label" className="text-[10px]">Preferred Provider</Text>
                <div className="font-mono font-bold text-slate-900 mt-0.5 uppercase">
                  {settings.ai_overview?.preferred_provider || 'gemini'}
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Active Provider</Text>
                <div className="font-mono font-bold text-[#0C8C5E] mt-0.5 uppercase">
                  {settings.ai_overview?.active_provider || 'NONE (NON-AI FALLBACK)'}
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Fallback Provider</Text>
                <div className="font-mono font-bold text-slate-800 mt-0.5 uppercase">
                  {settings.ai_overview?.fallback_provider || '-'}
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Last Successful Provider</Text>
                <div className="font-mono font-bold text-slate-800 mt-0.5 uppercase">
                  {settings.ai_overview?.last_successful_provider || '-'}
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Automatic Failover</Text>
                <div className="font-mono font-bold text-[#0C8C5E] mt-0.5">AKTIF</div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Automatic Recovery</Text>
                <div className="font-mono font-bold text-[#0C8C5E] mt-0.5">AKTIF</div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Health Check Interval</Text>
                <div className="font-mono font-bold text-slate-900 mt-0.5 tabular-nums">
                  Setiap {settings.ai_overview?.health_check_interval_minutes || 15} Menit
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Last Health Check</Text>
                <div className="font-mono text-[11px] text-slate-700 mt-0.5 tabular-nums">
                  {settings.ai_overview?.last_health_check
                    ? new Date(settings.ai_overview.last_health_check).toLocaleString('id-ID')
                    : 'Belum pernah dijalankan'}
                </div>
              </div>
            </div>

            {!settings.has_gemini_api_key && (
              <Alert variant="info" title="Status Gemini Opsional">
                Gemini belum dikonfigurasi. Groq digunakan sebagai provider aktif apabila tersedia.
              </Alert>
            )}

            <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
              {/* GEMINI PANEL */}
              <div className="border-2 border-slate-900 bg-white p-4 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
                  <div className="flex items-center gap-2">
                    <Sparkles className="size-4 text-[#0C8C5E]" />
                    <span className="text-xs font-mono font-bold uppercase text-slate-900">
                      Google Gemini AI (Preferred)
                    </span>
                  </div>
                  <div className="flex items-center gap-2">
                    <Badge
                      variant={getAiStatusBadgeVariant(
                        settings.ai_overview?.providers?.gemini?.ui_badge || 'NOT CONFIGURED'
                      )}
                    >
                      {settings.ai_overview?.providers?.gemini?.ui_badge || 'NOT CONFIGURED'}
                    </Badge>
                    <a
                      href="https://aistudio.google.com/apikey"
                      target="_blank"
                      rel="noopener noreferrer"
                      className="text-[11px] font-mono text-[#0C8C5E] hover:underline inline-flex items-center gap-1"
                    >
                      <span>Get Gemini API Key</span>
                      <ExternalLink className="size-3" />
                    </a>
                  </div>
                </div>

                <Checkbox
                  checked={Boolean(settings.gemini_enabled)}
                  onChange={(checked) => setSettings({ ...settings, gemini_enabled: checked })}
                  label="Aktifkan Provider Gemini AI"
                />

                <div className="space-y-1.5">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <Text variant="label" className="text-[10px]">Gemini API Key</Text>
                    <Badge variant={settings.has_gemini_api_key ? 'success' : 'warning'}>
                      {settings.has_gemini_api_key
                        ? `TERSIMPAN (${settings.gemini_api_key_masked || '••••••••'})`
                        : 'BELUM TERISI'}
                    </Badge>
                  </div>
                  <Input
                    type="password"
                    value={newGeminiKeyInput}
                    onChange={(e) => setNewGeminiKeyInput(e.target.value)}
                    placeholder="AIza... (kosongkan jika tidak mengubah)"
                    className="font-mono"
                  />
                </div>

                <Input
                  label="Gemini Model"
                  value={settings.gemini_model || ''}
                  onChange={(e) => setSettings({ ...settings, gemini_model: e.target.value })}
                  placeholder="gemini-3.5-flash-lite"
                  className="font-mono"
                />

                <div className="grid grid-cols-3 gap-2 bg-slate-50 border border-slate-200 p-2.5 text-[11px] font-mono">
                  <div>
                    <div className="text-[10px] text-slate-500 uppercase">Health</div>
                    <div className="font-bold text-slate-900">
                      {settings.ai_overview?.providers?.gemini?.status || 'UNKNOWN'}
                    </div>
                  </div>
                  <div>
                    <div className="text-[10px] text-slate-500 uppercase">Latency</div>
                    <div className="font-bold text-slate-900 tabular-nums">
                      {settings.ai_overview?.providers?.gemini?.response_latency != null
                        ? `${settings.ai_overview.providers.gemini.response_latency} ms`
                        : '-'}
                    </div>
                  </div>
                  <div>
                    <div className="text-[10px] text-slate-500 uppercase">Last Check</div>
                    <div className="text-slate-700 truncate">
                      {settings.ai_overview?.providers?.gemini?.last_checked_at
                        ? new Date(
                          settings.ai_overview.providers.gemini.last_checked_at
                        ).toLocaleTimeString('id-ID')
                        : '-'}
                    </div>
                  </div>
                </div>

                {settings.ai_overview?.providers?.gemini?.last_successful_request && (
                  <Text variant="mono" className="text-[10px] text-slate-500">
                    Last Success:{' '}
                    {new Date(
                      settings.ai_overview.providers.gemini.last_successful_request
                    ).toLocaleString('id-ID')}
                  </Text>
                )}

                {settings.ai_overview?.providers?.gemini?.sanitized_error && (
                  <Alert variant="warning">
                    {settings.ai_overview.providers.gemini.sanitized_error}
                  </Alert>
                )}

                <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                  <Button
                    type="button"
                    variant="white"
                    size="sm"
                    onClick={() => handleTestAiProvider('gemini')}
                    loading={testingAiProvider === 'gemini'}
                    leftIcon={<Activity className="size-3.5 text-[#0C8C5E]" />}
                  >
                    Test Connection
                  </Button>

                  {settings.has_gemini_api_key && (
                    <Button
                      type="button"
                      variant="danger"
                      size="sm"
                      onClick={() => setDeleteAiKeyTarget('gemini')}
                      leftIcon={<Trash2 className="size-3.5" />}
                    >
                      Hapus Key
                    </Button>
                  )}
                </div>
              </div>

              {/* GROQ PANEL */}
              <div className="border-2 border-slate-900 bg-white p-4 space-y-4">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
                  <div className="flex items-center gap-2">
                    <Server className="size-4 text-[#F97316]" />
                    <span className="text-xs font-mono font-bold uppercase text-slate-900">
                      Groq AI (Fallback / Active)
                    </span>
                  </div>
                  <Badge
                    variant={getAiStatusBadgeVariant(
                      settings.ai_overview?.providers?.groq?.ui_badge || 'UNKNOWN'
                    )}
                  >
                    {settings.ai_overview?.providers?.groq?.ui_badge || 'STANDBY'}
                  </Badge>
                </div>

                <Checkbox
                  checked={Boolean(settings.groq_enabled)}
                  onChange={(checked) => setSettings({ ...settings, groq_enabled: checked })}
                  label="Aktifkan Provider Groq AI"
                />

                <div className="space-y-1.5">
                  <div className="flex flex-wrap items-center justify-between gap-2">
                    <Text variant="label" className="text-[10px]">Groq AI API Key</Text>
                    <Badge variant={settings.has_groq_api_key ? 'success' : 'warning'}>
                      {settings.has_groq_api_key
                        ? `TERSIMPAN (${settings.groq_api_key_masked || '••••••••'})`
                        : 'BELUM TERISI'}
                    </Badge>
                  </div>
                  <Input
                    type="password"
                    value={newGroqKeyInput}
                    onChange={(e) => setNewGroqKeyInput(e.target.value)}
                    placeholder="gsk_... (kosongkan jika tidak mengubah)"
                    className="font-mono"
                  />
                </div>

                <Input
                  label="Groq Model"
                  value={settings.groq_model || ''}
                  onChange={(e) => setSettings({ ...settings, groq_model: e.target.value })}
                  placeholder="openai/gpt-oss-120b"
                  className="font-mono"
                />

                <div className="grid grid-cols-3 gap-2 bg-slate-50 border border-slate-200 p-2.5 text-[11px] font-mono">
                  <div>
                    <div className="text-[10px] text-slate-500 uppercase">Health</div>
                    <div className="font-bold text-slate-900">
                      {settings.ai_overview?.providers?.groq?.status || 'UNKNOWN'}
                    </div>
                  </div>
                  <div>
                    <div className="text-[10px] text-slate-500 uppercase">Latency</div>
                    <div className="font-bold text-slate-900 tabular-nums">
                      {settings.ai_overview?.providers?.groq?.response_latency != null
                        ? `${settings.ai_overview.providers.groq.response_latency} ms`
                        : '-'}
                    </div>
                  </div>
                  <div>
                    <div className="text-[10px] text-slate-500 uppercase">Last Check</div>
                    <div className="text-slate-700 truncate">
                      {settings.ai_overview?.providers?.groq?.last_checked_at
                        ? new Date(
                          settings.ai_overview.providers.groq.last_checked_at
                        ).toLocaleTimeString('id-ID')
                        : '-'}
                    </div>
                  </div>
                </div>

                {settings.ai_overview?.providers?.groq?.last_successful_request && (
                  <Text variant="mono" className="text-[10px] text-slate-500">
                    Last Success:{' '}
                    {new Date(
                      settings.ai_overview.providers.groq.last_successful_request
                    ).toLocaleString('id-ID')}
                  </Text>
                )}

                {settings.ai_overview?.providers?.groq?.sanitized_error && (
                  <Alert variant="warning">
                    {settings.ai_overview.providers.groq.sanitized_error}
                  </Alert>
                )}

                <div className="flex flex-wrap items-center justify-between gap-2 pt-1">
                  <Button
                    type="button"
                    variant="white"
                    size="sm"
                    onClick={() => handleTestAiProvider('groq')}
                    loading={testingAiProvider === 'groq'}
                    leftIcon={<Activity className="size-3.5 text-[#F97316]" />}
                  >
                    Test Connection
                  </Button>

                  {settings.has_groq_api_key && (
                    <Button
                      type="button"
                      variant="danger"
                      size="sm"
                      onClick={() => setDeleteAiKeyTarget('groq')}
                      leftIcon={<Trash2 className="size-3.5" />}
                    >
                      Hapus Key
                    </Button>
                  )}
                </div>
              </div>
            </div>

            <div className="flex justify-end pt-2 border-t border-slate-200">
              <Button
                type="button"
                variant="primary"
                size="sm"
                onClick={handleSaveSettings}
                loading={saving}
                leftIcon={<Check className="size-3.5" />}
              >
                Simpan Konfigurasi AI Provider
              </Button>
            </div>
          </CardContent>
        </Card>
      )}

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
              leftIcon={<Terminal className="size-4 shrink-0" />}
              className="whitespace-normal text-left sm:text-center min-h-9 h-auto py-2 max-w-full"
            >
              Pratinjau Reminder (Dry Run - Tanpa Kirim)
            </Button>

            {canManage && (
              <Button
                variant="secondary"
                size="md"
                onClick={() => setLiveReminderConfirmOpen(true)}
                loading={runningReminder}
                leftIcon={<Send className="size-4 shrink-0" />}
                className="whitespace-normal text-left sm:text-center min-h-9 h-auto py-2 max-w-full"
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

      {/* SECTION 2B: SIMULATOR CHAT BOT WA 2-ARAH (!bantukoor + GROQ AI) */}
      {user?.global_role === 'super_admin' && (
        <Card>
          <CardHeader className="bg-slate-50 flex flex-wrap items-center justify-between gap-2">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
              <Bot className="size-4 text-[#0C8C5E]" />
              <span>Simulator Chat Bot WA 2-Arah (!bantukoor / !bk &amp; Groq AI)</span>
            </CardTitle>
            <Badge variant="primary">SUPER ADMIN LAB</Badge>
          </CardHeader>

          <CardContent className="p-6 space-y-5">
            <Alert variant="info" title="Uji Coba Lokal Tanpa HTTPS Webhook">
              Jalankan parser perintah <code>!bantukoor</code> / <code>!bk</code>, simulasi reply
              pesan reminder berpola <code>#ID</code>, hingga tanya-jawab <strong>Groq AI</strong>{' '}
              secara lokal. Centang opsi kirim ke WA bila ingin menembak balasan langsung ke grup
              sandbox Green-API.
            </Alert>

            {/* Tombol Preset Perintah Cepat */}
            <div className="space-y-2">
              <Text variant="label">Preset Perintah Cepat</Text>
              <div className="flex flex-wrap gap-2">
                {[
                  '!bantukoor bantu',
                  '!bantukoor tugas saya',
                  '!bantukoor briefing',
                  '!bantukoor tanya jadwal dan tugas saya',
                ].map((preset) => (
                  <Button
                    key={preset}
                    type="button"
                    variant="white"
                    size="sm"
                    onClick={() => handleSimulateBot(preset)}
                    disabled={botSimRunning}
                    className="font-mono text-xs"
                  >
                    {preset}
                  </Button>
                ))}
              </div>
            </div>

            <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
              <Input
                label="Pesan / Perintah Bot"
                value={botSimMessage}
                onChange={(e) => setBotSimMessage(e.target.value)}
                placeholder="!bantukoor status #14 in_progress"
                className="font-mono"
              />

              <Select
                label="Mode Seleksi Provider AI"
                value={botSimProviderMode}
                onChange={(e) => setBotSimProviderMode(e.target.value)}
                options={AI_SIM_PROVIDER_OPTIONS}
              />

              <Input
                label="ID Grup WhatsApp Simulasi (@g.us)"
                value={botSimGroupId}
                onChange={(e) => setBotSimGroupId(e.target.value)}
                placeholder="120363432766465224@g.us"
                className="font-mono tabular-nums"
              />
            </div>

            <Textarea
              label="Simulasi Pesan Bot yang Di-Reply (Opsional — untuk uji ekstrak otomatis #ID)"
              rows={2}
              value={botSimQuoted}
              onChange={(e) => setBotSimQuoted(e.target.value)}
              placeholder="Contoh: 1. *#14* Desain Poster Seminar [H-1]"
              className="font-mono"
            />

            <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 pt-1">
              <Checkbox
                checked={Boolean(botSimSendToWa)}
                onChange={setBotSimSendToWa}
                label="Kirim juga balasan bot ke grup WhatsApp asli via Green-API (terproteksi Strict Allowlist)"
              />

              <Button
                type="button"
                variant="black"
                size="md"
                onClick={() => handleSimulateBot()}
                loading={botSimRunning}
                leftIcon={<Play className="size-3.5 text-[#F97316]" />}
              >
                Jalankan Simulasi Bot
              </Button>
            </div>

            {botSimResult && (
              <div className="border border-slate-300 bg-slate-50/70 p-4 space-y-3">
                <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                  <div className="flex flex-wrap items-center gap-2 text-xs font-mono">
                    <Badge variant={botSimResult.processed ? 'success' : 'warning'}>
                      {botSimResult.command || 'simulasi'}
                    </Badge>
                    {botSimResult.is_dry_run !== false && (
                      <Badge variant="outline">DRY-RUN (AMAN TANPA MUTASI DB)</Badge>
                    )}
                    <span className="text-slate-700">
                      Konteks: <strong>{botSimResult.context_name || '-'}</strong>
                    </span>
                    {botSimResult.provider && (
                      <Badge variant="primary">
                        AI: {String(botSimResult.provider).toUpperCase()}
                        {botSimResult.model ? ` (${botSimResult.model})` : ''}
                      </Badge>
                    )}
                    {botSimResult.latency_ms != null && (
                      <Badge variant="neutral">{botSimResult.latency_ms} ms</Badge>
                    )}
                    {botSimResult.failover_occurred && (
                      <Badge variant="warning">FAILOVER TERJADI</Badge>
                    )}
                    {botSimResult.quoted_task_id && (
                      <Badge variant="neutral">Quoted Task: #{botSimResult.quoted_task_id}</Badge>
                    )}
                    {botSimResult.sent_to_whatsapp && (
                      <Badge variant="primary">
                        WA Delivery: {botSimResult.whatsapp_delivery?.status || 'processed'}
                      </Badge>
                    )}
                  </div>

                  <CopyButton
                    value={botSimResult.reply || ''}
                    label="Salin Balasan"
                    copiedLabel="Tersalin!"
                    size="sm"
                    onCopied={() => toast.success('Balasan simulasi bot disalin!')}
                  />
                </div>

                {botSimResult.error && (
                  <Alert variant="warning" title="Diagnostic AI">
                    {botSimResult.error}
                  </Alert>
                )}

                {botSimResult.mutation_preview && (
                  <CodeBlock
                    title="Preview Mutasi Database (Tidak Dieksekusi di Simulator)"
                    language="json"
                    code={JSON.stringify(botSimResult.mutation_preview, null, 2)}
                  />
                )}

                <CodeBlock
                  title="Balasan Bot BantuKoor"
                  language="text"
                  code={botSimResult.reply || ''}
                  onCopied={() => toast.success('Balasan bot disalin!')}
                />
              </div>
            )}
          </CardContent>
        </Card>
      )}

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
        subtitle={`DAFTAR GRUP WHATSAPP DARI ${settings.provider === 'green_api' ? 'GREEN-API' : 'VPS (GOWA)'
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

      {/* KONFIRMASI HAPUS API KEY AI */}
      <ConfirmDialog
        isOpen={Boolean(deleteAiKeyTarget)}
        onClose={() => !deletingAiKey && setDeleteAiKeyTarget(null)}
        onConfirm={handleConfirmDeleteAiKey}
        title={`Hapus API Key ${String(deleteAiKeyTarget || '').toUpperCase()}`}
        description={`API Key ${String(deleteAiKeyTarget || '').toUpperCase()} yang tersimpan di database akan dihapus secara permanen.`}
        variant="danger"
        confirmLabel="Ya, Hapus API Key"
        loading={deletingAiKey}
      />
    </div>
  );
}
