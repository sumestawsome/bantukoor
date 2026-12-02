import { forwardRef, useId } from 'react';
import { cn } from '@/lib/cn';

/**
 * Input teks standar BantuKoor dengan label, hint, error, required, dan slot ikon kiri/kanan.
 */
const Input = forwardRef(function Input(
  {
    id,
    label = '',
    hint = '',
    error = '',
    required = false,
    leftIcon = null,
    rightIcon = null,
    className = '',
    wrapperClassName = '',
    ...props
  },
  ref
) {
  const autoId = useId();
  const inputId = id || autoId;

  return (
    <div className={cn('space-y-1.5', wrapperClassName)}>
      {label ? (
        <label
          htmlFor={inputId}
          className="block text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700"
        >
          {label}
          {required ? <span className="text-red-600 ml-1">*</span> : null}
        </label>
      ) : null}

      <div className="relative flex items-center">
        {leftIcon ? (
          <span className="absolute left-3 text-slate-400 pointer-events-none inline-flex">
            {leftIcon}
          </span>
        ) : null}

        <input
          ref={ref}
          id={inputId}
          required={required}
          aria-invalid={Boolean(error)}
          className={cn(
            'w-full h-10 bg-white border rounded-none shadow-none text-xs font-sans text-slate-900 placeholder:text-slate-400 transition-colors focus:outline-none disabled:bg-slate-100 disabled:text-slate-500 disabled:cursor-not-allowed',
            leftIcon ? 'pl-9' : 'px-3',
            rightIcon ? 'pr-9' : 'pr-3',
            error
              ? 'border-red-600 focus:border-red-700'
              : 'border-slate-300 focus:border-[#0C8C5E]',
            className
          )}
          {...props}
        />

        {rightIcon ? (
          <span className="absolute right-3 text-slate-500 inline-flex">{rightIcon}</span>
        ) : null}
      </div>

      {error ? (
        <p className="text-[11px] font-medium text-red-600">{error}</p>
      ) : hint ? (
        <p className="text-[11px] text-slate-500">{hint}</p>
      ) : null}
    </div>
  );
});

export default Input;
