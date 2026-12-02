import { AlertCircle, AlertTriangle, CheckCircle2, Info, X } from 'lucide-react';
import { cn } from '@/lib/cn';

const VARIANT_CONFIG = {
  info: {
    container: 'bg-slate-50 border-slate-900 text-slate-900',
    iconColor: 'text-slate-900',
    Icon: Info,
  },
  success: {
    container: 'bg-emerald-50 border-[#0C8C5E] text-emerald-950',
    iconColor: 'text-[#0C8C5E]',
    Icon: CheckCircle2,
  },
  warning: {
    container: 'bg-amber-50 border-[#F97316] text-amber-950',
    iconColor: 'text-[#F97316]',
    Icon: AlertTriangle,
  },
  danger: {
    container: 'bg-red-50 border-red-600 text-red-950',
    iconColor: 'text-red-600',
    Icon: AlertCircle,
  },
};

/**
 * Kotak informasi inline tajam (rounded-none) dengan varian info, success, warning, danger.
 */
export default function Alert({
  variant = 'info',
  title = '',
  children,
  onClose,
  className = '',
}) {
  const cfg = VARIANT_CONFIG[variant] || VARIANT_CONFIG.info;
  const IconComp = cfg.Icon;

  return (
    <div
      role="alert"
      className={cn(
        'p-4 border border-l-4 rounded-none shadow-none flex items-start justify-between gap-3',
        cfg.container,
        className
      )}
    >
      <div className="flex items-start gap-3 min-w-0">
        <IconComp className={cn('size-4 shrink-0 mt-0.5', cfg.iconColor)} />
        <div className="space-y-1 text-xs min-w-0">
          {title ? <div className="font-bold tracking-tight">{title}</div> : null}
          {children ? <div className="leading-relaxed opacity-90">{children}</div> : null}
        </div>
      </div>

      {onClose ? (
        <button
          type="button"
          onClick={onClose}
          aria-label="Tutup peringatan"
          className="p-1 hover:bg-black/5 text-current opacity-70 hover:opacity-100 cursor-pointer shrink-0"
        >
          <X className="size-3.5" />
        </button>
      ) : null}
    </div>
  );
}
