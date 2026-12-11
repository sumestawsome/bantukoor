import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight,
  Calendar,
  CheckCircle2,
  Edit3,
  ExternalLink,
  Flag,
  FolderOpen,
  MessageSquare,
  Palette,
  Plus,
  RefreshCw,
  Trash2,
  TrendingUp,
  Users,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  CardFooter,
  CardHeader,
  CardTitle,
  ColorSwatch,
  ConfirmDialog,
  EmptyState,
  Heading,
  IconButton,
  ProgressBar,
  SearchInput,
  Select,
  Skeleton,
  StatCard,
  StatusDot,
  Text,
  useToast,
} from '@/components/ui';
import EventFormModal from '../components/events/EventFormModal';
import { useAuth } from '../contexts/AuthContext';
import api from '../lib/api';
import { cachedGet } from '../lib/queryCache';
import { canManageMembers } from '../lib/permissions';

const STATUS_BADGES = {
  persiapan: { label: 'Persiapan', variant: 'warning' },
  berlangsung: { label: 'Berlangsung', variant: 'success' },
  selesai: { label: 'Selesai', variant: 'primary' },
  dibatalkan: { label: 'Dibatalkan', variant: 'danger' },
};

export default function EventsPage() {
  const { user } = useAuth();
  const toast = useToast();
  const canManage = canManageMembers(user);

  const [events, setEvents] = useState([]);
  const [members, setMembers] = useState([]);
  const [loading, setLoading] = useState(true);
  const [refreshing, setRefreshing] = useState(false);
  const [error, setError] = useState(null);

  // Filter
  const [searchQuery, setSearchQuery] = useState('');
  const [statusFilter, setStatusFilter] = useState('all');

  // Modal Form & Confirm Delete
  const [modalOpen, setModalOpen] = useState(false);
  const [selectedEvent, setSelectedEvent] = useState(null);
  const [deleteTarget, setDeleteTarget] = useState(null);
  const [deleting, setDeleting] = useState(false);

  useEffect(() => {
    let cancelled = false;

    Promise.all([
      cachedGet('/events', { ttlMs: 30000 }),
      cachedGet('/members', { ttlMs: 30000 }).catch(() => ({ data: { data: [] } })),
    ])
      .then(([eventsRes, membersRes]) => {
        if (cancelled) return;
        setEvents(Array.isArray(eventsRes?.data?.data) ? eventsRes.data.data : []);
        setMembers(Array.isArray(membersRes?.data?.data) ? membersRes.data.data : []);
      })
      .catch((err) => {
        if (!cancelled) {
          setError(err.response?.data?.message || 'Gagal memuat daftar acara.');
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

  const handleRefresh = async () => {
    setRefreshing(true);
    setError(null);
    try {
      const [eventsRes, membersRes] = await Promise.all([
        cachedGet('/events', { force: true }),
        cachedGet('/members', { force: true }).catch(() => ({ data: { data: [] } })),
      ]);
      setEvents(Array.isArray(eventsRes?.data?.data) ? eventsRes.data.data : []);
      setMembers(Array.isArray(membersRes?.data?.data) ? membersRes.data.data : []);
      toast.info('Daftar acara dan Design Kit berhasil disegarkan.');
    } catch (err) {
      const msg = err.response?.data?.message || 'Gagal menyegarkan data acara.';
      setError(msg);
      toast.error(msg);
    } finally {
      setRefreshing(false);
    }
  };

  const handleOpenAddModal = () => {
    setSelectedEvent(null);
    setModalOpen(true);
  };

  const handleOpenEditModal = (event) => {
    setSelectedEvent(event);
    setModalOpen(true);
  };

  const handleRequestDeleteEvent = (event) => {
    if (event.tasks_count > 0) {
      toast.warning(
        `Acara "${event.name}" masih memiliki ${event.tasks_count} tugas. Hapus atau pindahkan tugas terlebih dahulu.`
      );
      return;
    }
    setDeleteTarget(event);
  };

  const handleConfirmDeleteEvent = async () => {
    if (!deleteTarget) return;
    setDeleting(true);
    try {
      await api.delete(`/events/${deleteTarget.id}`);
      setEvents((prev) => prev.filter((e) => e.id !== deleteTarget.id));
      toast.success(`Acara "${deleteTarget.name}" berhasil dihapus.`);
      setDeleteTarget(null);
    } catch (err) {
      toast.error(err.response?.data?.message || 'Gagal menghapus acara.');
    } finally {
      setDeleting(false);
    }
  };

  const handleSavedEvent = (saved) => {
    setEvents((prev) => {
      const exists = prev.some((e) => e.id === saved.id);
      if (exists) {
        return prev.map((e) => (e.id === saved.id ? saved : e));
      }
      return [saved, ...prev];
    });
  };

  // Filter logic
  const filteredEvents = events.filter((ev) => {
    const q = searchQuery.toLowerCase().trim();
    const matchSearch =
      !q ||
      ev.name?.toLowerCase().includes(q) ||
      ev.description?.toLowerCase().includes(q) ||
      ev.whatsapp_group_id?.toLowerCase().includes(q);

    const matchStatus = statusFilter === 'all' || ev.status === statusFilter;

    return matchSearch && matchStatus;
  });

  // Metrik
  const totalEvents = events.length;
  const activeEvents = events.filter(
    (e) => e.status === 'persiapan' || e.status === 'berlangsung'
  ).length;
  const waConnectedEvents = events.filter((e) => Boolean(e.whatsapp_group_id)).length;
  const avgProgress =
    totalEvents > 0
      ? Math.round(
          events.reduce((acc, curr) => acc + (curr.progress_percentage || 0), 0) / totalEvents
        )
      : 0;

  return (
    <div className="space-y-6">
      {/* Header Halaman */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 border-b border-slate-200 pb-5">
        <div>
          <div className="flex items-center gap-2 text-xs font-mono uppercase tracking-wider text-[#0C8C5E] font-semibold">
            <Flag className="size-4" />
            <span>Manajemen Acara &amp; Identitas Visual</span>
          </div>
          <Heading level={1} className="text-xl mt-1">
            Acara Kepanitiaan &amp; Design Kit
          </Heading>
          <Text variant="muted" className="mt-1 max-w-2xl">
            Kelola seluruh acara ormawa, konfigurasikan Design Kit (palet warna &amp; mood visual),
            serta tautkan ID Grup WhatsApp untuk otomatisasi pengingat deadline BantuKoor.
          </Text>
        </div>

        <div className="flex items-center gap-2">
          <IconButton
            variant="white"
            icon={<RefreshCw className={`size-4 ${refreshing ? 'animate-spin' : ''}`} />}
            label="Refresh data"
            onClick={handleRefresh}
            disabled={refreshing || loading}
          />

          {canManage && (
            <Button
              variant="primary"
              size="md"
              leftIcon={<Plus className="size-4" />}
              onClick={handleOpenAddModal}
            >
              Tambah Acara Baru
            </Button>
          )}
        </div>
      </div>

      {/* Ringkasan Metrik Cepat */}
      <div className="grid grid-cols-2 md:grid-cols-4 gap-4">
        <StatCard
          label="Total Acara"
          value={totalEvents}
          hint="Terdaftar di Ormawa"
          tone="black"
          icon={<Flag className="size-4" />}
        />
        <StatCard
          label="Acara Berjalan"
          value={activeEvents}
          hint="Persiapan & Hari-H"
          tone="primary"
          icon={<CheckCircle2 className="size-4" />}
        />
        <StatCard
          label="Grup WA Terhubung"
          value={waConnectedEvents}
          hint="Siap Auto-Reminder"
          tone="secondary"
          icon={<MessageSquare className="size-4" />}
        />
        <StatCard
          label="Rata-rata Progres"
          value={`${avgProgress}%`}
          hint="Status Tugas Approved"
          tone="neutral"
          icon={<TrendingUp className="size-4" />}
        />
      </div>

      {/* Filter & Pencarian */}
      <Card>
        <CardContent className="p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
          <SearchInput
            value={searchQuery}
            onChange={setSearchQuery}
            placeholder="Cari acara atau ID grup WA..."
            className="md:w-80"
          />

          <div className="flex items-center gap-2 w-full md:w-auto">
            <Text variant="label" className="shrink-0">
              Status:
            </Text>
            <Select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              wrapperClassName="w-full md:w-48"
              options={[
                { value: 'all', label: 'Semua Status' },
                { value: 'persiapan', label: 'Persiapan' },
                { value: 'berlangsung', label: 'Berlangsung' },
                { value: 'selesai', label: 'Selesai' },
                { value: 'dibatalkan', label: 'Dibatalkan' },
              ]}
            />
          </div>
        </CardContent>
      </Card>

      {/* Error Message */}
      {error && (
        <Alert variant="danger" title="Gagal Memuat Acara">
          {error}
        </Alert>
      )}

      {/* Loading / Empty / Grid Daftar Acara */}
      {loading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
          <Skeleton variant="card" className="h-64" />
          <Skeleton variant="card" className="h-64" />
        </div>
      ) : filteredEvents.length === 0 ? (
        <EmptyState
          icon={<Flag className="size-6" />}
          title="Tidak ada acara yang ditemukan"
          description={
            searchQuery || statusFilter !== 'all'
              ? 'Coba sesuaikan kata kunci pencarian atau filter status yang Anda pilih.'
              : 'Belum ada acara kepanitiaan yang dibuat. Tambahkan acara baru untuk mengonfigurasi Design Kit & grup WhatsApp.'
          }
          action={
            canManage && !searchQuery ? (
              <Button
                variant="primary"
                size="sm"
                leftIcon={<Plus className="size-4" />}
                onClick={handleOpenAddModal}
              >
                Tambah Acara Pertama
              </Button>
            ) : null
          }
        />
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 gap-6">
          {filteredEvents.map((ev) => {
            const statusMeta = STATUS_BADGES[ev.status] || STATUS_BADGES.persiapan;
            const ds = ev.design_system || ev.designSystem;
            const colors = ds?.colors || [];
            const driveLink = ds?.links?.find?.(
              (l) => l.category === 'drive_asset' || l.service_type === 'google_drive'
            );
            const canvaLink = ds?.links?.find?.((l) => l.service_type === 'canva');
            const progress = ev.progress_percentage || 0;

            const dateStr = ev.event_date
              ? new Date(ev.event_date).toLocaleDateString('id-ID', {
                  day: 'numeric',
                  month: 'long',
                  year: 'numeric',
                })
              : 'Belum diatur';

            return (
              <Card key={ev.id} hoverable className="flex flex-col justify-between">
                {/* Header Kartu */}
                <CardHeader className="bg-white">
                  <div className="flex flex-wrap items-center gap-2">
                    <Badge variant={statusMeta.variant}>{statusMeta.label}</Badge>
                    <Text variant="mono" className="text-[11px] text-slate-500 flex items-center gap-1">
                      <Calendar className="size-3" />
                      <span>{dateStr}</span>
                    </Text>
                  </div>

                  <CardTitle className="text-base mt-2">{ev.name}</CardTitle>
                  {ev.description && (
                    <Text variant="muted" className="mt-1 line-clamp-2">
                      {ev.description}
                    </Text>
                  )}

                  {/* Koordinator & Panitia Info */}
                  <div className="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center gap-y-2 gap-x-4 text-xs text-slate-600">
                    <div className="flex items-center gap-1.5">
                      <Users className="size-3.5 text-slate-400" />
                      <span>
                        Koordinator: <strong>{ev.coordinator?.name || 'Belum diisi'}</strong>
                      </span>
                    </div>
                    <div>
                      Panitia: <strong className="font-mono tabular-nums">{ev.members?.length || (ev.coordinator ? 1 : 0)}</strong> orang
                    </div>
                    <div>
                      Tugas: <strong className="font-mono tabular-nums">{ev.tasks_count || 0}</strong> item
                    </div>
                  </div>
                </CardHeader>

                {/* Body Kartu */}
                <CardContent className="space-y-4 bg-slate-50/50 flex-1">
                  {/* Status Grup WhatsApp */}
                  <div className="flex items-center justify-between p-2.5 bg-white border border-slate-200 gap-2">
                    <StatusDot
                      label={ev.whatsapp_group_id ? 'Grup WA Terhubung' : 'Grup WA Belum Diatur'}
                      tone={ev.whatsapp_group_id ? 'success' : 'neutral'}
                      bordered={false}
                    />
                    <Text variant="mono" className="text-[10px] text-slate-500 truncate max-w-[180px]">
                      {ev.whatsapp_group_id || 'Production ID Kosong'}
                    </Text>
                  </div>

                  {/* Progress Bar */}
                  <ProgressBar
                    label="Progres Kerja Desain & Tugas"
                    value={progress}
                    color="primary"
                    size="sm"
                  />

                  {/* Palet Warna Resmi Acara */}
                  <div>
                    <Text variant="label" className="text-[10px] text-slate-500 mb-1.5">
                      Palet Warna Resmi (Design Kit)
                    </Text>
                    {colors.length > 0 ? (
                      <div className="grid grid-cols-4 gap-2">
                        {colors.map((c, i) => {
                          const hex = c.hex_code || c;
                          return (
                            <ColorSwatch
                              key={i}
                              hex={hex}
                              onCopied={(copiedHex) =>
                                toast.success(`Warna ${copiedHex} disalin!`)
                              }
                            />
                          );
                        })}
                      </div>
                    ) : (
                      <Text variant="muted" className="italic">
                        Palet warna belum dikonfigurasi
                      </Text>
                    )}
                  </div>

                  {/* Arahan Visual Singkat */}
                  {ds?.visual_direction && (
                    <div className="text-xs text-slate-600 bg-white p-2.5 border border-slate-200">
                      <Text variant="label" className="text-[10px] text-slate-400 mb-0.5">
                        Arahan Visual:
                      </Text>
                      <div className="line-clamp-2 leading-relaxed">{ds.visual_direction}</div>
                    </div>
                  )}

                  {/* Link Master Drive & Canva */}
                  <div className="flex flex-wrap gap-2 pt-1">
                    {driveLink?.url ? (
                      <a href={driveLink.url} target="_blank" rel="noreferrer">
                        <Button
                          variant="white"
                          size="sm"
                          leftIcon={<FolderOpen className="size-3.5 text-[#0C8C5E]" />}
                          rightIcon={<ExternalLink className="size-3 text-slate-400" />}
                        >
                          Master Drive
                        </Button>
                      </a>
                    ) : (
                      <Text variant="muted" className="text-[11px] flex items-center gap-1">
                        <FolderOpen className="size-3" />
                        <span>Drive Belum Diatur</span>
                      </Text>
                    )}

                    {canvaLink?.url && (
                      <a href={canvaLink.url} target="_blank" rel="noreferrer">
                        <Button
                          variant="white"
                          size="sm"
                          leftIcon={<Palette className="size-3.5 text-[#F97316]" />}
                          rightIcon={<ExternalLink className="size-3 text-slate-400" />}
                        >
                          Template Canva
                        </Button>
                      </a>
                    )}
                  </div>
                </CardContent>

                {/* Footer Kartu & Aksi */}
                <CardFooter className="bg-white p-4">
                  <Link
                    to={`/dashboard/tasks?event_id=${ev.id}`}
                    className="text-xs font-bold text-[#0C8C5E] hover:underline flex items-center gap-1"
                  >
                    <span>Lihat Job Desk Acara</span>
                    <ArrowRight className="size-3.5" />
                  </Link>

                  {canManage && (
                    <div className="flex items-center gap-1.5">
                      <IconButton
                        variant="white"
                        size="sm"
                        icon={<Edit3 className="size-3.5" />}
                        label="Edit Acara & Design Kit"
                        onClick={() => handleOpenEditModal(ev)}
                      />
                      <IconButton
                        variant="danger"
                        size="sm"
                        icon={<Trash2 className="size-3.5" />}
                        label="Hapus Acara"
                        onClick={() => handleRequestDeleteEvent(ev)}
                      />
                    </div>
                  )}
                </CardFooter>
              </Card>
            );
          })}
        </div>
      )}

      {/* Modal Tambah / Edit Acara */}
      <EventFormModal
        isOpen={modalOpen}
        onClose={() => setModalOpen(false)}
        onSaved={handleSavedEvent}
        onMemberCreated={(newMember) => {
          setMembers((prev) => {
            if (prev.some((m) => Number(m.id) === Number(newMember.id))) return prev;
            return [newMember, ...prev];
          });
        }}
        event={selectedEvent}
        members={members}
      />

      {/* Dialog Konfirmasi Hapus Acara */}
      <ConfirmDialog
        isOpen={Boolean(deleteTarget)}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleConfirmDeleteEvent}
        loading={deleting}
        variant="danger"
        title={`Hapus Acara "${deleteTarget?.name || ''}"?`}
        description="Acara beserta konfigurasi Design Kit dan daftar kepanitiaannya akan dihapus permanen."
        confirmLabel="Ya, Hapus Acara"
        cancelLabel="Batal"
      />
    </div>
  );
}
