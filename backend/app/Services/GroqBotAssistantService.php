<?php

namespace App\Services;

use App\Models\Division;
use App\Models\Event;
use App\Models\User;
use App\Services\AI\AiContextBuilder;
use App\Services\AI\AiProviderManager;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class GroqBotAssistantService
{
    public const MAX_DAILY_AI_REQUESTS = 10;

    public const MAX_REPLY_CHARS = 750;

    public function __construct(
        protected AiContextBuilder $contextBuilder,
        protected AiProviderManager $providerManager
    ) {}

    /**
     * Jawab pertanyaan kontekstual dari grup WhatsApp menggunakan Dual AI Provider (Gemini -> Groq -> Fallback).
     * Kuota 10 req/hari/user dibagi bersama antar provider dengan mekanisme atomic agar failover tidak dihitung ganda.
     */
    public function answerQuestion(
        User $sender,
        string $question,
        ?Event $event = null,
        ?Division $division = null,
        ?int $quotedTaskId = null,
        array $options = []
    ): array {
        $cleanQuestion = trim($question);
        if ($cleanQuestion === '') {
            return [
                'success' => false,
                'provider' => 'none',
                'model' => null,
                'latency_ms' => 0,
                'failover_occurred' => false,
                'error' => 'Pertanyaan kosong.',
                'reply' => "🤖 *Info Asisten BantuKoor*\n\nTuliskan pertanyaan setelah perintah, contoh: `!bk tanya jadwal dan tugas saya`.",
            ];
        }

        $todayWita = Carbon::now('Asia/Makassar');
        $quotaKey = "wa_bot_ai_quota:{$sender->id}:".$todayWita->format('Y-m-d');
        $skipQuota = ! empty($options['skip_quota']);

        $usedToday = (int) Cache::get($quotaKey, 0);
        if (! $skipQuota) {
            $quotaCheck = $this->reserveDailyQuotaSlot($quotaKey, $sender->id, $todayWita);
            if (! $quotaCheck['allowed']) {
                return [
                    'success' => false,
                    'rate_limited' => true,
                    'provider' => 'none',
                    'model' => null,
                    'latency_ms' => 0,
                    'failover_occurred' => false,
                    'quota_used' => $quotaCheck['used'],
                    'quota_limit' => self::MAX_DAILY_AI_REQUESTS,
                    'error' => 'Kuota harian AI user tercapai.',
                    'reply' => "🤖 *Info Asisten BantuKoor*\n\nKuota tanya AI harian kamu (maks ".self::MAX_DAILY_AI_REQUESTS."x/hari) sudah habis hari ini. Gunakan `!bk tugas saya` atau `!bk detail #kode` untuk cek data langsung.",
                ];
            }
            $usedToday = $quotaCheck['used'];
        }

        // Bangun context & prompt RBAC SEKALI saja agar failover tidak mengulang query DB
        $built = $this->contextBuilder->build($sender, $cleanQuestion, $event, $division, $quotedTaskId);

        $aiResult = $this->providerManager->generateWithFailover(
            $built['system_prompt'],
            $built['user_prompt'],
            [
                'force_provider' => $options['force_provider'] ?? null,
                'temperature' => 0.2,
                'max_tokens' => 450,
            ]
        );

        if (! empty($aiResult['is_safety_refusal'])) {
            return [
                'success' => false,
                'provider' => $aiResult['provider'],
                'model' => $aiResult['model'],
                'latency_ms' => $aiResult['latency_ms'],
                'failover_occurred' => false,
                'attempts' => $aiResult['attempts'] ?? [],
                'error' => $aiResult['error'],
                'reply' => "🤖 *Info Asisten BantuKoor*\n\nMaaf, permintaan tidak dapat diproses karena kebijakan keamanan konten. Gunakan `!bk bantu` untuk perintah standar.",
            ];
        }

        if (! $aiResult['success'] || empty($aiResult['text'])) {
            // Bila kedua provider gagal karena infrastruktur/tidak terkonfigurasi, kembalikan slot kuota bila baru dicadangkan
            if (! $skipQuota) {
                $this->releaseDailyQuotaSlot($quotaKey, $sender->id);
            }

            return [
                'success' => false,
                'provider' => 'none',
                'model' => $aiResult['model'],
                'latency_ms' => $aiResult['latency_ms'],
                'failover_occurred' => $aiResult['failover_occurred'] ?? false,
                'attempts' => $aiResult['attempts'] ?? [],
                'error' => $aiResult['error'],
                'reply' => "🤖 *Info Asisten BantuKoor*\n\nAsisten AI BantuKoor sedang tidak tersedia. Kamu tetap dapat melihat tugas melalui `!bk tugas saya` atau menggunakan `!bk bantu` untuk melihat daftar perintah.",
            ];
        }

        $header = "🤖 *Info Asisten BantuKoor*\n";
        $maxBodyLen = self::MAX_REPLY_CHARS - mb_strlen($header);
        $trimmedBody = Str::limit((string) $aiResult['text'], max(200, $maxBodyLen), '...');

        return [
            'success' => true,
            'provider' => $aiResult['provider'],
            'model' => $aiResult['model'],
            'latency_ms' => $aiResult['latency_ms'],
            'failover_occurred' => $aiResult['failover_occurred'] ?? false,
            'attempts' => $aiResult['attempts'] ?? [],
            'quota_used' => $usedToday,
            'quota_limit' => self::MAX_DAILY_AI_REQUESTS,
            'error' => null,
            'reply' => $header.$trimmedBody,
        ];
    }

    /**
     * Reservasi slot kuota harian secara atomic agar failover & concurrent request tidak membypass atau menggandakan hitungan.
     *
     * @return array{allowed: bool, used: int}
     */
    private function reserveDailyQuotaSlot(string $quotaKey, int $userId, Carbon $nowWita): array
    {
        $lock = Cache::lock("wa_bot_ai_quota_lock:{$userId}", 5);
        $ttl = max(60, $nowWita->diffInSeconds($nowWita->copy()->endOfDay()));

        return $lock->block(3, function () use ($quotaKey, $ttl) {
            $current = (int) Cache::get($quotaKey, 0);
            if ($current >= self::MAX_DAILY_AI_REQUESTS) {
                return ['allowed' => false, 'used' => $current];
            }

            $next = $current + 1;
            Cache::put($quotaKey, $next, $ttl);

            return ['allowed' => true, 'used' => $next];
        });
    }

    private function releaseDailyQuotaSlot(string $quotaKey, int $userId): void
    {
        $lock = Cache::lock("wa_bot_ai_quota_lock:{$userId}", 5);

        $lock->block(3, function () use ($quotaKey) {
            $current = (int) Cache::get($quotaKey, 0);
            if ($current > 0) {
                Cache::put($quotaKey, $current - 1, now('Asia/Makassar')->endOfDay());
            }
        });
    }
}
