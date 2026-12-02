<?php

namespace App\Console\Commands;

use App\Services\ReferenceMatcherService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

class TestAiProviders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ai:test {--query=pamflet pendaftaran FGS 2026 : Query tugas untuk uji rekomendasi}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Uji koneksi DeepSeek Chat, Groq LLM/STT, Gemini, dan mesin rekomendasi referensi';

    /**
     * Execute the console command.
     */
    public function handle(ReferenceMatcherService $matcherService): int
    {
        $this->info('================================================================');
        $this->info('  BantuKoor - Diagnostik Multi-Provider AI (DeepSeek & Groq)     ');
        $this->info('================================================================');

        $primaryProvider = config('services.ai_primary_provider', env('AI_PRIMARY_PROVIDER', 'deepseek'));
        $deepseekKey = trim((string) (config('services.deepseek.key') ?: env('DEEPSEEK_API_KEY', '')));
        $deepseekModel = config('services.deepseek.model', 'deepseek-chat');
        $deepseekBaseUrl = config('services.deepseek.base_url', 'https://api.deepseek.com');

        $groqKey = trim((string) config('services.groq.key'));
        $groqSttModel = config('services.groq.stt_model', 'whisper-large-v3-turbo');
        $groqLlmModel = config('services.groq.model', 'openai/gpt-oss-120b');
        $groqFallback = config('services.groq.fallback_model', 'openai/gpt-oss-20b');

        $geminiKey = trim((string) (config('services.gemini.key') ?: env('GEMINI_API_KEY', '')));
        $geminiModel = config('services.gemini.model', 'gemini-3.8-flash');

        $this->line("Primary Decision Engine : <fg=cyan>{$primaryProvider}</>");
        $this->line("DeepSeek Config         : Model <fg=yellow>{$deepseekModel}</> (Base URL: {$deepseekBaseUrl})");
        $this->line("Groq Config             : STT <fg=yellow>{$groqSttModel}</>, LLM <fg=yellow>{$groqLlmModel}</>, Fallback <fg=yellow>{$groqFallback}</>");
        $this->line("Gemini Config           : Model <fg=yellow>{$geminiModel}</>");
        $this->newLine();

        // 1. Uji DeepSeek API
        $this->info('--- 1. Uji Koneksi DeepSeek API (deepseek-chat) ---');
        if ($deepseekKey === '') {
            $this->warn('[SKIP] DEEPSEEK_API_KEY belum diisi di .env. Sistem akan otomatis mengalihkan ke Groq/Gemini/Lokal.');
        } else {
            $this->line("Menghubungi DeepSeek API di {$deepseekBaseUrl}/chat/completions...");
            $startTime = microtime(true);
            try {
                $response = Http::withToken($deepseekKey)
                    ->timeout(20)
                    ->post(rtrim($deepseekBaseUrl, '/').'/chat/completions', [
                        'model' => $deepseekModel,
                        'messages' => [
                            ['role' => 'system', 'content' => 'Kembalikan format JSON murni: {"status": "ok", "message": "DeepSeek API siap digunakan", "engine": "deepseek-chat"}'],
                            ['role' => 'user', 'content' => 'Ping BantuKoor'],
                        ],
                        'temperature' => 0.1,
                        'response_format' => ['type' => 'json_object'],
                    ]);

                $duration = round((microtime(true) - $startTime) * 1000);
                if ($response->successful()) {
                    $json = $response->json();
                    $content = data_get($json, 'choices.0.message.content');
                    $this->info("[SUCCESS] DeepSeek merespon dalam {$duration}ms!");
                    $this->line("Isi respon: {$content}");
                } else {
                    $this->error("[FAILED] DeepSeek HTTP {$response->status()}: {$response->body()}");
                }
            } catch (\Throwable $e) {
                $this->error('[ERROR] DeepSeek Exception: '.$e->getMessage());
            }
        }
        $this->newLine();

        // 2. Uji Groq STT & LLM API
        $this->info("--- 2. Uji Groq STT ({$groqSttModel}) & LLM Cadangan ({$groqLlmModel}) ---");
        if ($groqKey === '') {
            $this->warn('[SKIP] GROQ_API_KEY belum diisi di .env.');
        } else {
            // 2a. Cek ketersediaan model Whisper STT
            $startTime = microtime(true);
            try {
                $sttCheck = Http::withToken($groqKey)
                    ->timeout(10)
                    ->get("https://api.groq.com/openai/v1/models/{$groqSttModel}");

                $sttDuration = round((microtime(true) - $startTime) * 1000);
                if ($sttCheck->successful()) {
                    $this->info("[SUCCESS] Groq Whisper STT ({$groqSttModel}) aktif & terverifikasi ({$sttDuration}ms)!");
                } else {
                    $this->warn("[WARN] Groq Whisper STT ({$groqSttModel}) HTTP {$sttCheck->status()}: {$sttCheck->body()}");
                }
            } catch (\Throwable $e) {
                $this->warn('[WARN] Groq STT Check Exception: '.$e->getMessage());
            }

            // 2b. Uji LLM Cadangan
            $startTime = microtime(true);
            try {
                $response = Http::withToken($groqKey)
                    ->timeout(15)
                    ->post('https://api.groq.com/openai/v1/chat/completions', [
                        'model' => $groqLlmModel,
                        'messages' => [
                            ['role' => 'system', 'content' => 'Kembalikan JSON: {"status": "ok", "provider": "groq", "model": "'.$groqLlmModel.'"}'],
                            ['role' => 'user', 'content' => 'Ping'],
                        ],
                        'temperature' => 0.1,
                        'response_format' => ['type' => 'json_object'],
                    ]);

                $duration = round((microtime(true) - $startTime) * 1000);
                if ($response->successful()) {
                    $this->info("[SUCCESS] Groq LLM Cadangan ({$groqLlmModel}) aktif & merespon dalam {$duration}ms!");
                } else {
                    $this->error("[FAILED] Groq LLM HTTP {$response->status()}: {$response->body()}");
                }
            } catch (\Throwable $e) {
                $this->error('[ERROR] Groq Exception: '.$e->getMessage());
            }
        }
        $this->newLine();

        // 3. Uji Gemini API
        $this->info('--- 3. Uji Koneksi Gemini API (Cadangan Darurat) ---');
        if ($geminiKey === '') {
            $this->warn('[SKIP] GEMINI_API_KEY belum diisi di .env.');
        } else {
            $startTime = microtime(true);
            try {
                $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$geminiModel}:generateContent?key={$geminiKey}";
                $response = Http::timeout(8)->post($endpoint, [
                    'contents' => [
                        ['parts' => [['text' => 'Ketik {"status": "ok"}']]],
                    ],
                ]);

                $duration = round((microtime(true) - $startTime) * 1000);
                if ($response->successful()) {
                    $this->info("[SUCCESS] Gemini API aktif & merespon dalam {$duration}ms!");
                } else {
                    $this->error("[FAILED] Gemini HTTP {$response->status()}: {$response->body()}");
                }
            } catch (\Throwable $e) {
                $this->error('[ERROR] Gemini Exception: '.$e->getMessage());
            }
        }
        $this->newLine();

        // 4. Uji Mesin Rekomendasi Referensi
        $query = (string) $this->option('query');
        $this->info("--- 4. Uji Mesin Rekomendasi Referensi (Query: \"{$query}\") ---");
        $startTime = microtime(true);
        $recommendations = $matcherService->recommend($query, 3);
        $duration = round((microtime(true) - $startTime) * 1000);

        if (empty($recommendations)) {
            $this->warn("Tidak ditemukan rekomendasi untuk query \"{$query}\".");
        } else {
            $this->info("Ditemukan ".count($recommendations)." rekomendasi dalam {$duration}ms:");
            $headers = ['No', 'Judul Arsip', 'Tahun', 'Dipilih Oleh', 'File Spesifik', 'Alasan Keputusan'];
            $rows = [];
            foreach ($recommendations as $idx => $r) {
                $decidedBy = ($r['decided_by'] ?? 'local') === 'deepseek' ? '<fg=cyan>DeepSeek AI</>' : '<fg=yellow>Pencocokan Lokal</>';
                $rows[] = [
                    $idx + 1,
                    $r['title'] ?? '-',
                    $r['year'] ?? '-',
                    $decidedBy,
                    $r['matched_file_name'] ?? '(Folder Utama)',
                    substr($r['match_reason'] ?? '-', 0, 50).'...',
                ];
            }
            $this->table($headers, $rows);
        }

        $this->newLine();
        $this->info('================================================================');
        $this->info('  Diagnostik Selesai!                                           ');
        $this->info('================================================================');

        return Command::SUCCESS;
    }
}

