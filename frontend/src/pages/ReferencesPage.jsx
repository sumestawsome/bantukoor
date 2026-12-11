import { useEffect, useState } from 'react';
import {
  Archive,
  ExternalLink,
  FolderOpen,
  Plus,
  RefreshCw,
  Tag,
} from 'lucide-react';
import {
  Alert,
  Badge,
  Button,
  Card,
  CardContent,
  CardFooter,
  EmptyState,
  Heading,
  IconButton,
  Input,
  Modal,
  SearchInput,
  Select,
  Skeleton,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';
import ReferenceDetailModal from '../components/references/ReferenceDetailModal';
import api from '../lib/api';
import { cachedGet } from '../lib/queryCache';

const DESIGN_TYPE_VARIANTS = {
  poster: 'primary',
  twibbon: 'success',
  feed: 'secondary',
  sertifikat: 'warning',
  animasi: 'black',
  name_tag: 'outline',
  dokumentasi: 'neutral',
  lainnya: 'neutral',
};

export default function ReferencesPage() {
  const toast = useToast();

  const [references, setReferences] = useState([]);
  const [pagination, setPagination] = useState({
    current_page: 1,
    last_page: 1,
    per_page: 24,
    total: 0,
  });
  const [filterOptions, setFilterOptions] = useState({
    design_types: [],
    years: [],
  });

  const [search, setSearch] = useState('');
  const [designType, setDesignType] = useState('');
  const [year, setYear] = useState('');
  const [source, setSource] = useState('');
  const [page, setPage] = useState(1);
  const [refreshKey, setRefreshKey] = useState(0);

  const [loading, setLoading] = useState(true);
  const [error, setError] = useState(null);

  // Modal Detail
  const [selectedReference, setSelectedReference] = useState(null);

  // Modal Tambah Referensi Manual
  const [showAddModal, setShowAddModal] = useState(false);
  const [addForm, setAddForm] = useState({
    title: '',
    year: new Date().getFullYear(),
    event_name: '',
    division_name: 'Humas & Media Kreatif',
    design_type: 'poster',
    category: 'Desain Grafis & Publikasi',
    subcategory: '',
    drive_url: '',
    keywords: '',
    color_palette: '',
    style_notes: '',
  });
  const [isSubmittingAdd, setIsSubmittingAdd] = useState(false);
  const [addError, setAddError] = useState(null);

  useEffect(() => {
    let cancelled = false;
    const params = {
      page,
      per_page: 24,
    };
    if (search.trim()) params.search = search.trim();
    if (designType) params.design_type = designType;
    if (year) params.year = year;
    if (source) params.source = source;

    cachedGet('/references', { params, ttlMs: 30000, force: refreshKey > 0 })
      .then((res) => {
        if (cancelled) return;
        const data = res.data?.data || [];
        setReferences(data);
        if (res.data?.pagination) {
          setPagination(res.data.pagination);
        }
        if (res.data?.filters) {
          setFilterOptions(res.data.filters);
        }
      })
      .catch((err) => {
        if (cancelled) return;
        setError(err?.response?.data?.message || 'Gagal memuat bank referensi.');
      })
      .finally(() => {
        if (!cancelled) {
          setLoading(false);
        }
      });

    return () => {
      cancelled = true;
    };
  }, [page, search, designType, year, source, refreshKey]);

  const handleRefresh = () => {
    setLoading(true);
    setRefreshKey((k) => k + 1);
  };

  const handleSearchSubmit = (e) => {
    e.preventDefault();
    setPage(1);
    handleRefresh();
  };

  const handleResetFilter = () => {
    setSearch('');
    setDesignType('');
    setYear('');
    setSource('');
    setPage(1);
  };

  const handleCreateReference = async (e) => {
    e.preventDefault();
    if (!addForm.title.trim()) {
      setAddError('Judul referensi wajib diisi.');
      return;
    }

    setAddError(null);
    setIsSubmittingAdd(true);
    try {
      await api.post('/references', {
        ...addForm,
        title: addForm.title.trim(),
        year: Number(addForm.year) || new Date().getFullYear(),
      });

      setShowAddModal(false);
      setAddForm({
        title: '',
        year: new Date().getFullYear(),
        event_name: '',
        division_name: 'Humas & Media Kreatif',
        design_type: 'poster',
        category: 'Desain Grafis & Publikasi',
        subcategory: '',
        drive_url: '',
        keywords: '',
        color_palette: '',
        style_notes: '',
      });
      toast.success('Referensi desain baru berhasil ditambahkan.');
      handleRefresh();
    } catch (err) {
      const msg = err?.response?.data?.message || 'Gagal menambahkan referensi desain.';
      setAddError(msg);
      toast.error(msg);
    } finally {
      setIsSubmittingAdd(false);
    }
  };

  const hasActiveFilters = Boolean(search || designType || year || source);

  return (
    <div className="space-y-6">
      {/* Header Halaman */}
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4 pb-4 border-b border-slate-200">
        <div>
          <div className="flex items-center gap-2">
            <Archive className="size-5 text-[#0C8C5E]" />
            <Heading level={1} className="text-xl uppercase tracking-wider">
              Bank Referensi Desain
            </Heading>
          </div>
          <Text variant="muted" className="mt-1">
            Koleksi 68+ folder kegiatan, file master grafis, dan aset visual FORKOM KIP (2023–2026).
          </Text>
        </div>

        <div className="flex items-center gap-2">
          <IconButton
            variant="white"
            icon={<RefreshCw className={`size-4 ${loading ? 'animate-spin' : ''}`} />}
            label="Muat ulang data"
            onClick={handleRefresh}
            disabled={loading}
          />

          <Button
            variant="primary"
            size="md"
            leftIcon={<Plus className="size-4" />}
            onClick={() => setShowAddModal(true)}
          >
            Tambah Referensi
          </Button>
        </div>
      </div>

      {error && (
        <Alert variant="danger" title="Gagal Memuat Referensi">
          {error}
        </Alert>
      )}

      {/* Bar Filter & Pencarian */}
      <Card>
        <CardContent className="p-4 space-y-3">
          <form onSubmit={handleSearchSubmit} className="grid grid-cols-1 sm:grid-cols-12 gap-3">
            <div className="sm:col-span-4">
              <SearchInput
                value={search}
                onChange={setSearch}
                placeholder="Cari judul, acara, kata kunci..."
              />
            </div>

            <div className="sm:col-span-3">
              <Select
                value={designType}
                onChange={(e) => {
                  setDesignType(e.target.value);
                  setPage(1);
                }}
                placeholder="-- Semua Jenis Desain --"
                options={filterOptions.design_types.map((dt) => ({ value: dt, label: dt }))}
              />
            </div>

            <div className="sm:col-span-2">
              <Select
                value={year}
                onChange={(e) => {
                  setYear(e.target.value);
                  setPage(1);
                }}
                placeholder="-- Semua Tahun --"
                options={filterOptions.years.map((y) => ({
                  value: String(y),
                  label: `Tahun ${y}`,
                }))}
              />
            </div>

            <div className="sm:col-span-2">
              <Select
                value={source}
                onChange={(e) => {
                  setSource(e.target.value);
                  setPage(1);
                }}
                placeholder="-- Semua Sumber --"
                options={[
                  { value: 'Firestore / JobDex.in Lama', label: 'Firestore Lama' },
                  { value: 'Dari Jobdesk Approved', label: 'Jobdesk Approved' },
                  { value: 'Manual', label: 'Manual' },
                ]}
              />
            </div>

            <div className="sm:col-span-1">
              <Button type="submit" variant="black" size="md" fullWidth>
                Filter
              </Button>
            </div>
          </form>

          {hasActiveFilters && (
            <div className="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100 text-xs">
              <Text variant="muted" className="text-[11px]">
                Filter Aktif:
              </Text>
              {search && <Badge variant="neutral">Kata: &quot;{search}&quot;</Badge>}
              {designType && <Badge variant="neutral">Jenis: {designType}</Badge>}
              {year && <Badge variant="neutral">Tahun: {year}</Badge>}
              {source && <Badge variant="neutral">Sumber: {source}</Badge>}
              <Button
                variant="ghost"
                size="sm"
                onClick={handleResetFilter}
                className="ml-auto text-red-600 hover:text-red-700"
              >
                Reset Filter
              </Button>
            </div>
          )}
        </CardContent>
      </Card>

      {/* Grid Kartu Referensi (3 Kolom) */}
      {loading ? (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <Skeleton variant="card" className="h-52" />
          <Skeleton variant="card" className="h-52" />
          <Skeleton variant="card" className="h-52" />
        </div>
      ) : references.length === 0 ? (
        <EmptyState
          icon={<Archive className="size-6" />}
          title="Tidak ada referensi ditemukan"
          description={
            hasActiveFilters
              ? 'Coba ganti atau reset kata kunci pencarian dan filter Anda.'
              : 'Belum ada data referensi yang tersimpan.'
          }
          action={
            hasActiveFilters ? (
              <Button variant="white" size="sm" onClick={handleResetFilter}>
                Reset Filter
              </Button>
            ) : null
          }
        />
      ) : (
        <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          {references.map((ref) => {
            const files = Array.isArray(ref.files) ? ref.files : [];
            const filesCount = Number(ref.files_count ?? files.length) || 0;
            const palette = Array.isArray(ref.color_palette) ? ref.color_palette : [];
            const badgeVariant = DESIGN_TYPE_VARIANTS[ref.design_type] || 'neutral';

            return (
              <Card key={ref.id} hoverable className="flex flex-col justify-between">
                <CardContent className="p-4 space-y-3">
                  <div className="flex flex-wrap items-center gap-1.5">
                    <Badge variant="neutral">{ref.year || '2025'}</Badge>
                    <Badge variant={badgeVariant}>{ref.design_type || 'desain'}</Badge>
                    {filesCount > 0 && <Badge variant="outline">{filesCount} file</Badge>}
                  </div>

                  <div>
                    <Heading level={4} className="leading-snug line-clamp-2">
                      {ref.title}
                    </Heading>
                    {ref.event_name && (
                      <Text variant="muted" className="text-[11px] font-medium mt-0.5">
                        {ref.event_name}
                      </Text>
                    )}
                  </div>

                  {(ref.category || ref.subcategory) && (
                    <div className="flex items-center gap-1 text-[10px] font-mono text-slate-500">
                      <Tag className="size-3 text-[#F97316] shrink-0" />
                      <span className="truncate">
                        {ref.category}
                        {ref.subcategory && ` / ${ref.subcategory}`}
                      </span>
                    </div>
                  )}

                  {palette.length > 0 && (
                    <div className="flex items-center gap-1.5 pt-1">
                      {palette.slice(0, 5).map((hex) => (
                        <span
                          key={hex}
                          className="size-3.5 border border-slate-400 inline-block"
                          style={{ backgroundColor: hex }}
                          title={hex}
                        />
                      ))}
                      {palette.length > 5 && (
                        <Text variant="mono" className="text-[10px] text-slate-400">
                          +{palette.length - 5}
                        </Text>
                      )}
                    </div>
                  )}

                  {ref.style_notes && (
                    <Text variant="muted" className="text-[11px] line-clamp-2 italic">
                      &quot;{ref.style_notes}&quot;
                    </Text>
                  )}
                </CardContent>

                <CardFooter className="px-4 py-2.5 bg-slate-50 text-xs">
                  {ref.drive_url ? (
                    <a
                      href={ref.drive_url}
                      target="_blank"
                      rel="noopener noreferrer"
                      className="inline-flex items-center gap-1 text-[11px] font-mono text-[#0C8C5E] hover:underline"
                    >
                      <FolderOpen className="size-3.5" />
                      <span>Drive</span>
                      <ExternalLink className="size-3" />
                    </a>
                  ) : (
                    <Text variant="mono" className="text-[11px] text-slate-400">
                      No Drive link
                    </Text>
                  )}

                  <Button
                    variant="white"
                    size="sm"
                    onClick={() => setSelectedReference(ref)}
                  >
                    Detail &amp; Berkas
                  </Button>
                </CardFooter>
              </Card>
            );
          })}
        </div>
      )}

      {/* Pagination Bar */}
      {pagination.last_page > 1 && (
        <Card>
          <CardContent className="p-3 flex flex-wrap items-center justify-between gap-3">
            <Text variant="mono" className="text-[11px] text-slate-600">
              Halaman {pagination.current_page} dari {pagination.last_page} &bull; Total{' '}
              {pagination.total} referensi
            </Text>

            <div className="flex items-center gap-1.5">
              <Button
                variant="white"
                size="sm"
                disabled={pagination.current_page <= 1}
                onClick={() => setPage((prev) => Math.max(1, prev - 1))}
              >
                Sebelumnya
              </Button>
              <Button
                variant="white"
                size="sm"
                disabled={pagination.current_page >= pagination.last_page}
                onClick={() => setPage((prev) => prev + 1)}
              >
                Berikutnya
              </Button>
            </div>
          </CardContent>
        </Card>
      )}

      {/* Modal Detail Referensi */}
      {selectedReference && (
        <ReferenceDetailModal
          reference={selectedReference}
          onClose={() => setSelectedReference(null)}
        />
      )}

      {/* Modal Tambah Referensi Manual */}
      <Modal
        isOpen={showAddModal}
        onClose={() => setShowAddModal(false)}
        size="lg"
        subtitle="BANK REFERENSI DESAIN"
        title="Tambah Referensi Desain Baru"
        footer={
          <>
            <Button
              variant="white"
              size="sm"
              onClick={() => setShowAddModal(false)}
              disabled={isSubmittingAdd}
            >
              Batal
            </Button>
            <Button
              type="submit"
              form="add-reference-form"
              variant="primary"
              size="sm"
              loading={isSubmittingAdd}
            >
              Simpan Referensi
            </Button>
          </>
        }
      >
        <form id="add-reference-form" onSubmit={handleCreateReference} className="space-y-3.5">
          {addError && (
            <Alert variant="danger" title="Gagal Menyimpan">
              {addError}
            </Alert>
          )}

          <Input
            label="Judul Referensi / Nama Aset"
            required
            value={addForm.title}
            onChange={(e) => setAddForm({ ...addForm, title: e.target.value })}
            placeholder="Contoh: Twibbon Peserta Forkom Goes To School 2026"
          />

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <Input
              label="Tahun Acara / Aset"
              type="number"
              value={addForm.year}
              onChange={(e) => setAddForm({ ...addForm, year: e.target.value })}
              className="font-mono"
            />

            <Select
              label="Jenis Desain"
              value={addForm.design_type}
              onChange={(e) => setAddForm({ ...addForm, design_type: e.target.value })}
              options={[
                { value: 'poster', label: 'poster' },
                { value: 'twibbon', label: 'twibbon' },
                { value: 'feed', label: 'feed' },
                { value: 'sertifikat', label: 'sertifikat' },
                { value: 'animasi', label: 'animasi' },
                { value: 'name_tag', label: 'name_tag' },
                { value: 'dokumentasi', label: 'dokumentasi' },
                { value: 'lainnya', label: 'lainnya' },
              ]}
            />
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <Input
              label="Nama Acara (Opsional)"
              value={addForm.event_name}
              onChange={(e) => setAddForm({ ...addForm, event_name: e.target.value })}
              placeholder="Contoh: FGS 2026"
            />

            <Input
              label="Subkategori Format"
              value={addForm.subcategory}
              onChange={(e) => setAddForm({ ...addForm, subcategory: e.target.value })}
              placeholder="Contoh: Pamflet Kegiatan / Twibbon"
            />
          </div>

          <Input
            label="Folder Google Drive URL"
            type="url"
            value={addForm.drive_url}
            onChange={(e) => setAddForm({ ...addForm, drive_url: e.target.value })}
            placeholder="https://drive.google.com/drive/folders/..."
            className="font-mono"
          />

          <Input
            label="Palet Warna (Kode HEX dipisah koma)"
            value={addForm.color_palette}
            onChange={(e) => setAddForm({ ...addForm, color_palette: e.target.value })}
            placeholder="#0C8C5E, #F97316, #F59E0B"
            className="font-mono"
          />

          <Textarea
            label="Catatan Gaya & Arahan Visual"
            rows={3}
            value={addForm.style_notes}
            onChange={(e) => setAddForm({ ...addForm, style_notes: e.target.value })}
            placeholder="Catatan font, tema visual, atau supergrafis..."
          />
        </form>
      </Modal>
    </div>
  );
}
