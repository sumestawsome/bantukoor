import { cn } from '@/lib/cn';

/**
 * Tabel data presisi tanpa sudut membulat (rounded-none, shadow-none).
 */
export function Table({ children, className = '', ...props }) {
  return (
    <div
      className={cn(
        'w-full max-w-full min-w-0 border border-slate-200 bg-white rounded-none shadow-none overflow-x-auto',
        className
      )}
    >
      <table className="w-full text-left border-collapse" {...props}>
        {children}
      </table>
    </div>
  );
}

export function TableHead({ children, className = '', ...props }) {
  return (
    <thead className={cn('bg-slate-50 border-b border-slate-200', className)} {...props}>
      {children}
    </thead>
  );
}

export function TableBody({ children, className = '', ...props }) {
  return (
    <tbody className={cn('divide-y divide-slate-200 bg-white', className)} {...props}>
      {children}
    </tbody>
  );
}

export function TableRow({ children, className = '', ...props }) {
  return (
    <tr className={cn('hover:bg-slate-50/80 transition-colors duration-150', className)} {...props}>
      {children}
    </tr>
  );
}

export function TableHeaderCell({ children, className = '', ...props }) {
  return (
    <th
      className={cn(
        'px-4 py-3 text-[10px] font-mono font-bold uppercase tracking-wider text-slate-600 whitespace-nowrap',
        className
      )}
      {...props}
    >
      {children}
    </th>
  );
}

export function TableCell({ children, className = '', ...props }) {
  return (
    <td
      className={cn('px-4 py-3 text-xs text-slate-800 align-middle font-sans', className)}
      {...props}
    >
      {children}
    </td>
  );
}

export default Table;
