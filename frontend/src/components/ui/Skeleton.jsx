import { cn } from '@/lib/cn';

/**
 * Placeholder loading persegi tajam (rounded-none) saat mengambil data API.
 */
export default function Skeleton({
  variant = 'rect', // 'rect' | 'text' | 'card'
  className = '',
  lines = 3,
}) {
  if (variant === 'text') {
    return (
      <div className={cn('space-y-2', className)}>
        {Array.from({ length: lines }).map((_, idx) => (
          <div
            key={idx}
            className={cn(
              'h-3 bg-slate-200 animate-pulse rounded-none',
              idx === lines - 1 ? 'w-2/3' : 'w-full'
            )}
          />
        ))}
      </div>
    );
  }

  if (variant === 'card') {
    return (
      <div className={cn('p-4 border border-slate-200 bg-white space-y-3 rounded-none', className)}>
        <div className="h-4 w-1/3 bg-slate-200 animate-pulse rounded-none" />
        <div className="h-8 w-1/2 bg-slate-200 animate-pulse rounded-none" />
        <div className="h-3 w-full bg-slate-100 animate-pulse rounded-none" />
      </div>
    );
  }

  return <div className={cn('bg-slate-200 animate-pulse rounded-none', className)} />;
}
