import { cn } from '@/lib/cn';

/**
 * Garis pemisah horizontal tegas dengan opsi label monospaced di tengah.
 */
export default function Divider({ label = '', className = '' }) {
  if (!label) {
    return <hr className={cn('border-0 border-t border-slate-200 my-4', className)} />;
  }

  return (
    <div className={cn('flex items-center gap-3 my-4', className)}>
      <div className="flex-1 border-t border-slate-200" />
      <span className="text-[10px] font-mono font-bold uppercase tracking-widest text-slate-500 whitespace-nowrap">
        {label}
      </span>
      <div className="flex-1 border-t border-slate-200" />
    </div>
  );
}
