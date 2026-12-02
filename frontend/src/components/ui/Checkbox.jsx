import { useId } from 'react';
import { Check } from 'lucide-react';
import { cn } from '@/lib/cn';

/**
 * Kotak centang tajam (rounded-none) dengan label & sub-deskripsi.
 */
export default function Checkbox({
  id,
  label = '',
  description = '',
  checked = false,
  onChange,
  disabled = false,
  className = '',
  ...props
}) {
  const autoId = useId();
  const checkboxId = id || autoId;

  const handleChange = (e) => {
    if (disabled) return;
    onChange?.(e.target.checked, e);
  };

  return (
    <label
      htmlFor={checkboxId}
      className={cn(
        'inline-flex items-start gap-2.5 select-none',
        disabled ? 'opacity-50 cursor-not-allowed' : 'cursor-pointer',
        className
      )}
    >
      <span className="relative inline-flex items-center justify-center mt-0.5 shrink-0">
        <input
          id={checkboxId}
          type="checkbox"
          checked={Boolean(checked)}
          onChange={handleChange}
          disabled={disabled}
          className="peer sr-only"
          {...props}
        />
        <span
          className={cn(
            'size-4 border rounded-none flex items-center justify-center transition-colors duration-150',
            checked
              ? 'bg-[#0C8C5E] border-[#0C8C5E] text-white'
              : 'bg-white border-slate-400 peer-focus:border-[#0C8C5E]'
          )}
        >
          {checked ? <Check className="size-3 stroke-[3]" /> : null}
        </span>
      </span>

      {(label || description) && (
        <span className="space-y-0.5 leading-tight">
          {label ? <span className="block text-xs font-semibold text-slate-900">{label}</span> : null}
          {description ? (
            <span className="block text-[11px] text-slate-500 leading-snug">{description}</span>
          ) : null}
        </span>
      )}
    </label>
  );
}
