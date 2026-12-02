import { useEffect, useState } from 'react';
import {
  Activity,
  Archive,
  CalendarClock,
  Check,
  CheckSquare,
  ExternalLink,
  FolderOpen,
  Link2,
  Palette,
  Plus,
  Send,
  Tag,
  Trash2,
  UploadCloud,
  UserCheck,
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
  ColorSwatch,
  Heading,
  IconButton,
  Input,
  Modal,
  Skeleton,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';
import { useAuth } from '../../contexts/AuthContext';
import api from '../../lib/api';
import {
  getRiskStatusMeta,
  getTaskPriorityMeta,
  getTaskStatusMeta,
} from '../../lib/statusStyles';

function formatDeadline(deadline) {
  if (!deadline) return 'Belum ada tenggat (dapat diisi nanti)';
  const d = new Date(deadline);
  if (Number.isNaN(d.getTime())) return String(deadline).slice(0, 16).replace('T', ' ');
  return d.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

function formatDateTime(val) {
  if (!val) return '-';
  const d = new Date(val);
  if (Number.isNaN(d.getTime())) return String(val).slice(0, 16);
  return d.toLocaleString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  });
}

export default function TaskDetailModal({ task, onClose, onTaskUpdated }) {
  const { user } = useAuth();
  const toast = useToast();
  const [detailState, setDetailState] = useState({
    id: null,
    data: null,
  });
  const [isLoadingDetail, setIsLoadingDetail] = useState(true);

  // Form serahkan hasil pengerjaan (PIC)
  const [submitResultUrl, setSubmitResultUrl] = useState('');
  const [submitSourceUrl, setSubmitSourceUrl] = useState('');
  const [submitNotes, setSubmitNotes] = useState('');
  const [isSubmittingResult, setIsSubmittingResult] = useState(false);
  const [submitResultError, setSubmitResultError] = useState(null);

  // Form review & revisi koordinator
  const [showRevisionForm, setShowRevisionForm] = useState(false);
  const [revisionNotes, setRevisionNotes] = useState('');
  const [saveToReferences, setSaveToReferences] = useState(true);
  const [isReviewing, setIsReviewing] = useState(false);
  const [reviewError, setReviewError] = useState(null);

  // Checklist interaktif
  const [newChecklistLabel, setNewChecklistLabel] = useState('');
  const [isAddingChecklist, setIsAddingChecklist] = useState(false);

  useEffect(() => {
    if (!task?.id) return undefined;
    let cancelled = false;

    api
      .get(`/tasks/${task.id}`)
      .then((res) => {
        if (cancelled) return;
        const data = res.data?.data;
        if (data) {
          setDetailState({ id: task.id, data });
        }
      })
      .catch(() => {})
      .finally(() => {
        if (!cancelled) {
          setIsLoadingDetail(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [task?.id]);

  if (!task) return null;

  const detail = detailState.data || task;

  const statusMeta = getTaskStatusMeta(detail.status);
  const priorityMeta = getTaskPriorityMeta(detail.priority);
  const riskMeta = getRiskStatusMeta(detail.risk_status);

  const pics =
    Array.isArray(detail.pics) && detail.pics.length > 0
      ? detail.pics
      : detail.pic
        ? [detail.pic]
        : [];

  const colorPalette = Array.isArray(detail.color_palette) ? detail.color_palette : [];
  const redactionLinks = Array.isArray(detail.redaction_links) ? detail.redaction_links : [];
  const designRefLinks = Array.isArray(detail.design_ref_links) ? detail.design_ref_links : [];
  const driveRefLinks = Array.isArray(detail.drive_ref_links) ? detail.drive_ref_links : [];
  const checklists = Array.isArray(detail.checklists) ? detail.checklists : [];
  const uploads = Array.isArray(detail.uploads) ? detail.uploads : [];
  const logs = Array.isArray(detail.status_logs) ? detail.status_logs : [];
  const reference = detail.reference || null;

  const userRole = user?.global_role || user?.role;
  const isCoordinator =
    userRole === 'super_admin' ||
    userRole === 'koordinator_divisi' ||
    (user?.id && detail.coordinator_id && Number(user.id) === Number(detail.coordinator_id));

  const isPic =
    pics.some((p) => Number(p.id || p.user_id) === Number(user?.id)) ||
    (detail.pic_id && Number(detail.pic_id) === Number(user?.id));

  const handleToggleChecklist = async (checklistId) => {
    try {
      const res = await api.patch(`/tasks/checklists/${checklistId}`);
      const updatedChk = res.data?.data;
      setDetailState((prev) => {
        if (!prev.data) return prev;
        const nextList = prev.data.checklists.map((c) =>
          c.id === checklistId ? updatedChk : c
        );
        return { ...prev, data: { ...prev.data, checklists: nextList } };
      });
    } catch {
      toast.error('Gagal memperbarui checklist.');
    }
  };

  const handleAddChecklist = async (e) => {
    e.preventDefault();
    if (!newChecklistLabel.trim()) return;

    setIsAddingChecklist(true);
    try {
      const res = await api.post(`/tasks/${detail.id}/checklists`, {
        label: newChecklistLabel.trim(),
      });
      const createdChk = res.data?.data;
      setDetailState((prev) => {
        if (!prev.data) return prev;
        return {
          ...prev,
          data: {
            ...prev.data,
            checklists: [...(prev.data.checklists || []), createdChk],
          },
        };
      });
      setNewChecklistLabel('');
      toast.success('Checklist ditambahkan.');
    } catch {
      toast.error('Gagal menambah checklist.');
    } finally {
      setIsAddingChecklist(false);
    }
  };

  const handleDeleteChecklist = async (checklistId) => {
    try {
      await api.delete(`/tasks/checklists/${checklistId}`);
      setDetailState((prev) => {
        if (!prev.data) return prev;
        return {
          ...prev,
          data: {
            ...prev.data,
            checklists: (prev.data.checklists || []).filter((c) => c.id !== checklistId),
          },
        };
      });
    } catch {
      toast.error('Gagal menghapus checklist.');
    }
  };

  const handleSubmitWork = async (e) => {
    e.preventDefault();
    if (!submitResultUrl.trim()) {
      setSubmitResultError('Tautan hasil desain (Drive/Canva) wajib diisi.');
      return;
    }

    setSubmitResultError(null);
    setIsSubmittingResult(true);
    try {
      const res = await api.post(`/tasks/${detail.id}/submit-result`, {
        result_design_url: submitResultUrl.trim(),
        source_link: submitSourceUrl.trim() || null,
        notes: submitNotes.trim() || null,
      });

      const updatedTask = res.data?.data;
      setDetailState({ id: detail.id, data: updatedTask });
      setSubmitResultUrl('');
      setSubmitSourceUrl('');
      setSubmitNotes('');
      toast.success('Hasil pekerjaan berhasil diserahkan! Menunggu approval koordinator.');
      if (onTaskUpdated) onTaskUpdated(updatedTask);
    } catch (err) {
      const msg = err?.response?.data?.message || 'Gagal menyerahkan hasil pengerjaan.';
      setSubmitResultError(msg);
      toast.error(msg);
    } finally {
      setIsSubmittingResult(false);
    }
  };

  const handleReview = async (action) => {
    if (action === 'need_revision' && !revisionNotes.trim()) {
      setReviewError('Catatan revisi wajib diisi jika meminta revisi.');
      return;
    }

    setReviewError(null);
    setIsReviewing(true);
    try {
      const res = await api.post(`/tasks/${detail.id}/review`, {
        action,
        revision_notes: action === 'need_revision' ? revisionNotes.trim() : null,
        save_to_references: saveToReferences,
      });

      const updatedTask = res.data?.data;
      setDetailState({ id: detail.id, data: updatedTask });
      setShowRevisionForm(false);
      setRevisionNotes('');
      toast.success(
        action === 'approve'
          ? 'Tugas berhasil di-Approve!'
          : 'Tugas telah dikembalikan untuk revisi.'
      );
      if (onTaskUpdated) onTaskUpdated(updatedTask);
    } catch (err) {
      const msg = err?.response?.data?.message || 'Gagal memproses review tugas.';
      setReviewError(msg);
      toast.error(msg);
    } finally {
      setIsReviewing(false);
    }
  };

  const workspaceUrl = `/jobdesk/${
    detail.event?.name
      ? detail.event.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '')
      : detail.division?.name
      ? detail.division.name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/(^-|-$)/g, '')
      : 'umum'
  }/${
    (detail.pic?.nickname || detail.pic?.name || pics[0]?.name || 'tim')
      .trim()
      .split(' ')[0]
      .toLowerCase()
      .replace(/[^a-z0-9]+/g, '-')
      .replace(/(^-|-$)/g, '') || 'tim'
  }/${detail.pic_task_number || detail.id}`;

  return (
    <Modal
      isOpen={true}
      onClose={onClose}
      size="xl"
      subtitle="LEMBAR PENGERJAAN & BRIEF"
      title="Detail Job Desk & Lembar Pengerjaan"
      footer={
        <Button variant="white" size="sm" onClick={onClose}>
          Tutup
        </Button>
      }
    >
      <div className="space-y-5 text-xs">
        {isLoadingDetail && <Skeleton variant="text" lines={2} />}

        {/* Judul & Badges */}
        <div className="space-y-2.5 pb-4 border-b border-slate-200">
          <div className="flex flex-wrap items-center gap-1.5">
            <Badge variant="neutral">UNDIKSHA / FORKOM KIP</Badge>
            <Badge variant="outline">
              {detail.type === 'acara'
                ? `Acara: ${detail.event?.name || '-'}`
                : `Divisi: ${detail.division?.name || 'Humas & Media Kreatif'}`}
            </Badge>
            <Badge variant={detail.status === 'approved' ? 'success' : 'primary'}>
              {statusMeta.label}
            </Badge>
            <Badge variant={detail.priority === 'kritis' ? 'danger' : 'secondary'}>
              Prioritas: {priorityMeta.label}
            </Badge>
            <Badge variant={detail.risk_status === 'Overdue' ? 'danger' : 'warning'}>
              Risiko: {riskMeta.label}
            </Badge>
          </div>

          <Heading level={3} className="text-base">
            {detail.name}
          </Heading>

          {(detail.category || detail.category_key) && (
            <div className="inline-flex items-center gap-1.5 text-[11px] font-mono text-slate-600">
              <Tag className="size-3.5 text-[#F97316]" />
              <span>
                {detail.category || detail.category_key}
                {(detail.subcategory || detail.subcategory_key) &&
                  ` / ${detail.subcategory || detail.subcategory_key}`}
              </span>
            </div>
          )}

          <div className="pt-1">
            <a href={workspaceUrl} target="_blank" rel="noreferrer">
              <Button
                variant="black"
                size="sm"
                leftIcon={<ExternalLink className="size-3.5" />}
              >
                Buka Landing Page Workspace PIC
              </Button>
            </a>
          </div>
        </div>

        {/* PIC, Koordinator & Deadline */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div className="p-3 bg-slate-50 border border-slate-200 space-y-1">
            <Text variant="label" className="flex items-center gap-1 text-[10px] text-slate-500">
              <UserCheck className="size-3.5 text-[#0C8C5E]" />
              <span>PIC Pelaksana</span>
            </Text>
            <div className="font-semibold text-slate-900">
              {pics.length > 0 ? pics.map((p) => p.name).join(', ') : 'Belum ditugaskan'}
            </div>
          </div>

          <div className="p-3 bg-slate-50 border border-slate-200 space-y-1">
            <Text variant="label" className="flex items-center gap-1 text-[10px] text-slate-500">
              <Users className="size-3.5 text-slate-700" />
              <span>Koordinator</span>
            </Text>
            <div className="font-semibold text-slate-900">
              {detail.coordinator?.name || '-'}
            </div>
          </div>

          <div className="p-3 bg-slate-50 border border-slate-200 space-y-1">
            <Text variant="label" className="flex items-center gap-1 text-[10px] text-slate-500">
              <CalendarClock className="size-3.5 text-[#F97316]" />
              <span>Tenggat Waktu</span>
            </Text>
            <Text
              variant="mono"
              className={
                detail.deadline ? 'font-semibold text-slate-900' : 'font-medium text-[#F97316]'
              }
            >
              {formatDeadline(detail.deadline)}
            </Text>
          </div>
        </div>

        {/* Referensi Terkait */}
        {reference && (
          <div className="p-3 bg-[#F97316]/10 border border-[#F97316]/30 space-y-2">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-1.5 font-bold text-slate-900">
                <Archive className="size-3.5 text-[#F97316]" />
                <span>Referensi Arsip Terhubung</span>
              </div>
              <Badge variant="secondary">{reference.year || '2025'}</Badge>
            </div>
            <div className="text-[11px] text-slate-800">
              <span className="font-semibold">{reference.title}</span>
              {reference.event_name && ` • ${reference.event_name}`}
            </div>
            {reference.drive_url && (
              <a
                href={reference.drive_url}
                target="_blank"
                rel="noreferrer"
                className="inline-flex items-center gap-1 text-[10px] font-mono text-[#F97316] hover:underline"
              >
                <FolderOpen className="size-3 shrink-0" />
                <span>Buka Folder Google Drive Referensi</span>
              </a>
            )}
          </div>
        )}

        {/* Brief & Copywriting */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <Card>
            <CardContent className="p-3.5 space-y-1.5">
              <Text variant="label" className="text-[10px] text-slate-500">
                Deskripsi Brief
              </Text>
              <p className="text-slate-700 whitespace-pre-line leading-relaxed">
                {detail.description || 'Belum ada deskripsi brief tambahan.'}
              </p>
            </CardContent>
          </Card>

          <Card>
            <CardContent className="p-3.5 space-y-1.5">
              <Text variant="label" className="text-[10px] text-slate-500">
                Redaksi / Copywriting
              </Text>
              <p className="text-slate-700 whitespace-pre-line leading-relaxed font-mono text-[11px]">
                {detail.copywriting || 'Belum ada teks copywriting / redaksi.'}
              </p>
            </CardContent>
          </Card>
        </div>

        {/* Visual & Palet Warna */}
        <div className="p-3.5 bg-slate-50 border border-slate-200 space-y-3">
          <Text variant="label" className="flex items-center gap-1.5 text-[10px] text-slate-700">
            <Palette className="size-3.5 text-[#F97316]" />
            <span>Palet Warna &amp; Arahan Visual</span>
          </Text>

          {colorPalette.length > 0 ? (
            <div className="grid grid-cols-2 sm:grid-cols-4 gap-2">
              {colorPalette.map((hex) => (
                <ColorSwatch
                  key={hex}
                  hex={hex}
                  onCopied={(c) => toast.success(`Warna ${c} disalin!`)}
                />
              ))}
            </div>
          ) : (
            <Text variant="muted">Belum ada palet warna khusus.</Text>
          )}

          <div className="text-slate-700 whitespace-pre-line">
            {detail.visual_direction ||
              detail.visual_direction_override ||
              'Belum ada arahan visual tambahan.'}
          </div>
        </div>

        {/* Tautan Brief, Desain & Drive */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3">
          {[
            { title: 'Link Redaksi', links: redactionLinks, icon: Link2 },
            { title: 'Referensi Desain', links: designRefLinks, icon: Link2 },
            { title: 'Folder Google Drive', links: driveRefLinks, icon: FolderOpen },
          ].map((group) => {
            const IconComp = group.icon;
            return (
              <Card key={group.title}>
                <CardContent className="p-3 space-y-2">
                  <Text variant="label" className="flex items-center gap-1.5 text-[10px] text-slate-500">
                    <IconComp className="size-3.5 text-[#0C8C5E]" />
                    <span>{group.title}</span>
                  </Text>
                  {group.links.length === 0 ? (
                    <Text variant="muted">Belum ada tautan.</Text>
                  ) : (
                    <ul className="space-y-1">
                      {group.links.map((url, idx) => (
                        <li key={`${url}-${idx}`}>
                          <a
                            href={url}
                            target="_blank"
                            rel="noopener noreferrer"
                            className="inline-flex items-center gap-1 text-[11px] font-mono text-[#0C8C5E] hover:underline break-all"
                          >
                            <ExternalLink className="size-3 shrink-0" />
                            <span>Buka Tautan #{idx + 1}</span>
                          </a>
                        </li>
                      ))}
                    </ul>
                  )}
                </CardContent>
              </Card>
            );
          })}
        </div>

        {/* Catatan Revisi Aktif */}
        {detail.revision_notes && (
          <Alert variant="warning" title="Catatan Revisi dari Koordinator">
            <span className="whitespace-pre-line">{detail.revision_notes}</span>
          </Alert>
        )}

        {/* PANEL SERAHKAN HASIL PEKERJAAN */}
        {(isPic || isCoordinator) && (
          <div className="p-4 border border-[#0C8C5E]/40 bg-[#0C8C5E]/5 space-y-3">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <UploadCloud className="size-4 text-[#0C8C5E]" />
                <Heading level={4} className="text-xs uppercase tracking-wider">
                  Serahkan Hasil Pekerjaan (PIC)
                </Heading>
              </div>
              {detail.result_design_url && (
                <a
                  href={detail.result_design_url}
                  target="_blank"
                  rel="noreferrer"
                  className="inline-flex items-center gap-1 text-[11px] font-mono text-[#0C8C5E] hover:underline font-semibold"
                >
                  <ExternalLink className="size-3" />
                  <span>Lihat Hasil Terakhir</span>
                </a>
              )}
            </div>

            {submitResultError && <Alert variant="danger">{submitResultError}</Alert>}

            <form onSubmit={handleSubmitWork} className="space-y-3">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <Input
                  label="Tautan Hasil Desain (Drive / Canva)"
                  type="url"
                  required
                  value={submitResultUrl}
                  onChange={(e) => setSubmitResultUrl(e.target.value)}
                  placeholder="https://canva.com/design/... atau Google Drive"
                />

                <Input
                  label="Tautan File Mentah / Source (Opsional)"
                  type="url"
                  value={submitSourceUrl}
                  onChange={(e) => setSubmitSourceUrl(e.target.value)}
                  placeholder="https://drive.google.com/... (PSD/AI/Figma)"
                />
              </div>

              <Input
                label="Catatan Penyerahan / Pesan ke Koordinator (Opsional)"
                value={submitNotes}
                onChange={(e) => setSubmitNotes(e.target.value)}
                placeholder="Contoh: Sudah disesuaikan dengan palet warna dan logo FORKOM KIP."
              />

              <div className="flex justify-end">
                <Button
                  type="submit"
                  variant="primary"
                  size="sm"
                  loading={isSubmittingResult}
                  leftIcon={<Send className="size-3.5" />}
                >
                  Serahkan Hasil Pekerjaan
                </Button>
              </div>
            </form>
          </div>
        )}

        {/* PANEL APPROVAL & REVIEW */}
        {isCoordinator && (
          <div className="p-4 border border-[#F97316]/40 bg-[#F97316]/5 space-y-3">
            <div className="flex items-center justify-between">
              <div className="flex items-center gap-2">
                <UserCheck className="size-4 text-[#F97316]" />
                <Heading level={4} className="text-xs uppercase tracking-wider">
                  Panel Review &amp; Approval Koordinator
                </Heading>
              </div>
              <Badge variant="neutral">Koordinator Mode</Badge>
            </div>

            {reviewError && <Alert variant="danger">{reviewError}</Alert>}

            {showRevisionForm ? (
              <div className="space-y-3 p-3 bg-white border border-slate-300">
                <Textarea
                  label="Tulis Catatan Revisi Spesifik untuk PIC"
                  required
                  rows={3}
                  value={revisionNotes}
                  onChange={(e) => setRevisionNotes(e.target.value)}
                  placeholder="Contoh: Tolong sesuaikan logo Undiksha di pojok kiri atas dan pertebal tanggal kegiatan."
                />
                <div className="flex items-center justify-end gap-2">
                  <Button
                    variant="white"
                    size="sm"
                    onClick={() => setShowRevisionForm(false)}
                  >
                    Batal
                  </Button>
                  <Button
                    variant="secondary"
                    size="sm"
                    loading={isReviewing}
                    disabled={!revisionNotes.trim()}
                    onClick={() => handleReview('need_revision')}
                  >
                    Kirim Catatan Revisi
                  </Button>
                </div>
              </div>
            ) : (
              <div className="flex flex-wrap items-center justify-between gap-3 pt-1">
                <Checkbox
                  label="Arsipkan ke Bank Referensi Desain jika di-Approve"
                  checked={saveToReferences}
                  onChange={setSaveToReferences}
                />

                <div className="flex items-center gap-2">
                  <Button
                    variant="secondary"
                    size="sm"
                    onClick={() => setShowRevisionForm(true)}
                  >
                    Minta Revisi
                  </Button>
                  <Button
                    variant="success"
                    size="sm"
                    loading={isReviewing}
                    leftIcon={<Check className="size-3.5" />}
                    onClick={() => handleReview('approve')}
                  >
                    Setujui (Approve)
                  </Button>
                </div>
              </div>
            )}
          </div>
        )}

        {/* Riwayat Upload */}
        {uploads.length > 0 && (
          <Card>
            <CardHeader className="px-3.5 py-2.5">
              <CardTitle className="font-mono text-[10px] uppercase">
                Riwayat Berkas &amp; Versi Pengerjaan ({uploads.length})
              </CardTitle>
            </CardHeader>
            <CardContent className="p-2">
              <ul className="divide-y divide-slate-100 max-h-48 overflow-y-auto">
                {uploads.map((up) => (
                  <li key={up.id} className="p-2 flex items-center justify-between gap-2">
                    <div>
                      <div className="font-semibold text-slate-900 flex items-center gap-2">
                        <Badge variant="neutral">v{up.version_number}</Badge>
                        <span>{up.uploaded_by?.name || 'PIC'}</span>
                        <Text variant="mono" className="text-[10px] text-slate-400">
                          {formatDateTime(up.created_at)}
                        </Text>
                      </div>
                      {up.notes && (
                        <Text variant="muted" className="text-[11px] mt-0.5">
                          {up.notes}
                        </Text>
                      )}
                    </div>
                    {up.file_url && (
                      <a href={up.file_url} target="_blank" rel="noreferrer">
                        <Button
                          variant="white"
                          size="sm"
                          leftIcon={<ExternalLink className="size-3" />}
                        >
                          Buka
                        </Button>
                      </a>
                    )}
                  </li>
                ))}
              </ul>
            </CardContent>
          </Card>
        )}

        {/* Checklist & Log Aktivitas */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <Card>
            <CardHeader className="px-3.5 py-2.5">
              <CardTitle className="font-mono text-[10px] uppercase flex items-center gap-1.5">
                <CheckSquare className="size-3.5 text-[#0C8C5E]" />
                <span>Checklist Interaktif ({checklists.length})</span>
              </CardTitle>
            </CardHeader>
            <CardContent className="p-0">
              <form
                onSubmit={handleAddChecklist}
                className="p-2 border-b border-slate-100 flex gap-1.5"
              >
                <Input
                  value={newChecklistLabel}
                  onChange={(e) => setNewChecklistLabel(e.target.value)}
                  placeholder="+ Tambah butir checklist..."
                  wrapperClassName="flex-1"
                  className="h-8"
                />
                <IconButton
                  type="submit"
                  variant="black"
                  size="sm"
                  loading={isAddingChecklist}
                  disabled={!newChecklistLabel.trim()}
                  icon={<Plus className="size-3.5" />}
                  label="Tambah butir checklist"
                />
              </form>

              {checklists.length === 0 ? (
                <div className="p-3.5 text-slate-500">Belum ada item checklist.</div>
              ) : (
                <ul className="divide-y divide-slate-100 p-2">
                  {checklists.map((chk) => (
                    <li key={chk.id} className="p-2 flex items-center justify-between gap-2">
                      <Checkbox
                        checked={Boolean(chk.is_done)}
                        onChange={() => handleToggleChecklist(chk.id)}
                        label={
                          <span
                            className={
                              chk.is_done ? 'line-through text-slate-400' : 'text-slate-800'
                            }
                          >
                            {chk.label}
                          </span>
                        }
                      />
                      <IconButton
                        variant="danger"
                        size="sm"
                        icon={<Trash2 className="size-3" />}
                        label="Hapus checklist"
                        onClick={() => handleDeleteChecklist(chk.id)}
                        className="size-6 border-0"
                      />
                    </li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>

          <Card>
            <CardHeader className="px-3.5 py-2.5">
              <CardTitle className="font-mono text-[10px] uppercase flex items-center gap-1.5">
                <Activity className="size-3.5 text-[#F97316]" />
                <span>Log Aktivitas ({logs.length})</span>
              </CardTitle>
            </CardHeader>
            <CardContent className="p-0">
              {logs.length === 0 ? (
                <div className="p-3.5 text-slate-500">Belum ada riwayat perubahan.</div>
              ) : (
                <ul className="divide-y divide-slate-100 p-2 max-h-56 overflow-y-auto">
                  {logs.map((log) => (
                    <li key={log.id} className="p-2 space-y-0.5">
                      <div className="font-semibold text-slate-900 flex items-center justify-between gap-2">
                        <span>
                          {log.changed_by?.name || 'Sistem'} &bull;{' '}
                          <span className="font-mono text-[#0C8C5E]">{log.to_status}</span>
                        </span>
                        <Text variant="mono" className="text-[10px] text-slate-400">
                          {formatDateTime(log.created_at)}
                        </Text>
                      </div>
                      {log.note && (
                        <Text variant="muted" className="text-[11px]">
                          {log.note}
                        </Text>
                      )}
                    </li>
                  ))}
                </ul>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </Modal>
  );
}
