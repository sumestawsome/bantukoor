<?php

namespace App\Services;

use App\Models\DesignReference;
use App\Models\Division;
use App\Models\DivisionMember;
use App\Models\Event;
use App\Models\EventMember;
use App\Models\Task;
use App\Models\TaskChecklist;
use App\Models\TaskStatusLog;
use App\Models\TaskUpload;
use App\Models\User;
use App\Policies\EventPolicy;
use App\Policies\TaskPolicy;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class WhatsappBotService
{
    /**
     * Awalan tanda tangan seluruh balasan bot (anti-echo & anti-looping).
     */
    public const BOT_REPLY_SIGNATURES = [
        '[BantuKoor]',
        '[SANDBOX MODE',
        '📋 *Tugas Aktif',
        '✅ *Hasil Tugas',
        '📊 *Briefing',
        '🎉 *Tugas #',
        '🤖 *Info',
        '⚠️ *',
        '🔎 *Detail Tugas',
        '👤 *Profil Akun',
        '🧭 *Panduan Perintah',
        '📌 *Grup WhatsApp',
        '📌 *Grup Berhasil',
        '🔁 *Oper Tugas',
        '☑️ *Checklist Tugas',
        '⏰ *Daftar Terlambat',
    ];

    private const LEADER_GLOBAL_ROLES = [
        'super_admin',
        'koordinator_divisi',
        'sekretaris_divisi',
        'koordinator_acara',
        'coordinator',
    ];

    private const LEADER_EVENT_ROLES = [
        'ketua',
        'ketua_panitia',
        'wakil_ketua',
        'sekretaris',
        'bendahara',
        'koor_sie',
        'koordinator_divisi',
    ];

    public function __construct(
        protected WhatsappGatewayService $gatewayService,
        protected GroqBotAssistantService $groqAssistant
    ) {}

    /**
     * Proses payload webhook masuk dari Green-API dengan proteksi anti-echo, anti-looping, & anti-ambiguitas.
     */
    public function handleGreenApiWebhook(array $payload): array
    {
        $typeWebhook = (string) ($payload['typeWebhook'] ?? '');
        if ($typeWebhook !== 'incomingMessageReceived') {
            return [
                'processed' => false,
                'status' => 'ignored',
                'reason' => "ignored_webhook_type:{$typeWebhook}",
            ];
        }

        $chatId = trim((string) data_get($payload, 'senderData.chatId', ''));
        $senderRaw = trim((string) data_get($payload, 'senderData.sender', ''));
        $botWid = trim((string) data_get($payload, 'instanceData.wid', ''));
        $idMessage = trim((string) ($payload['idMessage'] ?? ''));

        // 1. Group-Only Protection: abaikan total japri (@c.us / selain @g.us)
        if ($chatId === '' || ! str_ends_with($chatId, '@g.us')) {
            return [
                'processed' => false,
                'status' => 'ignored',
                'reason' => 'ignored_non_group_chat',
            ];
        }

        // 2. Strict Allowlist Protection
        $config = $this->gatewayService->getConfig();
        if (! empty($config['strict_allowlist_enabled']) && ! $this->gatewayService->isTargetAllowed($chatId, $config)) {
            return [
                'processed' => false,
                'status' => 'ignored',
                'reason' => 'ignored_by_strict_allowlist',
            ];
        }

        // 3. Anti-Echo: tolak jika pengirim adalah nomor bot sendiri atau fromMe=true
        if (
            filter_var(data_get($payload, 'senderData.fromMe', false), FILTER_VALIDATE_BOOLEAN)
            || filter_var(data_get($payload, 'messageData.fromMe', false), FILTER_VALIDATE_BOOLEAN)
        ) {
            return [
                'processed' => false,
                'status' => 'ignored',
                'reason' => 'ignored_from_me',
            ];
        }

        $senderDigits = $this->normalizePhoneDigits($senderRaw);
        $botDigits = $this->normalizePhoneDigits($botWid);
        if (
            ($senderRaw !== '' && $botWid !== '' && strcasecmp($senderRaw, $botWid) === 0)
            || ($senderDigits !== null && $botDigits !== null && $senderDigits === $botDigits)
        ) {
            return [
                'processed' => false,
                'status' => 'ignored',
                'reason' => 'ignored_self_echo',
            ];
        }

        // 4. Ekstraksi teks & quoted reply (extendedTextMessageData)
        $extracted = $this->extractTextAndQuote($payload);
        $text = trim($extracted['text']);
        $quotedText = trim($extracted['quoted_text']);

        if ($text === '') {
            return [
                'processed' => false,
                'status' => 'ignored',
                'reason' => 'ignored_empty_text',
            ];
        }

        // 5. Anti-Looping Signature Check
        if ($this->startsWithBotSignature($text)) {
            return [
                'processed' => false,
                'status' => 'ignored',
                'reason' => 'ignored_bot_signature',
            ];
        }

        // 6. Deteksi intent bot (!bantukoor / !bk / reply bot / mention bot)
        $intent = $this->detectBotIntent($text, $quotedText, $botDigits);
        if (! $intent['triggered']) {
            return [
                'processed' => false,
                'status' => 'ignored',
                'reason' => 'not_a_bot_command',
            ];
        }

        // 7. Deduplikasi idMessage selama 10 menit
        if ($idMessage !== '' && ! Cache::add("wa_dedupe:{$idMessage}", true, now()->addMinutes(10))) {
            return [
                'processed' => false,
                'status' => 'already_processed',
                'reason' => 'duplicate_id_message',
                'id_message' => $idMessage,
            ];
        }

        // 8. Resolusi user pengirim (anti-ambiguitas nomor WA)
        $identity = $this->resolveUserByPhoneDetailed($senderRaw);
        if ($identity['status'] === 'ambiguous') {
            $reply = "⚠️ *Identitas Nomor WhatsApp Ambigu*\n\n[BantuKoor] Nomor pengirim cocok dengan lebih dari satu akun aktif. Silakan rapikan nomor WhatsApp unik pada menu Profil di dashboard BantuKoor.";

            return $this->deliverWebhookReply($chatId, $reply, $config);
        }

        /** @var ?User $sender */
        $sender = $identity['user'];
        if (! $sender) {
            $reply = "⚠️ *Nomor Belum Terdaftar*\n\n[BantuKoor] Nomor WhatsApp kamu (`"
                .($senderDigits ?: $senderRaw)
                ."`) belum tertaut ke akun BantuKoor atau akun sedang nonaktif. Silakan perbarui nomor WA pada menu Profil di dashboard BantuKoor.";

            return $this->deliverWebhookReply($chatId, $reply, $config);
        }

        $result = $this->executeBotRequest($sender, $chatId, $text, $quotedText, $intent, $config, ['dry_run' => false]);

        $delivery = $this->deliverWebhookReply(
            $chatId,
            $result['reply'],
            $config,
            $result['event'] ?? null,
            $result['division'] ?? null,
            $result['task'] ?? null
        );

        return array_merge($delivery, [
            'processed' => true,
            'command' => $result['command'],
            'sender' => $sender->name,
            'ai_provider' => $result['ai_meta']['provider'] ?? null,
        ]);
    }

    /**
     * Simulasi Chat Bot 2-Arah dari SettingsPage (khusus super_admin).
     * Default wajib dry-run: perintah mutasi hanya mengembalikan preview perubahan tanpa mengubah database.
     */
    public function handleSimulation(
        User $actor,
        string $message,
        ?string $quotedMessage = null,
        ?string $groupId = null,
        bool $sendToWhatsapp = false,
        string $providerMode = 'auto',
        bool $dryRun = true
    ): array {
        $config = $this->gatewayService->getConfig();
        $targetGroupId = trim((string) ($groupId ?: $config['sandbox_group_id'] ?: WhatsappGatewayService::STRICT_TEST_GROUP_ID));
        if (! str_ends_with($targetGroupId, '@g.us')) {
            $targetGroupId = $this->gatewayService->normalizeTargetForAllowlist($targetGroupId);
        }

        $text = trim($message);
        $quotedText = trim((string) ($quotedMessage ?? ''));

        if ($this->startsWithBotSignature($text)) {
            return [
                'processed' => false,
                'is_dry_run' => $dryRun,
                'command' => 'ignored_signature',
                'group_id' => $targetGroupId,
                'provider' => null,
                'model' => null,
                'latency_ms' => 0,
                'failover_occurred' => false,
                'error' => null,
                'mutation_preview' => null,
                'reply' => '[BantuKoor] Simulasi ditolak oleh proteksi anti-echo karena teks diawali signature balasan bot.',
                'sent_to_whatsapp' => false,
                'whatsapp_delivery' => null,
            ];
        }

        $forceProvider = in_array($providerMode, ['gemini', 'groq'], true) ? $providerMode : null;
        $intent = $this->detectBotIntent($text, $quotedText, null, allowNaturalFallback: true);

        $result = $this->executeBotRequest($actor, $targetGroupId, $text, $quotedText, $intent, $config, [
            'dry_run' => $dryRun,
            'force_provider' => $forceProvider,
            'skip_quota' => $forceProvider !== null, // Test provider manual di simulator tidak menghabiskan kuota chat
        ]);

        $waDelivery = null;
        if ($sendToWhatsapp) {
            $waDelivery = $this->deliverWebhookReply(
                $targetGroupId,
                $result['reply'],
                $config,
                $result['event'] ?? null,
                $result['division'] ?? null,
                $result['task'] ?? null
            );
        }

        $aiMeta = $result['ai_meta'] ?? [];

        return [
            'processed' => true,
            'is_dry_run' => $dryRun,
            'command' => $result['command'],
            'group_id' => $targetGroupId,
            'quoted_task_id' => $intent['quoted_task_id'],
            'quoted_candidates' => $intent['quoted_candidates'] ?? [],
            'context_type' => $result['context_type'],
            'context_name' => $result['context_name'],
            'provider' => $aiMeta['provider'] ?? null,
            'model' => $aiMeta['model'] ?? null,
            'latency_ms' => $aiMeta['latency_ms'] ?? null,
            'failover_occurred' => (bool) ($aiMeta['failover_occurred'] ?? false),
            'error' => $aiMeta['error'] ?? null,
            'mutation_preview' => $result['mutation_preview'] ?? null,
            'reply' => $result['reply'],
            'sent_to_whatsapp' => $sendToWhatsapp,
            'whatsapp_delivery' => $waDelivery,
        ];
    }

    /**
     * Eksekusi inti pipeline perintah bot atau tanya jawab AI.
     */
    private function executeBotRequest(
        User $sender,
        string $groupId,
        string $text,
        string $quotedText,
        array $intent,
        array $config,
        array $execOptions = []
    ): array {
        $dryRun = ! empty($execOptions['dry_run']);
        $context = $this->resolveGroupContext($groupId, $config);
        /** @var ?Event $event */
        $event = $context['event'];
        /** @var ?Division $division */
        $division = $context['division'];
        $isSandboxGroup = $context['is_sandbox'];

        if ($intent['mode'] === 'ai_question') {
            $aiRes = $this->groqAssistant->answerQuestion(
                $sender,
                $intent['argument'],
                $event,
                $division,
                $intent['quoted_task_id'],
                [
                    'force_provider' => $execOptions['force_provider'] ?? null,
                    'skip_quota' => ! empty($execOptions['skip_quota']),
                ]
            );

            return [
                'command' => 'tanya_ai',
                'context_type' => $context['type'],
                'context_name' => $context['label'],
                'event' => $event,
                'division' => $division,
                'task' => null,
                'ai_meta' => $aiRes,
                'reply' => $aiRes['reply'],
            ];
        }

        $subcommand = $intent['subcommand'];
        $argument = $intent['argument'];
        $quotedTaskId = $intent['quoted_task_id'];
        $quotedCandidates = $intent['quoted_candidates'] ?? [];
        $quotedAmbiguous = ! empty($intent['quoted_ambiguous']);

        $isLeader = $this->isLeaderInContext($sender, $event, $division);

        if (in_array($subcommand, ['bantu', 'cek_saya', 'cek_grup', 'hubungkan_grup'], true)) {
            if ($subcommand === 'hubungkan_grup') {
                return $this->handleBindGroup($sender, $groupId, $argument, $isLeader, $dryRun);
            }

            $reply = match ($subcommand) {
                'bantu' => $this->handleHelp($sender, $isLeader, $event, $division),
                'cek_saya' => $this->handleWhoAmI($sender, $event, $division, $isLeader),
                'cek_grup' => $this->handleCheckGroup($groupId, $event, $division, $isLeader),
            };

            return [
                'command' => $subcommand,
                'context_type' => $context['type'],
                'context_name' => $context['label'],
                'event' => $event,
                'division' => $division,
                'task' => null,
                'reply' => $reply,
            ];
        }

        if (! $event && ! $division && ! $isSandboxGroup) {
            return [
                'command' => $subcommand,
                'context_type' => 'unbound',
                'context_name' => 'Grup Belum Terhubung',
                'event' => null,
                'division' => null,
                'task' => null,
                'reply' => "⚠️ *Grup Belum Terhubung*\n\nGrup ini (`{$groupId}`) belum dihubungkan ke Acara atau Divisi di BantuKoor.\nMinta Ketua/Sekretaris/Admin menjalankan `!bk hubungkan grup <slug-acara>` atau `!bk cek grup`.",
            ];
        }

        if ($subcommand === 'tanya') {
            $aiRes = $this->groqAssistant->answerQuestion(
                $sender,
                $argument,
                $event,
                $division,
                $quotedTaskId,
                [
                    'force_provider' => $execOptions['force_provider'] ?? null,
                    'skip_quota' => ! empty($execOptions['skip_quota']),
                ]
            );

            return [
                'command' => 'tanya',
                'context_type' => $context['type'],
                'context_name' => $context['label'],
                'event' => $event,
                'division' => $division,
                'task' => null,
                'ai_meta' => $aiRes,
                'reply' => $aiRes['reply'],
            ];
        }

        return match ($subcommand) {
            'tugas_saya' => [
                'command' => 'tugas_saya',
                'context_type' => $context['type'],
                'context_name' => $context['label'],
                'event' => $event,
                'division' => $division,
                'task' => null,
                'reply' => $this->handleMyTasks($sender, $event, $division, $context['label']),
            ],
            'detail' => $this->handleTaskDetail($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division),
            'status' => $this->handleUpdateStatus($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division, $dryRun),
            'setor' => $this->handleSubmitTask($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division, $dryRun),
            'checklist' => $this->handleChecklist($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division, $dryRun),
            'briefing' => [
                'command' => 'briefing',
                'context_type' => $context['type'],
                'context_name' => $context['label'],
                'event' => $event,
                'division' => $division,
                'task' => null,
                'reply' => $isLeader
                    ? $this->handleBriefing($event, $division, $context['label'])
                    : $this->leaderOnlyMessage('briefing'),
            ],
            'siapa_telat' => [
                'command' => 'siapa_telat',
                'context_type' => $context['type'],
                'context_name' => $context['label'],
                'event' => $event,
                'division' => $division,
                'task' => null,
                'reply' => $isLeader
                    ? $this->handleWhoIsLate($event, $division, $context['label'])
                    : $this->leaderOnlyMessage('siapa telat'),
            ],
            'approve' => $isLeader
                ? $this->handleApproveTask($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division, $dryRun)
                : $this->deniedResult('approve', $event, $division, $context, $this->leaderOnlyMessage('approve')),
            'revisi' => $isLeader
                ? $this->handleReviseTask($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division, $dryRun)
                : $this->deniedResult('revisi', $event, $division, $context, $this->leaderOnlyMessage('revisi')),
            'oper' => $isLeader
                ? $this->handleReassignTask($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division, $dryRun)
                : $this->deniedResult('oper', $event, $division, $context, $this->leaderOnlyMessage('oper')),
            default => $this->runFallbackAiQuestion($sender, trim($text), $event, $division, $quotedTaskId, $context, $execOptions),
        };
    }

    private function runFallbackAiQuestion(
        User $sender,
        string $question,
        ?Event $event,
        ?Division $division,
        ?int $quotedTaskId,
        array $context,
        array $execOptions
    ): array {
        $aiRes = $this->groqAssistant->answerQuestion(
            $sender,
            $question,
            $event,
            $division,
            $quotedTaskId,
            [
                'force_provider' => $execOptions['force_provider'] ?? null,
                'skip_quota' => ! empty($execOptions['skip_quota']),
            ]
        );

        return [
            'command' => 'tanya_ai',
            'context_type' => $context['type'],
            'context_name' => $context['label'],
            'event' => $event,
            'division' => $division,
            'task' => null,
            'ai_meta' => $aiRes,
            'reply' => $aiRes['reply'],
        ];
    }

    private function extractTextAndQuote(array $payload): array
    {
        $textMessage = data_get($payload, 'messageData.textMessageData.textMessage');
        $extendedText = data_get($payload, 'messageData.extendedTextMessageData.text');
        $caption = data_get($payload, 'messageData.fileMessageData.caption');

        $text = '';
        if (is_string($textMessage) && trim($textMessage) !== '') {
            $text = $textMessage;
        } elseif (is_string($extendedText) && trim($extendedText) !== '') {
            $text = $extendedText;
        } elseif (is_string($caption) && trim($caption) !== '') {
            $text = $caption;
        }

        $quotedCandidates = [
            data_get($payload, 'messageData.quotedMessage.textMessage'),
            data_get($payload, 'messageData.quotedMessage.extendedTextMessageData.text'),
            data_get($payload, 'messageData.quotedMessage.caption'),
            data_get($payload, 'messageData.extendedTextMessageData.quotedMessage.textMessage'),
            data_get($payload, 'messageData.extendedTextMessageData.quotedMessage.caption'),
        ];

        $quotedText = '';
        foreach ($quotedCandidates as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $quotedText = trim($candidate);
                break;
            }
        }

        return [
            'text' => $text,
            'quoted_text' => $quotedText,
        ];
    }

    private function startsWithBotSignature(string $text): bool
    {
        $trimmed = ltrim($text);
        foreach (self::BOT_REPLY_SIGNATURES as $sig) {
            if (stripos($trimmed, $sig) === 0) {
                return true;
            }
        }

        return false;
    }

    private function detectBotIntent(
        string $text,
        string $quotedText,
        ?string $botDigits,
        bool $allowNaturalFallback = false
    ): array {
        $quotedCandidates = [];
        if ($quotedText !== '' && preg_match_all('/#(\d+)\b/', $quotedText, $matches)) {
            $quotedCandidates = array_values(array_unique(array_map('intval', $matches[1])));
        }

        $quotedAmbiguous = count($quotedCandidates) > 1;
        $quotedTaskId = count($quotedCandidates) === 1 ? $quotedCandidates[0] : null;

        $trimmed = trim($text);
        if (preg_match('/^!(?:bantukoor|bk)(?:\s+([\s\S]+))?$/i', $trimmed, $cmdMatch)) {
            $body = trim((string) ($cmdMatch[1] ?? ''));
            if ($body === '') {
                return [
                    'triggered' => true,
                    'mode' => 'command',
                    'subcommand' => 'bantu',
                    'argument' => '',
                    'quoted_task_id' => $quotedTaskId,
                    'quoted_ambiguous' => $quotedAmbiguous,
                    'quoted_candidates' => $quotedCandidates,
                ];
            }

            [$subcommand, $argument] = $this->parseCommandVerbAndArgs($body);

            return [
                'triggered' => true,
                'mode' => $subcommand === 'tanya' ? 'ai_question' : 'command',
                'subcommand' => $subcommand,
                'argument' => $argument,
                'quoted_task_id' => $quotedTaskId,
                'quoted_ambiguous' => $quotedAmbiguous,
                'quoted_candidates' => $quotedCandidates,
            ];
        }

        $isReplyToBot = $quotedText !== '' && (
            $this->startsWithBotSignature($quotedText)
            || stripos($quotedText, 'BANTUKOOR') !== false
            || ! empty($quotedCandidates)
        );
        $mentionsBot = $botDigits !== null && $botDigits !== '' && str_contains($trimmed, "@{$botDigits}");

        if ($isReplyToBot || $mentionsBot || $allowNaturalFallback) {
            $cleanedQuestion = $botDigits ? trim(str_replace("@{$botDigits}", '', $trimmed)) : $trimmed;
            if ($cleanedQuestion !== '') {
                return [
                    'triggered' => true,
                    'mode' => 'ai_question',
                    'subcommand' => 'tanya',
                    'argument' => $cleanedQuestion,
                    'quoted_task_id' => $quotedTaskId,
                    'quoted_ambiguous' => $quotedAmbiguous,
                    'quoted_candidates' => $quotedCandidates,
                ];
            }
        }

        return [
            'triggered' => false,
            'mode' => 'none',
            'subcommand' => '',
            'argument' => '',
            'quoted_task_id' => $quotedTaskId,
            'quoted_ambiguous' => $quotedAmbiguous,
            'quoted_candidates' => $quotedCandidates,
        ];
    }

    private function parseCommandVerbAndArgs(string $body): array
    {
        $normalized = preg_replace('/\s+/', ' ', trim($body)) ?? trim($body);
        $lower = mb_strtolower($normalized);

        $twoWordAliases = [
            'cek saya' => 'cek_saya',
            'tugas saya' => 'tugas_saya',
            'siapa telat' => 'siapa_telat',
            'cek grup' => 'cek_grup',
            'hubungkan grup' => 'hubungkan_grup',
        ];

        foreach ($twoWordAliases as $phrase => $canonical) {
            if ($lower === $phrase) {
                return [$canonical, ''];
            }
            if (str_starts_with($lower, $phrase.' ')) {
                $arg = trim(mb_substr($normalized, mb_strlen($phrase)));

                return [$canonical, $arg];
            }
        }

        $parts = preg_split('/\s+/', $normalized, 2);
        $verb = mb_strtolower($parts[0] ?? 'bantu');
        $rest = trim((string) ($parts[1] ?? ''));

        $mapped = match ($verb) {
            'bantu', 'help', 'panduan', 'menu' => 'bantu',
            'profil', 'saya', 'whoami' => 'cek_saya',
            'tugas', 'mytasks' => 'tugas_saya',
            'detail', 'info', 'cek' => 'detail',
            'status', 'progres', 'progress' => 'status',
            'setor', 'submit', 'kumpul' => 'setor',
            'checklist', 'ceklist', 'centang' => 'checklist',
            'briefing', 'rekap', 'ringkasan' => 'briefing',
            'telat', 'overdue' => 'siapa_telat',
            'approve', 'acc', 'setujui' => 'approve',
            'revisi', 'tolak' => 'revisi',
            'oper', 'pindah', 'assign' => 'oper',
            'tanya', 'ask', 'ai' => 'tanya',
            default => 'unknown',
        };

        if ($mapped === 'unknown') {
            return ['tanya', $normalized];
        }

        return [$mapped, $rest];
    }

    private function normalizePhoneDigits(?string $phone): ?string
    {
        if ($phone === null || trim($phone) === '') {
            return null;
        }

        $withoutDomain = preg_replace('/@.*$/', '', trim($phone)) ?? '';
        $digits = preg_replace('/\D+/', '', $withoutDomain) ?? '';
        if ($digits === '') {
            return null;
        }

        if (str_starts_with($digits, '0')) {
            $digits = '62'.substr($digits, 1);
        } elseif (str_starts_with($digits, '8')) {
            $digits = '62'.$digits;
        }

        return strlen($digits) >= 8 ? $digits : null;
    }

    /**
     * Resolusi pengirim tanpa menebak identitas ambigu (exact atau 10 digit harus tunggal).
     *
     * @return array{status: 'matched'|'ambiguous'|'not_found', user: ?User}
     */
    private function resolveUserByPhoneDetailed(string $senderRaw): array
    {
        $targetDigits = $this->normalizePhoneDigits($senderRaw);
        if (! $targetDigits) {
            return ['status' => 'not_found', 'user' => null];
        }

        $users = User::where('is_active', true)
            ->whereNotNull('whatsapp_number')
            ->get();

        $exactMatches = $users->filter(function (User $u) use ($targetDigits) {
            return $this->normalizePhoneDigits($u->whatsapp_number) === $targetDigits;
        })->values();

        if ($exactMatches->count() === 1) {
            return ['status' => 'matched', 'user' => $exactMatches->first()];
        }
        if ($exactMatches->count() > 1) {
            return ['status' => 'ambiguous', 'user' => null];
        }

        if (strlen($targetDigits) >= 10) {
            $targetTail = substr($targetDigits, -10);
            $tailMatches = $users->filter(function (User $u) use ($targetTail) {
                $uDigits = $this->normalizePhoneDigits($u->whatsapp_number);

                return $uDigits && strlen($uDigits) >= 10 && substr($uDigits, -10) === $targetTail;
            })->values();

            if ($tailMatches->count() === 1) {
                return ['status' => 'matched', 'user' => $tailMatches->first()];
            }
            if ($tailMatches->count() > 1) {
                return ['status' => 'ambiguous', 'user' => null];
            }
        }

        return ['status' => 'not_found', 'user' => null];
    }

    private function resolveGroupContext(string $groupId, array $config): array
    {
        $event = Event::with(['coordinator', 'secretary', 'division'])
            ->where('whatsapp_group_id', $groupId)
            ->first();

        if ($event) {
            return [
                'type' => 'event',
                'event' => $event,
                'division' => $event->division,
                'label' => "Acara: {$event->name}",
                'is_sandbox' => false,
            ];
        }

        $division = Division::with(['coordinator'])
            ->where('whatsapp_group_id', $groupId)
            ->first();

        if ($division) {
            return [
                'type' => 'division',
                'event' => null,
                'division' => $division,
                'label' => "Divisi: {$division->name}",
                'is_sandbox' => false,
            ];
        }

        $sandboxGroupId = trim((string) ($config['sandbox_group_id'] ?: WhatsappGatewayService::STRICT_TEST_GROUP_ID));
        $isSandbox = strcasecmp($groupId, $sandboxGroupId) === 0
            || strcasecmp($groupId, WhatsappGatewayService::STRICT_TEST_GROUP_ID) === 0;

        return [
            'type' => $isSandbox ? 'sandbox' : 'unbound',
            'event' => null,
            'division' => null,
            'label' => $isSandbox ? 'Mode Sandbox (Tugas Sesuai Hak Akses)' : 'Grup Belum Terhubung',
            'is_sandbox' => $isSandbox,
        ];
    }

    private function isLeaderInContext(User $user, ?Event $event, ?Division $division): bool
    {
        if (in_array($user->global_role, self::LEADER_GLOBAL_ROLES, true)) {
            return true;
        }

        if ($event) {
            if (
                (int) $event->coordinator_id === (int) $user->id
                || (int) $event->secretary_id === (int) $user->id
                || (int) $event->created_by === (int) $user->id
            ) {
                return true;
            }

            $em = EventMember::where('event_id', $event->id)
                ->where('user_id', $user->id)
                ->first();

            if ($em && in_array($em->role_in_event, self::LEADER_EVENT_ROLES, true)) {
                return true;
            }
        }

        if ($division) {
            if ((int) $division->coordinator_id === (int) $user->id) {
                return true;
            }

            $dm = DivisionMember::where('division_id', $division->id)
                ->where('user_id', $user->id)
                ->first();

            if ($dm && in_array($dm->role_in_division, ['koordinator', 'sekretaris', 'koordinator_divisi', 'sekretaris_divisi'], true)) {
                return true;
            }
        }

        return false;
    }

    private function canUserViewTask(User $user, Task $task, ?Event $event, ?Division $division): bool
    {
        if (app(TaskPolicy::class)->executeTask($user, $task)) {
            return true;
        }

        if ($event && (int) $task->event_id === (int) $event->id) {
            return EventMember::where('event_id', $event->id)->where('user_id', $user->id)->exists();
        }

        if ($division && (int) $task->division_id === (int) $division->id) {
            return (int) $user->division_id === (int) $division->id
                || DivisionMember::where('division_id', $division->id)->where('user_id', $user->id)->exists();
        }

        return false;
    }

    private function canUserMutateTask(User $user, Task $task, ?Event $event, ?Division $division): bool
    {
        if (in_array($user->global_role, ['super_admin', 'koordinator_divisi', 'sekretaris_divisi', 'coordinator'], true)) {
            return true;
        }

        if (app(TaskPolicy::class)->executeTask($user, $task)) {
            return true;
        }

        if ($event && (int) $task->event_id === (int) $event->id) {
            $em = EventMember::where('event_id', $event->id)->where('user_id', $user->id)->first();
            if ($em && in_array($em->role_in_event, ['koor_sie', 'koordinator_divisi'], true)) {
                return ! $task->division_id || (int) $task->division_id === (int) $user->division_id;
            }
        }

        return false;
    }

    /**
     * Resolusi tugas dengan proteksi lintas lingkup (#ID dari acara/divisi lain ditolak) & proteksi quoted ambiguity.
     */
    private function resolveTaskTarget(
        User $sender,
        string $rawReference,
        ?int $quotedTaskId,
        bool $quotedAmbiguous,
        array $quotedCandidates,
        ?Event $event,
        ?Division $division
    ): array {
        $ref = trim($rawReference);

        $explicitId = null;
        if (preg_match('/^#(\d+)$/', $ref, $m) || preg_match('/^(\d+)$/', $ref, $m)) {
            $explicitId = (int) $m[1];
        } elseif ($ref === '' && $quotedAmbiguous && ! empty($quotedCandidates)) {
            $sampleId = $quotedCandidates[0];

            return [
                'found' => false,
                'reply' => "⚠️ *Pesan yang Kamu Balas Memiliki Beberapa Jobdesk*\n\nTerdapat beberapa kode tugas (#".implode(', #', $quotedCandidates)."). Sebutkan kode tugas secara eksplisit, misalnya: `!bk status #{$sampleId} in_progress`.",
            ];
        } elseif ($ref === '' && $quotedTaskId) {
            $explicitId = $quotedTaskId;
        }

        // Validasi konflik bila explicit #ID berbeda dengan single quoted #ID
        if ($explicitId !== null && $quotedTaskId !== null && ! $quotedAmbiguous && $explicitId !== $quotedTaskId) {
            return [
                'found' => false,
                'reply' => "⚠️ *Kode Tugas Konflik dengan Reply*\n\nKamu me-reply pesan untuk tugas *#{$quotedTaskId}*, tetapi menuliskan kode *#{$explicitId}*. Hapus reply atau samakan kode tugas agar tidak salah ubah data.",
            ];
        }

        if ($explicitId !== null) {
            $task = Task::with(['event', 'division', 'pic', 'pics', 'coordinator', 'checklists', 'uploads', 'statusLogs'])
                ->find($explicitId);

            if (! $task) {
                return [
                    'found' => false,
                    'reply' => "⚠️ *Tugas #{$explicitId} Tidak Ditemukan*\n\nPastikan kode tugas `#ID` benar. Ketik `!bk tugas saya` untuk melihat daftar kode tugas aktif.",
                ];
            }

            // Isolasi lingkup grup: jangan biarkan tebak #ID mengakses event/divisi lain
            if ($event && (int) $task->event_id !== (int) $event->id) {
                return [
                    'found' => false,
                    'reply' => "⚠️ *Akses Lintas Acara Ditolak*\n\nTugas *#{$explicitId}* bukan bagian dari acara *{$event->name}*.",
                ];
            }

            if (! $event && $division && (int) $task->division_id !== (int) $division->id) {
                return [
                    'found' => false,
                    'reply' => "⚠️ *Akses Lintas Divisi Ditolak*\n\nTugas *#{$explicitId}* bukan bagian dari divisi *{$division->name}*.",
                ];
            }

            return ['found' => true, 'task' => $task];
        }

        if ($ref === '') {
            return [
                'found' => false,
                'reply' => "⚠️ *Kode Tugas Diperlukan*\n\nSertakan kode tugas (contoh: `#14`) atau balas/reply pesan pengingat tunggal yang memuat `#ID`.",
            ];
        }

        $query = Task::with(['pic', 'pics'])
            ->where('is_archived', false)
            ->where('name', 'like', '%'.$ref.'%');

        if ($event) {
            $query->where('event_id', $event->id);
        } elseif ($division) {
            $query->where('division_id', $division->id);
        } elseif (! in_array($sender->global_role, ['super_admin', 'koordinator_divisi', 'sekretaris_divisi'], true)) {
            $query->where(function ($q) use ($sender) {
                $q->where('pic_id', $sender->id)
                    ->orWhereHas('pics', fn ($pq) => $pq->where('users.id', $sender->id));
            });
        }

        $matches = $query->orderByDesc('id')->limit(8)->get();

        if ($matches->isEmpty()) {
            return [
                'found' => false,
                'reply' => "⚠️ *Tugas Tidak Ditemukan*\n\nTidak ada tugas aktif di lingkup ini yang cocok dengan \"{$ref}\". Ketik `!bk tugas saya` untuk melihat daftar `#ID`.",
            ];
        }

        if ($matches->count() > 1) {
            $lines = [
                '⚠️ *Ditemukan Lebih Dari 1 Tugas Mirip*',
                "Kata kunci \"{$ref}\" cocok dengan beberapa tugas berikut. Ulangi perintah dengan memilih kode `#ID` spesifik:",
                '',
            ];
            foreach ($matches as $m) {
                $lines[] = "• *#{$m->id}* — {$m->name} ({$m->status})";
            }

            return [
                'found' => false,
                'reply' => implode("\n", $lines),
            ];
        }

        $matched = $matches->first()->load(['event', 'division', 'pic', 'pics', 'coordinator', 'checklists', 'uploads', 'statusLogs']);

        return ['found' => true, 'task' => $matched];
    }

    private function splitTaskRefAndRemainder(string $argument, ?int $quotedTaskId, bool $quotedAmbiguous): array
    {
        $trimmed = trim($argument);
        if (preg_match('/^(#\d+|\d+)\b(?:\s+([\s\S]*))?$/', $trimmed, $m)) {
            return [
                'ref' => $m[1],
                'remainder' => trim((string) ($m[2] ?? '')),
            ];
        }

        if ($quotedAmbiguous) {
            return [
                'ref' => '',
                'remainder' => $trimmed,
            ];
        }

        if ($quotedTaskId) {
            return [
                'ref' => '#'.$quotedTaskId,
                'remainder' => $trimmed,
            ];
        }

        $parts = preg_split('/\s+/', $trimmed, 2);

        return [
            'ref' => $parts[0] ?? '',
            'remainder' => trim((string) ($parts[1] ?? '')),
        ];
    }

    private function handleHelp(User $sender, bool $isLeader, ?Event $event, ?Division $division): string
    {
        $scopeLabel = $event?->name ?? ($division?->name ?? 'Sandbox / Umum');
        $lines = [
            '🧭 *Panduan Perintah BantuKoor*',
            "Halo *{$sender->name}* (Lingkup: {$scopeLabel}).",
            'Ketik perintah dengan awalan `!bk` atau `!bantukoor`:',
            '',
            '*Perintah Anggota / PIC:*',
            '• `!bk cek saya` — Cek akun & jabatan di acara ini',
            '• `!bk tugas saya` — Lihat daftar tugas aktif beserta `#ID`',
            '• `!bk detail #ID` — Lihat deskripsi, checklist & link workspace',
            '• `!bk status #ID in_progress|stuck|waiting_review [catatan]` — Ubah status (`stuck` wajib catatan)',
            '• `!bk setor #ID [url_link] [catatan]` — Setor link hasil kerja & ajukan review',
            '• `!bk checklist #ID [nomor]` — Centang item checklist ke-N selesai',
            '• `!bk tanya [pertanyaan]` — Tanya Asisten AI soal jadwal/tugas',
            '',
            '💡 _Tip:_ Reply pesan pengingat tunggal lalu ketik `!bk status in_progress` tanpa menulis ulang `#ID`.',
        ];

        if ($isLeader) {
            $lines[] = '';
            $lines[] = '*Perintah Khusus Leader / Koordinator:*';
            $lines[] = '• `!bk briefing` — Ringkasan progres & antrean review/stuck';
            $lines[] = '• `!bk siapa telat` — Daftar tugas overdue atau mandek > 2 hari';
            $lines[] = '• `!bk approve #ID` — Setujui tugas `waiting_review` ke `approved`';
            $lines[] = '• `!bk revisi #ID [catatan]` — Kembalikan tugas untuk revisi';
            $lines[] = '• `!bk oper #ID @mention` — Pindahkan PIC tugas ke panitia lain';
            $lines[] = '• `!bk cek grup` & `!bk hubungkan grup [slug_acara]` — Kelola koneksi grup';
        }

        return implode("\n", $lines);
    }

    private function handleWhoAmI(User $sender, ?Event $event, ?Division $division, bool $isLeader): string
    {
        $sender->loadMissing('division');
        $eventMember = $event
            ? EventMember::where('event_id', $event->id)->where('user_id', $sender->id)->first()
            : null;

        $lines = [
            '👤 *Profil Akun BantuKoor*',
            "• Nama: *{$sender->name}*",
            "• Email: {$sender->email}",
            '• No. WA: '.($sender->whatsapp_number ?: '-'),
            "• Role Sistem: `{$sender->global_role}`",
            '• Divisi Asal: '.($sender->division?->name ?? 'Belum diatur'),
        ];

        if ($event) {
            $lines[] = "• Acara Grup Ini: *{$event->name}*";
            $lines[] = '• Jabatan di Acara: '.($eventMember?->role_in_event ?? ($isLeader ? 'Koordinator/Pengawas' : 'Belum terdaftar di event_members'));
            if ($eventMember?->sie_name) {
                $lines[] = "• Sie Kepanitiaan: {$eventMember->sie_name}";
            }
        } elseif ($division) {
            $lines[] = "• Divisi Grup Ini: *{$division->name}*";
        }

        $lines[] = '• Hak Perintah Leader WA: '.($isLeader ? 'YA (Aktif)' : 'TIDAK (Anggota/PIC)');

        return implode("\n", $lines);
    }

    private function handleMyTasks(User $sender, ?Event $event, ?Division $division, string $contextLabel): string
    {
        $query = Task::with(['event:id,name', 'division:id,name'])
            ->where('is_archived', false)
            ->where('status', '!=', 'approved')
            ->where(function ($q) use ($sender) {
                $q->where('pic_id', $sender->id)
                    ->orWhereHas('pics', fn ($pq) => $pq->where('users.id', $sender->id));
            })
            ->orderByRaw('deadline IS NULL, deadline ASC');

        if ($event) {
            $query->where('event_id', $event->id);
        } elseif ($division) {
            $query->where('division_id', $division->id);
        }

        $tasks = $query->limit(15)->get();

        if ($tasks->isEmpty()) {
            return "📋 *Tugas Aktif — {$sender->name}*\n\nTidak ada tugas aktif yang perlu kamu kerjakan saat ini pada lingkup *{$contextLabel}*.";
        }

        $nowWita = Carbon::now('Asia/Makassar')->startOfDay();
        $lines = [
            "📋 *Tugas Aktif — {$sender->name}*",
            "Lingkup: {$contextLabel} ({$tasks->count()} tugas)",
            '',
        ];

        foreach ($tasks as $idx => $t) {
            $num = $idx + 1;
            $deadlineBadge = 'Tanpa tenggat';
            if ($t->deadline) {
                $diffDays = (int) $nowWita->diffInDays($t->deadline->copy()->timezone('Asia/Makassar')->startOfDay(), false);
                $deadlineBadge = match (true) {
                    $diffDays < 0 => 'OVERDUE '.abs($diffDays).'h',
                    $diffDays === 0 => 'HARI INI',
                    default => "H-{$diffDays}",
                };
            }

            $lines[] = "{$num}. *#{$t->id}* {$t->name}";
            $lines[] = "   Status: `{$t->status}` | Tenggat: {$deadlineBadge}";
        }

        $lines[] = '';
        $lines[] = 'Ketik `!bk detail #ID` untuk lihat checklist & link workspace.';

        return implode("\n", $lines);
    }

    private function handleTaskDetail(
        User $sender,
        string $argument,
        ?int $quotedTaskId,
        bool $quotedAmbiguous,
        array $quotedCandidates,
        ?Event $event,
        ?Division $division
    ): array {
        $resolved = $this->resolveTaskTarget($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division);
        if (! $resolved['found']) {
            return $this->deniedResult('detail', $event, $division, ['type' => 'scope', 'label' => 'Scope'], $resolved['reply']);
        }

        /** @var Task $task */
        $task = $resolved['task'];
        if (! $this->canUserViewTask($sender, $task, $event, $division)) {
            return $this->deniedResult(
                'detail',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Akses Ditolak*\n\nKamu tidak memiliki izin melihat detail tugas *#{$task->id}*."
            );
        }

        $picsText = $task->pics->isNotEmpty()
            ? $task->pics->pluck('name')->implode(', ')
            : ($task->pic?->name ?? 'Belum ditugaskan');

        $deadlineStr = $task->deadline
            ? $task->deadline->copy()->timezone('Asia/Makassar')->translatedFormat('d M Y, H:i').' WITA'
            : 'Tanpa tenggat';

        $lines = [
            "🔎 *Detail Tugas #{$task->id}*",
            "📌 *{$task->name}*",
            "• Status: `{$task->status}` | Prioritas: ".strtoupper((string) $task->priority),
            "• PIC: {$picsText}",
            "• Tenggat: {$deadlineStr}",
        ];

        if (! empty($task->revision_notes)) {
            $lines[] = "• Catatan Revisi: \"{$task->revision_notes}\"";
        } else {
            $latestLog = $task->statusLogs->first();
            if ($latestLog?->note) {
                $lines[] = "• Catatan Terakhir: \"{$latestLog->note}\"";
            }
        }

        if ($task->checklists->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '*Checklist:*';
            foreach ($task->checklists->values() as $idx => $item) {
                $n = $idx + 1;
                $mark = $item->is_done ? '[x]' : '[ ]';
                $lines[] = "{$n}. {$mark} {$item->label}";
            }
        }

        if (! empty($task->result_design_url)) {
            $lines[] = '';
            $lines[] = "📎 Hasil Terakhir: {$task->result_design_url}";
        }

        $workspaceUrl = WhatsappMessageTemplates::buildTaskWorkspaceUrl($task, false);
        $lines[] = '';
        $lines[] = "🔗 Workspace: {$workspaceUrl}";

        return [
            'command' => 'detail',
            'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
            'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
            'event' => $event ?? $task->event,
            'division' => $division ?? $task->division,
            'task' => $task,
            'reply' => implode("\n", $lines),
        ];
    }

    private function handleUpdateStatus(
        User $sender,
        string $argument,
        ?int $quotedTaskId,
        bool $quotedAmbiguous,
        array $quotedCandidates,
        ?Event $event,
        ?Division $division,
        bool $dryRun = false
    ): array {
        $split = $this->splitTaskRefAndRemainder($argument, $quotedTaskId, $quotedAmbiguous);
        $resolved = $this->resolveTaskTarget($sender, $split['ref'], $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division);
        if (! $resolved['found']) {
            return $this->deniedResult('status', $event, $division, ['type' => 'scope', 'label' => 'Scope'], $resolved['reply']);
        }

        /** @var Task $task */
        $task = $resolved['task'];
        if (! $this->canUserMutateTask($sender, $task, $event, $division)) {
            return $this->deniedResult(
                'status',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Akses Ditolak*\n\nKamu tidak memiliki hak untuk mengubah status tugas *#{$task->id}* ({$task->name})."
            );
        }

        $parts = preg_split('/\s+/', trim($split['remainder']), 2);
        $rawStatus = strtolower(trim((string) ($parts[0] ?? '')));
        $note = trim((string) ($parts[1] ?? ''));

        $mappedStatus = match ($rawStatus) {
            'in_progress', 'sedang_dikerjakan', 'dikerjakan', 'jalan' => 'sedang_dikerjakan',
            'stuck', 'kendala', 'macet' => 'stuck',
            'butuh_bantuan', 'bantuan' => 'butuh_bantuan',
            'waiting_review', 'menunggu_approval', 'review' => 'menunggu_approval',
            'menunggu_materi', 'materi' => 'menunggu_materi',
            'belum_dimulai' => 'belum_dimulai',
            default => null,
        };

        if (! $mappedStatus) {
            return $this->deniedResult(
                'status',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Format Status Tidak Valid*\n\nGunakan salah satu: `in_progress`, `stuck`, atau `waiting_review`.\nContoh: `!bk status #{$task->id} in_progress` atau `!bk status #{$task->id} stuck menunggu foto dari sie dok`."
            );
        }

        if ($mappedStatus === 'stuck' && $note === '') {
            return $this->deniedResult(
                'status',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Catatan Kendala Wajib Diisi*\n\nJika status diubah ke `stuck`, wajib sertakan catatan kendalanya.\nContoh: `!bk status #{$task->id} stuck tunggu teks dari sekretaris`."
            );
        }

        $oldStatus = $task->status;

        if ($dryRun) {
            return [
                'command' => 'status',
                'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
                'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
                'event' => $event ?? $task->event,
                'division' => $division ?? $task->division,
                'task' => $task,
                'mutation_preview' => [
                    'table' => 'tasks',
                    'task_id' => $task->id,
                    'from_status' => $oldStatus,
                    'to_status' => $mappedStatus,
                    'note' => $note ?: null,
                ],
                'reply' => "✅ *Hasil Tugas #{$task->id} — [SIMULASI DRY-RUN]*\n\nPratinjau perubahan status (DB tidak diubah):\nTugas: *{$task->name}*\nStatus: `{$oldStatus}` -> `{$mappedStatus}`"
                    .($note !== '' ? "\nCatatan: \"{$note}\"" : ''),
            ];
        }

        DB::transaction(function () use ($task, $sender, $oldStatus, $mappedStatus, $note) {
            $updates = ['status' => $mappedStatus];
            if ($mappedStatus === 'menunggu_approval') {
                $updates['approval_status'] = 'pending';
            }
            if ($mappedStatus === 'stuck' && $note !== '') {
                $updates['stuck_notes'] = $note;
            }

            $task->update($updates);

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $oldStatus,
                'to_status' => $mappedStatus,
                'changed_by' => $sender->id,
                'source' => 'whatsapp',
                'note' => $note !== ''
                    ? "{$note} (via WhatsApp Bot)"
                    : "Status diubah dari {$oldStatus} ke {$mappedStatus} (via WhatsApp Bot)",
            ]);
        });

        if ($task->event) {
            $task->event->recalculateProgress();
        }

        return [
            'command' => 'status',
            'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
            'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
            'event' => $event ?? $task->event,
            'division' => $division ?? $task->division,
            'task' => $task->fresh(),
            'reply' => "✅ *Hasil Tugas #{$task->id} — Status Diperbarui*\n\nTugas: *{$task->name}*\nStatus: `{$oldStatus}` -> `{$mappedStatus}`"
                .($note !== '' ? "\nCatatan: \"{$note}\"" : '')
                ."\nOleh: {$sender->name}",
        ];
    }

    private function handleSubmitTask(
        User $sender,
        string $argument,
        ?int $quotedTaskId,
        bool $quotedAmbiguous,
        array $quotedCandidates,
        ?Event $event,
        ?Division $division,
        bool $dryRun = false
    ): array {
        $split = $this->splitTaskRefAndRemainder($argument, $quotedTaskId, $quotedAmbiguous);
        $resolved = $this->resolveTaskTarget($sender, $split['ref'], $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division);
        if (! $resolved['found']) {
            return $this->deniedResult('setor', $event, $division, ['type' => 'scope', 'label' => 'Scope'], $resolved['reply']);
        }

        /** @var Task $task */
        $task = $resolved['task'];
        if (! $this->canUserMutateTask($sender, $task, $event, $division)) {
            return $this->deniedResult(
                'setor',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Akses Ditolak*\n\nHanya PIC atau koordinator berwenang yang dapat menyetor hasil tugas *#{$task->id}*."
            );
        }

        $remainder = trim($split['remainder']);
        $url = null;
        $notes = $remainder;

        if (preg_match('#(https?://\S+)#i', $remainder, $urlMatch)) {
            $url = rtrim($urlMatch[1], '.,;)]');
            $notes = trim(str_replace($urlMatch[1], '', $remainder));
        }

        $effectiveUrl = $url ?: $task->result_design_url;
        if (empty($effectiveUrl) && $notes === '') {
            return $this->deniedResult(
                'setor',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Link / Catatan Hasil Diperlukan*\n\nSertakan link hasil kerja (Drive/Canva/Figma) atau catatan.\nContoh: `!bk setor #{$task->id} https://drive.google.com/... Draft final siap cek`."
            );
        }

        $oldStatus = $task->status;
        $nextVersion = ((int) TaskUpload::where('task_id', $task->id)->max('version_number')) + 1;

        if ($dryRun) {
            return [
                'command' => 'setor',
                'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
                'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
                'event' => $event ?? $task->event,
                'division' => $division ?? $task->division,
                'task' => $task,
                'mutation_preview' => [
                    'table' => 'task_uploads & tasks',
                    'task_id' => $task->id,
                    'version' => $nextVersion,
                    'url' => $effectiveUrl,
                    'from_status' => $oldStatus,
                    'to_status' => 'menunggu_approval',
                ],
                'reply' => "🎉 *Tugas #{$task->id} — [SIMULASI DRY-RUN Setor v{$nextVersion}]*\n\nPratinjau setor hasil (DB tidak diubah):\nTugas: *{$task->name}*\nStatus: `{$oldStatus}` -> `menunggu_approval`"
                    .($effectiveUrl ? "\nLink: {$effectiveUrl}" : '')
                    .($notes !== '' ? "\nCatatan: \"{$notes}\"" : ''),
            ];
        }

        DB::transaction(function () use ($task, $sender, $oldStatus, $effectiveUrl, $url, $notes, $nextVersion) {
            if (! empty($effectiveUrl)) {
                TaskUpload::where('task_id', $task->id)->update(['is_final_candidate' => false]);
                TaskUpload::create([
                    'task_id' => $task->id,
                    'version_number' => $nextVersion,
                    'file_url' => $effectiveUrl,
                    'source_link' => $url,
                    'output_type' => 'link',
                    'notes' => $notes !== '' ? $notes : 'Disetor via WhatsApp Bot',
                    'is_final_candidate' => true,
                    'uploaded_by' => $sender->id,
                ]);
            }

            $checklists = TaskChecklist::where('task_id', $task->id)->where('is_done', false)->get();
            foreach ($checklists as $item) {
                if (preg_match('/(unggah|upload|setor|kirim|tautan|menunggu approval)/i', (string) $item->label)) {
                    $item->update([
                        'is_done' => true,
                        'done_by' => $sender->id,
                        'done_at' => now(),
                    ]);
                }
            }

            $task->update([
                'result_design_url' => $effectiveUrl ?: $task->result_design_url,
                'status' => 'menunggu_approval',
                'approval_status' => 'pending',
            ]);

            $logNote = $notes !== ''
                ? "Setor hasil (v{$nextVersion}): {$notes} (via WhatsApp Bot)"
                : "Setor hasil (v{$nextVersion}) menuju Menunggu Approval (via WhatsApp Bot)";

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $oldStatus,
                'to_status' => 'menunggu_approval',
                'changed_by' => $sender->id,
                'source' => 'whatsapp',
                'note' => $logNote,
            ]);
        });

        if ($task->event) {
            $task->event->recalculateProgress();
        }

        $coordMention = WhatsappMessageTemplates::formatUserMention($task->coordinator);

        return [
            'command' => 'setor',
            'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
            'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
            'event' => $event ?? $task->event,
            'division' => $division ?? $task->division,
            'task' => $task->fresh(),
            'reply' => "🎉 *Tugas #{$task->id} Berhasil Disetor (v{$nextVersion})*\n\nTugas: *{$task->name}*\nStatus: `menunggu_approval`\n"
                .($effectiveUrl ? "Link: {$effectiveUrl}\n" : '')
                .($notes !== '' ? "Catatan: \"{$notes}\"\n" : '')
                ."\nHalo {$coordMention}, hasil pengerjaan siap direview (atau balas `!bk approve #{$task->id}`).",
        ];
    }

    private function handleChecklist(
        User $sender,
        string $argument,
        ?int $quotedTaskId,
        bool $quotedAmbiguous,
        array $quotedCandidates,
        ?Event $event,
        ?Division $division,
        bool $dryRun = false
    ): array {
        $split = $this->splitTaskRefAndRemainder($argument, $quotedTaskId, $quotedAmbiguous);
        $resolved = $this->resolveTaskTarget($sender, $split['ref'], $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division);
        if (! $resolved['found']) {
            return $this->deniedResult('checklist', $event, $division, ['type' => 'scope', 'label' => 'Scope'], $resolved['reply']);
        }

        /** @var Task $task */
        $task = $resolved['task'];
        if (! $this->canUserMutateTask($sender, $task, $event, $division)) {
            return $this->deniedResult(
                'checklist',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Akses Ditolak*\n\nKamu tidak memiliki hak mengubah checklist tugas *#{$task->id}*."
            );
        }

        $num = (int) preg_replace('/\D+/', '', $split['remainder']);
        $items = TaskChecklist::where('task_id', $task->id)->orderBy('order_index')->orderBy('id')->get()->values();

        if ($items->isEmpty()) {
            return $this->deniedResult(
                'checklist',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Checklist Kosong*\n\nTugas *#{$task->id}* belum memiliki item checklist."
            );
        }

        if ($num < 1 || $num > $items->count()) {
            return $this->deniedResult(
                'checklist',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Nomor Checklist Tidak Valid*\n\nMasukkan nomor `1` sampai `{$items->count()}`.\nContoh: `!bk checklist #{$task->id} 1`."
            );
        }

        /** @var TaskChecklist $targetItem */
        $targetItem = $items->get($num - 1);

        if ($dryRun) {
            return [
                'command' => 'checklist',
                'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
                'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
                'event' => $event ?? $task->event,
                'division' => $division ?? $task->division,
                'task' => $task,
                'mutation_preview' => [
                    'table' => 'task_checklists',
                    'task_id' => $task->id,
                    'checklist_index' => $num,
                    'label' => $targetItem->label,
                    'is_done' => true,
                ],
                'reply' => "☑️ *Checklist Tugas #{$task->id} — [SIMULASI DRY-RUN]*\n\nPratinjau centang checklist (DB tidak diubah):\nItem #{$num}: *{$targetItem->label}* -> Selesai [x]",
            ];
        }

        $targetItem->update([
            'is_done' => true,
            'done_by' => $sender->id,
            'done_at' => now(),
        ]);

        TaskStatusLog::create([
            'task_id' => $task->id,
            'from_status' => $task->status,
            'to_status' => $task->status,
            'changed_by' => $sender->id,
            'source' => 'whatsapp',
            'note' => "Checklist #{$num} \"{$targetItem->label}\" ditandai selesai (via WhatsApp Bot)",
        ]);

        $doneCount = TaskChecklist::where('task_id', $task->id)->where('is_done', true)->count();

        return [
            'command' => 'checklist',
            'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
            'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
            'event' => $event ?? $task->event,
            'division' => $division ?? $task->division,
            'task' => $task->fresh(),
            'reply' => "☑️ *Checklist Tugas #{$task->id} Diperbarui*\n\nItem #{$num}: *{$targetItem->label}* -> Selesai [x]\nProgres checklist: {$doneCount}/{$items->count()} item.",
        ];
    }

    private function handleBriefing(?Event $event, ?Division $division, string $contextLabel): string
    {
        $query = Task::with(['pic:id,name', 'pics:id,name'])
            ->where('is_archived', false);

        if ($event) {
            $query->where('event_id', $event->id);
        } elseif ($division) {
            $query->where('division_id', $division->id);
        }

        $tasks = $query->orderBy('deadline', 'asc')->get();
        $total = $tasks->count();
        $approved = $tasks->where('status', 'approved')->count();
        $waitingReview = $tasks->where('status', 'menunggu_approval');
        $stuckTasks = $tasks->whereIn('status', ['stuck', 'butuh_bantuan']);
        $revisionCount = $tasks->where('status', 'perlu_revisi')->count();
        $inProgressCount = $tasks->where('status', 'sedang_dikerjakan')->count();
        $pct = $total > 0 ? (int) round(($approved / $total) * 100) : 0;

        $lines = [
            "📊 *Briefing Progres — {$contextLabel}*",
            "📈 Capaian: *{$pct}%* ({$approved}/{$total} tugas selesai)",
            "• Sedang Dikerjakan: {$inProgressCount}",
            "• Menunggu Approval: {$waitingReview->count()}",
            "• Perlu Revisi: {$revisionCount}",
            "• Kendala / Stuck: {$stuckTasks->count()}",
        ];

        if ($waitingReview->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '*Antrean Menunggu Review:*';
            foreach ($waitingReview->take(8) as $t) {
                $pic = $t->pic?->name ?? ($t->pics->first()?->name ?? 'PIC');
                $lines[] = "• *#{$t->id}* {$t->name} ({$pic})";
            }
        }

        if ($stuckTasks->isNotEmpty()) {
            $lines[] = '';
            $lines[] = '*Tugas Terkendala / Stuck:*';
            foreach ($stuckTasks->take(8) as $t) {
                $lines[] = "• *#{$t->id}* {$t->name}".($t->stuck_notes ? " — \"{$t->stuck_notes}\"" : '');
            }
        }

        return implode("\n", $lines);
    }

    private function handleWhoIsLate(?Event $event, ?Division $division, string $contextLabel): string
    {
        $nowWita = Carbon::now('Asia/Makassar');
        $staleCutoff = Carbon::now()->subDays(2);

        $query = Task::with(['pic', 'pics', 'statusLogs'])
            ->where('is_archived', false)
            ->where('status', '!=', 'approved');

        if ($event) {
            $query->where('event_id', $event->id);
        } elseif ($division) {
            $query->where('division_id', $division->id);
        }

        $tasks = $query->orderBy('deadline', 'asc')->get();

        $overdueList = [];
        $staleList = [];

        foreach ($tasks as $task) {
            $picMentions = WhatsappMessageTemplates::formatPicMentions($task);

            if ($task->deadline && $task->deadline->lt(now())) {
                $daysLate = max(1, (int) $task->deadline->copy()->timezone('Asia/Makassar')->startOfDay()->diffInDays($nowWita->copy()->startOfDay()));
                $overdueList[] = "• *#{$task->id}* {$task->name} — {$picMentions} (Terlambat {$daysLate} hari)";
                continue;
            }

            $lastActivity = $task->statusLogs->first()?->created_at ?? $task->updated_at;
            if ($lastActivity && $lastActivity->lt($staleCutoff)) {
                $staleDays = (int) $lastActivity->diffInDays(now());
                $staleList[] = "• *#{$task->id}* {$task->name} — {$picMentions} (Tanpa update {$staleDays} hari)";
            }
        }

        if (empty($overdueList) && empty($staleList)) {
            return "⏰ *Daftar Terlambat — {$contextLabel}*\n\nAman! Tidak ada tugas overdue maupun tugas yang tidak di-update lebih dari 2 hari.";
        }

        $lines = [
            "⏰ *Daftar Terlambat & Stale (>2 Hari) — {$contextLabel}*",
            '',
        ];

        if (! empty($overdueList)) {
            $lines[] = '*Melewati Tenggat (Overdue):*';
            foreach (array_slice($overdueList, 0, 10) as $row) {
                $lines[] = $row;
            }
            $lines[] = '';
        }

        if (! empty($staleList)) {
            $lines[] = '*Tanpa Update > 2 Hari:*';
            foreach (array_slice($staleList, 0, 10) as $row) {
                $lines[] = $row;
            }
        }

        return implode("\n", $lines);
    }

    private function handleApproveTask(
        User $sender,
        string $argument,
        ?int $quotedTaskId,
        bool $quotedAmbiguous,
        array $quotedCandidates,
        ?Event $event,
        ?Division $division,
        bool $dryRun = false
    ): array {
        $resolved = $this->resolveTaskTarget($sender, $argument, $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division);
        if (! $resolved['found']) {
            return $this->deniedResult('approve', $event, $division, ['type' => 'scope', 'label' => 'Scope'], $resolved['reply']);
        }

        /** @var Task $task */
        $task = $resolved['task'];
        if (! app(TaskPolicy::class)->review($sender, $task)) {
            return $this->deniedResult(
                'approve',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Akses Approve Ditolak*\n\nKamu bukan koordinator yang berwenang menyetujui tugas *#{$task->id}*."
            );
        }

        if ($task->status !== 'menunggu_approval') {
            return $this->deniedResult(
                'approve',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Tidak Dapat Approve #{$task->id}*\n\nTugas *{$task->name}* saat ini berstatus `{$task->status}` (harus berstatus `menunggu_approval` untuk disetujui)."
            );
        }

        $oldStatus = $task->status;

        if ($dryRun) {
            return [
                'command' => 'approve',
                'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
                'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
                'event' => $event ?? $task->event,
                'division' => $division ?? $task->division,
                'task' => $task,
                'mutation_preview' => [
                    'table' => 'tasks',
                    'task_id' => $task->id,
                    'from_status' => $oldStatus,
                    'to_status' => 'approved',
                ],
                'reply' => "✅ *Hasil Tugas #{$task->id} — [SIMULASI DRY-RUN Approve]*\n\nPratinjau persetujuan (DB tidak diubah):\nTugas: *{$task->name}*\nStatus: `{$oldStatus}` -> `approved`",
            ];
        }

        DB::transaction(function () use ($task, $sender, $oldStatus) {
            $task->update([
                'status' => 'approved',
                'approval_status' => 'approved',
                'approved_by' => $sender->id,
                'approved_at' => Carbon::now('Asia/Makassar'),
                'revision_notes' => null,
            ]);

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $oldStatus,
                'to_status' => 'approved',
                'changed_by' => $sender->id,
                'source' => 'whatsapp',
                'note' => "Tugas disetujui (Approved) oleh {$sender->name} (via WhatsApp Bot)",
            ]);

            if (! empty($task->result_design_url)) {
                DesignReference::firstOrCreate(
                    [
                        'ormawa_id' => $task->ormawa_id,
                        'title' => $task->name,
                        'drive_url' => $task->result_design_url,
                    ],
                    [
                        'division_id' => $task->division_id,
                        'year' => Carbon::now('Asia/Makassar')->year,
                        'event_name' => $task->event?->name,
                        'division_name' => $task->division?->name,
                        'design_type' => $task->subcategory ?: ($task->category ?: 'desain'),
                        'category' => $task->category ?: 'Desain Grafis & Publikasi',
                        'subcategory' => $task->subcategory,
                        'description' => $task->description ?: 'Arsip otomatis hasil tugas yang disetujui via WhatsApp Bot.',
                    ]
                );
            }
        });

        $pct = null;
        if ($task->event) {
            $pct = $task->event->recalculateProgress();
        }

        $picMentions = WhatsappMessageTemplates::formatPicMentions($task);

        return [
            'command' => 'approve',
            'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
            'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
            'event' => $event ?? $task->event,
            'division' => $division ?? $task->division,
            'task' => $task->fresh(),
            'reply' => "✅ *Hasil Tugas #{$task->id} Disetujui*\n\nMantap {$picMentions}! Tugas *{$task->name}* telah berstatus `approved` oleh *{$sender->name}*."
                .($pct !== null ? "\nProgres Acara saat ini: *{$pct}%*." : ''),
        ];
    }

    private function handleReviseTask(
        User $sender,
        string $argument,
        ?int $quotedTaskId,
        bool $quotedAmbiguous,
        array $quotedCandidates,
        ?Event $event,
        ?Division $division,
        bool $dryRun = false
    ): array {
        $split = $this->splitTaskRefAndRemainder($argument, $quotedTaskId, $quotedAmbiguous);
        $resolved = $this->resolveTaskTarget($sender, $split['ref'], $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division);
        if (! $resolved['found']) {
            return $this->deniedResult('revisi', $event, $division, ['type' => 'scope', 'label' => 'Scope'], $resolved['reply']);
        }

        /** @var Task $task */
        $task = $resolved['task'];
        if (! app(TaskPolicy::class)->review($sender, $task)) {
            return $this->deniedResult(
                'revisi',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Akses Revisi Ditolak*\n\nKamu bukan koordinator yang berwenang meminta revisi pada tugas *#{$task->id}*."
            );
        }

        $notes = trim($split['remainder']);
        if ($notes === '') {
            return $this->deniedResult(
                'revisi',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Catatan Revisi Wajib Diisi*\n\nContoh: `!bk revisi #{$task->id} besarkan ukuran logo ormawa di kanan atas`."
            );
        }

        $oldStatus = $task->status;

        if ($dryRun) {
            return [
                'command' => 'revisi',
                'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
                'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
                'event' => $event ?? $task->event,
                'division' => $division ?? $task->division,
                'task' => $task,
                'mutation_preview' => [
                    'table' => 'tasks',
                    'task_id' => $task->id,
                    'from_status' => $oldStatus,
                    'to_status' => 'perlu_revisi',
                    'revision_notes' => $notes,
                ],
                'reply' => "⚠️ *Tugas #{$task->id} — [SIMULASI DRY-RUN Revisi]*\n\nPratinjau revisi (DB tidak diubah):\nTugas: *{$task->name}*\nStatus: `{$oldStatus}` -> `perlu_revisi`\n📝 Catatan: \"{$notes}\"",
            ];
        }

        DB::transaction(function () use ($task, $sender, $oldStatus, $notes) {
            $task->update([
                'status' => 'perlu_revisi',
                'approval_status' => 'need_revision',
                'revision_notes' => $notes,
            ]);

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $oldStatus,
                'to_status' => 'perlu_revisi',
                'changed_by' => $sender->id,
                'source' => 'whatsapp',
                'note' => "Catatan revisi: {$notes} (via WhatsApp Bot)",
            ]);
        });

        if ($task->event) {
            $task->event->recalculateProgress();
        }

        $picMentions = WhatsappMessageTemplates::formatPicMentions($task);

        return [
            'command' => 'revisi',
            'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
            'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
            'event' => $event ?? $task->event,
            'division' => $division ?? $task->division,
            'task' => $task->fresh(),
            'reply' => "⚠️ *Tugas #{$task->id} Perlu Revisi*\n\nHalo {$picMentions}, tugas *{$task->name}* dikembalikan ke status `perlu_revisi` oleh *{$sender->name}*.\n📝 Catatan: \"{$notes}\"",
        ];
    }

    private function handleReassignTask(
        User $sender,
        string $argument,
        ?int $quotedTaskId,
        bool $quotedAmbiguous,
        array $quotedCandidates,
        ?Event $event,
        ?Division $division,
        bool $dryRun = false
    ): array {
        $split = $this->splitTaskRefAndRemainder($argument, $quotedTaskId, $quotedAmbiguous);
        $resolved = $this->resolveTaskTarget($sender, $split['ref'], $quotedTaskId, $quotedAmbiguous, $quotedCandidates, $event, $division);
        if (! $resolved['found']) {
            return $this->deniedResult('oper', $event, $division, ['type' => 'scope', 'label' => 'Scope'], $resolved['reply']);
        }

        /** @var Task $task */
        $task = $resolved['task'];
        if (! app(TaskPolicy::class)->manageTask($sender, $task)) {
            return $this->deniedResult(
                'oper',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Akses Oper Ditolak*\n\nKamu tidak berwenang memindahkan PIC tugas *#{$task->id}*."
            );
        }

        $mentionRaw = ltrim(trim($split['remainder']), '@');
        if ($mentionRaw === '') {
            return $this->deniedResult(
                'oper',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Target PIC Baru Diperlukan*\n\nContoh: `!bk oper #{$task->id} @62812xxx` atau `!bk oper #{$task->id} @Budi`."
            );
        }

        $targetUser = $this->resolveUserInEventOrDivision($mentionRaw, $task->event ?? $event, $task->division ?? $division);
        if (! $targetUser) {
            return $this->deniedResult(
                'oper',
                $event,
                $division,
                ['type' => 'scope', 'label' => 'Scope'],
                "⚠️ *Panitia Tidak Ditemukan*\n\nTidak menemukan anggota aktif yang cocok dengan \"{$mentionRaw}\" pada acara/divisi ini."
            );
        }

        $oldPicName = $task->pic?->name ?? 'Belum ditugaskan';

        if ($dryRun) {
            return [
                'command' => 'oper',
                'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
                'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
                'event' => $event ?? $task->event,
                'division' => $division ?? $task->division,
                'task' => $task,
                'mutation_preview' => [
                    'table' => 'tasks & task_pics',
                    'task_id' => $task->id,
                    'from_pic' => $oldPicName,
                    'to_pic_id' => $targetUser->id,
                    'to_pic_name' => $targetUser->name,
                ],
                'reply' => "🔁 *Oper Tugas #{$task->id} — [SIMULASI DRY-RUN]*\n\nPratinjau pemindahan PIC (DB tidak diubah):\nTugas: *{$task->name}*\nPIC: *{$oldPicName}* -> *{$targetUser->name}*",
            ];
        }

        DB::transaction(function () use ($task, $targetUser, $sender, $oldPicName) {
            $numQuery = Task::where('pic_id', $targetUser->id)->where('id', '!=', $task->id);
            if ($task->type === 'acara' && $task->event_id) {
                $numQuery->where('event_id', $task->event_id);
            } elseif ($task->division_id) {
                $numQuery->where('division_id', $task->division_id);
            }
            $nextNumber = ((int) $numQuery->max('pic_task_number')) + 1;

            $task->update([
                'pic_id' => $targetUser->id,
                'pic_task_number' => $nextNumber,
            ]);

            $task->pics()->sync([$targetUser->id => ['is_primary' => true]]);

            TaskStatusLog::create([
                'task_id' => $task->id,
                'from_status' => $task->status,
                'to_status' => $task->status,
                'changed_by' => $sender->id,
                'source' => 'whatsapp',
                'note' => "Oper tugas: PIC {$oldPicName} -> {$targetUser->name} oleh {$sender->name} (via WhatsApp Bot)",
            ]);
        });

        $newMention = WhatsappMessageTemplates::formatUserMention($targetUser);

        return [
            'command' => 'oper',
            'context_type' => $event ? 'event' : ($division ? 'division' : 'sandbox'),
            'context_name' => $event?->name ?? ($division?->name ?? 'Sandbox'),
            'event' => $event ?? $task->event,
            'division' => $division ?? $task->division,
            'task' => $task->fresh(),
            'reply' => "🔁 *Oper Tugas #{$task->id} Berhasil*\n\nTugas *{$task->name}* dipindahkan dari *{$oldPicName}* ke {$newMention}.\nLink workspace diperbarui otomatis.",
        ];
    }

    private function resolveUserInEventOrDivision(string $query, ?Event $event, ?Division $division): ?User
    {
        $digits = $this->normalizePhoneDigits($query);
        if ($digits) {
            $identity = $this->resolveUserByPhoneDetailed($digits);
            if ($identity['status'] === 'matched' && $identity['user']) {
                return $identity['user'];
            }
        }

        $candidates = collect();
        if ($event) {
            $candidates = $candidates->merge($event->members()->where('is_active', true)->get());
        }
        if ($division) {
            $candidates = $candidates->merge($division->members()->where('is_active', true)->get());
            $candidates = $candidates->merge(User::where('division_id', $division->id)->where('is_active', true)->get());
        }
        if ($candidates->isEmpty()) {
            $candidates = User::where('is_active', true)->get();
        }

        $needle = mb_strtolower(trim($query));

        return $candidates->unique('id')->first(function (User $u) use ($needle) {
            $nameLower = mb_strtolower($u->name);

            return $nameLower === $needle || str_contains($nameLower, $needle);
        });
    }

    private function handleCheckGroup(string $groupId, ?Event $event, ?Division $division, bool $isLeader): string
    {
        $lines = [
            '📌 *Grup WhatsApp Ini*',
            "• Group ID: `{$groupId}`",
        ];

        if ($event) {
            $lines[] = "• Terhubung ke Acara: *{$event->name}* (`".Str::slug($event->name).'`)';
            $lines[] = "• Status Acara: `{$event->status}` ({$event->progress_percentage}%)";
        } elseif ($division) {
            $lines[] = "• Terhubung ke Divisi: *{$division->name}*";
        } else {
            $lines[] = '• Status Koneksi: Belum terhubung ke Acara atau Divisi mana pun.';
            if ($isLeader) {
                $events = Event::whereIn('status', ['persiapan', 'berlangsung'])->orderBy('event_date', 'asc')->limit(6)->get();
                if ($events->isNotEmpty()) {
                    $lines[] = '';
                    $lines[] = '*Acara Aktif (salin slug untuk `!bk hubungkan grup <slug>`):*';
                    foreach ($events as $ev) {
                        $lines[] = '• `'.Str::slug($ev->name)."` — {$ev->name}";
                    }
                }
            }
        }

        return implode("\n", $lines);
    }

    private function handleBindGroup(User $sender, string $groupId, string $slugArg, bool $isLeader, bool $dryRun = false): array
    {
        if (! $isLeader) {
            return $this->deniedResult('hubungkan_grup', null, null, ['type' => 'unbound', 'label' => 'Grup'], $this->leaderOnlyMessage('hubungkan grup'));
        }

        $cleanArg = trim($slugArg);
        if ($cleanArg === '') {
            return $this->deniedResult(
                'hubungkan_grup',
                null,
                null,
                ['type' => 'unbound', 'label' => 'Grup'],
                "⚠️ *Slug Acara Diperlukan*\n\nContoh: `!bk hubungkan grup forkom-goes-to-school`.\nKetik `!bk cek grup` untuk melihat daftar slug acara aktif."
            );
        }

        $targetSlug = Str::slug($cleanArg);
        $events = Event::all();
        $matched = $events->first(function (Event $ev) use ($cleanArg, $targetSlug) {
            return (string) $ev->id === $cleanArg
                || Str::slug($ev->name) === $targetSlug
                || strcasecmp($ev->name, $cleanArg) === 0;
        });

        if (! $matched) {
            $matched = $events->first(fn (Event $ev) => str_contains(Str::slug($ev->name), $targetSlug));
        }

        if (! $matched) {
            return $this->deniedResult(
                'hubungkan_grup',
                null,
                null,
                ['type' => 'unbound', 'label' => 'Grup'],
                "⚠️ *Acara Tidak Ditemukan*\n\nTidak ditemukan acara dengan slug/nama \"{$cleanArg}\". Ketik `!bk cek grup` untuk melihat slug acara tersedia."
            );
        }

        // Keamanan RBAC: cegah pembajakan event lain yang bukan hak kelola pengirim
        if (! app(EventPolicy::class)->update($sender, $matched)) {
            return $this->deniedResult(
                'hubungkan_grup',
                $matched,
                null,
                ['type' => 'event', 'label' => $matched->name],
                "⚠️ *Akses Ditolak*\n\nKamu tidak memiliki izin mengelola acara *{$matched->name}*."
            );
        }

        if ($dryRun) {
            return [
                'command' => 'hubungkan_grup',
                'context_type' => 'event',
                'context_name' => $matched->name,
                'event' => $matched,
                'division' => $matched->division,
                'task' => null,
                'mutation_preview' => [
                    'table' => 'events',
                    'event_id' => $matched->id,
                    'event_name' => $matched->name,
                    'whatsapp_group_id' => $groupId,
                ],
                'reply' => "📌 *Grup Berhasil Dihubungkan — [SIMULASI DRY-RUN]*\n\nPratinjau binding grup (DB tidak diubah):\nGrup `{$groupId}` -> Acara *{$matched->name}* (`".Str::slug($matched->name).'` ).',
            ];
        }

        $matched->update([
            'whatsapp_group_id' => $groupId,
            'whatsapp_group_name' => $matched->whatsapp_group_name ?: "Grup {$matched->name}",
        ]);

        return [
            'command' => 'hubungkan_grup',
            'context_type' => 'event',
            'context_name' => $matched->name,
            'event' => $matched,
            'division' => $matched->division,
            'task' => null,
            'reply' => "📌 *Grup Berhasil Dihubungkan*\n\nGrup `{$groupId}` kini terikat ke Acara *{$matched->name}* (`".Str::slug($matched->name)."`).\nDiubah oleh: {$sender->name}.",
        ];
    }

    private function deliverWebhookReply(
        string $chatId,
        string $replyText,
        array $config,
        ?Event $event = null,
        ?Division $division = null,
        ?Task $task = null
    ): array {
        try {
            return $this->gatewayService->sendMessage($chatId, $replyText, [
                'type' => 'bot_reply',
                'milestone' => 'webhook_bot',
                'event_id' => $event?->id ?? $task?->event_id,
                'division_id' => $division?->id ?? $task?->division_id,
                'task_id' => $task?->id,
                'environment' => $config['mode'] ?? 'sandbox',
                'context_label' => $event?->name ?? ($division?->name ?? 'Bot WhatsApp 2-Arah'),
            ]);
        } catch (\Throwable $e) {
            Log::error('WhatsappBotService deliverWebhookReply error: '.$e->getMessage());

            return [
                'success' => false,
                'status' => 'failed',
                'error' => $e->getMessage(),
                'message' => $replyText,
            ];
        }
    }

    private function leaderOnlyMessage(string $commandName): string
    {
        return "⚠️ *Perintah Khusus Leader/Koordinator*\n\nPerintah `{$commandName}` hanya dapat dijalankan oleh Ketua Panitia, Sekretaris, Bendahara, Koordinator Sie/Divisi, atau Super Admin.";
    }

    private function deniedResult(
        string $command,
        ?Event $event,
        ?Division $division,
        array $context,
        string $reply
    ): array {
        return [
            'command' => $command,
            'context_type' => $context['type'] ?? 'scope',
            'context_name' => $context['label'] ?? 'Scope',
            'event' => $event,
            'division' => $division,
            'task' => null,
            'reply' => $reply,
        ];
    }
}
