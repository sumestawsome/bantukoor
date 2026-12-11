import { useEffect, useState } from 'react';
import {
  Activity,
  AlertTriangle,
  ArrowRight,
  Building2,
  Calendar as CalendarIcon,
  CalendarClock,
  CheckCircle2,
  CheckSquare,
  ChevronLeft,
  ChevronRight,
  ClipboardList,
  ExternalLink,
  Flag,
  FolderOpen,
  Layers,
  MessageCircle,
  Mic,
  Palette,
  RefreshCw,
  Send,
  ShieldAlert,
  UserCheck,
  Users,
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
  ColorSwatch,
  CopyButton,
  EmptyState,
  Heading,
  IconButton,
  Modal,
  ProgressBar,
  SearchInput,
  Select,
  Skeleton,
  StatCard,
  StatusDot,
  Text,
  useToast,
} from '@/components/ui';
import BulkReviewModal from '../components/tasks/BulkReviewModal';
import VoiceJobdeskModal from '../components/tasks/VoiceJobdeskModal';
import { useAuth } from '../contexts/AuthContext';
import api from '../lib/api';
import { cachedGet } from '../lib/queryCache';
import { canManageTasks } from '../lib/permissions';
import {
  getEventStatusMeta,
  getTaskPriorityMeta,
  getTaskStatusMeta,
  ROLE_LABELS,
  TASK_STATUS_OPTIONS,
} from '../lib/statusStyles';

const MONTH_NAMES_ID = [
  'Januari',
  'Februari',
  'Maret',
  'April',
  'Mei',
  'Juni',
  'Juli',
  'Agustus',
  'September',
  'Oktober',
  'November',
  'Desember',
];

const WEEKDAY_LABELS = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

const PRIORITY_RANK = {
  kritis: 0,
  tinggi: 1,
  sedang: 2,
  rendah: 3,
};

const DASHBOARD_STATUS_FILTER_OPTIONS = [
  { value: 'all', label: 'Semua Status' },
  { value: 'belum_dimulai', label: 'Belum Dimulai' },
  { value: 'sedang_dikerjakan', label: 'Sedang Dikerjakan' },
  { value: 'menunggu_materi', label: 'Menunggu Materi' },
  { value: 'butuh_bantuan', label: 'Butuh Bantuan' },
  { value: 'stuck', label: 'Kendala / Stuck' },
  { value: 'draft_selesai', label: 'Draft Selesai' },
  { value: 'perlu_revisi', label: 'Perlu Revisi' },
  { value: 'menunggu_approval', label: 'Menunggu Approval' },
  { value: 'approved', label: 'Approved' },
];

const ROW_STATUS_OPTIONS = TASK_STATUS_OPTIONS.filter((opt) =>
  DASHBOARD_STATUS_FILTER_OPTIONS.some((f) => f.value === opt.value)
);

function getTaskStatusBadgeVariant(status) {
  if (status === 'approved' || status === 'selesai') return 'success';
  if (status === 'sedang_dikerjakan' || status === 'revisi_dikerjakan') return 'secondary';
  if (status === 'draft_selesai') return 'primary';
  if (status === 'stuck' || status === 'perlu_revisi') return 'danger';
  if (status === 'menunggu_materi' || status === 'butuh_bantuan' || status === 'menunggu_approval') {
    return 'warning';
  }
  return 'neutral';
}

function getTaskPriorityBadgeVariant(priority) {
  if (priority === 'kritis') return 'danger';
  if (priority === 'tinggi') return 'secondary';
  if (priority === 'sedang') return 'neutral';
  return 'outline';
}

function getEventStatusBadgeVariant(status) {
  if (status === 'persiapan') return 'primary';
  if (status === 'berlangsung') return 'secondary';
  if (status === 'selesai') return 'black';
  if (status === 'dibatalkan') return 'danger';
  return 'neutral';
}

function extractYmd(value) {
  if (!value || typeof value !== 'string') return null;
  const match = value.match(/^(\d{4})-(\d{2})-(\d{2})/);
  if (!match) return null;
  return {
    ymd: `${match[1]}-${match[2]}-${match[3]}`,
    year: Number(match[1]),
    month: Number(match[2]) - 1,
    day: Number(match[3]),
  };
}

function formatDateTimeLabel(value) {
  if (!value) return '-';
  const parsed = new Date(value);
  if (Number.isNaN(parsed.getTime())) {
    return String(value).slice(0, 16).replace('T', ' ');
  }
  return parsed.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function isTaskCompleted(status) {
  return status === 'approved' || status === 'selesai';
}

function getPrimaryPic(task) {
  const first = task?.pics?.[0];
  return first?.user || first || null;
}

async function fetchDashboardBundle({ force = false } = {}) {
  const [eventsRes, tasksRes, divisionsRes, riskRes] = await Promise.all([
    cachedGet('/events', { force, ttlMs: 30000 }).catch(() => null),
    cachedGet('/tasks', { params: { include_recent_logs: 1 }, force, ttlMs: 25000 }).catch(() => null),
    cachedGet('/divisions', { force, ttlMs: 60000 }).catch(() => null),
    cachedGet('/risk-summary', { force, ttlMs: 30000 }).catch(() => null),
  ]);

  const eventsList = Array.isArray(eventsRes?.data?.data) ? eventsRes.data.data : [];
  const tasksList = Array.isArray(tasksRes?.data?.data) ? tasksRes.data.data : [];
  const divisionsList = Array.isArray(divisionsRes?.data?.data)
    ? divisionsRes.data.data
    : [];
  const riskSummary = riskRes?.data?.data || null;

  let activeEventDetail = eventsList[0] || null;
  if (activeEventDetail?.id && !Array.isArray(activeEventDetail.members)) {
    const detailRes = await cachedGet(`/events/${activeEventDetail.id}`, { force, ttlMs: 30000 }).catch(() => null);
    if (detailRes?.data?.data) {
      activeEventDetail = detailRes.data.data;
    }
  }

  // Gunakan status_logs yang sudah di-eager-load oleh /tasks?include_recent_logs=1 tanpa request ganda
  const targetTasks = tasksList.slice(0, 5);
  const logs = [];
  targetTasks.forEach((detail) => {
    if (!detail || !Array.isArray(detail.status_logs)) return;
    detail.status_logs.forEach((log) => {
      logs.push({
        id: `${detail.id}-${log.id}`,
        taskId: detail.id,
        taskName: detail.name,
        fromStatus: log.from_status,
        toStatus: log.to_status,
        changedByName: log.changed_by?.name || 'Sistem',
        source: log.source || 'web',
        note: log.note || '',
        createdAt: log.created_at,
      });
    });
  });

  logs.sort((a, b) => new Date(b.createdAt).getTime() - new Date(a.createdAt).getTime());

  return {
    events: eventsList,
    activeEventDetail,
    tasks: tasksList,
    divisions: divisionsList,
    activityLogs: logs,
    riskSummary,
  };
}

export default function DashboardPage({ section = 'overview' }) {
  const { user } = useAuth();
  const toast = useToast();
  const canManage = canManageTasks(user);

  const [events, setEvents] = useState([]);
  const [activeEventDetail, setActiveEventDetail] = useState(null);
  const [tasks, setTasks] = useState([]);
  const [divisions, setDivisions] = useState([]);
  const [activityLogs, setActivityLogs] = useState([]);
  const [riskSummary, setRiskSummary] = useState(null);

  const [statusFilter, setStatusFilter] = useState('all');
  const [searchQuery, setSearchQuery] = useState('');
  const [isLoading, setIsLoading] = useState(true);
  const [fetchError, setFetchError] = useState(null);
  const [updatingTaskId, setUpdatingTaskId] = useState(null);
  const [voiceModalOpen, setVoiceModalOpen] = useState(false);
  const [parsedAiResult, setParsedAiResult] = useState(null);
  const [whatsappPreviewText, setWhatsappPreviewText] = useState(null);

  const [calendarCursor, setCalendarCursor] = useState(() => ({
    year: 2026,
    month: 10, // November 2026 (0-indexed)
  }));

  useEffect(() => {
    let cancelled = false;

    fetchDashboardBundle()
      .then((bundle) => {
        if (cancelled) return;
        setEvents(bundle.events);
        setActiveEventDetail(bundle.activeEventDetail);
        setTasks(bundle.tasks);
        setDivisions(bundle.divisions);
        setActivityLogs(bundle.activityLogs);
        setRiskSummary(bundle.riskSummary);
        setFetchError(null);

        const eventYmd = extractYmd(bundle.activeEventDetail?.event_date);
        if (eventYmd) {
          setCalendarCursor({ year: eventYmd.year, month: eventYmd.month });
        }
      })
      .catch(() => {
        if (!cancelled) {
          setFetchError('Gagal memuat data dashboard dari REST API Laravel.');
        }
      })
      .finally(() => {
        if (!cancelled) {
          setIsLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, []);

  const handleRefresh = async () => {
    setIsLoading(true);
    setFetchError(null);
    try {
      const bundle = await fetchDashboardBundle({ force: true });
      setEvents(bundle.events);
      setActiveEventDetail(bundle.activeEventDetail);
      setTasks(bundle.tasks);
      setDivisions(bundle.divisions);
      setActivityLogs(bundle.activityLogs);
      setRiskSummary(bundle.riskSummary);
      toast.success('Data dashboard berhasil disegarkan.');
    } catch {
      setFetchError('Gagal menyegarkan data dari backend.');
      toast.error('Gagal menyegarkan data dari backend.');
    } finally {
      setIsLoading(false);
    }
  };

  const handleStatusChange = async (taskId, newStatus) => {
    const currentTask = tasks.find((t) => t.id === taskId);
    const oldStatus = currentTask?.status || null;
    if (!currentTask || oldStatus === newStatus) return;

    setUpdatingTaskId(taskId);
    try {
      const res = await api.patch(`/tasks/${taskId}/status`, {
        status: newStatus,
        note: 'Status diperbarui melalui Dashboard BantuKoor',
      });

      const updatedTask = res.data?.data;
      setTasks((prev) =>
        prev.map((item) =>
          item.id === taskId ? { ...item, status: updatedTask?.status || newStatus } : item
        )
      );

      const latestLog = updatedTask?.status_logs?.[0];
      setActivityLogs((prev) => [
        {
          id: `${taskId}-${latestLog?.id || Date.now()}`,
          taskId,
          taskName: currentTask.name,
          fromStatus: latestLog?.from_status ?? oldStatus,
          toStatus: latestLog?.to_status ?? newStatus,
          changedByName: latestLog?.changed_by?.name || 'Koordinator',
          source: latestLog?.source || 'web',
          note: latestLog?.note || 'Status diperbarui melalui Dashboard BantuKoor',
          createdAt: latestLog?.created_at || new Date().toISOString(),
        },
        ...prev,
      ]);
      toast.success(`Status "${currentTask.name}" diperbarui.`);
    } catch {
      setFetchError('Gagal memperbarui status tugas. Periksa koneksi backend.');
      toast.error('Gagal memperbarui status tugas.');
    } finally {
      setUpdatingTaskId(null);
    }
  };

  const activeEvent = activeEventDetail || events[0] || null;

  // Metrik ringkas
  const totalEvents = events.length;
  const totalTasks = tasks.length;
  const completedTasks = tasks.filter((t) => isTaskCompleted(t.status));
  const inProgressTasks = tasks.filter((t) => t.status === 'sedang_dikerjakan');
  const urgentQueueTasks = tasks
    .filter((t) => !isTaskCompleted(t.status))
    .sort((a, b) => {
      const rankA = PRIORITY_RANK[a.priority] ?? 99;
      const rankB = PRIORITY_RANK[b.priority] ?? 99;
      if (rankA !== rankB) return rankA - rankB;
      return new Date(a.deadline || '2099-12-31') - new Date(b.deadline || '2099-12-31');
    });

  const highPriorityPendingCount = urgentQueueTasks.filter(
    (t) =>
      t.priority === 'kritis' ||
      t.priority === 'tinggi' ||
      t.status === 'stuck' ||
      t.status === 'perlu_revisi'
  ).length;

  const calculatedTaskProgress =
    totalTasks > 0 ? Math.round((completedTasks.length / totalTasks) * 100) : 0;
  const eventProgressValue =
    activeEvent?.progress_percentage ?? calculatedTaskProgress;

  // Filter antrean job desk
  const filteredTasks = urgentQueueTasks
    .concat(tasks.filter((t) => isTaskCompleted(t.status)))
    .filter((task) => {
      const matchStatus = statusFilter === 'all' || task.status === statusFilter;
      const query = searchQuery.trim().toLowerCase();
      if (!query) return matchStatus;
      const picName = getPrimaryPic(task)?.name?.toLowerCase() || '';
      return (
        matchStatus &&
        ((task.name || '').toLowerCase().includes(query) ||
          (task.description || '').toLowerCase().includes(query) ||
          picName.includes(query))
      );
    });

  // Data Mini Kalender
  const firstDayOfMonth = new Date(calendarCursor.year, calendarCursor.month, 1).getDay();
  const daysInMonth = new Date(calendarCursor.year, calendarCursor.month + 1, 0).getDate();
  const calendarCells = [];
  for (let i = 0; i < firstDayOfMonth; i += 1) {
    calendarCells.push(null);
  }
  for (let d = 1; d <= daysInMonth; d += 1) {
    calendarCells.push(d);
  }

  const eventDateInfo = extractYmd(activeEvent?.event_date);
  const deadlineMap = {};
  tasks.forEach((task) => {
    const parsed = extractYmd(task.deadline);
    if (parsed) {
      if (!deadlineMap[parsed.ymd]) deadlineMap[parsed.ymd] = [];
      deadlineMap[parsed.ymd].push(task);
    }
  });

  const shiftCalendarMonth = (delta) => {
    setCalendarCursor((prev) => {
      const nextDate = new Date(prev.year, prev.month + delta, 1);
      return { year: nextDate.getFullYear(), month: nextDate.getMonth() };
    });
  };

  const sectionHeaders = {
    overview: {
      title: 'Dashboard Koordinasi & Job Desk',
      subtitle:
        'Pantau antrean job desk mendesak, progres FGS 2026, jadwal rilis, dan log aktivitas tim.',
    },
    workspaces: {
      title: 'Ruang Kerja & Divisi',
      subtitle: 'Daftar divisi aktif di lingkungan Forkom KIP Undiksha.',
    },
    tasks: {
      title: 'Manajemen Job Desk',
      subtitle: 'Daftar lengkap penugasan, filter status, dan koordinasi PIC via WhatsApp.',
    },
    calendar: {
      title: 'Kalender Jadwal Rilis',
      subtitle: 'Tenggat publikasi dan hari pelaksanaan kegiatan panitia.',
    },
    events: {
      title: 'Daftar Acara Kepanitiaan',
      subtitle: 'Informasi progres pelaksanaan dan struktur acara aktif.',
    },
    members: {
      title: 'Anggota & Panitia Acara',
      subtitle: 'Daftar anggota sie dan penanggung jawab divisi.',
    },
    references: {
      title: 'Bank Referensi & Design System',
      subtitle: 'Palet warna resmi, panduan visual, dan tautan master aset.',
    },
  };

  const headerInfo = sectionHeaders[section] || sectionHeaders.overview;
  const activeEventStatusMeta = getEventStatusMeta(activeEvent?.status);
  const designColors = activeEvent?.design_system?.colors || [];
  const designLinks = activeEvent?.design_system?.links || [];
  const eventMembers = activeEvent?.members || [];

  return (
    <div className="space-y-6">
      {/* Header Halaman */}
      <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
          <Heading level={1}>{headerInfo.title}</Heading>
          <Text variant="muted" className="mt-1">
            {headerInfo.subtitle}
          </Text>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant="white"
            size="sm"
            onClick={handleRefresh}
            loading={isLoading}
            leftIcon={<RefreshCw className="size-3.5" />}
          >
            Segarkan Data
          </Button>

          {canManage && (
            <Button
              variant="secondary"
              size="sm"
              onClick={() => setVoiceModalOpen(true)}
              leftIcon={<Mic className="size-3.5" />}
            >
              Input Suara AI
            </Button>
          )}
        </div>
      </div>

      {/* Error Alert */}
      {fetchError && (
        <Alert variant="danger" title="Gagal Memuat Data" onClose={() => setFetchError(null)}>
          {fetchError}
        </Alert>
      )}

      {/* 4 Kartu Metrik Ringkas */}
      <section aria-label="Metrik Ringkas" className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <StatCard
          label="Acara Aktif"
          value={String(totalEvents)}
          hint={activeEvent?.name || 'Belum ada acara'}
          icon={<Flag className="size-4" />}
          tone="primary"
        />

        <StatCard
          label="Total Job Desk"
          value={String(totalTasks)}
          hint={`${inProgressTasks.length} sedang dikerjakan`}
          icon={<ClipboardList className="size-4" />}
          tone="neutral"
        />

        <StatCard
          label="Antrean Mendesak"
          value={String(highPriorityPendingCount)}
          hint="Prioritas tinggi / butuh tindak lanjut"
          icon={<AlertTriangle className="size-4" />}
          tone="secondary"
        />

        <StatCard
          label="Selesai Diverifikasi"
          value={String(completedTasks.length)}
          hint={`${calculatedTaskProgress}% rasio tugas selesai`}
          icon={<CheckCircle2 className="size-4" />}
          tone="primary"
          trend={calculatedTaskProgress > 0 ? `${calculatedTaskProgress}% tuntas` : ''}
        />
      </section>

      {/* Panel Multi-Factor Risk Engine (Overview) */}
      {section === 'overview' && riskSummary && (
        <Card>
          <CardHeader className="bg-slate-50 flex flex-wrap items-center justify-between gap-2">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
              <ShieldAlert className="size-4 text-[#F97316]" />
              <span>Multi-Factor Risk Engine &amp; Prioritas Tindakan</span>
            </CardTitle>
            <div className="flex flex-wrap items-center gap-1.5 text-[10px] font-mono">
              <Badge variant="danger">CRITICAL: {riskSummary.metrics?.critical_count || 0}</Badge>
              <Badge variant="warning">HIGH: {riskSummary.metrics?.high_count || 0}</Badge>
              <Badge variant="neutral">TOTAL BERISIKO: {riskSummary.metrics?.at_risk_count || 0}</Badge>
            </div>
          </CardHeader>

          <CardContent className="p-5 space-y-5">
            <div className="grid grid-cols-2 sm:grid-cols-5 gap-3 bg-slate-50 border border-slate-200 p-3 text-xs">
              <div>
                <Text variant="label" className="text-[10px]">Tugas Berisiko</Text>
                <div className="font-mono font-bold text-base text-slate-900 tabular-nums">
                  {riskSummary.metrics?.at_risk_count || 0}
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">High Risk</Text>
                <div className="font-mono font-bold text-base text-amber-700 tabular-nums">
                  {riskSummary.metrics?.high_count || 0}
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Critical Risk</Text>
                <div className="font-mono font-bold text-base text-red-700 tabular-nums">
                  {riskSummary.metrics?.critical_count || 0}
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Mendekati Deadline</Text>
                <div className="font-mono font-bold text-base text-[#F97316] tabular-nums">
                  {riskSummary.metrics?.near_deadline_count || 0}
                </div>
              </div>
              <div>
                <Text variant="label" className="text-[10px]">Tugas Stuck</Text>
                <div className="font-mono font-bold text-base text-red-600 tabular-nums">
                  {riskSummary.metrics?.stuck_count || 0}
                </div>
              </div>
            </div>

            <div className="grid grid-cols-1 lg:grid-cols-12 gap-5">
              {/* Daftar Prioritas Tindakan */}
              <div className="lg:col-span-8 space-y-2.5">
                <Text variant="label">Daftar Prioritas Tindakan (Skor Risiko 0-100)</Text>
                {Array.isArray(riskSummary.priority_actions) && riskSummary.priority_actions.length > 0 ? (
                  <div className="space-y-2">
                    {riskSummary.priority_actions.slice(0, 5).map((item) => {
                      const badgeVariant =
                        item.risk_level === 'CRITICAL'
                          ? 'danger'
                          : item.risk_level === 'HIGH'
                          ? 'warning'
                          : item.risk_level === 'MEDIUM'
                          ? 'secondary'
                          : 'neutral';

                      return (
                        <div
                          key={item.task_id}
                          className="p-3 border border-slate-200 bg-white space-y-1.5"
                        >
                          <div className="flex flex-wrap items-center justify-between gap-2">
                            <div className="flex flex-wrap items-center gap-2 min-w-0">
                              <Badge variant={badgeVariant}>
                                {item.risk_level} ({item.risk_score}/100)
                              </Badge>
                              <span className="font-mono text-[11px] text-slate-500">
                                #{item.task_id}
                              </span>
                              <span className="text-xs font-bold text-slate-900 truncate">
                                {item.name}
                              </span>
                            </div>

                            {item.workspace_url && (
                              <a
                                href={item.workspace_url}
                                target="_blank"
                                rel="noopener noreferrer"
                                className="text-[11px] font-mono text-[#0C8C5E] hover:underline inline-flex items-center gap-1 shrink-0"
                              >
                                <span>Workspace</span>
                                <ExternalLink className="size-3" />
                              </a>
                            )}
                          </div>

                          <Text variant="muted" className="text-[11px]">
                            {item.risk_explanation}
                          </Text>

                          <div className="flex flex-wrap items-center gap-2 text-[10px] font-mono text-slate-500">
                            <span>PIC: {item.pic_name}</span>
                            <span>|</span>
                            <span>Deadline: {item.deadline_wita}</span>
                            <span>|</span>
                            <span>Status: {item.status}</span>
                          </div>
                        </div>
                      );
                    })}
                  </div>
                ) : (
                  <Alert variant="success">
                    Tidak ada tugas berisiko aktif pada cakupan kerja saat ini.
                  </Alert>
                )}
              </div>

              {/* Beban Kerja PIC */}
              <div className="lg:col-span-4 space-y-2.5">
                <Text variant="label">Beban Kerja PIC Aktif</Text>
                {Array.isArray(riskSummary.pic_workloads) && riskSummary.pic_workloads.length > 0 ? (
                  <div className="space-y-2">
                    {riskSummary.pic_workloads.map((pic) => (
                      <div
                        key={pic.pic_id}
                        className="p-2.5 border border-slate-200 bg-slate-50/70 flex items-center justify-between gap-2 text-xs"
                      >
                        <div className="min-w-0">
                          <div className="font-bold text-slate-900 truncate">{pic.pic_name}</div>
                          <div className="text-[10px] font-mono text-slate-500 tabular-nums">
                            {pic.near_deadline_tasks} mepet · {pic.overdue_tasks} overdue
                          </div>
                        </div>
                        <Badge variant={pic.active_tasks >= 4 ? 'warning' : 'neutral'}>
                          {pic.active_tasks} tugas
                        </Badge>
                      </div>
                    ))}
                  </div>
                ) : (
                  <Text variant="muted" className="text-xs">
                    Belum ada beban tugas aktif.
                  </Text>
                )}
              </div>
            </div>

            {riskSummary.disclaimer && (
              <Text variant="muted" className="text-[10px] font-mono block pt-1 border-t border-slate-100">
                Catatan: {riskSummary.disclaimer}
              </Text>
            )}
          </CardContent>
        </Card>
      )}

      {/* Sub-view khusus Ruang Kerja / Divisi */}
      {section === 'workspaces' && (
        <Card>
          <CardHeader className="flex flex-row items-center justify-between gap-2">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
              <Building2 className="size-4 text-[#0C8C5E]" />
              <span>Daftar Divisi Aktif</span>
            </CardTitle>
            <Badge variant="neutral">{divisions.length} Divisi</Badge>
          </CardHeader>
          <CardContent>
            {divisions.length === 0 ? (
              <EmptyState
                icon={<Building2 className="size-6" />}
                title="Belum ada data divisi"
                description="Data divisi di lingkungan Forkom KIP Undiksha belum tersedia."
              />
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                {divisions.map((div) => (
                  <Card key={div.id} className="bg-slate-50/70">
                    <CardContent className="p-4 space-y-2">
                      <div className="flex items-center justify-between gap-2">
                        <Heading level={4}>{div.name}</Heading>
                        <StatusDot
                          tone={div.is_active ? 'success' : 'neutral'}
                          pulse={Boolean(div.is_active)}
                          label={div.is_active ? 'Aktif' : 'Nonaktif'}
                        />
                      </div>
                      <Text variant="muted">{div.description || '-'}</Text>
                      <Text variant="mono" className="text-[11px] pt-1 block">
                        Koordinator: {div.coordinator?.name || '-'} | Anggota:{' '}
                        {div.members_count ?? 0} | Tugas: {div.tasks_count ?? 0}
                      </Text>
                    </CardContent>
                  </Card>
                ))}
              </div>
            )}
          </CardContent>
        </Card>
      )}

      {/* Sub-view khusus Anggota */}
      {section === 'members' && (
        <Card>
          <CardHeader className="flex flex-row items-center justify-between gap-2">
            <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
              <Users className="size-4 text-[#0C8C5E]" />
              <span>Panitia Acara {activeEvent?.name || ''}</span>
            </CardTitle>
            <Badge variant="primary">{eventMembers.length} Anggota</Badge>
          </CardHeader>
          <CardContent>
            {eventMembers.length === 0 ? (
              <EmptyState
                icon={<Users className="size-6" />}
                title="Belum ada data panitia yang termuat"
                description="Tambahkan anggota panitia melalui menu Acara Kepanitiaan."
              />
            ) : (
              <div className="grid grid-cols-1 md:grid-cols-3 gap-4">
                {eventMembers.map((member) => {
                  const waDigits = (member.whatsapp_number || '').replace(/\D/g, '');
                  return (
                    <Card key={member.id} className="flex flex-col justify-between">
                      <CardContent className="p-4 flex flex-col justify-between gap-3 h-full">
                        <div>
                          <div className="flex items-start justify-between gap-2">
                            <div className="flex items-center gap-2.5 min-w-0">
                              <Avatar name={member.name} size="sm" tone="primary" />
                              <div className="min-w-0">
                                <Heading level={4} className="truncate">
                                  {member.name}
                                </Heading>
                                <Text variant="muted" className="text-[11px] truncate">
                                  {ROLE_LABELS[member.global_role] || member.global_role}
                                </Text>
                              </div>
                            </div>
                            <Badge variant="secondary" size="sm">
                              {member.pivot?.sie_name || 'Panitia'}
                            </Badge>
                          </div>
                          <Text variant="mono" className="text-[11px] mt-2 block truncate">
                            {member.email}
                          </Text>
                        </div>

                        {waDigits && (
                          <a
                            href={`https://wa.me/${waDigits}`}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center justify-center gap-1.5 px-3 py-1.5 bg-[#0C8C5E] hover:bg-[#096E49] border border-[#0C8C5E] text-white text-xs font-bold rounded-none transition-colors"
                          >
                            <MessageCircle className="size-3.5" />
                            <span>Hubungi via WhatsApp</span>
                          </a>
                        )}
                      </CardContent>
                    </Card>
                  );
                })}
              </div>
            )}
          </CardContent>
        </Card>
      )}

      {/* Bento Utama */}
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">
        {/* Kolom Kiri (8 cols): Antrean Job Desk Mendesak */}
        {section !== 'calendar' && section !== 'references' && section !== 'events' && (
          <Card className="lg:col-span-8">
            <CardHeader className="flex flex-wrap items-center justify-between gap-3">
              <div className="flex items-center gap-2">
                <ClipboardList className="size-4 text-[#0C8C5E]" />
                <CardTitle className="text-xs font-mono uppercase tracking-wider">
                  Antrean Job Desk Mendesak
                </CardTitle>
                <Badge variant="neutral">{filteredTasks.length} Item</Badge>
              </div>

              {/* Filter & Pencarian */}
              <div className="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                <SearchInput
                  value={searchQuery}
                  onChange={(val) => setSearchQuery(val)}
                  onClear={() => setSearchQuery('')}
                  placeholder="Cari job desk atau PIC..."
                  className="flex-1 sm:w-52"
                />

                <Select
                  value={statusFilter}
                  onChange={(e) => setStatusFilter(e.target.value)}
                  options={DASHBOARD_STATUS_FILTER_OPTIONS}
                  aria-label="Filter status job desk"
                  wrapperClassName="w-full sm:w-44"
                  className="h-9 text-xs"
                />
              </div>
            </CardHeader>

            {/* Daftar Tugas */}
            <div className="divide-y divide-slate-200">
              {isLoading && tasks.length === 0 ? (
                <div className="p-5 space-y-4">
                  <Skeleton variant="card" />
                  <Skeleton variant="card" />
                  <Skeleton variant="card" />
                </div>
              ) : filteredTasks.length === 0 ? (
                <div className="p-6">
                  <EmptyState
                    icon={<ClipboardList className="size-6" />}
                    title="Tidak ada job desk ditemukan"
                    description="Tidak ada job desk yang sesuai dengan filter status atau kata kunci pencarian."
                  />
                </div>
              ) : (
                filteredTasks.map((task) => {
                  const priorityMeta = getTaskPriorityMeta(task.priority);
                  const statusMeta = getTaskStatusMeta(task.status);
                  const primaryPic = getPrimaryPic(task);
                  const waDigits = (primaryPic?.whatsapp_number || '').replace(/\D/g, '');
                  const deadlineLabel = task.deadline
                    ? task.deadline.slice(0, 16).replace('T', ' ')
                    : 'Belum ditentukan';
                  const checklistTotal = task.checklists?.length || 0;
                  const checklistDone =
                    task.checklists?.filter((c) => c.is_done).length || 0;

                  const waText = encodeURIComponent(
                    `Halo ${primaryPic?.name || 'Rekan'}, mengingatkan progres job desk "${task.name}" untuk acara ${activeEvent?.name || 'BantuKoor'}. Batas waktu: ${deadlineLabel}. Mohon update progres terbaru. Terima kasih.`
                  );
                  const waUrl = waDigits ? `https://wa.me/${waDigits}?text=${waText}` : null;

                  return (
                    <article
                      key={task.id}
                      className="p-4 sm:p-5 hover:bg-slate-50/80 transition-colors space-y-3"
                    >
                      <div className="flex flex-wrap items-start justify-between gap-3">
                        <div className="space-y-1.5 flex-1 min-w-[220px]">
                          <div className="flex flex-wrap items-center gap-2">
                            <Badge variant={getTaskPriorityBadgeVariant(task.priority)}>
                              Urgensi: {priorityMeta.label}
                            </Badge>
                            <Badge variant={getTaskStatusBadgeVariant(task.status)}>
                              {statusMeta.label}
                            </Badge>
                          </div>

                          <Heading level={4}>{task.name}</Heading>

                          {task.description && (
                            <Text variant="muted" className="line-clamp-2">
                              {task.description}
                            </Text>
                          )}
                        </div>

                        {/* Kontrol Status & WhatsApp */}
                        <div className="flex flex-wrap items-center gap-2 shrink-0">
                          <Select
                            value={task.status}
                            disabled={updatingTaskId === task.id}
                            onChange={(e) => handleStatusChange(task.id, e.target.value)}
                            options={ROW_STATUS_OPTIONS}
                            aria-label={`Ubah status ${task.name}`}
                            wrapperClassName="w-44"
                            className="h-8 text-xs"
                          />

                          {waUrl ? (
                            <a
                              href={waUrl}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="inline-flex items-center gap-1.5 px-3 h-8 bg-[#0C8C5E] hover:bg-[#096E49] border border-[#0C8C5E] text-white text-xs font-bold rounded-none transition-colors"
                            >
                              <MessageCircle className="size-3.5" />
                              <span>Hubungi PIC</span>
                            </a>
                          ) : (
                            <Badge variant="neutral" size="md">
                              WA belum ada
                            </Badge>
                          )}
                        </div>
                      </div>

                      {/* Metadata PIC, Checklist, Deadline */}
                      <div className="pt-2 border-t border-slate-100 flex flex-wrap items-center gap-4 text-[11px] text-slate-600">
                        <span className="inline-flex items-center gap-1.5">
                          <UserCheck className="size-3.5 text-[#0C8C5E]" />
                          <span>
                            PIC:{' '}
                            <strong className="text-slate-900">
                              {primaryPic?.name || 'Belum ditugaskan'}
                            </strong>
                          </span>
                        </span>

                        <span className="inline-flex items-center gap-1.5 font-mono tabular-nums">
                          <CalendarClock className="size-3.5 text-[#F97316]" />
                          <span>Deadline: {deadlineLabel}</span>
                        </span>

                        <span className="inline-flex items-center gap-1.5 font-mono tabular-nums">
                          <CheckSquare className="size-3.5 text-slate-500" />
                          <span>
                            Checklist: {checklistDone} / {checklistTotal}
                          </span>
                        </span>
                      </div>
                    </article>
                  );
                })
              )}
            </div>
          </Card>
        )}

        {/* Kolom Kanan (4 cols di Overview, penuh di tab fokus): Progres Acara, Mini Kalender, Log Aktivitas */}
        <div
          className={
            section === 'calendar' || section === 'references' || section === 'events'
              ? 'lg:col-span-12 grid grid-cols-1 lg:grid-cols-2 gap-6'
              : 'lg:col-span-4 space-y-6'
          }
        >
          {/* Progres Penyelesaian Acara FGS 2026 */}
          <Card>
            <CardHeader className="flex flex-row items-center justify-between gap-2">
              <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
                <Layers className="size-4 text-[#0C8C5E]" />
                <span>Progres Acara FGS 2026</span>
              </CardTitle>
              {activeEvent && (
                <Badge variant={getEventStatusBadgeVariant(activeEvent.status)}>
                  {activeEventStatusMeta.label}
                </Badge>
              )}
            </CardHeader>

            <CardContent className="space-y-4">
              {activeEvent ? (
                <>
                  <div>
                    <Heading level={4}>{activeEvent.name}</Heading>
                    {activeEvent.description && (
                      <Text variant="muted" className="mt-1">
                        {activeEvent.description}
                      </Text>
                    )}
                    <Text variant="mono" className="mt-2 flex flex-wrap items-center gap-2 text-[11px]">
                      <span>Tanggal: {eventDateInfo?.ymd || '-'}</span>
                      <span>|</span>
                      <span>Grup: {activeEvent.whatsapp_group_name || '-'}</span>
                    </Text>
                  </div>

                  {/* Progress Bar */}
                  <div className="p-3 bg-slate-50 border border-slate-200 space-y-2">
                    <ProgressBar
                      label="Penyelesaian Keseluruhan"
                      value={eventProgressValue}
                      color="primary"
                      size="md"
                    />
                    <div className="text-[11px] font-mono tabular-nums text-slate-500 flex justify-between">
                      <span>{completedTasks.length} job desk selesai</span>
                      <span>{totalTasks} total job desk</span>
                    </div>
                  </div>

                  {/* Design System Swatches & Links */}
                  {designColors.length > 0 && (
                    <div className="space-y-2 pt-1">
                      <div className="flex items-center gap-1.5 text-[10px] font-mono uppercase tracking-wider font-bold text-slate-600">
                        <Palette className="size-3.5 text-[#F97316]" />
                        <span>Palet Warna Resmi</span>
                      </div>
                      <div className="grid grid-cols-3 gap-2">
                        {designColors.map((color) => (
                          <ColorSwatch
                            key={color.id || color.hex_code}
                            hex={color.hex_code}
                            name={color.color_name}
                            onCopied={(hex) => toast.success(`Kode warna ${hex} tersalin!`)}
                          />
                        ))}
                      </div>
                    </div>
                  )}

                  {designLinks.length > 0 && (
                    <div className="space-y-1.5 pt-1">
                      <div className="flex items-center gap-1.5 text-[10px] font-mono uppercase tracking-wider font-bold text-slate-600">
                        <FolderOpen className="size-3.5 text-[#0C8C5E]" />
                        <span>Tautan Master Aset</span>
                      </div>
                      {designLinks.map((link) => (
                        <a
                          key={link.id || link.url}
                          href={link.url}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="flex items-center justify-between gap-2 px-3 py-2 border border-slate-200 hover:border-[#0C8C5E] bg-white text-xs text-slate-800 hover:text-[#0C8C5E] transition-colors"
                        >
                          <span className="truncate font-semibold">{link.label}</span>
                          <ExternalLink className="size-3.5 shrink-0" />
                        </a>
                      ))}
                    </div>
                  )}
                </>
              ) : (
                <Text variant="muted">Belum ada data acara aktif.</Text>
              )}
            </CardContent>
          </Card>

          {/* Mini Kalender Jadwal Rilis */}
          <Card>
            <CardHeader className="flex flex-row items-center justify-between gap-2">
              <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
                <CalendarIcon className="size-4 text-[#F97316]" />
                <span>Mini Kalender Jadwal Rilis</span>
              </CardTitle>

              <div className="flex items-center gap-1">
                <IconButton
                  variant="white"
                  size="sm"
                  icon={<ChevronLeft className="size-3.5" />}
                  onClick={() => shiftCalendarMonth(-1)}
                  label="Bulan sebelumnya"
                />
                <span className="px-2 text-[11px] font-mono font-bold tabular-nums text-slate-800">
                  {MONTH_NAMES_ID[calendarCursor.month]} {calendarCursor.year}
                </span>
                <IconButton
                  variant="white"
                  size="sm"
                  icon={<ChevronRight className="size-3.5" />}
                  onClick={() => shiftCalendarMonth(1)}
                  label="Bulan berikutnya"
                />
              </div>
            </CardHeader>

            <CardContent className="space-y-4">
              {/* Grid 7 Hari */}
              <div className="grid grid-cols-7 gap-1 text-center">
                {WEEKDAY_LABELS.map((dayName) => (
                  <div
                    key={dayName}
                    className="py-1 text-[10px] font-mono uppercase text-slate-500 font-bold"
                  >
                    {dayName}
                  </div>
                ))}

                {calendarCells.map((dayNum, idx) => {
                  if (!dayNum) {
                    return <div key={`empty-${idx}`} className="h-8 bg-slate-50/40" />;
                  }

                  const cellYmd = `${calendarCursor.year}-${String(
                    calendarCursor.month + 1
                  ).padStart(2, '0')}-${String(dayNum).padStart(2, '0')}`;
                  const isEventDay = eventDateInfo?.ymd === cellYmd;
                  const dayTasks = deadlineMap[cellYmd] || [];

                  let cellStyle =
                    'h-8 border border-slate-200 bg-white text-slate-700 text-xs font-mono tabular-nums flex items-center justify-center';
                  if (isEventDay) {
                    cellStyle =
                      'h-8 border border-[#0C8C5E] bg-[#0C8C5E] text-white text-xs font-mono font-bold tabular-nums flex items-center justify-center';
                  } else if (dayTasks.length > 0) {
                    cellStyle =
                      'h-8 border border-[#F97316]/50 bg-[#F97316]/15 text-[#C2410C] text-xs font-mono font-bold tabular-nums flex items-center justify-center';
                  }

                  return (
                    <div
                      key={cellYmd}
                      title={
                        isEventDay
                          ? `Hari H: ${activeEvent?.name}`
                          : dayTasks.map((t) => t.name).join(', ')
                      }
                      className={cellStyle}
                    >
                      {dayNum}
                    </div>
                  );
                })}
              </div>

              {/* Legenda & Daftar Deadline Dekat */}
              <div className="pt-3 border-t border-slate-200 space-y-2">
                <div className="flex flex-wrap items-center gap-3 text-[10px] font-mono text-slate-600">
                  <StatusDot tone="primary" bordered={false} label="Hari H Acara" />
                  <StatusDot tone="secondary" bordered={false} label="Tenggat Rilis / Job Desk" />
                </div>

                <div className="space-y-1.5">
                  {urgentQueueTasks.slice(0, 3).map((task) => {
                    const ymd = extractYmd(task.deadline)?.ymd || '-';
                    return (
                      <div
                        key={task.id}
                        className="flex items-center justify-between gap-2 text-[11px] px-2.5 py-1.5 bg-slate-50 border border-slate-200"
                      >
                        <span className="truncate font-semibold text-slate-800">{task.name}</span>
                        <span className="font-mono tabular-nums text-[#F97316] font-bold shrink-0">
                          {ymd}
                        </span>
                      </div>
                    );
                  })}
                </div>
              </div>
            </CardContent>
          </Card>

          {/* Log Aktivitas */}
          <Card>
            <CardHeader className="flex flex-row items-center justify-between gap-2">
              <CardTitle className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider">
                <Activity className="size-4 text-[#0C8C5E]" />
                <span>Log Aktivitas</span>
              </CardTitle>
              <Badge variant="neutral">Audit Trail</Badge>
            </CardHeader>

            <CardContent className="space-y-3">
              {activityLogs.length === 0 ? (
                <Text variant="muted">Belum ada riwayat perubahan status tugas.</Text>
              ) : (
                activityLogs.slice(0, 5).map((log) => {
                  const toMeta = getTaskStatusMeta(log.toStatus);
                  const fromMeta = log.fromStatus ? getTaskStatusMeta(log.fromStatus) : null;

                  return (
                    <div
                      key={log.id}
                      className="p-3 border border-slate-200 bg-slate-50/70 space-y-1.5"
                    >
                      <div className="flex items-center justify-between gap-2 text-[10px] font-mono text-slate-500">
                        <span className="font-bold text-slate-800">{log.changedByName}</span>
                        <span className="tabular-nums">{formatDateTimeLabel(log.createdAt)}</span>
                      </div>

                      <div className="text-xs font-bold text-slate-900 line-clamp-1">
                        {log.taskName}
                      </div>

                      <div className="flex flex-wrap items-center gap-1.5">
                        {fromMeta && (
                          <>
                            <Badge variant={getTaskStatusBadgeVariant(log.fromStatus)}>
                              {fromMeta.label}
                            </Badge>
                            <ArrowRight className="size-3 text-slate-400" />
                          </>
                        )}
                        <Badge variant={getTaskStatusBadgeVariant(log.toStatus)}>
                          {toMeta.label}
                        </Badge>
                        <span className="ml-auto inline-flex items-center gap-1 text-[10px] font-mono uppercase text-slate-500">
                          <Send className="size-2.5" />
                          <span>{log.source}</span>
                        </span>
                      </div>

                      {log.note && (
                        <Text variant="muted" className="text-[11px]">
                          {log.note}
                        </Text>
                      )}
                    </div>
                  );
                })
              )}
            </CardContent>
          </Card>
        </div>
      </div>

      {voiceModalOpen && canManage && (
        <VoiceJobdeskModal
          events={events}
          divisions={divisions}
          defaultEventId={activeEvent?.id ? String(activeEvent.id) : ''}
          onClose={() => setVoiceModalOpen(false)}
          onParsed={(parsedData) => {
            setVoiceModalOpen(false);
            setParsedAiResult(parsedData);
          }}
        />
      )}

      {parsedAiResult && canManage && (
        <BulkReviewModal
          parsedResult={parsedAiResult}
          onBack={() => {
            setParsedAiResult(null);
            setVoiceModalOpen(true);
          }}
          onClose={() => setParsedAiResult(null)}
          onSaved={(createdTasks, message, whatsappPreview) => {
            if (Array.isArray(createdTasks) && createdTasks.length > 0) {
              setTasks((prev) => [...createdTasks, ...prev]);
            }
            setParsedAiResult(null);
            toast.success(message || 'Job desk berhasil disimpan!');
            if (whatsappPreview) {
              setWhatsappPreviewText(whatsappPreview);
            }
          }}
        />
      )}

      <Modal
        isOpen={Boolean(whatsappPreviewText)}
        onClose={() => setWhatsappPreviewText(null)}
        title="Pratinjau Siaran WhatsApp (Brief Siap Kerjakan)"
        subtitle="SIARAN GRUP WHATSAPP"
        size="lg"
        footer={
          <>
            <CopyButton
              value={whatsappPreviewText || ''}
              label="Salin Teks Siaran"
              copiedLabel="Teks Siaran Tersalin"
              variant="primary"
              onCopied={() => toast.success('Teks siaran WhatsApp berhasil disalin!')}
            />
            <Button variant="white" size="sm" onClick={() => setWhatsappPreviewText(null)}>
              Tutup
            </Button>
          </>
        }
      >
        <pre className="p-3.5 bg-slate-50 border border-slate-200 font-mono text-[11px] whitespace-pre-wrap text-slate-800 max-h-80 overflow-y-auto">
          {whatsappPreviewText}
        </pre>
      </Modal>
    </div>
  );
}
