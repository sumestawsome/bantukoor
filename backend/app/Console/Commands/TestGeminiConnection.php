<?php

namespace App\Console\Commands;

use App\Models\DesignReference;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TestGeminiConnection extends Command
{
    protected $signature = 'gemini:test
                            {--prompt= : Prompt uji coba kustom}
                            {--model= : Model Gemini spesifik yang ingin diuji}
                            {--list-models : Tampilkan seluruh model yang tersedia untuk API key ini}';

    protected $description = 'Uji koneksi Google Gemini API dan validasi ekstraksi transkrip suara dengan model fallback cascading';

    public function handle(): int
    {
        $this->info('================================================================');
        $this->info('  BantuKoor - Pengujian Koneksi Google Gemini API & AI Parser   ');
        $this->info('================================================================');

        $apiKey = trim((string) (config('services.gemini.key') ?: env('GEMINI_API_KEY', '')));
        if ($apiKey === '') {
            $this->error('GEMINI_API_KEY belum diisi di file backend/.env!');
            $this->line('Silakan isi variabel <fg=yellow>GEMINI_API_KEY=</> di file backend/.env');

            return self::FAILURE;
        }

        $maskedKey = substr($apiKey, 0, 6).'...'.substr($apiKey, -4);
        $this->line("Kunci API terdeteksi: <fg=cyan>{$maskedKey}</>");

        if ($this->option('list-models')) {
            $this->info('Mengambil daftar model dari Google Generative Language API...');
            $res = Http::timeout(15)->get("https://generativelanguage.googleapis.com/v1beta/models?key={$apiKey}");
            if (! $res->successful()) {
                $this->error('Gagal mengambil daftar model: '.$res->status().' - '.$res->body());

                return self::FAILURE;
            }

            $models = $res->json('models') ?? [];
            $this->info('Total model ditemukan: '.count($models));
            $rows = [];
            foreach ($models as $m) {
                $name = str_replace('models/', '', $m['name'] ?? '');
                $methods = implode(', ', $m['supportedGenerationMethods'] ?? []);
                $rows[] = [$name, $m['displayName'] ?? '-', $methods];
            }
            $this->table(['Model Name', 'Display Name', 'Methods'], $rows);

            return self::SUCCESS;
        }

        $preferredModel = $this->option('model') ?: config('services.gemini.model', 'gemini-3.8-flash');
        $candidateModels = array_values(array_unique([
            $preferredModel,
            'gemini-3.8-flash',
            'gemini-flash-latest',
            'gemini-3.5-flash',
            'gemini-2.5-flash',
        ]));

        $testPrompt = $this->option('prompt') ?: 'tambahkan tugas untuk Dharma Tanaya ya jobdesnya itu adalah membuat piagam narasumber forkom goes to school tongkatnya dua minggu lagi gripnya nanti menyusul atau redaksinya nanti menyusul untuk referensi desain carikan referensi acara-acara yang tahun lalu atau tahun-tahun sebelumnya yang berkaitan dengan sertifikat atau piagam';

        $this->newLine();
        $this->info('Transkrip Uji Coba:');
        $this->line("<fg=yellow>\"{$testPrompt}\"</>");
        $this->newLine();

        $activeMembers = User::where('is_active', true)->orderBy('name')->get();
        $this->line("Jumlah anggota aktif dimuat: <fg=green>{$activeMembers->count()}</> anggota.");

        $memberContext = $activeMembers->map(function ($m) {
            return [
                'id' => $m->id,
                'name' => $m->name,
                'email' => $m->email,
            ];
        })->values()->toJson(JSON_UNESCAPED_UNICODE);

        $nowIso = Carbon::now('Asia/Makassar')->format('Y-m-d H:i');

        $systemInstruction = <<<INSTRUCTION
Anda adalah asisten koordinator organisasi mahasiswa BantuKoor (UNDIKSHA / FORKOM KIP).
Waktu sekarang (WITA): {$nowIso}.
Konteks divisi: Humas & Media Kreatif (Desain, Publikasi, Dokumentasi).

Daftar anggota aktif organisasi:
{$memberContext}

Aturan Penamaan Judul (SANGAT PENTING):
- Judul HANYA berisi aksi inti tugas (contoh: "Membuat piagam narasumber").
- JANGAN memasukkan nama PIC, nama acara (seperti "forkom goes to school", "fgs"), atau kata perintah seperti "tambahkan tugas", "jobdesnya itu adalah", "tolong buatkan".

Aturan Pemecahan Klausa & Salah Dengar Suara:
- JANGAN pecah klausa hanya karena ada kata sambung "atau" (misalnya "atau redaksinya nanti menyusul"). Klausa tersebut tetap bagian dari tugas yang sama.
- Toleransi fonetik suara: "tongkatnya" berarti "tenggatnya" (deadline), "gripnya" berarti "brief-nya".
- Perhitungan waktu relatif: "dua minggu lagi" dihitung +14 hari dari waktu sekarang pukul 23:59 WITA.
- Jika transkrip menyebutkan brief atau redaksi "menyusul" atau "nanti menyusul", isi `description` dan `copywriting` dengan string kosong "" atau null (JANGAN diisi teks dummy atau placeholder).

Kembalikan format JSON murni TANPA markdown:
{
  "tasks": [
    {
      "name": "Membuat piagam narasumber",
      "pic_id": 123,
      "pic_name": "Dharma Tanaya",
      "deadline": "YYYY-MM-DD 23:59",
      "priority": "sedang",
      "category": "Sertifikat & Administrasi Visual",
      "subcategory": "Sertifikat / Piagam",
      "description": "",
      "copywriting": null
    }
  ],
  "ignored_items": []
}
INSTRUCTION;

        $chosenModel = null;
        $decodedJson = null;
        $lastError = null;

        foreach ($candidateModels as $idx => $model) {
            $this->line("Mencoba model [<fg=cyan>{$model}</>] (Percobaan #".($idx + 1).')...');
            $startTime = microtime(true);

            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}";
                $response = Http::timeout(10)->post($endpoint, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => "{$systemInstruction}\n\nTranskrip suara:\n\"{$testPrompt}\""],
                            ],
                        ],
                    ],
                    'generationConfig' => [
                        'temperature' => 0.1,
                        'responseMimeType' => 'application/json',
                    ],
                ]);

                $duration = round((microtime(true) - $startTime) * 1000, 2);

                if ($response->successful()) {
                    $this->info("Model [<fg=green>{$model}</>] BERHASIL merespons dalam {$duration}ms! (HTTP 200)");
                    $chosenModel = $model;

                    $rawText = data_get($response->json(), 'candidates.0.content.parts.0.text');
                    $cleaned = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim((string) $rawText));
                    $decodedJson = json_decode((string) $cleaned, true);
                    break;
                }

                $status = $response->status();
                $body = $response->body();
                $lastError = "HTTP {$status}: ".substr($body, 0, 160);

                Log::warning("Gemini model [{$model}] failed with status {$status}: {$body}");

                if ($status === 404) {
                    $this->warn("  Model [{$model}] tidak ditemukan (HTTP 404): {$body}");
                } else {
                    $this->warn("  Model [{$model}] gagal ({$lastError}): {$body}");
                }
            } catch (\Throwable $e) {
                $lastError = $e->getMessage();
                Log::error("Gemini connection exception for [{$model}]: ".$e->getMessage());
                $this->warn("  Koneksi ke [{$model}] error: {$lastError}");
            }
        }

        if (! $chosenModel || ! $decodedJson) {
            $this->error('Semua model Gemini gagal merespons. Alasan terakhir: '.$lastError);

            return self::FAILURE;
        }

        $this->newLine();
        $this->info('================================================================');
        $this->info('                 HASIL VALIDASI EKSTRAKSI AI                    ');
        $this->info('================================================================');
        $this->line("Model Aktif Digunakan: <fg=green>{$chosenModel}</>");
        $this->line('Struktur JSON:');
        $this->line(json_encode($decodedJson, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
        $this->newLine();

        // Validasi aturan bisnis
        $tasks = $decodedJson['tasks'] ?? [];
        $this->info("Total Tugas Diekstrak: ".count($tasks));

        if (count($tasks) === 1) {
            $this->info('✔ Aturan Anti-Split "atau": BERHASIL (Klausa "atau redaksinya menyusul" tidak dipecah menjadi tugas terpisah).');
        } else {
            $this->warn('⚠ Perhatian: Terdapat '.count($tasks).' tugas terdeteksi.');
        }

        foreach ($tasks as $i => $t) {
            $taskTitle = $t['name'] ?? '';
            $this->line("<fg=yellow>Tugas #".($i + 1).":</> {$taskTitle}");
            $this->line("  - PIC: ".($t['pic_name'] ?? 'null')." (ID: ".($t['pic_id'] ?? 'null').")");
            $this->line("  - Deadline: ".($t['deadline'] ?? 'null'));
            $this->line("  - Prioritas: ".($t['priority'] ?? 'null'));
            $this->line("  - Kategori: ".($t['category'] ?? 'null')." / ".($t['subcategory'] ?? 'null'));
            $this->line("  - Deskripsi: \"".($t['description'] ?? '')."\"");
            $this->line("  - Redaksi: \"".($t['copywriting'] ?? '')."\"");

            // Uji Pencocokan Arsip Tahun Lalu
            $ref = $this->matchArchiveReference($taskTitle, $t['category'] ?? null, $t['subcategory'] ?? null);
            if ($ref) {
                $this->line("  - <fg=green>Rekomendasi Arsip Ditemukan:</> {$ref['title']} ({$ref['year']})");
                $this->line("    Parent Drive: ".($ref['drive_url'] ?: 'Tidak ada URL'));
                if (! empty($ref['matched_file'])) {
                    $this->line("    Specific File: <fg=cyan>{$ref['matched_file']['name']}</> -> {$ref['matched_file']['url']}");
                }
            } else {
                $this->line("  - Rekomendasi Arsip: Tidak ada yang cocok.");
            }
        }

        $this->newLine();
        $this->info('Pengujian Gemini API & AI Parser Berhasil Selesai!');

        return self::SUCCESS;
    }

    /**
     * Pencocokan dua tingkat dengan pencarian file spesifik.
     */
    private function matchArchiveReference(string $title, ?string $category, ?string $subcategory): ?array
    {
        $tokens = preg_split('/[^a-zA-Z0-9]+/', strtolower($title)) ?: [];
        $tokens = array_values(array_filter($tokens, fn ($t) => strlen($t) >= 3));

        $references = DesignReference::all();
        $bestMatch = null;
        $bestScore = 0;
        $matchedFile = null;

        foreach ($references as $ref) {
            $score = 0;
            if ($category && strcasecmp((string) $ref->category, $category) === 0) {
                $score += 3;
            }
            if ($subcategory && strcasecmp((string) $ref->subcategory, $subcategory) === 0) {
                $score += 5;
            }

            $haystack = array_merge(
                $ref->keywords ?? [],
                preg_split('/[^a-zA-Z0-9]+/', strtolower((string) $ref->title)) ?: []
            );

            foreach ($tokens as $tok) {
                if (in_array($tok, $haystack, true)) {
                    $score += 2;
                }
            }

            // Cek file spesifik di dalam files JSON array
            $docMatchedFile = null;
            if (is_array($ref->files)) {
                foreach ($ref->files as $file) {
                    $fileName = strtolower($file['name'] ?? '');
                    foreach ($tokens as $tok) {
                        if (str_contains($fileName, $tok)) {
                            $score += 4;
                            $docMatchedFile = $file;
                            break;
                        }
                    }
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestMatch = $ref;
                $matchedFile = $docMatchedFile;
            }
        }

        if ($bestMatch && $bestScore >= 2) {
            return [
                'id' => $bestMatch->id,
                'title' => $bestMatch->title,
                'year' => $bestMatch->year,
                'event_name' => $bestMatch->event_name,
                'category' => $bestMatch->category,
                'subcategory' => $bestMatch->subcategory,
                'drive_url' => $bestMatch->drive_url,
                'color_palette' => $bestMatch->color_palette ?? [],
                'style_notes' => $bestMatch->style_notes,
                'matched_file' => $matchedFile,
            ];
        }

        return null;
    }
}
