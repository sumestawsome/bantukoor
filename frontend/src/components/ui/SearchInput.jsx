import { Search, X } from 'lucide-react';
import { cn } from '@/lib/cn';

/**
 * Kolom pencarian instan dengan ikon Search di kiri dan tombol X reset cepat di kanan.
 */
export default function SearchInput({
  value = '',
  onChange,
  onClear,
  placeholder = 'Cari data...',
  className = '',
  ...props
}) {
  const handleReset = () => {
    if (onClear) {
      onClear();
    } else {
      onChange?.('');
    }
  };

  return (
    <div className={cn('relative w-full', className)}>
      <Search className="size-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2 pointer-events-none" />
      <input
        type="text"
        value={value}
        onChange={(e) => onChange?.(e.target.value, e)}
        placeholder={placeholder}
        className="w-full h-10 pl-9 pr-9 bg-white border border-slate-300 rounded-none shadow-none text-xs font-sans text-slate-900 placeholder:text-slate-400 focus:outline-none focus:border-[#0C8C5E] transition-colors"
        {...props}
      />
      {value ? (
        <button
          type="button"
          onClick={handleReset}
          aria-label="Bersihkan pencarian"
          className="absolute right-2 top-1/2 -translate-y-1/2 p-1 text-slate-400 hover:text-slate-900 hover:bg-slate-100 cursor-pointer"
        >
          <X className="size-3.5" />
        </button>
      ) : null}
    </div>
  );
}
