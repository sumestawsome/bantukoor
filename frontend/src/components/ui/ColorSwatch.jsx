import { useState } from 'react';
import { Check, Copy } from 'lucide-react';
import { cn } from '@/lib/cn';

/**
 * Komponen khusus Design Kit BantuKoor untuk menampilkan warna HEX resmi acara dengan klik salin.
 */
export default function ColorSwatch({
  hex = '#0C8C5E',
  name = '',
  role = '',
  onCopied,
  className = '',
}) {
  const [copied, setCopied] = useState(false);
  const formattedHex = hex.startsWith('#') ? hex.toUpperCase() : `#${hex.toUpperCase()}`;

  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(formattedHex);
    } catch {
      // silent fallback
    }
    setCopied(true);
    onCopied?.(formattedHex);
    setTimeout(() => setCopied(false), 1800);
  };

  return (
    <button
      type="button"
      onClick={handleCopy}
      title={`Klik untuk menyalin ${formattedHex}`}
      className={cn(
        'group text-left bg-white border border-slate-300 hover:border-slate-900 rounded-none shadow-none transition-colors cursor-pointer overflow-hidden flex flex-col',
        className
      )}
    >
      <div
        className="w-full h-14 border-b border-slate-200 relative"
        style={{ backgroundColor: formattedHex }}
      >
        <span className="absolute top-1.5 right-1.5 px-1.5 py-0.5 bg-white/90 border border-slate-900 text-[9px] font-mono font-bold text-slate-900 opacity-0 group-hover:opacity-100 transition-opacity inline-flex items-center gap-1">
          {copied ? <Check className="size-2.5 text-[#0C8C5E]" /> : <Copy className="size-2.5" />}
          <span>{copied ? 'TERSALIN' : 'SALIN'}</span>
        </span>
      </div>

      <div className="p-2.5 space-y-0.5 w-full">
        <div className="flex items-center justify-between gap-1">
          <span className="text-xs font-mono font-bold tabular-nums text-slate-900">
            {formattedHex}
          </span>
          {copied ? (
            <Check className="size-3.5 text-[#0C8C5E] shrink-0" />
          ) : (
            <Copy className="size-3 text-slate-400 group-hover:text-slate-900 shrink-0" />
          )}
        </div>
        {name ? <div className="text-[11px] font-semibold text-slate-800 truncate">{name}</div> : null}
        {role ? (
          <div className="text-[10px] font-mono uppercase tracking-wider text-slate-500 truncate">
            {role}
          </div>
        ) : null}
      </div>
    </button>
  );
}
