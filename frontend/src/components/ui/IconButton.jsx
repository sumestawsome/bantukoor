import { Loader2 } from 'lucide-react';
import { cn } from '@/lib/cn';

const VARIANT_CLASSES = {
  primary: 'bg-[#0C8C5E] text-white border border-[#0C8C5E] hover:bg-[#09734D]',
  white: 'bg-white text-slate-700 border border-slate-300 hover:bg-slate-50 hover:border-slate-900 hover:text-slate-900',
  black: 'bg-[#0F172A] text-white border border-[#0F172A] hover:bg-black',
  outline: 'bg-transparent text-slate-700 border border-slate-300 hover:border-slate-900 hover:text-slate-900',
  danger: 'bg-white text-red-600 border border-slate-300 hover:bg-red-50 hover:border-red-600',
};

const SIZE_CLASSES = {
  sm: 'size-8',
  md: 'size-9',
  lg: 'size-10',
};

/**
 * Tombol ikon persegi tajam untuk aksi cepat (edit, hapus, salin, buka link).
 */
export default function IconButton({
  icon,
  children,
  variant = 'white',
  size = 'md',
  type = 'button',
  loading = false,
  disabled = false,
  label = 'Aksi',
  className = '',
  ...props
}) {
  const isDisabled = disabled || loading;

  return (
    <button
      type={type}
      disabled={isDisabled}
      aria-label={props['aria-label'] || label}
      title={props.title || label}
      className={cn(
        'inline-flex items-center justify-center rounded-none shadow-none transition-colors duration-150 cursor-pointer focus:outline-none focus:ring-2 focus:ring-[#0C8C5E]/30 disabled:opacity-50 disabled:cursor-not-allowed shrink-0',
        VARIANT_CLASSES[variant] || VARIANT_CLASSES.white,
        SIZE_CLASSES[size] || SIZE_CLASSES.md,
        className
      )}
      {...props}
    >
      {loading ? <Loader2 className="size-4 animate-spin" /> : icon || children}
    </button>
  );
}
