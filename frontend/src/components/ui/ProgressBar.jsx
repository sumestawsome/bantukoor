import { cn } from '@/lib/cn';

const COLOR_CLASSES = {
  primary: 'bg-[#0C8C5E]',
  secondary: 'bg-[#F97316]',
  black: 'bg-[#0F172A]',
  success: 'bg-emerald-600',
};

const HEIGHT_CLASSES = {
  sm: 'h-1.5',
  md: 'h-2.5',
  lg: 'h-3.5',
};

/**
 * Bilah progres datar persegi (rounded-none) dengan persentase tabular-nums.
 */
export default function ProgressBar({
  label = '',
  value = 0,
  max = 100,
  color = 'primary',
  size = 'md',
  showValue = true,
  className = '',
}) {
  const safeMax = max > 0 ? max : 100;
  const percent = Math.min(100, Math.max(0, Math.round((Number(value) / safeMax) * 100)));

  return (
    <div className={cn('w-full space-y-1.5', className)}>
      {(label || showValue) && (
        <div className="flex items-center justify-between gap-2 text-xs">
          {label ? (
            <span className="font-mono uppercase tracking-wider text-[10px] font-semibold text-slate-600">
              {label}
            </span>
          ) : (
            <span />
          )}
          {showValue ? (
            <span className="font-mono font-bold text-slate-900 tabular-nums">{percent}%</span>
          ) : null}
        </div>
      )}
      <div
        role="progressbar"
        aria-valuenow={percent}
        aria-valuemin={0}
        aria-valuemax={100}
        className={cn(
          'w-full bg-slate-200 border border-slate-300 rounded-none overflow-hidden',
          HEIGHT_CLASSES[size] || HEIGHT_CLASSES.md
        )}
      >
        <div
          className={cn(
            'h-full rounded-none transition-all duration-300',
            COLOR_CLASSES[color] || COLOR_CLASSES.primary
          )}
          style={{ width: `${percent}%` }}
        />
      </div>
    </div>
  );
}
