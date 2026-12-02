import { createContext, useCallback, useContext, useMemo, useState } from 'react';
import { AlertCircle, AlertTriangle, CheckCircle2, Info, X } from 'lucide-react';
import { cn } from '@/lib/cn';

const ToastContext = createContext(null);

const TONE_MAP = {
  success: {
    wrapper: 'bg-white border-2 border-[#0C8C5E] text-slate-900',
    bar: 'bg-[#0C8C5E]',
    icon: CheckCircle2,
    iconClass: 'text-[#0C8C5E]',
  },
  error: {
    wrapper: 'bg-white border-2 border-red-600 text-slate-900',
    bar: 'bg-red-600',
    icon: AlertCircle,
    iconClass: 'text-red-600',
  },
  warning: {
    wrapper: 'bg-white border-2 border-[#F97316] text-slate-900',
    bar: 'bg-[#F97316]',
    icon: AlertTriangle,
    iconClass: 'text-[#F97316]',
  },
  info: {
    wrapper: 'bg-white border-2 border-[#0F172A] text-slate-900',
    bar: 'bg-[#0F172A]',
    icon: Info,
    iconClass: 'text-[#0F172A]',
  },
};

/**
 * Provider notifikasi toast global BantuKoor dengan desain flat tajam (rounded-none, shadow-none).
 */
export function ToastProvider({ children }) {
  const [toasts, setToasts] = useState([]);

  const dismiss = useCallback((id) => {
    setToasts((prev) => prev.filter((item) => item.id !== id));
  }, []);

  const pushToast = useCallback(
    (type, message, options = {}) => {
      const id = `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
      const duration = options.duration ?? 3500;
      const title = options.title || '';

      setToasts((prev) => [...prev.slice(-4), { id, type, title, message }]);

      if (duration > 0) {
        setTimeout(() => {
          dismiss(id);
        }, duration);
      }

      return id;
    },
    [dismiss]
  );

  const toastApi = useMemo(
    () => ({
      success: (message, options) => pushToast('success', message, options),
      error: (message, options) => pushToast('error', message, options),
      warning: (message, options) => pushToast('warning', message, options),
      info: (message, options) => pushToast('info', message, options),
      dismiss,
    }),
    [pushToast, dismiss]
  );

  return (
    <ToastContext.Provider value={toastApi}>
      {children}

      {/* Viewport Toast Pojok Kanan Bawah */}
      <div
        aria-live="polite"
        className="fixed bottom-5 right-5 z-[100] flex flex-col gap-2.5 max-w-sm w-full pointer-events-none px-4 sm:px-0"
      >
        {toasts.map((item) => {
          const cfg = TONE_MAP[item.type] || TONE_MAP.info;
          const IconComp = cfg.icon;

          return (
            <div
              key={item.id}
              className={cn(
                'pointer-events-auto rounded-none shadow-none flex items-stretch overflow-hidden',
                cfg.wrapper
              )}
            >
              <div className={cn('w-1.5 shrink-0', cfg.bar)} />
              <div className="flex-1 p-3.5 flex items-start gap-2.5 min-w-0">
                <IconComp className={cn('size-4 shrink-0 mt-0.5', cfg.iconClass)} />
                <div className="flex-1 min-w-0 text-xs">
                  {item.title ? (
                    <div className="font-bold text-slate-900 mb-0.5">{item.title}</div>
                  ) : null}
                  <div className="text-slate-700 leading-snug break-words">{item.message}</div>
                </div>
                <button
                  type="button"
                  onClick={() => dismiss(item.id)}
                  aria-label="Tutup notifikasi"
                  className="p-0.5 text-slate-400 hover:text-slate-900 cursor-pointer shrink-0"
                >
                  <X className="size-3.5" />
                </button>
              </div>
            </div>
          );
        })}
      </div>
    </ToastContext.Provider>
  );
}

// eslint-disable-next-line react-refresh/only-export-components
export function useToast() {
  const ctx = useContext(ToastContext);
  if (!ctx) {
    return {
      success: () => {},
      error: () => {},
      warning: () => {},
      info: () => {},
      dismiss: () => {},
    };
  }
  return ctx;
}
