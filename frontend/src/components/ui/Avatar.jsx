import { useState } from 'react';
import { cn } from '@/lib/cn';

const SIZE_CLASSES = {
  sm: 'size-7 text-[10px]',
  md: 'size-9 text-xs',
  lg: 'size-12 text-sm',
};

const TONE_CLASSES = {
  black: 'bg-[#0F172A] text-white border-[#0F172A]',
  primary: 'bg-[#0C8C5E] text-white border-[#0C8C5E]',
  secondary: 'bg-[#F97316] text-white border-[#F97316]',
  neutral: 'bg-slate-100 text-slate-800 border-slate-300',
};

function getTwoInitials(name) {
  const parts = String(name || 'BK')
    .trim()
    .split(/\s+/)
    .filter(Boolean);
  if (parts.length === 0) return 'BK';
  if (parts.length === 1) return parts[0].slice(0, 2).toUpperCase();
  return (parts[0][0] + parts[1][0]).toUpperCase();
}

/**
 * Bingkai avatar persegi tajam (rounded-none) dengan fallback otomatis 2 huruf inisial.
 */
export default function Avatar({
  src = '',
  name = '',
  alt = '',
  size = 'md',
  tone = 'black',
  className = '',
}) {
  const [imgError, setImgError] = useState(false);
  const showImage = Boolean(src) && !imgError;

  return (
    <span
      title={name || alt}
      className={cn(
        'inline-flex items-center justify-center rounded-none border font-mono font-bold uppercase select-none shrink-0 overflow-hidden',
        SIZE_CLASSES[size] || SIZE_CLASSES.md,
        !showImage && (TONE_CLASSES[tone] || TONE_CLASSES.black),
        showImage && 'border-slate-300 bg-slate-100',
        className
      )}
    >
      {showImage ? (
        <img
          src={src}
          alt={alt || name || 'Avatar'}
          onError={() => setImgError(true)}
          className="w-full h-full object-cover"
        />
      ) : (
        getTwoInitials(name)
      )}
    </span>
  );
}
