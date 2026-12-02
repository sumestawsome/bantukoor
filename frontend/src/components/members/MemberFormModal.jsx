import { useState } from 'react';
import { Calendar, Plus, Trash2 } from 'lucide-react';
import {
  Alert,
  Button,
  IconButton,
  Input,
  Modal,
  Select,
  Text,
} from '@/components/ui';
import api from '../../lib/api';
import { EVENT_ROLE_OPTIONS } from '../../lib/statusStyles';

function buildInitialForm(member, divisions) {
  const defaultDivisionId =
    member?.division_id ||
    divisions.find((d) => d.slug === 'humas_media_kreatif')?.id ||
    divisions[0]?.id ||
    '';

  const primaryDivMember = member?.division_members?.[0];
  const initialEvents = Array.isArray(member?.event_members)
    ? member.event_members.map((em) => ({
        event_id: String(em.event_id),
        role_in_event: em.role_in_event || 'anggota_sie',
        sie_name: em.sie_name || '',
      }))
    : [];

  return {
    name: member?.name || '',
    email: member?.email || '',
    whatsapp_number: member?.whatsapp_number || '',
    password: '',
    role: member?.global_role || 'anggota',
    division_id: defaultDivisionId ? String(defaultDivisionId) : '',
    role_in_division: primaryDivMember?.role_in_division || 'anggota',
    is_active: member ? Boolean(member.is_active) : true,
    events: initialEvents,
  };
}

export default function MemberFormModal({
  member,
  divisions = [],
  events = [],
  onClose,
  onSaved,
}) {
  const isEdit = Boolean(member);
  const [form, setForm] = useState(() => buildInitialForm(member, divisions));
  const [fieldErrors, setFieldErrors] = useState({});
  const [errorMessage, setErrorMessage] = useState(null);
  const [isSubmitting, setIsSubmitting] = useState(false);

  const handleFieldChange = (name, value) => {
    setForm((prev) => ({ ...prev, [name]: value }));
    if (fieldErrors[name]) {
      setFieldErrors((prev) => {
        const next = { ...prev };
        delete next[name];
        return next;
      });
    }
  };

  const handleAddEventRow = () => {
    const usedIds = new Set(form.events.map((row) => String(row.event_id)));
    const nextEvent =
      events.find((ev) => !usedIds.has(String(ev.id))) || events[0] || null;
    if (!nextEvent) return;

    setForm((prev) => ({
      ...prev,
      events: [
        ...prev.events,
        {
          event_id: String(nextEvent.id),
          role_in_event: 'anggota_sie',
          sie_name: '',
        },
      ],
    }));
  };

  const handleEventRowChange = (index, key, value) => {
    setForm((prev) => ({
      ...prev,
      events: prev.events.map((row, idx) =>
        idx === index ? { ...row, [key]: value } : row
      ),
    }));
  };

  const handleRemoveEventRow = (index) => {
    setForm((prev) => ({
      ...prev,
      events: prev.events.filter((_, idx) => idx !== index),
    }));
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    setErrorMessage(null);
    setFieldErrors({});

    const validEvents = form.events
      .filter((row) => row.event_id && row.role_in_event)
      .map((row) => ({
        event_id: Number(row.event_id),
        role_in_event: row.role_in_event,
        sie_name: row.sie_name.trim() || null,
      }));

    const uniqueIds = new Set(validEvents.map((row) => row.event_id));
    if (uniqueIds.size !== validEvents.length) {
      setErrorMessage('Setiap acara hanya dapat dipilih satu kali per anggota.');
      return;
    }

    const payload = {
      name: form.name.trim(),
      email: form.email.trim(),
      whatsapp_number: form.whatsapp_number.trim() || null,
      role: form.role,
      division_id: form.division_id ? Number(form.division_id) : null,
      role_in_division: form.role_in_division,
      is_active: Boolean(form.is_active),
      events: validEvents,
    };

    if (form.password.trim()) {
      payload.password = form.password;
    }

    setIsSubmitting(true);
    try {
      const res = isEdit
        ? await api.put(`/members/${member.id}`, payload)
        : await api.post('/members', payload);

      const saved = res.data?.data;
      const message =
        res.data?.message ||
        (isEdit ? 'Data anggota berhasil diperbarui.' : 'Anggota baru berhasil ditambahkan.');

      onSaved(saved, message, isEdit);
    } catch (error) {
      const resp = error?.response?.data;
      setErrorMessage(resp?.message || 'Gagal menyimpan data anggota.');
      if (resp?.errors && typeof resp.errors === 'object') {
        setFieldErrors(resp.errors);
      }
      setIsSubmitting(false);
    }
  };

  const getError = (key) => {
    const arr = fieldErrors[key];
    return Array.isArray(arr) && arr.length > 0 ? arr[0] : '';
  };

  return (
    <Modal
      isOpen={true}
      onClose={onClose}
      size="lg"
      subtitle={isEdit ? 'PERBARUI PROFIL & RBAC' : 'TAMBAH ANGGOTA BARU'}
      title={isEdit ? `Edit Anggota: ${member.name}` : 'Formulir Anggota Baru'}
      footer={
        <>
          <Button variant="white" size="sm" onClick={onClose} disabled={isSubmitting}>
            Batal
          </Button>
          <Button
            type="submit"
            form="member-form-modal"
            variant="primary"
            size="sm"
            loading={isSubmitting}
          >
            {isEdit ? 'Simpan Perubahan' : 'Simpan Anggota'}
          </Button>
        </>
      }
    >
      <form id="member-form-modal" onSubmit={handleSubmit} className="space-y-4">
        {errorMessage && (
          <Alert variant="danger" title="Validasi Gagal">
            {errorMessage}
          </Alert>
        )}

        {/* Nama & Email */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <Input
            label="Nama Lengkap"
            required
            value={form.name}
            onChange={(e) => handleFieldChange('name', e.target.value)}
            placeholder="Nama lengkap anggota"
            error={getError('name')}
          />

          <Input
            label="Alamat Email"
            type="email"
            required
            value={form.email}
            onChange={(e) => handleFieldChange('email', e.target.value)}
            placeholder="nama@humediktif.jaya"
            error={getError('email')}
          />
        </div>

        {/* WhatsApp & Password */}
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
          <Input
            label="Nomor WhatsApp (628...)"
            value={form.whatsapp_number}
            onChange={(e) => handleFieldChange('whatsapp_number', e.target.value)}
            placeholder="6281234567890"
            className="font-mono"
            hint="Awalan 08 atau +628 otomatis dinormalisasi ke 628."
            error={getError('whatsapp_number')}
          />

          <Input
            label={isEdit ? 'Kata Sandi Baru (Opsional)' : 'Kata Sandi (Opsional)'}
            type="password"
            minLength={6}
            value={form.password}
            onChange={(e) => handleFieldChange('password', e.target.value)}
            placeholder={
              isEdit
                ? 'Kosongkan jika tidak ingin mengubah'
                : 'Default: password123 jika kosong'
            }
            error={getError('password')}
          />
        </div>

        {/* Role Global, Divisi, & Status */}
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
          <Select
            label="Role Global"
            required
            value={form.role}
            onChange={(e) => handleFieldChange('role', e.target.value)}
            options={[
              { value: 'super_admin', label: 'Super Admin' },
              { value: 'koordinator_divisi', label: 'Koordinator Divisi' },
              { value: 'sekretaris_divisi', label: 'Sekretaris Divisi' },
              { value: 'koordinator_acara', label: 'Koordinator Acara' },
              { value: 'anggota', label: 'Anggota' },
            ]}
          />

          <Select
            label="Divisi"
            placeholder="-- Tanpa Divisi --"
            value={form.division_id}
            onChange={(e) => handleFieldChange('division_id', e.target.value)}
            options={divisions.map((div) => ({
              value: String(div.id),
              label: `${div.slug} (${div.name})`,
            }))}
          />

          <Select
            label="Status Akun"
            value={form.is_active ? '1' : '0'}
            onChange={(e) => handleFieldChange('is_active', e.target.value === '1')}
            options={[
              { value: '1', label: 'Aktif' },
              { value: '0', label: 'Nonaktif' },
            ]}
          />
        </div>

        {/* Penugasan Kepanitiaan Acara */}
        <div className="p-4 bg-slate-50 border border-slate-200 space-y-3">
          <div className="flex flex-wrap items-center justify-between gap-2">
            <div className="flex items-center gap-1.5">
              <Calendar className="size-3.5 text-[#F97316]" />
              <Text variant="label" className="text-slate-800">
                Penugasan Kepanitiaan Acara
              </Text>
            </div>

            <Button
              variant="secondary"
              size="sm"
              leftIcon={<Plus className="size-3.5" />}
              onClick={handleAddEventRow}
              disabled={events.length === 0}
            >
              Tambah Acara
            </Button>
          </div>

          {form.events.length === 0 ? (
            <Text variant="muted" className="text-[11px] py-2">
              Belum ada penugasan acara khusus. Klik Tambah Acara untuk menugaskan ke FGS
              2026 atau acara lainnya.
            </Text>
          ) : (
            <div className="space-y-2.5">
              {form.events.map((row, idx) => (
                <div
                  key={`${idx}-${row.event_id}`}
                  className="grid grid-cols-1 sm:grid-cols-12 gap-2 items-center bg-white p-2.5 border border-slate-200"
                >
                  <div className="sm:col-span-5">
                    <Select
                      value={row.event_id}
                      onChange={(e) =>
                        handleEventRowChange(idx, 'event_id', e.target.value)
                      }
                      aria-label="Pilih acara"
                      options={events.map((ev) => ({
                        value: String(ev.id),
                        label: ev.name,
                      }))}
                    />
                  </div>

                  <div className="sm:col-span-3">
                    <Select
                      value={row.role_in_event}
                      onChange={(e) =>
                        handleEventRowChange(idx, 'role_in_event', e.target.value)
                      }
                      aria-label="Jabatan acara"
                      options={EVENT_ROLE_OPTIONS}
                    />
                  </div>

                  <div className="sm:col-span-3">
                    <Input
                      value={row.sie_name}
                      onChange={(e) =>
                        handleEventRowChange(idx, 'sie_name', e.target.value)
                      }
                      placeholder="Label sie (opsional)"
                    />
                  </div>

                  <div className="sm:col-span-1 flex justify-end">
                    <IconButton
                      variant="danger"
                      size="sm"
                      icon={<Trash2 className="size-3.5" />}
                      label="Hapus baris acara"
                      onClick={() => handleRemoveEventRow(idx)}
                    />
                  </div>
                </div>
              ))}
            </div>
          )}
        </div>
      </form>
    </Modal>
  );
}
