import { useState } from 'react';
import { Navigate } from 'react-router-dom';
import {
  Activity,
  AlertTriangle,
  ArrowRight,
  Bell,
  Check,
  CheckCircle2,
  ClipboardList,
  Clock,
  Component,
  Copy,
  Edit3,
  ExternalLink,
  Flag,
  FolderOpen,
  Layers,
  Link2,
  Mail,
  MessageSquare,
  Plus,
  Send,
  ShieldCheck,
  Sparkles,
  Trash2,
  Users,
} from 'lucide-react';
import { useAuth } from '../contexts/AuthContext';
import {
  Alert,
  Avatar,
  Badge,
  Breadcrumb,
  Button,
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
  Checkbox,
  CodeBlock,
  ColorSwatch,
  ConfirmDialog,
  CopyButton,
  Divider,
  EmptyState,
  FileUploadZone,
  Heading,
  IconButton,
  Input,
  Modal,
  ProgressBar,
  SearchInput,
  Select,
  Skeleton,
  StatCard,
  StatusDot,
  Table,
  TableBody,
  TableCell,
  TableHead,
  TableHeaderCell,
  TableRow,
  Tabs,
  Text,
  Textarea,
  useToast,
} from '@/components/ui';

const JUMP_SECTIONS = [
  { id: 'sec-01', label: 'Tipografi & Tombol' },
  { id: 'sec-02', label: 'Badge & Status' },
  { id: 'sec-03', label: 'Form & Input' },
  { id: 'sec-04', label: 'Kartu & Data' },
  { id: 'sec-05', label: 'Alert, Toast & Modal' },
  { id: 'sec-06', label: 'Navigasi & State' },
];

const BRAND_TOKENS = [
  { hex: '#0C8C5E', name: 'Forest Green', role: '--primary / Brand Utama' },
  { hex: '#F97316', name: 'Vibrant Orange', role: '--secondary / Aksen Energi' },
  { hex: '#0F172A', name: 'Slate Black', role: 'Teks Kontras & Code Block' },
  { hex: '#FFFFFF', name: 'Pure White', role: 'Permukaan Kartu & Kanvas' },
];

const FGS_PALETTE = [
  { hex: '#0C8C5E', name: 'Hijau Utama', role: 'Dominan Banner' },
  { hex: '#F97316', name: 'Oranye Aksen', role: 'Tombol CTA & Sorotan' },
  { hex: '#F59E0B', name: 'Kuning Emas', role: 'Badge Highlight' },
  { hex: '#1E293B', name: 'Charcoal Gelap', role: 'Tipografi Judul' },
];

function SectionHeaderBlock({ code, title, count, importLine, onCopyImport }) {
  const [copied, setCopied] = useState(false);

  const handleCopy = async () => {
    try {
      await navigator.clipboard.writeText(importLine);
    } catch {
      // fallback silent
    }
    setCopied(true);
    onCopyImport?.(code);
    setTimeout(() => setCopied(false), 2000);
  };

  return (
    <div className="space-y-3">
      <div className="flex flex-wrap items-center justify-between gap-3 border-b-2 border-slate-900 pb-3">
        <div className="flex items-center gap-3">
          <span className="px-2.5 py-1 bg-[#0F172A] text-white font-mono text-[11px] font-bold uppercase tracking-wider">
            {code}
          </span>
          <Heading level={3} className="m-0">
            {title}
          </Heading>
        </div>
        <Badge variant="outline" size="md">
          {count} KOMPONEN
        </Badge>
      </div>

      {/* Baris Snippet Impor */}
      <div className="bg-white border border-slate-300 px-4 py-2.5 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <code className="text-xs font-mono text-slate-800 break-all">{importLine}</code>
        <button
          type="button"
          onClick={handleCopy}
          className="px-3 py-1.5 bg-slate-900 hover:bg-black text-white text-[11px] font-mono font-bold inline-flex items-center gap-1.5 shrink-0 cursor-pointer self-start sm:self-auto"
        >
          {copied ? <Check className="size-3.5 text-emerald-400" /> : <Copy className="size-3.5" />}
          <span>{copied ? 'Impor Tersalin' : 'Salin Impor'}</span>
        </button>
      </div>
    </div>
  );
}

export default function DesignSystemPage() {
  const { user } = useAuth();
  const toast = useToast();

  // State untuk demo interaktif
  const [searchQuery, setSearchQuery] = useState('');
  const [taskTitle, setTaskTitle] = useState('Desain Pamflet Open Recruitment FGS 2026');
  const [briefText, setBriefText] = useState(
    'Gunakan palet Forest Green #0C8C5E dan aksen Oranye #F97316 dengan tipografi Sora tegas.'
  );
  const [selectedScope, setSelectedScope] = useState('fgs');
  const [notifyWa, setNotifyWa] = useState(true);
  const [agreedKit, setAgreedKit] = useState(false);
  const [uploadedFile, setUploadedFile] = useState(null);

  const [showInlineAlert, setShowInlineAlert] = useState(true);
  const [modalOpen, setModalOpen] = useState(false);
  const [modalSize, setModalSize] = useState('md');
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [confirmLoading, setConfirmLoading] = useState(false);

  const [underlineTab, setUnderlineTab] = useState('brief');
  const [boxedTab, setBoxedTab] = useState('semua');

  // Proteksi ketat hanya untuk super_admin
  const isSuperAdmin =
    user?.global_role === 'super_admin' || user?.role === 'super_admin';

  if (!isSuperAdmin) {
    return <Navigate to="/dashboard" replace />;
  }

  const handleCopySectionImport = (sectionCode) => {
    toast.success(`Baris import ${sectionCode} berhasil disalin ke clipboard.`);
  };

  const handleConfirmDeleteDemo = () => {
    setConfirmLoading(true);
    setTimeout(() => {
      setConfirmLoading(false);
      setConfirmOpen(false);
      toast.success('Simulasi penghapusan data berhasil dijalankan.');
    }, 800);
  };

  return (
    <div className="space-y-8 pb-16">
      {/* Header Katalog BantuKoor UI Kit */}
      <section className="bg-white border-2 border-slate-900 p-6 md:p-8 space-y-6">
        <div className="flex flex-col lg:flex-row lg:items-start justify-between gap-6">
          <div className="space-y-3 max-w-3xl">
            <div className="flex flex-wrap items-center gap-2">
              <Badge variant="black" size="md">
                V1.0.0 : SHARP 0PX
              </Badge>
              <StatusDot label="SUPER ADMIN ONLY" tone="primary" pulse />
              <Badge variant="secondary" size="md">
                SUMESTAWSOME UI KIT
              </Badge>
            </div>

            <div className="flex items-center gap-3">
              <div className="size-11 bg-[#0C8C5E] text-white border border-slate-900 flex items-center justify-center shrink-0">
                <Component className="size-6" />
              </div>
              <div>
                <Heading level={1} className="text-2xl sm:text-3xl">
                  BantuKoor UI Kit
                </Heading>
                <Text variant="mono" className="text-slate-600 mt-0.5">
                  29 Komponen Reusable (@/components/ui) : Zero Rounded &amp; Zero Shadow
                </Text>
              </div>
            </div>

            <Text variant="muted" className="max-w-2xl">
              Sistem desain resmi BantuKoor dengan tipografi tunggal <strong>Sora</strong> untuk
              antarmuka &amp; <strong>JetBrains Mono tabular-nums</strong> untuk metadata WITA,
              nomor WhatsApp, serta kode HEX Design Kit tanpa sudut membulat atau bayangan tebal.
            </Text>
          </div>

          <div className="flex flex-wrap items-center gap-2 shrink-0">
            <CopyButton
              value="import { Button, Badge, Card, useToast } from '@/components/ui';"
              label="Salin Import Cepat"
              variant="black"
              size="md"
              onCopied={() => toast.success('Snippet import cepat tersalin!')}
            />
          </div>
        </div>

        <Divider label="TOKEN PALET BRAND BANTUKOOR" />

        <div className="grid grid-cols-2 md:grid-cols-4 gap-3">
          {BRAND_TOKENS.map((token) => (
            <ColorSwatch
              key={token.hex}
              hex={token.hex}
              name={token.name}
              role={token.role}
              onCopied={(hex) => toast.info(`Token warna ${hex} (${token.name}) disalin.`)}
            />
          ))}
        </div>
      </section>

      {/* Sticky Jump Navigation Bar */}
      <nav
        aria-label="Navigasi Bagian UI Kit"
        className="sticky top-16 z-20 bg-white border-2 border-slate-900 p-2.5 flex flex-wrap items-center justify-between gap-2"
      >
        <div className="flex items-center gap-2 px-2">
          <Layers className="size-4 text-[#0C8C5E]" />
          <span className="text-[11px] font-mono font-bold uppercase tracking-wider text-slate-900">
            Lompat ke Bagian:
          </span>
        </div>
        <div className="flex flex-wrap items-center gap-1.5">
          {JUMP_SECTIONS.map((sec, idx) => (
            <a
              key={sec.id}
              href={`#${sec.id}`}
              className="px-3 py-1.5 text-xs font-semibold border border-slate-200 bg-slate-50 text-slate-700 hover:bg-[#0C8C5E] hover:text-white hover:border-[#0C8C5E] transition-colors inline-flex items-center gap-1.5"
            >
              <span className="font-mono text-[10px] opacity-75">0{idx + 1}</span>
              <span>{sec.label}</span>
            </a>
          ))}
        </div>
      </nav>

      {/* =====================================================================
          01 : TIPOGRAFI & AKSI (5 KOMPONEN)
      ====================================================================== */}
      <section id="sec-01" className="scroll-mt-32 space-y-5">
        <SectionHeaderBlock
          code="01 : TIPOGRAFI & AKSI"
          title="Heading, Text, Button, IconButton & CopyButton"
          count={5}
          importLine="import { Heading, Text, Button, IconButton, CopyButton } from '@/components/ui';"
          onCopyImport={handleCopySectionImport}
        />

        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Heading & Text */}
          <Card accent>
            <CardHeader>
              <CardTitle>Heading &amp; Text (Sora + Tabular Monospace)</CardTitle>
              <CardDescription>
                Skala hierarki judul Level 1-4 dan varian teks untuk antarmuka serta data WITA/WA.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
              <Heading level={1}>Heading 1 — Koordinasi Ormawa</Heading>
              <Heading level={2}>Heading 2 — Manajemen Job Desk</Heading>
              <Heading level={3}>Heading 3 — Progres Kepanitiaan FGS</Heading>
              <Heading level={4}>Heading 4 — Catatan Desain &amp; Copywriting</Heading>
              <Heading level={3} mono>
                0857-3711-XXXX • 12:00 WITA • 84%
              </Heading>

              <Divider label="VARIAN TEXT" />

              <Text variant="lead">
                Lead: Pengingat otomatis dikirim pukul 12.00 WITA ke grup WhatsApp acara.
              </Text>
              <Text variant="body">
                Body: Setiap tugas terhubung langsung dengan Design Kit acara dan tautan workspace PIC.
              </Text>
              <Text variant="muted">
                Muted: Terakhir disinkronkan 2 menit lalu melalui Green-API Gateway.
              </Text>
              <Text variant="mono">
                Mono: /jobdesk/forkom-goes-to-school-fgs/ipang/1/hasil
              </Text>
              <Text variant="label">Label: PEMBERI TUGAS / KOORDINATOR</Text>
            </CardContent>
          </Card>

          {/* Button, IconButton & CopyButton */}
          <Card accent>
            <CardHeader>
              <CardTitle>Button, IconButton &amp; CopyButton</CardTitle>
              <CardDescription>
                Seluruh varian warna, ukuran, state loading/disabled, slot ikon, dan tombol salin.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="flex flex-wrap gap-2">
                <Button variant="primary">Primary (#0C8C5E)</Button>
                <Button variant="secondary">Secondary (#F97316)</Button>
                <Button variant="white">White</Button>
                <Button variant="black">Black</Button>
                <Button variant="outline">Outline</Button>
                <Button variant="ghost">Ghost</Button>
                <Button variant="success">Success</Button>
                <Button variant="danger">Danger</Button>
              </div>

              <Divider label="UKURAN & STATE" />

              <div className="flex flex-wrap items-center gap-2">
                <Button size="sm" leftIcon={<Plus className="size-3.5" />}>
                  Small (sm)
                </Button>
                <Button size="md" rightIcon={<ArrowRight className="size-3.5" />}>
                  Medium (md)
                </Button>
                <Button size="lg" variant="secondary" leftIcon={<Send className="size-4" />}>
                  Large (lg)
                </Button>
                <Button loading>Menyimpan...</Button>
                <Button disabled>Nonaktif</Button>
              </div>

              <Divider label="ICONBUTTON & COPYBUTTON" />

              <div className="flex flex-wrap items-center gap-2.5">
                <IconButton variant="primary" icon={<Plus className="size-4" />} label="Tambah" />
                <IconButton variant="white" icon={<Edit3 className="size-4" />} label="Edit" />
                <IconButton
                  variant="black"
                  icon={<ExternalLink className="size-4" />}
                  label="Buka Link"
                />
                <IconButton variant="outline" icon={<Link2 className="size-4" />} label="Tautkan" />
                <IconButton variant="danger" icon={<Trash2 className="size-4" />} label="Hapus" />

                <CopyButton
                  value="120363041234567890@g.us"
                  label="Salin ID Grup WA"
                  variant="white"
                  size="md"
                  onCopied={() => toast.info('ID Grup WhatsApp berhasil disalin.')}
                />
                <CopyButton
                  value="https://bantukoor.sumestawsome.xyz/jobdesk/fgs/ipang/1"
                  label="Salin Workspace"
                  variant="black"
                  size="md"
                  onCopied={() => toast.success('Tautan Workspace PIC disalin!')}
                />
              </div>
            </CardContent>
          </Card>
        </div>
      </section>

      {/* =====================================================================
          02 : BADGE & INDIKATOR (4 KOMPONEN)
      ====================================================================== */}
      <section id="sec-02" className="scroll-mt-32 space-y-5">
        <SectionHeaderBlock
          code="02 : BADGE & INDIKATOR"
          title="Badge, StatusDot, ProgressBar & Divider"
          count={4}
          importLine="import { Badge, StatusDot, ProgressBar, Divider } from '@/components/ui';"
          onCopyImport={handleCopySectionImport}
        />

        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <Card>
            <CardHeader>
              <CardTitle>Badge &amp; StatusDot</CardTitle>
              <CardDescription>
                Lencana kategori dan indikator status kotak persegi tajam tanpa lingkaran.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="flex flex-wrap gap-2">
                <Badge variant="primary">Primary</Badge>
                <Badge variant="secondary">Secondary</Badge>
                <Badge variant="neutral">Neutral</Badge>
                <Badge variant="black">Black</Badge>
                <Badge variant="outline">Outline</Badge>
                <Badge variant="success" icon={<CheckCircle2 className="size-3" />}>
                  Approved
                </Badge>
                <Badge variant="warning" icon={<Clock className="size-3" />}>
                  H-1 Deadline
                </Badge>
                <Badge variant="danger" icon={<AlertTriangle className="size-3" />}>
                  Overdue
                </Badge>
              </div>

              <Divider label="STATUSDOT LIVE" />

              <div className="flex flex-wrap gap-2.5">
                <StatusDot label="LIVE API SYNC" tone="primary" pulse />
                <StatusDot label="Sandbox Mode" tone="warning" pulse />
                <StatusDot label="Sedang Dikerjakan" tone="secondary" />
                <StatusDot label="Menunggu Review" tone="black" />
                <StatusDot label="Approved" tone="success" />
                <StatusDot label="Stuck / Kendala" tone="danger" />
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>ProgressBar &amp; Divider</CardTitle>
              <CardDescription>
                Bilah progres persentase tabular-nums dan garis pemisah horizontal.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <ProgressBar
                label="Progres Kepanitiaan Forkom Goes To School (FGS)"
                value={78}
                color="primary"
                size="md"
              />
              <ProgressBar
                label="Materi Publikasi Pra-Acara"
                value={45}
                color="secondary"
                size="md"
              />
              <ProgressBar
                label="Kesiapan Design Kit & Master Drive"
                value={100}
                color="success"
                size="sm"
              />
              <ProgressBar
                label="Arsip Dokumentasi Pasca-Acara"
                value={20}
                color="black"
                size="lg"
              />

              <Divider label="CONTOH DIVIDER DENGAN LABEL" />
              <Divider />
            </CardContent>
          </Card>
        </div>
      </section>

      {/* =====================================================================
          03 : FORM & INPUT (7 KOMPONEN)
      ====================================================================== */}
      <section id="sec-03" className="scroll-mt-32 space-y-5">
        <SectionHeaderBlock
          code="03 : FORM & INPUT"
          title="Input, Textarea, Select, Checkbox, SearchInput, FileUploadZone & ColorSwatch"
          count={7}
          importLine="import { Input, Textarea, Select, Checkbox, SearchInput, FileUploadZone, ColorSwatch } from '@/components/ui';"
          onCopyImport={handleCopySectionImport}
        />

        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          <Card>
            <CardHeader>
              <CardTitle>Input, SearchInput, Select &amp; Textarea</CardTitle>
              <CardDescription>
                Kontrol input form terstandardisasi dengan validasi error, hint, dan penghitung karakter.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-4">
              <SearchInput
                value={searchQuery}
                onChange={setSearchQuery}
                placeholder="Cari tugas, nama PIC, atau ID grup WhatsApp..."
              />

              <Input
                label="Judul Tugas / Job Desk"
                required
                value={taskTitle}
                onChange={(e) => setTaskTitle(e.target.value)}
                leftIcon={<ClipboardList className="size-4" />}
                hint="Gunakan kata kerja jelas agar AI & sistem kategori mudah mendeteksi."
              />

              <Input
                label="Email Koordinator (Contoh Error)"
                defaultValue="bukan-email-valid"
                leftIcon={<Mail className="size-4" />}
                error="Format alamat email tidak valid."
              />

              <Select
                label="Lingkup Acara / Divisi"
                required
                value={selectedScope}
                onChange={(e) => setSelectedScope(e.target.value)}
                options={[
                  { value: 'fgs', label: 'Forkom Goes To School (FGS)' },
                  { value: 'pelantikan', label: 'Pelantikan Pengurus Ormawa 2026' },
                  { value: 'humas', label: 'Divisi Humas & Media Kreatif' },
                ]}
              />

              <Textarea
                label="Brief & Copywriting Wajib"
                rows={3}
                value={briefText}
                onChange={(e) => setBriefText(e.target.value)}
                showCount
                maxLength={300}
              />

              <div className="space-y-2.5 pt-1">
                <Checkbox
                  label="Informasikan progres ke grup WhatsApp panitia"
                  description="Mengirim pesan tag @PIC otomatis melalui Green-API Gateway."
                  checked={notifyWa}
                  onChange={setNotifyWa}
                />
                <Checkbox
                  label="Kunci Design Kit acara untuk seluruh tugas baru"
                  checked={agreedKit}
                  onChange={setAgreedKit}
                />
              </div>
            </CardContent>
          </Card>

          <Card>
            <CardHeader>
              <CardTitle>FileUploadZone &amp; ColorSwatch (Design Kit FGS)</CardTitle>
              <CardDescription>
                Area seret-lepas berkas hasil PIC serta komponen palet warna HEX dengan klik salin.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
              <FileUploadZone
                label="Setor Berkas Karya PIC (Drag & Drop)"
                hint="Mendukung gambar PNG/JPG, PDF, atau arsip aset maksimal 25MB"
                file={uploadedFile}
                onFileSelect={(picked) => {
                  setUploadedFile(picked);
                  if (picked) {
                    toast.success(`Berkas "${picked.name}" siap diunggah.`);
                  }
                }}
              />

              <Divider label="PALET WARNA DESIGN KIT FGS" />

              <div className="grid grid-cols-2 sm:grid-cols-4 gap-3">
                {FGS_PALETTE.map((swatch) => (
                  <ColorSwatch
                    key={swatch.hex}
                    hex={swatch.hex}
                    name={swatch.name}
                    role={swatch.role}
                    onCopied={(hex) => toast.success(`Kode warna ${hex} disalin ke clipboard!`)}
                  />
                ))}
              </div>
            </CardContent>
          </Card>
        </div>
      </section>

      {/* =====================================================================
          04 : KARTU & DATA (5 KOMPONEN)
      ====================================================================== */}
      <section id="sec-04" className="scroll-mt-32 space-y-5">
        <SectionHeaderBlock
          code="04 : KARTU & DATA"
          title="Card, StatCard, Table, Avatar & CodeBlock"
          count={5}
          importLine="import { Card, CardHeader, CardTitle, CardDescription, CardContent, CardFooter, StatCard, Table, TableHead, TableBody, TableRow, TableHeaderCell, TableCell, Avatar, CodeBlock } from '@/components/ui';"
          onCopyImport={handleCopySectionImport}
        />

        {/* StatCard KPI Demo */}
        <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
          <StatCard
            label="Total Job Desk Aktif"
            value="24"
            hint="18 tugas acara, 6 divisi"
            tone="primary"
            trend="+4 minggu ini"
            icon={<ClipboardList className="size-4" />}
          />
          <StatCard
            label="Tugas Mendesak (<= H-1)"
            value="3"
            hint="Jadwal reminder 12.00 WITA"
            tone="secondary"
            icon={<Bell className="size-4" />}
          />
          <StatCard
            label="Progres Acara FGS"
            value="78%"
            hint="14 dari 18 item approved"
            tone="black"
            icon={<Flag className="size-4" />}
          />
          <StatCard
            label="Anggota Panitia Aktif"
            value="19"
            hint="Siap di-mention bot WA"
            tone="neutral"
            icon={<Users className="size-4" />}
          />
        </div>

        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Card & Avatar */}
          <Card hoverable>
            <CardHeader>
              <div className="flex items-center justify-between gap-2">
                <div>
                  <CardTitle>Struktur Card &amp; Avatar Anggota</CardTitle>
                  <CardDescription>
                    Bingkai avatar persegi tajam dengan fallback otomatis 2 huruf inisial nama.
                  </CardDescription>
                </div>
                <Badge variant="primary">ACTIVE</Badge>
              </div>
            </CardHeader>
            <CardContent className="space-y-4">
              <div className="flex flex-wrap items-center gap-3">
                <Avatar name="Gede Suma Wardana" size="sm" tone="primary" />
                <Avatar name="Ipang Suryadi" size="md" tone="black" />
                <Avatar name="Ni Luh Putu Ayu" size="md" tone="secondary" />
                <Avatar name="Kadek Dwi Pratama" size="lg" tone="neutral" />
                <Avatar
                  src="https://ui-avatars.com/api/?name=Bantu+Koor&background=0C8C5E&color=fff"
                  name="Bantu Koor"
                  size="lg"
                />
              </div>

              <Divider label="PRATINJAU KARTU ACARA" />

              <div className="p-4 border border-slate-200 bg-slate-50 space-y-2">
                <div className="flex items-center justify-between">
                  <span className="text-xs font-bold text-slate-900">
                    Forkom Goes To School (FGS) 2026
                  </span>
                  <span className="text-[11px] font-mono tabular-nums text-slate-500">
                    24 Nov 2026
                  </span>
                </div>
                <Text variant="muted">
                  Koordinator Acara: Gede Suma Wardana • 14 Anggota Panitia Terdaftar
                </Text>
              </div>
            </CardContent>
            <CardFooter>
              <span className="text-[11px] font-mono text-slate-500">
                SYNC: GREEN-API CLUSTER 7107
              </span>
              <Button size="sm" variant="primary" rightIcon={<ArrowRight className="size-3.5" />}>
                Buka Acara
              </Button>
            </CardFooter>
          </Card>

          {/* CodeBlock */}
          <CodeBlock
            title="Contoh Penggunaan Service WhatsApp & UI Kit"
            language="jsx"
            onCopied={() => toast.success('Snippet kode berhasil disalin!')}
            code={`import { Button, Badge, ColorSwatch, useToast } from '@/components/ui';

export function DesignKitCard() {
  const toast = useToast();
  return (
    <ColorSwatch
      hex="#0C8C5E"
      name="Forest Green"
      onCopied={(hex) => toast.success(\`HEX \${hex} tersalin\`) }
    />
  );
}`}
          />
        </div>

        {/* Table Presisi */}
        <Table>
          <TableHead>
            <TableRow>
              <TableHeaderCell>ID</TableHeaderCell>
              <TableHeaderCell>Nama Job Desk</TableHeaderCell>
              <TableHeaderCell>PIC Pelaksana</TableHeaderCell>
              <TableHeaderCell>Deadline (WITA)</TableHeaderCell>
              <TableHeaderCell>Status</TableHeaderCell>
            </TableRow>
          </TableHead>
          <TableBody>
            <TableRow>
              <TableCell className="font-mono font-bold tabular-nums">#FGS-01</TableCell>
              <TableCell className="font-semibold">Pamflet Open Recruitment FGS</TableCell>
              <TableCell>
                <div className="flex items-center gap-2">
                  <Avatar name="Ipang" size="sm" tone="primary" />
                  <span>Ipang (@62857xxxx)</span>
                </div>
              </TableCell>
              <TableCell className="font-mono tabular-nums">18 Nov 2026, 12:00</TableCell>
              <TableCell>
                <Badge variant="success">Approved</Badge>
              </TableCell>
            </TableRow>
            <TableRow>
              <TableCell className="font-mono font-bold tabular-nums">#FGS-02</TableCell>
              <TableCell className="font-semibold">Banner Panggung Utama 4x2m</TableCell>
              <TableCell>
                <div className="flex items-center gap-2">
                  <Avatar name="Kadek Dwi" size="sm" tone="secondary" />
                  <span>Kadek Dwi (@62819xxxx)</span>
                </div>
              </TableCell>
              <TableCell className="font-mono tabular-nums">20 Nov 2026, 17:00</TableCell>
              <TableCell>
                <Badge variant="warning">Menunggu Approval</Badge>
              </TableCell>
            </TableRow>
            <TableRow>
              <TableCell className="font-mono font-bold tabular-nums">#FGS-03</TableCell>
              <TableCell className="font-semibold">Sertifikat Pembicara &amp; Panitia</TableCell>
              <TableCell>
                <div className="flex items-center gap-2">
                  <Avatar name="Gede Suma" size="sm" tone="black" />
                  <span>Gede Suma (@62858xxxx)</span>
                </div>
              </TableCell>
              <TableCell className="font-mono tabular-nums">22 Nov 2026, 20:00</TableCell>
              <TableCell>
                <Badge variant="primary">Sedang Dikerjakan</Badge>
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </section>

      {/* =====================================================================
          05 : ALERT, TOAST & MODAL (4 KOMPONEN)
      ====================================================================== */}
      <section id="sec-05" className="scroll-mt-32 space-y-5">
        <SectionHeaderBlock
          code="05 : ALERT, TOAST & MODAL"
          title="Alert, ToastProvider (useToast), Modal & ConfirmDialog"
          count={4}
          importLine="import { Alert, ToastProvider, useToast, Modal, ConfirmDialog } from '@/components/ui';"
          onCopyImport={handleCopySectionImport}
        />

        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Alert Stack */}
          <Card>
            <CardHeader>
              <CardTitle>Alert Inline (4 Varian)</CardTitle>
              <CardDescription>
                Notifikasi inline untuk panduan form, konfirmasi sinkronisasi, hingga catatan revisi.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
              {showInlineAlert ? (
                <Alert
                  variant="info"
                  title="Mode Sandbox Aktif"
                  onClose={() => setShowInlineAlert(false)}
                >
                  Seluruh notifikasi WhatsApp otomatis diarahkan ke grup Sandbox Coba JobdexIn.
                </Alert>
              ) : (
                <Button size="sm" variant="white" onClick={() => setShowInlineAlert(true)}>
                  Tampilkan Kembali Alert Info
                </Button>
              )}

              <Alert variant="success" title="Tugas Disetujui (Approved)">
                Hasil desain sudah final dan berhasil diarsipkan ke Bank Referensi Ormawa.
              </Alert>

              <Alert variant="warning" title="Reminder H-1 Pukul 12.00 WITA">
                Terdapat 2 tugas dengan tenggat besok yang belum disetor oleh PIC.
              </Alert>

              <Alert variant="danger" title="Perlu Revisi Koordinator">
                Logo sponsor di pojok kanan bawah terlalu kecil dan warna tombol belum memakai #F97316.
              </Alert>
            </CardContent>
          </Card>

          {/* Live Toast, Modal & ConfirmDialog Demo */}
          <Card>
            <CardHeader>
              <CardTitle>Uji Coba Live Toast, Modal &amp; ConfirmDialog</CardTitle>
              <CardDescription>
                Klik tombol di bawah untuk menguji notifikasi toast global serta dialog overlay tajam.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
              <div>
                <Text variant="label" className="mb-2">
                  Pemicu Live Toast (useToast Hook)
                </Text>
                <div className="flex flex-wrap gap-2">
                  <Button
                    size="sm"
                    variant="primary"
                    onClick={() =>
                      toast.success('Pesan pengingat berhasil dikirim ke grup WhatsApp!', {
                        title: 'Green-API Terkirim',
                      })
                    }
                  >
                    Toast Success
                  </Button>
                  <Button
                    size="sm"
                    variant="danger"
                    onClick={() =>
                      toast.error('Koneksi ke instance WhatsApp terputus. Periksa token Anda.', {
                        title: 'Gateway Gagal',
                      })
                    }
                  >
                    Toast Error
                  </Button>
                  <Button
                    size="sm"
                    variant="secondary"
                    onClick={() =>
                      toast.warning('Tenggat pamflet FGS tersisa kurang dari 24 jam.')
                    }
                  >
                    Toast Warning
                  </Button>
                  <Button
                    size="sm"
                    variant="black"
                    onClick={() => toast.info('Menggunakan Design Kit acara FGS secara otomatis.')}
                  >
                    Toast Info
                  </Button>
                </div>
              </div>

              <Divider label="MODAL & DIALOG KONFIRMASI" />

              <div className="flex flex-wrap items-center gap-2.5">
                <Button
                  variant="outline"
                  leftIcon={<Sparkles className="size-4" />}
                  onClick={() => {
                    setModalSize('md');
                    setModalOpen(true);
                  }}
                >
                  Buka Preview Modal (MD)
                </Button>

                <Button
                  variant="white"
                  onClick={() => {
                    setModalSize('lg');
                    setModalOpen(true);
                  }}
                >
                  Buka Modal Besar (LG)
                </Button>

                <Button
                  variant="danger"
                  leftIcon={<Trash2 className="size-4" />}
                  onClick={() => setConfirmOpen(true)}
                >
                  Uji ConfirmDialog Hapus
                </Button>
              </div>
            </CardContent>
          </Card>
        </div>
      </section>

      {/* =====================================================================
          06 : NAVIGASI & STATE (4 KOMPONEN)
      ====================================================================== */}
      <section id="sec-06" className="scroll-mt-32 space-y-5">
        <SectionHeaderBlock
          code="06 : NAVIGASI & STATE"
          title="Tabs, Breadcrumb, EmptyState & Skeleton"
          count={4}
          importLine="import { Tabs, Breadcrumb, EmptyState, Skeleton } from '@/components/ui';"
          onCopyImport={handleCopySectionImport}
        />

        <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
          {/* Tabs & Breadcrumb */}
          <Card>
            <CardHeader>
              <CardTitle>Breadcrumb &amp; Tabs (Underline + Boxed)</CardTitle>
              <CardDescription>
                Jejak navigasi hierarkis dan perpindahan konten tab dengan lencana angka.
              </CardDescription>
            </CardHeader>
            <CardContent className="space-y-5">
              <div className="p-3 bg-slate-50 border border-slate-200">
                <Breadcrumb
                  items={[
                    { label: 'Dashboard', to: '/dashboard' },
                    { label: 'Acara', to: '/dashboard/events' },
                    { label: 'Forkom Goes To School (FGS)' },
                  ]}
                />
              </div>

              <Tabs
                activeTab={underlineTab}
                onChange={setUnderlineTab}
                variant="underline"
                tabs={[
                  {
                    key: 'brief',
                    label: 'Brief Tugas',
                    icon: <ClipboardList className="size-3.5" />,
                    content: (
                      <div className="p-3 bg-slate-50 border border-slate-200 text-xs text-slate-700">
                        Tab aktif: <strong>Brief Tugas</strong> — menampilkan arahan visual, copywriting, dan tautan Design Kit.
                      </div>
                    ),
                  },
                  {
                    key: 'members',
                    label: 'Anggota Panitia',
                    badge: 14,
                    icon: <Users className="size-3.5" />,
                    content: (
                      <div className="p-3 bg-slate-50 border border-slate-200 text-xs text-slate-700">
                        Tab aktif: <strong>Anggota Panitia</strong> — 14 anggota siap dipilih sebagai PIC.
                      </div>
                    ),
                  },
                  {
                    key: 'wa',
                    label: 'Grup WhatsApp',
                    icon: <MessageSquare className="size-3.5" />,
                    content: (
                      <div className="p-3 bg-slate-50 border border-slate-200 text-xs text-slate-700">
                        Tab aktif: <strong>Grup WhatsApp</strong> — terhubung ke Coba JobdexIn (@g.us).
                      </div>
                    ),
                  },
                ]}
              />

              <Divider label="TABS VARIAN BOXED" />

              <Tabs
                activeTab={boxedTab}
                onChange={setBoxedTab}
                variant="boxed"
                tabs={[
                  { key: 'semua', label: 'Semua', badge: 24 },
                  { key: 'revisi', label: 'Perlu Revisi', badge: 2 },
                  { key: 'approved', label: 'Approved', badge: 18 },
                ]}
              />
            </CardContent>
          </Card>

          {/* EmptyState & Skeleton */}
          <div className="space-y-6">
            <EmptyState
              icon={<FolderOpen className="size-6" />}
              title="Belum Ada Referensi Desain Terarsip"
              description="Saat koordinator menyetujui (Approve) hasil desain PIC, tautan karya dapat diarsipkan otomatis ke Bank Referensi."
              action={
                <Button
                  size="sm"
                  variant="primary"
                  leftIcon={<Plus className="size-3.5" />}
                  onClick={() => toast.info('Aksi CTA EmptyState dipicu!')}
                >
                  Tambah Referensi Manual
                </Button>
              }
            />

            <Card>
              <CardHeader>
                <CardTitle>Skeleton Loading State</CardTitle>
                <CardDescription>
                  Placeholder animasi pulse persegi tajam saat memuat data dari API Laravel.
                </CardDescription>
              </CardHeader>
              <CardContent className="space-y-4">
                <div className="grid grid-cols-2 gap-3">
                  <Skeleton variant="card" />
                  <Skeleton variant="card" />
                </div>
                <Skeleton variant="text" lines={3} />
              </CardContent>
            </Card>
          </div>
        </div>
      </section>

      {/* MODAL PREVIEW DEMO */}
      <Modal
        isOpen={modalOpen}
        onClose={() => setModalOpen(false)}
        title="Pratinjau Modal BantuKoor UI Kit"
        subtitle="KOMPONEN MODAL SHARP 0PX"
        size={modalSize}
        footer={
          <>
            <Button variant="white" size="sm" onClick={() => setModalOpen(false)}>
              Tutup
            </Button>
            <Button
              variant="primary"
              size="sm"
              leftIcon={<ShieldCheck className="size-3.5" />}
              onClick={() => {
                setModalOpen(false);
                toast.success('Perubahan dari dalam Modal berhasil disimulasikan.');
              }}
            >
              Simpan Simulasi
            </Button>
          </>
        }
      >
        <div className="space-y-4">
          <Alert variant="info" title="Ukuran Aktif">
            Modal sedang dibuka dengan ukuran <strong className="font-mono uppercase">{modalSize}</strong> dan mendukung penutupan via tombol <code>ESC</code> atau klik backdrop.
          </Alert>
          <Input
            label="Nama Contoh Pengingat"
            defaultValue="Digest Harian Job Desk FGS 12.00 WITA"
            leftIcon={<Activity className="size-4" />}
          />
          <ProgressBar label="Kesiapan Preview" value={90} color="primary" />
        </div>
      </Modal>

      {/* CONFIRM DIALOG DEMO */}
      <ConfirmDialog
        isOpen={confirmOpen}
        onClose={() => setConfirmOpen(false)}
        onConfirm={handleConfirmDeleteDemo}
        loading={confirmLoading}
        variant="danger"
        title="Hapus Job Desk Simulasi?"
        description="Tindakan ini akan menghapus data tugas simulasi beserta seluruh riwayat unggahan PIC secara permanen."
        confirmLabel="Ya, Hapus Sekarang"
        cancelLabel="Batalkan"
      />
    </div>
  );
}
