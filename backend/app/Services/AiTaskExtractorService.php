<?php

namespace App\Services;

use App\Models\DesignReference;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class AiTaskExtractorService
{
    /**
     * Transkripsikan file audio menggunakan Groq Whisper dengan fallback ke Gemini Multimodal.
     */
    public function transcribeAudio(UploadedFile|string $audioFile): array
    {
        $filePath = $audioFile instanceof UploadedFile ? $audioFile->getRealPath() : $audioFile;
        $fileName = $audioFile instanceof UploadedFile ? $audioFile->getClientOriginalName() : basename($filePath);
        $mimeType = $audioFile instanceof UploadedFile ? $audioFile->getMimeType() : (mime_content_type($filePath) ?: 'audio/webm');

        if (! file_exists($filePath) || ! is_readable($filePath)) {
            throw new \InvalidArgumentException("File audio tidak ditemukan atau tidak dapat dibaca: {$filePath}");
        }

        // 1. Coba Groq Whisper (STT)
        $groqKey = trim((string) config('services.groq.key'));
        if ($groqKey !== '') {
            $sttModel = config('services.groq.stt_model', 'whisper-large-v3-turbo');
            try {
                $response = Http::withToken($groqKey)
                    ->timeout(45)
                    ->attach('file', file_get_contents($filePath), $fileName)
                    ->post('https://api.groq.com/openai/v1/audio/transcriptions', [
                        'model' => $sttModel,
                        'language' => 'id',
                        'prompt' => 'Forkom Goes to School, PDK, KIP Kuliah, brief, deadline, Google Drive, Canva, piagam, pamflet, spanduk, twibbon',
                        'response_format' => 'json',
                    ]);

                if ($response->successful()) {
                    $text = trim((string) ($response->json('text') ?? ''));
                    if ($text !== '') {
                        return [
                            'success' => true,
                            'text' => $text,
                            'provider' => 'groq',
                            'model' => $sttModel,
                        ];
                    }
                }

                Log::warning('Groq STT transcription failed ('.$response->status().'): '.$response->body());
            } catch (\Throwable $e) {
                Log::warning('Groq STT transcription exception: '.$e->getMessage());
            }
        }

        // 2. Cadangan: Gemini Multimodal Audio
        $geminiKey = trim((string) (config('services.gemini.key') ?: env('GEMINI_API_KEY', '')));
        if ($geminiKey !== '') {
            $candidateGeminiModels = [
                config('services.gemini.model', 'gemini-3.8-flash'),
                'gemini-3.5-flash',
                'gemini-flash-latest',
            ];

            $audioBytes = base64_encode(file_get_contents($filePath));
            $cleanMime = str_contains($mimeType, 'webm') ? 'audio/webm' : (str_contains($mimeType, 'mp4') ? 'audio/mp4' : (str_contains($mimeType, 'ogg') ? 'audio/ogg' : 'audio/wav'));

            foreach ($candidateGeminiModels as $gModel) {
                try {
                    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$gModel}:generateContent?key={$geminiKey}";
                    $response = Http::timeout(45)->post($endpoint, [
                        'contents' => [
                            [
                                'parts' => [
                                    [
                                        'inlineData' => [
                                            'mimeType' => $cleanMime,
                                            'data' => $audioBytes,
                                        ],
                                    ],
                                    [
                                        'text' => 'Transkripsikan rekaman audio suara bahasa Indonesia ini secara presisi kata demi kata tanpa penjelasan, komentar, atau markdown tambahan.',
                                    ],
                                ],
                            ],
                        ],
                    ]);

                    if ($response->successful()) {
                        $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text');
                        $text = trim((string) $rawText);
                        if ($text !== '') {
                            return [
                                'success' => true,
                                'text' => $text,
                                'provider' => 'gemini',
                                'model' => $gModel,
                            ];
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("Gemini Audio transcription [{$gModel}] error: ".$e->getMessage());
                }
            }
        }

        return [
            'success' => false,
            'text' => '',
            'provider' => 'none',
            'model' => null,
            'error' => 'Gagal mentranskripsikan audio. Pastikan GROQ_API_KEY atau GEMINI_API_KEY terisi dengan benar di .env.',
        ];
    }

    /**
     * Parsing teks transkrip suara menjadi tugas terstruktur & rekomendasi arsip sekaligus (cascading).
     * Urutan: DeepSeek Utama -> Groq GPT-OSS 120B -> Groq GPT-OSS 20B -> Gemini -> Local Smart Parser.
     */
    public function parseTranscriptToTasks(
        string $transcript,
        array $directory,
        string $targetLabel,
        bool $isCreativeContext = true
    ): array {
        $todayIso = Carbon::now('Asia/Makassar')->format('Y-m-d H:i');
        $memberContext = json_encode($directory, JSON_UNESCAPED_UNICODE);

        $creativeInstruction = $isCreativeContext
            ? 'Konteks divisi adalah Kreatif/Humas/Publikasi: ABAIKAN tugas operasional hari-H yang tidak relevan (seperti konsumsi, angkat kursi, pasang tenda, parkir, kebersihan, sound system) dan catat ringkasannya di ignored_items.'
            : 'Ekstrak seluruh tugas yang relevan dengan konteks acara/divisi.';

        // Sertakan Katalog Arsip ke dalam Konteks AI (kecualikan dokumentasi kamera mentah untuk tugas non-dokumentasi)
        $archiveContext = 'Tidak ada arsip referensi tersedia.';
        if (Schema::hasTable('design_references')) {
            $isDoc = (new ReferenceMatcherService())->isExplicitDocTask($transcript);
            $refQuery = DesignReference::query();
            if (! $isDoc) {
                $refQuery->where(function ($q) {
                    $q->whereNull('design_type')
                        ->orWhere('design_type', '!=', 'dokumentasi');
                })->where('title', 'not like', 'Cam %')
                    ->where('title', '!=', 'foto');
            }

            $archiveCatalog = $refQuery->orderByDesc('year')
                ->take(60)
                ->get()
                ->map(function ($ref) {
                    $fileNames = [];
                    if (is_array($ref->files)) {
                        $fileNames = collect($ref->files)
                            ->pluck('name')
                            ->filter()
                            ->take(15)
                            ->values()
                            ->all();
                    }

                    return [
                        'id' => $ref->id,
                        'title' => $ref->title,
                        'event_name' => $ref->event_name,
                        'year' => $ref->year,
                        'design_type' => $ref->design_type,
                        'category' => $ref->category,
                        'subcategory' => $ref->subcategory,
                        'files' => $fileNames,
                    ];
                })->all();

            if (! empty($archiveCatalog)) {
                $archiveContext = json_encode($archiveCatalog, JSON_UNESCAPED_UNICODE);
            }
        }

        $systemPrompt = <<<PROMPT
Anda adalah asisten koordinator organisasi mahasiswa BantuKoor (UNDIKSHA / FORKOM KIP).
Waktu sekarang (WITA): {$todayIso}.
Target lingkup: {$targetLabel}.
{$creativeInstruction}

Daftar anggota aktif beserta ID dan nama panggilan:
{$memberContext}

Katalog Arsip Referensi Kegiatan/Desain FORKOM KIP Tahun Lalu:
{$archiveContext}

Aturan Penamaan Judul (SANGAT PENTING):
- Judul HANYA berisi aksi inti tugas (contoh: "Membuat piagam narasumber", "Membuat pamflet pendaftaran FGS").
- JANGAN memasukkan nama PIC (misal: "Dharma Tanaya"), nama acara ("forkom goes to school", "fgs", "pdk"), atau frasa perintah ("tambahkan tugas", "jobdesnya itu adalah", "tolong buatkan").

Aturan Pemecahan Klausa & Salah Dengar Suara:
- JANGAN pecah klausa hanya karena ada kata sambung "atau" (misalnya "atau redaksinya nanti menyusul"). Klausa tersebut tetap bagian dari tugas yang sama.
- Toleransi salah dengar suara (fonetik): "tongkatnya" berarti "tenggatnya" (deadline), "gripnya" berarti "brief-nya", "sertipikat" berarti "sertifikat".
- Perhitungan waktu relatif: "dua minggu lagi" dihitung +14 hari dari waktu sekarang pukul 23:59 WITA. "satu minggu lagi" / "seminggu lagi" dihitung +7 hari dari sekarang pukul 23:59 WITA.
- Jika transkrip menyebutkan brief atau redaksi "menyusul" atau "nanti menyusul", isi `description` dan `copywriting` dengan string kosong "" atau null (JANGAN diisi teks dummy atau placeholder).

Aturan Keputusan Rekomendasi Arsip:
- Untuk setiap tugas, teliti apakah ada arsip di katalog di atas yang relevan (misal kesamaan format pamflet/poster/twibbon/sertifikat/feed, kesamaan acara FGS/MKMB/PDK/WEBNAS, atau kesamaan nama file).
- Jika ada yang cocok:
  * Set `recommended_reference_id` dengan integer ID arsip tersebut.
  * Set `matched_file_name` dengan nama file spesifik di dalam daftar `files` arsip tersebut jika ada yang cocok, atau null jika tidak ada file spesifik.
  * Set `match_reason` dengan 1 kalimat singkat padat dalam bahasa Indonesia mengapa arsip tersebut dipilih.
- Jika tidak ada arsip yang relevan, set `recommended_reference_id` ke null, `matched_file_name` ke null, dan `match_reason` ke null.

Kembalikan format JSON murni TANPA markdown tambahan dengan struktur persis:
{
  "tasks": [
    {
      "name": "Judul job desk bersih tanpa kata perintah pembuka dan nama PIC",
      "pic_id": 123 atau null,
      "pic_name": "Nama lengkap dari daftar anggota atau null",
      "deadline": "YYYY-MM-DD HH:mm atau null jika tidak disebut",
      "priority": "rendah | sedang | tinggi | kritis",
      "category": "Desain Grafis & Publikasi | Sertifikat & Administrasi Visual | Video & Dokumentasi | Copywriting & Kesekretariatan",
      "subcategory": "Pamflet / Poster | Feed Instagram | Story Instagram | Twibbon | Spanduk / Banner | Backdrop / Photobooth | Sertifikat / Piagam | ID Card Panitia | Cue Card / Rundown Visual | Aftermovie / Reels | Dokumentasi Foto | Surat / Berkas Acara | Caption Media Sosial",
      "description": "Ringkasan brief singkat dari transkrip atau kosong jika menyusul",
      "copywriting": "Draft teks/copywriting jika disebut di transkrip atau null",
      "recommended_reference_id": 123 atau null,
      "matched_file_name": "Nama file spesifik dari files arsip atau null",
      "match_reason": "Alasan singkat mengapa arsip ini cocok atau null"
    }
  ],
  "ignored_items": ["Teks tugas operasional yang diabaikan jika ada"]
}
PROMPT;

        // 1. DeepSeek Utama (deepseek-chat)
        $deepseekKey = trim((string) (config('services.deepseek.key') ?: env('DEEPSEEK_API_KEY', '')));
        if ($deepseekKey !== '') {
            $deepseekModel = config('services.deepseek.model', 'deepseek-chat');
            $deepseekBaseUrl = config('services.deepseek.base_url', 'https://api.deepseek.com');
            $deepseekResult = $this->callDeepSeekChat($deepseekKey, $deepseekBaseUrl, $deepseekModel, $systemPrompt, $transcript);
            if ($deepseekResult) {
                return array_merge($deepseekResult, [
                    'ai_provider_used' => 'deepseek',
                    'ai_model_used' => $deepseekModel,
                ]);
            }
        }

        // 2. Groq Cadangan #1 (openai/gpt-oss-120b)
        $groqKey = trim((string) config('services.groq.key'));
        if ($groqKey !== '') {
            $primaryModel = config('services.groq.model', 'openai/gpt-oss-120b');
            $groqResult = $this->callGroqChat($groqKey, $primaryModel, $systemPrompt, $transcript);
            if ($groqResult) {
                return array_merge($groqResult, [
                    'ai_provider_used' => 'groq',
                    'ai_model_used' => $primaryModel,
                ]);
            }

            // 3. Groq Cadangan #2 (openai/gpt-oss-20b)
            $fallbackModel = config('services.groq.fallback_model', 'openai/gpt-oss-20b');
            $groqFallbackResult = $this->callGroqChat($groqKey, $fallbackModel, $systemPrompt, $transcript);
            if ($groqFallbackResult) {
                return array_merge($groqFallbackResult, [
                    'ai_provider_used' => 'groq',
                    'ai_model_used' => $fallbackModel,
                ]);
            }
        }

        // 4. Gemini Cadangan Darurat #3 (gemini-3.8-flash)
        $geminiKey = trim((string) (config('services.gemini.key') ?: env('GEMINI_API_KEY', '')));
        if ($geminiKey !== '') {
            $geminiCandidates = [
                config('services.gemini.model', 'gemini-3.8-flash'),
                'gemini-3.5-flash',
                'gemini-flash-latest',
            ];

            foreach ($geminiCandidates as $gModel) {
                try {
                    $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$gModel}:generateContent?key={$geminiKey}";
                    $response = Http::timeout(8)->post($endpoint, [
                        'contents' => [
                            [
                                'parts' => [
                                    ['text' => "{$systemPrompt}\n\nTranskrip input:\n\"{$transcript}\""],
                                ],
                            ],
                        ],
                        'generationConfig' => [
                            'temperature' => 0.1,
                            'responseMimeType' => 'application/json',
                        ],
                    ]);

                    if ($response->successful()) {
                        $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text');
                        $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim((string) $rawText));
                        $decoded = json_decode($cleaned, true);

                        if (is_array($decoded) && isset($decoded['tasks']) && is_array($decoded['tasks'])) {
                            return [
                                'tasks' => $decoded['tasks'],
                                'ignored_items' => $decoded['ignored_items'] ?? [],
                                'ai_provider_used' => 'gemini',
                                'ai_model_used' => $gModel,
                            ];
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("Gemini parse exception for [{$gModel}]: ".$e->getMessage());
                }
            }
        }

        // 5. Fallback Terakhir: Smart Parser Lokal PHP
        return [
            'tasks' => null,
            'ignored_items' => [],
            'ai_provider_used' => 'local_fallback',
            'ai_model_used' => 'smart_parser_lokal',
        ];
    }

    /**
     * Panggil DeepSeek Chat Completions dengan JSON object response format.
     */
    private function callDeepSeekChat(string $apiKey, string $baseUrl, string $model, string $systemPrompt, string $userContent): ?array
    {
        try {
            $url = rtrim($baseUrl, '/').'/chat/completions';
            $response = Http::withToken($apiKey)
                ->timeout(25)
                ->post($url, [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => "Transkrip suara:\n\"{$userContent}\""],
                    ],
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                ]);

            if ($response->successful()) {
                $rawContent = data_get($response->json(), 'choices.0.message.content');
                $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim((string) $rawContent));
                $decoded = json_decode($cleaned, true);

                if (is_array($decoded) && isset($decoded['tasks']) && is_array($decoded['tasks'])) {
                    return [
                        'tasks' => $decoded['tasks'],
                        'ignored_items' => $decoded['ignored_items'] ?? [],
                    ];
                }
            }

            Log::warning("DeepSeek Chat [{$model}] failed ({$response->status()}): {$response->body()}");
        } catch (\Throwable $e) {
            Log::warning("DeepSeek Chat [{$model}] exception: ".$e->getMessage());
        }

        return null;
    }

    /**
     * Panggil Groq Chat Completions dengan JSON object response format.
     */
    private function callGroqChat(string $apiKey, string $model, string $systemPrompt, string $userContent): ?array
    {
        try {
            $response = Http::withToken($apiKey)
                ->timeout(20)
                ->post('https://api.groq.com/openai/v1/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => "Transkrip suara:\n\"{$userContent}\""],
                    ],
                    'temperature' => 0.1,
                    'response_format' => ['type' => 'json_object'],
                ]);

            if ($response->successful()) {
                $rawContent = data_get($response->json(), 'choices.0.message.content');
                $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim((string) $rawContent));
                $decoded = json_decode($cleaned, true);

                if (is_array($decoded) && isset($decoded['tasks']) && is_array($decoded['tasks'])) {
                    return [
                        'tasks' => $decoded['tasks'],
                        'ignored_items' => $decoded['ignored_items'] ?? [],
                    ];
                }
            }

            Log::warning("Groq Chat [{$model}] failed ({$response->status()}): {$response->body()}");
        } catch (\Throwable $e) {
            Log::warning("Groq Chat [{$model}] exception: ".$e->getMessage());
        }

        return null;
    }
}
