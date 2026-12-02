import { ChevronRight } from 'lucide-react';
import { Link } from 'react-router-dom';
import { cn } from '@/lib/cn';

/**
 * Jejak navigasi hierarkis BantuKoor bergaya sharp monospaced.
 */
export default function Breadcrumb({ items = [], className = '' }) {
  return (
    <nav aria-label="Breadcrumb" className={cn('flex flex-wrap items-center gap-1.5 text-xs', className)}>
      {items.map((item, idx) => {
        const isLast = idx === items.length - 1;
        return (
          <div key={`${item.label}-${idx}`} className="inline-flex items-center gap-1.5">
            {idx > 0 ? <ChevronRight className="size-3.5 text-slate-400 shrink-0" /> : null}
            {item.to && !isLast ? (
              <Link
                to={item.to}
                className="font-mono text-[11px] uppercase tracking-wider text-slate-500 hover:text-[#0C8C5E] transition-colors"
              >
                {item.label}
              </Link>
            ) : (
              <span
                className={cn(
                  'font-mono text-[11px] uppercase tracking-wider',
                  isLast ? 'font-bold text-slate-900' : 'text-slate-500'
                )}
              >
                {item.label}
              </span>
            )}
          </div>
        );
      })}
    </nav>
  );
}
