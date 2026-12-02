<?php

namespace App\Http\Controllers\Api;

use App\Models\Event;
use App\Models\SystemSetting;
use App\Models\WhatsappLog;
use App\Services\TaskReminderService;
use App\Services\WhatsappGatewayService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingController extends BaseController
{
    public function __construct(
        protected WhatsappGatewayService $gatewayService,
        protected TaskReminderService $reminderService
    ) {}

    /**
     * Ambil pengaturan WhatsApp Gateway, reminder engine, dan status grup tiap acara.
     */
    public function getWhatsappSettings(): JsonResponse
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

        $cronSecret = SystemSetting::get('cron_secret_token', config('services.cron.secret_token', 'bantukoor-cron-2026'));
        $cronUrl = url('/api/cron/reminders?token='.urlencode((string) $cronSecret));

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
            'sandbox_group_id' => $config['sandbox_group_id'],
            'division_group_id' => $config['division_group_id'],
            'reminder_enabled' => $config['reminder_enabled'],
            'reminder_hour' => $config['reminder_hour'],
            'cron_secret_token' => $cronSecret,
            'cron_url' => $cronUrl,
            'events' => $events,
        ], 'Pengaturan WhatsApp Gateway berhasil diambil');
    }

    /**
     * Simpan pengaturan WhatsApp Gateway & Reminder Engine.
     */
    public function updateWhatsappSettings(Request $request): JsonResponse
    {
        $user = $request->user();
        if (! in_array($user->global_role, ['super_admin', 'koordinator_divisi'], true)) {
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
            'fonnte_token' => 'nullable|string|max:100',
            'sandbox_group_id' => 'nullable|string|max:100',
            'division_group_id' => 'nullable|string|max:100',
            'reminder_enabled' => 'nullable|boolean',
            'reminder_hour' => 'nullable|string|max:10',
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
            SystemSetting::set('gowa_basic_pass', trim((string) $validated['gowa_basic_pass']));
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
            SystemSetting::set('green_api_id_instance', trim((string) $validated['green_api_id_instance']));
        }

        if (array_key_exists('green_api_token_instance', $validated) && ! empty($validated['green_api_token_instance'])) {
            SystemSetting::set('green_api_token_instance', trim((string) $validated['green_api_token_instance']));
        }

        // Cron Secret Token
        if (array_key_exists('cron_secret_token', $validated) && ! empty($validated['cron_secret_token'])) {
            SystemSetting::set('cron_secret_token', trim((string) $validated['cron_secret_token']));
        }

        // Fonnte Settings
        if (array_key_exists('fonnte_token', $validated) && ! empty($validated['fonnte_token'])) {
            SystemSetting::set('fonnte_api_token', trim($validated['fonnte_token']));
        }

        // Group IDs & Schedule
        if (array_key_exists('sandbox_group_id', $validated)) {
            SystemSetting::set('wa_sandbox_group_id', trim((string) $validated['sandbox_group_id']));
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

        return $this->getWhatsappSettings();
    }

    /**
     * Uji kirim pesan cepat ke target pilihan via WhatsApp Gateway.
     */
    public function testSend(Request $request): JsonResponse
    {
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
        $providedToken = $request->query('token') ?: $request->header('X-Cron-Token') ?: $request->input('token');
        $expectedToken = SystemSetting::get('cron_secret_token', config('services.cron.secret_token', 'bantukoor-cron-2026'));

        if (empty($providedToken) || ! hash_equals((string) $expectedToken, (string) $providedToken)) {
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
    public function fetchWhatsappGroups(): JsonResponse
    {
        $result = $this->gatewayService->fetchGroups();
        if (! $result['success']) {
            return $this->error($result['message'] ?? 'Gagal mengambil daftar grup WhatsApp', 500, $result);
        }

        return $this->success($result['groups'], $result['message']);
    }

    /**
     * Jalankan reminder engine secara manual dari UI (dry run pratinjau atau kirim live sekarang).
     */
    public function runReminders(Request $request): JsonResponse
    {
        $dryRun = $request->boolean('dry_run', true);
        $result = $this->reminderService->sendScheduledReminders($dryRun);

        return $this->success($result, $dryRun ? 'Pratinjau reminder berhasil dibuat' : 'Reminder berhasil dikirim ke grup WhatsApp');
    }

    /**
     * Ambil 30 riwayat log pengiriman WhatsApp terbaru.
     */
    public function logs(): JsonResponse
    {
        $logs = WhatsappLog::with(['event', 'division', 'task'])
            ->latest('id')
            ->take(30)
            ->get();

        return $this->success($logs, 'Riwayat log WhatsApp berhasil diambil');
    }
}
