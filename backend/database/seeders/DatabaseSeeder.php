<?php

namespace Database\Seeders;

use App\Models\Campus;
use App\Models\DesignSystem;
use App\Models\DesignSystemColor;
use App\Models\DesignSystemLink;
use App\Models\Division;
use App\Models\DivisionMember;
use App\Models\Event;
use App\Models\EventMember;
use App\Models\Ormawa;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\TaskPic;
use App\Models\TaskStatusLog;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database with 14 real Forkom KIP Undiksha members and BantuKoor data.
     */
    public function run(): void
    {
        echo "[1/7] Seeding Campus...\n";
        $campus = Campus::firstOrCreate(
            ['code' => 'UNDIKSHA'],
            [
                'name' => 'Universitas Pendidikan Ganesha',
                'slug' => 'undiksha',
                'city' => 'Singaraja',
            ]
        );

        echo "[2/7] Seeding Ormawa...\n";
        $ormawa = Ormawa::firstOrCreate(
            ['slug' => 'forkom-kip-undiksha'],
            [
                'campus_id' => $campus->id,
                'name' => 'Forum Komunikasi Mahasiswa KIP Kuliah Undiksha',
                'short_name' => 'FORKOM KIP',
                'type' => 'KOMUNITAS',
                'whatsapp_group_id' => '120363024859123456@g.us',
                'logo_url' => null,
            ]
        );

        echo "[3/7] Seeding Division (humas_media_kreatif)...\n";
        $division = Division::firstOrCreate(
            ['slug' => 'humas_media_kreatif'],
            [
                'ormawa_id' => $ormawa->id,
                'name' => 'Humas & Media Kreatif',
                'description' => 'Divisi Publikasi, Dokumentasi, Desain Visual, dan Hubungan Masyarakat',
                'coordinator_id' => null,
                'is_active' => true,
                'is_core' => true,
            ]
        );

        echo "[4/7] Seeding 14 Users & Division Members...\n";
        $password = Hash::make('password123');

        $seedUsers = [
            [
                'name' => 'Admin Bro',
                'email' => 'adminemail@gmail.com',
                'is_active' => false,
                'global_role' => 'super_admin',
                'whatsapp_number' => '628873073033',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'agus dj',
                'email' => 'putuagussumerta123@gmail.com',
                'is_active' => false,
                'global_role' => 'anggota',
                'whatsapp_number' => '6285119459703',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Akun Baru',
                'email' => 'ceksosial3@gmail.com',
                'is_active' => false,
                'global_role' => 'anggota',
                'whatsapp_number' => '628123456789',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Cheentya',
                'email' => 'cici@humediktif.jaya',
                'is_active' => true,
                'global_role' => 'koordinator_divisi',
                'whatsapp_number' => '6287839040717',
                'role_in_division' => 'koordinator',
            ],
            [
                'name' => 'Chelsea',
                'email' => 'chelsea@humediktif.jaya',
                'is_active' => false,
                'global_role' => 'anggota',
                'whatsapp_number' => '6285232158207',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Gede Suma Wardana',
                'email' => 'wardana@humediktif.jaya',
                'is_active' => true,
                'global_role' => 'anggota',
                'whatsapp_number' => '6285942520570',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Haerul Nizam',
                'email' => 'nizam@humediktif.jaya',
                'is_active' => true,
                'global_role' => 'anggota',
                'whatsapp_number' => '6287780714223',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'IPANG NIH BOSS',
                'email' => 'irfan.dwi@student.undiksha.ac.id',
                'is_active' => true,
                'global_role' => 'anggota',
                'whatsapp_number' => '62895804212826',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Made Darma Tanaya',
                'email' => 'cdnzidarma@gmail.com',
                'is_active' => true,
                'global_role' => 'koordinator_acara',
                'whatsapp_number' => '628814878194',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Ni Putu Ayu Anin Dianary',
                'email' => 'anin@humediktif.jaya',
                'is_active' => true,
                'global_role' => 'anggota',
                'whatsapp_number' => '6285157786754',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Putu Agus Sumerta Yasa',
                'email' => 'agus.sumerta@student.undiksha.ac.id',
                'is_active' => true,
                'global_role' => 'anggota',
                'whatsapp_number' => '6285119459703',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Putu Srisila Brata',
                'email' => 'sila@gmail.com',
                'is_active' => true,
                'global_role' => 'anggota',
                'whatsapp_number' => '6287842247411',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'sumestawsome.xyz',
                'email' => 'sumestacreative@gmail.com',
                'is_active' => true,
                'global_role' => 'super_admin',
                'whatsapp_number' => '6285119459703',
                'role_in_division' => 'anggota',
            ],
            [
                'name' => 'Yoga sugiantara',
                'email' => 'yoga.sugiantara@studen.undiksha.ac.id',
                'is_active' => true,
                'global_role' => 'anggota',
                'whatsapp_number' => '6285643081159',
                'role_in_division' => 'anggota',
            ],
        ];

        $usersByEmail = [];
        foreach ($seedUsers as $row) {
            $user = User::updateOrCreate(
                ['email' => $row['email']],
                [
                    'ormawa_id' => $ormawa->id,
                    'division_id' => $division->id,
                    'name' => $row['name'],
                    'password' => $password,
                    'whatsapp_number' => $row['whatsapp_number'],
                    'global_role' => $row['global_role'],
                    'is_active' => $row['is_active'],
                ]
            );

            DivisionMember::updateOrCreate(
                ['division_id' => $division->id, 'user_id' => $user->id],
                ['role_in_division' => $row['role_in_division']]
            );

            $usersByEmail[$row['email']] = $user;
        }

        $cheentya = $usersByEmail['cici@humediktif.jaya'];
        $wardana = $usersByEmail['wardana@humediktif.jaya'];
        $nizam = $usersByEmail['nizam@humediktif.jaya'];
        $ipang = $usersByEmail['irfan.dwi@student.undiksha.ac.id'];
        $darma = $usersByEmail['cdnzidarma@gmail.com'];
        $anin = $usersByEmail['anin@humediktif.jaya'];
        $agusSumerta = $usersByEmail['agus.sumerta@student.undiksha.ac.id'];
        $srisila = $usersByEmail['sila@gmail.com'];

        $division->update(['coordinator_id' => $cheentya->id]);

        echo "[5/7] Seeding Events & Event Members...\n";
        $eventFgs = Event::firstOrCreate(
            ['name' => 'Forkom Goes To School (FGS)'],
            [
                'ormawa_id' => $ormawa->id,
                'division_id' => $division->id,
                'description' => 'Sosialisasi beasiswa KIP Kuliah dan pengabdian siswa SMA/SMK se-Bali tahun 2026.',
                'event_date' => '2026-11-20',
                'coordinator_id' => $cheentya->id,
                'secretary_id' => null,
                'status' => 'persiapan',
                'progress_percentage' => 35,
                'whatsapp_group_id' => '120363024859654321@g.us',
                'whatsapp_group_name' => 'Panitia FGS 2026',
                'created_by' => $cheentya->id,
            ]
        );

        $eventPdk = Event::firstOrCreate(
            ['name' => 'PDK 2026'],
            [
                'ormawa_id' => $ormawa->id,
                'division_id' => $division->id,
                'description' => 'Pengenalan Dinamika Kampus & Pembinaan Mahasiswa Penerima KIP Kuliah 2026.',
                'event_date' => '2026-12-12',
                'coordinator_id' => $darma->id,
                'secretary_id' => $wardana->id,
                'status' => 'persiapan',
                'progress_percentage' => 25,
                'whatsapp_group_id' => '120363024859999888@g.us',
                'whatsapp_group_name' => 'Panitia PDK 2026',
                'created_by' => $darma->id,
            ]
        );

        // Event FGS Members
        foreach ([$cheentya, $ipang, $srisila] as $fgsMember) {
            EventMember::updateOrCreate(
                ['event_id' => $eventFgs->id, 'user_id' => $fgsMember->id],
                [
                    'role_in_event' => 'anggota_sie',
                    'sie_name' => 'Anggota Sie Publikasi Dan Dokumentasi',
                    'added_by' => $cheentya->id,
                ]
            );
        }

        // Event PDK 2026 Members
        EventMember::updateOrCreate(
            ['event_id' => $eventPdk->id, 'user_id' => $wardana->id],
            [
                'role_in_event' => 'sekretaris',
                'sie_name' => 'Sekretaris',
                'added_by' => $darma->id,
            ]
        );
        EventMember::updateOrCreate(
            ['event_id' => $eventPdk->id, 'user_id' => $darma->id],
            [
                'role_in_event' => 'koor_sie',
                'sie_name' => 'Koor Acara',
                'added_by' => $cheentya->id,
            ]
        );
        foreach ([$nizam, $anin, $agusSumerta] as $pdkMember) {
            EventMember::updateOrCreate(
                ['event_id' => $eventPdk->id, 'user_id' => $pdkMember->id],
                [
                    'role_in_event' => 'anggota_sie',
                    'sie_name' => 'Anggota Acara',
                    'added_by' => $darma->id,
                ]
            );
        }

        echo "[6/7] Seeding Design System for FGS...\n";
        $designSystem = DesignSystem::firstOrCreate(
            [
                'designable_type' => Event::class,
                'designable_id' => $eventFgs->id,
            ],
            [
                'visual_direction' => 'Elegan formal, garis geometris tegas tanpa sudut membulat.',
                'supergraphic_notes' => 'Grid modern kontras tinggi dengan aksen warna resmi Forkom KIP.',
                'notes_for_team' => 'Gunakan aset logo resmi resolusi tinggi dan jaga kontras tipografi.',
            ]
        );

        $colors = [
            ['hex_code' => '#003366', 'color_name' => 'Navy Blue', 'order_index' => 1],
            ['hex_code' => '#FFCC00', 'color_name' => 'Amber Gold', 'order_index' => 2],
            ['hex_code' => '#FFFFFF', 'color_name' => 'White', 'order_index' => 3],
        ];
        foreach ($colors as $colorData) {
            DesignSystemColor::firstOrCreate(
                ['design_system_id' => $designSystem->id, 'hex_code' => $colorData['hex_code']],
                $colorData
            );
        }

        DesignSystemLink::firstOrCreate(
            ['design_system_id' => $designSystem->id, 'category' => 'redaction'],
            [
                'label' => 'Redaksi Materi & Copywriting FGS 2026',
                'url' => 'https://docs.google.com/document/d/1A2B3C4D5E-FGS2026Redaksi',
                'service_type' => 'google_docs',
            ]
        );
        DesignSystemLink::firstOrCreate(
            ['design_system_id' => $designSystem->id, 'category' => 'drive_asset'],
            [
                'label' => 'Master Folder Aset & Logo FGS 2026',
                'url' => 'https://drive.google.com/drive/folders/1FGS2026-MasterAssetsDrive',
                'service_type' => 'google_drive',
            ]
        );

        echo "[7/7] Seeding Tasks & Activity Logs...\n";
        $task1 = Task::firstOrCreate(
            [
                'event_id' => $eventFgs->id,
                'name' => 'Membuat pamflet informasi kegiatan Forkom Goes To School',
            ],
            [
                'ormawa_id' => $ormawa->id,
                'type' => 'acara',
                'division_id' => $division->id,
                'description' => 'Pamflet promosi informasi pendaftaran dan jadwal kunjungan FGS 2026 untuk sekolah dan media sosial.',
                'coordinator_id' => $cheentya->id,
                'deadline' => now()->addDays(5),
                'priority' => 'tinggi',
                'stage' => 'pra_acara',
                'status' => 'belum_dimulai',
                'approval_status' => 'pending',
                'copywriting' => 'FGS 2026 hadir menyapa siswa SMA/SMK se-Bali dengan informasi lengkap beasiswa KIP Kuliah.',
                'design_kit_source' => 'event',
                'requires_file' => true,
                'requires_source_link' => true,
                'created_by' => $cheentya->id,
            ]
        );

        TaskPic::firstOrCreate(
            ['task_id' => $task1->id, 'user_id' => $ipang->id],
            ['is_primary' => true]
        );
        TaskPic::firstOrCreate(
            ['task_id' => $task1->id, 'user_id' => $srisila->id],
            ['is_primary' => false]
        );

        foreach ([
            ['label' => 'Riset referensi layout pamflet edukatif', 'is_done' => true, 'order_index' => 1],
            ['label' => 'Menyusun copywriting pamflet dan detail acara', 'is_done' => true, 'order_index' => 2],
            ['label' => 'Pembuatan draft visual awal', 'is_done' => false, 'order_index' => 3],
            ['label' => 'Review bersama Koor Divisi', 'is_done' => false, 'order_index' => 4],
        ] as $chk) {
            TaskChecklist::firstOrCreate(
                ['task_id' => $task1->id, 'label' => $chk['label']],
                [
                    'is_done' => $chk['is_done'],
                    'done_at' => $chk['is_done'] ? now()->subDay() : null,
                    'done_by' => $chk['is_done'] ? $ipang->id : null,
                    'order_index' => $chk['order_index'],
                ]
            );
        }

        TaskStatusLog::firstOrCreate(
            ['task_id' => $task1->id, 'to_status' => 'belum_dimulai'],
            [
                'from_status' => null,
                'changed_by' => $cheentya->id,
                'source' => 'web',
                'note' => 'Penugasan pamflet kegiatan FGS 2026 ke PIC IPANG NIH BOSS & Putu Srisila Brata.',
            ]
        );

        $task2 = Task::firstOrCreate(
            [
                'event_id' => $eventFgs->id,
                'name' => 'Membuat desain piagam panitia FGS',
            ],
            [
                'ormawa_id' => $ormawa->id,
                'type' => 'acara',
                'division_id' => $division->id,
                'description' => 'Desain sertifikat dan piagam apresiasi resmi untuk panitia dan narasumber FGS.',
                'coordinator_id' => $cheentya->id,
                'deadline' => now()->addDays(10),
                'priority' => 'sedang',
                'stage' => 'pra_acara',
                'status' => 'sedang_dikerjakan',
                'approval_status' => 'pending',
                'design_kit_source' => 'event',
                'requires_file' => true,
                'requires_source_link' => true,
                'created_by' => $cheentya->id,
            ]
        );

        TaskPic::firstOrCreate(
            ['task_id' => $task2->id, 'user_id' => $srisila->id],
            ['is_primary' => true]
        );

        foreach ([
            ['label' => 'Daftar penerima piagam dan gelar narasumber', 'is_done' => true, 'order_index' => 1],
            ['label' => 'Barcode verifikasi dan tanda tangan digital', 'is_done' => true, 'order_index' => 2],
            ['label' => 'Finalisasi palet warna dan ekspor PDF', 'is_done' => false, 'order_index' => 3],
        ] as $chk) {
            TaskChecklist::firstOrCreate(
                ['task_id' => $task2->id, 'label' => $chk['label']],
                [
                    'is_done' => $chk['is_done'],
                    'done_at' => $chk['is_done'] ? now()->subHours(5) : null,
                    'done_by' => $chk['is_done'] ? $srisila->id : null,
                    'order_index' => $chk['order_index'],
                ]
            );
        }

        TaskStatusLog::firstOrCreate(
            ['task_id' => $task2->id, 'to_status' => 'sedang_dikerjakan'],
            [
                'from_status' => 'belum_dimulai',
                'changed_by' => $srisila->id,
                'source' => 'web',
                'note' => 'Putu Srisila Brata mulai mengerjakan template piagam.',
            ]
        );

        $task3 = Task::firstOrCreate(
            [
                'event_id' => $eventPdk->id,
                'name' => 'Menyusun rundown & surat peminjaman gedung PDK 2026',
            ],
            [
                'ormawa_id' => $ormawa->id,
                'type' => 'acara',
                'division_id' => $division->id,
                'description' => 'Finalisasi rundown teknis hari H dan berkas administrasi peminjaman auditorium Undiksha.',
                'coordinator_id' => $darma->id,
                'deadline' => now()->addDays(14),
                'priority' => 'kritis',
                'stage' => 'pra_acara',
                'status' => 'menunggu_approval',
                'approval_status' => 'pending',
                'design_kit_source' => 'division',
                'requires_file' => true,
                'requires_source_link' => false,
                'created_by' => $darma->id,
            ]
        );

        TaskPic::firstOrCreate(
            ['task_id' => $task3->id, 'user_id' => $wardana->id],
            ['is_primary' => true]
        );
        TaskPic::firstOrCreate(
            ['task_id' => $task3->id, 'user_id' => $anin->id],
            ['is_primary' => false]
        );

        TaskStatusLog::firstOrCreate(
            ['task_id' => $task3->id, 'to_status' => 'menunggu_approval'],
            [
                'from_status' => 'sedang_dikerjakan',
                'changed_by' => $wardana->id,
                'source' => 'whatsapp',
                'note' => 'Gede Suma Wardana mengajukan draft rundown PDK 2026 untuk dicek Koor Acara.',
            ]
        );

        echo "[8/8] Seeding Design References...\n";
        $this->call(DesignReferenceSeeder::class);
    }
}
