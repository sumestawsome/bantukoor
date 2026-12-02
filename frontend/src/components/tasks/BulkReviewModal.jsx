import { useEffect, useState } from 'react';
import {
  Archive,
  CalendarClock,
  Check,
  CheckCircle2,
  ChevronDown,
  ChevronUp,
  ExternalLink,
  FileText,
  Palette,
  Send,
  Sparkles,
  Trash2,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  Checkbox,
  ColorSwatch,
  EmptyState,
  IconButton,
  Input,
  Modal,
  Select,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';
import { useAuth } from '../../contexts/AuthContext';
import api from '../../lib/api';
import {
  detectTaskCategoryFromTitle,
  EVENT_ROLE_LABELS,
  TASK_CATEGORY_OPTIONS,
  TASK_PRIORITY_OPTIONS,
} from '../../lib/statusStyles';

function toDateTimeLocal(value) {
  if (!value) return '';
  const clean = String(value).trim();
  if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}/.test(clean)) {
    return clean.slice(0, 16).replace(' ', 'T');
  }
  if (/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}/.test(clean)) {
    return clean.slice(0, 16);
  }
  return '';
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

function buildReviewItems(parsedResult, defaultUserId) {
  const parsedTasks = Array.isArray(parsedResult?.tasks) ? parsedResult.tasks : [];
  const inheritedKit = parsedResult?.inherited_design_kit || {};
  const fallbackCoordId =
    parsedResult?.default_coordinator_id || defaultUserId || '';

  return parsedTasks.map((item, idx) => {
    const paletteArr =
      Array.isArray(item.color_palette) && item.color_palette.length > 0
        ? item.color_palette
        : Array.isArray(inheritedKit.color_palette)
          ? inheritedKit.color_palette
          : [];

    const driveArr =
      Array.isArray(item.drive_ref_links) && item.drive_ref_links.length > 0
        ? item.drive_ref_links
        : Array.isArray(inheritedKit.drive_ref_links)
          ? inheritedKit.drive_ref_links
          : [];

    const visualDir =
      item.visual_direction || inheritedKit.visual_direction || '';

    const coordId = item.coordinator_id || fallbackCoordId;

    return {
      localKey: `ai-row-${idx}-${Date.now()}`,
      isExpanded: idx === 0,
      name: item.name || '',
      pic_id: item.pic_id ? String(item.pic_id) : '',
      coordinator_id: coordId ? String(coordId) : '',
      deadline: toDateTimeLocal(item.deadline),
      priority: item.priority || 'sedang',
      description: item.description || '',
      copywriting: item.copywriting || '',
      redaction_links_text: joinLines(item.redaction_links),
      design_ref_links_text: joinLines(item.design_ref_links),
      drive_ref_links_text: joinLines(driveArr),
      color_palette_text: paletteArr.join(', '),
      visual_direction: visualDir,
      category: item.category || '',
      subcategory: item.subcategory || '',
      reference_id: item.reference_id || null,
      recommended_reference: item.recommended_reference || null,
      referenceApplied: false,
      detectNote: null,
    };
  });
}

function formatPicOption(member) {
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

export default function BulkReviewModal({
  parsedResult,
  onBack,
  onClose,
  onSaved,
}) {
  const { user } = useAuth();
  const toast = useToast();
  const [items, setItems] = useState(() =>
    buildReviewItems(parsedResult, user?.id)
  );
  const [members, setMembers] = useState([]);
  const [isLoadingMembers, setIsLoadingMembers] = useState(true);
  const [broadcastWa, setBroadcastWa] = useState(false);
  const [isSaving, setIsSaving] = useState(false);
  const [errorMessage, setErrorMessage] = useState(null);

  const targetType = parsedResult?.target_type || 'acara';
  const eventId = parsedResult?.event_id || null;
  const divisionId = parsedResult?.division_id || null;
  const ignoredItems = Array.isArray(parsedResult?.ignored_items)
    ? parsedResult.ignored_items
    : [];

  useEffect(() => {
    let cancelled = false;
    const params = { active_only: 1 };
    if (targetType === 'acara' && eventId) {
      params.event_id = eventId;
    }

    api
      .get('/members', { params })
      .then((res) => {
        if (cancelled) return;
        setMembers(Array.isArray(res?.data?.data) ? res.data.data : []);
      })
      .catch(() => {
        if (cancelled) return;
        setMembers([]);
      })
      .finally(() => {
        if (!cancelled) {
          setIsLoadingMembers(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [targetType, eventId]);

  const handleItemChange = (index, field, value) => {
    setItems((prev) =>
      prev.map((row, idx) => {
        if (idx !== index) return row;
        const next = { ...row, [field]: value };

        if (field === 'category') {
          const catObj = TASK_CATEGORY_OPTIONS.find((c) => c.value === value);
          if (!catObj) {
            next.subcategory = '';
          } else if (!catObj.subcategories.includes(row.subcategory)) {
            next.subcategory = catObj.subcategories[0] || '';
          }
        }
        return next;
      })
    );
  };

  const handleToggleExpand = (index) => {
    setItems((prev) =>
      prev.map((row, idx) =>
        idx === index ? { ...row, isExpanded: !row.isExpanded } : row
      )
    );
  };

  const handleDetectCategory = (index) => {
    setItems((prev) =>
      prev.map((row, idx) => {
        if (idx !== index) return row;
        const result = detectTaskCategoryFromTitle(row.name);
        return {
          ...row,
          category: result.category,
          subcategory: result.subcategory,
          detectNote: result.matched
            ? `Terdeteksi: ${result.category} / ${result.subcategory}`
            : `Default: ${result.category} / ${result.subcategory}`,
        };
      })
    );
  };

  const handleRemoveRow = (index) => {
    setItems((prev) => prev.filter((_, idx) => idx !== index));
  };

  const handleApplyReference = (index) => {
    setItems((prev) =>
      prev.map((row, idx) => {
        if (idx !== index || !row.recommended_reference) return row;
        const ref = row.recommended_reference;

        const existingDriveLines = splitLines(row.drive_ref_links_text);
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
            : row.color_palette_text;

        const nextVisualDirection = ref.style_notes || row.visual_direction;

        const detectedFromRef = detectTaskCategoryFromTitle(ref.title || row.name);
        const nextCategory = ref.category || row.category || detectedFromRef.category;
        const nextSubcategory =
          ref.subcategory || row.subcategory || detectedFromRef.subcategory;

        return {
          ...row,
          isExpanded: true,
          reference_id: ref.id || null,
          drive_ref_links_text: nextDriveUrls.join('\n'),
          color_palette_text: nextPaletteText,
          visual_direction: nextVisualDirection,
          category: nextCategory,
          subcategory: nextSubcategory,
          referenceApplied: true,
          detectNote: `Referensi arsip "${ref.title}" diterapkan ke form ini.`,
        };
      })
    );
    toast.success('Referensi arsip diterapkan ke job desk.');
  };

  const handleBulkSave = async () => {
    const validRows = items.filter((row) => row.name.trim() !== '');
    if (validRows.length === 0) {
      setErrorMessage(
        'Minimal harus ada 1 tugas dengan nama terisi sebelum menyimpan.'
      );
      return;
    }

    setErrorMessage(null);
    setIsSaving(true);

    try {
      const payload = {
        target_type: targetType,
        event_id: targetType === 'acara' ? eventId : null,
        division_id: divisionId,
        broadcast_wa: Boolean(broadcastWa),
        tasks: validRows.map((row) => ({
          name: row.name.trim(),
          type: targetType,
          event_id: targetType === 'acara' ? eventId : null,
          division_id: divisionId,
          pic_id: row.pic_id ? Number(row.pic_id) : null,
          coordinator_id: row.coordinator_id ? Number(row.coordinator_id) : null,
          deadline: row.deadline ? row.deadline : null,
          priority: row.priority || 'sedang',
          status: 'belum_dimulai',
          description: row.description.trim() || null,
          copywriting: row.copywriting.trim() || null,
          redaction_links: splitLines(row.redaction_links_text),
          design_ref_links: splitLines(row.design_ref_links_text),
          drive_ref_links: splitLines(row.drive_ref_links_text),
          color_palette: splitComma(row.color_palette_text),
          visual_direction: row.visual_direction.trim() || null,
          category: row.category || null,
          subcategory: row.subcategory || null,
          reference_id: row.reference_id || null,
        })),
      };

      const res = await api.post('/tasks/bulk', payload);
      const createdTasks = Array.isArray(res?.data?.data) ? res.data.data : [];
      const message =
        res?.data?.message ||
        `${createdTasks.length} job desk berhasil disimpan ke database.`;
      const whatsappPreview = res?.data?.whatsapp_preview || null;

      onSaved(createdTasks, message, whatsappPreview);
    } catch (error) {
      const msg =
        error?.response?.data?.message ||
        'Gagal menyimpan daftar job desk secara massal.';
      setErrorMessage(msg);
      toast.error(msg);
      setIsSaving(false);
    }
  };

  const picOptions = members.map((member) => ({
    value: String(member.id),
    label: formatPicOption(member),
  }));

  const coordOptions = members.map((member) => ({
    value: String(member.id),
    label: `${member.name} (${member.global_role})`,
  }));

  return (
    <Modal
      isOpen={true}
      onClose={onClose}
      size="2xl"
      subtitle={
        parsedResult?.engine === 'gemini'
          ? parsedResult?.ai_model
            ? `GEMINI (${parsedResult.ai_model})`
            : 'GEMINI AI'
          : 'SMART PARSER LOKAL'
      }
      title={`Review Hasil Ekstraksi AI${parsedResult?.target_label ? ` — ${parsedResult.target_label}` : ''}`}
      footer={
        <div className="w-full flex flex-wrap items-center justify-between gap-3">
          <div className="flex flex-wrap items-center gap-4">
            <Button variant="white" size="sm" onClick={onBack}>
              Ubah Transkrip
            </Button>

            <div className="flex items-center gap-2">
              <Checkbox
                checked={broadcastWa}
                onChange={setBroadcastWa}
                label="Siarkan materi & brief ke grup WhatsApp panitia"
              />
              <Send className="size-3.5 text-[#0C8C5E] shrink-0" />
            </div>
          </div>

          <div className="flex items-center gap-2 ml-auto">
            <Button variant="white" size="sm" onClick={onClose} disabled={isSaving}>
              Batal
            </Button>
            <Button
              variant="primary"
              size="sm"
              loading={isSaving}
              disabled={items.length === 0}
              leftIcon={<CheckCircle2 className="size-3.5" />}
              onClick={handleBulkSave}
            >
              Simpan Semua Jobdesk ({items.length})
            </Button>
          </div>
        </div>
      }
    >
      <div className="space-y-4 text-xs">
        {parsedResult?.engine === 'fallback' && parsedResult?.ai_error_reason && (
          <Alert variant="warning" title="Catatan Mesin AI">
            Pengekstrakan dialihkan ke Smart Parser Lokal ({parsedResult.ai_error_reason}).
          </Alert>
        )}

        {errorMessage && (
          <Alert variant="danger" title="Validasi Gagal">
            {errorMessage}
          </Alert>
        )}

        {ignoredItems.length > 0 && (
          <Alert
            variant="info"
            title={`Disaring Otomatis (${ignoredItems.length} Tugas Operasional Non-Kreatif Diabaikan)`}
          >
            <ul className="list-disc pl-4">
              {ignoredItems.map((ignored, i) => (
                <li key={i}>{ignored}</li>
              ))}
            </ul>
          </Alert>
        )}

        {items.length === 0 ? (
          <EmptyState
            title="Semua baris job desk telah dihapus"
            description="Klik Ubah Transkrip di pojok kiri bawah untuk mengekstrak ulang dari catatan rapat."
          />
        ) : (
          <div className="space-y-4">
            {items.map((item, idx) => {
              const isEmptyDeadline = !item.deadline;
              const ref = item.recommended_reference;
              const selectedCategoryObj =
                TASK_CATEGORY_OPTIONS.find((cat) => cat.value === item.category) ||
                null;
              const availableSubcategories =
                selectedCategoryObj?.subcategories || [];
              const previewColors = splitComma(item.color_palette_text).filter(
                (c) => /^#([0-9a-fA-F]{3}|[0-9a-fA-F]{6})$/.test(c)
              );

              return (
                <Card key={item.localKey} className="border-slate-300">
                  <CardContent className="p-4 space-y-3">
                    <div className="flex flex-wrap items-center justify-between gap-2">
                      <div className="flex flex-wrap items-center gap-2">
                        <Badge variant="black">Tugas #{idx + 1}</Badge>
                        {item.category && (
                          <Badge variant="neutral">
                            {item.category}
                            {item.subcategory ? ` / ${item.subcategory}` : ''}
                          </Badge>
                        )}
                        {item.referenceApplied && (
                          <Badge variant="primary">Referensi Arsip Diterapkan</Badge>
                        )}
                      </div>

                      <div className="flex items-center gap-2">
                        <Button
                          variant="white"
                          size="sm"
                          leftIcon={
                            item.isExpanded ? (
                              <ChevronUp className="size-3.5" />
                            ) : (
                              <ChevronDown className="size-3.5" />
                            )
                          }
                          onClick={() => handleToggleExpand(idx)}
                        >
                          {item.isExpanded ? 'Sembunyikan Form' : 'Form Lengkap'}
                        </Button>

                        <IconButton
                          variant="danger"
                          size="sm"
                          icon={<Trash2 className="size-3.5" />}
                          label={`Hapus tugas ${idx + 1}`}
                          onClick={() => handleRemoveRow(idx)}
                        />
                      </div>
                    </div>

                    <div className="grid grid-cols-1 md:grid-cols-12 gap-3 items-start">
                      <div className="md:col-span-4">
                        <Input
                          label="Nama Tugas"
                          required
                          value={item.name}
                          onChange={(e) => handleItemChange(idx, 'name', e.target.value)}
                          className="font-semibold"
                        />
                      </div>

                      <div className="md:col-span-3">
                        <Select
                          label={`PIC ${isLoadingMembers ? '(Memuat...)' : ''}`}
                          placeholder="-- Belum Ditentukan --"
                          value={item.pic_id}
                          onChange={(e) => handleItemChange(idx, 'pic_id', e.target.value)}
                          options={picOptions}
                        />
                      </div>

                      <div className="md:col-span-3 space-y-1">
                        <Input
                          label="Deadline (Opsional)"
                          type="datetime-local"
                          value={item.deadline}
                          onChange={(e) =>
                            handleItemChange(idx, 'deadline', e.target.value)
                          }
                          className={`font-mono ${isEmptyDeadline ? 'border-[#F97316] bg-[#F97316]/5' : ''}`}
                        />
                        {isEmptyDeadline && (
                          <Text className="text-[10px] font-medium text-[#F97316] flex items-center gap-1">
                            <CalendarClock className="size-3" />
                            <span>Tenggat kosong (boleh disimpan)</span>
                          </Text>
                        )}
                      </div>

                      <div className="md:col-span-2">
                        <Select
                          label="Prioritas"
                          value={item.priority}
                          onChange={(e) =>
                            handleItemChange(idx, 'priority', e.target.value)
                          }
                          options={TASK_PRIORITY_OPTIONS}
                        />
                      </div>
                    </div>
                  </CardContent>

                  {/* Form Lengkap */}
                  {item.isExpanded && (
                    <div className="p-4 bg-slate-50 border-t border-slate-200 space-y-4">
                      <div className="flex items-center gap-1.5 border-b border-slate-200 pb-2">
                        <FileText className="size-3.5 text-[#0C8C5E]" />
                        <Text variant="label" className="text-slate-800">
                          Brief, Tautan, Visual &amp; Pengarsipan
                        </Text>
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-12 gap-3">
                        <div className="md:col-span-4">
                          <Select
                            label="Koordinator"
                            placeholder="-- Otomatis Penginput --"
                            value={item.coordinator_id}
                            onChange={(e) =>
                              handleItemChange(idx, 'coordinator_id', e.target.value)
                            }
                            options={coordOptions}
                          />
                        </div>

                        <div className="md:col-span-4">
                          <Textarea
                            label="Deskripsi Brief"
                            rows={2}
                            value={item.description}
                            onChange={(e) =>
                              handleItemChange(idx, 'description', e.target.value)
                            }
                            placeholder="Arahan singkat ukuran, poin penting, dan target hasil..."
                          />
                        </div>

                        <div className="md:col-span-4">
                          <Textarea
                            label="Redaksi / Copywriting"
                            rows={2}
                            value={item.copywriting}
                            onChange={(e) =>
                              handleItemChange(idx, 'copywriting', e.target.value)
                            }
                            placeholder="Teks judul, tanggal, lokasi, atau caption wajib..."
                          />
                        </div>
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-3 gap-3">
                        <Textarea
                          label="Link Redaksi / Brief"
                          rows={2}
                          value={item.redaction_links_text}
                          onChange={(e) =>
                            handleItemChange(idx, 'redaction_links_text', e.target.value)
                          }
                          placeholder="Satu link per baris (Google Docs / Notion)"
                          className="font-mono text-[11px]"
                        />

                        <Textarea
                          label="Link Referensi Desain"
                          rows={2}
                          value={item.design_ref_links_text}
                          onChange={(e) =>
                            handleItemChange(idx, 'design_ref_links_text', e.target.value)
                          }
                          placeholder="Satu link per baris (Canva / Pinterest / Figma)"
                          className="font-mono text-[11px]"
                        />

                        <Textarea
                          label="Folder Google Drive Referensi"
                          rows={2}
                          value={item.drive_ref_links_text}
                          onChange={(e) =>
                            handleItemChange(idx, 'drive_ref_links_text', e.target.value)
                          }
                          placeholder="Satu link per baris (Google Drive)"
                          className="font-mono text-[11px]"
                        />
                      </div>

                      <div className="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                          <Input
                            label="Color Palette (Hex Pisahkan Koma)"
                            value={item.color_palette_text}
                            onChange={(e) =>
                              handleItemChange(idx, 'color_palette_text', e.target.value)
                            }
                            placeholder="#0C8C5E, #F97316, #FFFFFF"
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
                          value={item.visual_direction}
                          onChange={(e) =>
                            handleItemChange(idx, 'visual_direction', e.target.value)
                          }
                          placeholder="Catatan gaya visual, layout, atau supergrafis..."
                        />
                      </div>

                      <div className="p-3 bg-white border border-slate-200 space-y-2.5">
                        <div className="flex flex-wrap items-center justify-between gap-2">
                          <Text variant="label" className="text-[10px] text-slate-600">
                            Klasifikasi Pengarsipan &amp; Referensi
                          </Text>
                          <Button
                            variant="secondary"
                            size="sm"
                            leftIcon={<Sparkles className="size-3" />}
                            onClick={() => handleDetectCategory(idx)}
                          >
                            Deteksi otomatis dari judul
                          </Button>
                        </div>

                        {item.detectNote && (
                          <Text variant="mono" className="text-[11px] text-[#0C8C5E]">
                            {item.detectNote}
                          </Text>
                        )}

                        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                          <Select
                            label="Kategori Utama"
                            placeholder="-- Pilih Kategori Utama --"
                            value={item.category}
                            onChange={(e) =>
                              handleItemChange(idx, 'category', e.target.value)
                            }
                            options={TASK_CATEGORY_OPTIONS}
                          />

                          <Select
                            label="Subkategori"
                            placeholder="-- Pilih Subkategori --"
                            value={item.subcategory}
                            disabled={!item.category}
                            onChange={(e) =>
                              handleItemChange(idx, 'subcategory', e.target.value)
                            }
                            options={availableSubcategories.map((sub) => ({
                              value: sub,
                              label: sub,
                            }))}
                          />
                        </div>
                      </div>
                    </div>
                  )}

                  {/* Rekomendasi Referensi Arsip */}
                  {ref && (
                    <div
                      className={
                        item.referenceApplied
                          ? 'px-4 py-3 border-t border-[#0C8C5E]/30 bg-[#0C8C5E]/5 flex flex-wrap items-center justify-between gap-3'
                          : 'px-4 py-3 border-t border-[#F97316]/30 bg-[#F97316]/5 flex flex-wrap items-center justify-between gap-3'
                      }
                    >
                      <div className="space-y-1.5 flex-1 min-w-[260px]">
                        <div className="flex flex-wrap items-center gap-2">
                          <Badge variant="secondary" icon={<Sparkles className="size-3" />}>
                            Rekomendasi Arsip {ref.year}
                          </Badge>
                          <Badge
                            variant={
                              ref.decided_by === 'deepseek' || ref.decided_by === 'groq'
                                ? 'black'
                                : 'neutral'
                            }
                          >
                            {ref.decided_by === 'deepseek'
                              ? 'Dipilih oleh DeepSeek AI'
                              : ref.decided_by === 'groq'
                              ? 'Dipilih oleh Groq AI'
                              : 'Pencocokan Lokal'}
                          </Badge>
                          <span className="font-bold text-slate-900">{ref.title}</span>
                          {ref.event_name && (
                            <Text variant="mono" className="text-[11px] text-slate-600">
                              ({ref.event_name})
                            </Text>
                          )}
                        </div>

                        {ref.match_reason && (
                          <div className="p-2 bg-white/80 border border-[#F97316]/30 text-[11px] text-slate-800 leading-relaxed">
                            <span className="font-semibold text-[#F97316]">Alasan AI:</span>{' '}
                            <span>{ref.match_reason}</span>
                          </div>
                        )}

                        {ref.style_notes && (
                          <Text variant="muted" className="text-[11px]">
                            {ref.style_notes}
                          </Text>
                        )}

                        <div className="flex flex-wrap items-center gap-3">
                          {Array.isArray(ref.color_palette) && ref.color_palette.length > 0 && (
                            <div className="inline-flex items-center gap-1.5">
                              <Palette className="size-3 text-slate-500" />
                              {ref.color_palette.map((hex) => (
                                <span
                                  key={hex}
                                  className="inline-flex items-center gap-1 px-1.5 py-0.5 bg-white border border-slate-300 font-mono text-[10px]"
                                >
                                  <span
                                    className="size-2.5 border border-slate-400 inline-block"
                                    style={{ backgroundColor: hex }}
                                  />
                                  <span>{hex}</span>
                                </span>
                              ))}
                            </div>
                          )}

                          {ref.drive_url && (
                            <a
                              href={ref.drive_url}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="inline-flex items-center gap-1 text-[11px] font-mono text-[#0C8C5E] hover:underline"
                            >
                              <ExternalLink className="size-3" />
                              <span>Buka Arsip Google Drive</span>
                            </a>
                          )}

                          {ref.specific_file_url && (
                            <a
                              href={ref.specific_file_url}
                              target="_blank"
                              rel="noopener noreferrer"
                              className="inline-flex items-center gap-1 text-[11px] font-mono text-[#F97316] hover:underline font-semibold"
                            >
                              <ExternalLink className="size-3" />
                              <span>File: {ref.matched_file_name || 'Lihat Aset Spesifik'}</span>
                            </a>
                          )}
                        </div>
                      </div>

                      <Button
                        variant={item.referenceApplied ? 'primary' : 'outline'}
                        size="sm"
                        leftIcon={
                          item.referenceApplied ? (
                            <Check className="size-3.5" />
                          ) : (
                            <Archive className="size-3.5" />
                          )
                        }
                        onClick={() => handleApplyReference(idx)}
                      >
                        {item.referenceApplied ? 'Referensi Diterapkan' : 'Terapkan Referensi'}
                      </Button>
                    </div>
                  )}
                </Card>
              );
            })}
          </div>
        )}
      </div>
    </Modal>
  );
}
