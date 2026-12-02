import { cn } from '@/lib/cn';

const LEVEL_MAP = {
  1: { tag: 'h1', className: 'text-3xl sm:text-4xl font-extrabold tracking-tight text-slate-900 leading-tight' },
  2: { tag: 'h2', className: 'text-2xl font-bold tracking-tight text-slate-900 leading-snug' },
  3: { tag: 'h3', className: 'text-lg font-bold tracking-tight text-slate-900 leading-snug' },
  4: { tag: 'h4', className: 'text-sm font-bold tracking-tight text-slate-900 leading-snug' },
};

/**
 * Komponen judul hierarkis BantuKoor dengan font Sora dan opsi angka/kode monospaced.
 */
export default function Heading({
  level = 2,
  as,
  mono = false,
  children,
  className = '',
  ...props
}) {
  const numericLevel = typeof level === 'string' && level.startsWith('h')
    ? Number(level.slice(1))
    : Number(level);
  const config = LEVEL_MAP[numericLevel] || LEVEL_MAP[2];
  const Tag = as || config.tag;

  return (
    <Tag
      className={cn(
        'font-sans',
        config.className,
        mono && 'font-mono tabular-nums tracking-normal',
        className
      )}
      {...props}
    >
      {children}
    </Tag>
  );
}
