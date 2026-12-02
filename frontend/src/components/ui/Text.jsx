import { cn } from '@/lib/cn';

const VARIANT_CLASSES = {
  body: 'text-sm text-slate-800 leading-relaxed font-sans',
  muted: 'text-xs text-slate-500 leading-relaxed font-sans',
  lead: 'text-base text-slate-600 leading-relaxed font-sans',
  mono: 'text-xs font-mono tabular-nums text-slate-700',
  label: 'text-[11px] font-mono uppercase tracking-wider font-semibold text-slate-600',
};

/**
 * Komponen teks standar BantuKoor dengan dukungan Sora body dan monospaced tabular-nums.
 */
export default function Text({
  variant = 'body',
  as: Component = 'p',
  children,
  className = '',
  ...props
}) {
  return (
    <Component
      className={cn(VARIANT_CLASSES[variant] || VARIANT_CLASSES.body, className)}
      {...props}
    >
      {children}
    </Component>
  );
}
