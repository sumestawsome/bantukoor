import { useEffect, useState } from 'react';
import {
  ExternalLink,
  File,
  FileArchive,
  FileImage,
  FileText,
  FileVideo,
  FolderOpen,
  Palette,
  Tag,
  User,
} from 'lucide-react';
import {
  Badge,
  Button,
  Card,
  CardContent,
  CardHeader,
  CardTitle,
  ColorSwatch,
  Heading,
  Modal,
  SearchInput,
  Skeleton,
  Text,
  useToast,
} from '@/components/ui';
import { cachedGet } from '../../lib/queryCache';

function getFileIcon(mimeType = '', name = '') {
  const lowerName = name.toLowerCase();
  const lowerMime = mimeType.toLowerCase();

  if (
    lowerMime.includes('image') ||
    lowerName.endsWith('.jpg') ||
    lowerName.endsWith('.jpeg') ||
    lowerName.endsWith('.png')
  ) {
    return FileImage;
  }
  if (lowerMime.includes('video') || lowerName.endsWith('.mp4') || lowerName.endsWith('.mov')) {
    return FileVideo;
  }
  if (lowerMime.includes('pdf') || lowerMime.includes('document') || lowerName.endsWith('.pdf')) {
    return FileText;
  }
  if (lowerName.endsWith('.zip') || lowerName.endsWith('.rar')) {
    return FileArchive;
  }
  return File;
}

export default function ReferenceDetailModal({ reference, onClose }) {
  const toast = useToast();
  const [fileSearch, setFileSearch] = useState('');
  const [detailData, setDetailData] = useState(null);
  const [settledId, setSettledId] = useState(null);

  const needsDetailFetch = Boolean(
    reference?.id && !Array.isArray(reference.files) && (Number(reference.files_count) > 0 || !reference.style_notes)
  );
  const loadingDetail = needsDetailFetch && settledId !== reference?.id;

  useEffect(() => {
    if (!needsDetailFetch || !reference?.id) return undefined;
    let cancelled = false;
    const targetId = reference.id;

    cachedGet(`/references/${targetId}`, { ttlMs: 120000 })
      .then((res) => {
        if (!cancelled && res?.data?.data) {
          setDetailData(res.data.data);
        }
      })
      .catch(() => {})
      .finally(() => {
        if (!cancelled) setSettledId(targetId);
      });

    return () => {
      cancelled = true;
    };
  }, [needsDetailFetch, reference?.id]);

  if (!reference) return null;

  const activeReference = detailData?.id === reference.id ? { ...reference, ...detailData } : reference;
  const files = Array.isArray(activeReference.files) ? activeReference.files : [];
  const colorPalette = Array.isArray(activeReference.color_palette) ? activeReference.color_palette : [];
  const keywords = Array.isArray(activeReference.keywords) ? activeReference.keywords : [];

  const filteredFiles = files.filter((f) => {
    if (!fileSearch.trim()) return true;
    const term = fileSearch.toLowerCase();
    const nameMatch = (f.name || '').toLowerCase().includes(term);
    const folderMatch = (f.parent_folder || '').toLowerCase().includes(term);
    return nameMatch || folderMatch;
  });

  return (
    <Modal
      isOpen={true}
      onClose={onClose}
      size="xl"
      subtitle="ARSIP REFERENSI DESAIN"
      title="Detail Arsip Referensi Desain"
      footer={
        <Button variant="white" size="sm" onClick={onClose}>
          Tutup
        </Button>
      }
    >
      <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 text-xs">
        {/* Kolom Kiri (5 kolom) */}
        <div className="lg:col-span-5 space-y-4">
          <div className="space-y-2 pb-3 border-b border-slate-200">
            <div className="flex flex-wrap items-center gap-1.5">
              <Badge variant="neutral">Tahun {reference.year || '2025'}</Badge>
              {reference.design_type && (
                <Badge variant="primary">{reference.design_type}</Badge>
              )}
              {reference.source && <Badge variant="outline">{reference.source}</Badge>}
            </div>

            <Heading level={3} className="text-base leading-snug">
              {reference.title}
            </Heading>

            {reference.event_name && (
              <Text variant="muted" className="font-medium">
                Acara: {reference.event_name}
              </Text>
            )}
          </div>

          {(reference.category || reference.subcategory) && (
            <div className="p-3 bg-slate-50 border border-slate-200 space-y-1">
              <Text variant="label" className="text-[10px] text-slate-500 flex items-center gap-1">
                <Tag className="size-3.5 text-[#F97316]" />
                <span>Kategori / Format</span>
              </Text>
              <div className="font-semibold text-slate-900">
                {reference.category || '-'}
                {reference.subcategory && ` / ${reference.subcategory}`}
              </div>
            </div>
          )}

          {reference.pic_name && (
            <div className="p-3 bg-slate-50 border border-slate-200 space-y-1">
              <Text variant="label" className="text-[10px] text-slate-500 flex items-center gap-1">
                <User className="size-3.5 text-[#0C8C5E]" />
                <span>Kontributor / PIC</span>
              </Text>
              <div className="font-semibold text-slate-900">{reference.pic_name}</div>
            </div>
          )}

          <div className="p-3 bg-slate-50 border border-slate-200 space-y-2">
            <Text variant="label" className="text-[10px] text-slate-700 flex items-center gap-1.5">
              <Palette className="size-3.5 text-[#F97316]" />
              <span>Palet Warna</span>
            </Text>
            {colorPalette.length > 0 ? (
              <div className="grid grid-cols-2 gap-2">
                {colorPalette.map((hex) => (
                  <ColorSwatch
                    key={hex}
                    hex={hex}
                    onCopied={(copiedHex) => toast.success(`Warna ${copiedHex} disalin!`)}
                  />
                ))}
              </div>
            ) : (
              <Text variant="muted" className="text-[11px]">
                Belum ada palet warna terdaftar.
              </Text>
            )}
          </div>

          <div className="p-3 bg-slate-50 border border-slate-200 space-y-1.5">
            <Text variant="label" className="text-[10px] text-slate-700">
              Catatan Desain &amp; Arahan Visual
            </Text>
            <p className="text-slate-700 whitespace-pre-line leading-relaxed">
              {activeReference.style_notes || 'Tidak ada catatan visual khusus.'}
            </p>
          </div>

          {keywords.length > 0 && (
            <div className="space-y-1.5">
              <Text variant="label" className="text-[10px] text-slate-500">
                Kata Kunci Terindeks ({keywords.length})
              </Text>
              <div className="flex flex-wrap gap-1">
                {keywords.map((kw, idx) => (
                  <Badge key={`${kw}-${idx}`} variant="neutral">
                    {kw}
                  </Badge>
                ))}
              </div>
            </div>
          )}
        </div>

        {/* Kolom Kanan (7 kolom) */}
        <div className="lg:col-span-7 space-y-4">
          <div className="p-3.5 border border-[#0C8C5E]/30 bg-[#0C8C5E]/5 flex flex-wrap items-center justify-between gap-3">
            <div className="space-y-0.5">
              <div className="font-bold text-slate-900 flex items-center gap-1.5">
                <FolderOpen className="size-4 text-[#0C8C5E]" />
                <span>Folder Google Drive</span>
              </div>
              <Text variant="muted" className="text-[11px]">
                Akses seluruh berkas mentah dan master file acara.
              </Text>
            </div>

            {reference.drive_url ? (
              <a href={reference.drive_url} target="_blank" rel="noopener noreferrer">
                <Button
                  variant="primary"
                  size="sm"
                  rightIcon={<ExternalLink className="size-3.5" />}
                >
                  Buka Google Drive
                </Button>
              </a>
            ) : (
              <Text variant="muted" className="text-[11px]">
                Tautan Drive tidak tersedia
              </Text>
            )}
          </div>

          <Card>
            <CardHeader className="px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2">
              <CardTitle className="font-mono text-[10px] uppercase">
                Daftar Berkas Terpetakan ({files.length})
              </CardTitle>

              {files.length > 5 && (
                <SearchInput
                  value={fileSearch}
                  onChange={setFileSearch}
                  placeholder="Cari berkas..."
                  className="w-44"
                />
              )}
            </CardHeader>

            <CardContent className="p-0">
              {loadingDetail && files.length === 0 ? (
                <div className="p-4 space-y-2">
                  <Skeleton variant="text" lines={3} />
                </div>
              ) : files.length === 0 ? (
                <div className="p-6 text-center text-slate-400 text-xs">
                  Tidak ada file inventaris spesifik di dalam folder ini.
                </div>
              ) : filteredFiles.length === 0 ? (
                <div className="p-6 text-center text-slate-400 text-xs">
                  Tidak ada berkas yang cocok dengan &quot;{fileSearch}&quot;.
                </div>
              ) : (
                <ul className="divide-y divide-slate-100 max-h-96 overflow-y-auto p-1">
                  {filteredFiles.map((file, idx) => {
                    const FileIconComp = getFileIcon(file.mime_type, file.name);
                    return (
                      <li
                        key={`${file.url || file.name}-${idx}`}
                        className="p-2.5 hover:bg-slate-50 flex items-start justify-between gap-2.5"
                      >
                        <div className="flex items-start gap-2 min-w-0">
                          <FileIconComp className="size-4 text-slate-500 shrink-0 mt-0.5" />
                          <div className="min-w-0 space-y-0.5">
                            <p className="font-semibold text-slate-900 text-xs truncate">
                              {file.name || 'Berkas tanpa nama'}
                            </p>
                            {file.parent_folder && (
                              <Text variant="mono" className="text-[10px] text-slate-500 truncate">
                                {file.parent_folder}
                              </Text>
                            )}
                          </div>
                        </div>

                        {file.url && (
                          <a href={file.url} target="_blank" rel="noopener noreferrer">
                            <Button
                              variant="white"
                              size="sm"
                              rightIcon={<ExternalLink className="size-3" />}
                            >
                              Lihat
                            </Button>
                          </a>
                        )}
                      </li>
                    );
                  })}
                </ul>
              )}
            </CardContent>
          </Card>
        </div>
      </div>
    </Modal>
  );
}
