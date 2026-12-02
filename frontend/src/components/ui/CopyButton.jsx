import { useState } from 'react';
import { Check, Copy } from 'lucide-react';
import { cn } from '@/lib/cn';

const VARIANT_CLASSES = {
  white: 'bg-white text-slate-900 border border-slate-300 hover:border-slate-900 hover:bg-slate-50',
  black: 'bg-[#0F172A] text-white border border-[#0F172A] hover:bg-black',
  outline: 'bg-transparent text-slate-800 border border-slate-900 hover:bg-slate-900 hover:text-white',
  primary: 'bg-[#0C8C5E] text-white border border-[#0C8C5E] hover:bg-[#09734D]',
};

const SIZE_CLASSES = {
  sm: 'h-7 px-2.5 text-[11px] gap-1.5',
  md: 'h-9 px-3 text-xs gap-1.5',
};

/**
 * Tombol salin teks/tautan/kode HEX dengan umpan balik otomatis selama 2 detik.
 */
export default function CopyButton({
  value = '',
  label = 'Salin',
  copiedLabel = 'Tersalin',
  variant = 'white',
  size = 'sm',
  onCopied,
  className = '',
  ...props
}) {
  const [copied, setCopied] = useState(false);

  const handleCopy = async () => {
    if (!value) return;
    try {
      await navigator.clipboard.writeText(String(value));
      setCopied(true);
      onCopied?.(value);
      setTimeout(() => setCopied(false), 2000);
    } catch {
      // Fallback jika clipboard API diblokir
      const el = document.createElement('textarea');
      el.value = String(value);
      document.body.appendChild(el);
      el.select();
      document.execCommand('copy');
      document.body.removeChild(el);
      setCopied(true);
      onCopied?.(value);
      setTimeout(() => setCopied(false), 2000);
    }
  };

  return (
    <button
      type="button"
      onClick={handleCopy}
      className={cn(
        'inline-flex items-center justify-center rounded-none shadow-none font-mono font-semibold transition-colors duration-150 cursor-pointer shrink-0',
        copied
          ? 'bg-emerald-50 text-[#0C8C5E] border border-[#0C8C5E]'
          : VARIANT_CLASSES[variant] || VARIANT_CLASSES.white,
        SIZE_CLASSES[size] || SIZE_CLASSES.sm,
        className
      )}
      {...props}
    >
      {copied ? (
        <>
          <Check className="size-3.5 shrink-0" />
          <span>{copiedLabel}</span>
        </>
      ) : (
        <>
          <Copy className="size-3.5 shrink-0" />
          <span>{label}</span>
        </>
      )}
    </button>
  );
}
