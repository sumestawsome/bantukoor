<?php

namespace App\Console\Commands;

use App\Models\DesignReference;
use App\Models\Division;
use App\Models\Ormawa;
use App\Services\FirestoreService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ExtractFirestoreReferences extends Command
{
    protected $signature = 'firebase:extract-references
                            {--collection=design_references : Nama koleksi di Firebase Firestore}
                            {--from-dump : Hanya impor dari file dump JSON lokal jika sudah ada}
                            {--dump-only : Hanya simpan dump JSON tanpa sinkronisasi ke MySQL}';

    protected $description = 'Ekstrak dan audit seluruh data referensi desain asli dari Firebase Firestore (JobDex.in) ke MySQL BantuKoor';

    public function handle(FirestoreService $firestore): int
    {
        $this->info('================================================================');
        $this->info('  BantuKoor - Ekstraktor Referensi Desain Firebase Firestore    ');
        $this->info('================================================================');

        $dumpPath = storage_path('app/firestore_references_dump.json');
        $collection = (string) $this->option('collection');

        if ($this->option('from-dump')) {
            if (! File::exists($dumpPath)) {
                $this->error("File dump [{$dumpPath}] tidak ditemukan.");

                return self::FAILURE;
            }

            $this->info("Mengimpor dan menerapkan 5 perbaikan data dari file dump lokal: {$dumpPath}");
            $rawJson = File::get($dumpPath);
            $items = json_decode($rawJson, true);

            if (! is_array($items) || empty($items)) {
                $this->error('File dump kosong atau tidak valid.');

                return self::FAILURE;
            }

            $processedList = [];
            foreach ($items as $item) {
                $processedList[] = $this->processReferenceRecord($item);
            }

            // Simpan kembali dump ter-update
            File::put(
                $dumpPath,
                json_encode($processedList, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );

            $this->printSummary($processedList);

            return $this->syncToDatabase($processedList);
        }

        if (! $firestore->isConfigured()) {
            $this->warn('Kredensial Firebase Firestore BELUM terkonfigurasi di backend/.env atau storage/app/ !');
            $this->newLine();
            $this->line('Silakan lakukan salah satu dari dua cara berikut:');
            $this->line('1. Simpan file Service Account JSON di:');
            $this->line('   <fg=cyan>'.storage_path('app/firebase-credentials.json').'</>');
            $this->newLine();
            $this->line('2. ATAU isi variabel di <fg=yellow>backend/.env</>:');
            $this->line('   <fg=green>FIREBASE_PROJECT_ID=</>nama-project-anda');
            $this->line('   <fg=green>FIREBASE_CLIENT_EMAIL=</>firebase-adminsdk-...@...iam.gserviceaccount.com');
            $this->line('   <fg=green>FIREBASE_PRIVATE_KEY=</>"-----BEGIN PRIVATE KEY-----\n..."');
            $this->newLine();

            if (File::exists($dumpPath)) {
                $this->info("Ditemukan file dump lokal sebelumnya di [{$dumpPath}].");
                if ($this->confirm('Apakah Anda ingin mengimpor dari dump lokal tersebut ke MySQL dengan 5 perbaikan data?', true)) {
                    $rawJson = File::get($dumpPath);
                    $items = json_decode($rawJson, true);
                    $processedList = array_map([$this, 'processReferenceRecord'], $items);

                    File::put(
                        $dumpPath,
                        json_encode($processedList, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
                    );

                    $this->printSummary($processedList);

                    return $this->syncToDatabase($processedList);
                }
            }

            return self::FAILURE;
        }

        $this->info("Menghubungkan ke Firebase Project: [{$firestore->getProjectId()}]...");
        $this->line("Sumber kredensial: {$firestore->getCredentialsSource()}");

        try {
            $this->info("Mengambil dokumen dari koleksi [{$collection}]...");
            $rawDocs = $firestore->getAllDocuments($collection);
            $totalFound = count($rawDocs);

            if ($totalFound === 0) {
                $this->warn("Koleksi [{$collection}] kosong atau tidak ditemukan dokumen.");

                return self::SUCCESS;
            }

            $this->info("Berhasil mengunduh {$totalFound} dokumen mentah dari Firestore.");

            $parsedList = [];
            $bar = $this->output->createProgressBar($totalFound);
            $bar->start();

            foreach ($rawDocs as $rawDoc) {
                $doc = $firestore->parseDocument($rawDoc);
                $parsedList[] = $this->processReferenceRecord($doc, $firestore);
                $bar->advance();
            }

            $bar->finish();
            $this->newLine(2);

            // Simpan dump mentah & terstruktur ke storage/app/firestore_references_dump.json
            File::ensureDirectoryExists(dirname($dumpPath));
            File::put(
                $dumpPath,
                json_encode($parsedList, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
            );

            $this->info("Dump data mentah berhasil disimpan ke: <fg=green>{$dumpPath}</>");

            // Tampilkan Ringkasan Statistik
            $this->printSummary($parsedList);

            if ($this->option('dump-only')) {
                $this->info('Mode --dump-only aktif: Data tidak disinkronkan ke database MySQL.');

                return self::SUCCESS;
            }

            return $this->syncToDatabase($parsedList);
        } catch (\Throwable $e) {
            $this->error('Gagal mengekstrak data dari Firestore: '.$e->getMessage());

            return self::FAILURE;
        }
    }

    /**
     * Memproses satu rekaman referensi dengan 5 perbaikan data:
     * 1. Pemetaan file_inventory -> files
     * 2. Klasifikasi otomatis folder dokumentasi kamera (Cam 2, FOTO, DSC_, IMG_)
     * 3. Pengayaan kata kunci dan subkategori dari parent_folder
     */
    private function processReferenceRecord(array $doc, ?FirestoreService $firestore = null): array
    {
        $rawFields = $doc['_raw_fields'] ?? $doc;
        $firestoreId = $doc['firestore_id'] ?? $doc['_firestore_id'] ?? ($rawFields['id'] ?? 'ref_'.uniqid());

        // 1. Pemetaan file_inventory -> files (name, url, mime_type, parent_folder)
        $files = [];
        $rawInventory = $rawFields['file_inventory'] ?? ($doc['files'] ?? []);
        if (is_array($rawInventory)) {
            foreach ($rawInventory as $item) {
                $normalized = $this->normalizeFileItem($item);
                if ($normalized) {
                    $files[] = $normalized;
                }
            }
        }

        // Jika files masih kosong dan firestore service tersedia, cek subkoleksi
        if (empty($files) && $firestore && ! empty($doc['_firestore_path'])) {
            $subDocs = $firestore->listSubcollectionDocuments($doc['_firestore_path'], 'files');
            if (empty($subDocs)) {
                $subDocs = $firestore->listSubcollectionDocuments($doc['_firestore_path'], 'uploads');
            }
            foreach ($subDocs as $subRaw) {
                $subParsed = $firestore->parseDocument($subRaw);
                $fileItem = $this->normalizeFileItem($subParsed);
                if ($fileItem) {
                    $files[] = $fileItem;
                }
            }
        }

        $title = trim((string) ($doc['title'] ?? $rawFields['title'] ?? $doc['name'] ?? $rawFields['name'] ?? "Referensi {$firestoreId}"));
        $year = isset($doc['year']) && is_numeric($doc['year'])
            ? (int) $doc['year']
            : (isset($rawFields['year']) && is_numeric($rawFields['year']) ? (int) $rawFields['year'] : 2025);

        $eventName = $doc['event_name'] ?? $rawFields['event_name'] ?? null;
        $divisionName = $doc['division_name'] ?? $rawFields['division_name'] ?? 'Humas & Media Kreatif';
        $designType = strtolower(trim((string) ($doc['design_type'] ?? $rawFields['design_type'] ?? 'poster')));
        $category = $doc['category'] ?? $rawFields['category'] ?? 'Desain Grafis & Publikasi';
        $subcategory = $doc['subcategory'] ?? $rawFields['subcategory'] ?? null;

        $driveUrl = $doc['drive_url'] ?? $rawFields['drive_url'] ?? null;
        if (! $driveUrl && ! empty($rawFields['drive_links']) && is_array($rawFields['drive_links'])) {
            $driveUrl = $rawFields['drive_links'][0] ?? null;
        }

        $thumbnailUrl = $doc['thumbnail_url'] ?? $rawFields['thumbnail_url'] ?? '';
        $styleNotes = $doc['style_notes'] ?? $rawFields['style_notes'] ?? ($rawFields['notes'] ?? '');
        $picName = $doc['pic_name'] ?? $rawFields['pic_name'] ?? null;

        $colorPalette = [];
        $rawPalette = $doc['color_palette'] ?? $rawFields['color_palette'] ?? [];
        if (is_array($rawPalette)) {
            $colorPalette = array_values(array_filter(array_map('trim', $rawPalette)));
        } elseif (is_string($rawPalette)) {
            $colorPalette = array_values(array_filter(array_map('trim', explode(',', $rawPalette))));
        }

        // 2. Klasifikasi Otomatis Folder Dokumentasi Kamera
        // Jika judul folder berupa Cam 2, FOTO, images, atau mayoritas filenya berawalan DSC_ / IMG_
        $titleUpper = strtoupper($title);
        $isCameraTitle = str_contains($titleUpper, 'CAM 2')
            || str_contains($titleUpper, 'CAM 1')
            || str_contains($titleUpper, 'FOTO')
            || str_contains($titleUpper, 'IMAGES')
            || str_contains($titleUpper, 'DOKUMENTASI')
            || str_contains($titleUpper, 'FOTOGRAFI');

        $cameraPrefixCount = 0;
        foreach ($files as $f) {
            $fName = strtoupper($f['name'] ?? '');
            if (str_starts_with($fName, 'DSC_') || str_starts_with($fName, 'IMG_') || preg_match('/^\d{8}_\d{6}/', $fName)) {
                $cameraPrefixCount++;
            }
        }

        $isMajorityCamera = count($files) > 0 && (($cameraPrefixCount / count($files)) >= 0.5);

        if ($isCameraTitle || $isMajorityCamera) {
            $designType = 'dokumentasi';
            $category = 'Video & Dokumentasi';
            if (! $subcategory) {
                $subcategory = 'Dokumentasi Foto';
            }
        } elseif ($designType === 'animasi') {
            $category = 'Video & Dokumentasi';
            if (! $subcategory) {
                $subcategory = 'Aftermovie / Reels';
            }
        } elseif (str_contains(strtolower($title), 'twibbon')) {
            $designType = 'twibbon';
            $category = 'Desain Grafis & Publikasi';
            $subcategory = 'Twibbon';
        } elseif (str_contains(strtolower($title), 'sertifikat') || str_contains(strtolower($title), 'piagam')) {
            $designType = 'sertifikat';
            $category = 'Sertifikat & Administrasi Visual';
            $subcategory = 'Sertifikat / Piagam';
        } elseif (str_contains(strtolower($title), 'spanduk') || str_contains(strtolower($title), 'banner')) {
            $designType = 'banner';
            $category = 'Desain Grafis & Publikasi';
            $subcategory = 'Spanduk / Banner';
        } elseif (str_contains(strtolower($title), 'feed') || str_contains(strtolower($title), 'instagram')) {
            $designType = 'feed';
            $category = 'Desain Grafis & Publikasi';
            $subcategory = 'Feed Instagram';
        }

        // 3. Perkaya Kata Kunci & Konteks dari parent_folder
        $parentFolderContext = $rawFields['parent_folder'] ?? ($files[0]['parent_folder'] ?? '');
        if (empty($parentFolderContext) && ! empty($rawFields['summary_notes']) && preg_match('/Path:\s*([^|]+)/i', $rawFields['summary_notes'], $pm)) {
            $parentFolderContext = trim($pm[1]);
        }

        if (! empty($parentFolderContext)) {
            $pathParts = array_values(array_filter(array_map('trim', preg_split('/[\/\\\]+/', $parentFolderContext))));
            if (! empty($pathParts)) {
                $lastFolder = end($pathParts);
                if (! $subcategory && strlen($lastFolder) >= 3 && $lastFolder !== $title) {
                    $subcategory = $lastFolder;
                }
            }
        }

        $keywords = $this->buildKeywords($title, $category, $subcategory, $eventName, $files, $parentFolderContext);

        return [
            'firestore_id' => $firestoreId,
            'title' => $title,
            'year' => $year,
            'event_name' => $eventName,
            'division_name' => $divisionName,
            'design_type' => $designType,
            'category' => $category,
            'subcategory' => $subcategory,
            'drive_url' => $driveUrl,
            'files' => $files,
            'thumbnail_url' => $thumbnailUrl,
            'color_palette' => $colorPalette,
            'style_notes' => $styleNotes,
            'pic_name' => $picName,
            'keywords' => $keywords,
            'source' => 'Import Firestore',
            '_raw_fields' => $rawFields,
        ];
    }

    /**
     * Normalisasi item file agar memiliki struktur seragam: name, type, url, mime_type, parent_folder.
     */
    private function normalizeFileItem(mixed $item): ?array
    {
        if (is_string($item)) {
            $clean = trim($item);
            if (! $clean) {
                return null;
            }

            return [
                'name' => basename($clean),
                'type' => 'file',
                'mime_type' => 'application/octet-stream',
                'url' => $clean,
                'parent_folder' => null,
            ];
        }

        if (is_array($item)) {
            $url = $item['url'] ?? $item['downloadUrl'] ?? $item['link'] ?? $item['drive_url'] ?? null;
            if (! $url) {
                return null;
            }

            return [
                'name' => $item['name'] ?? $item['title'] ?? $item['filename'] ?? basename($url),
                'type' => $item['type'] ?? 'file',
                'mime_type' => $item['mime_type'] ?? 'application/octet-stream',
                'url' => $url,
                'parent_folder' => $item['parent_folder'] ?? null,
            ];
        }

        return null;
    }

    /**
     * Bangun daftar token kata kunci untuk pencocokan AI.
     */
    private function buildKeywords(
        string $title,
        ?string $category,
        ?string $subcategory,
        ?string $eventName,
        array $files,
        string $parentFolder = ''
    ): array {
        $text = "{$title} {$category} {$subcategory} {$eventName} {$parentFolder}";
        foreach ($files as $f) {
            $text .= ' '.($f['name'] ?? '');
        }

        $tokens = preg_split('/[^a-zA-Z0-9]+/', strtolower($text)) ?: [];

        return array_values(array_unique(array_filter($tokens, fn ($t) => strlen($t) >= 3)));
    }

    /**
     * Tampilkan tabel ringkasan data di terminal.
     */
    private function printSummary(array $parsedList): void
    {
        $this->info('----------------------------------------------------------------');
        $this->info('                 RINGKASAN AUDIT REFERENSI                      ');
        $this->info('----------------------------------------------------------------');

        $byCategory = collect($parsedList)->groupBy('category')->map->count();
        $byDesignType = collect($parsedList)->groupBy('design_type')->map->count();
        $byYear = collect($parsedList)->groupBy('year')->map->count();
        $totalFiles = collect($parsedList)->sum(fn ($i) => count($i['files'] ?? []));

        $this->line('<fg=yellow>Total Referensi Terdeteksi:</> '.count($parsedList));
        $this->line("<fg=yellow>Total File Terpetakan:</> {$totalFiles} file");
        $this->newLine();

        $this->line('<fg=yellow>Distribusi Berdasarkan Jenis Desain:</>');
        foreach ($byDesignType as $dt => $cnt) {
            $this->line('  - '.($dt ?: 'Lainnya').": {$cnt}");
        }

        $this->newLine();
        $this->line('<fg=yellow>Distribusi Berdasarkan Kategori:</>');
        foreach ($byCategory as $cat => $cnt) {
            $this->line('  - '.($cat ?: '(Tanpa Kategori)').": {$cnt}");
        }

        $this->newLine();
        $this->line('<fg=yellow>Distribusi Berdasarkan Tahun:</>');
        foreach ($byYear as $yr => $cnt) {
            $this->line("  - Tahun {$yr}: {$cnt}");
        }

        $this->newLine();
        $this->line('<fg=yellow>Sampel 5 Dokumen Pertama:</>');
        $sampleRows = collect($parsedList)->take(5)->map(function ($item) {
            return [
                'ID' => substr($item['firestore_id'], 0, 12),
                'Judul' => mb_strimwidth($item['title'], 0, 26, '...'),
                'Jenis' => $item['design_type'] ?? '-',
                'Kategori' => mb_strimwidth($item['category'] ?? '-', 0, 20, '...'),
                'Tahun' => $item['year'],
                'Jml File' => count($item['files']),
            ];
        })->all();

        $this->table(['Firestore ID', 'Judul Referensi', 'Jenis', 'Kategori', 'Tahun', 'Files'], $sampleRows);
    }

    /**
     * Sinkronisasikan data ke MySQL database design_references (termasuk Fix 4: bersihkan seeder dummy).
     */
    private function syncToDatabase(array $items): int
    {
        $this->info('Menyinkronkan data ke tabel MySQL [design_references]...');

        // 4. Bersihkan Data Dummy Seeder Awal
        $deletedDummy = DesignReference::whereNull('firestore_id')
            ->where('source', 'Manual')
            ->delete();

        if ($deletedDummy > 0) {
            $this->info("Membersihkan data seeder: <fg=red>{$deletedDummy}</> rekaman dummy seeder dihapus.");
        }

        $ormawaId = Ormawa::where('slug', 'forkom-kip-undiksha')->value('id');
        $divisionId = Division::where('slug', 'humas_media_kreatif')->value('id');

        $bar = $this->output->createProgressBar(count($items));
        $bar->start();

        $inserted = 0;
        $updated = 0;

        foreach ($items as $item) {
            $payload = [
                'ormawa_id' => $ormawaId,
                'division_id' => $divisionId,
                'title' => $item['title'],
                'year' => $item['year'] ?? 2025,
                'event_name' => $item['event_name'] ?? null,
                'division_name' => $item['division_name'] ?? 'Humas & Media Kreatif',
                'design_type' => $item['design_type'] ?? null,
                'category' => $item['category'] ?? null,
                'subcategory' => $item['subcategory'] ?? null,
                'keywords' => $item['keywords'] ?? [],
                'drive_url' => $item['drive_url'] ?? null,
                'files' => $item['files'] ?? [],
                'thumbnail_url' => $item['thumbnail_url'] ?? null,
                'color_palette' => $item['color_palette'] ?? [],
                'style_notes' => $item['style_notes'] ?? null,
                'pic_name' => $item['pic_name'] ?? null,
                'source' => 'Import Firestore',
            ];

            $record = DesignReference::where('firestore_id', $item['firestore_id'])->first();
            if ($record) {
                $record->update($payload);
                $updated++;
            } else {
                DesignReference::create(array_merge($payload, [
                    'firestore_id' => $item['firestore_id'],
                ]));
                $inserted++;
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);

        $this->info("Sinkronisasi Selesai! Ditambahkan: <fg=green>{$inserted}</> baru, Diperbarui: <fg=cyan>{$updated}</> rekaman.");

        return self::SUCCESS;
    }
}
