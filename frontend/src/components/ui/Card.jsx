import { cn } from '@/lib/cn';

/**
 * Kontainer kartu tajam BantuKoor (rounded-none, shadow-none, border tegas).
 */
export function Card({
  children,
  accent = false,
  hoverable = false,
  className = '',
  ...props
}) {
  return (
    <div
      className={cn(
        'bg-white border border-slate-200 rounded-none shadow-none min-w-0 max-w-full',
        accent && 'border-t-2 border-t-[#0C8C5E]',
        hoverable && 'hover:border-slate-900 transition-colors duration-150',
        className
      )}
      {...props}
    >
      {children}
    </div>
  );
}

export function CardHeader({ children, className = '', ...props }) {
  return (
    <div
      className={cn('px-5 py-4 border-b border-slate-200 bg-slate-50/70', className)}
      {...props}
    >
      {children}
    </div>
  );
}

export function CardTitle({ children, className = '', ...props }) {
  return (
    <h3
      className={cn('text-sm font-bold tracking-tight text-slate-900 font-sans', className)}
      {...props}
    >
      {children}
    </h3>
  );
}

export function CardDescription({ children, className = '', ...props }) {
  return (
    <p className={cn('text-xs text-slate-500 mt-1 leading-relaxed', className)} {...props}>
      {children}
    </p>
  );
}

export function CardContent({ children, className = '', ...props }) {
  return (
    <div className={cn('p-5 min-w-0 max-w-full', className)} {...props}>
      {children}
    </div>
  );
}

export function CardFooter({ children, className = '', ...props }) {
  return (
    <div
      className={cn(
        'px-5 py-3.5 border-t border-slate-200 bg-slate-50 flex items-center justify-between gap-3',
        className
      )}
      {...props}
    >
      {children}
    </div>
  );
}

export default Card;
