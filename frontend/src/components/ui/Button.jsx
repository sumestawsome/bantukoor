import { Loader2 } from 'lucide-react';
import { cn } from '@/lib/cn';

const VARIANT_CLASSES = {
  primary: 'bg-[#0C8C5E] text-white border border-[#0C8C5E] hover:bg-[#09734D] active:bg-[#075C3E]',
  secondary: 'bg-[#F97316] text-white border border-[#F97316] hover:bg-[#EA580C] active:bg-[#C2410C]',
  white: 'bg-white text-slate-900 border border-slate-300 hover:bg-slate-50 hover:border-slate-900',
  black: 'bg-[#0F172A] text-white border border-[#0F172A] hover:bg-black',
  outline: 'bg-transparent text-slate-900 border border-slate-900 hover:bg-slate-900 hover:text-white',
  ghost: 'bg-transparent text-slate-700 border border-transparent hover:bg-slate-100 hover:text-slate-900',
  success: 'bg-emerald-600 text-white border border-emerald-600 hover:bg-emerald-700',
  danger: 'bg-red-600 text-white border border-red-600 hover:bg-red-700',
};

const SIZE_CLASSES = {
  sm: 'h-8 px-3 text-xs gap-1.5',
  md: 'h-10 px-4 text-xs gap-2',
  lg: 'h-11 px-5 text-sm gap-2',
};

/**
 * Tombol utama BantuKoor bergaya tajam (rounded-none, shadow-none).
 */
export default function Button({
  children,
  variant = 'primary',
  size = 'md',
  type = 'button',
  loading = false,
  isLoading = false,
  disabled = false,
  leftIcon = null,
  rightIcon = null,
  fullWidth = false,
  className = '',
  ...props
}) {
  const activeLoading = Boolean(loading || isLoading);
  const isDisabled = disabled || activeLoading;

  return (
    <button
      type={type}
      disabled={isDisabled}
      className={cn(
        'inline-flex items-center justify-center rounded-none shadow-none font-bold font-sans transition-colors duration-150 cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#0C8C5E]/30 disabled:opacity-50 disabled:cursor-not-allowed whitespace-nowrap',
        VARIANT_CLASSES[variant] || VARIANT_CLASSES.primary,
        SIZE_CLASSES[size] || SIZE_CLASSES.md,
        fullWidth && 'w-full',
        className
      )}
      {...props}
    >
      {activeLoading ? (
        <Loader2 className="size-3.5 animate-spin shrink-0" />
      ) : leftIcon ? (
        <span className="inline-flex shrink-0">{leftIcon}</span>
      ) : null}
      {children ? <span>{children}</span> : null}
      {!activeLoading && rightIcon ? (
        <span className="inline-flex shrink-0">{rightIcon}</span>
      ) : null}
    </button>
  );
}
