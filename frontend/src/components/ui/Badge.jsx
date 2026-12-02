import { cn } from '@/lib/cn';

const VARIANT_CLASSES = {
  primary: 'bg-[#0C8C5E]/10 text-[#0C8C5E] border-[#0C8C5E]/40',
  secondary: 'bg-[#F97316]/10 text-[#C2410C] border-[#F97316]/40',
  neutral: 'bg-slate-100 text-slate-700 border-slate-300',
  black: 'bg-[#0F172A] text-white border-[#0F172A]',
  outline: 'bg-white text-slate-800 border-slate-900',
  success: 'bg-emerald-50 text-emerald-800 border-emerald-400',
  warning: 'bg-amber-50 text-amber-800 border-amber-400',
  danger: 'bg-red-50 text-red-700 border-red-400',
};

const SIZE_CLASSES = {
  sm: 'px-2 py-0.5 text-[10px]',
  md: 'px-2.5 py-1 text-[11px]',
};

/**
 * Lencana status & kategori tajam BantuKoor (rounded-none, monospaced uppercase).
 */
export default function Badge({
  children,
  variant = 'neutral',
  size = 'sm',
  icon = null,
  className = '',
  ...props
}) {
  return (
    <span
      className={cn(
        'inline-flex items-center gap-1.5 rounded-none border font-mono font-bold uppercase tracking-wider whitespace-nowrap tabular-nums',
        VARIANT_CLASSES[variant] || VARIANT_CLASSES.neutral,
        SIZE_CLASSES[size] || SIZE_CLASSES.sm,
        className
      )}
      {...props}
    >
      {icon ? <span className="inline-flex shrink-0">{icon}</span> : null}
      <span>{children}</span>
    </span>
  );
}
