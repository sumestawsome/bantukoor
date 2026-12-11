import { useState } from 'react';
import { Check, Copy, Terminal } from 'lucide-react';
import { cn } from '@/lib/cn';

/**
 * Blok kode gelap kontras tinggi dengan tombol Salin Kode di pojok kanan atas.
 */
export default function CodeBlock({
  code = '',
  language = 'jsx',
  title = '',
  onCopied,
  className = '',
}) {
  const [copied, setCopied] = useState(false);

  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(code);
    } catch {
      // silent
    }
    setCopied(true);
    onCopied?.(code);
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <div
      className={cn(
        'w-full max-w-full min-w-0 bg-[#0F172A] text-slate-100 border border-slate-900 rounded-none shadow-none overflow-hidden',
        className
      )}
    >
      <div className="px-4 py-2 bg-slate-950/80 border-b border-slate-800 flex items-center justify-between gap-3">
        <div className="flex items-center gap-2 text-[10px] font-mono uppercase tracking-wider text-slate-400">
          <Terminal className="size-3.5 text-[#0C8C5E]" />
          <span>{title || language}</span>
        </div>
        <button
          type="button"
          onClick={handleCopy}
          className="px-2.5 py-1 bg-slate-800 hover:bg-slate-700 border border-slate-700 text-[10px] font-mono font-bold text-white inline-flex items-center gap-1.5 transition-colors cursor-pointer"
        >
          {copied ? (
            <>
              <Check className="size-3 text-emerald-400" />
              <span className="text-emerald-400">Tersalin</span>
            </>
          ) : (
            <>
              <Copy className="size-3" />
              <span>Salin Kode</span>
            </>
          )}
        </button>
      </div>

      <pre className="p-4 text-xs font-mono leading-relaxed overflow-x-auto text-slate-100 m-0">
        <code>{code}</code>
      </pre>
    </div>
  );
}
