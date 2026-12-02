<?php

namespace App\Services;

use App\Models\DesignReference;
use App\Models\Task;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class ReferenceMatcherService
{
    private const STOP_WORDS = [
        'buat', 'membuat', 'bikin', 'tolong', 'untuk', 'dan', 'di', 'ke', 'dari',
        'yang', 'pada', 'oleh', 'adalah', 'ini', 'itu', 'tugas', 'jobdesk', 'job',
        'desk', 'nanti', 'lagi', 'bisa', 'akan', 'ada', 'acara', 'divisi', 'sie',
        'kegiatan', 'mohon', 'harap', 'segera', 'hari', 'depan', 'besok', 'lusa',
    ];

    private const GRAPHIC_KEYWORDS = [
        'poster', 'pamflet', 'feed', 'instagram', 'ig', 'twibbon', 'banner',
        'spanduk', 'baliho', 'sertifikat', 'piagam', 'id card', 'nametag', 'name tag',
        'logo', 'frame', 'animasi', 'reels', 'story', 'booklet', 'buku panduan',
        'plakat', 'backdrop', 'slide', 'ppt', 'brosur', 'flyer', 'thumbnail',
    ];

    private const DOC_KEYWORDS = [
        'dokumentasi', 'foto', 'kamera', 'camera', 'shoot', 'liputan', 'raw', 'dslr', 'cam',
    ];

    /**
     * Ekstrak token kata penting dari teks.
     */
    public function extractTokens(string $text): array
    {
        $words = preg_split('/[^a-z0-9]+/', strtolower($text)) ?: [];

        return collect($words)
            ->filter(fn ($w) => strlen($w) >= 3 && ! in_array($w, self::STOP_WORDS, true))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Cek apakah konteks tugas mengindikasikan karya grafis vs dokumentasi kamera mentah.
     */
    public function isGraphicTask(string $text): bool
    {
        $lower = strtolower($text);
        foreach (self::GRAPHIC_KEYWORDS as $keyword) {
            if (str_contains($lower, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cek apakah konteks tugas secara eksplisit meminta dokumentasi / foto.
     */
    public function isExplicitDocTask(string $text): bool
    {
        $lower = strtolower($text);
        foreach (self::DOC_KEYWORDS as $keyword) {
            if (str_contains($lower, $keyword)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cari satu rekomendasi referensi arsip terbaik untuk satu tugas baru.
     */
    public function matchForTask(
        string $title,
        ?string $category = null,
        ?string $subcategory = null,
        ?string $description = null
    ): ?array {
        $candidates = $this->recommend($title, 1, $category, null, $description);

        return $candidates[0] ?? null;
    }

    /**
     * Ambil daftar rekomendasi referensi dengan DeepSeek sebagai penentu utama (atau skor SQL lokal).
     */
    public function recommend(
        string $query,
        int $limit = 5,
        ?string $category = null,
        ?string $designType = null,
        ?string $description = null
    ): array {
        // 1. Penyaringan awal SQL/lokal untuk mengambil 12 kandidat teratas
        $candidates = $this->findCandidates($query, $category, null, $description, 12, $designType);

        if (empty($candidates)) {
            return [];
        }

        // Tandai default decided_by = 'local'
        foreach ($candidates as &$cand) {
            if (! isset($cand['decided_by'])) {
                $cand['decided_by'] = 'local';
            }
        }
        unset($cand);

        // 2. Jika DEEPSEEK_API_KEY terisi, gunakan DeepSeek untuk mengambil keputusan cerdas
        $deepseekKey = trim((string) (config('services.deepseek.key') ?: env('DEEPSEEK_API_KEY', '')));
        if ($deepseekKey !== '') {
            $deepseekBaseUrl = config('services.deepseek.base_url', 'https://api.deepseek.com');
            $deepseekModel = config('services.deepseek.model', 'deepseek-chat');

            $cacheKey = 'deepseek_ref_dec_'.md5(
                strtolower(trim($query)).'|'.
                strtolower(trim((string) $description)).'|'.
                strtolower(trim((string) $category)).'|'.
                strtolower(trim((string) $designType))
            );

            $decision = Cache::remember($cacheKey, 600, function () use (
                $deepseekKey,
                $deepseekBaseUrl,
                $deepseekModel,
                $query,
                $description,
                $category,
                $candidates
            ) {
                return $this->consultDeepSeekForReference(
                    $deepseekKey,
                    $deepseekBaseUrl,
                    $deepseekModel,
                    $query,
                    $description,
                    $category,
                    $candidates
                );
            });

            if ($decision && ! empty($decision['reference_id'])) {
                $chosenId = (int) $decision['reference_id'];
                $chosenIndex = null;

                foreach ($candidates as $idx => $c) {
                    if ((int) $c['id'] === $chosenId) {
                        $chosenIndex = $idx;
                        break;
                    }
                }

                if ($chosenIndex !== null) {
                    $chosen = $candidates[$chosenIndex];
                    $chosen['decided_by'] = 'deepseek';
                    $chosen['score'] = 100;

                    if (! empty($decision['match_reason'])) {
                        $chosen['match_reason'] = $decision['match_reason'];
                    }

                    // Cocokkan nama file spesifik jika DeepSeek memilih file tertentu
                    $targetFileName = strtolower(trim((string) ($decision['matched_file_name'] ?? '')));
                    if ($targetFileName !== '') {
                        $refModel = DesignReference::find($chosen['id']);
                        if ($refModel && is_array($refModel->files)) {
                            foreach ($refModel->files as $f) {
                                $fn = strtolower($f['name'] ?? '');
                                if (str_contains($fn, $targetFileName) || str_contains($targetFileName, $fn)) {
                                    $chosen['matched_file'] = $f;
                                    $chosen['matched_file_name'] = $f['name'];
                                    $chosen['specific_file_url'] = $f['url'] ?? null;
                                    break;
                                }
                            }
                        }
                    }

                    // Pindahkan kandidat pilihan DeepSeek ke urutan paling atas
                    unset($candidates[$chosenIndex]);
                    array_unshift($candidates, $chosen);
                }
            }
        }

        return array_slice($candidates, 0, $limit);
    }

    /**
     * Konsultasikan keputusan referensi ke DeepSeek API.
     */
    private function consultDeepSeekForReference(
        string $apiKey,
        string $baseUrl,
        string $model,
        string $title,
        ?string $description,
        ?string $category,
        array $candidates
    ): ?array {
        try {
            $candidatesSummary = array_map(function ($c) {
                return [
                    'id' => $c['id'],
                    'title' => $c['title'],
                    'event_name' => $c['event_name'] ?? null,
                    'year' => $c['year'] ?? null,
                    'design_type' => $c['design_type'] ?? null,
                    'category' => $c['category'] ?? null,
                    'files' => $c['files_list'] ?? [],
                ];
            }, $candidates);

            $systemPrompt = <<<PROMPT
Anda adalah kurator arsip desain organisasi mahasiswa BantuKoor (UNDIKSHA / FORKOM KIP).
Tugas Anda adalah mengevaluasi kandidat arsip dan menentukan SATU arsip terbaik untuk menjadi acuan pengerjaan job desk baru.

Instruksi:
1. Pilihlah SATU arsip yang paling tepat dan relevan (isi `reference_id` dengan integer ID kandidat). Jika tidak ada yang cocok sama sekali, isi null.
2. Jika ada file spesifik di dalam daftar `files` arsip tersebut yang cocok (misal pamflet, twibbon, template), tuliskan namanya persis di `matched_file_name`. Jika tidak ada file spesifik, isi null.
3. Berikan penjelasan singkat padat 1 kalimat bahasa Indonesia di `match_reason` mengapa arsip tersebut dipilih.

Format respon JSON murni:
{
  "reference_id": 123 atau null,
  "matched_file_name": "nama_file.jpg" atau null,
  "match_reason": "Alasan singkat padat..."
}
PROMPT;

            $userPrompt = "Job Desk Baru:\nJudul: \"{$title}\"\nDeskripsi: \"{$description}\"\nKategori: \"{$category}\"\n\n12 Kandidat Arsip Tersedia:\n".json_encode($candidatesSummary, JSON_UNESCAPED_UNICODE);

            $url = rtrim($baseUrl, '/').'/chat/completions';
            $response = Http::withToken($apiKey)
                ->timeout(20)
                ->post($url, [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userPrompt],
                    ],
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                ]);

            if ($response->successful()) {
                $rawContent = data_get($response->json(), 'choices.0.message.content');
                $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim((string) $rawContent));
                $decoded = json_decode($cleaned, true);

                if (is_array($decoded)) {
                    return [
                        'reference_id' => $decoded['reference_id'] ?? null,
                        'matched_file_name' => $decoded['matched_file_name'] ?? null,
                        'match_reason' => $decoded['match_reason'] ?? null,
                    ];
                }
            }

            Log::warning("DeepSeek Reference consult failed ({$response->status()}): {$response->body()}");
        } catch (\Throwable $e) {
            Log::warning('DeepSeek Reference consult exception: '.$e->getMessage());
        }

        return null;
    }

    /**
     * Mesin inti pencocokan referensi berjenjang lokal (Two-Tier Folder + File Inventory).
     */
    private function findCandidates(
        string $text,
        ?string $category = null,
        ?string $subcategory = null,
        ?string $description = null,
        int $limit = 12,
        ?string $targetDesignType = null
    ): array {
        $combinedText = trim("{$text} {$description}");
        $tokens = $this->extractTokens($combinedText);

        $isGraphic = $this->isGraphicTask($combinedText);
        $isDoc = $this->isExplicitDocTask($combinedText);

        $scoredCandidates = [];

        if (Schema::hasTable('design_references')) {
            $references = DesignReference::all();

            foreach ($references as $ref) {
                // Anti-noise filter: Jangan rekomendasikan dump kamera mentah untuk tugas desain grafis
                $refType = strtolower((string) $ref->design_type);
                $refTitleLower = strtolower((string) $ref->title);

                if ($isGraphic && ! $isDoc) {
                    if ($refType === 'dokumentasi' || str_starts_with($refTitleLower, 'cam ') || $refTitleLower === 'foto') {
                        continue;
                    }
                }

                if ($targetDesignType && $refType !== strtolower($targetDesignType)) {
                    continue;
                }

                $score = 0;
                $reasons = [];

                // 1. Kesesuaian Kategori & Subkategori (4-6 poin)
                if ($category && strcasecmp((string) $ref->category, $category) === 0) {
                    $score += 4;
                    $reasons[] = "Kategori sama: {$ref->category}";
                }
                if ($subcategory && strcasecmp((string) $ref->subcategory, $subcategory) === 0) {
                    $score += 6;
                    $reasons[] = "Subkategori sama: {$ref->subcategory}";
                }

                // 2. Kesesuaian Kata Kunci & Judul Referensi (2-5 poin per token)
                $haystackTokens = array_merge(
                    $ref->keywords ?? [],
                    $this->extractTokens((string) $ref->title),
                    $this->extractTokens((string) $ref->event_name)
                );

                $matchedTokens = array_intersect($tokens, $haystackTokens);
                if (! empty($matchedTokens)) {
                    $tokenScore = count($matchedTokens) * 3;
                    $score += $tokenScore;
                    $reasons[] = 'Kata kunci cocok: '.implode(', ', array_slice($matchedTokens, 0, 3));
                }

                // Cek frasa persis judul
                if (! empty($text) && strlen($text) >= 4 && str_contains($refTitleLower, strtolower($text))) {
                    $score += 10;
                    $reasons[] = 'Judul mengandung kata pencarian';
                }

                // 3. Two-Tier Matching: Periksa file inventory spesifik
                $matchedFile = null;
                $fileNamesList = [];
                if (! empty($ref->files) && is_array($ref->files)) {
                    $fileNamesList = collect($ref->files)->pluck('name')->filter()->take(15)->values()->all();
                    foreach ($ref->files as $file) {
                        $fileName = strtolower($file['name'] ?? '');
                        foreach ($tokens as $tok) {
                            if (str_contains($fileName, $tok)) {
                                $score += 5;
                                $matchedFile = $file;
                                $reasons[] = "File arsip cocok: {$file['name']}";
                                break 2;
                            }
                        }
                    }
                }

                if ($score >= 2) {
                    $scoredCandidates[] = [
                        'id' => $ref->id,
                        'source_type' => 'design_reference',
                        'title' => $ref->title,
                        'year' => $ref->year,
                        'event_name' => $ref->event_name,
                        'design_type' => $ref->design_type,
                        'category' => $ref->category,
                        'subcategory' => $ref->subcategory,
                        'drive_url' => $ref->drive_url,
                        'specific_file_url' => $matchedFile['url'] ?? null,
                        'matched_file_name' => $matchedFile['name'] ?? null,
                        'matched_file' => $matchedFile,
                        'files_list' => $fileNamesList,
                        'color_palette' => $ref->color_palette ?? [],
                        'style_notes' => $ref->style_notes,
                        'score' => $score,
                        'match_reason' => ! empty($reasons) ? implode(' | ', array_unique($reasons)) : 'Kandidat relevan berdasarkan arsip kegiatan.',
                        'decided_by' => 'local',
                    ];
                }
            }
        }

        // Cari juga dari tugas yang sudah di-approve sebelumnya jika kandidat masih sedikit
        if (count($scoredCandidates) < $limit && Schema::hasTable('tasks')) {
            $approvedTasks = Task::with(['event', 'ormawa'])
                ->where('status', 'approved')
                ->latest()
                ->take(40)
                ->get();

            foreach ($approvedTasks as $pastTask) {
                $score = 0;
                $reasons = [];

                $pastCat = $pastTask->category ?? $pastTask->category_key;
                $pastSub = $pastTask->subcategory ?? $pastTask->subcategory_key;

                if ($category && $pastCat && strcasecmp($pastCat, $category) === 0) {
                    $score += 3;
                }
                if ($subcategory && $pastSub && strcasecmp($pastSub, $subcategory) === 0) {
                    $score += 5;
                }

                $pastTokens = $this->extractTokens((string) $pastTask->name);
                $common = array_intersect($tokens, $pastTokens);
                if (! empty($common)) {
                    $score += count($common) * 3;
                    $reasons[] = 'Mirip dengan job desk terdahulu: '.$pastTask->name;
                }

                if ($score >= 3) {
                    $scoredCandidates[] = [
                        'id' => $pastTask->id,
                        'source_type' => 'approved_task',
                        'title' => $pastTask->name,
                        'year' => $pastTask->created_at?->year ?? 2025,
                        'event_name' => $pastTask->event?->name ?? ($pastTask->ormawa?->short_name ?? 'Arsip Divisi'),
                        'design_type' => $pastSub ?: 'desain',
                        'category' => $pastCat,
                        'subcategory' => $pastSub,
                        'drive_url' => ($pastTask->drive_ref_links[0] ?? null) ?: $pastTask->result_design_url,
                        'specific_file_url' => $pastTask->result_design_url,
                        'matched_file_name' => null,
                        'matched_file' => null,
                        'files_list' => [],
                        'color_palette' => $pastTask->color_palette ?? [],
                        'style_notes' => $pastTask->visual_direction ?: $pastTask->description,
                        'score' => $score,
                        'match_reason' => ! empty($reasons) ? implode(' | ', $reasons) : 'Mirip dengan job desk approved sebelumnya.',
                        'decided_by' => 'local',
                    ];
                }
            }
        }

        // Urutkan berdasarkan skor tertinggi
        usort($scoredCandidates, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice($scoredCandidates, 0, $limit);
    }
}
