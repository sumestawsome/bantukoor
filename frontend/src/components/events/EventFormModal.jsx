import { useMemo, useState } from 'react';
import {
  Check,
  FolderOpen,
  LayoutGrid,
  MessageSquare,
  Palette,
  Plus,
  Trash2,
  UserPlus,
  Users,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Checkbox,
  Divider,
  IconButton,
  Input,
  Modal,
  SearchInput,
  Select,
  Tabs,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';
import api from '../../lib/api';

const DEFAULT_PALETTE = ['#0C8C5E', '#F97316', '#F59E0B', '#1E293B'];

const EVENT_COMMITTEE_ROLES = [
  { value: 'ketua_panitia', label: 'Ketua Panitia' },
  { value: 'wakil_ketua', label: 'Wakil Ketua' },
  { value: 'sekretaris', label: 'Sekretaris' },
  { value: 'bendahara', label: 'Bendahara' },
  { value: 'koor_sie', label: 'Koordinator Sie' },
  { value: 'anggota_sie', label: 'Anggota Sie' },
];

const EVENT_COMMITTEE_ROLE_LABELS = EVENT_COMMITTEE_ROLES.reduce((acc, item) => {
  acc[item.value] = item.label;
  return acc;
}, {});

function getRoleBadgeVariant(role) {
  if (role === 'ketua_panitia') return 'primary';
  if (role === 'sekretaris' || role === 'wakil_ketua' || role === 'bendahara') {
    return 'secondary';
  }
  if (role === 'koor_sie') return 'black';
  return 'outline';
}

function buildInitialForm(event) {
  if (!event) {
    return {
      name: '',
      description: '',
      event_date: new Date().toISOString().slice(0, 10),
      status: 'persiapan',
      coordinator_id: '',
      secretary_id: '',
      member_ids: [],
      member_roles: {},
      whatsapp_group_id: '',
      whatsapp_group_name: '',
      color_palette: DEFAULT_PALETTE,
      visual_direction: '',
      supergraphic_notes: '',
      drive_folder_url: '',
      canva_template_url: '',
    };
  }

  const ds = event.design_system || event.designSystem;
  let colors = DEFAULT_PALETTE;
  if (ds?.colors && Array.isArray(ds.colors) && ds.colors.length > 0) {
    colors = ds.colors.map((c) => c.hex_code || c);
  }

  const driveLink = ds?.links?.find?.(
    (l) => l.category === 'drive_asset' || l.service_type === 'google_drive'
  );
  const canvaLink = ds?.links?.find?.((l) => l.service_type === 'canva');

  let memberIds = [];
  const memberRoles = {};
  if (event.members && Array.isArray(event.members)) {
    event.members.forEach((m) => {
      const uid = Number(m.id);
      if (!memberIds.includes(uid)) {
        memberIds.push(uid);
      }
      memberRoles[uid] = {
        role_in_event: m.pivot?.role_in_event || 'anggota_sie',
        sie_name: m.pivot?.sie_name || '',
      };
    });
  }
  if (event.coordinator_id) {
    const cid = Number(event.coordinator_id);
    if (!memberIds.includes(cid)) {
      memberIds.push(cid);
    }
    memberRoles[cid] = { role_in_event: 'ketua_panitia', sie_name: '' };
  }
  if (event.secretary_id) {
    const sid = Number(event.secretary_id);
    if (!memberIds.includes(sid)) {
      memberIds.push(sid);
    }
    memberRoles[sid] = { role_in_event: 'sekretaris', sie_name: '' };
  }

  return {
    name: event.name || '',
    description: event.description || '',
    event_date: event.event_date ? String(event.event_date).slice(0, 10) : '',
    status: event.status || 'persiapan',
    coordinator_id: event.coordinator_id ? String(event.coordinator_id) : '',
    secretary_id: event.secretary_id ? String(event.secretary_id) : '',
    member_ids: memberIds,
    member_roles: memberRoles,
    whatsapp_group_id: event.whatsapp_group_id || '',
    whatsapp_group_name: event.whatsapp_group_name || '',
    color_palette: colors,
    visual_direction: ds?.visual_direction || '',
    supergraphic_notes: ds?.supergraphic_notes || '',
    drive_folder_url: driveLink?.url || '',
    canva_template_url: canvaLink?.url || '',
  };
}

export default function EventFormModal({
  isOpen,
  onClose,
  onSaved,
  onMemberCreated,
  event = null,
  members = [],
}) {
  if (!isOpen) return null;

  return (
    <EventFormModalInner
      onClose={onClose}
      onSaved={onSaved}
      onMemberCreated={onMemberCreated}
      event={event}
      members={members}
    />
  );
}

function EventFormModalInner({ onClose, onSaved, onMemberCreated, event, members }) {
  const toast = useToast();
  const isEdit = Boolean(event?.id);

  const [loading, setLoading] = useState(false);
  const [errorMessage, setErrorMessage] = useState('');
  const [activeTab, setActiveTab] = useState('general');

  const [form, setForm] = useState(() => buildInitialForm(event));
  const [newColorInput, setNewColorInput] = useState('#000000');
  const [memberSearch, setMemberSearch] = useState('');

  // Opsi anggota dinamis + Quick-Add State
  const [createdMembers, setCreatedMembers] = useState([]);
  const [showQuickAdd, setShowQuickAdd] = useState(false);
  const [quickName, setQuickName] = useState('');
  const [quickWa, setQuickWa] = useState('');
  const [quickOrigin, setQuickOrigin] = useState('');
  const [quickRole, setQuickRole] = useState('anggota_sie');
  const [quickSieName, setQuickSieName] = useState('');
  const [quickError, setQuickError] = useState('');
  const [quickLoading, setQuickLoading] = useState(false);

  const memberOptions = useMemo(() => {
    const list = Array.isArray(members) ? [...members] : [];
    const existingIds = new Set(list.map((m) => Number(m.id)));
    createdMembers.forEach((m) => {
      if (!existingIds.has(Number(m.id))) {
        list.unshift(m);
        existingIds.add(Number(m.id));
      }
    });
    return list;
  }, [members, createdMembers]);

  const updateField = (field, value) => {
    setForm((prev) => {
      const next = { ...prev, [field]: value };
      const nextRoles = { ...(prev.member_roles || {}) };

      if (field === 'coordinator_id') {
        const oldCoord = prev.coordinator_id ? Number(prev.coordinator_id) : null;
        if (oldCoord && oldCoord !== Number(value) && nextRoles[oldCoord]?.role_in_event === 'ketua_panitia') {
          nextRoles[oldCoord] = { role_in_event: 'anggota_sie', sie_name: '' };
        }
        if (value) {
          const num = Number(value);
          if (!next.member_ids.includes(num)) {
            next.member_ids = [...next.member_ids, num];
          }
          nextRoles[num] = { role_in_event: 'ketua_panitia', sie_name: '' };
        }
        next.member_roles = nextRoles;
      }

      if (field === 'secretary_id') {
        const oldSec = prev.secretary_id ? Number(prev.secretary_id) : null;
        if (oldSec && oldSec !== Number(value) && nextRoles[oldSec]?.role_in_event === 'sekretaris') {
          nextRoles[oldSec] = { role_in_event: 'anggota_sie', sie_name: '' };
        }
        if (value) {
          const num = Number(value);
          if (!next.member_ids.includes(num)) {
            next.member_ids = [...next.member_ids, num];
          }
          nextRoles[num] = { role_in_event: 'sekretaris', sie_name: '' };
        }
        next.member_roles = nextRoles;
      }

      return next;
    });
  };

  const updateMemberRole = (memberId, roleInEvent) => {
    const numId = Number(memberId);
    setForm((prev) => {
      const current = prev.member_roles?.[numId] || { role_in_event: 'anggota_sie', sie_name: '' };
      const keepSie = roleInEvent === 'koor_sie' || roleInEvent === 'anggota_sie';
      return {
        ...prev,
        member_roles: {
          ...(prev.member_roles || {}),
          [numId]: {
            role_in_event: roleInEvent,
            sie_name: keepSie ? current.sie_name || '' : '',
          },
        },
      };
    });
  };

  const updateMemberSie = (memberId, sieName) => {
    const numId = Number(memberId);
    setForm((prev) => {
      const current = prev.member_roles?.[numId] || { role_in_event: 'anggota_sie', sie_name: '' };
      return {
        ...prev,
        member_roles: {
          ...(prev.member_roles || {}),
          [numId]: {
            ...current,
            sie_name: sieName,
          },
        },
      };
    });
  };

  const toggleMember = (memberId) => {
    const numId = Number(memberId);
    const coordId = Number(form.coordinator_id);
    const secId = Number(form.secretary_id);
    if (numId === coordId || numId === secId) return;

    setForm((prev) => {
      const exists = prev.member_ids.includes(numId);
      const nextIds = exists
        ? prev.member_ids.filter((id) => id !== numId)
        : [...prev.member_ids, numId];
      const nextRoles = { ...(prev.member_roles || {}) };
      if (!exists && !nextRoles[numId]) {
        nextRoles[numId] = { role_in_event: 'anggota_sie', sie_name: '' };
      }
      return { ...prev, member_ids: nextIds, member_roles: nextRoles };
    });
  };

  const handleSelectAllMembers = () => {
    const allIds = (memberOptions || []).map((m) => Number(m.id));
    setForm((prev) => {
      const nextRoles = { ...(prev.member_roles || {}) };
      allIds.forEach((uid) => {
        if (!nextRoles[uid]) {
          nextRoles[uid] = { role_in_event: 'anggota_sie', sie_name: '' };
        }
      });
      return { ...prev, member_ids: allIds, member_roles: nextRoles };
    });
  };

  const handleResetCoreMembers = () => {
    const core = [];
    if (form.coordinator_id) core.push(Number(form.coordinator_id));
    if (form.secretary_id) core.push(Number(form.secretary_id));
    setForm((prev) => ({ ...prev, member_ids: core }));
  };

  const handleSaveQuickMember = async (e) => {
    e.preventDefault();
    if (!quickName.trim()) {
      setQuickError('Nama lengkap anggota wajib diisi.');
      return;
    }
    if (!quickWa.trim()) {
      setQuickError('Nomor WhatsApp wajib diisi.');
      return;
    }

    setQuickLoading(true);
    setQuickError('');

    try {
      const res = await api.post('/events/quick-member', {
        name: quickName.trim(),
        whatsapp_number: quickWa.trim(),
        origin: quickOrigin.trim() || null,
      });

      if (res?.data?.success) {
        const newMember = res.data.data;
        const newId = Number(newMember.id);
        const keepSie = quickRole === 'koor_sie' || quickRole === 'anggota_sie';

        setCreatedMembers((prev) => {
          if (prev.some((m) => Number(m.id) === newId)) return prev;
          return [newMember, ...prev];
        });

        setForm((prev) => {
          const nextIds = prev.member_ids.includes(newId)
            ? prev.member_ids
            : [newId, ...prev.member_ids];
          return {
            ...prev,
            member_ids: nextIds,
            member_roles: {
              ...(prev.member_roles || {}),
              [newId]: {
                role_in_event: quickRole,
                sie_name: keepSie ? quickSieName.trim() : '',
              },
            },
          };
        });

        onMemberCreated?.(newMember);
        toast.success(`${newMember.name} berhasil ditambahkan dan dimasukkan ke panitia.`);
        setQuickName('');
        setQuickWa('');
        setQuickOrigin('');
        setQuickRole('anggota_sie');
        setQuickSieName('');
        setShowQuickAdd(false);
      } else {
        setQuickError(res?.data?.message || 'Gagal menambahkan anggota.');
      }
    } catch (err) {
      setQuickError(
        err.response?.data?.message || 'Terjadi kesalahan saat menambahkan anggota.'
      );
    } finally {
      setQuickLoading(false);
    }
  };

  const filteredMembers = useMemo(() => {
    if (!memberOptions || !Array.isArray(memberOptions)) return [];
    if (!memberSearch.trim()) return memberOptions;
    const q = memberSearch.toLowerCase();
    return memberOptions.filter(
      (m) =>
        (m.name || '').toLowerCase().includes(q) ||
        (m.nickname || '').toLowerCase().includes(q) ||
        (m.email || '').toLowerCase().includes(q) ||
        (m.whatsapp_number || '').includes(q) ||
        (m.phone || '').includes(q)
    );
  }, [memberOptions, memberSearch]);

  const handleAddColor = () => {
    const clean = newColorInput.trim();
    if (!clean) return;
    const hex = clean.startsWith('#') ? clean : `#${clean}`;
    if (!form.color_palette.includes(hex)) {
      updateField('color_palette', [...form.color_palette, hex]);
    }
  };

  const handleRemoveColor = (indexToRemove) => {
    updateField(
      'color_palette',
      form.color_palette.filter((_, idx) => idx !== indexToRemove)
    );
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (!form.name.trim()) {
      setErrorMessage('Nama acara wajib diisi.');
      return;
    }
    if (!form.event_date) {
      setErrorMessage('Tanggal acara wajib diisi.');
      return;
    }

    setLoading(true);
    setErrorMessage('');

    const structuredMembers = form.member_ids.map((uid) => {
      const numId = Number(uid);
      if (form.coordinator_id && numId === Number(form.coordinator_id)) {
        return { user_id: numId, role_in_event: 'ketua_panitia', sie_name: null };
      }
      if (form.secretary_id && numId === Number(form.secretary_id)) {
        return { user_id: numId, role_in_event: 'sekretaris', sie_name: null };
      }
      const meta = form.member_roles?.[numId] || {};
      const role = meta.role_in_event || 'anggota_sie';
      const keepSie = role === 'koor_sie' || role === 'anggota_sie';
      return {
        user_id: numId,
        role_in_event: role,
        sie_name: keepSie ? (meta.sie_name || '').trim() || null : null,
      };
    });

    const payload = {
      name: form.name.trim(),
      description: form.description.trim() || null,
      event_date: form.event_date,
      status: form.status,
      coordinator_id: form.coordinator_id ? Number(form.coordinator_id) : null,
      secretary_id: form.secretary_id ? Number(form.secretary_id) : null,
      member_ids: form.member_ids,
      members: structuredMembers,
      whatsapp_group_id: form.whatsapp_group_id.trim() || null,
      whatsapp_group_name: form.whatsapp_group_name.trim() || null,
      color_palette: form.color_palette,
      visual_direction: form.visual_direction.trim() || null,
      supergraphic_notes: form.supergraphic_notes.trim() || null,
      drive_folder_url: form.drive_folder_url.trim() || null,
      canva_template_url: form.canva_template_url.trim() || null,
    };

    try {
      const res = isEdit
        ? await api.put(`/events/${event.id}`, payload)
        : await api.post('/events', payload);

      if (res?.data?.success) {
        toast.success(
          isEdit
            ? 'Data acara & Design Kit berhasil diperbarui!'
            : 'Acara kepanitiaan baru berhasil dibuat!'
        );
        onSaved?.(res.data.data);
        onClose();
      } else {
        setErrorMessage(res?.data?.message || 'Gagal menyimpan data acara.');
      }
    } catch (err) {
      const msg = err.response?.data?.message || 'Terjadi kesalahan saat menyimpan acara.';
      setErrorMessage(msg);
      toast.error(msg);
    } finally {
      setLoading(false);
    }
  };

  const memberSelectOptions = memberOptions.map((m) => ({
    value: String(m.id),
    label: `${m.name}${m.whatsapp_number ? ` (${m.whatsapp_number})` : ''}`,
  }));

  const tabItems = [
    { key: 'general', label: 'Informasi Acara', icon: <LayoutGrid className="size-3.5" /> },
    {
      key: 'members',
      label: 'Anggota Panitia',
      badge: form.member_ids.length,
      icon: <Users className="size-3.5" />,
    },
    {
      key: 'whatsapp',
      label: 'Grup WhatsApp',
      badge: form.whatsapp_group_id ? 'Terhubung' : 'Kosong',
      icon: <MessageSquare className="size-3.5" />,
    },
    { key: 'design_kit', label: 'Design Kit', icon: <Palette className="size-3.5" /> },
  ];

  const stepLabel =
    activeTab === 'general'
      ? 'Langkah 1/4: Informasi Umum'
      : activeTab === 'members'
      ? 'Langkah 2/4: Anggota Panitia'
      : activeTab === 'whatsapp'
      ? 'Langkah 3/4: WhatsApp Gateway'
      : 'Langkah 4/4: Design Kit & Assets';

  return (
    <Modal
      isOpen={true}
      onClose={onClose}
      size="lg"
      subtitle={isEdit ? 'EDIT ACARA & DESIGN KIT' : 'TAMBAH ACARA KEPANITIAAN BARU'}
      title={form.name || (isEdit ? 'Sunting Data Acara' : 'Acara Baru')}
      footer={
        <div className="w-full flex items-center justify-between gap-3">
          <Text variant="mono" className="text-[11px] text-slate-500">
            {stepLabel}
          </Text>
          <div className="flex items-center gap-2">
            <Button variant="white" size="sm" onClick={onClose} disabled={loading}>
              Batal
            </Button>
            <Button
              type="submit"
              form="event-form-modal-form"
              variant="primary"
              size="sm"
              loading={loading}
              leftIcon={<Check className="size-3.5" />}
            >
              {isEdit ? 'Simpan Perubahan' : 'Buat Acara Baru'}
            </Button>
          </div>
        </div>
      }
    >
      <div className="space-y-5">
        <Tabs tabs={tabItems} activeTab={activeTab} onChange={setActiveTab} />

        {errorMessage && (
          <Alert variant="danger" title="Validasi Gagal">
            {errorMessage}
          </Alert>
        )}

        <form id="event-form-modal-form" onSubmit={handleSubmit} className="space-y-5">
          {/* TAB 1: INFORMASI ACARA */}
          {activeTab === 'general' && (
            <div className="space-y-4">
              <Input
                label="Nama Acara Kepanitiaan"
                required
                value={form.name}
                onChange={(e) => updateField('name', e.target.value)}
                placeholder="Contoh: Forkom Goes To School (FGS) 2026"
              />

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <Input
                  label="Tanggal Pelaksanaan"
                  type="date"
                  required
                  value={form.event_date}
                  onChange={(e) => updateField('event_date', e.target.value)}
                  className="font-mono"
                />

                <Select
                  label="Status Acara"
                  value={form.status}
                  onChange={(e) => updateField('status', e.target.value)}
                  options={[
                    { value: 'persiapan', label: 'Persiapan (Pra-Acara)' },
                    { value: 'berlangsung', label: 'Berlangsung (Hari-H)' },
                    { value: 'selesai', label: 'Selesai (Pasca-Acara)' },
                    { value: 'dibatalkan', label: 'Dibatalkan' },
                  ]}
                />
              </div>

              <div className="grid grid-cols-1 md:grid-cols-2 gap-4">
                <Select
                  label="Koordinator Acara (Ketua Panitia)"
                  placeholder="-- Pilih Anggota Koordinator --"
                  value={form.coordinator_id}
                  onChange={(e) => updateField('coordinator_id', e.target.value)}
                  options={memberSelectOptions}
                />

                <Select
                  label="Sekretaris Acara"
                  placeholder="-- Pilih Anggota Sekretaris --"
                  value={form.secretary_id}
                  onChange={(e) => updateField('secretary_id', e.target.value)}
                  options={memberSelectOptions}
                />
              </div>

              <Textarea
                label="Deskripsi & Tujuan Acara"
                rows={3}
                value={form.description}
                onChange={(e) => updateField('description', e.target.value)}
                placeholder="Ringkasan konsep acara, target peserta, dan tema kegiatan..."
              />
            </div>
          )}

          {/* TAB 2: ANGGOTA PANITIA */}
          {activeTab === 'members' && (
            <div className="space-y-4">
              <div className="p-3 bg-slate-50 border border-slate-200 flex flex-col md:flex-row md:items-center justify-between gap-2 text-xs">
                <div>
                  <span className="font-bold text-slate-800">
                    {form.member_ids.length} dari {memberOptions.length} anggota terpilih
                  </span>
                  <Text variant="muted" className="text-[11px] mt-0.5">
                    Anggota panitia akan diprioritaskan di daftar PIC tugas acara ini.
                  </Text>
                </div>
                <div className="flex items-center gap-2">
                  <Button variant="white" size="sm" onClick={handleSelectAllMembers}>
                    Pilih Semua
                  </Button>
                  <Button variant="white" size="sm" onClick={handleResetCoreMembers}>
                    Hanya Inti
                  </Button>
                </div>
              </div>

              {/* Baris Pencarian & Tombol Quick-Add */}
              <div className="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <SearchInput
                  value={memberSearch}
                  onChange={setMemberSearch}
                  placeholder="Cari nama, panggilan, atau nomor HP..."
                  className="flex-1"
                />

                <Button
                  variant="black"
                  size="md"
                  leftIcon={<UserPlus className="size-3.5" />}
                  onClick={() => setShowQuickAdd((prev) => !prev)}
                >
                  {showQuickAdd
                    ? 'Tutup Form Anggota'
                    : 'Tambah Anggota (Oprec / Divisi Lain)'}
                </Button>
              </div>

              {/* Form Quick-Add Inline */}
              {showQuickAdd && (
                <div className="p-4 bg-amber-50/70 border-2 border-slate-900 space-y-3">
                  <div className="flex items-center justify-between border-b border-slate-300 pb-2">
                    <Text variant="label" className="text-slate-900 flex items-center gap-1.5">
                      <UserPlus className="size-4 text-[#0C8C5E]" />
                      <span>Tambah Anggota Baru (Oprec / Lintas Divisi)</span>
                    </Text>
                  </div>

                  {quickError && (
                    <Alert variant="danger" title="Gagal Tambah Anggota">
                      {quickError}
                    </Alert>
                  )}

                  <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <Input
                      label="Nama Lengkap Anggota"
                      required
                      value={quickName}
                      onChange={(e) => setQuickName(e.target.value)}
                      placeholder="Contoh: Kadek Dwi Pratama"
                    />
                    <Input
                      label="Nomor WhatsApp"
                      required
                      value={quickWa}
                      onChange={(e) => setQuickWa(e.target.value)}
                      placeholder="Contoh: 08573711xxxx"
                      className="font-mono tabular-nums"
                    />
                    <Input
                      label="Keterangan Asal (Opsional)"
                      value={quickOrigin}
                      onChange={(e) => setQuickOrigin(e.target.value)}
                      placeholder="Panitia Oprec / Divisi Acara"
                    />
                  </div>

                  <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <Select
                      label="Jabatan Kepanitiaan"
                      value={quickRole}
                      onChange={(e) => setQuickRole(e.target.value)}
                      options={EVENT_COMMITTEE_ROLES}
                    />
                    {(quickRole === 'koor_sie' || quickRole === 'anggota_sie') && (
                      <Input
                        label="Nama Sie (Opsional)"
                        value={quickSieName}
                        onChange={(e) => setQuickSieName(e.target.value)}
                        placeholder="Contoh: Sie PDD, Sie Acara, Sie Konsumsi"
                      />
                    )}
                  </div>

                  <div className="flex items-center justify-end gap-2 pt-1">
                    <Button
                      variant="white"
                      size="sm"
                      onClick={() => setShowQuickAdd(false)}
                      disabled={quickLoading}
                    >
                      Batal
                    </Button>
                    <Button
                      variant="primary"
                      size="sm"
                      loading={quickLoading}
                      leftIcon={<Check className="size-3.5" />}
                      onClick={handleSaveQuickMember}
                    >
                      Simpan &amp; Masukkan ke Panitia
                    </Button>
                  </div>
                </div>
              )}

              {/* Daftar Checkbox Anggota */}
              <div className="border border-slate-200 divide-y divide-slate-100 max-h-72 overflow-y-auto">
                {filteredMembers.length === 0 ? (
                  <div className="p-6 text-center text-xs text-slate-400">
                    Tidak ada anggota yang cocok dengan pencarian.
                  </div>
                ) : (
                  filteredMembers.map((m) => {
                    const isCoord = Number(form.coordinator_id) === Number(m.id);
                    const isSec = Number(form.secretary_id) === Number(m.id);
                    const isCore = isCoord || isSec;
                    const isChecked = isCore || form.member_ids.includes(Number(m.id));
                    const waVal = m.whatsapp_number || m.phone;
                    const roleMeta = form.member_roles?.[Number(m.id)] || {};
                    const currentRole = isCoord
                      ? 'ketua_panitia'
                      : isSec
                      ? 'sekretaris'
                      : roleMeta.role_in_event || 'anggota_sie';
                    const currentSie = roleMeta.sie_name || '';
                    const isSieRole = currentRole === 'koor_sie' || currentRole === 'anggota_sie';
                    const roleLabel =
                      EVENT_COMMITTEE_ROLE_LABELS[currentRole] || 'Anggota Sie';

                    return (
                      <div
                        key={m.id}
                        className={`p-3 transition-colors space-y-2.5 ${
                          isCore ? 'bg-amber-50/40' : 'hover:bg-slate-50'
                        }`}
                      >
                        <div
                          onClick={() => !isCore && toggleMember(m.id)}
                          className={`flex items-center justify-between gap-3 ${
                            isCore ? 'cursor-default' : 'cursor-pointer'
                          }`}
                        >
                          <div className="flex items-center gap-3 min-w-0">
                            <Checkbox
                              checked={isChecked}
                              disabled={isCore}
                              onChange={() => toggleMember(m.id)}
                            />
                            <div className="min-w-0">
                              <div className="flex flex-wrap items-center gap-2">
                                <span className="text-xs font-bold text-slate-900">{m.name}</span>
                                {m.nickname && (
                                  <Text variant="mono" className="text-[10px] text-slate-500">
                                    ({m.nickname})
                                  </Text>
                                )}
                                {isChecked && (
                                  <Badge
                                    variant={getRoleBadgeVariant(currentRole)}
                                    className="rounded-none"
                                  >
                                    {roleLabel}
                                    {isSieRole && currentSie ? ` — ${currentSie}` : ''}
                                  </Badge>
                                )}
                              </div>
                              <Text variant="mono" className="text-[11px] tabular-nums mt-0.5">
                                {waVal ? (
                                  <span className="text-slate-700">WA: {waVal}</span>
                                ) : (
                                  <span className="text-slate-400 italic">Nomor WA belum diatur</span>
                                )}
                              </Text>
                            </div>
                          </div>

                          <Badge
                            variant={isChecked ? 'primary' : 'neutral'}
                            className="rounded-none shrink-0"
                          >
                            {isChecked ? 'Terpilih' : 'Belum'}
                          </Badge>
                        </div>

                        {isChecked && (
                          <div
                            onClick={(e) => e.stopPropagation()}
                            className="pl-7 pt-2 border-t border-slate-200 grid grid-cols-1 sm:grid-cols-2 gap-2.5"
                          >
                            <Select
                              label="Jabatan Panitia"
                              value={currentRole}
                              disabled={isCore}
                              onChange={(e) => updateMemberRole(m.id, e.target.value)}
                              options={EVENT_COMMITTEE_ROLES}
                            />
                            {isSieRole && (
                              <Input
                                label="Nama Sie (Opsional)"
                                value={currentSie}
                                onChange={(e) => updateMemberSie(m.id, e.target.value)}
                                placeholder="Contoh: Sie PDD, Sie Acara, Sie Perlengkapan"
                              />
                            )}
                          </div>
                        )}
                      </div>
                    );
                  })
                )}
              </div>
            </div>
          )}

          {/* TAB 3: WHATSAPP GATEWAY */}
          {activeTab === 'whatsapp' && (
            <div className="space-y-4">
              <Alert variant="info" title="Routing Grup WhatsApp Acara">
                ID Grup WhatsApp digunakan oleh <strong>Reminder Engine</strong> saat mode Production
                aktif untuk mengirimkan notifikasi rekap tugas (H-7 s.d. Overdue) dan pengingat
                mendesak secara otomatis.
              </Alert>

              <Input
                label="ID Grup WhatsApp Acara (Production)"
                value={form.whatsapp_group_id}
                onChange={(e) => updateField('whatsapp_group_id', e.target.value)}
                placeholder="Contoh: 120363024859654321@g.us"
                className="font-mono"
                hint="Format ID Grup WhatsApp berakhiran @g.us."
              />

              <Input
                label="Nama Label Grup WhatsApp"
                value={form.whatsapp_group_name}
                onChange={(e) => updateField('whatsapp_group_name', e.target.value)}
                placeholder="Contoh: Panitia FGS 2026 (Official)"
              />
            </div>
          )}

          {/* TAB 4: DESIGN KIT & MASTER DRIVE */}
          {activeTab === 'design_kit' && (
            <div className="space-y-4">
              <div>
                <Text variant="label" className="mb-2">
                  Palet Warna Resmi Acara
                </Text>
                <div className="flex flex-wrap items-center gap-2 mb-3">
                  {form.color_palette.map((hex, idx) => (
                    <div
                      key={idx}
                      className="flex items-center gap-1.5 pl-2 pr-1 py-1 bg-slate-100 border border-slate-300 text-xs font-mono"
                    >
                      <span
                        className="size-4 shrink-0 border border-slate-400"
                        style={{ backgroundColor: hex }}
                      />
                      <span>{hex}</span>
                      <IconButton
                        variant="danger"
                        size="sm"
                        icon={<Trash2 className="size-3" />}
                        label="Hapus warna"
                        onClick={() => handleRemoveColor(idx)}
                        className="size-6 border-0"
                      />
                    </div>
                  ))}
                </div>

                <div className="flex items-center gap-2">
                  <input
                    type="color"
                    value={newColorInput}
                    onChange={(e) => setNewColorInput(e.target.value)}
                    className="size-10 p-0 border border-slate-300 cursor-pointer shrink-0"
                  />
                  <Input
                    value={newColorInput}
                    onChange={(e) => setNewColorInput(e.target.value)}
                    placeholder="#0C8C5E"
                    wrapperClassName="w-32"
                    className="font-mono uppercase"
                  />
                  <Button
                    variant="black"
                    size="md"
                    leftIcon={<Plus className="size-3.5" />}
                    onClick={handleAddColor}
                  >
                    Tambah Warna
                  </Button>
                </div>
              </div>

              <Divider />

              <Textarea
                label="Arahan Visual & Mood Desain"
                rows={2}
                value={form.visual_direction}
                onChange={(e) => updateField('visual_direction', e.target.value)}
                placeholder="Contoh: Modern, Clean, Elegan, Dominan Forest Green & Oranye..."
              />

              <Input
                label="Catatan Supergrafis / Pattern"
                value={form.supergraphic_notes}
                onChange={(e) => updateField('supergraphic_notes', e.target.value)}
                placeholder="Contoh: Menggunakan elemen garis sudut tajam dan aksen oranye"
              />

              <Input
                label="Tautan Master Google Drive Acara"
                type="url"
                value={form.drive_folder_url}
                onChange={(e) => updateField('drive_folder_url', e.target.value)}
                placeholder="https://drive.google.com/drive/folders/..."
                leftIcon={<FolderOpen className="size-4" />}
                className="font-mono"
              />

              <Input
                label="Tautan Template Canva Acara"
                type="url"
                value={form.canva_template_url}
                onChange={(e) => updateField('canva_template_url', e.target.value)}
                placeholder="https://www.canva.com/design/..."
                className="font-mono"
              />
            </div>
          )}
        </form>
      </div>
    </Modal>
  );
}
