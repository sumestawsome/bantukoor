import { useEffect, useState } from 'react';
import {
  Building2,
  Calendar,
  Edit3,
  Eye,
  LayoutGrid,
  List,
  Phone,
  Power,
  RefreshCw,
  Shield,
  Trash2,
  UserPlus,
  Users,
} from 'lucide-react';
import {
  Alert,
  Avatar,
  Badge,
  Button,
  Card,
  CardContent,
  CardFooter,
  ConfirmDialog,
  EmptyState,
  Heading,
  IconButton,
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
  Text,
  useToast,
} from '@/components/ui';
import MemberDetailModal from '../components/members/MemberDetailModal';
import MemberFormModal from '../components/members/MemberFormModal';
import { useAuth } from '../contexts/AuthContext';
import api from '../lib/api';
import { cachedGet } from '../lib/queryCache';
import { canManageMembers } from '../lib/permissions';
import {
  EVENT_ROLE_LABELS,
  getAccountStatusMeta,
  getGlobalRoleMeta,
  ROLE_LABELS,
} from '../lib/statusStyles';

function formatEventTag(eventName) {
  if (!eventName) return 'Acara';
  if (eventName.includes('(FGS)')) return 'FGS';
  return eventName;
}

function formatEventMemberBadge(em) {
  const roleTitle =
    em.sie_name ||
    EVENT_ROLE_LABELS[em.role_in_event] ||
    em.role_in_event ||
    'Panitia';
  const eventTag = formatEventTag(em.event?.name);
  return `${roleTitle} - ${eventTag}`;
}

async function fetchMembersBundle({ force = false } = {}) {
  const [membersRes, divisionsRes, eventsRes] = await Promise.all([
    cachedGet('/members', { force, ttlMs: 30000 }),
    cachedGet('/divisions', { force, ttlMs: 60000 }).catch(() => null),
    cachedGet('/events', { force, ttlMs: 30000 }).catch(() => null),
  ]);

  return {
    members: Array.isArray(membersRes?.data?.data) ? membersRes.data.data : [],
    divisions: Array.isArray(divisionsRes?.data?.data) ? divisionsRes.data.data : [],
    events: Array.isArray(eventsRes?.data?.data) ? eventsRes.data.data : [],
  };
}

export default function MembersPage() {
  const { user } = useAuth();
  const toast = useToast();
  const canManage = canManageMembers(user);

  const [members, setMembers] = useState([]);
  const [divisions, setDivisions] = useState([]);
  const [events, setEvents] = useState([]);

  const [searchQuery, setSearchQuery] = useState('');
  const [roleFilter, setRoleFilter] = useState('all');
  const [statusFilter, setStatusFilter] = useState('all');
  const [divisionFilter, setDivisionFilter] = useState('all');
  const [viewMode, setViewMode] = useState('cards');

  const [isLoading, setIsLoading] = useState(true);
  const [togglingId, setTogglingId] = useState(null);
  const [deletingId, setDeletingId] = useState(null);
  const [loadError, setLoadError] = useState(null);

  const [detailMember, setDetailMember] = useState(null);
  const [formModalState, setFormModalState] = useState({
    open: false,
    member: null,
  });
  const [deleteTarget, setDeleteTarget] = useState(null);

  useEffect(() => {
    let cancelled = false;

    fetchMembersBundle()
      .then((bundle) => {
        if (cancelled) return;
        setMembers(bundle.members);
        setDivisions(bundle.divisions);
        setEvents(bundle.events);
      })
      .catch(() => {
        if (!cancelled) {
          setLoadError('Gagal memuat daftar anggota dari backend Laravel.');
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
    setLoadError(null);
    try {
      const bundle = await fetchMembersBundle({ force: true });
      setMembers(bundle.members);
      setDivisions(bundle.divisions);
      setEvents(bundle.events);
      toast.info('Data anggota berhasil disegarkan.');
    } catch {
      const msg = 'Gagal menyegarkan data anggota.';
      setLoadError(msg);
      toast.error(msg);
    } finally {
      setIsLoading(false);
    }
  };

  const handleToggleActive = async (member) => {
    if (!canManage) return;
    setTogglingId(member.id);

    try {
      const res = await api.patch(`/members/${member.id}/toggle-active`);
      const updated = res.data?.data;
      if (updated) {
        setMembers((prev) => prev.map((m) => (m.id === member.id ? updated : m)));
        if (detailMember?.id === member.id) {
          setDetailMember(updated);
        }
      }
      toast.success(res.data?.message || `Status ${member.name} berhasil diubah.`);
    } catch (error) {
      toast.error(
        error?.response?.data?.message || 'Gagal mengubah status aktif akun anggota.'
      );
    } finally {
      setTogglingId(null);
    }
  };

  const handleSavedMember = (savedMember, message, isEdit) => {
    if (savedMember) {
      setMembers((prev) => {
        if (isEdit) {
          return prev.map((m) => (m.id === savedMember.id ? savedMember : m));
        }
        return [savedMember, ...prev].sort((a, b) =>
          (a.name || '').localeCompare(b.name || '')
        );
      });
    }

    setFormModalState({ open: false, member: null });
    toast.success(message);
  };

  const handleConfirmDelete = async () => {
    if (!deleteTarget || !canManage) return;
    setDeletingId(deleteTarget.id);

    try {
      const res = await api.delete(`/members/${deleteTarget.id}`);
      setMembers((prev) => prev.filter((m) => m.id !== deleteTarget.id));
      if (detailMember?.id === deleteTarget.id) {
        setDetailMember(null);
      }
      toast.success(res.data?.message || `Anggota ${deleteTarget.name} berhasil dihapus.`);
      setDeleteTarget(null);
    } catch (error) {
      toast.error(error?.response?.data?.message || 'Gagal menghapus anggota.');
      setDeleteTarget(null);
    } finally {
      setDeletingId(null);
    }
  };

  const filteredMembers = members.filter((member) => {
    if (roleFilter !== 'all' && member.global_role !== roleFilter) return false;
    if (statusFilter === 'active' && !member.is_active) return false;
    if (statusFilter === 'inactive' && member.is_active) return false;
    if (divisionFilter !== 'all' && String(member.division_id) !== divisionFilter) {
      return false;
    }

    const q = searchQuery.trim().toLowerCase();
    if (!q) return true;

    const eventRolesText = (member.event_members || [])
      .map((em) => formatEventMemberBadge(em))
      .join(' ')
      .toLowerCase();
    const divText = `${member.division?.slug || ''} ${member.division?.name || ''}`.toLowerCase();
    const roleLabel = (ROLE_LABELS[member.global_role] || member.global_role || '').toLowerCase();

    return (
      (member.name || '').toLowerCase().includes(q) ||
      (member.email || '').toLowerCase().includes(q) ||
      (member.whatsapp_number || '').toLowerCase().includes(q) ||
      roleLabel.includes(q) ||
      divText.includes(q) ||
      eventRolesText.includes(q)
    );
  });

  const activeCount = members.filter((m) => m.is_active).length;
  const inactiveCount = members.length - activeCount;

  return (
    <div className="space-y-6">
      {/* Header Halaman */}
      <div className="flex flex-wrap items-center justify-between gap-4 border-b border-slate-200 pb-4">
        <div>
          <div className="flex flex-wrap items-center gap-2 mb-1">
            <Badge variant="secondary">RBAC &amp; Direktori Tim</Badge>
            <Text variant="mono" className="text-[11px] text-slate-500">
              {members.length} Total | {activeCount} Aktif | {inactiveCount} Nonaktif
            </Text>
          </div>
          <Heading level={1} className="text-xl sm:text-2xl">
            Manajemen Anggota &amp; Hak Akses
          </Heading>
          <Text variant="muted" className="mt-1">
            Kelola status aktif akun, peran global, serta penugasan divisi dan kepanitiaan acara.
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
            <Button
              variant="primary"
              size="md"
              leftIcon={<UserPlus className="size-3.5" />}
              onClick={() => setFormModalState({ open: true, member: null })}
            >
              Tambah Anggota
            </Button>
          )}
        </div>
      </div>

      {/* Error Load */}
      {loadError && (
        <Alert variant="danger" title="Gagal Memuat Data">
          {loadError}
        </Alert>
      )}

      {/* Bilah Pencarian, Filter & Toggle Tampilan */}
      <Card>
        <CardContent className="p-4 flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap items-center gap-2.5 flex-1 min-w-[260px]">
            <SearchInput
              value={searchQuery}
              onChange={setSearchQuery}
              placeholder="Cari nama, email, WhatsApp, atau peran..."
              className="flex-1 min-w-[220px]"
            />

            <Select
              value={roleFilter}
              onChange={(e) => setRoleFilter(e.target.value)}
              aria-label="Filter role global"
              wrapperClassName="w-44"
              options={[
                { value: 'all', label: 'Semua Role' },
                { value: 'super_admin', label: 'Super Admin' },
                { value: 'koordinator_divisi', label: 'Koordinator Divisi' },
                { value: 'sekretaris_divisi', label: 'Sekretaris Divisi' },
                { value: 'koordinator_acara', label: 'Koordinator Acara' },
                { value: 'anggota', label: 'Anggota' },
              ]}
            />

            <Select
              value={statusFilter}
              onChange={(e) => setStatusFilter(e.target.value)}
              aria-label="Filter status akun"
              wrapperClassName="w-36"
              options={[
                { value: 'all', label: 'Semua Status' },
                { value: 'active', label: 'Aktif' },
                { value: 'inactive', label: 'Nonaktif' },
              ]}
            />

            <Select
              value={divisionFilter}
              onChange={(e) => setDivisionFilter(e.target.value)}
              aria-label="Filter divisi"
              wrapperClassName="w-48"
              options={[
                { value: 'all', label: 'Semua Divisi' },
                ...divisions.map((div) => ({
                  value: String(div.id),
                  label: `${div.slug} (${div.name})`,
                })),
              ]}
            />
          </div>

          {/* Toggle Kartu / Tabel */}
          <div className="inline-flex border border-slate-300 bg-slate-50 p-0.5 gap-0.5">
            <Button
              variant={viewMode === 'cards' ? 'primary' : 'ghost'}
              size="sm"
              leftIcon={<LayoutGrid className="size-3.5" />}
              onClick={() => setViewMode('cards')}
            >
              Kartu
            </Button>
            <Button
              variant={viewMode === 'table' ? 'primary' : 'ghost'}
              size="sm"
              leftIcon={<List className="size-3.5" />}
              onClick={() => setViewMode('table')}
            >
              Tabel
            </Button>
          </div>
        </CardContent>
      </Card>

      {/* Konten Anggota */}
      {isLoading && members.length === 0 ? (
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
          <Skeleton variant="card" className="h-52" />
          <Skeleton variant="card" className="h-52" />
          <Skeleton variant="card" className="h-52" />
        </div>
      ) : filteredMembers.length === 0 ? (
        <EmptyState
          icon={<Users className="size-6" />}
          title="Tidak Ada Anggota Ditemukan"
          description="Tidak ada anggota yang cocok dengan filter pencarian atau status yang dipilih."
          action={
            canManage ? (
              <Button
                variant="primary"
                size="sm"
                leftIcon={<UserPlus className="size-3.5" />}
                onClick={() => setFormModalState({ open: true, member: null })}
              >
                Tambah Anggota Baru
              </Button>
            ) : null
          }
        />
      ) : viewMode === 'cards' ? (
        /* TAMPILAN KARTU GRID 3 KOLOM */
        <div className="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-4">
          {filteredMembers.map((member) => {
            const statusMeta = getAccountStatusMeta(member.is_active);
            const roleMeta = getGlobalRoleMeta(member.global_role);
            const divMember = member.division_members?.[0];
            const divisionSlug =
              divMember?.division?.slug || member.division?.slug || 'humas_media_kreatif';
            const divisionRole = divMember?.role_in_division || 'anggota';
            const eventMembers = Array.isArray(member.event_members)
              ? member.event_members
              : [];
            const waDigits = (member.whatsapp_number || '').replace(/\D/g, '');
            const isSelf = user?.id === member.id;

            return (
              <Card key={member.id} hoverable className="flex flex-col justify-between">
                <CardContent className="p-5 space-y-4">
                  {/* Header Avatar + Nama + Status */}
                  <div className="flex items-start justify-between gap-3">
                    <div className="flex items-start gap-3 min-w-0">
                      <Avatar name={member.name} src={member.avatar_url || ''} size="md" tone="black" />
                      <div className="min-w-0">
                        <Heading level={4} className="truncate">
                          {member.name}
                        </Heading>
                        <Text variant="mono" className="text-[11px] text-slate-500 truncate">
                          {member.email}
                        </Text>
                      </div>
                    </div>

                    <StatusDot
                      label={statusMeta.label}
                      tone={member.is_active ? 'success' : 'neutral'}
                    />
                  </div>

                  {/* Role Global + Kepanitiaan Acara */}
                  <div className="flex flex-wrap items-center gap-1.5">
                    <Badge
                      variant={member.global_role === 'super_admin' ? 'black' : 'primary'}
                      icon={<Shield className="size-2.5" />}
                    >
                      {roleMeta.label}
                    </Badge>

                    {eventMembers.map((em) => (
                      <Badge
                        key={em.id}
                        variant="neutral"
                        icon={<Calendar className="size-2.5 text-[#F97316]" />}
                      >
                        {formatEventMemberBadge(em)}
                      </Badge>
                    ))}
                  </div>

                  {/* Info Divisi & WhatsApp */}
                  <div className="pt-3 border-t border-slate-100 space-y-1.5 text-xs text-slate-600">
                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1.5 text-slate-500">
                        <Building2 className="size-3.5 text-[#0C8C5E]" />
                        <span>Divisi:</span>
                      </span>
                      <Text variant="mono" className="text-[11px] font-semibold text-slate-900">
                        {divisionSlug} ({divisionRole})
                      </Text>
                    </div>

                    <div className="flex items-center justify-between gap-2">
                      <span className="inline-flex items-center gap-1.5 text-slate-500">
                        <Phone className="size-3.5 text-[#F97316]" />
                        <span>WhatsApp:</span>
                      </span>
                      {waDigits ? (
                        <a
                          href={`https://wa.me/${waDigits}`}
                          target="_blank"
                          rel="noopener noreferrer"
                          className="font-mono text-[11px] font-semibold text-[#0C8C5E] hover:underline"
                        >
                          {member.whatsapp_number}
                        </a>
                      ) : (
                        <Text variant="mono" className="text-[11px] text-slate-400">
                          -
                        </Text>
                      )}
                    </div>
                  </div>
                </CardContent>

                {/* Tombol Aksi Kartu */}
                <CardFooter className="px-4 py-3 bg-slate-50 flex-wrap gap-2">
                  <Button
                    variant="white"
                    size="sm"
                    leftIcon={<Eye className="size-3.5" />}
                    onClick={() => setDetailMember(member)}
                    className="flex-1"
                  >
                    Detail
                  </Button>

                  {canManage && (
                    <>
                      <Button
                        variant="white"
                        size="sm"
                        leftIcon={<Edit3 className="size-3.5" />}
                        onClick={() => setFormModalState({ open: true, member })}
                        className="flex-1"
                      >
                        Edit
                      </Button>

                      <Button
                        variant={member.is_active ? 'secondary' : 'primary'}
                        size="sm"
                        loading={togglingId === member.id}
                        leftIcon={<Power className="size-3.5" />}
                        onClick={() => handleToggleActive(member)}
                      >
                        {member.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                      </Button>

                      {!isSelf && (
                        <IconButton
                          variant="danger"
                          size="sm"
                          icon={<Trash2 className="size-3.5" />}
                          label={`Hapus ${member.name}`}
                          onClick={() => setDeleteTarget(member)}
                        />
                      )}
                    </>
                  )}
                </CardFooter>
              </Card>
            );
          })}
        </div>
      ) : (
        /* TAMPILAN TABEL */
        <Table>
          <TableHead>
            <TableRow>
              <TableHeaderCell>Anggota</TableHeaderCell>
              <TableHeaderCell>Role Global &amp; Divisi</TableHeaderCell>
              <TableHeaderCell>Kepanitiaan Acara</TableHeaderCell>
              <TableHeaderCell>WhatsApp</TableHeaderCell>
              <TableHeaderCell>Status</TableHeaderCell>
              <TableHeaderCell className="text-right">Aksi</TableHeaderCell>
            </TableRow>
          </TableHead>
          <TableBody>
            {filteredMembers.map((member) => {
              const statusMeta = getAccountStatusMeta(member.is_active);
              const roleMeta = getGlobalRoleMeta(member.global_role);
              const divMember = member.division_members?.[0];
              const divisionSlug =
                divMember?.division?.slug || member.division?.slug || 'humas_media_kreatif';
              const divisionRole = divMember?.role_in_division || 'anggota';
              const eventMembers = Array.isArray(member.event_members)
                ? member.event_members
                : [];
              const isSelf = user?.id === member.id;

              return (
                <TableRow key={member.id}>
                  <TableCell>
                    <div className="flex items-center gap-2.5">
                      <Avatar name={member.name} size="sm" tone="black" />
                      <div>
                        <div className="font-bold text-slate-900">{member.name}</div>
                        <Text variant="mono" className="text-[11px] text-slate-500">
                          {member.email}
                        </Text>
                      </div>
                    </div>
                  </TableCell>

                  <TableCell>
                    <Badge variant={member.global_role === 'super_admin' ? 'black' : 'primary'}>
                      {roleMeta.label}
                    </Badge>
                    <Text variant="mono" className="text-[11px] text-slate-600 mt-1">
                      {divisionSlug} ({divisionRole})
                    </Text>
                  </TableCell>

                  <TableCell>
                    {eventMembers.length === 0 ? (
                      <span className="text-slate-400">-</span>
                    ) : (
                      <div className="flex flex-wrap gap-1">
                        {eventMembers.map((em) => (
                          <Badge key={em.id} variant="neutral">
                            {formatEventMemberBadge(em)}
                          </Badge>
                        ))}
                      </div>
                    )}
                  </TableCell>

                  <TableCell className="font-mono text-[11px] text-slate-700 whitespace-nowrap">
                    {member.whatsapp_number || '-'}
                  </TableCell>

                  <TableCell className="whitespace-nowrap">
                    <StatusDot
                      label={statusMeta.label}
                      tone={member.is_active ? 'success' : 'neutral'}
                    />
                  </TableCell>

                  <TableCell className="text-right whitespace-nowrap">
                    <div className="inline-flex items-center gap-1.5">
                      <Button variant="white" size="sm" onClick={() => setDetailMember(member)}>
                        Detail
                      </Button>
                      {canManage && (
                        <>
                          <Button
                            variant="white"
                            size="sm"
                            onClick={() => setFormModalState({ open: true, member })}
                          >
                            Edit
                          </Button>
                          <Button
                            variant={member.is_active ? 'secondary' : 'primary'}
                            size="sm"
                            loading={togglingId === member.id}
                            onClick={() => handleToggleActive(member)}
                          >
                            {member.is_active ? 'Nonaktifkan' : 'Aktifkan'}
                          </Button>
                          {!isSelf && (
                            <Button
                              variant="danger"
                              size="sm"
                              onClick={() => setDeleteTarget(member)}
                            >
                              Hapus
                            </Button>
                          )}
                        </>
                      )}
                    </div>
                  </TableCell>
                </TableRow>
              );
            })}
          </TableBody>
        </Table>
      )}

      {/* Modal Detail Anggota */}
      {detailMember && (
        <MemberDetailModal
          member={detailMember}
          onClose={() => setDetailMember(null)}
        />
      )}

      {/* Modal Tambah / Edit Anggota */}
      {formModalState.open && canManage && (
        <MemberFormModal
          key={formModalState.member?.id || 'new-member'}
          member={formModalState.member}
          divisions={divisions}
          events={events}
          onClose={() => setFormModalState({ open: false, member: null })}
          onSaved={handleSavedMember}
        />
      )}

      {/* Modal Konfirmasi Hapus Anggota */}
      <ConfirmDialog
        isOpen={Boolean(deleteTarget && canManage)}
        onClose={() => setDeleteTarget(null)}
        onConfirm={handleConfirmDelete}
        loading={deletingId === deleteTarget?.id}
        variant="danger"
        title={`Hapus Anggota "${deleteTarget?.name || ''}"?`}
        description={`Tindakan ini akan menghapus akun ${deleteTarget?.email || ''} beserta seluruh token sesi dan keanggotaan divisi/kepanitiaan secara permanen.`}
        confirmLabel="Hapus Permanen"
        cancelLabel="Batal"
      />
    </div>
  );
}
