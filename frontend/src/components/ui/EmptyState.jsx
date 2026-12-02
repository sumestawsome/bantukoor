import { Inbox } from 'lucide-react';
import { cn } from '@/lib/cn';

/**
 * Tampilan kosong terstruktur dengan kotak ikon tajam, judul, deskripsi, dan slot aksi CTA.
 */
export default function EmptyState({
  icon = null,
  title = 'Belum Ada Data',
  description = 'Data yang Anda cari belum tersedia saat ini.',
  action = null,
  className = '',
}) {
  return (
    <div
      className={cn(
        'bg-white border border-slate-200 rounded-none shadow-none py-12 px-6 text-center flex flex-col items-center justify-center',
        className
      )}
    >
      <div className="size-12 border border-slate-300 bg-slate-50 text-slate-500 flex items-center justify-center mb-3">
        {icon || <Inbox className="size-6" />}
      </div>
      <h4 className="text-sm font-bold text-slate-900">{title}</h4>
      {description ? (
        <p className="text-xs text-slate-500 mt-1 max-w-md leading-relaxed">{description}</p>
      ) : null}
      {action ? <div className="mt-4">{action}</div> : null}
    </div>
  );
}
