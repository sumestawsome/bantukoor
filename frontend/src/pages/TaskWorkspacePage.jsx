import { useEffect, useMemo, useRef, useState } from 'react';
import { Link, useLocation, useParams } from 'react-router-dom';
import {
  AlertTriangle,
  ArrowLeft,
  Calendar,
  Check,
  CheckCircle2,
  Clock,
  Download,
  ExternalLink,
  Eye,
  FileText,
  FolderOpen,
  Image,
  Link2,
  Lock,
  MessageSquare,
  Palette,
  RefreshCw,
  Send,
  ShieldCheck,
  Sparkles,
  Trash2,
  Upload,
} from 'lucide-react';
import {
  Alert,
  Avatar,
  Badge,
  Breadcrumb,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  Checkbox,
  ColorSwatch,
  ConfirmDialog,
  CopyButton,
  Divider,
  EmptyState,
  FileUploadZone,
  Heading,
  IconButton,
  Input,
  Modal,
  Select,
  Skeleton,
  Tabs,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';
import { useAuth } from '../contexts/AuthContext';
import api from '../lib/api';
import { cachedGet } from '../lib/queryCache';
import { canApproveTask } from '../lib/permissions';
import { TASK_PRIORITY_STYLES, TASK_STATUS_STYLES } from '../lib/statusStyles';

function formatWitaDateTime(isoString) {
  if (!isoString) return 'Tidak ada tenggat';
  try {
    const d = new Date(isoString);
    return (
      new Intl.DateTimeFormat('id-ID', {
        timeZone: 'Asia/Makassar',
        day: 'numeric',
        month: 'short',
        year: 'numeric',
        hour: '2-digit',
        minute: '2-digit',
      }).format(d) + ' WITA'
    );
  } catch {
    return isoString;
  }
}

function getStatusVariant(status) {
  if (status === 'approved' || status === 'selesai') return 'success';
  if (status === 'sedang_dikerjakan' || status === 'revisi_dikerjakan') return 'secondary';
  if (status === 'draft_selesai') return 'primary';
  if (status === 'stuck' || status === 'perlu_revisi') return 'danger';
  if (status === 'menunggu_materi' || status === 'butuh_bantuan' || status === 'menunggu_approval') {
    return 'warning';
  }
  return 'neutral';
}

function getPriorityVariant(priority) {
  if (priority === 'kritis') return 'danger';
  if (priority === 'tinggi') return 'secondary';
  if (priority === 'sedang') return 'neutral';
  return 'outline';
}

const PIC_FIELD_STATUS_KEYS = [
  'belum_dimulai',
  'sedang_dikerjakan',
  'menunggu_materi',
  'butuh_bantuan',
  'stuck',
  'menunggu_approval',
];

export default function TaskWorkspacePage({ isHasil = false }) {
  const { scopeSlug, picSlug, taskNumber } = useParams();
  const location = useLocation();
  const { user: authUserSession, token } = useAuth();
  const toast = useToast();

  const loginRedirectUrl = `/login?redirect=${encodeURIComponent(location.pathname)}`;

  const [task, setTask] = useState(null);
  const [authUser, setAuthUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  // Inline alert states
  const [actionSuccess, setActionSuccess] = useState(null);
  const [actionError, setActionError] = useState(null);

  // Submit Result Form State
  const [submitMode, setSubmitMode] = useState('link'); // 'link' | 'file'
  const [resultUrl, setResultUrl] = useState('');
  const [sourceLink, setSourceLink] = useState('');
  const [resultFile, setResultFile] = useState(null);
  const [resultNotes, setResultNotes] = useState('');
  const [notifyGroup, setNotifyGroup] = useState(true);
  const [isSubmittingResult, setIsSubmittingResult] = useState(false);

  // Review Form State (Coordinator / Admin)
  const [isReviewModalOpen, setIsReviewModalOpen] = useState(false);
  const [reviewAction, setReviewAction] = useState('need_revision'); // 'approve' | 'need_revision'
  const [revisionNotes, setRevisionNotes] = useState('');
  const [isSubmittingReview, setIsSubmittingReview] = useState(false);

  // Confirm Delete Upload State
  const [deleteUploadTarget, setDeleteUploadTarget] = useState(null);
  const [isDeletingUpload, setIsDeletingUpload] = useState(false);

  // Quick Field Status Update State
  const [statusDraft, setStatusDraft] = useState('belum_dimulai');
  const [isUpdatingStatus, setIsUpdatingStatus] = useState(false);

  const hasilRef = useRef(null);

  const refreshTask = async () => {
    try {
      const res = await cachedGet(`/jobdesk/${scopeSlug}/${picSlug}/${taskNumber}`, { force: true });
      if (res?.data?.success) {
        setTask(res.data.data);
        setStatusDraft(res.data.data?.status || 'belum_dimulai');
        setAuthUser(res.data.auth_user || null);
      }
    } catch {
      // silent
    }
  };

  useEffect(() => {
    let cancelled = false;

    cachedGet(`/jobdesk/${scopeSlug}/${picSlug}/${taskNumber}`, { ttlMs: 10000 })
      .then((res) => {
        if (cancelled) return;
        if (res?.data?.success) {
          setTask(res.data.data);
          setStatusDraft(res.data.data?.status || 'belum_dimulai');
          setAuthUser(res.data.auth_user || null);
        } else {
          setError(res?.data?.message || 'Tugas tidak ditemukan.');
        }
      })
      .catch((err) => {
        if (cancelled) return;
        setError(
          err.response?.data?.message ||
            'Gagal memuat tugas workspace. Pastikan tautan jobdesk valid.'
        );
      })
      .finally(() => {
        if (!cancelled) {
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [scopeSlug, picSlug, taskNumber, token]);

  // Handle scroll to #hasil
  useEffect(() => {
    if (!loading && task && (isHasil || window.location.hash === '#hasil')) {
      setTimeout(() => {
        const el = document.getElementById('hasil') || hasilRef.current;
        if (el) {
          el.scrollIntoView({ behavior: 'smooth' });
        }
      }, 200);
    }
  }, [loading, task, isHasil]);

  // Download Color Palette PNG
  const handleDownloadPalette = () => {
    const palette = task?.color_palette || [];
    if (!palette.length) return;

    const scopeNameValue = task?.event?.name || task?.division?.name || 'BantuKoor';
    const canvas = document.createElement('canvas');
    const boxW = 140;
    const height = 180;
    const width = palette.length * boxW + 40;
    canvas.width = width;
    canvas.height = height;
    const ctx = canvas.getContext('2d');

    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, width, height);

    ctx.fillStyle = '#0F172A';
    ctx.font = 'bold 13px monospace';
    ctx.fillText(`PALET WARNA: ${scopeNameValue.toUpperCase()}`, 20, 30);

    palette.forEach((c, idx) => {
      const hex = (typeof c === 'string' ? c : c.hex_code || '').trim();
      const x = 20 + idx * boxW;
      const y = 45;

      ctx.fillStyle = hex;
      ctx.fillRect(x, y, boxW - 12, 75);
      ctx.strokeStyle = '#0F172A';
      ctx.lineWidth = 2;
      ctx.strokeRect(x, y, boxW - 12, 75);

      ctx.fillStyle = '#0F172A';
      ctx.font = 'bold 12px monospace';
      ctx.fillText(hex.toUpperCase(), x + 4, y + 102);
    });

    const dataUrl = canvas.toDataURL('image/png');
    const link = document.createElement('a');
    link.href = dataUrl;
    link.download = `palet-warna-${scopeNameValue.toLowerCase().replace(/\s+/g, '-')}.png`;
    link.click();
    toast.success('Palet warna berhasil diunduh sebagai PNG!');
  };

  // Submit Result Action
  const handleSubmitResult = async (e) => {
    e.preventDefault();
    setActionError(null);
    setActionSuccess(null);

    if (submitMode === 'link' && !resultUrl.trim() && !sourceLink.trim()) {
      const msg = 'Harap masukkan tautan hasil pengerjaan (Google Drive, Canva, atau Figma).';
      setActionError(msg);
      toast.warning(msg);
      return;
    }
    if (submitMode === 'file' && !resultFile) {
      const msg = 'Harap pilih berkas karya yang ingin diunggah.';
      setActionError(msg);
      toast.warning(msg);
      return;
    }

    setIsSubmittingResult(true);

    try {
      const formData = new FormData();
      if (submitMode === 'file' && resultFile) {
        formData.append('file', resultFile);
      }
      if (resultUrl.trim()) {
        formData.append('result_design_url', resultUrl.trim());
      }
      if (sourceLink.trim()) {
        formData.append('source_link', sourceLink.trim());
      }
      if (resultNotes.trim()) {
        formData.append('notes', resultNotes.trim());
      }
      formData.append('notify_group', notifyGroup ? '1' : '0');

      const res = await api.post(`/tasks/${task.id}/submit-result`, formData, {
        headers: {
          'Content-Type': 'multipart/form-data',
        },
      });

      if (res?.data?.success) {
        const okMsg = 'Hasil pekerjaan berhasil diserahkan dan menunggu approval koordinator!';
        setActionSuccess(okMsg);
        toast.success(okMsg);
        setResultUrl('');
        setSourceLink('');
        setResultFile(null);
        setResultNotes('');
        await refreshTask();
      } else {
        const errMsg = res?.data?.message || 'Gagal menyerahkan hasil pengerjaan.';
        setActionError(errMsg);
        toast.error(errMsg);
      }
    } catch (err) {
      const errMsg =
        err.response?.data?.message ||
        'Terjadi kesalahan saat menyetor hasil kerja. Coba periksa kembali file atau tautan Anda.';
      setActionError(errMsg);
      toast.error(errMsg);
    } finally {
      setIsSubmittingResult(false);
    }
  };

  // Review (Approve / Request Revision) Action
  const handleReviewTask = async (actionType) => {
    setActionError(null);
    setActionSuccess(null);

    if (actionType === 'need_revision' && !revisionNotes.trim()) {
      const msg = 'Catatan revisi wajib diisi jika meminta revisi.';
      setActionError(msg);
      toast.warning(msg);
      return;
    }

    setIsSubmittingReview(true);

    try {
      const payload = {
        action: actionType,
        revision_notes: actionType === 'need_revision' ? revisionNotes.trim() : null,
      };

      const res = await api.post(`/tasks/${task.id}/review`, payload);

      if (res?.data?.success) {
        const okMsg =
          actionType === 'approve'
            ? 'Tugas berhasil disetujui (Approved)!'
            : 'Tugas telah dikembalikan dengan catatan revisi.';
        setActionSuccess(okMsg);
        toast.success(okMsg);
        setIsReviewModalOpen(false);
        setRevisionNotes('');
        await refreshTask();
      } else {
        const errMsg = res?.data?.message || 'Gagal melakukan review tugas.';
        setActionError(errMsg);
        toast.error(errMsg);
      }
    } catch (err) {
      const errMsg =
        err.response?.data?.message ||
        'Terjadi kesalahan saat memproses review tugas. Pastikan Anda login sebagai koordinator/admin.';
      setActionError(errMsg);
      toast.error(errMsg);
    } finally {
      setIsSubmittingReview(false);
    }
  };

  // Confirm Delete Upload
  const handleConfirmDeleteUpload = async () => {
    if (!deleteUploadTarget) return;
    setIsDeletingUpload(true);
    try {
      await api.delete(`/tasks/${task.id}/uploads/${deleteUploadTarget.id}`);
      const okMsg = 'Riwayat berkas berhasil dihapus.';
      setActionSuccess(okMsg);
      toast.success(okMsg);
      setDeleteUploadTarget(null);
      await refreshTask();
    } catch (err) {
      const errMsg = err.response?.data?.message || 'Gagal menghapus berkas.';
      setActionError(errMsg);
      toast.error(errMsg);
    } finally {
      setIsDeletingUpload(false);
    }
  };

  const isLoggedIn = Boolean(token && (authUserSession?.id || authUser?.id));

  const isAuthorizedCoordinator = Boolean(
    isLoggedIn &&
      (authUser?.is_coordinator ||
        authUser?.can_review ||
        canApproveTask(authUserSession, task) ||
        (authUserSession?.id && Number(authUserSession.id) === Number(task?.coordinator_id)))
  );

  const isPrimaryPic = Boolean(
    isLoggedIn && authUserSession?.id && Number(authUserSession.id) === Number(task?.pic_id)
  );

  const isCoPic = Boolean(
    isLoggedIn &&
      authUserSession?.id &&
      Array.isArray(task?.pics) &&
      task.pics.some((member) => Number(member.id) === Number(authUserSession.id))
  );

  const canExecute = Boolean(
    isLoggedIn &&
      (authUser?.can_execute || isAuthorizedCoordinator || isPrimaryPic || isCoPic)
  );

  const canReview = Boolean(
    isLoggedIn && (authUser?.can_review || isAuthorizedCoordinator)
  );

  const currentTaskStatus = task?.status;

  const statusSelectOptions = useMemo(() => {
    const selectableKeys = canReview
      ? Object.keys(TASK_STATUS_STYLES)
      : PIC_FIELD_STATUS_KEYS;

    const options = selectableKeys
      .filter((key) => TASK_STATUS_STYLES[key])
      .map((key) => ({
        value: key,
        label: TASK_STATUS_STYLES[key].label,
      }));

    if (currentTaskStatus && !selectableKeys.includes(currentTaskStatus)) {
      const currentLabel = TASK_STATUS_STYLES[currentTaskStatus]?.label || currentTaskStatus;
      options.unshift({
        value: currentTaskStatus,
        label: `${currentLabel} (Status Sistem — Terkunci)`,
        disabled: true,
      });
    }

    return options;
  }, [canReview, currentTaskStatus]);

  const handleUpdateFieldStatus = async (e) => {
    e.preventDefault();
    if (!task || !canExecute || !statusDraft || statusDraft === task.status) return;

    setActionError(null);
    setActionSuccess(null);
    setIsUpdatingStatus(true);

    try {
      const res = await api.patch(`/tasks/${task.id}/status`, { status: statusDraft });
      if (res?.data?.success) {
        const statusLabel = TASK_STATUS_STYLES[statusDraft]?.label || statusDraft;
        const okMsg = `Status tugas berhasil diperbarui menjadi "${statusLabel}".`;
        setActionSuccess(okMsg);
        toast.success(okMsg);
        await refreshTask();
      } else {
        const errMsg = res?.data?.message || 'Gagal memperbarui status tugas.';
        setActionError(errMsg);
        toast.error(errMsg);
      }
    } catch (err) {
      const errMsg =
        err.response?.data?.message ||
        'Gagal memperbarui status tugas. Pastikan Anda memiliki hak akses.';
      setActionError(errMsg);
      toast.error(errMsg);
    } finally {
      setIsUpdatingStatus(false);
    }
  };

  const statusMeta = TASK_STATUS_STYLES[task?.status] || {
    label: task?.status || 'Belum Dimulai',
  };

  const priorityMeta = TASK_PRIORITY_STYLES[task?.priority] || {
    label: task?.priority || 'Sedang',
  };

  const scopeName = task?.event?.name || task?.division?.name || 'Tugas Umum';
  const pic = task?.pic || task?.pics?.[0];
  const coordinator = task?.coordinator;

  const colorPalette = useMemo(() => {
    if (Array.isArray(task?.color_palette) && task.color_palette.length > 0) {
      return task.color_palette.map((c) => (typeof c === 'string' ? c : c.hex_code || ''));
    }
    const dsColors =
      task?.event?.design_system?.colors || task?.division?.design_system?.colors || [];
    return dsColors.map((c) => c.hex_code || c);
  }, [task]);

  if (loading) {
    return (
      <div className="min-h-screen bg-slate-100 p-6">
        <div className="max-w-6xl mx-auto space-y-6">
          <Card accent="top">
            <CardContent className="p-6 space-y-4">
              <div className="flex items-center justify-between">
                <Text variant="mono" className="text-[#0C8C5E]">
                  MEMUAT WORKSPACE TUGAS BANTUKOOR...
                </Text>
                <Badge variant="neutral">
                  {scopeSlug} / {picSlug} / #{taskNumber}
                </Badge>
              </div>
              <Skeleton variant="text" lines={3} />
            </CardContent>
          </Card>
          <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <Skeleton variant="card" className="lg:col-span-2 h-48" />
            <Skeleton variant="card" className="h-48" />
          </div>
        </div>
      </div>
    );
  }

  if (error || !task) {
    return (
      <div className="min-h-screen bg-slate-100 flex items-center justify-center p-6">
        <Card accent="top" className="max-w-lg w-full border-2 border-slate-900">
          <CardContent className="p-8 space-y-4">
            <Heading level={2}>Tugas Tidak Ditemukan</Heading>
            <Alert variant="danger" title="Workspace Tidak Tersedia">
              {error || 'Tugas dengan parameter jobdesk yang Anda masukkan tidak dapat ditemukan.'}
            </Alert>
            <div className="pt-2 flex flex-wrap items-center gap-3">
              <Link to="/dashboard/tasks">
                <Button variant="black" size="sm" leftIcon={<ArrowLeft className="size-3.5" />}>
                  Kembali ke Daftar Tugas
                </Button>
              </Link>
              <Button
                variant="white"
                size="sm"
                onClick={() => window.location.reload()}
                leftIcon={<RefreshCw className="size-3.5" />}
              >
                Coba Lagi
              </Button>
            </div>
          </CardContent>
        </Card>
      </div>
    );
  }

  const currentUrl = typeof window !== 'undefined' ? window.location.href : '';

  const submitTabs = [
    {
      key: 'link',
      label: 'Tautan (Drive/Canva)',
      icon: <Link2 className="size-3.5" />,
    },
    {
      key: 'file',
      label: 'Unggah Berkas',
      icon: <Upload className="size-3.5" />,
    },
  ];

  return (
    <div className="min-h-screen bg-slate-100 text-slate-900 pb-20 selection:bg-[#0C8C5E] selection:text-white">
      {/* Top Bar Navigasi Workspace */}
      <header className="border-b-2 border-slate-900 bg-white sticky top-0 z-40">
        <div className="max-w-6xl mx-auto px-4 sm:px-6 py-3 flex items-center justify-between gap-4">
          <div className="flex items-center gap-3 min-w-0">
            <Link to="/dashboard/tasks">
              <IconButton
                variant="white"
                size="sm"
                icon={<ArrowLeft className="size-4" />}
                label="Kembali ke Dashboard"
              />
            </Link>
            <div className="min-w-0">
              <Text variant="label" className="text-[#0C8C5E]">
                WORKSPACE PIC • BANTUKOOR
              </Text>
              <Heading level={4} className="truncate max-w-xs sm:max-w-md">
                {scopeName}
              </Heading>
            </div>
          </div>

          <div className="flex items-center gap-2 shrink-0">
            <CopyButton
              value={currentUrl}
              label="Salin Link"
              copiedLabel="Link Tersalin"
              variant="outline"
              size="sm"
              onCopied={() => toast.success('Tautan workspace berhasil disalin!')}
            />

            {isLoggedIn ? (
              <Link to="/dashboard">
                <Button variant="black" size="sm">
                  Dashboard
                </Button>
              </Link>
            ) : (
              <Link to={loginRedirectUrl}>
                <Button variant="primary" size="sm">
                  Masuk
                </Button>
              </Link>
            )}
          </div>
        </div>
      </header>

      <main className="max-w-6xl mx-auto px-4 sm:px-6 pt-6 space-y-6">
        <Breadcrumb
          items={[
            { label: 'Dashboard', to: '/dashboard' },
            { label: 'Job Desk', to: '/dashboard/tasks' },
            { label: scopeName },
            { label: `Tugas #${task.pic_task_number || task.id}` },
          ]}
        />

        {actionSuccess && (
          <Alert variant="success" title="Berhasil" onClose={() => setActionSuccess(null)}>
            {actionSuccess}
          </Alert>
        )}

        {actionError && (
          <Alert variant="danger" title="Terjadi Kesalahan" onClose={() => setActionError(null)}>
            {actionError}
          </Alert>
        )}

        {/* Banner Catatan Revisi Aktif (Jika status perlu_revisi) */}
        {(task.status === 'perlu_revisi' || task.revision_notes) && (
          <Alert variant="warning" title="CATATAN REVISI DARI PEMBERI TUGAS / KOORDINATOR">
            {task.revision_notes ||
              'Harap periksa kembali detail tugas dan unggah perbaikan hasil karya.'}
          </Alert>
        )}

        {/* HEADER KARTU TUGAS UTAMA */}
        <Card accent="top" className="border-2 border-slate-900">
          <CardContent className="p-6 md:p-8 space-y-6">
            <div className="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-200">
              <div className="flex flex-wrap items-center gap-2">
                <Badge variant={getStatusVariant(task.status)} size="md">
                  {statusMeta.label}
                </Badge>
                <Badge variant={getPriorityVariant(task.priority)} size="md">
                  Prioritas: {priorityMeta.label}
                </Badge>
                <Badge variant="outline" size="md">
                  Tugas #{task.pic_task_number || task.id}
                </Badge>
              </div>

              <div className="text-[11px] font-mono tabular-nums text-slate-600 flex items-center gap-1.5">
                <Calendar className="size-3.5 text-slate-400" />
                <span>
                  Tenggat: <strong className="text-slate-900">{formatWitaDateTime(task.deadline)}</strong>
                </span>
              </div>
            </div>

            <div>
              <Heading level={1}>{task.name}</Heading>
              {task.category && (
                <div className="mt-2 flex flex-wrap items-center gap-2">
                  <Badge variant="neutral" className="max-w-full whitespace-normal text-left">{task.category}</Badge>
                  {task.subcategory && <Badge variant="outline" className="max-w-full whitespace-normal text-left">{task.subcategory}</Badge>}
                </div>
              )}
            </div>

            {/* Info PIC & Koordinator */}
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 bg-slate-50/70 p-4 border border-slate-200">
              <div className="flex items-start gap-3">
                <Avatar name={pic?.name || 'PIC'} size="md" tone="primary" />
                <div>
                  <Text variant="label">PIC TERPILIH (PENANGGUNG JAWAB)</Text>
                  <div className="text-sm font-bold text-slate-900 mt-1 flex items-center gap-2">
                    <span>{pic?.name || 'Belum ditentukan'}</span>
                    {pic?.nickname && (
                      <Text variant="mono" className="text-xs">
                        ({pic.nickname})
                      </Text>
                    )}
                  </div>
                  {isLoggedIn && pic?.phone && (
                    <Text variant="mono" className="text-[11px] mt-0.5 block">
                      @{pic.phone}
                    </Text>
                  )}
                </div>
              </div>

              <div className="flex items-start gap-3">
                <Avatar
                  name={coordinator?.name || 'Koordinator'}
                  size="md"
                  tone="secondary"
                />
                <div>
                  <Text variant="label">PEMBERI TUGAS / KOORDINATOR</Text>
                  <div className="text-sm font-bold text-slate-900 mt-1 flex items-center gap-1.5">
                    <ShieldCheck className="size-4 text-[#F97316]" />
                    <span>{coordinator?.name || 'Koordinator Acara / Divisi'}</span>
                  </div>
                  <Text variant="muted" className="text-[11px] mt-0.5">
                    {coordinator?.role_in_division || coordinator?.global_role || 'Pengarah Acara'}
                  </Text>
                </div>
              </div>
            </div>
          </CardContent>
        </Card>

        {/* BRIEF & DESIGN KIT RESMI */}
        <div className="grid grid-cols-1 lg:grid-cols-3 gap-6">
          {/* Kolom Kiri: Brief & Copywriting (2/3) */}
          <div className="lg:col-span-2 space-y-6">
            {/* Brief Deskripsi */}
            <Card className="border-2 border-slate-900">
              <CardHeader>
                <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
                  <FileText className="size-4 text-[#0C8C5E]" />
                  <span>Brief & Deskripsi Tugas</span>
                </CardTitle>
              </CardHeader>
              <CardContent>
                <div className="text-xs text-slate-800 whitespace-pre-line leading-relaxed">
                  {task.description || 'Tidak ada uraian brief tambahan.'}
                </div>
              </CardContent>
            </Card>

            {/* Teks Copywriting Wajib */}
            {task.copywriting && (
              <Card className="border-2 border-slate-900">
                <CardHeader className="flex flex-row items-center justify-between gap-2">
                  <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
                    <Sparkles className="size-4 text-[#F97316]" />
                    <span>Copywriting Wajib Dimasukkan</span>
                  </CardTitle>
                  <CopyButton
                    value={task.copywriting}
                    label="Salin Copy"
                    copiedLabel="Copy Tersalin"
                    variant="outline"
                    size="sm"
                    onCopied={() => toast.success('Teks copywriting berhasil disalin!')}
                  />
                </CardHeader>
                <CardContent>
                  <div className="p-4 bg-slate-50 border border-slate-200 text-xs font-mono text-slate-800 whitespace-pre-line leading-relaxed selection:bg-[#F97316] selection:text-white">
                    {task.copywriting}
                  </div>
                </CardContent>
              </Card>
            )}

            {/* Arahan Visual & Catatan Supergrafis */}
            {(task.visual_direction || task.event?.design_system?.visual_direction) && (
              <Card className="border-2 border-slate-900">
                <CardHeader>
                  <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
                    <Eye className="size-4 text-[#0C8C5E]" />
                    <span>Arahan Visual & Mood Desain</span>
                  </CardTitle>
                </CardHeader>
                <CardContent className="space-y-3">
                  <Text variant="body">
                    {task.visual_direction || task.event?.design_system?.visual_direction}
                  </Text>
                  {task.event?.design_system?.supergraphic_notes && (
                    <>
                      <Divider label="Pattern / Supergrafis" />
                      <Text variant="muted" className="text-[11px]">
                        {task.event.design_system.supergraphic_notes}
                      </Text>
                    </>
                  )}
                </CardContent>
              </Card>
            )}

            {/* Checklist Tugas */}
            {task.checklists && task.checklists.length > 0 && (
              <Card className="border-2 border-slate-900">
                <CardHeader className="flex flex-row items-center justify-between gap-2">
                  <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
                    <CheckCircle2 className="size-4 text-[#0C8C5E]" />
                    <span>Checklist Pengerjaan</span>
                  </CardTitle>
                  <Badge variant="primary">
                    {task.checklists.filter((c) => c.is_done).length}/{task.checklists.length} Selesai
                  </Badge>
                </CardHeader>
                <CardContent className="p-0">
                  <div className="divide-y divide-slate-100">
                    {task.checklists.map((item) => (
                      <div key={item.id} className="p-3 bg-slate-50/50">
                        <Checkbox
                          checked={Boolean(item.is_done)}
                          disabled
                          onChange={() => {}}
                          label={
                            <span
                              className={
                                item.is_done
                                  ? 'line-through text-slate-400'
                                  : 'text-slate-800 font-semibold'
                              }
                            >
                              {item.label || item.title}
                            </span>
                          }
                        />
                      </div>
                    ))}
                  </div>
                </CardContent>
              </Card>
            )}
          </div>

          {/* Kolom Kanan: Design Kit Resmi & Tautan (1/3) */}
          <div className="space-y-6">
            {/* Palet Warna Resmi */}
            <Card className="border-2 border-slate-900">
              <CardHeader>
                <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
                  <Palette className="size-4 text-[#0C8C5E]" />
                  <span>Palet Warna Resmi</span>
                </CardTitle>
              </CardHeader>
              <CardContent>
                {colorPalette.length > 0 ? (
                  <div className="space-y-3">
                    <div className="grid grid-cols-2 gap-2">
                      {colorPalette.map((hex, i) => (
                        <ColorSwatch
                          key={`${hex}-${i}`}
                          hex={hex}
                          onCopied={(copiedHex) =>
                            toast.success(`Kode warna ${copiedHex} berhasil disalin!`)
                          }
                        />
                      ))}
                    </div>

                    <Button
                      variant="outline"
                      size="sm"
                      fullWidth
                      onClick={handleDownloadPalette}
                      leftIcon={<Download className="size-3.5" />}
                    >
                      Unduh Palet Warna (.PNG)
                    </Button>
                  </div>
                ) : (
                  <Text variant="muted" className="italic">
                    Belum ada palet warna yang dikonfigurasi pada acara ini.
                  </Text>
                )}
              </CardContent>
            </Card>

            {/* Tautan Master & Referensi */}
            <Card className="border-2 border-slate-900">
              <CardHeader>
                <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
                  <Link2 className="size-4 text-[#F97316]" />
                  <span>Tautan Aset & Template</span>
                </CardTitle>
              </CardHeader>
              <CardContent className="space-y-2 text-xs">
                {task.event?.design_system?.links?.find(
                  (l) => l.category === 'drive_asset' || l.service_type === 'google_drive'
                ) && (
                  <a
                    href={
                      task.event.design_system.links.find(
                        (l) => l.category === 'drive_asset' || l.service_type === 'google_drive'
                      ).url
                    }
                    target="_blank"
                    rel="noreferrer"
                    className="p-3 border border-slate-300 hover:border-slate-900 flex items-center justify-between text-slate-800 hover:bg-slate-50 transition-colors"
                  >
                    <span className="font-semibold flex items-center gap-2 truncate">
                      <FolderOpen className="size-4 text-[#0C8C5E] shrink-0" />
                      <span>Google Drive Master Acara</span>
                    </span>
                    <ExternalLink className="size-3.5 text-slate-400 shrink-0" />
                  </a>
                )}

                {task.event?.design_system?.links?.find((l) => l.service_type === 'canva') && (
                  <a
                    href={task.event.design_system.links.find((l) => l.service_type === 'canva').url}
                    target="_blank"
                    rel="noreferrer"
                    className="p-3 border border-slate-300 hover:border-slate-900 flex items-center justify-between text-slate-800 hover:bg-slate-50 transition-colors"
                  >
                    <span className="font-semibold flex items-center gap-2 truncate">
                      <Sparkles className="size-4 text-[#F97316] shrink-0" />
                      <span>Template Canva Acara</span>
                    </span>
                    <ExternalLink className="size-3.5 text-slate-400 shrink-0" />
                  </a>
                )}

                {task.links &&
                  task.links.map((link) => (
                    <a
                      key={link.id}
                      href={link.url}
                      target="_blank"
                      rel="noreferrer"
                      className="p-3 border border-slate-300 hover:border-slate-900 flex items-center justify-between text-slate-800 hover:bg-slate-50 transition-colors"
                    >
                      <span className="font-semibold flex items-center gap-2 truncate">
                        <Link2 className="size-4 text-slate-500 shrink-0" />
                        <span className="truncate">{link.label || link.url}</span>
                      </span>
                      <ExternalLink className="size-3.5 text-slate-400 shrink-0" />
                    </a>
                  ))}

                {task.drive_ref_links &&
                  task.drive_ref_links.map((url, i) => (
                    <a
                      key={i}
                      href={url}
                      target="_blank"
                      rel="noreferrer"
                      className="p-3 border border-slate-300 hover:border-slate-900 flex items-center justify-between text-slate-800 hover:bg-slate-50 transition-colors"
                    >
                      <span className="font-semibold flex items-center gap-2 truncate">
                        <FolderOpen className="size-4 text-[#0C8C5E] shrink-0" />
                        <span className="truncate">Referensi Drive #{i + 1}</span>
                      </span>
                      <ExternalLink className="size-3.5 text-slate-400 shrink-0" />
                    </a>
                  ))}

                {!task.event?.design_system?.links?.length &&
                  !task.links?.length &&
                  !task.drive_ref_links?.length && (
                    <Text variant="muted" className="italic">
                      Tidak ada tautan aset tambahan.
                    </Text>
                  )}
              </CardContent>
            </Card>
          </div>
        </div>

        {/* AREA HASIL PENGERJAAN & ANCHOR #HASIL */}
        <section id="hasil" ref={hasilRef} className="scroll-mt-20">
          <Card accent="top" className="border-2 border-slate-900">
            <CardHeader className="flex flex-wrap items-center justify-between gap-4 border-b-2 border-slate-900">
              <div className="space-y-1">
                <div className="flex flex-wrap items-center gap-2">
                  <Text variant="label" className="text-[#0C8C5E]">
                    AREA KERJA & SETORAN KARYA
                  </Text>
                  {!canExecute && (
                    <Badge variant="outline" size="sm">
                      Read-Only
                    </Badge>
                  )}
                </div>
                <Heading level={2} className="mt-0.5">
                  Hasil Pengerjaan PIC (Uploads)
                </Heading>
              </div>

              {/* Panel Aksi Review untuk Koordinator / Admin */}
              {canReview && (
                <div className="flex flex-wrap items-center gap-2">
                  <Button
                    variant="success"
                    size="sm"
                    onClick={() => {
                      setReviewAction('approve');
                      setIsReviewModalOpen(true);
                    }}
                    leftIcon={<Check className="size-4" />}
                  >
                    Setujui (Approve)
                  </Button>
                  <Button
                    variant="danger"
                    size="sm"
                    onClick={() => {
                      setReviewAction('need_revision');
                      setIsReviewModalOpen(true);
                    }}
                    leftIcon={<AlertTriangle className="size-4" />}
                  >
                    Minta Revisi
                  </Button>
                </div>
              )}
            </CardHeader>

            <CardContent className="p-6 md:p-8 space-y-6">
              {/* Riwayat Versi Hasil Karya */}
              <div className="space-y-4">
                <Text variant="label">
                  Riwayat Berkas & Tautan Disetor ({task.uploads?.length || 0})
                </Text>

                {task.uploads && task.uploads.length > 0 ? (
                  <div className="space-y-3">
                    {task.uploads.map((upload) => (
                      <Card
                        key={upload.id}
                        className="border-2 border-slate-200 hover:border-slate-900 bg-slate-50"
                      >
                        <CardContent className="p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
                          <div className="space-y-1.5 min-w-0">
                            <div className="flex flex-wrap items-center gap-2">
                              <Badge variant="black">v{upload.version_number}</Badge>
                              {upload.is_final_candidate && (
                                <Badge variant="success">Kandidat Final</Badge>
                              )}
                              <Text variant="mono" className="text-[11px] tabular-nums">
                                {new Date(upload.created_at).toLocaleDateString('id-ID', {
                                  day: 'numeric',
                                  month: 'short',
                                  year: 'numeric',
                                  hour: '2-digit',
                                  minute: '2-digit',
                                })}
                              </Text>
                            </div>

                            <div className="text-xs font-bold text-slate-900 flex items-center gap-1.5">
                              {upload.output_type === 'image' ? (
                                <Image className="size-3.5 text-[#0C8C5E] shrink-0" />
                              ) : (
                                <Link2 className="size-3.5 text-[#F97316] shrink-0" />
                              )}
                              <span className="truncate max-w-md">
                                {upload.file_name || upload.file_url || upload.source_link}
                              </span>
                            </div>

                            {upload.notes && (
                              <div className="text-[11px] text-slate-600 bg-white p-2 border border-slate-200 mt-1">
                                {upload.notes}
                              </div>
                            )}
                          </div>

                          <div className="flex flex-wrap items-center gap-2 shrink-0">
                            {upload.file_url && (
                              <a
                                href={upload.file_url}
                                target="_blank"
                                rel="noreferrer"
                                className="px-3 h-8 bg-[#0F172A] text-white text-xs font-bold hover:bg-slate-800 transition-colors inline-flex items-center gap-1.5"
                              >
                                <ExternalLink className="size-3.5" />
                                <span>Buka Hasil</span>
                              </a>
                            )}
                            {upload.source_link && upload.source_link !== upload.file_url && (
                              <a
                                href={upload.source_link}
                                target="_blank"
                                rel="noreferrer"
                                className="px-3 h-8 border border-slate-300 bg-white text-slate-800 text-xs font-bold hover:border-slate-900 transition-colors inline-flex items-center gap-1.5"
                              >
                                <Link2 className="size-3.5" />
                                <span>Master File</span>
                              </a>
                            )}
                            {canReview && (
                              <IconButton
                                variant="white"
                                size="sm"
                                icon={<Trash2 className="size-3.5 text-red-600" />}
                                onClick={() => setDeleteUploadTarget(upload)}
                                label="Hapus riwayat berkas"
                              />
                            )}
                          </div>
                        </CardContent>
                      </Card>
                    ))}
                  </div>
                ) : (
                  <EmptyState
                    icon={<Upload className="size-6" />}
                    title="Belum ada hasil pengerjaan disetor"
                    description={
                      canExecute
                        ? 'Gunakan formulir di bawah untuk menyerahkan draf atau link desain pertama Anda.'
                        : 'Belum ada hasil karya atau tautan yang disetor pada tugas ini.'
                    }
                  />
                )}
              </div>

              {/* GERBANG OTENTIKASI & FORMULIR SETOR HASIL KERJA */}
              {!isLoggedIn ? (
                <Card className="border-2 border-slate-900 bg-slate-50">
                  <CardContent className="p-6 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div className="flex items-start gap-3">
                      <Lock className="size-5 text-[#0C8C5E] shrink-0 mt-0.5" />
                      <div className="space-y-1">
                        <div className="flex flex-wrap items-center gap-2">
                          <Heading level={3} className="text-sm">
                            Mode Read-Only Publik
                          </Heading>
                          <Badge variant="outline" size="sm">
                            Perlu Masuk
                          </Badge>
                        </div>
                        <Text variant="muted" className="text-xs leading-relaxed">
                          Brief dan riwayat hasil karya dapat dibaca publik. Masuk sebagai PIC
                          terpilih atau Koordinator tugas untuk memperbarui status dan menyetor
                          hasil pekerjaan.
                        </Text>
                      </div>
                    </div>

                    <Link to={loginRedirectUrl} className="shrink-0">
                      <Button
                        variant="primary"
                        size="md"
                        leftIcon={<Lock className="size-4" />}
                      >
                        Masuk sebagai PIC / Koordinator untuk Setor Hasil
                      </Button>
                    </Link>
                  </CardContent>
                </Card>
              ) : !canExecute ? (
                <Alert
                  variant="info"
                  title="Mode Read-Only — Akses Terbatas"
                >
                  <div className="space-y-2">
                    <Text variant="body" className="text-xs leading-relaxed">
                      Anda masuk sebagai{' '}
                      <strong>{authUserSession?.name || authUser?.name || 'Anggota'}</strong>, namun
                      akun Anda tidak terdaftar sebagai PIC terpilih maupun Koordinator pada tugas
                      ini. Formulir setor hasil dan tombol review dinonaktifkan.
                    </Text>
                    <div>
                      <Badge variant="outline" size="sm">
                        Read-Only
                      </Badge>
                    </div>
                  </div>
                </Alert>
              ) : (
                <div className="space-y-6">
                  {/* Update Status Lapangan Cepat */}
                  <form
                    onSubmit={handleUpdateFieldStatus}
                    className="p-4 border-2 border-slate-900 bg-white flex flex-col sm:flex-row sm:items-end gap-3"
                  >
                    <div className="flex-1 min-w-0">
                      <Select
                        label={
                          canReview
                            ? 'Pembaruan Status Tugas (Koordinator)'
                            : 'Pembaruan Status Lapangan PIC'
                        }
                        hint={
                          canReview
                            ? 'Koordinator dapat mengatur seluruh status tugas.'
                            : 'PIC dapat memperbarui progres lapangan hingga Menunggu Approval.'
                        }
                        value={statusDraft}
                        onChange={(e) => setStatusDraft(e.target.value)}
                        options={statusSelectOptions}
                      />
                    </div>
                    <Button
                      type="submit"
                      variant="black"
                      size="md"
                      loading={isUpdatingStatus}
                      disabled={!statusDraft || statusDraft === task.status}
                      leftIcon={<RefreshCw className="size-3.5" />}
                      className="shrink-0"
                    >
                      Perbarui Status
                    </Button>
                  </form>

                  {/* FORMULIR SETOR HASIL KERJA PIC */}
                  <form
                    onSubmit={handleSubmitResult}
                    className="p-6 border-2 border-slate-900 bg-slate-50 space-y-4"
                  >
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
                      <div className="text-xs font-mono uppercase tracking-wider font-bold text-slate-900 flex items-center gap-2">
                        <Upload className="size-4 text-[#0C8C5E]" />
                        <span>Formulir Setor Hasil Pengerjaan Baru</span>
                      </div>
                      <Tabs
                        variant="boxed"
                        activeTab={submitMode}
                        onChange={setSubmitMode}
                        tabs={submitTabs}
                      />
                    </div>

                    {submitMode === 'link' ? (
                      <div className="space-y-3">
                        <Input
                          type="url"
                          label="Tautan Hasil Karya (Google Drive / Canva / Figma)"
                          required
                          value={resultUrl}
                          onChange={(e) => setResultUrl(e.target.value)}
                          placeholder="https://drive.google.com/file/d/... atau https://www.canva.com/design/..."
                          className="font-mono"
                        />

                        <Input
                          type="url"
                          label="Tautan Master / Edit Source (Opsional)"
                          value={sourceLink}
                          onChange={(e) => setSourceLink(e.target.value)}
                          placeholder="Tautan Canva template atau file master yang bisa diedit panitia..."
                          className="font-mono"
                        />
                      </div>
                    ) : (
                      <FileUploadZone
                        label="Pilih Berkas Karya (Gambar, PDF, Dokumen, maks 25MB) *"
                        hint="Mendukung PNG, JPG, PDF, DOCX, dan ZIP"
                        file={resultFile}
                        onFileSelect={setResultFile}
                      />
                    )}

                    <Textarea
                      label="Catatan Penjelasan PIC ke Koordinator (Opsional)"
                      rows={2}
                      value={resultNotes}
                      onChange={(e) => setResultNotes(e.target.value)}
                      placeholder="Contoh: Sudah selesai versi 2 sesuai arahan warna oranye dan copywriting revisi..."
                    />

                    {/* Checkbox Notifikasi WhatsApp & Submit */}
                    <div className="pt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200">
                      <Checkbox
                        checked={notifyGroup}
                        onChange={(checked) => setNotifyGroup(checked)}
                        label={
                          <span className="inline-flex items-center gap-1.5">
                            <MessageSquare className="size-3.5 text-[#0C8C5E]" />
                            <span>Informasikan progres ke grup WhatsApp panitia</span>
                          </span>
                        }
                      />

                      <Button
                        type="submit"
                        variant="primary"
                        size="md"
                        loading={isSubmittingResult}
                        leftIcon={<Send className="size-4" />}
                      >
                        Setor Hasil Kerja
                      </Button>
                    </div>
                  </form>
                </div>
              )}
            </CardContent>
          </Card>
        </section>

        {/* LOG RIWAYAT PERUBAHAN TUGAS */}
        {task.status_logs && task.status_logs.length > 0 && (
          <Card className="border-2 border-slate-900">
            <CardHeader>
              <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-widest">
                <Clock className="size-4 text-slate-500" />
                <span>Riwayat Aktivitas & Perubahan Status</span>
              </CardTitle>
            </CardHeader>
            <CardContent className="p-0">
              <div className="divide-y divide-slate-100 max-h-56 overflow-y-auto">
                {task.status_logs.map((log) => (
                  <div
                    key={log.id}
                    className="p-3.5 text-xs flex items-start justify-between gap-4"
                  >
                    <div>
                      <div className="font-bold text-slate-800">
                        {log.note || `Status berubah ke ${log.to_status}`}
                      </div>
                      <Text variant="muted" className="text-[11px] mt-0.5">
                        Oleh: {log.changed_by?.name || 'Sistem'}
                      </Text>
                    </div>
                    <Text variant="mono" className="text-[10px] tabular-nums shrink-0">
                      {new Date(log.created_at).toLocaleDateString('id-ID', {
                        day: 'numeric',
                        month: 'short',
                        hour: '2-digit',
                        minute: '2-digit',
                      })}
                    </Text>
                  </div>
                ))}
              </div>
            </CardContent>
          </Card>
        )}
      </main>

      {/* MODAL REVIEW KOORDINATOR (Approve / Perlu Revisi) */}
      <Modal
        isOpen={isReviewModalOpen}
        onClose={() => !isSubmittingReview && setIsReviewModalOpen(false)}
        title={
          reviewAction === 'approve' ? 'Setujui Tugas (Approve)' : 'Minta Revisi Tugas'
        }
        subtitle="REVIEW KOORDINATOR / PEMBERI TUGAS"
        size="md"
        footer={
          <>
            <Button
              variant="white"
              size="sm"
              onClick={() => setIsReviewModalOpen(false)}
              disabled={isSubmittingReview}
            >
              Batal
            </Button>
            <Button
              variant={reviewAction === 'approve' ? 'success' : 'danger'}
              size="sm"
              onClick={() => handleReviewTask(reviewAction)}
              loading={isSubmittingReview}
              leftIcon={
                reviewAction === 'approve' ? (
                  <CheckCircle2 className="size-3.5" />
                ) : (
                  <AlertTriangle className="size-3.5" />
                )
              }
            >
              {reviewAction === 'approve' ? 'Ya, Setujui Tugas' : 'Kirim Catatan Revisi'}
            </Button>
          </>
        }
      >
        {reviewAction === 'approve' ? (
          <Text variant="body" className="leading-relaxed">
            Apakah Anda yakin ingin menyetujui tugas <strong>{task.name}</strong>? Status akan
            diubah menjadi <strong>Approved</strong> dan notifikasi ucapan terima kasih akan
            dikirimkan ke grup WhatsApp.
          </Text>
        ) : (
          <Textarea
            label="Catatan Revisi untuk PIC (Wajib diisi)"
            required
            rows={4}
            value={revisionNotes}
            onChange={(e) => setRevisionNotes(e.target.value)}
            placeholder="Sebutkan hal-hal yang perlu diperbaiki (contoh: font judul terlalu kecil, logo sponsor belum dimasukkan, dsb.)..."
          />
        )}
      </Modal>

      {/* KONFIRMASI HAPUS RIWAYAT UPLOAD */}
      <ConfirmDialog
        isOpen={Boolean(deleteUploadTarget)}
        onClose={() => !isDeletingUpload && setDeleteUploadTarget(null)}
        onConfirm={handleConfirmDeleteUpload}
        title="Hapus Riwayat Berkas"
        description={`Apakah Anda yakin ingin menghapus versi karya v${deleteUploadTarget?.version_number || ''}? Tindakan ini tidak dapat dibatalkan.`}
        variant="danger"
        confirmLabel="Ya, Hapus Berkas"
        loading={isDeletingUpload}
      />
    </div>
  );
}
