import { useState } from 'react';
import { Link } from 'react-router-dom';
import {
  ArrowRight,
  Bell,
  Bot,
  CheckCheck,
  CheckCircle2,
  ChevronDown,
  ClipboardList,
  Clock,
  FileSpreadsheet,
  FolderArchive,
  Layers,
  LayoutDashboard,
  MessageSquare,
  ShieldCheck,
  Sparkles,
  Users,
} from 'lucide-react';
import {
  Avatar,
  Badge,
  Button,
  Card,
  CardContent,
  Heading,
  StatusDot,
  Text,
} from '@/components/ui';
import { useAuth } from '../contexts/AuthContext';

const FAQ_ITEMS = [
  {
    question: 'Apakah butuh nomor WhatsApp khusus untuk bot?',
    answer:
      'Tidak perlu. BantuKoor sudah menyediakan layanan bot WhatsApp resmi terverifikasi yang langsung siap dihubungkan ke grup kepanitiaan atau mengirim pesan pengingat ke nomor PIC masing-masing.',
  },
  {
    question: 'Berapa banyak divisi dan anggota yang dapat didaftarkan?',
    answer:
      'Setiap workspace ormawa dapat menampung seluruh divisi kepengurusan maupun kepanitiaan lintas acara tanpa batasan ketat, lengkap dengan pengaturan hak akses per peran global, divisi, dan acara.',
  },
  {
    question: 'Bagaimana jika PIC tidak memiliki akun website?',
    answer:
      'PIC tetap menerima notifikasi ringkasan tugas dan tenggat melalui grup atau chat WhatsApp, dan koordinator tetap dapat memantau status serta mengirim pengingat langsung lewat tombol WhatsApp di dashboard.',
  },
  {
    question: 'Apakah data kepanitiaan dapat diekspor untuk lampiran LPJ?',
    answer:
      'Ya. Seluruh riwayat perubahan status, daftar tugas, checklist, dan catatan audit trail tersimpan rapi per acara sehingga siap direkap untuk laporan pertanggungjawaban pasca kegiatan.',
  },
];

function PlusDivider() {
  return (
    <div className="max-w-[1200px] mx-auto px-6 relative">
      <div className="border-t border-slate-200 w-full relative">
        <span className="absolute -top-2.5 left-0 text-xs font-mono text-slate-400 select-none pointer-events-none">
          +
        </span>
        <span className="absolute -top-2.5 right-0 text-xs font-mono text-slate-400 select-none pointer-events-none">
          +
        </span>
      </div>
    </div>
  );
}

export default function LandingPage() {
  const { token, user } = useAuth();
  const isAuthenticated = Boolean(token && user);
  const [openFaqIndex, setOpenFaqIndex] = useState(0);

  return (
    <div className="min-h-screen bg-white text-slate-900 font-sans antialiased selection:bg-[#0C8C5E] selection:text-white">
      {/* Sticky Header Navbar */}
      <header className="sticky top-0 z-50 bg-white/95 backdrop-blur-sm border-b border-slate-200">
        <div className="max-w-[1200px] mx-auto px-6 h-16 flex items-center justify-between gap-4">
          <Link to="/" className="flex items-center gap-2.5 text-inherit no-underline">
            <div className="size-8 bg-[#0C8C5E] flex items-center justify-center text-white font-bold text-base">
              <Layers className="size-4" />
            </div>
            <span className="text-lg font-bold tracking-tight text-slate-900">
              Bantu<span className="text-[#0C8C5E]">Koor</span>
            </span>
            <Badge variant="secondary">v1.0</Badge>
          </Link>

          <nav className="hidden md:flex items-center gap-7" aria-label="Menu Utama">
            <a href="#fitur" className="text-sm font-medium text-slate-600 hover:text-slate-900 transition-colors">
              Fitur Utama
            </a>
            <a href="#alur" className="text-sm font-medium text-slate-600 hover:text-slate-900 transition-colors">
              Alur Kerja
            </a>
            <a href="#wa-bot" className="text-sm font-medium text-slate-600 hover:text-slate-900 transition-colors">
              Integrasi WhatsApp
            </a>
            <a href="#testimoni" className="text-sm font-medium text-slate-600 hover:text-slate-900 transition-colors">
              Testimoni
            </a>
            <a href="#faq" className="text-sm font-medium text-slate-600 hover:text-slate-900 transition-colors">
              FAQ
            </a>
          </nav>

          <div className="flex items-center gap-2.5">
            {isAuthenticated ? (
              <Link to="/dashboard">
                <Button variant="primary" size="sm" leftIcon={<LayoutDashboard className="size-4" />}>
                  Buka Dashboard
                </Button>
              </Link>
            ) : (
              <>
                <Link to="/login">
                  <Button variant="white" size="sm">
                    Masuk
                  </Button>
                </Link>
                <Link to="/register">
                  <Button variant="primary" size="sm">
                    Buat Workspace
                  </Button>
                </Link>
              </>
            )}
          </div>
        </div>
      </header>

      <PlusDivider />

      {/* Hero Section (Grid 16 Kolom) */}
      <section className="py-12 lg:py-20 relative bg-white">
        <div className="max-w-[1200px] mx-auto px-6">
          <div className="grid grid-cols-1 lg:grid-cols-16 gap-10 lg:gap-12 items-center">
            <div className="lg:col-span-7 flex flex-col justify-center">
              <Badge
                variant="outline"
                size="md"
                icon={<Sparkles className="size-3.5 text-[#F97316]" />}
                className="w-fit mb-5 border-slate-300"
              >
                Terintegrasi WhatsApp Cloud Bot
              </Badge>

              <Heading level={1} className="text-3xl sm:text-4xl lg:text-[44px] leading-[1.08] tracking-[-0.03em] mb-4">
                Koordinasi divisi rapi, tanpa ada tugas yang terlewat.
              </Heading>

              <Text variant="lead" className="mb-7 max-w-xl">
                Kelola pembagian tugas, progress, dan koordinasi divisi dalam satu dashboard
                terpusat. Dilengkapi bot pengingat WhatsApp otomatis ke grup panitia.
              </Text>

              <div className="flex flex-wrap items-center gap-3 mb-10">
                <Link to={isAuthenticated ? '/dashboard' : '/register'}>
                  <Button variant="primary" size="lg" rightIcon={<ArrowRight className="size-4" />}>
                    {isAuthenticated ? 'Buka Dashboard' : 'Buat Workspace'}
                  </Button>
                </Link>
                <a href="#demo">
                  <Button variant="white" size="lg">
                    Lihat Demo
                  </Button>
                </a>
              </div>

              <div className="grid grid-cols-3 gap-4 pt-6 border-t border-slate-200">
                <div>
                  <Heading level={2} mono className="text-[#0C8C5E]">
                    120+
                  </Heading>
                  <Text variant="muted">Organisasi &amp; Event</Text>
                </div>
                <div>
                  <Heading level={2} mono className="text-[#F97316]">
                    45.000+
                  </Heading>
                  <Text variant="muted">Tugas Terselesaikan</Text>
                </div>
                <div>
                  <Heading level={2} mono className="text-[#0C8C5E]">
                    99.4%
                  </Heading>
                  <Text variant="muted">Ketepatan Waktu</Text>
                </div>
              </div>
            </div>

            {/* Live Preview Dashboard Mockup */}
            <div className="lg:col-span-9" id="demo">
              <Card className="overflow-hidden border-slate-300">
                <div className="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
                  <div className="flex items-center gap-1.5">
                    <span className="size-2.5 bg-slate-300" />
                    <span className="size-2.5 bg-slate-300" />
                    <span className="size-2.5 bg-slate-300" />
                  </div>
                  <Text variant="mono" className="text-slate-500">
                    BantuKoor / Dashboard Workspace
                  </Text>
                  <Badge variant="secondary">Live Preview</Badge>
                </div>

                {/* Mockup UI Dashboard BantuKoor */}
                <div className="p-3 sm:p-5 bg-slate-50/70">
                  <div className="bg-white border border-slate-200 grid grid-cols-12 min-h-[340px]">
                    {/* Mini Sidebar */}
                    <div className="col-span-4 sm:col-span-3 border-r border-slate-200 p-3 flex flex-col justify-between bg-white">
                      <div className="space-y-3">
                        <div className="px-2 py-1.5 bg-[#F97316]/10 border border-[#F97316]/30 text-[#C2410C]">
                          <div className="text-[10px] font-mono uppercase">FORKOM KIP</div>
                          <div className="text-[10px] text-slate-700 font-semibold truncate">
                            Humas &amp; Medkraf
                          </div>
                        </div>

                        <div className="space-y-1 text-[11px]">
                          <div className="px-2 py-1.5 bg-[#0C8C5E]/10 text-[#0C8C5E] border-l-2 border-[#0C8C5E] font-semibold flex items-center gap-1.5">
                            <LayoutDashboard className="size-3 shrink-0" />
                            <span>Dashboard</span>
                          </div>
                          <div className="px-2 py-1.5 text-slate-600 flex items-center gap-1.5">
                            <ClipboardList className="size-3 shrink-0" />
                            <span>Job Desk</span>
                          </div>
                          <div className="px-2 py-1.5 text-slate-600 flex items-center gap-1.5">
                            <Users className="size-3 shrink-0" />
                            <span>Anggota (14)</span>
                          </div>
                        </div>
                      </div>

                      <div className="pt-2 border-t border-slate-200">
                        <div className="text-[10px] font-bold text-slate-900">Cheentya</div>
                        <div className="text-[9px] font-mono text-slate-500 uppercase">
                          Koordinator Divisi
                        </div>
                      </div>
                    </div>

                    {/* Mini Workspace Area */}
                    <div className="col-span-8 sm:col-span-9 p-3.5 sm:p-4 space-y-3.5">
                      <div className="flex items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
                        <div>
                          <div className="text-xs font-bold text-slate-900">
                            Forkom Goes To School (FGS) 2026
                          </div>
                          <Text variant="mono" className="text-[10px] text-slate-500">
                            UNDIKSHA • 20 Nov 2026
                          </Text>
                        </div>
                        <Badge variant="primary">Persiapan</Badge>
                      </div>

                      {/* 3 Mini Metrics */}
                      <div className="grid grid-cols-3 gap-2">
                        <div className="p-2 border border-slate-200 bg-slate-50">
                          <div className="text-[9px] font-mono uppercase text-slate-500">
                            Job Desk
                          </div>
                          <div className="text-sm font-bold font-mono tabular-nums text-slate-900 mt-0.5">
                            12
                          </div>
                        </div>
                        <div className="p-2 border border-[#F97316]/30 bg-[#F97316]/10">
                          <div className="text-[9px] font-mono uppercase text-[#C2410C]">
                            Mendesak
                          </div>
                          <div className="text-sm font-bold font-mono tabular-nums text-[#F97316] mt-0.5">
                            3
                          </div>
                        </div>
                        <div className="p-2 border border-[#0C8C5E]/30 bg-[#0C8C5E]/10">
                          <div className="text-[9px] font-mono uppercase text-[#0C8C5E]">
                            Progres
                          </div>
                          <div className="text-sm font-bold font-mono tabular-nums text-[#0C8C5E] mt-0.5">
                            68%
                          </div>
                        </div>
                      </div>

                      {/* Mock Task Queue */}
                      <div className="border border-slate-200 divide-y divide-slate-200">
                        <div className="p-2.5 flex items-center justify-between gap-2">
                          <div className="min-w-0">
                            <div className="text-[11px] font-bold text-slate-900 truncate">
                              Pamflet Informasi Kegiatan FGS
                            </div>
                            <Text variant="mono" className="text-[10px] text-slate-500">
                              PIC: IPANG • H-2 Deadline
                            </Text>
                          </div>
                          <Badge variant="secondary" className="shrink-0">
                            Prioritas Tinggi
                          </Badge>
                        </div>

                        <div className="p-2.5 flex items-center justify-between gap-2">
                          <div className="min-w-0">
                            <div className="text-[11px] font-bold text-slate-900 truncate">
                              Desain Piagam Panitia FGS
                            </div>
                            <Text variant="mono" className="text-[10px] text-slate-500">
                              PIC: Putu Srisila • Canva Kit
                            </Text>
                          </div>
                          <Badge variant="primary" className="shrink-0">
                            Dikerjakan
                          </Badge>
                        </div>

                        <div className="p-2.5 flex items-center justify-between gap-2">
                          <div className="min-w-0">
                            <div className="text-[11px] font-bold text-slate-900 truncate">
                              Rundown &amp; Peminjaman Gedung PDK 2026
                            </div>
                            <Text variant="mono" className="text-[10px] text-slate-500">
                              PIC: Gede Suma Wardana • Sekretaris
                            </Text>
                          </div>
                          <Badge variant="neutral" className="shrink-0">
                            Approval
                          </Badge>
                        </div>
                      </div>
                    </div>
                  </div>
                </div>
              </Card>
            </div>
          </div>
        </div>
      </section>

      <PlusDivider />

      {/* Section #alur: Fondasi Koordinasi */}
      <section className="py-16 sm:py-20 bg-white border-y border-slate-200" id="alur">
        <div className="max-w-[1200px] mx-auto px-6">
          <div className="max-w-2xl mb-12 space-y-3">
            <Badge variant="primary" size="md">
              Fondasi Koordinasi
            </Badge>
            <Heading level={2} className="text-2xl sm:text-3xl">
              Tiga pilar koordinasi divisi tanpa drama komunikasi.
            </Heading>
            <Text variant="lead">
              Dirancang khusus untuk kepengurusan organisasi, kepanitiaan event, dan unit
              kegiatan yang membutuhkan transparansi tinggi tanpa ribet.
            </Text>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 border border-slate-200 bg-white divide-y md:divide-y-0 md:divide-x divide-slate-200">
            <div className="p-6 sm:p-8 flex flex-col justify-start">
              <Text variant="label" className="text-[#0C8C5E] mb-3">
                01 / Struktur Jelas
              </Text>
              <div className="size-9 bg-slate-50 border border-slate-200 flex items-center justify-center mb-4">
                <CheckCircle2 className="size-5 text-[#0C8C5E]" />
              </div>
              <Heading level={3} className="mb-2">
                Distribusi Jobdesk &amp; PIC Pasti
              </Heading>
              <Text variant="muted" className="text-sm">
                Setiap tugas memiliki Penanggung Jawab (PIC) tunggal, tenggat waktu spesifik,
                dan link dokumen pendukung. Tidak ada lagi alasan saling lempar tanggung jawab.
              </Text>
            </div>

            <div className="p-6 sm:p-8 flex flex-col justify-start">
              <Text variant="label" className="text-[#F97316] mb-3">
                02 / Otomasi WA
              </Text>
              <div className="size-9 bg-slate-50 border border-slate-200 flex items-center justify-center mb-4">
                <MessageSquare className="size-5 text-[#F97316]" />
              </div>
              <Heading level={3} className="mb-2">
                Pengingat Otomatis ke WhatsApp
              </Heading>
              <Text variant="muted" className="text-sm">
                Bot WhatsApp cerdas mengirimkan reminder berkala ke nomor PIC atau grup divisi.
                Koordinator dan ketua tidak perlu repot menagih manual satu per satu setiap
                malam.
              </Text>
            </div>

            <div className="p-6 sm:p-8 flex flex-col justify-start">
              <Text variant="label" className="text-[#0C8C5E] mb-3">
                03 / Visibilitas Real-Time
              </Text>
              <div className="size-9 bg-slate-50 border border-slate-200 flex items-center justify-center mb-4">
                <Layers className="size-5 text-[#0C8C5E]" />
              </div>
              <Heading level={3} className="mb-2">
                Pantauan Progres &amp; Rekap LPJ
              </Heading>
              <Text variant="muted" className="text-sm">
                Ketua pelaksana dapat melihat persentase kesiapan acara dalam sekejap. Seluruh
                riwayat tugas siap diekspor ke format rekap untuk lampiran LPJ kepanitiaan.
              </Text>
            </div>
          </div>
        </div>
      </section>

      <PlusDivider />

      {/* Section #wa-bot: Integrasi WhatsApp Bot */}
      <section className="py-16 sm:py-20 bg-white" id="wa-bot">
        <div className="max-w-[1200px] mx-auto px-6">
          <div className="max-w-2xl mb-12 space-y-3">
            <Badge variant="secondary" size="md">
              Integrasi WhatsApp Bot
            </Badge>
            <Heading level={2} className="text-2xl sm:text-3xl">
              Koordinasi dan update progres langsung dari chat WhatsApp.
            </Heading>
            <Text variant="lead">
              Pantau deadline, terima pengingat otomatis berkala, dan perbarui status tugas
              kepanitiaan langsung melalui grup WhatsApp divisi tanpa perlu login setiap saat.
            </Text>
          </div>

          <Card className="overflow-hidden border-slate-300">
            <div className="px-4 py-2.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
              <div className="flex items-center gap-1.5">
                <span className="size-2.5 bg-slate-300" />
                <span className="size-2.5 bg-slate-300" />
                <span className="size-2.5 bg-slate-300" />
              </div>
              <Text variant="mono" className="text-slate-500">
                BantuKoor / WhatsApp Bot Integration
              </Text>
              <StatusDot label="Bot Online" tone="primary" pulse />
            </div>

            <div className="p-4 sm:p-6 bg-slate-50/70">
              <div className="grid grid-cols-1 lg:grid-cols-12 gap-5 items-stretch">
                {/* Panel Thread Grup WA */}
                <div className="lg:col-span-8 bg-white border border-slate-200 flex flex-col">
                  <div className="px-4 py-3 border-b border-slate-200 bg-[#0F172A] text-white flex items-center justify-between">
                    <div className="flex items-center gap-2.5">
                      <div className="size-7 bg-[#0C8C5E] text-white flex items-center justify-center">
                        <Bot className="size-4" />
                      </div>
                      <div>
                        <div className="text-xs font-bold">Grup Panitia FGS 2026</div>
                        <Text variant="mono" className="text-[10px] text-slate-400">
                          FORKOM KIP UNDIKSHA • 14 Anggota Terhubung
                        </Text>
                      </div>
                    </div>
                    <Badge variant="primary" className="bg-[#0C8C5E] text-white border-[#0C8C5E]">
                      Webhook Aktif
                    </Badge>
                  </div>

                  <div className="p-4 space-y-3 bg-slate-50/50 flex-1">
                    {/* Pesan 1 */}
                    <div className="max-w-lg bg-white border border-slate-200 p-3 space-y-1.5">
                      <div className="flex items-center justify-between text-[10px] font-mono">
                        <span className="font-bold text-[#0C8C5E] flex items-center gap-1">
                          <Bell className="size-3" />
                          <span>BantuKoor Bot</span>
                        </span>
                        <span className="text-slate-400 tabular-nums">12:00 WITA</span>
                      </div>
                      <p className="text-xs text-slate-800 leading-relaxed">
                        <strong>[PENGINGAT H-2]</strong> Job desk{' '}
                        <span className="font-semibold">
                          Membuat pamflet informasi kegiatan FGS
                        </span>{' '}
                        mendekati batas waktu. PIC: <span className="font-mono">@IPANG</span>.
                      </p>
                    </div>

                    {/* Pesan 2 */}
                    <div className="max-w-md ml-auto bg-[#0C8C5E]/10 border border-[#0C8C5E]/30 p-3 space-y-1">
                      <div className="flex items-center justify-between text-[10px] font-mono">
                        <span className="font-bold text-slate-900">IPANG</span>
                        <span className="text-slate-500 tabular-nums">12:04 WITA</span>
                      </div>
                      <p className="text-xs font-mono text-slate-900">
                        Draft visual sudah disetor ke /jobdesk/forkom-goes-to-school-fgs/ipang/1/hasil
                      </p>
                      <div className="flex justify-end text-[#0C8C5E]">
                        <CheckCheck className="size-3.5" />
                      </div>
                    </div>

                    {/* Pesan 3 */}
                    <div className="max-w-lg bg-white border border-slate-200 p-3 space-y-1">
                      <div className="flex items-center justify-between text-[10px] font-mono">
                        <span className="font-bold text-[#F97316]">BantuKoor Bot</span>
                        <span className="text-slate-400 tabular-nums">12:05 WITA</span>
                      </div>
                      <div className="text-xs text-slate-800 flex flex-wrap items-center gap-1.5">
                        <span>Status tugas #1 diperbarui ke</span>
                        <Badge variant="secondary">Menunggu Approval</Badge>
                      </div>
                    </div>
                  </div>
                </div>

                {/* Panel Ringkasan Otomasi WA */}
                <div className="lg:col-span-4 bg-white border border-slate-200 p-4 flex flex-col justify-between space-y-4">
                  <div className="space-y-3">
                    <Text variant="label" className="text-slate-500">
                      Aturan Jadwal Pengingat
                    </Text>

                    <div className="p-3 border border-slate-200 bg-slate-50 space-y-1">
                      <div className="flex items-center justify-between text-xs font-bold text-slate-900">
                        <span>Reminder H-7 s.d. Overdue</span>
                        <Clock className="size-3.5 text-[#F97316]" />
                      </div>
                      <Text variant="muted" className="text-[11px]">
                        Kirim digest otomatis ke grup divisi setiap pukul 12:00 WITA.
                      </Text>
                    </div>

                    <div className="p-3 border border-slate-200 bg-slate-50 space-y-1">
                      <div className="flex items-center justify-between text-xs font-bold text-slate-900">
                        <span>Tag PIC &amp; Tautan Workspace</span>
                        <MessageSquare className="size-3.5 text-[#0C8C5E]" />
                      </div>
                      <Text variant="muted" className="text-[11px]">
                        Setiap notifikasi langsung menyertakan tautan workspace &amp; mention PIC.
                      </Text>
                    </div>
                  </div>

                  <div className="p-3 bg-[#0C8C5E]/10 border border-[#0C8C5E]/30 text-xs text-[#0C8C5E] font-semibold">
                    Mendukung Green-API, GOWA VPS, &amp; Fonnte Gateway.
                  </div>
                </div>
              </div>
            </div>
          </Card>
        </div>
      </section>

      <PlusDivider />

      {/* Section #fitur: Fitur Terintegrasi */}
      <section className="py-16 sm:py-20 bg-white border-y border-slate-200" id="fitur">
        <div className="max-w-[1200px] mx-auto px-6">
          <div className="max-w-2xl mb-12 space-y-3">
            <Badge variant="neutral" size="md">
              Fitur Terintegrasi
            </Badge>
            <Heading level={2} className="text-2xl sm:text-3xl">
              Semua yang dibutuhkan tim kepanitiaan dalam satu wadah.
            </Heading>
            <Text variant="lead">
              Setiap modul dirancang selaras dengan ritme kerja organisasi di Indonesia:
              cepat, fleksibel, dan terhubung ke WhatsApp.
            </Text>
          </div>

          <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 border border-slate-200 bg-white divide-y sm:divide-y-0 sm:divide-x divide-slate-200">
            <div className="p-6 flex flex-col justify-start">
              <div className="size-9 bg-slate-50 border border-slate-200 flex items-center justify-center mb-4">
                <Users className="size-5 text-[#0C8C5E]" />
              </div>
              <Heading level={4} className="text-base mb-2">
                Manajemen Multi-Divisi
              </Heading>
              <Text variant="muted">
                Kelola divisi Acara, Humas, Logistik, Konsumsi, dan Keamanan secara terpisah
                namun tetap terkoordinasi di bawah satu event.
              </Text>
            </div>

            <div className="p-6 flex flex-col justify-start">
              <div className="size-9 bg-slate-50 border border-slate-200 flex items-center justify-center mb-4">
                <FolderArchive className="size-5 text-[#F97316]" />
              </div>
              <Heading level={4} className="text-base mb-2">
                Arsip Referensi &amp; Dokumen
              </Heading>
              <Text variant="muted">
                Sematkan link Google Drive, template surat, atau referensi vendor langsung di
                setiap kartu tugas agar mudah diakses panitia.
              </Text>
            </div>

            <div className="p-6 flex flex-col justify-start">
              <div className="size-9 bg-slate-50 border border-slate-200 flex items-center justify-center mb-4">
                <ShieldCheck className="size-5 text-[#0C8C5E]" />
              </div>
              <Heading level={4} className="text-base mb-2">
                Pengaturan Hak Akses
              </Heading>
              <Text variant="muted">
                Beri wewenang berbeda untuk Ketua Panitia (BPH), Koordinator Divisi, dan
                Anggota Pelaksana dengan kontrol akses terverifikasi.
              </Text>
            </div>

            <div className="p-6 flex flex-col justify-start">
              <div className="size-9 bg-slate-50 border border-slate-200 flex items-center justify-center mb-4">
                <FileSpreadsheet className="size-5 text-[#F97316]" />
              </div>
              <Heading level={4} className="text-base mb-2">
                Ekspor Laporan LPJ
              </Heading>
              <Text variant="muted">
                Unduh rekapitulasi capaian jobdesk dalam format spreadsheet atau PDF siap cetak
                untuk kelengkapan administrasi pasca acara.
              </Text>
            </div>
          </div>
        </div>
      </section>

      <PlusDivider />

      {/* Section #testimoni: Pengalaman Pengguna */}
      <section className="py-16 sm:py-20 bg-white" id="testimoni">
        <div className="max-w-[1200px] mx-auto px-6">
          <div className="max-w-2xl mb-12 space-y-3">
            <Badge variant="primary" size="md">
              Pengalaman Pengguna
            </Badge>
            <Heading level={2} className="text-2xl sm:text-3xl">
              Dipercaya oleh ketua panitia dan koordinator divisi.
            </Heading>
          </div>

          <div className="grid grid-cols-1 md:grid-cols-3 gap-5">
            {[
              {
                quote:
                  '“Sebelum pakai BantuKoor, saya harus chat koordinator divisi satu-satu setiap jam 10 malam untuk nanya progres. Sekarang bot WA otomatis yang ingetin, dan saya tinggal cek rekap pagi hari.”',
                name: 'Fajar Nugraha',
                role: 'Ketua Pelaksana Festival Budaya Kampus',
              },
              {
                quote:
                  '“Notifikasi pengingat H-1 ke grup divisi sangat membantu saat koordinasi lapangan. Kami bisa tahu persis vendor mana yang belum lunas dan perlengkapan mana yang belum siap.”',
                name: 'Adinda Nurul',
                role: 'Koordinator Acara Seminar Nasional',
              },
              {
                quote:
                  '“Paling juara waktu bikin LPJ. Semua riwayat tanggal selesai dan bukti tugas sudah tercatat rapi, nggak perlu lagi ngumpulin data lembaran manual.”',
                name: 'Bagus Pratama',
                role: 'Sekretaris Umum BEM Fakultas',
              },
            ].map((item) => (
              <Card key={item.name} hoverable>
                <CardContent className="p-6 flex flex-col justify-between h-full">
                  <Text variant="body" className="mb-6 text-slate-700">
                    {item.quote}
                  </Text>
                  <div className="flex items-center gap-3">
                    <Avatar name={item.name} size="md" tone="neutral" />
                    <div>
                      <div className="text-xs font-semibold text-slate-900">{item.name}</div>
                      <Text variant="muted" className="text-[11px]">
                        {item.role}
                      </Text>
                    </div>
                  </div>
                </CardContent>
              </Card>
            ))}
          </div>
        </div>
      </section>

      <PlusDivider />

      {/* Section #faq */}
      <section className="py-16 sm:py-20 bg-white border-y border-slate-200" id="faq">
        <div className="max-w-[800px] mx-auto px-6">
          <div className="text-center mb-12 space-y-3">
            <Badge variant="neutral" size="md">
              Pertanyaan Umum
            </Badge>
            <Heading level={2} className="text-2xl sm:text-3xl">
              Pertanyaan seputar BantuKoor
            </Heading>
            <Text variant="lead">
              Hal-hal yang sering ditanyakan mengenai integrasi WhatsApp bot dan pengaturan workspace.
            </Text>
          </div>

          <div className="space-y-3">
            {FAQ_ITEMS.map((item, idx) => {
              const isOpen = openFaqIndex === idx;
              return (
                <Card key={item.question}>
                  <button
                    type="button"
                    onClick={() => setOpenFaqIndex(isOpen ? -1 : idx)}
                    className="w-full px-5 py-4 flex items-center justify-between text-left text-sm sm:text-base font-semibold text-slate-900 hover:bg-slate-50 transition-colors cursor-pointer"
                    aria-expanded={isOpen}
                  >
                    <span>{item.question}</span>
                    <ChevronDown
                      className={
                        isOpen
                          ? 'size-4 text-[#0C8C5E] transition-transform duration-200 rotate-180 shrink-0'
                          : 'size-4 text-slate-500 transition-transform duration-200 shrink-0'
                      }
                    />
                  </button>

                  {isOpen && (
                    <div className="px-5 pb-4 text-xs sm:text-sm text-slate-600 leading-relaxed border-t border-slate-200 pt-3">
                      {item.answer}
                    </div>
                  )}
                </Card>
              );
            })}
          </div>
        </div>
      </section>

      <PlusDivider />

      {/* Dark CTA Banner */}
      <section className="py-16 sm:py-20 bg-white">
        <div className="max-w-[1200px] mx-auto px-6">
          <div className="bg-[#0F172A] text-white p-8 sm:p-14 text-center flex flex-col items-center border border-slate-800">
            <Badge variant="secondary" size="md" className="mb-4 bg-white/10 text-[#F97316] border-white/20">
              Mulai Tanpa Biaya
            </Badge>
            <Heading level={2} className="text-2xl sm:text-4xl text-white mb-3 max-w-2xl">
              Siap wujudkan kepanitiaan yang teratur dan tepat waktu?
            </Heading>
            <Text variant="lead" className="text-slate-400 max-w-xl mb-8">
              Buat workspace divisi Anda dalam 2 menit. Hubungkan dengan grup WhatsApp panitia
              dan rasakan kemudahan koordinasi tanpa hambatan.
            </Text>
            <div className="flex flex-wrap items-center justify-center gap-3">
              <Link to={isAuthenticated ? '/dashboard' : '/register'}>
                <Button variant="primary" size="lg" rightIcon={<ArrowRight className="size-4" />}>
                  {isAuthenticated ? 'Masuk ke Dashboard' : 'Buat Workspace Sekarang'}
                </Button>
              </Link>
              <Link to={isAuthenticated ? '/dashboard/members' : '/login'}>
                <Button variant="outline" size="lg" className="border-slate-600 text-white hover:bg-slate-800">
                  {isAuthenticated ? 'Kelola Anggota' : 'Masuk ke Akun'}
                </Button>
              </Link>
            </div>
          </div>
        </div>
      </section>

      {/* Footer */}
      <footer className="bg-white border-t border-slate-200 py-10 text-xs text-slate-500">
        <div className="max-w-[1200px] mx-auto px-6 flex flex-col md:flex-row items-center justify-between gap-5">
          <div className="flex items-center gap-2">
            <div className="size-5 bg-[#0C8C5E] text-white font-bold text-[10px] flex items-center justify-center">
              B
            </div>
            <span className="font-semibold text-slate-900">BantuKoor</span>
            <span>— Platform Koordinasi &amp; Distribusi Proker Divisi.</span>
          </div>

          <div className="flex flex-wrap items-center gap-5">
            <a href="#fitur" className="hover:text-slate-900 transition-colors">
              Fitur
            </a>
            <a href="#alur" className="hover:text-slate-900 transition-colors">
              Alur Kerja
            </a>
            <a href="#wa-bot" className="hover:text-slate-900 transition-colors">
              Integrasi WA
            </a>
            <a href="#faq" className="hover:text-slate-900 transition-colors">
              FAQ
            </a>
            <span>•</span>
            <span>&copy; 2026 BantuKoor. All rights reserved.</span>
          </div>
        </div>
      </footer>
    </div>
  );
}
