import { useCallback, useEffect, useState } from 'react';
import {
  Archive,
  ArchiveRestore,
  CalendarClock,
  ClipboardList,
  Download,
  Edit3,
  Eye,
  FileSpreadsheet,
  LayoutGrid,
  List,
  Mic,
  Palette,
  Plus,
  RefreshCw,
  Sparkles,
  UserCheck,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  CardFooter,
  Checkbox,
  ColorSwatch,
  CopyButton,
  EmptyState,
  Heading,
  Modal,
  SearchInput,
  Select,
  Skeleton,
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeaderCell,
  TableRow,
  Text,
  useToast,
} from '@/components/ui';
import BulkReviewModal from '../components/tasks/BulkReviewModal';
import TaskDetailModal from '../components/tasks/TaskDetailModal';
import TaskFormModal from '../components/tasks/TaskFormModal';
import VoiceJobdeskModal from '../components/tasks/VoiceJobdeskModal';
import { useAuth } from '../contexts/AuthContext';
import api from '../lib/api';
import { cachedGet } from '../lib/queryCache';
import { canManageTasks } from '../lib/permissions';
import {
  detectTaskCategoryFromTitle,
  getRiskStatusMeta,
  getTaskPriorityMeta,
  getTaskStatusMeta,
  TASK_PRIORITY_OPTIONS,
  TASK_STATUS_OPTIONS,
} from '../lib/statusStyles';

function formatDeadlineLabel(deadline) {
  if (!deadline) return 'Belum ada tenggat';
  const parsed = new Date(deadline);
  if (Number.isNaN(parsed.getTime())) {
    return String(deadline).slice(0, 16).replace('T', ' ');
  }
  return parsed.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function getTaskPicNames(task) {
  if (Array.isArray(task?.pics) && task.pics.length > 0) {
    return task.pics.map((p) => p.name).filter(Boolean).join(', ');
  }
  return task?.pic?.name || 'Belum ditugaskan';
}

function getOrgLabel(task) {
  const campusCode = task?.ormawa?.campus?.code || 'UNDIKSHA';
  const ormawaShort = task?.ormawa?.short_name || 'FORKOM KIP';
  return `${campusCode} / ${ormawaShort}`;
}

const EXPORT_SCOPE_OPTIONS = [
  { value: 'all', label: 'Scope: Rekap Semua Tugas Sesuai Filter' },
  { value: 'by_division', label: 'Scope: Rekap per Divisi' },
  { value: 'by_pic', label: 'Scope: Rekap per PIC' },
  { value: 'by_status', label: 'Scope: Rekap Status' },
  { value: 'deadline', label: 'Scope: Rekap Deadline' },
  { value: 'risk', label: 'Scope: Rekap Risiko Tertinggi' },
  { value: 'event_progress', label: 'Scope: Rekap Progres Kepanitiaan' },
];

export default function TasksPage() {
  const { user } = useAuth();
  const toast = useToast();
  const canManage = canManageTasks(user);

  const [tasks, setTasks] = useState([]);
  const [events, setEvents] = useState([]);
  const [divisions, setDivisions] = useState([]);
  const [members, setMembers] = useState([]);

  // 7 Filter + Tampilkan Arsip + View Mode
  const [searchQuery, setSearchQuery] = useState('');
  const [typeFilter, setTypeFilter] = useState('all');
  const [statusFilter, setStatusFilter] = useState('all');
  const [priorityFilter, setPriorityFilter] = useState('all');
  const [picFilter, setPicFilter] = useState('all');
  const [eventFilter, setEventFilter] = useState('all');
  const [deadlineFilter, setDeadlineFilter] = useState('all');
  const [includeArchived, setIncludeArchived] = useState(false);
  const [viewMode, setViewMode] = useState('table');

  const [isLoading, setIsLoading] = useState(true);
  const [archivingId, setArchivingId] = useState(null);
  const [loadError, setLoadError] = useState(null);
  const [exportScope, setExportScope] = useState('all');
  const [exportingFormat, setExportingFormat] = useState(null);

  const [detailTask, setDetailTask] = useState(null);
  const [formModalState, setFormModalState] = useState({
    open: false,
    task: null,
  });
  const [whatsappPreviewText, setWhatsappPreviewText] = useState(null);
  const [referenceAiTask, setReferenceAiTask] = useState(null);
  const [voiceModalOpen, setVoiceModalOpen] = useState(false);
  const [parsedAiResult, setParsedAiResult] = useState(null);

  const buildFilterParams = useCallback(() => {
    const params = {};
    if (searchQuery.trim()) params.search = searchQuery.trim();
    if (typeFilter !== 'all') params.type = typeFilter;
    if (statusFilter !== 'all') params.status = statusFilter;
    if (priorityFilter !== 'all') params.priority = priorityFilter;
    if (picFilter !== 'all') params.pic_id = picFilter;
    if (eventFilter !== 'all') params.event_id = eventFilter;
    if (deadlineFilter !== 'all') params.deadline_filter = deadlineFilter;
    if (includeArchived) params.include_archived = 1;
    return params;
  }, [
    searchQuery,
    typeFilter,
    statusFilter,
    priorityFilter,
    picFilter,
    eventFilter,
    deadlineFilter,
    includeArchived,
  ]);

  // Muat metadata referensi filter sekali
  useEffect(() => {
    let cancelled = false;
    Promise.all([
      cachedGet('/events', { ttlMs: 30000 }).catch(() => null),
      cachedGet('/divisions', { ttlMs: 60000 }).catch(() => null),
      cachedGet('/members', { params: { active_only: 1 }, ttlMs: 60000 }).catch(() => null),
    ]).then(([eventsRes, divisionsRes, membersRes]) => {
      if (cancelled) return;
      setEvents(Array.isArray(eventsRes?.data?.data) ? eventsRes.data.data : []);
      setDivisions(
        Array.isArray(divisionsRes?.data?.data) ? divisionsRes.data.data : []
      );
      setMembers(Array.isArray(membersRes?.data?.data) ? membersRes.data.data : []);
    });

    return () => {
      cancelled = true;
    };
  }, []);

  // Muat daftar tugas setiap filter berubah
  useEffect(() => {
    let cancelled = false;
    const params = buildFilterParams();

    const timer = setTimeout(() => {
      cachedGet('/tasks', { params, ttlMs: 15000 })
        .then((res) => {
          if (cancelled) return;
          setTasks(Array.isArray(res?.data?.data) ? res.data.data : []);
        })
        .catch(() => {
          if (cancelled) return;
          setLoadError('Gagal memuat daftar job desk dari backend Laravel.');
        })
        .finally(() => {
          if (!cancelled) {
            setIsLoading(false);
          }
        });
    }, 150);

    return () => {
      cancelled = true;
      clearTimeout(timer);
    };
  }, [buildFilterParams]);

  const handleRefresh = async () => {
    setIsLoading(true);
    setLoadError(null);
    try {
      const res = await cachedGet('/tasks', { params: buildFilterParams(), force: true });
      setTasks(Array.isArray(res?.data?.data) ? res.data.data : []);
      toast.info('Daftar job desk berhasil disegarkan.');
    } catch {
      const msg = 'Gagal menyegarkan data job desk.';
      setLoadError(msg);
      toast.error(msg);
    } finally {
      setIsLoading(false);
    }
  };

  const handleExportReport = async (format) => {
    setExportingFormat(format);
    try {
      const params = {
        ...buildFilterParams(),
        format,
        scope: exportScope,
      };
      const res = await api.get('/reports/export', {
        params,
        responseType: 'blob',
      });

      const disposition = res.headers?.['content-disposition'] || '';
      const fileMatch = disposition.match(/filename="?([^"]+)"?/i);
      const filename = fileMatch?.[1] || `bantukoor_rekap_${exportScope}.${format}`;

      const blobUrl = window.URL.createObjectURL(new Blob([res.data]));
      const link = document.createElement('a');
      link.href = blobUrl;
      link.setAttribute('download', filename);
      document.body.appendChild(link);
      link.click();
      link.remove();
      window.URL.revokeObjectURL(blobUrl);

      toast.success(`Rekap laporan ${format.toUpperCase()} berhasil diunduh.`);
    } catch (err) {
      toast.error(err.response?.data?.message || `Gagal mengekspor rekap ${format.toUpperCase()}.`);
    } finally {
      setExportingFormat(null);
    }
  };

  const handleToggleArchive = async (task) => {
    if (!canManage) return;
    setArchivingId(task.id);

    try {
      const res = await api.patch(`/tasks/${task.id}/toggle-archive`);
      const updated = res.data?.data;

      setTasks((prev) => {
        if (!includeArchived && updated?.is_archived) {
          return prev.filter((item) => item.id !== task.id);
        }
        return prev.map((item) => (item.id === task.id && updated ? updated : item));
      });

      toast.success(
        res.data?.message || `Status arsip job desk "${task.name}" berhasil diperbarui.`
      );
    } catch (error) {
      toast.error(
        error?.response?.data?.message || 'Gagal mengubah status arsip job desk.'
      );
    } finally {
      setArchivingId(null);
    }
  };

  const handleSavedTask = (savedTask, message, isEdit, whatsappPreview) => {
    if (savedTask) {
      setTasks((prev) => {
        if (isEdit) {
          return prev.map((item) => (item.id === savedTask.id ? savedTask : item));
        }
        return [savedTask, ...prev];
      });
    }

    setFormModalState({ open: false, task: null });
    toast.success(message);

    if (whatsappPreview) {
      setWhatsappPreviewText(whatsappPreview);
    }
  };

  const handleAiParsed = (parsedData) => {
    setVoiceModalOpen(false);
    setParsedAiResult(parsedData);
  };

  const handleBulkSaved = (createdTasks, message, whatsappPreview) => {
    if (Array.isArray(createdTasks) && createdTasks.length > 0) {
      setTasks((prev) => [...createdTasks, ...prev]);
    }
    setParsedAiResult(null);
    toast.success(message);
    if (whatsappPreview) {
      setWhatsappPreviewText(whatsappPreview);
    }
  };

  const handleResetFilters = () => {
    setSearchQuery('');
    setTypeFilter('all');
    setStatusFilter('all');
    setPriorityFilter('all');
    setPicFilter('all');
    setEventFilter('all');
    setDeadlineFilter('all');
    setIncludeArchived(false);
  };

  const overdueCount = tasks.filter((t) => t.risk_status === 'Overdue').length;
  const noDeadlineCount = tasks.filter(
    (t) => t.risk_status === 'Tanpa Tenggat'
  ).length;

  return (
    <div className="space-y-6">
      {/* Header Halaman */}
      <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
          <div className="flex flex-wrap items-center gap-2 mb-1">
            <Badge variant="primary">UNDIKSHA / FORKOM KIP</Badge>
            <Text variant="mono" className="text-[11px] text-slate-500">
              {tasks.length} Tugas Ditampilkan | {overdueCount} Overdue | {noDeadlineCount} Tanpa Tenggat
            </Text>
          </div>
          <Heading level={1} className="text-xl sm:text-2xl">
            Job Desk &amp; Daftar Tugas
          </Heading>
          <Text variant="muted" className="mt-1">
            Kelola penugasan desain &amp; media, tenggat opsional, pewarisan Design Kit,
            serta arsip job desk divisi maupun kepanitiaan acara.
          </Text>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <Button
            variant="white"
            size="md"
            loading={isLoading}
            leftIcon={<RefreshCw className="size-3.5" />}
            onClick={handleRefresh}
          >
            Segarkan
          </Button>

          {canManage && (
            <>
              <Button
                variant="secondary"
                size="md"
                leftIcon={<Mic className="size-3.5" />}
                onClick={() => setVoiceModalOpen(true)}
              >
                Input Suara AI
              </Button>

              <Button
                variant="primary"
                size="md"
                leftIcon={<Plus className="size-3.5" />}
                onClick={() => setFormModalState({ open: true, task: null })}
              >
                Tambah Job Desk
              </Button>
            </>
          )}
        </div>
      </div>

      {/* Bar Export Rekap CSV & XLSX (Khusus Role Berwenang) */}
      {canManage && (
        <Card>
          <CardContent className="p-3 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 bg-slate-50">
            <div className="flex items-center gap-2 text-xs font-mono text-slate-700">
              <FileSpreadsheet className="size-4 text-[#0C8C5E]" />
              <span>Export Rekap Kepanitiaan &amp; Risiko (Mengikuti Filter Aktif)</span>
            </div>

            <div className="flex flex-wrap items-center gap-2">
              <Select
                value={exportScope}
                onChange={(e) => setExportScope(e.target.value)}
                aria-label="Pilih cakupan rekap export"
                wrapperClassName="w-64"
                options={EXPORT_SCOPE_OPTIONS}
              />

              <Button
                type="button"
                variant="white"
                size="sm"
                loading={exportingFormat === 'csv'}
                disabled={exportingFormat !== null}
                leftIcon={<Download className="size-3.5" />}
                onClick={() => handleExportReport('csv')}
              >
                Export CSV
              </Button>

              <Button
                type="button"
                variant="black"
                size="sm"
                loading={exportingFormat === 'xlsx'}
                disabled={exportingFormat !== null}
                leftIcon={<FileSpreadsheet className="size-3.5 text-[#0C8C5E]" />}
                onClick={() => handleExportReport('xlsx')}
              >
                Export Excel (.xlsx)
              </Button>
            </div>
          </CardContent>
        </Card>
      )}

      {/* Error Load */}
      {loadError && (
        <Alert variant="danger" title="Gagal Memuat Job Desk">
          {loadError}
        </Alert>
      )}

      {/* 7 Filter + Checkbox Arsip + Toggle Tabel/Kartu */}
      <Card>
        <CardContent className="p-4 space-y-3">
          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 xl:grid-cols-7 gap-2.5">
            <div className="xl:col-span-2">
              <SearchInput
                value={searchQuery}
                onChange={setSearchQuery}
                placeholder="Cari nama job desk..."
              />
            </div>

            <Select
              value={typeFilter}
              onChange={(e) => setTypeFilter(e.target.value)}
              aria-label="Filter tipe task"
              options={[
                { value: 'all', label: 'Semua Tipe' },
                { value: 'acara', label: 'Acara' },
                { value: 'divisi', label: 'Divisi' },
              ]}
            />

            <Select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              aria-label="Filter status task"
              options={[
                { value: 'all', label: 'Semua Status' },
                ...TASK_STATUS_OPTIONS,
              ]}
            />

            <Select
              value={priorityFilter}
              onChange={(e) => setPriorityFilter(e.target.value)}
              aria-label="Filter prioritas task"
              options={[
                { value: 'all', label: 'Semua Prioritas' },
                ...TASK_PRIORITY_OPTIONS,
              ]}
            />

            <Select
              value={picFilter}
              onChange={(e) => setPicFilter(e.target.value)}
              aria-label="Filter PIC task"
              options={[
                { value: 'all', label: 'Semua PIC' },
                ...members.map((m) => ({ value: String(m.id), label: m.name })),
              ]}
            />

            <Select
              value={eventFilter}
              onChange={(e) => setEventFilter(e.target.value)}
              aria-label="Filter acara task"
              options={[
                { value: 'all', label: 'Semua Acara' },
                ...events.map((ev) => ({ value: String(ev.id), label: ev.name })),
              ]}
            />
          </div>

          <div className="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
            <div className="flex flex-wrap items-center gap-3">
              <Select
                value={deadlineFilter}
                onChange={(e) => setDeadlineFilter(e.target.value)}
                aria-label="Filter deadline task"
                wrapperClassName="w-48"
                options={[
                  { value: 'all', label: 'Semua Deadline' },
                  { value: 'overdue', label: 'Overdue (Terlewat)' },
                  { value: 'h3', label: 'Mepet (Sisa <= 3 Hari)' },
                  { value: 'no_deadline', label: 'Tanpa Tenggat' },
                  { value: 'aman', label: 'Aman' },
                ]}
              />

              <Checkbox
                label="Tampilkan Arsip Job Desk"
                checked={includeArchived}
                onChange={setIncludeArchived}
              />

              <Button
                variant="ghost"
                size="sm"
                onClick={handleResetFilters}
                className="text-slate-600 underline"
              >
                Reset Filter
              </Button>
            </div>

            <div className="inline-flex border border-slate-300 bg-slate-50 p-0.5 gap-0.5">
              <Button
                variant={viewMode === 'table' ? 'primary' : 'ghost'}
                size="sm"
                leftIcon={<List className="size-3.5" />}
                onClick={() => setViewMode('table')}
              >
                Tabel
              </Button>
              <Button
                variant={viewMode === 'cards' ? 'primary' : 'ghost'}
                size="sm"
                leftIcon={<LayoutGrid className="size-3.5" />}
                onClick={() => setViewMode('cards')}
              >
                Kartu
              </Button>
            </div>
          </div>
        </CardContent>
      </Card>

      {/* Konten Daftar Tugas */}
      {isLoading && tasks.length === 0 ? (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
          <Skeleton variant="card" className="h-44" />
          <Skeleton variant="card" className="h-44" />
          <Skeleton variant="card" className="h-44" />
        </div>
      ) : tasks.length === 0 ? (
        <EmptyState
          icon={<ClipboardList className="size-6" />}
          title="Tidak Ada Job Desk Ditemukan"
          description="Tidak ada job desk yang sesuai dengan filter pencarian saat ini."
          action={
            canManage ? (
              <Button
                variant="primary"
                size="sm"
                leftIcon={<Plus className="size-3.5" />}
                onClick={() => setFormModalState({ open: true, task: null })}
              >
                Tambah Job Desk Baru
              </Button>
            ) : null
          }
        />
      ) : viewMode === 'table' ? (
        /* TAMPILAN TABEL */
        <Table>
          <TableHead>
            <TableRow>
              <TableHeaderCell>Job Desk &amp; Organisasi</TableHeaderCell>
              <TableHeaderCell>Status &amp; Prioritas</TableHeaderCell>
              <TableHeaderCell>PIC</TableHeaderCell>
              <TableHeaderCell>Deadline</TableHeaderCell>
              <TableHeaderCell>Risiko</TableHeaderCell>
              <TableHeaderCell className="text-right">Aksi</TableHeaderCell>
            </TableRow>
          </TableHead>
          <TableBody>
            {tasks.map((task) => {
              const statusMeta = getTaskStatusMeta(task.status);
              const priorityMeta = getTaskPriorityMeta(task.priority);
              const riskMeta = getRiskStatusMeta(task.risk_status);
              const orgLabel = getOrgLabel(task);
              const contextName =
                task.type === 'acara'
                  ? task.event?.name || 'Acara'
                  : task.division?.name || 'Divisi Humas & Media Kreatif';

              return (
                <TableRow
                  key={task.id}
                  className={task.is_archived ? 'bg-slate-50/80 opacity-80' : ''}
                >
                  <TableCell className="max-w-sm">
                    <div className="flex flex-wrap items-center gap-1.5 mb-1">
                      <Badge variant="neutral">{orgLabel}</Badge>
                      <Badge variant="outline">
                        {task.type} &bull; {contextName}
                      </Badge>
                      {task.is_archived && <Badge variant="black">Arsip</Badge>}
                    </div>
                    <div className="font-bold text-slate-900">{task.name}</div>
                    {(task.category || task.category_key) && (
                      <Text variant="mono" className="text-[11px] text-slate-500 mt-0.5">
                        {task.category || task.category_key}
                        {(task.subcategory || task.subcategory_key) &&
                          ` / ${task.subcategory || task.subcategory_key}`}
                      </Text>
                    )}
                  </TableCell>

                  <TableCell className="whitespace-nowrap">
                    <div className="flex flex-col items-start gap-1.5">
                      <Badge variant={task.status === 'approved' ? 'success' : 'primary'}>
                        {statusMeta.label}
                      </Badge>
                      <Badge variant={task.priority === 'kritis' ? 'danger' : 'secondary'}>
                        {priorityMeta.label}
                      </Badge>
                    </div>
                  </TableCell>

                  <TableCell>
                    <div className="inline-flex items-center gap-1.5 text-slate-800 font-medium">
                      <UserCheck className="size-3.5 text-[#0C8C5E] shrink-0" />
                      <span>{getTaskPicNames(task)}</span>
                    </div>
                  </TableCell>

                  <TableCell className="whitespace-nowrap">
                    <Text
                      variant="mono"
                      className={
                        task.deadline
                          ? 'text-[11px] text-slate-800'
                          : 'text-[11px] font-medium text-[#F97316]'
                      }
                    >
                      {formatDeadlineLabel(task.deadline)}
                    </Text>
                  </TableCell>

                  <TableCell className="whitespace-nowrap">
                    <Badge
                      variant={
                        task.risk_status === 'Overdue'
                          ? 'danger'
                          : task.risk_status === 'Mepet'
                          ? 'warning'
                          : 'neutral'
                      }
                    >
                      {riskMeta.label}
                    </Badge>
                  </TableCell>

                  <TableCell className="text-right whitespace-nowrap">
                    <div className="inline-flex items-center gap-1.5">
                      <Button
                        variant="white"
                        size="sm"
                        leftIcon={<Eye className="size-3" />}
                        onClick={() => setDetailTask(task)}
                      >
                        Detail
                      </Button>

                      <Button
                        variant="secondary"
                        size="sm"
                        leftIcon={<Sparkles className="size-3" />}
                        onClick={() => setReferenceAiTask(task)}
                      >
                        Referensi AI
                      </Button>

                      {canManage && (
                        <>
                          <Button
                            variant="white"
                            size="sm"
                            leftIcon={<Edit3 className="size-3" />}
                            onClick={() => setFormModalState({ open: true, task })}
                          >
                            Edit
                          </Button>

                          <Button
                            variant="outline"
                            size="sm"
                            loading={archivingId === task.id}
                            leftIcon={
                              task.is_archived ? (
                                <ArchiveRestore className="size-3" />
                              ) : (
                                <Archive className="size-3" />
                              )
                            }
                            onClick={() => handleToggleArchive(task)}
                          >
                            {task.is_archived ? 'Pulihkan' : 'Arsip'}
                          </Button>
                        </>
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      ) : (
        /* TAMPILAN KARTU */
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
          {tasks.map((task) => {
            const statusMeta = getTaskStatusMeta(task.status);
            const priorityMeta = getTaskPriorityMeta(task.priority);
            const riskMeta = getRiskStatusMeta(task.risk_status);
            const orgLabel = getOrgLabel(task);
            const contextName =
              task.type === 'acara'
                ? task.event?.name || 'Acara'
                : task.division?.name || 'Divisi Humas & Media Kreatif';

            return (
              <Card key={task.id} hoverable className="flex flex-col justify-between">
                <CardContent className="p-5 space-y-3.5">
                  <div className="flex flex-wrap items-center justify-between gap-1.5">
                    <Badge variant="neutral">{orgLabel}</Badge>
                    <Badge
                      variant={
                        task.risk_status === 'Overdue'
                          ? 'danger'
                          : task.risk_status === 'Mepet'
                          ? 'warning'
                          : 'outline'
                      }
                    >
                      {riskMeta.label}
                    </Badge>
                  </div>

                  <div>
                    <Text variant="label" className="text-[11px] text-slate-500">
                      {task.type} &bull; {contextName}
                    </Text>
                    <Heading level={4} className="mt-0.5">
                      {task.name}
                    </Heading>
                    {task.description && (
                      <Text variant="muted" className="line-clamp-2 mt-1">
                        {task.description}
                      </Text>
                    )}
                  </div>

                  <div className="flex flex-wrap items-center gap-1.5">
                    <Badge variant={task.status === 'approved' ? 'success' : 'primary'}>
                      {statusMeta.label}
                    </Badge>
                    <Badge variant={task.priority === 'kritis' ? 'danger' : 'secondary'}>
                      Prioritas: {priorityMeta.label}
                    </Badge>
                    {task.is_archived && <Badge variant="black">Arsip</Badge>}
                  </div>

                  <div className="pt-3 border-t border-slate-100 space-y-1.5 text-[11px] text-slate-600">
                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1 text-slate-500">
                        <UserCheck className="size-3.5 text-[#0C8C5E]" />
                        <span>PIC:</span>
                      </span>
                      <span className="font-semibold text-slate-900 text-right">
                        {getTaskPicNames(task)}
                      </span>
                    </div>

                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1 text-slate-500">
                        <CalendarClock className="size-3.5 text-[#F97316]" />
                        <span>Deadline:</span>
                      </span>
                      <Text
                        variant="mono"
                        className={
                          task.deadline
                            ? 'text-slate-900 text-[11px]'
                            : 'font-medium text-[#F97316] text-[11px]'
                        }
                      >
                        {formatDeadlineLabel(task.deadline)}
                      </Text>
                    </div>
                  </div>
                </CardContent>

                <CardFooter className="px-4 py-3 bg-slate-50 flex-wrap gap-1.5">
                  <Button
                    variant="white"
                    size="sm"
                    leftIcon={<Eye className="size-3" />}
                    onClick={() => setDetailTask(task)}
                    className="flex-1"
                  >
                    Detail
                  </Button>

                  <Button
                    variant="secondary"
                    size="sm"
                    leftIcon={<Sparkles className="size-3" />}
                    onClick={() => setReferenceAiTask(task)}
                  >
                    Referensi AI
                  </Button>

                  {canManage && (
                    <>
                      <Button
                        variant="white"
                        size="sm"
                        leftIcon={<Edit3 className="size-3" />}
                        onClick={() => setFormModalState({ open: true, task })}
                      >
                        Edit
                      </Button>

                      <Button
                        variant="outline"
                        size="sm"
                        loading={archivingId === task.id}
                        leftIcon={
                          task.is_archived ? (
                            <ArchiveRestore className="size-3" />
                          ) : (
                            <Archive className="size-3" />
                          )
                        }
                        onClick={() => handleToggleArchive(task)}
                      >
                        {task.is_archived ? 'Pulihkan' : 'Arsip'}
                      </Button>
                    </>
                  )}
                </CardFooter>
              </Card>
            );
          })}
        </div>
      )}

      {/* Modal Tambah / Edit Job Desk */}
      {formModalState.open && canManage && (
        <TaskFormModal
          key={formModalState.task?.id || formModalState.task?.name || 'new-task'}
          task={formModalState.task}
          events={events}
          divisions={divisions}
          onClose={() => setFormModalState({ open: false, task: null })}
          onSaved={handleSavedTask}
        />
      )}

      {/* Modal Detail Job Desk */}
      {detailTask && (
        <TaskDetailModal
          task={detailTask}
          onClose={() => setDetailTask(null)}
          onTaskUpdated={(updated) => {
            setDetailTask(updated);
            handleRefresh();
          }}
        />
      )}

      {/* Modal Pratinjau Pesan Siaran WhatsApp */}
      <Modal
        isOpen={Boolean(whatsappPreviewText)}
        onClose={() => setWhatsappPreviewText(null)}
        size="lg"
        subtitle="WHATSAPP GATEWAY PREVIEW"
        title="Pratinjau Siaran WhatsApp (Brief Siap Kerjakan)"
        footer={
          <>
            <CopyButton
              value={whatsappPreviewText || ''}
              label="Salin Teks Siaran"
              variant="primary"
              size="md"
              onCopied={() => toast.success('Teks siaran WhatsApp tersalin ke clipboard!')}
            />
            <Button
              variant="white"
              size="sm"
              onClick={() => setWhatsappPreviewText(null)}
            >
              Tutup
            </Button>
          </>
        }
      >
        <pre className="p-3.5 bg-slate-50 border border-slate-200 font-mono text-[11px] whitespace-pre-wrap text-slate-800 max-h-80 overflow-y-auto">
          {whatsappPreviewText}
        </pre>
      </Modal>

      {/* Modal Referensi AI */}
      <Modal
        isOpen={Boolean(referenceAiTask)}
        onClose={() => setReferenceAiTask(null)}
        size="md"
        subtitle="REKOMENDASI DESIGN KIT & BANK REFERENSI"
        title="Referensi AI & Aset Visual"
        footer={
          <>
            <Button
              variant="primary"
              size="sm"
              onClick={() => {
                const target = referenceAiTask;
                setReferenceAiTask(null);
                setDetailTask(target);
              }}
            >
              Lihat Detail Brief
            </Button>
            <Button
              variant="white"
              size="sm"
              onClick={() => setReferenceAiTask(null)}
            >
              Tutup
            </Button>
          </>
        }
      >
        {referenceAiTask && (
          <div className="space-y-4 text-xs">
            <div>
              <Text variant="label" className="text-[10px] text-slate-500">
                Job Desk Terpilih
              </Text>
              <Heading level={4} className="mt-0.5">
                {referenceAiTask.name}
              </Heading>
            </div>

            <div className="p-3.5 bg-slate-50 border border-slate-200 space-y-2">
              <Text variant="label" className="text-[10px] text-slate-700 flex items-center gap-1.5">
                <Palette className="size-3.5 text-[#0C8C5E]" />
                <span>Palet &amp; Klasifikasi Terpasang</span>
              </Text>
              <div className="text-slate-700">
                Kategori:{' '}
                <strong className="font-mono">
                  {referenceAiTask.category ||
                    referenceAiTask.category_key ||
                    detectTaskCategoryFromTitle(referenceAiTask.name).category}
                </strong>
                {' / '}
                <strong className="font-mono">
                  {referenceAiTask.subcategory ||
                    referenceAiTask.subcategory_key ||
                    detectTaskCategoryFromTitle(referenceAiTask.name).subcategory}
                </strong>
              </div>
              {Array.isArray(referenceAiTask.color_palette) &&
                referenceAiTask.color_palette.length > 0 && (
                  <div className="grid grid-cols-3 gap-2 pt-1">
                    {referenceAiTask.color_palette.map((hex) => (
                      <ColorSwatch
                        key={hex}
                        hex={hex}
                        onCopied={(c) => toast.success(`Warna ${c} disalin!`)}
                      />
                    ))}
                  </div>
                )}
            </div>

            <Alert variant="warning" title="Rekomendasi Pencarian Bank Referensi">
              Gunakan kata kunci visual:{' '}
              <span className="font-mono">
                {referenceAiTask.subcategory ||
                  detectTaskCategoryFromTitle(referenceAiTask.name).subcategory}
                , minimalist geometric, grid layout
              </span>{' '}
              atau buka detail tugas untuk melihat tautan Google Drive &amp; Canva yang terhubung.
            </Alert>
          </div>
        )}
      </Modal>

      {/* Modal Input Suara AI & Review Bulk Rekomendasi */}
      {voiceModalOpen && canManage && (
        <VoiceJobdeskModal
          events={events}
          divisions={divisions}
          defaultEventId={eventFilter !== 'all' ? eventFilter : ''}
          onClose={() => setVoiceModalOpen(false)}
          onParsed={handleAiParsed}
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
          onSaved={handleBulkSaved}
        />
      )}
    </div>
  );
}
