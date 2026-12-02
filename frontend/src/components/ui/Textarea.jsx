import { forwardRef, useId } from 'react';
import { cn } from '@/lib/cn';

/**
 * Input multi-baris untuk brief tugas, copywriting, dan catatan revisi dengan counter opsional.
 */
const Textarea = forwardRef(function Textarea(
  {
    id,
    label = '',
    hint = '',
    error = '',
    required = false,
    rows = 3,
    showCount = false,
    maxLength,
    value,
    className = '',
    wrapperClassName = '',
    ...props
  },
  ref
) {
  const autoId = useId();
  const textareaId = id || autoId;
  const currentLen = typeof value === 'string' ? value.length : 0;

  return (
    <div className={cn('space-y-1.5', wrapperClassName)}>
      {(label || showCount) && (
        <div className="flex items-center justify-between gap-2">
          {label ? (
            <label
              htmlFor={textareaId}
              className="block text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700"
            >
              {label}
              {required ? <span className="text-red-600 ml-1">*</span> : null}
            </label>
          ) : (
            <span />
          )}

          {showCount ? (
            <span className="text-[10px] font-mono tabular-nums text-slate-500">
              {currentLen}
              {maxLength ? `/${maxLength}` : ' karakter'}
            </span>
          ) : null}
        </div>
      )}

      <textarea
        ref={ref}
        id={textareaId}
        rows={rows}
        required={required}
        maxLength={maxLength}
        value={value}
        aria-invalid={Boolean(error)}
        className={cn(
          'w-full px-3 py-2.5 bg-white border rounded-none shadow-none text-xs font-sans text-slate-900 placeholder:text-slate-400 leading-relaxed transition-colors focus:outline-none disabled:bg-slate-100 disabled:text-slate-500',
          error
            ? 'border-red-600 focus:border-red-700'
            : 'border-slate-300 focus:border-[#0C8C5E]',
          className
        )}
        {...props}
      />

      {error ? (
        <p className="text-[11px] font-medium text-red-600">{error}</p>
      ) : hint ? (
        <p className="text-[11px] text-slate-500">{hint}</p>
      ) : null}
    </div>
  );
});

export default Textarea;
