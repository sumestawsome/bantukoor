import { useId, useRef, useState } from 'react';
import { FileText, Trash2, UploadCloud } from 'lucide-react';
import { cn } from '@/lib/cn';

function formatBytes(bytes) {
  if (!bytes || bytes <= 0) return '0 B';
  const units = ['B', 'KB', 'MB', 'GB'];
  const i = Math.floor(Math.log(bytes) / Math.log(1024));
  return `${(bytes / Math.pow(1024, i)).toFixed(1)} ${units[i]}`;
}

/**
 * Zona drag-and-drop dan klik unggah berkas hasil kerja PIC dengan pratinjau ukuran file.
 */
export default function FileUploadZone({
  label = 'Unggah Berkas Hasil Kerja',
  hint = 'Format PNG, JPG, PDF, atau ZIP maksimal 25MB',
  accept = '*',
  file = null,
  onFileSelect,
  error = '',
  className = '',
}) {
  const inputId = useId();
  const inputRef = useRef(null);
  const [isDragging, setIsDragging] = useState(false);

  const handleFiles = (files) => {
    const picked = files?.[0] || null;
    if (picked) {
      onFileSelect?.(picked);
    }
  };

  return (
    <div className={cn('space-y-1.5', className)}>
      {label ? (
        <span className="block text-[10px] font-mono uppercase tracking-wider font-bold text-slate-700">
          {label}
        </span>
      ) : null}

      <div
        onDragOver={(e) => {
          e.preventDefault();
          setIsDragging(true);
        }}
        onDragLeave={() => setIsDragging(false)}
        onDrop={(e) => {
          e.preventDefault();
          setIsDragging(false);
          handleFiles(e.dataTransfer.files);
        }}
        onClick={() => inputRef.current?.click()}
        role="button"
        tabIndex={0}
        onKeyDown={(e) => {
          if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            inputRef.current?.click();
          }
        }}
        className={cn(
          'border-2 border-dashed p-5 text-center transition-colors cursor-pointer bg-white rounded-none',
          isDragging
            ? 'border-[#0C8C5E] bg-[#0C8C5E]/5'
            : error
            ? 'border-red-500 bg-red-50/40'
            : 'border-slate-300 hover:border-slate-900 hover:bg-slate-50'
        )}
      >
        <input
          ref={inputRef}
          id={inputId}
          type="file"
          accept={accept}
          className="hidden"
          onChange={(e) => handleFiles(e.target.files)}
        />
        <UploadCloud className="size-7 mx-auto text-[#0C8C5E] mb-2" />
        <div className="text-xs font-bold text-slate-900">
          Seret &amp; lepas berkas di sini, atau klik untuk memilih
        </div>
        <div className="text-[11px] text-slate-500 mt-1">{hint}</div>
      </div>

      {file ? (
        <div className="p-3 border border-slate-900 bg-slate-50 flex items-center justify-between gap-3">
          <div className="flex items-center gap-2.5 min-w-0">
            <div className="size-8 bg-[#0C8C5E]/10 border border-[#0C8C5E]/30 text-[#0C8C5E] flex items-center justify-center shrink-0">
              <FileText className="size-4" />
            </div>
            <div className="min-w-0">
              <div className="text-xs font-bold text-slate-900 truncate">{file.name}</div>
              <div className="text-[10px] font-mono tabular-nums text-slate-500">
                {formatBytes(file.size)}
              </div>
            </div>
          </div>
          <button
            type="button"
            onClick={(e) => {
              e.stopPropagation();
              if (inputRef.current) inputRef.current.value = '';
              onFileSelect?.(null);
            }}
            aria-label="Hapus berkas"
            className="p-1.5 border border-slate-300 bg-white text-red-600 hover:border-red-600 hover:bg-red-50 cursor-pointer shrink-0"
          >
            <Trash2 className="size-3.5" />
          </button>
        </div>
      ) : null}

      {error ? <p className="text-[11px] font-medium text-red-600">{error}</p> : null}
    </div>
  );
}
