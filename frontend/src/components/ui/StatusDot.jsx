import { cn } from '@/lib/cn';

const TONE_MAP = {
  primary: {
    box: 'bg-[#0C8C5E]',
    wrapper: 'bg-[#0C8C5E]/10 border-[#0C8C5E]/30 text-[#0C8C5E]',
  },
  secondary: {
    box: 'bg-[#F97316]',
    wrapper: 'bg-[#F97316]/10 border-[#F97316]/30 text-[#C2410C]',
  },
  success: {
    box: 'bg-emerald-600',
    wrapper: 'bg-emerald-50 border-emerald-300 text-emerald-800',
  },
  warning: {
    box: 'bg-amber-500',
    wrapper: 'bg-amber-50 border-amber-300 text-amber-900',
  },
  danger: {
    box: 'bg-red-600',
    wrapper: 'bg-red-50 border-red-300 text-red-700',
  },
  neutral: {
    box: 'bg-slate-500',
    wrapper: 'bg-slate-100 border-slate-300 text-slate-700',
  },
  black: {
    box: 'bg-[#0F172A]',
    wrapper: 'bg-white border-slate-900 text-slate-900',
  },
};

/**
 * Indikator status monospaced dengan kotak persegi tajam 0px (tanpa lingkaran).
 */
export default function StatusDot({
  label,
  tone = 'primary',
  pulse = false,
  bordered = true,
  className = '',
}) {
  const styles = TONE_MAP[tone] || TONE_MAP.primary;

  return (
    <span
      className={cn(
        'inline-flex items-center gap-2 rounded-none font-mono text-[11px] font-bold uppercase tracking-wider whitespace-nowrap',
        bordered ? `px-2.5 py-1 border ${styles.wrapper}` : 'text-slate-800',
        className
      )}
    >
      <span className="relative flex size-2 shrink-0">
        {pulse ? (
          <span
            className={cn('absolute inset-0 opacity-60 animate-ping rounded-none', styles.box)}
          />
        ) : null}
        <span className={cn('relative inline-block size-2 rounded-none', styles.box)} />
      </span>
      <span>{label}</span>
    </span>
  );
}
