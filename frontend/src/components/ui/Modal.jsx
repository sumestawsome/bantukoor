import { useEffect } from 'react';
import { X } from 'lucide-react';
import { cn } from '@/lib/cn';

const SIZE_CLASSES = {
  sm: 'max-w-md',
  md: 'max-w-lg',
  lg: 'max-w-2xl',
  xl: 'max-w-4xl',
  '2xl': 'max-w-5xl',
};

/**
 * Dialog modal overlay tajam (rounded-none, shadow-none) dengan header sticky dan footer aksi.
 */
export default function Modal({
  isOpen = false,
  onClose,
  title = '',
  subtitle = '',
  size = 'md',
  footer = null,
  children,
  className = '',
}) {
  useEffect(() => {
    if (!isOpen) return undefined;

    const handleKeyDown = (e) => {
      if (e.key === 'Escape') {
        onClose?.();
      }
    };

    document.addEventListener('keydown', handleKeyDown);
    const prevOverflow = document.body.style.overflow;
    document.body.style.overflow = 'hidden';

    return () => {
      document.removeEventListener('keydown', handleKeyDown);
      document.body.style.overflow = prevOverflow;
    };
  }, [isOpen, onClose]);

  if (!isOpen) return null;

  return (
    <div
      role="dialog"
      aria-modal="true"
      className="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-950/60"
      onClick={(e) => {
        if (e.target === e.currentTarget) {
          onClose?.();
        }
      }}
    >
      <div
        className={cn(
          'w-full bg-white border-2 border-slate-900 rounded-none shadow-none flex flex-col max-h-[90vh]',
          SIZE_CLASSES[size] || SIZE_CLASSES.md,
          className
        )}
      >
        <div className="px-5 py-4 border-b border-slate-200 bg-slate-50 flex items-center justify-between gap-3 sticky top-0 z-10">
          <div className="min-w-0">
            {subtitle ? (
              <div className="text-[10px] font-mono uppercase tracking-wider font-bold text-[#0C8C5E]">
                {subtitle}
              </div>
            ) : null}
            <h3 className="text-sm font-bold text-slate-900 truncate">{title}</h3>
          </div>
          <button
            type="button"
            onClick={onClose}
            aria-label="Tutup modal"
            className="p-1.5 border border-slate-300 bg-white text-slate-600 hover:border-slate-900 hover:text-slate-900 transition-colors cursor-pointer shrink-0"
          >
            <X className="size-4" />
          </button>
        </div>

        <div className="p-5 overflow-y-auto flex-1">{children}</div>

        {footer ? (
          <div className="px-5 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-end gap-2">
            {footer}
          </div>
        ) : null}
      </div>
    </div>
  );
}
