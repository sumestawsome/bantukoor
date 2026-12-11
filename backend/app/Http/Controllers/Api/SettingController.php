<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\SystemSetting;
use App\Models\WhatsappLog;
use App\Services\AI\AiHealthCheckService;
use App\Services\AI\AiProviderManager;
use App\Services\TaskReminderService;
use App\Services\WhatsappBotService;
use App\Services\WhatsappGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends BaseController
{
    public function __construct(
        protected WhatsappGatewayService $gatewayService,
        protected TaskReminderService $reminderService,
        protected WhatsappBotService $botService,
        protected AiHealthCheckService $aiHealthService,
        protected AiProviderManager $aiProviderManager
    ) {}

    private function canManageSettings(mixed $user): bool
    {
        return $user !== null
            && in_array($user->global_role, ['super_admin', 'koordinator_divisi'], true);
    }

    /**
     * Ambil pengaturan WhatsApp Gateway, reminder engine, dan status grup tiap acara.
     */
    public function getWhatsappSettings(Request $request): JsonResponse
    {
        $config = $this->gatewayService->getConfig();

        $token = $config['token'];
        $hasToken = ! empty($token);
        $tokenMasked = $hasToken
            ? (strlen($token) > 8 ? substr($token, 0, 4).'••••'.substr($token, -4) : '••••••••')
            : null;

        $gowaPass = $config['gowa_pass'];
        $hasGowaPass = ! empty($gowaPass);
        $gowaPassMasked = $hasGowaPass ? '••••••••' : null;

        $greenToken = $config['green_api_token_instance'];
        $hasGreenToken = ! empty($greenToken);
        $greenTokenMasked = $hasGreenToken
            ? (strlen($greenToken) > 8 ? substr($greenToken, 0, 4).'••••'.substr($greenToken, -4) : '••••••••')
            : null;

        $defaultCron = app()->environment('production') ? '' : 'bantukoor-cron-2026';
        $defaultWebhook = app()->environment('production') ? '' : 'bantukoor-webhook-2026';
        $cronSecret = SystemSetting::getString('cron_secret_token', (string) config('services.cron.secret_token', $defaultCron));
        $cronUrl = $cronSecret !== '' ? url('/api/cron/reminders?token='.urlencode($cronSecret)) : '';
        $webhookSecret = trim((string) ($config['webhook_secret'] ?? $defaultWebhook));
        $webhookUrl = $webhookSecret !== '' ? url('/api/webhooks/whatsapp/green-api?secret='.urlencode($webhookSecret)) : '';

        $groqKey = trim((string) ($config['groq_api_key'] ?? ''));
        $hasGroqKey = $groqKey !== '';
        $groqKeyMasked = $hasGroqKey
            ? (strlen($groqKey) > 8 ? substr($groqKey, 0, 5).'••••'.substr($groqKey, -4) : '••••••••')
            : null;
        $groqModel = trim((string) ($config['groq_model'] ?? 'openai/gpt-oss-120b'));

        $geminiKey = trim((string) ($config['gemini_api_key'] ?? ''));
        $hasGeminiKey = $geminiKey !== '';
        $geminiKeyMasked = $hasGeminiKey
            ? (strlen($geminiKey) > 8 ? substr($geminiKey, 0, 5).'••••'.substr($geminiKey, -4) : '••••••••')
            : null;
        $geminiModel = trim((string) ($config['gemini_model'] ?? 'gemini-3.5-flash-lite'));

        $canManage = $this->canManageSettings($request->user());
        $isSuperAdmin = $request->user()?->global_role === 'super_admin';
        $aiOverview = $isSuperAdmin ? $this->aiProviderManager->getOverview() : null;

        $events = Event::select([
            'id',
            'name',
            'status',
            'event_date',
            'whatsapp_group_id',
            'whatsapp_group_name',
            'progress_percentage',
        ])->orderBy('event_date', 'asc')->get();

        return $this->success([
            'provider' => $config['provider'],
            'env_mode' => $config['mode'],

            // GOWA VPS REST API
            'gowa_base_url' => $config['gowa_base_url'],
            'gowa_basic_user' => $config['gowa_user'],
            'gowa_basic_pass_masked' => $gowaPassMasked,
            'has_gowa_pass' => $hasGowaPass,
            'gowa_device_id' => $config['gowa_device_id'],

            // Green-API
            'green_api_url' => $config['green_api_url'],
            'green_api_media_url' => $config['green_api_media_url'],
            'green_api_id_instance' => $config['green_api_id_instance'],
            'green_api_token_instance_masked' => $greenTokenMasked,
            'has_green_api_token' => $hasGreenToken,

            // Fonnte API
            'fonnte_token_masked' => $tokenMasked,
            'has_fonnte_token' => $hasToken,

            // Grup & Reminder
            'sandbox_group_id' => $config['sandbox_group_id'] ?: WhatsappGatewayService::STRICT_TEST_GROUP_ID,
            'division_group_id' => $config['division_group_id'],
            'reminder_enabled' => $config['reminder_enabled'],
            'reminder_hour' => $config['reminder_hour'],
            'strict_allowlist_enabled' => $config['strict_allowlist_enabled'],
            'allowed_targets' => $config['allowed_targets_raw'] ?: WhatsappGatewayService::STRICT_TEST_GROUP_ID,
            'cron_secret_token' => $isSuperAdmin ? $cronSecret : null,
            'cron_url' => $isSuperAdmin ? $cronUrl : null,
            'wa_webhook_secret' => $isSuperAdmin ? $webhookSecret : null,
            'webhook_url' => $isSuperAdmin ? $webhookUrl : null,
            'groq_api_key_masked' => $isSuperAdmin ? $groqKeyMasked : null,
            'has_groq_api_key' => $isSuperAdmin ? $hasGroqKey : false,
            'groq_model' => $groqModel,
            'groq_enabled' => (bool) ($config['groq_enabled'] ?? true),
            'gemini_api_key_masked' => $isSuperAdmin ? $geminiKeyMasked : null,
            'has_gemini_api_key' => $isSuperAdmin ? $hasGeminiKey : false,
            'gemini_model' => $geminiModel,
            'gemini_enabled' => (bool) ($config['gemini_enabled'] ?? true),
            'ai_health_check_interval_minutes' => $this->aiHealthService->getHealthCheckIntervalMinutes(),
            'ai_overview' => $aiOverview,
            'is_super_admin' => $isSuperAdmin,
            'events' => $events,
        ], 'Pengaturan WhatsApp Gateway berhasil diambil');
    }

    /**
     * Simpan pengaturan WhatsApp Gateway & Reminder Engine.
     */
    public function updateWhatsappSettings(Request $request): JsonResponse
    {
        if (! $this->canManageSettings($request->user())) {
            return $this->error('Hanya super admin atau koordinator divisi yang dapat mengubah pengaturan sistem', 403);
        }

        $validated = $request->validate([
            'provider' => 'nullable|in:green_api,gowa,fonnte,simulation',
            'env_mode' => 'nullable|in:sandbox,production',
            'gowa_base_url' => 'nullable|string|max:255',
            'gowa_basic_user' => 'nullable|string|max:100',
            'gowa_basic_pass' => 'nullable|string|max:100',
            'gowa_device_id' => 'nullable|string|max:100',
            'green_api_url' => 'nullable|string|max:255',
            'green_api_media_url' => 'nullable|string|max:255',
            'green_api_id_instance' => 'nullable|string|max:100',
            'green_api_token_instance' => 'nullable|string|max:150',
            'cron_secret_token' => 'nullable|string|max:100',
            'wa_webhook_secret' => 'nullable|string|max:120',
            'groq_api_key' => 'nullable|string|max:255',
            'groq_model' => 'nullable|string|max:120',
            'groq_enabled' => 'nullable|boolean',
            'gemini_api_key' => 'nullable|string|max:255',
            'gemini_model' => 'nullable|string|max:120',
            'gemini_enabled' => 'nullable|boolean',
            'ai_health_check_interval_minutes' => 'nullable|integer|min:5|max:1440',
            'fonnte_token' => 'nullable|string|max:100',
            'sandbox_group_id' => 'nullable|string|max:100',
            'division_group_id' => 'nullable|string|max:100',
            'reminder_enabled' => 'nullable|boolean',
            'reminder_hour' => 'nullable|string|max:10',
            'strict_allowlist_enabled' => 'nullable|boolean',
            'allowed_targets' => 'nullable|string|max:500',
        ]);

        if (array_key_exists('provider', $validated)) {
            SystemSetting::set('wa_gateway_provider', $validated['provider']);
        }

        if (array_key_exists('env_mode', $validated)) {
            SystemSetting::set('wa_env_mode', $validated['env_mode']);
        }

        // GOWA VPS Settings
        if (array_key_exists('gowa_base_url', $validated)) {
            SystemSetting::set('gowa_base_url', trim((string) $validated['gowa_base_url']));
        }

        if (array_key_exists('gowa_basic_user', $validated)) {
            SystemSetting::set('gowa_basic_user', trim((string) $validated['gowa_basic_user']));
        }

        if (array_key_exists('gowa_basic_pass', $validated) && ! empty($validated['gowa_basic_pass'])) {
            SystemSetting::setSecret('gowa_basic_pass', trim((string) $validated['gowa_basic_pass']));
        }

        if (array_key_exists('gowa_device_id', $validated)) {
            SystemSetting::set('gowa_device_id', trim((string) $validated['gowa_device_id']));
        }

        // Green-API Settings
        if (array_key_exists('green_api_url', $validated)) {
            SystemSetting::set('green_api_url', trim((string) $validated['green_api_url']));
        }

        if (array_key_exists('green_api_media_url', $validated)) {
            SystemSetting::set('green_api_media_url', trim((string) $validated['green_api_media_url']));
        }

        if (array_key_exists('green_api_id_instance', $validated)) {
            $cleanedIdInstance = preg_replace('/^waInstance/i', '', trim((string) $validated['green_api_id_instance'])) ?? '';
            if ($cleanedIdInstance !== '') {
                SystemSetting::set('green_api_id_instance', $cleanedIdInstance);
            }
        }

        if (array_key_exists('green_api_token_instance', $validated) && ! empty($validated['green_api_token_instance'])) {
            SystemSetting::setSecret('green_api_token_instance', trim((string) $validated['green_api_token_instance']));
        }

        // Cron Secret Token & Webhook Secret (eksklusif super_admin)
        if ($request->user()?->global_role === 'super_admin') {
            if (array_key_exists('cron_secret_token', $validated) && ! empty($validated['cron_secret_token'])) {
                SystemSetting::set('cron_secret_token', trim((string) $validated['cron_secret_token']));
            }

            if (array_key_exists('wa_webhook_secret', $validated) && ! empty(trim((string) $validated['wa_webhook_secret']))) {
                SystemSetting::set('wa_webhook_secret', trim((string) $validated['wa_webhook_secret']));
            }
        }

        if ($request->user()?->global_role === 'super_admin') {
            $groqChanged = false;
            $geminiChanged = false;

            if (array_key_exists('groq_api_key', $validated) && ! empty(trim((string) $validated['groq_api_key']))) {
                SystemSetting::setSecret('groq_api_key', trim((string) $validated['groq_api_key']));
                $groqChanged = true;
            }
            if (array_key_exists('groq_model', $validated)) {
                $cleanedModel = trim((string) $validated['groq_model']);
                $nextModel = $cleanedModel !== '' ? $cleanedModel : 'openai/gpt-oss-120b';
                if ($nextModel !== SystemSetting::getString('groq_model', '')) {
                    $groqChanged = true;
                }
                SystemSetting::set('groq_model', $nextModel);
            }
            if (array_key_exists('groq_enabled', $validated)) {
                SystemSetting::set('groq_enabled', $validated['groq_enabled'] ? '1' : '0');
                $groqChanged = true;
            }

            if (array_key_exists('gemini_api_key', $validated) && ! empty(trim((string) $validated['gemini_api_key']))) {
                SystemSetting::setSecret('gemini_api_key', trim((string) $validated['gemini_api_key']));
                $geminiChanged = true;
            }
            if (array_key_exists('gemini_model', $validated)) {
                $cleanedGemini = trim((string) $validated['gemini_model']);
                $nextGeminiModel = $cleanedGemini !== '' ? $cleanedGemini : 'gemini-3.5-flash-lite';
                if ($nextGeminiModel !== SystemSetting::getString('gemini_model', '')) {
                    $geminiChanged = true;
                }
                SystemSetting::set('gemini_model', $nextGeminiModel);
            }
            if (array_key_exists('gemini_enabled', $validated)) {
                SystemSetting::set('gemini_enabled', $validated['gemini_enabled'] ? '1' : '0');
                $geminiChanged = true;
            }

            if (array_key_exists('ai_health_check_interval_minutes', $validated) && $validated['ai_health_check_interval_minutes'] !== null) {
                SystemSetting::set('ai_health_check_interval_minutes', (string) $validated['ai_health_check_interval_minutes']);
            }

            if ($groqChanged) {
                $this->aiHealthService->invalidateProvider('groq');
            }
            if ($geminiChanged) {
                $this->aiHealthService->invalidateProvider('gemini');
            }
        }

        // Fonnte Settings
        if (array_key_exists('fonnte_token', $validated) && ! empty($validated['fonnte_token'])) {
            SystemSetting::setSecret('fonnte_api_token', trim($validated['fonnte_token']));
        }

        // Group IDs & Schedule
        if (array_key_exists('sandbox_group_id', $validated)) {
            $cleanedSandbox = trim((string) $validated['sandbox_group_id']);
            SystemSetting::set(
                'wa_sandbox_group_id',
                $cleanedSandbox !== '' ? $cleanedSandbox : WhatsappGatewayService::STRICT_TEST_GROUP_ID
            );
        }

        if (array_key_exists('division_group_id', $validated)) {
            SystemSetting::set('wa_division_group_id', trim((string) $validated['division_group_id']));
        }

        if (array_key_exists('reminder_enabled', $validated)) {
            SystemSetting::set('wa_reminder_enabled', $validated['reminder_enabled'] ? '1' : '0');
        }

        if (array_key_exists('reminder_hour', $validated)) {
            SystemSetting::set('wa_reminder_hour', trim((string) $validated['reminder_hour']));
        }

        if (array_key_exists('strict_allowlist_enabled', $validated)) {
            SystemSetting::set('wa_strict_allowlist_enabled', $validated['strict_allowlist_enabled'] ? '1' : '0');
        }

        if (array_key_exists('allowed_targets', $validated)) {
            $cleanedTargets = trim((string) $validated['allowed_targets']);
            SystemSetting::set('wa_allowed_targets', $cleanedTargets ?: \App\Services\WhatsappGatewayService::STRICT_TEST_GROUP_ID);
        }

        return $this->getWhatsappSettings($request);
    }

    /**
     * Uji kirim pesan cepat ke target pilihan via WhatsApp Gateway.
     */
    public function testSend(Request $request): JsonResponse
    {
        if (! $this->canManageSettings($request->user())) {
            return $this->error('Hanya super admin atau koordinator divisi yang dapat melakukan uji kirim WhatsApp.', 403);
        }
        $validated = $request->validate([
            'target_type' => 'required|in:sandbox,division,custom',
            'custom_target' => 'nullable|required_if:target_type,custom|string|max:100',
            'message' => 'nullable|string|max:1000',
        ]);

        $config = $this->gatewayService->getConfig();
        $target = match ($validated['target_type']) {
            'sandbox' => $config['sandbox_group_id'],
            'division' => $config['division_group_id'],
            'custom' => trim((string) $validated['custom_target']),
        };

        if (empty($target)) {
            return $this->error('Target ID WhatsApp belum diisi atau kosong', 422);
        }

        $defaultMessage = "🔔 *UJI COBA WHATSAPP GATEWAY - BANTUKOOR*\n\n"
            ."Halo! Pesan ini adalah uji coba koneksi gateway WhatsApp dari portal BantuKoor.\n"
            ."Provider Aktif: ".strtoupper($config['provider'])."\n"
            ."Waktu kirim: ".now('Asia/Makassar')->translatedFormat('l, d F Y H:i:s')." WITA\n"
            ."Status: Koneksi Berhasil! ✅";

        $message = ! empty($validated['message']) ? trim($validated['message']) : $defaultMessage;

        $result = $this->gatewayService->sendMessage($target, $message, [
            'type' => 'test_send',
            'milestone' => 'test',
            'context_label' => 'Uji Kirim ('.ucfirst($validated['target_type']).')',
        ]);

        return $this->success($result, 'Uji coba pesan selesai diproses');
    }

    /**
     * Uji kirim file/gambar ke target WhatsApp via Gateway.
     */
    public function testSendFile(Request $request): JsonResponse
    {
        if (! $this->canManageSettings($request->user())) {
            return $this->error('Hanya super admin atau koordinator divisi yang dapat melakukan uji kirim berkas WhatsApp.', 403);
        }
        $validated = $request->validate([
            'target_type' => 'required|in:sandbox,division,custom',
            'custom_target' => 'nullable|required_if:target_type,custom|string|max:100',
            'file' => 'required|file|max:10240', // Maks 10 MB
            'caption' => 'nullable|string|max:1000',
        ]);

        $config = $this->gatewayService->getConfig();
        $target = match ($validated['target_type']) {
            'sandbox' => $config['sandbox_group_id'],
            'division' => $config['division_group_id'],
            'custom' => trim((string) $validated['custom_target']),
        };

        if (empty($target)) {
            return $this->error('Target ID WhatsApp belum diisi atau kosong', 422);
        }

        $caption = ! empty($validated['caption'])
            ? trim($validated['caption'])
            : "📎 *UJI COBA PENGIRIMAN FILE - BANTUKOOR*\nFile lampiran berhasil dikirim via provider ".strtoupper($config['provider']).' pada '.now('Asia/Makassar')->translatedFormat('d F Y H:i:s').' WITA.';

        $result = $this->gatewayService->sendFile($target, $request->file('file'), $caption, [
            'type' => 'file_send',
            'milestone' => 'test',
            'context_label' => 'Uji Kirim Dokumen ('.ucfirst($validated['target_type']).')',
        ]);

        return $this->success($result, 'Uji coba pengiriman file selesai diproses');
    }

    /**
     * Endpoint HTTP publik untuk pemicu eksternal Cron Job (cron-job.org / curl / cPanel).
     * Terproteksi melalui query ?token= atau header X-Cron-Token.
     */
    public function handleHttpCron(Request $request): JsonResponse
    {
        $providedToken = trim((string) ($request->query('token') ?: $request->header('X-Cron-Token') ?: $request->input('token') ?: ''));
        $fallbackCron = app()->environment('production') ? '' : 'bantukoor-cron-2026';
        $expectedToken = trim((string) SystemSetting::getString('cron_secret_token', (string) (config('services.cron.secret_token') ?: $fallbackCron)));

        if ($expectedToken === '') {
            return response()->json([
                'success' => false,
                'message' => 'Service Unavailable: CRON_SECRET_TOKEN belum dikonfigurasi.',
            ], 503);
        }

        if ($providedToken === '' || ! hash_equals($expectedToken, $providedToken)) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthorized: Token Cron tidak valid atau belum disertakan.',
            ], 401);
        }

        $result = $this->reminderService->sendScheduledReminders(false);

        return response()->json([
            'success' => true,
            'message' => 'Eksekusi HTTP Cron Reminder berhasil dijalankan.',
            'timestamp' => now('Asia/Makassar')->toIso8601String(),
            'data' => $result,
        ]);
    }

    /**
     * Tarik daftar grup WhatsApp yang terhubung langsung dari VPS GOWA.
     */
    public function fetchWhatsappGroups(Request $request): JsonResponse
    {
        if (! $this->canManageSettings($request->user())) {
            return $this->error('Hanya super admin atau koordinator divisi yang dapat mengakses daftar grup WhatsApp.', 403);
        }

        $overrides = $request->validate([
            'provider' => 'nullable|in:green_api,gowa,fonnte,simulation',
            'green_api_url' => 'nullable|string|max:255',
            'green_api_id_instance' => 'nullable|string|max:100',
            'green_api_token_instance' => 'nullable|string|max:150',
            'gowa_base_url' => 'nullable|string|max:255',
            'gowa_basic_user' => 'nullable|string|max:100',
            'gowa_basic_pass' => 'nullable|string|max:100',
            'gowa_device_id' => 'nullable|string|max:100',
        ]);

        try {
            $result = $this->gatewayService->fetchGroups($overrides);
        } catch (\Throwable $e) {
            return $this->error('Gagal memuat daftar grup WhatsApp: '.$e->getMessage(), 422);
        }

        if (! ($result['success'] ?? false)) {
            return $this->error($result['message'] ?? 'Gagal mengambil daftar grup WhatsApp', 422, $result);
        }

        return $this->success($result['groups'], $result['message']);
    }

    /**
     * Jalankan reminder engine secara manual dari UI (dry run pratinjau atau kirim live sekarang).
     */
    public function runReminders(Request $request): JsonResponse
    {
        if (! $this->canManageSettings($request->user())) {
            return $this->error('Hanya super admin atau koordinator divisi yang dapat menjalankan reminder WhatsApp.', 403);
        }

        $dryRun = $request->boolean('dry_run', true);
        $result = $this->reminderService->sendScheduledReminders($dryRun);

        $msg = ! empty($result['skipped'])
            ? 'Silent skip: tidak ada tugas mendesak, eskalasi SLA, atau digest yang perlu dikirim.'
            : ($dryRun
                ? 'Pratinjau Smart Reminder & SLA berhasil dibuat'
                : 'Smart Reminder & SLA Escalation berhasil diproses ke WhatsApp');

        return $this->success($result, $msg);
    }

    /**
     * Simulasi Chat Bot WA 2-Arah (!bantukoor / Groq AI) langsung dari Pengaturan.
     */
    public function simulateWhatsappBot(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->global_role !== 'super_admin') {
            return $this->error('Hanya Super Admin yang dapat menjalankan Simulator Chat Bot WA.', 403);
        }

        $validated = $request->validate([
            'message' => 'required|string|max:2000',
            'quoted_message' => 'nullable|string|max:1000',
            'group_id' => 'nullable|string|max:120',
            'send_to_whatsapp' => 'nullable|boolean',
            'provider_mode' => 'nullable|in:auto,gemini,groq',
            'dry_run' => 'nullable|boolean',
        ]);

        $result = $this->botService->handleSimulation(
            $user,
            $validated['message'],
            $validated['quoted_message'] ?? null,
            $validated['group_id'] ?? null,
            (bool) ($validated['send_to_whatsapp'] ?? false),
            $validated['provider_mode'] ?? 'auto',
            $request->has('dry_run') ? $request->boolean('dry_run') : true
        );

        return $this->success($result, 'Simulasi Bot WhatsApp selesai diproses');
    }

    /**
     * Uji koneksi provider AI tertentu secara eksplisit (Gemini atau Groq), khusus super_admin.
     */
    public function testAiProvider(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->global_role !== 'super_admin') {
            return $this->error('Hanya Super Admin yang dapat menguji koneksi provider AI.', 403);
        }

        $validated = $request->validate([
            'provider' => 'required|in:gemini,groq',
        ]);

        $probe = $this->aiHealthService->probeProvider($validated['provider']);
        $overview = $this->aiProviderManager->getOverview();

        return $this->success([
            'probe' => $probe,
            'ai_overview' => $overview,
        ], ! empty($probe['success'])
            ? 'Koneksi '.strtoupper($validated['provider']).' berhasil ('.$probe['latency_ms'].' ms)'
            : ($probe['error'] ?? 'Pengujian koneksi gagal'));
    }

    /**
     * Jalankan Health Check manual ke seluruh provider AI, khusus super_admin.
     */
    public function checkAllAiProviders(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->global_role !== 'super_admin') {
            return $this->error('Hanya Super Admin yang dapat menjalankan AI Health Check.', 403);
        }

        $results = $this->aiHealthService->runHealthChecks(true);
        $overview = $this->aiProviderManager->getOverview();

        return $this->success([
            'results' => $results,
            'ai_overview' => $overview,
        ], 'Pemeriksaan kesehatan provider AI selesai dijalankan.');
    }

    /**
     * Hapus API key provider AI secara eksplisit, khusus super_admin.
     */
    public function deleteAiProviderKey(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! $user || $user->global_role !== 'super_admin') {
            return $this->error('Hanya Super Admin yang dapat menghapus API key AI.', 403);
        }

        $validated = $request->validate([
            'provider' => 'required|in:gemini,groq',
        ]);

        $provider = $validated['provider'];
        SystemSetting::deleteKey("{$provider}_api_key");
        $this->aiHealthService->invalidateProvider($provider);

        return $this->success([
            'provider' => $provider,
            'ai_overview' => $this->aiProviderManager->getOverview(),
        ], 'API Key '.strtoupper($provider).' pada pengaturan database berhasil dihapus.');
    }

    /**
     * Ambil 30 riwayat log pengiriman WhatsApp terbaru.
     */
    public function logs(): JsonResponse
    {
        $logs = WhatsappLog::with([
            'event:id,name',
            'division:id,name',
            'task:id,name',
        ])
            ->latest('id')
            ->take(30)
            ->get();

        return $this->success($logs, 'Riwayat log WhatsApp berhasil diambil');
    }
}
