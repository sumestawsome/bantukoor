import { forwardRef, useId } from 'react';
import { ChevronDown } from 'lucide-react';
import { cn } from '@/lib/cn';

/**
 * Dropdown select tajam (rounded-none) BantuKoor dengan label, options, dan error.
 */
const Select = forwardRef(function Select(
  {
    id,
    label = '',
    hint = '',
    error = '',
    required = false,
    options = [],
    placeholder = '',
    children,
    className = '',
    wrapperClassName = '',
    ...props
  },
  ref
) {
  const autoId = useId();
  const selectId = id || autoId;

  return (
    <div className={cn('space-y-1.5', wrapperClassName)}>
      {label ? (
        <label
          htmlFor={selectId}
          className="block text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700"
        >
          {label}
          {required ? <span className="text-red-600 ml-1">*</span> : null}
        </label>
      ) : null}

      <div className="relative">
        <select
          ref={ref}
          id={selectId}
          required={required}
          aria-invalid={Boolean(error)}
          className={cn(
            'w-full h-10 pl-3 pr-9 bg-white border rounded-none shadow-none text-xs font-sans font-medium text-slate-900 appearance-none transition-colors focus:outline-none cursor-pointer disabled:bg-slate-100 disabled:text-slate-500 disabled:cursor-not-allowed',
            error
              ? 'border-red-600 focus:border-red-700'
              : 'border-slate-300 focus:border-[#0C8C5E]',
            className
          )}
          {...props}
        >
          {placeholder ? <option value="">{placeholder}</option> : null}
          {options.length > 0
            ? options.map((opt) => (
                <option key={String(opt.value)} value={opt.value} disabled={opt.disabled}>
                  {opt.label}
                </option>
              ))
            : children}
        </select>
        <ChevronDown className="size-4 text-slate-500 absolute right-3 top-1/2 -translate-y-1/2 pointer-events-none" />
      </div>

      {error ? (
        <p className="text-[11px] font-medium text-red-600">{error}</p>
      ) : hint ? (
        <p className="text-[11px] text-slate-500">{hint}</p>
      ) : null}
    </div>
  );
});

export default Select;
