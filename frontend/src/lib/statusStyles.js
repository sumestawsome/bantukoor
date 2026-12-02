// Kamus kelas statis Tailwind CSS (Anti JIT-Purge)
export const TASK_STATUS_STYLES = {
  belum_dimulai: {
    label: 'Belum Dimulai',
    badgeClass: 'bg-neutral-100 text-neutral-700 border-neutral-300',
  },
  sedang_dikerjakan: {
    label: 'Sedang Dikerjakan',
    badgeClass: 'bg-secondary/10 text-secondary border-secondary/30',
  },
  menunggu_materi: {
    label: 'Menunggu Materi',
    badgeClass: 'bg-amber-50 text-amber-800 border-amber-300',
  },
  butuh_bantuan: {
    label: 'Butuh Bantuan',
    badgeClass: 'bg-orange-50 text-orange-800 border-orange-300',
  },
  stuck: {
    label: 'Kendala / Stuck',
    badgeClass: 'bg-red-50 text-red-700 border-red-300',
  },
  draft_selesai: {
    label: 'Draft Selesai',
    badgeClass: 'bg-sky-50 text-sky-700 border-sky-300',
  },
  perlu_revisi: {
    label: 'Perlu Revisi',
    badgeClass: 'bg-rose-50 text-rose-700 border-rose-300',
  },
  revisi_dikerjakan: {
    label: 'Revisi Dikerjakan',
    badgeClass: 'bg-amber-50 text-amber-800 border-amber-300',
  },
  menunggu_approval: {
    label: 'Menunggu Approval',
    badgeClass: 'bg-indigo-50 text-indigo-700 border-indigo-300',
  },
  approved: {
    label: 'Approved',
    badgeClass: 'bg-primary/10 text-primary border-primary/30',
  },
  ditunda: {
    label: 'Ditunda',
    badgeClass: 'bg-neutral-100 text-neutral-500 border-neutral-300',
  },
};

export const TASK_PRIORITY_STYLES = {
  kritis: {
    label: 'Kritis',
    badgeClass: 'bg-red-50 text-red-700 border-red-300',
  },
  tinggi: {
    label: 'Tinggi',
    badgeClass: 'bg-secondary/10 text-secondary border-secondary/30',
  },
  sedang: {
    label: 'Sedang',
    badgeClass: 'bg-neutral-100 text-neutral-700 border-neutral-300',
  },
  rendah: {
    label: 'Rendah',
    badgeClass: 'bg-neutral-50 text-neutral-500 border-neutral-200',
  },
};

export const EVENT_STATUS_STYLES = {
  persiapan: {
    label: 'Persiapan',
    badgeClass: 'bg-primary/10 text-primary border-primary/30',
  },
  berlangsung: {
    label: 'Berlangsung',
    badgeClass: 'bg-secondary/10 text-secondary border-secondary/30',
  },
  selesai: {
    label: 'Selesai',
    badgeClass: 'bg-neutral-900 text-white border-neutral-900',
  },
  dibatalkan: {
    label: 'Dibatalkan',
    badgeClass: 'bg-red-50 text-red-700 border-red-300',
  },
};

export const ROLE_LABELS = {
  super_admin: 'Super Admin',
  koordinator_divisi: 'Koordinator Divisi',
  sekretaris_divisi: 'Sekretaris Divisi',
  koordinator_acara: 'Koordinator Acara',
  anggota: 'Anggota',
};

export const GLOBAL_ROLE_STYLES = {
  super_admin: {
    label: 'Super Admin',
    badgeClass: 'bg-zinc-900 text-white border-zinc-900',
  },
  koordinator_divisi: {
    label: 'Koordinator Divisi',
    badgeClass: 'bg-primary/10 text-primary border-primary/30',
  },
  sekretaris_divisi: {
    label: 'Sekretaris Divisi',
    badgeClass: 'bg-teal-50 text-teal-700 border-teal-300',
  },
  koordinator_acara: {
    label: 'Koordinator Acara',
    badgeClass: 'bg-secondary/10 text-secondary border-secondary/30',
  },
  anggota: {
    label: 'Anggota',
    badgeClass: 'bg-neutral-100 text-neutral-700 border-neutral-300',
  },
};

export const EVENT_ROLE_OPTIONS = [
  { value: 'ketua_panitia', label: 'Ketua Panitia' },
  { value: 'wakil_ketua', label: 'Wakil Ketua' },
  { value: 'sekretaris', label: 'Sekretaris' },
  { value: 'bendahara', label: 'Bendahara' },
  { value: 'koor_sie', label: 'Koor Sie' },
  { value: 'anggota_sie', label: 'Anggota Sie' },
];

export const EVENT_ROLE_LABELS = {
  ketua_panitia: 'Ketua Panitia',
  wakil_ketua: 'Wakil Ketua',
  sekretaris: 'Sekretaris',
  bendahara: 'Bendahara',
  koor_sie: 'Koor Sie',
  anggota_sie: 'Anggota Sie',
};

export const ACCOUNT_STATUS_STYLES = {
  active: {
    label: 'Aktif',
    badgeClass: 'bg-primary/10 text-primary border-primary/30',
  },
  inactive: {
    label: 'Nonaktif',
    badgeClass: 'bg-red-50 text-red-700 border-red-300',
  },
};

export function getGlobalRoleMeta(role) {
  return (
    GLOBAL_ROLE_STYLES[role] || {
      label: ROLE_LABELS[role] || role || 'Anggota',
      badgeClass: 'bg-neutral-100 text-neutral-700 border-neutral-300',
    }
  );
}

export function getAccountStatusMeta(isActive) {
  return isActive ? ACCOUNT_STATUS_STYLES.active : ACCOUNT_STATUS_STYLES.inactive;
}

export function getTaskStatusMeta(status) {
  return (
    TASK_STATUS_STYLES[status] || {
      label: status || 'Tidak Diketahui',
      badgeClass: 'bg-neutral-100 text-neutral-700 border-neutral-300',
    }
  );
}

export function getTaskPriorityMeta(priority) {
  return (
    TASK_PRIORITY_STYLES[priority] || {
      label: priority || 'Normal',
      badgeClass: 'bg-neutral-100 text-neutral-700 border-neutral-300',
    }
  );
}

export function getEventStatusMeta(status) {
  return (
    EVENT_STATUS_STYLES[status] || {
      label: status || 'Aktif',
      badgeClass: 'bg-neutral-100 text-neutral-700 border-neutral-300',
    }
  );
}

export const TASK_STATUS_OPTIONS = [
  { value: 'belum_dimulai', label: 'Belum Dimulai' },
  { value: 'sedang_dikerjakan', label: 'Sedang Dikerjakan' },
  { value: 'menunggu_materi', label: 'Menunggu Materi' },
  { value: 'butuh_bantuan', label: 'Butuh Bantuan' },
  { value: 'stuck', label: 'Kendala / Stuck' },
  { value: 'draft_selesai', label: 'Draft Selesai' },
  { value: 'perlu_revisi', label: 'Perlu Revisi' },
  { value: 'revisi_dikerjakan', label: 'Revisi Dikerjakan' },
  { value: 'menunggu_approval', label: 'Menunggu Approval' },
  { value: 'approved', label: 'Approved' },
  { value: 'ditunda', label: 'Ditunda' },
];

export const TASK_PRIORITY_OPTIONS = [
  { value: 'rendah', label: 'Rendah' },
  { value: 'sedang', label: 'Sedang' },
  { value: 'tinggi', label: 'Tinggi' },
  { value: 'kritis', label: 'Kritis' },
];

export const RISK_STATUS_STYLES = {
  Aman: {
    label: 'Aman',
    badgeClass: 'bg-primary/10 text-primary border-primary/30',
  },
  Mepet: {
    label: 'Mepet',
    badgeClass: 'bg-secondary/10 text-secondary border-secondary/30',
  },
  Overdue: {
    label: 'Overdue',
    badgeClass: 'bg-red-50 text-red-700 border-red-300',
  },
  'Tanpa Tenggat': {
    label: 'Tanpa Tenggat',
    badgeClass: 'bg-amber-50 text-amber-800 border-amber-300',
  },
};

export function getRiskStatusMeta(riskStatus) {
  return (
    RISK_STATUS_STYLES[riskStatus] || {
      label: riskStatus || 'Aman',
      badgeClass: 'bg-neutral-100 text-neutral-700 border-neutral-300',
    }
  );
}

export const TASK_CATEGORY_OPTIONS = [
  {
    value: 'Desain Grafis & Publikasi',
    label: 'Desain Grafis & Publikasi',
    subcategories: [
      'Pamflet / Poster',
      'Feed Instagram',
      'Story Instagram',
      'Twibbon',
      'Spanduk / Banner',
      'Backdrop / Photobooth',
    ],
  },
  {
    value: 'Sertifikat & Administrasi Visual',
    label: 'Sertifikat & Administrasi Visual',
    subcategories: [
      'Sertifikat / Piagam',
      'ID Card Panitia',
      'Cue Card / Rundown Visual',
      'Proposal / Cover',
    ],
  },
  {
    value: 'Video & Dokumentasi',
    label: 'Video & Dokumentasi',
    subcategories: [
      'Aftermovie / Reels',
      'Video Teaser',
      'Dokumentasi Foto',
      'Live Streaming / OBS',
    ],
  },
  {
    value: 'Copywriting & Kesekretariatan',
    label: 'Copywriting & Kesekretariatan',
    subcategories: [
      'Caption Media Sosial',
      'Redaksi / Press Release',
      'Surat / Berkas Acara',
      'Notulensi / Koordinasi',
    ],
  },
];

const KEYWORD_CATEGORY_RULES = [
  {
    keywords: ['twibbon', 'bingkai'],
    category: 'Desain Grafis & Publikasi',
    subcategory: 'Twibbon',
  },
  {
    keywords: ['spanduk', 'banner', 'baliho', 'x-banner', 'umbul'],
    category: 'Desain Grafis & Publikasi',
    subcategory: 'Spanduk / Banner',
  },
  {
    keywords: ['backdrop', 'photobooth', 'panggung', 'stage'],
    category: 'Desain Grafis & Publikasi',
    subcategory: 'Backdrop / Photobooth',
  },
  {
    keywords: ['story', 'ig story', 'instastory'],
    category: 'Desain Grafis & Publikasi',
    subcategory: 'Story Instagram',
  },
  {
    keywords: ['feed', 'carousel', 'instagram', 'ig', 'microblog', 'postingan'],
    category: 'Desain Grafis & Publikasi',
    subcategory: 'Feed Instagram',
  },
  {
    keywords: ['pamflet', 'poster', 'flyer', 'brosur', 'infografis'],
    category: 'Desain Grafis & Publikasi',
    subcategory: 'Pamflet / Poster',
  },
  {
    keywords: ['sertifikat', 'piagam', 'e-sertifikat', 'penghargaan'],
    category: 'Sertifikat & Administrasi Visual',
    subcategory: 'Sertifikat / Piagam',
  },
  {
    keywords: ['id card', 'idcard', 'name tag', 'nametag', 'lanyard', 'kokarde'],
    category: 'Sertifikat & Administrasi Visual',
    subcategory: 'ID Card Panitia',
  },
  {
    keywords: ['cue card', 'cuecard'],
    category: 'Sertifikat & Administrasi Visual',
    subcategory: 'Cue Card / Rundown Visual',
  },
  {
    keywords: ['reels', 'aftermovie', 'video', 'teaser', 'bumper', 'animasi'],
    category: 'Video & Dokumentasi',
    subcategory: 'Aftermovie / Reels',
  },
  {
    keywords: ['dokumentasi', 'foto', 'kamera', 'liputan'],
    category: 'Video & Dokumentasi',
    subcategory: 'Dokumentasi Foto',
  },
  {
    keywords: ['surat', 'peminjaman', 'rundown', 'proposal', 'tor', 'lpj'],
    category: 'Copywriting & Kesekretariatan',
    subcategory: 'Surat / Berkas Acara',
  },
  {
    keywords: ['caption', 'copywriting', 'redaksi', 'narasi', 'rilis', 'berita'],
    category: 'Copywriting & Kesekretariatan',
    subcategory: 'Caption Media Sosial',
  },
];

export function detectTaskCategoryFromTitle(title) {
  const normalized = String(title || '').trim().toLowerCase();
  if (!normalized) {
    return {
      matched: false,
      category: 'Desain Grafis & Publikasi',
      subcategory: 'Pamflet / Poster',
    };
  }

  for (const rule of KEYWORD_CATEGORY_RULES) {
    if (rule.keywords.some((kw) => normalized.includes(kw))) {
      return {
        matched: true,
        category: rule.category,
        subcategory: rule.subcategory,
      };
    }
  }

  return {
    matched: false,
    category: 'Desain Grafis & Publikasi',
    subcategory: 'Pamflet / Poster',
  };
}

