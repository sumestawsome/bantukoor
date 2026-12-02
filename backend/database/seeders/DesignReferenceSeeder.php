<?php

namespace Database\Seeders;

use App\Models\DesignReference;
use App\Models\Division;
use App\Models\Ormawa;
use Illuminate\Database\Seeder;

class DesignReferenceSeeder extends Seeder
{
    public function run(): void
    {
        $ormawaId = Ormawa::where('slug', 'forkom-kip-undiksha')->value('id');
        $divisionId = Division::where('slug', 'humas_media_kreatif')->value('id');

        $references = [
            [
                'title' => 'Pamflet Sosialisasi Forkom Goes To School (FGS) 2025',
                'year' => 2025,
                'event_name' => 'Forkom Goes To School (FGS) 2025',
                'category' => 'Desain Grafis & Publikasi',
                'subcategory' => 'Pamflet / Poster',
                'keywords' => ['pamflet', 'poster', 'flyer', 'sosialisasi', 'fgs', 'pendaftaran', 'rekrutmen', 'oprec'],
                'drive_url' => 'https://drive.google.com/drive/folders/1FGS2025-PamfletArchive',
                'color_palette' => ['#003366', '#FFCC00', '#FFFFFF'],
                'style_notes' => 'Grid geometris tajam rasio 4:5 dengan header navy bold, blok CTA kuning amber, dan logo UNDIKSHA + FORKOM KIP di sudut kanan atas.',
            ],
            [
                'title' => 'Piagam & Sertifikat Apresiasi FGS 2025',
                'year' => 2025,
                'event_name' => 'Forkom Goes To School (FGS) 2025',
                'category' => 'Sertifikat & Administrasi Visual',
                'subcategory' => 'Sertifikat / Piagam',
                'keywords' => ['sertifikat', 'piagam', 'penghargaan', 'narasumber', 'panitia', 'peserta'],
                'drive_url' => 'https://drive.google.com/drive/folders/1FGS2025-SertifikatArchive',
                'color_palette' => ['#065F46', '#D97706', '#FFFFFF'],
                'style_notes' => 'Kanvas A4 landscape dengan bingkai garis ganda siku-siku, ruang tanda tangan Ketua Panitia dan Pembina Ormawa sejajar di bawah.',
            ],
            [
                'title' => 'Spanduk & Backdrop Utama PDK 2025',
                'year' => 2025,
                'event_name' => 'PDK 2025',
                'category' => 'Desain Grafis & Publikasi',
                'subcategory' => 'Spanduk / Banner',
                'keywords' => ['spanduk', 'banner', 'backdrop', 'baliho', 'x-banner', 'panggung', 'pdk'],
                'drive_url' => 'https://drive.google.com/drive/folders/1PDK2025-SpandukArchive',
                'color_palette' => ['#059669', '#F97316', '#18181B'],
                'style_notes' => 'Rasio 4x1.5m kontras tinggi agar terbaca di Auditorium Undiksha, sisakan margin aman 10cm untuk mata ayam pemasangan.',
            ],
            [
                'title' => 'Twibbon & Frame Peserta PDK 2025',
                'year' => 2025,
                'event_name' => 'PDK 2025',
                'category' => 'Desain Grafis & Publikasi',
                'subcategory' => 'Twibbon',
                'keywords' => ['twibbon', 'bingkai', 'frame', 'story', 'maba', 'peserta'],
                'drive_url' => 'https://drive.google.com/drive/folders/1PDK2025-TwibbonArchive',
                'color_palette' => ['#059669', '#F97316', '#FFFFFF'],
                'style_notes' => 'Kanvas 1080x1080 PNG transparan di tengah dengan bingkai geometris tegas dan micro-typography FORKOM KIP UNDIKSHA.',
            ],
            [
                'title' => 'Template Feed Instagram & Carousel Humediktif 2025',
                'year' => 2025,
                'event_name' => 'Humas & Media Kreatif 2025',
                'category' => 'Desain Grafis & Publikasi',
                'subcategory' => 'Feed Instagram',
                'keywords' => ['feed', 'instagram', 'carousel', 'ig', 'konten', 'publikasi', 'microblog', 'ucapan'],
                'drive_url' => 'https://drive.google.com/drive/folders/1HUMED2025-FeedInstagram',
                'color_palette' => ['#003366', '#059669', '#FFFFFF'],
                'style_notes' => 'Ukuran 1080x1350 (4:5) dengan margin aman 72px, slide sampul wajib memuat headline besar dan tanggal kegiatan.',
            ],
            [
                'title' => 'Reels Teaser & Aftermovie FGS 2025',
                'year' => 2025,
                'event_name' => 'Forkom Goes To School (FGS) 2025',
                'category' => 'Video & Dokumentasi',
                'subcategory' => 'Aftermovie / Reels',
                'keywords' => ['video', 'reels', 'aftermovie', 'teaser', 'dokumentasi', 'foto', 'liputan'],
                'drive_url' => 'https://drive.google.com/drive/folders/1FGS2025-VideoArchive',
                'color_palette' => ['#18181B', '#059669', '#F97316'],
                'style_notes' => 'Format vertikal 9:16 60fps dengan bumper pembuka logo Forkom KIP 2 detik dan teks lower-third yang rapi.',
            ],
        ];

        foreach ($references as $ref) {
            DesignReference::updateOrCreate(
                [
                    'title' => $ref['title'],
                    'year' => $ref['year'],
                ],
                array_merge($ref, [
                    'ormawa_id' => $ormawaId,
                    'division_id' => $divisionId,
                ])
            );
        }
    }
}

