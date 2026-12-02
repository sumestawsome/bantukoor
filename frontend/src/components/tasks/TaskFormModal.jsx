import { useEffect, useMemo, useState } from 'react';
import {
  Archive,
  CalendarClock,
  ExternalLink,
  FileText,
  FolderOpen,
  Loader2,
  Palette,
  Send,
  Sparkles,
  UserCheck,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Checkbox,
  ColorSwatch,
  Input,
  Modal,
  Select,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';
import api from '../../lib/api';
import {
  detectTaskCategoryFromTitle,
  EVENT_ROLE_LABELS,
  TASK_CATEGORY_OPTIONS,
  TASK_PRIORITY_OPTIONS,
  TASK_STATUS_OPTIONS,
} from '../../lib/statusStyles';

function toDateTimeLocalValue(value) {
  if (!value) return '';
  const str = String(value);
  if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(str)) {
    return str.slice(0, 16);
  }
  const date = new Date(str);
  if (Number.isNaN(date.getTime())) return '';
  const pad = (n) => String(n).padStart(2, '0');
  return `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}T${pad(date.getHours())}:${pad(date.getMinutes())}`;
}

function joinLines(arr) {
  if (!Array.isArray(arr)) return '';
  return arr.filter(Boolean).join('\n');
}

function splitLines(text) {
  return String(text || '')
    .split(/\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean);
}

function splitComma(text) {
  return String(text || '')
    .split(/[\r\n,]+/)
    .map((item) => item.trim())
    .filter(Boolean);
}

function extractDesignKitSummary(type, eventId, divisionId, events, divisions) {
  const selectedEvent =
    type === 'acara' && eventId
      ? events.find((ev) => String(ev.id) === String(eventId))
      : null;
  const selectedDivision = divisionId
    ? divisions.find((div) => String(div.id) === String(divisionId))
    : null;

  const ds =
    selectedEvent?.design_system ||
    selectedDivision?.design_system ||
    null;

  if (!ds) return null;

  const sourceLabel = selectedEvent?.design_system
    ? `Design Kit ${selectedEvent.name}`
    : `Design Kit Divisi ${selectedDivision?.name || ''}`;

  const colors = Array.isArray(ds.colors)
    ? ds.colors.map((c) => c.hex_code).filter(Boolean)
    : [];

  const visualDirection = [
    ds.visual_direction || '',
    ds.supergraphic_notes ? `Supergrafis: ${ds.supergraphic_notes}` : '',
  ]
    .filter(Boolean)
    .join('\n');

  const driveLinks = Array.isArray(ds.links)
    ? ds.links
      .filter((l) => l.category === 'drive_asset' || l.category === 'archive_drive')
      .map((l) => l.url)
      .filter(Boolean)
    : [];

  return {
    sourceLabel,
    colors,
    visualDirection,
    driveLinks,
  };
}

function buildInitialForm(task, events = [], divisions = []) {
  const defaultDivisionId =
    task?.division_id ||
    divisions.find((d) => d.slug === 'humas_media_kreatif')?.id ||
    divisions[0]?.id ||
    '';

  const defaultEventId = task?.event_id || events[0]?.id || '';
  const initialType = task?.type || (defaultEventId ? 'acara' : 'divisi');
  const initialCategory = task?.category || task?.category_key || '';
  const initialSubcategory = task?.subcategory || task?.subcategory_key || '';
  const primaryPicId =
    task?.pic_id || task?.pics?.[0]?.id || task?.pics?.[0]?.user_id || '';

  let initialCoordinatorId = task?.coordinator_id ? String(task.coordinator_id) : '';
  if (!initialCoordinatorId) {
    if (initialType === 'acara' && defaultEventId) {
      const ev = events.find((e) => String(e.id) === String(defaultEventId));
      if (ev?.coordinator_id) {
        initialCoordinatorId = String(ev.coordinator_id);
      }
    } else if (defaultDivisionId) {
      const div = divisions.find((d) => String(d.id) === String(defaultDivisionId));
      if (div?.coordinator_id) {
        initialCoordinatorId = String(div.coordinator_id);
      }
    }
  }

  return {
    name: task?.name || '',
    type: initialType,
    event_id: initialType === 'acara' && defaultEventId ? String(defaultEventId) : '',
    division_id: defaultDivisionId ? String(defaultDivisionId) : '',
    pic_id: primaryPicId ? String(primaryPicId) : '',
    coordinator_id: initialCoordinatorId,
    deadline: toDateTimeLocalValue(task?.deadline),
    status: task?.status || 'belum_dimulai',
    priority: task?.priority || 'sedang',
    description: task?.description || '',
    copywriting: task?.copywriting || '',
    redaction_links_text: joinLines(task?.redaction_links),
    design_ref_links_text: joinLines(task?.design_ref_links),
    drive_ref_links_text: joinLines(task?.drive_ref_links),
    color_palette_text: Array.isArray(task?.color_palette)
      ? task.color_palette.join(', ')
      : '',
    visual_direction:
      task?.visual_direction || task?.visual_direction_override || '',
    category: initialCategory,
    subcategory: initialSubcategory,
    broadcast_wa: false,
  };
}

function formatPicOptionLabel(member) {
  if (member.is_event_member) {
    const roleLabel =
      member.sie_name ||
      EVENT_ROLE_LABELS[member.role_in_event] ||
      member.role_in_event ||
      'Panitia';
    return `${member.name} [Panitia: ${roleLabel}]`;
  }
  return member.name;
}

export default function TaskFormModal({
  task,
  events = [],
  divisions = [],
  onClose,
  onSaved,
}) {
  const toast = useToast();
  const isEdit = Boolean(task);
  const [form, setForm] = useState(() => buildInitialForm(task, events, divisions));
  const [picState, setPicState] = useState({
    queryKey: null,
    members: [],
    loading: true,
  });
  const [detectMessage, setDetectMessage] = useState(null);
  const [fieldErrors, setFieldErrors] = useState({});
  const [errorMessage, setErrorMessage] = useState(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const [recommendedRef, setRecommendedRef] = useState(null);
  const [isSearchingRef, setIsSearchingRef] = useState(false);
  const [refAppliedNotice, setRefAppliedNotice] = useState(null);

  useEffect(() => {
    const title = form.name.trim();
    const description = form.description ? form.description.trim() : '';

    const timer = setTimeout(async () => {
      if (title.length < 3) {
        setRecommendedRef(null);
        return;
      }

      setIsSearchingRef(true);
      try {
        const params = { query: title, limit: 1 };
        if (description) params.description = description;
        if (form.category) params.category = form.category;

        const res = await api.get('/references/recommend', { params });
        const list = res.data?.data || [];
        setRecommendedRef(list.length > 0 ? list[0] : null);
      } catch {
        // silent
      } finally {
        setIsSearchingRef(false);
      }
    }, 1000);

    return () => clearTimeout(timer);
  }, [form.name, form.description, form.category]);

  const handleApplyReference = () => {
    if (!recommendedRef) return;
    const ref = recommendedRef;

    setForm((prev) => {
      const existingDriveLines = splitLines(prev.drive_ref_links_text);
      const nextDriveUrls = [...existingDriveLines];
      if (ref.drive_url && !nextDriveUrls.includes(ref.drive_url)) {
        nextDriveUrls.unshift(ref.drive_url);
      }
      if (ref.specific_file_url && !nextDriveUrls.includes(ref.specific_file_url)) {
        nextDriveUrls.push(ref.specific_file_url);
      }

      const nextPaletteText =
        Array.isArray(ref.color_palette) && ref.color_palette.length > 0
          ? ref.color_palette.join(', ')
          : prev.color_palette_text;

      const nextVisualDirection = ref.style_notes?.trim()
        ? ref.style_notes
        : prev.visual_direction;

      const detectedFromRef = detectTaskCategoryFromTitle(ref.title || prev.name);
      const nextCategory = ref.category || prev.category || detectedFromRef.category;
      const nextSubcategory =
        ref.subcategory || prev.subcategory || detectedFromRef.subcategory;

      return {
        ...prev,
        reference_id: ref.id,
        drive_ref_links_text: nextDriveUrls.join('\n'),
        color_palette_text: nextPaletteText,
        visual_direction: nextVisualDirection,
        category: nextCategory,
        subcategory: nextSubcategory,
      };
    });

    const msg = `Referensi "${ref.title}" berhasil diterapkan.`;
    setRefAppliedNotice(msg);
    toast.success(msg);
    setTimeout(() => setRefAppliedNotice(null), 4000);
  };

  const activeEventQuery =
    form.type === 'acara' && form.event_id ? String(form.event_id) : 'none';

  useEffect(() => {
    let cancelled = false;
    const params = { active_only: 1 };
    if (activeEventQuery !== 'none') {
      params.event_id = activeEventQuery;
    }

    api
      .get('/members', { params })
      .then((res) => {
        if (cancelled) return;
        const list = Array.isArray(res?.data?.data) ? res.data.data : [];
        setPicState({
          queryKey: activeEventQuery,
          members: list,
          loading: false,
        });
      })
      .catch(() => {
        if (cancelled) return;
        setPicState({
          queryKey: activeEventQuery,
          members: [],
          loading: false,
        });
      });

    return () => {
      cancelled = true;
    };
  }, [activeEventQuery]);

  const memberOptions = picState.members;
  const isLoadingMembers = picState.queryKey !== activeEventQuery || picState.loading;

  const sortedMemberOptions = useMemo(() => {
    if (!memberOptions || memberOptions.length === 0) return [];
    if (form.type !== 'acara' || !form.event_id) return memberOptions;

    const currentEv = events.find((e) => String(e.id) === String(form.event_id));
    const eventMemberIds = new Set(
      (currentEv?.members || []).map((m) => Number(m.id))
    );
    if (currentEv?.coordinator_id) eventMemberIds.add(Number(currentEv.coordinator_id));
    if (currentEv?.secretary_id) eventMemberIds.add(Number(currentEv.secretary_id));

    const panitiaList = [];
    const otherList = [];

    for (const m of memberOptions) {
      if (m.is_event_member || eventMemberIds.has(Number(m.id))) {
        panitiaList.push({ ...m, is_event_member: true });
      } else {
        otherList.push(m);
      }
    }

    return [...panitiaList, ...otherList];
  }, [memberOptions, form.type, form.event_id, events]);

  const inheritedKit = extractDesignKitSummary(
    form.type,
    form.event_id,
    form.division_id,
    events,
    divisions
  );

  const selectedCategoryObj =
    TASK_CATEGORY_OPTIONS.find((cat) => cat.value === form.category) || null;
  const availableSubcategories = selectedCategoryObj?.subcategories || [];

  const handleFieldChange = (name, value) => {
    setForm((prev) => {
      const next = { ...prev, [name]: value };
      if (name === 'event_id') {
        const ev = events.find((e) => String(e.id) === String(value));
        if (ev?.coordinator_id) {
          next.coordinator_id = String(ev.coordinator_id);
        }
      }
      if (name === 'type' && value === 'acara') {
        const evId = next.event_id || (events[0]?.id ? String(events[0].id) : '');
        if (evId) {
          next.event_id = evId;
          const ev = events.find((e) => String(e.id) === String(evId));
          if (ev?.coordinator_id) {
            next.coordinator_id = String(ev.coordinator_id);
          }
        }
      }
      if (name === 'type' && value === 'divisi') {
        const divId = next.division_id || (divisions[0]?.id ? String(divisions[0].id) : '');
        if (divId) {
          next.division_id = divId;
          const div = divisions.find((d) => String(d.id) === String(divId));
          if (div?.coordinator_id) {
            next.coordinator_id = String(div.coordinator_id);
          }
        }
      }
      if (name === 'division_id' && next.type === 'divisi') {
        const div = divisions.find((d) => String(d.id) === String(value));
        if (div?.coordinator_id) {
          next.coordinator_id = String(div.coordinator_id);
        }
      }
      if (name === 'category') {
        const catObj = TASK_CATEGORY_OPTIONS.find((c) => c.value === value);
        if (!catObj) {
          next.subcategory = '';
        } else if (!catObj.subcategories.includes(prev.subcategory)) {
          next.subcategory = catObj.subcategories[0] || '';
        }
      }
      return next;
    });

    if (fieldErrors[name]) {
      setFieldErrors((prev) => {
        const next = { ...prev };
        delete next[name];
        return next;
      });
    }
  };

  const handleDetectCategory = () => {
    const result = detectTaskCategoryFromTitle(form.name);
    setForm((prev) => ({
      ...prev,
      category: result.category,
      subcategory: result.subcategory,
    }));
    setDetectMessage(
      result.matched
        ? `Terdeteksi otomatis: ${result.category} / ${result.subcategory}`
        : `Kata kunci spesifik tidak ditemukan, memakai default: ${result.category} / ${result.subcategory}`
    );
  };

  const handleApplyInheritedKit = () => {
    if (!inheritedKit) return;
    setForm((prev) => ({
      ...prev,
      color_palette_text:
        prev.color_palette_text.trim() || inheritedKit.colors.join(', '),
      visual_direction:
        prev.visual_direction.trim() || inheritedKit.visualDirection,
      drive_ref_links_text:
        prev.drive_ref_links_text.trim() || inheritedKit.driveLinks.join('\n'),
    }));
    toast.info(`Design Kit ${inheritedKit.sourceLabel} diterapkan.`);
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setErrorMessage(null);
    setFieldErrors({});

    const payload = {
      name: form.name.trim(),
      type: form.type,
      event_id: form.type === 'acara' && form.event_id ? Number(form.event_id) : null,
      division_id: form.division_id ? Number(form.division_id) : null,
      pic_id: form.pic_id ? Number(form.pic_id) : null,
      pic_ids: form.pic_id ? [Number(form.pic_id)] : [],
      coordinator_id: form.coordinator_id ? Number(form.coordinator_id) : null,
      deadline: form.deadline ? form.deadline : null,
      status: form.status,
      priority: form.priority,
      description: form.description.trim() || null,
      copywriting: form.copywriting.trim() || null,
      redaction_links: splitLines(form.redaction_links_text),
      design_ref_links: splitLines(form.design_ref_links_text),
      drive_ref_links: splitLines(form.drive_ref_links_text),
      color_palette: splitComma(form.color_palette_text),
      visual_direction: form.visual_direction.trim() || null,
      category: form.category || null,
      subcategory: form.subcategory || null,
      broadcast_wa: Boolean(form.broadcast_wa),
    };

    setIsSubmitting(true);
    try {
      const res = isEdit
        ? await api.put(`/tasks/${task.id}`, payload)
        : await api.post('/tasks', payload);

      const savedTask = res.data?.data;
      const message =
        res.data?.message ||
        (isEdit ? 'Job desk berhasil diperbarui.' : 'Job desk berhasil ditambahkan.');
      const whatsappPreview = res.data?.whatsapp_preview || null;

      onSaved(savedTask, message, isEdit, whatsappPreview);
    } catch (error) {
      const resp = error?.response?.data;
      setErrorMessage(resp?.message || 'Gagal menyimpan data job desk.');
      if (resp?.errors && typeof resp.errors === 'object') {
        setFieldErrors(resp.errors);
      }
      toast.error(resp?.message || 'Gagal menyimpan job desk.');
      setIsSubmitting(false);
    }
  };

  const getError = (key) => {
    const arr = fieldErrors[key];
    return Array.isArray(arr) && arr.length > 0 ? arr[0] : '';
  };

  const previewColors = splitComma(form.color_palette_text).filter((c) =>
    /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(c)
  );

  return (
    <Modal
      isOpen={true}
      onClose={onClose}
      size="xl"
      subtitle={isEdit ? 'SUNTING JOB DESK & DESIGN KIT' : 'TAMBAH JOB DESK BARU'}
      title={isEdit ? `Edit Job Desk: ${task.name}` : 'Formulir Job Desk Baru'}
      footer={
        <div className="w-full flex flex-wrap items-center justify-between gap-3">
          <div className="flex items-center gap-2">
            <Checkbox
              checked={form.broadcast_wa}
              onChange={(val) => handleFieldChange('broadcast_wa', val)}
              label="Siarkan pembaruan materi & brief ke grup WhatsApp panitia"
            />
            <Send className="size-3.5 text-[#0C8C5E] shrink-0" />
          </div>

          <div className="flex items-center gap-2 ml-auto">
            <Button variant="white" size="sm" onClick={onClose} disabled={isSubmitting}>
              Batal
            </Button>
            <Button
              type="submit"
              form="task-form-modal-form"
              variant="primary"
              size="sm"
              loading={isSubmitting}
            >
              {isEdit ? 'Simpan Perubahan' : 'Simpan Task'}
            </Button>
          </div>
        </div>
      }
    >
      <form id="task-form-modal-form" onSubmit={handleSubmit} className="space-y-5 text-xs">
        {errorMessage && (
          <Alert variant="danger" title="Validasi Gagal">
            {errorMessage}
          </Alert>
        )}

        {/* Baris 1 */}
        <div className="grid grid-cols-1 sm:grid-cols-12 gap-3.5">
          <div className="sm:col-span-8">
            <Input
              label="Nama Task / Job Desk"
              required
              value={form.name}
              onChange={(e) => handleFieldChange('name', e.target.value)}
              placeholder="Contoh: Membuat pamflet Open Recruitment Panitia FGS 2026"
              error={getError('name')}
            />
          </div>

          <div className="sm:col-span-4">
            <Select
              label="Tipe Task"
              required
              value={form.type}
              onChange={(e) => handleFieldChange('type', e.target.value)}
              options={[
                { value: 'acara', label: 'Acara (Kepanitiaan)' },
                { value: 'divisi', label: 'Divisi (Program Rutin)' },
              ]}
            />
          </div>
        </div>

        {/* Rekomendasi Referensi Arsip */}
        {refAppliedNotice && <Alert variant="success">{refAppliedNotice}</Alert>}

        {isSearchingRef && (
          <div className="p-2 bg-slate-50 border border-slate-200 text-[11px] text-slate-500 flex items-center gap-1.5 font-mono">
            <Loader2 className="size-3 animate-spin text-[#0C8C5E]" />
            <span>Mencari rekomendasi arsip terkait...</span>
          </div>
        )}

        {recommendedRef && (
          <div className="p-3.5 bg-[#F97316]/10 border border-[#F97316]/30 space-y-2.5">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex flex-wrap items-center gap-1.5 text-xs font-bold text-slate-900">
                <Sparkles className="size-3.5 text-[#F97316] shrink-0" />
                <span>Rekomendasi Referensi Arsip</span>
                <Badge variant="secondary">{recommendedRef.year || '2025'}</Badge>
                {recommendedRef.event_name && (
                  <Badge variant="neutral">{recommendedRef.event_name}</Badge>
                )}
                <Badge variant={recommendedRef.decided_by === 'deepseek' ? 'black' : 'outline'}>
                  {recommendedRef.decided_by === 'deepseek'
                    ? 'Dipilih oleh DeepSeek AI'
                    : 'Pencocokan Lokal'}
                </Badge>
              </div>

              <Button
                variant="secondary"
                size="sm"
                leftIcon={<Archive className="size-3" />}
                onClick={handleApplyReference}
              >
                Terapkan Referensi
              </Button>
            </div>

            <div className="text-[11px] text-slate-800 font-semibold">
              {recommendedRef.title}
            </div>

            {recommendedRef.match_reason && (
              <div className="p-2 bg-white/80 border border-[#F97316]/30 text-[11px] text-slate-800 leading-relaxed">
                <span className="font-semibold text-[#F97316]">Alasan AI:</span>{' '}
                <span>{recommendedRef.match_reason}</span>
              </div>
            )}

            <div className="flex flex-wrap items-center gap-3 pt-0.5 text-[10px] font-mono">
              {recommendedRef.drive_url && (
                <a
                  href={recommendedRef.drive_url}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1 text-[#0C8C5E] hover:underline font-semibold"
                >
                  <FolderOpen className="size-3 shrink-0" />
                  <span>Folder Drive Induk</span>
                  <ExternalLink className="size-2.5" />
                </a>
              )}

              {(recommendedRef.specific_file_url || recommendedRef.matched_file?.url) && (
                <a
                  href={recommendedRef.specific_file_url || recommendedRef.matched_file?.url}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1 text-[#F97316] hover:underline font-semibold"
                >
                  <ExternalLink className="size-3 shrink-0" />
                  <span>File Spesifik: {recommendedRef.matched_file_name || 'Lihat Berkas'}</span>
                </a>
              )}
            </div>
          </div>
        )}

        {/* Baris 2: Acara & Divisi */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          {form.type === 'acara' ? (
            <Select
              label="Pilih Acara"
              required
              placeholder="-- Pilih Acara --"
              value={form.event_id}
              onChange={(e) => handleFieldChange('event_id', e.target.value)}
              options={events.map((ev) => ({ value: String(ev.id), label: ev.name }))}
              error={getError('event_id')}
            />
          ) : (
            <Select
              label="Pilih Divisi"
              required
              placeholder="-- Pilih Divisi --"
              value={form.division_id}
              onChange={(e) => handleFieldChange('division_id', e.target.value)}
              options={divisions.map((div) => ({
                value: String(div.id),
                label: `${div.name} (${div.slug})`,
              }))}
              error={getError('division_id')}
            />
          )}

          <Select
            label="Divisi Terkait"
            placeholder="-- Umum / Lintas Divisi --"
            value={form.division_id}
            onChange={(e) => handleFieldChange('division_id', e.target.value)}
            options={divisions.map((div) => ({ value: String(div.id), label: div.name }))}
          />
        </div>

        {/* Baris 3: PIC & Pemberi Tugas */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <div className="space-y-1">
            <div className="flex items-center justify-between">
              <Text variant="label" className="inline-flex items-center gap-1 text-[10px] text-slate-700">
                <UserCheck className="size-3 text-[#0C8C5E]" />
                <span>PIC (Penanggung Jawab)</span>
              </Text>
              {isLoadingMembers && (
                <Text variant="mono" className="text-[10px] text-slate-500">
                  Memuat panitia...
                </Text>
              )}
            </div>
            <Select
              placeholder="-- Belum Ditentukan --"
              value={form.pic_id}
              onChange={(e) => handleFieldChange('pic_id', e.target.value)}
              options={sortedMemberOptions.map((member) => ({
                value: String(member.id),
                label: formatPicOptionLabel(member),
              }))}
            />
            {form.type === 'acara' && form.event_id && (
              <Text variant="muted" className="text-[10px]">
                Panitia acara terpilih otomatis diprioritaskan di urutan paling atas.
              </Text>
            )}
          </div>

          <Select
            label="PEMBERI TUGAS / KOORDINATOR"
            placeholder="-- Otomatis Koordinator Acara / Divisi --"
            value={form.coordinator_id}
            onChange={(e) => handleFieldChange('coordinator_id', e.target.value)}
            options={memberOptions.map((member) => ({
              value: String(member.id),
              label: `${member.name} (${member.global_role})`,
            }))}
          />
        </div>

        {/* Baris 4: Deadline, Status, Prioritas */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
          <div className="space-y-1">
            <div className="flex items-center justify-between">
              <Text variant="label" className="inline-flex items-center gap-1 text-[10px] text-slate-700">
                <CalendarClock className="size-3 text-[#F97316]" />
                <span>Deadline (Opsional)</span>
              </Text>
              {form.deadline && (
                <Button
                  variant="ghost"
                  size="sm"
                  onClick={() => handleFieldChange('deadline', '')}
                  className="h-auto px-1.5 py-0.5 text-[10px] font-mono text-[#F97316]"
                >
                  Kosongkan
                </Button>
              )}
            </div>
            <Input
              type="datetime-local"
              value={form.deadline}
              onChange={(e) => handleFieldChange('deadline', e.target.value)}
              className="font-mono"
            />
            {!form.deadline ? (
              <Text className="text-[11px] font-medium text-[#F97316]">
                Belum ada tenggat (dapat diisi nanti)
              </Text>
            ) : (
              <Text variant="muted" className="text-[10px]">
                Kosongkan bila tenggat belum disepakati panitia.
              </Text>
            )}
          </div>

          <Select
            label="Status Pengerjaan"
            value={form.status}
            onChange={(e) => handleFieldChange('status', e.target.value)}
            options={TASK_STATUS_OPTIONS}
          />

          <Select
            label="Prioritas / Urgensi"
            value={form.priority}
            onChange={(e) => handleFieldChange('priority', e.target.value)}
            options={TASK_PRIORITY_OPTIONS}
          />
        </div>

        {/* Area Brief */}
        <div className="p-4 bg-slate-50 border border-slate-200 space-y-4">
          <div className="flex items-center gap-2 border-b border-slate-200 pb-2">
            <FileText className="size-3.5 text-[#0C8C5E]" />
            <Text variant="label" className="text-slate-800">
              Area Brief &amp; Tautan Kerja
            </Text>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <Textarea
              label="Deskripsi Brief"
              rows={3}
              value={form.description}
              onChange={(e) => handleFieldChange('description', e.target.value)}
              placeholder="Jelaskan ukuran, target audiens, poin penting, dan output yang diharapkan..."
            />

            <Textarea
              label="Redaksi / Copywriting"
              rows={3}
              value={form.copywriting}
              onChange={(e) => handleFieldChange('copywriting', e.target.value)}
              placeholder="Teks judul, subjudul, tanggal/lokasi acara, atau caption wajib..."
            />
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
            <Textarea
              label="Link Redaksi / Brief"
              rows={2}
              value={form.redaction_links_text}
              onChange={(e) => handleFieldChange('redaction_links_text', e.target.value)}
              placeholder="Satu link per baris (Google Docs / Notion)"
              className="font-mono text-[11px]"
            />

            <Textarea
              label="Link Referensi Desain"
              rows={2}
              value={form.design_ref_links_text}
              onChange={(e) => handleFieldChange('design_ref_links_text', e.target.value)}
              placeholder="Satu link per baris (Canva / Pinterest / Figma)"
              className="font-mono text-[11px]"
            />

            <Textarea
              label="Folder Google Drive Referensi"
              rows={2}
              value={form.drive_ref_links_text}
              onChange={(e) => handleFieldChange('drive_ref_links_text', e.target.value)}
              placeholder="Kosongkan untuk warisi Design Kit otomatis"
              className="font-mono text-[11px]"
            />
          </div>
        </div>

        {/* Area Visual & Arsip */}
        <div className="p-4 bg-white border border-slate-200 space-y-4">
          <div className="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
            <div className="flex items-center gap-2">
              <Palette className="size-3.5 text-[#F97316]" />
              <Text variant="label" className="text-slate-800">
                Area Visual &amp; Pengarsipan Referensi
              </Text>
            </div>

            {inheritedKit && (
              <Button variant="white" size="sm" onClick={handleApplyInheritedKit}>
                Pratinjau Warisan {inheritedKit.sourceLabel}
              </Button>
            )}
          </div>

          {inheritedKit && (
            <Alert variant="success" title={`Pewarisan Design Kit: ${inheritedKit.sourceLabel}`}>
              {inheritedKit.colors.length > 0
                ? inheritedKit.colors.join(', ')
                : 'Palet standar'}{' '}
              (berlaku otomatis bila kolom visual/Drive dibiarkan kosong).
            </Alert>
          )}

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
            <div>
              <Input
                label="Color Palette (Pisahkan Koma)"
                value={form.color_palette_text}
                onChange={(e) => handleFieldChange('color_palette_text', e.target.value)}
                placeholder="#0C8C5E, #F97316, #FFFFFF (kosong = warisi Design Kit)"
                className="font-mono"
              />
              {previewColors.length > 0 && (
                <div className="grid grid-cols-3 gap-2 mt-2">
                  {previewColors.map((hex) => (
                    <ColorSwatch
                      key={hex}
                      hex={hex}
                      onCopied={(c) => toast.success(`Warna ${c} disalin!`)}
                    />
                  ))}
                </div>
              )}
            </div>

            <Textarea
              label="Arahan Visual / Supergrafis"
              rows={2}
              value={form.visual_direction}
              onChange={(e) => handleFieldChange('visual_direction', e.target.value)}
              placeholder="Kosongkan untuk mewarisi arahan visual resmi Design Kit..."
            />
          </div>

          {/* Pengarsipan & Referensi */}
          <div className="p-3.5 bg-slate-50 border border-slate-200 space-y-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
              <div className="flex items-center gap-1.5">
                <Archive className="size-3.5 text-[#0C8C5E]" />
                <Text variant="label" className="text-slate-800">
                  Pengarsipan &amp; Referensi
                </Text>
              </div>

              <Button
                variant="secondary"
                size="sm"
                leftIcon={<Sparkles className="size-3.5" />}
                onClick={handleDetectCategory}
              >
                Deteksi otomatis dari judul
              </Button>
            </div>

            {detectMessage && (
              <Text variant="mono" className="text-[11px] text-[#0C8C5E]">
                {detectMessage}
              </Text>
            )}

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <Select
                label="Kategori Utama"
                placeholder="-- Pilih Kategori Utama --"
                value={form.category}
                onChange={(e) => handleFieldChange('category', e.target.value)}
                options={TASK_CATEGORY_OPTIONS}
              />

              <Select
                label="Subkategori"
                placeholder="-- Pilih Subkategori --"
                value={form.subcategory}
                onChange={(e) => handleFieldChange('subcategory', e.target.value)}
                disabled={!form.category}
                options={availableSubcategories.map((sub) => ({
                  value: sub,
                  label: sub,
                }))}
              />
            </div>
          </div>
        </div>
      </form>
    </Modal>
  );
}
