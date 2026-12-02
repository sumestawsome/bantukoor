import { AlertTriangle } from 'lucide-react';
import Button from './Button';
import Modal from './Modal';

/**
 * Dialog konfirmasi aksi destruktif seperti hapus tugas, acara, atau anggota.
 */
export default function ConfirmDialog({
  isOpen = false,
  onClose,
  onConfirm,
  title = 'Konfirmasi Tindakan',
  description = 'Apakah Anda yakin ingin melanjutkan tindakan ini? Perubahan tidak dapat dibatalkan.',
  variant = 'danger',
  confirmLabel = 'Ya, Lanjutkan',
  cancelLabel = 'Batal',
  loading = false,
}) {
  const iconTone =
    variant === 'danger'
      ? 'bg-red-50 text-red-600 border-red-300'
      : variant === 'warning'
      ? 'bg-amber-50 text-[#F97316] border-[#F97316]/40'
      : 'bg-[#0C8C5E]/10 text-[#0C8C5E] border-[#0C8C5E]/40';

  const confirmVariant =
    variant === 'danger' ? 'danger' : variant === 'warning' ? 'secondary' : 'primary';

  return (
    <Modal
      isOpen={isOpen}
      onClose={onClose}
      title={title}
      subtitle="KONFIRMASI KEAMANAN"
      size="sm"
      footer={
        <>
          <Button variant="white" size="sm" onClick={onClose} disabled={loading}>
            {cancelLabel}
          </Button>
          <Button variant={confirmVariant} size="sm" onClick={onConfirm} loading={loading}>
            {confirmLabel}
          </Button>
        </>
      }
    >
      <div className="flex items-start gap-3.5">
        <span
          className={`inline-flex items-center justify-center size-10 border rounded-none shrink-0 ${iconTone}`}
        >
          <AlertTriangle className="size-5" />
        </span>
        <p className="text-xs text-slate-600 leading-relaxed">{description}</p>
      </div>
    </Modal>
  );
}
