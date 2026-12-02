import { cn } from '@/lib/cn';

const TONE_MAP = {
  primary: 'bg-[#0C8C5E]/10 text-[#0C8C5E] border-[#0C8C5E]/30',
  secondary: 'bg-[#F97316]/10 text-[#F97316] border-[#F97316]/30',
  black: 'bg-[#0F172A] text-white border-[#0F172A]',
  neutral: 'bg-slate-100 text-slate-700 border-slate-300',
  danger: 'bg-red-50 text-red-600 border-red-300',
};

const VALUE_TONE_MAP = {
  primary: 'text-[#0C8C5E]',
  secondary: 'text-[#F97316]',
  black: 'text-slate-900',
  neutral: 'text-slate-900',
  danger: 'text-red-600',
};

/**
 * Kartu KPI ringkas dengan ikon kotak persegi di kanan atas dan angka tabular-nums.
 */
export default function StatCard({
  label = '',
  value = '0',
  hint = '',
  icon = null,
  tone = 'primary',
  trend = '',
  className = '',
}) {
  return (
    <div
      className={cn(
        'bg-white border border-slate-200 rounded-none shadow-none p-4 flex items-start justify-between gap-3 hover:border-slate-900 transition-colors',
        className
      )}
    >
      <div className="min-w-0">
        <div className="text-[10px] font-mono uppercase tracking-wider font-semibold text-slate-500 truncate">
          {label}
        </div>
        <div
          className={cn(
            'text-2xl font-extrabold font-mono tabular-nums tracking-tight mt-1',
            VALUE_TONE_MAP[tone] || VALUE_TONE_MAP.black
          )}
        >
          {value}
        </div>
        {hint ? <div className="text-[11px] text-slate-500 mt-1 truncate">{hint}</div> : null}
        {trend ? (
          <div className="text-[10px] font-mono font-bold text-[#0C8C5E] mt-1">{trend}</div>
        ) : null}
      </div>

      {icon ? (
        <div
          className={cn(
            'size-9 border rounded-none flex items-center justify-center shrink-0',
            TONE_MAP[tone] || TONE_MAP.primary
          )}
        >
          {icon}
        </div>
      ) : null}
    </div>
  );
}
