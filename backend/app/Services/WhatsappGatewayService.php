<?php

namespace App\Services;

use App\Models\Division;
use App\Models\Event;
use App\Models\SystemSetting;
use App\Models\Task;
use App\Models\TaskUpload;
use App\Models\WhatsappLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class WhatsappGatewayService
{
    /**
     * Ambil konfigurasi aktif (prioritas: system_settings > config/env).
     */
    public function getConfig(): array
    {
        $provider = SystemSetting::get('wa_gateway_provider', config('services.whatsapp.provider', 'gowa'));
        $mode = SystemSetting::get('wa_env_mode', config('services.whatsapp.mode', 'sandbox'));

        // GOWA VPS REST API
        $gowaBaseUrl = SystemSetting::get('gowa_base_url', config('services.whatsapp.gowa_base_url', 'https://wa.sumestawsome.xyz'));
        $gowaUser = SystemSetting::get('gowa_basic_user', config('services.whatsapp.gowa_user', 'bantukoor'));
        $gowaPass = SystemSetting::get('gowa_basic_pass', config('services.whatsapp.gowa_pass', 'BantuKoor2026!'));
        $gowaDeviceId = SystemSetting::get('gowa_device_id', config('services.whatsapp.gowa_device_id', 'bacba13d-220a-4338-bd87-d5d4ba433f62'));

        // Green-API
        $greenApiUrl = SystemSetting::get('green_api_url', config('services.whatsapp.green_api_url', 'https://7107.api.greenapi.com'));
        $greenApiMediaUrl = SystemSetting::get('green_api_media_url', config('services.whatsapp.green_api_media_url', 'https://7107.api.greenapi.com'));
        $greenApiIdInstance = SystemSetting::get('green_api_id_instance', config('services.whatsapp.green_api_id_instance', '710722801308'));
        $greenApiTokenInstance = SystemSetting::get('green_api_token_instance', config('services.whatsapp.green_api_token_instance', ''));

        // Fonnte API
        $token = SystemSetting::get('fonnte_api_token', config('services.whatsapp.fonnte_token', ''));
        $baseUrl = SystemSetting::get('fonnte_base_url', config('services.whatsapp.fonnte_url', 'https://api.fonnte.com/send'));

        // Group IDs & Reminder settings
        $sandboxGroupId = SystemSetting::get('wa_sandbox_group_id', config('services.whatsapp.sandbox_group_id', ''));
        $divisionGroupId = SystemSetting::get('wa_division_group_id', config('services.whatsapp.division_group_id', ''));
        $reminderEnabled = filter_var(
            SystemSetting::get('wa_reminder_enabled', config('services.whatsapp.reminder_enabled', true)),
            FILTER_VALIDATE_BOOLEAN
        );
        $reminderHour = SystemSetting::get('wa_reminder_hour', config('services.whatsapp.reminder_hour', '12:00'));

        return [
            'provider' => (string) $provider,
            'mode' => (string) $mode,
            'gowa_base_url' => trim((string) $gowaBaseUrl),
            'gowa_user' => trim((string) $gowaUser),
            'gowa_pass' => (string) $gowaPass,
            'gowa_device_id' => trim((string) $gowaDeviceId),
            'green_api_url' => trim((string) $greenApiUrl),
            'green_api_media_url' => trim((string) $greenApiMediaUrl),
            'green_api_id_instance' => trim((string) $greenApiIdInstance),
            'green_api_token_instance' => trim((string) $greenApiTokenInstance),
            'token' => trim((string) $token),
            'base_url' => (string) $baseUrl,
            'sandbox_group_id' => trim((string) $sandboxGroupId),
            'division_group_id' => trim((string) $divisionGroupId),
            'reminder_enabled' => $reminderEnabled,
            'reminder_hour' => (string) $reminderHour,
        ];
    }

    /**
     * Tentukan ID Target Grup WhatsApp dan label konteks tujuan berdasarkan mode aktif.
     */
    public function resolveTargetGroup(?Event $event = null, ?Division $division = null): array
    {
        $config = $this->getConfig();
        $isSandbox = $config['mode'] === 'sandbox';

        // Tentukan label konteks produksi
        $contextLabel = 'Divisi Humas & Media Kreatif';
        if ($event) {
            $contextLabel = 'Acara: '.($event->name ?? 'Acara Kepanitiaan');
        } elseif ($division) {
            $contextLabel = 'Divisi: '.($division->name ?? 'Divisi');
        }

        if ($isSandbox) {
            $target = $config['sandbox_group_id'];

            return [
                'target' => $target,
                'mode' => 'sandbox',
                'context_label' => $contextLabel,
                'is_sandbox' => true,
            ];
        }

        // Production Mode
        $target = '';
        if ($event) {
            $target = trim((string) ($event->whatsapp_group_id ?: $config['division_group_id']));
        } elseif ($division) {
            $target = trim((string) ($division->whatsapp_group_id ?: $config['division_group_id']));
        } else {
            $target = $config['division_group_id'];
        }

        return [
            'target' => $target,
            'mode' => 'production',
            'context_label' => $contextLabel,
            'is_sandbox' => false,
        ];
    }

    /**
     * Format target untuk GOWA REST API (tambahkan @s.whatsapp.net jika nomor pribadi, atau pertahankan jika @g.us / @s.whatsapp.net).
     */
    public function formatTargetForGowa(string $target): string
    {
        $trimmed = trim($target);
        if (str_ends_with($trimmed, '@g.us') || str_ends_with($trimmed, '@s.whatsapp.net')) {
            return $trimmed;
        }

        // Bersihkan karakter non-digit
        $clean = preg_replace('/\D+/', '', $trimmed);
        if (str_starts_with($clean, '08')) {
            $clean = '628'.substr($clean, 2);
        } elseif (str_starts_with($clean, '8')) {
            $clean = '628'.substr($clean, 1);
        }

        return $clean.'@s.whatsapp.net';
    }

    /**
     * Format target untuk Green-API (nomor pribadi 628xxx@c.us, ID grup 120363xxx@g.us).
     */
    public function formatTargetForGreenApi(string $target): string
    {
        $trimmed = trim($target);
        if (str_ends_with($trimmed, '@g.us') || str_ends_with($trimmed, '@c.us')) {
            return $trimmed;
        }

        if (str_ends_with($trimmed, '@s.whatsapp.net')) {
            return str_replace('@s.whatsapp.net', '@c.us', $trimmed);
        }

        // Bersihkan karakter non-digit
        $clean = preg_replace('/\D+/', '', $trimmed);
        if (str_starts_with($clean, '08')) {
            $clean = '628'.substr($clean, 2);
        } elseif (str_starts_with($clean, '8')) {
            $clean = '628'.substr($clean, 1);
        }

        return $clean.'@c.us';
    }

    /**
     * Kirim pesan teks ke target WhatsApp via Green-API, GOWA VPS, Fonnte, atau mode simulasi.
     */
    public function sendMessage(string $target, string $message, array $meta = []): array
    {
        $config = $this->getConfig();
        $target = trim($target);
        $environment = $meta['environment'] ?? $config['mode'];
        $contextLabel = $meta['context_label'] ?? null;

        // Jika mode Sandbox, sisipkan prefix header penanda
        $finalMessage = $message;
        if ($environment === 'sandbox') {
            $headerLabel = $contextLabel ?: 'Target Produksi';
            $prefix = "[SANDBOX MODE | Target Production: {$headerLabel}]\n\n";
            if (! str_starts_with($finalMessage, '[SANDBOX MODE')) {
                $finalMessage = $prefix.$finalMessage;
            }
        }

        $type = $meta['type'] ?? 'reminder';
        $milestone = $meta['milestone'] ?? null;
        $eventId = $meta['event_id'] ?? null;
        $divisionId = $meta['division_id'] ?? null;
        $taskId = $meta['task_id'] ?? null;
        $provider = $config['provider'];

        // Cek jika target kosong
        if (empty($target)) {
            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => '(Belum diatur / Kosong)',
                'message' => $finalMessage,
                'status' => 'simulated',
                'provider' => 'simulation',
                'response_payload' => json_encode([
                    'note' => 'Target ID WhatsApp belum diatur',
                    'timestamp' => now()->toISOString(),
                ]),
                'sent_at' => now(),
            ]);

            return [
                'success' => true,
                'status' => 'simulated',
                'target' => $target,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => 'Target ID WhatsApp belum diatur',
            ];
        }

        // Cek jika mode simulasi eksplisit
        if ($provider === 'simulation') {
            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $target,
                'message' => $finalMessage,
                'status' => 'simulated',
                'provider' => 'simulation',
                'response_payload' => json_encode([
                    'note' => 'Disimulasikan secara lokal (provider=simulation)',
                    'timestamp' => now()->toISOString(),
                ]),
                'sent_at' => now(),
            ]);

            return [
                'success' => true,
                'status' => 'simulated',
                'target' => $target,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => null,
            ];
        }

        // 1. PENGIRIMAN VIA GREEN-API
        if ($provider === 'green_api') {
            return $this->sendViaGreenApi(
                $target,
                $finalMessage,
                $type,
                $milestone,
                $environment,
                $eventId,
                $divisionId,
                $taskId,
                $config
            );
        }

        // 2. PENGIRIMAN VIA GOWA VPS REST API (GO-WHATSAPP-WEB-MULTIDEVICE)
        if ($provider === 'gowa') {
            return $this->sendViaGowa(
                $target,
                $finalMessage,
                $type,
                $milestone,
                $environment,
                $eventId,
                $divisionId,
                $taskId,
                $config
            );
        }

        // 3. PENGIRIMAN VIA FONNTE API
        return $this->sendViaFonnte(
            $target,
            $finalMessage,
            $type,
            $milestone,
            $environment,
            $eventId,
            $divisionId,
            $taskId,
            $config
        );
    }

    /**
     * Kirim pesan melalui Custom VPS WhatsApp Gateway (GOWA).
     */
    protected function sendViaGowa(
        string $target,
        string $finalMessage,
        string $type,
        ?string $milestone,
        string $environment,
        ?int $eventId,
        ?int $divisionId,
        ?int $taskId,
        array $config
    ): array {
        $baseUrl = rtrim($config['gowa_base_url'] ?: 'https://wa.sumestawsome.xyz', '/');
        $user = $config['gowa_user'];
        $pass = $config['gowa_pass'];
        $deviceId = $config['gowa_device_id'];

        if (empty($baseUrl) || empty($user)) {
            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $target,
                'message' => $finalMessage,
                'status' => 'simulated',
                'provider' => 'gowa',
                'response_payload' => json_encode(['note' => 'Kredensial GOWA belum diisi, dialihkan ke simulasi']),
                'sent_at' => now(),
            ]);

            return [
                'success' => true,
                'status' => 'simulated',
                'target' => $target,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => null,
            ];
        }

        $formattedTarget = $this->formatTargetForGowa($target);

        try {
            $endpoint = "{$baseUrl}/send/message";
            $req = Http::withBasicAuth($user, $pass)->timeout(25);

            if (! empty($deviceId)) {
                $req->withHeaders(['X-Device-Id' => $deviceId]);
            }

            $response = $req->post($endpoint, [
                'phone' => $formattedTarget,
                'message' => $finalMessage,
            ]);

            $isSuccess = $response->successful();
            $respBody = $response->body();
            $status = $isSuccess ? 'sent' : 'failed';

            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $formattedTarget,
                'message' => $finalMessage,
                'status' => $status,
                'provider' => 'gowa',
                'response_payload' => $respBody,
                'sent_at' => $isSuccess ? now() : null,
            ]);

            if (! $isSuccess) {
                Log::warning("GOWA Send Failed [HTTP {$response->status()}]: {$respBody}");
            }

            return [
                'success' => $isSuccess,
                'status' => $status,
                'target' => $formattedTarget,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => $isSuccess ? null : "HTTP {$response->status()}: {$respBody}",
            ];
        } catch (\Throwable $e) {
            Log::error('GOWA Send Exception: '.$e->getMessage());

            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $formattedTarget,
                'message' => $finalMessage,
                'status' => 'failed',
                'provider' => 'gowa',
                'response_payload' => json_encode(['error' => $e->getMessage()]),
                'sent_at' => null,
            ]);

            return [
                'success' => false,
                'status' => 'failed',
                'target' => $formattedTarget,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Kirim pesan melalui Fonnte API.
     */
    protected function sendViaFonnte(
        string $target,
        string $finalMessage,
        string $type,
        ?string $milestone,
        string $environment,
        ?int $eventId,
        ?int $divisionId,
        ?int $taskId,
        array $config
    ): array {
        if (empty($config['token'])) {
            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $target,
                'message' => $finalMessage,
                'status' => 'simulated',
                'provider' => 'fonnte',
                'response_payload' => json_encode(['note' => 'Token Fonnte kosong, dialihkan ke simulasi']),
                'sent_at' => now(),
            ]);

            return [
                'success' => true,
                'status' => 'simulated',
                'target' => $target,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => null,
            ];
        }

        try {
            $url = $config['base_url'] ?: 'https://api.fonnte.com/send';
            $response = Http::withHeaders([
                'Authorization' => $config['token'],
            ])->timeout(20)->post($url, [
                'target' => $target,
                'message' => $finalMessage,
            ]);

            $isSuccess = $response->successful();
            $respBody = $response->body();
            $status = $isSuccess ? 'sent' : 'failed';

            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $target,
                'message' => $finalMessage,
                'status' => $status,
                'provider' => 'fonnte',
                'response_payload' => $respBody,
                'sent_at' => $isSuccess ? now() : null,
            ]);

            if (! $isSuccess) {
                Log::warning("Fonnte Send Failed [HTTP {$response->status()}]: {$respBody}");
            }

            return [
                'success' => $isSuccess,
                'status' => $status,
                'target' => $target,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => $isSuccess ? null : "HTTP {$response->status()}: {$respBody}",
            ];
        } catch (\Throwable $e) {
            Log::error('Fonnte Send Exception: '.$e->getMessage());

            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $target,
                'message' => $finalMessage,
                'status' => 'failed',
                'provider' => 'fonnte',
                'response_payload' => json_encode(['error' => $e->getMessage()]),
                'sent_at' => null,
            ]);

            return [
                'success' => false,
                'status' => 'failed',
                'target' => $target,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Kirim pesan melalui Green-API.
     */
    protected function sendViaGreenApi(
        string $target,
        string $finalMessage,
        string $type,
        ?string $milestone,
        string $environment,
        ?int $eventId,
        ?int $divisionId,
        ?int $taskId,
        array $config
    ): array {
        $baseUrl = rtrim($config['green_api_url'] ?: 'https://7107.api.greenapi.com', '/');
        $idInstance = $config['green_api_id_instance'];
        $tokenInstance = $config['green_api_token_instance'];

        if (empty($idInstance) || empty($tokenInstance)) {
            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $target,
                'message' => $finalMessage,
                'status' => 'simulated',
                'provider' => 'green_api',
                'response_payload' => json_encode(['note' => 'Kredensial Green-API belum diisi, dialihkan ke simulasi']),
                'sent_at' => now(),
            ]);

            return [
                'success' => true,
                'status' => 'simulated',
                'target' => $target,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => null,
            ];
        }

        $formattedTarget = $this->formatTargetForGreenApi($target);

        try {
            $endpoint = "{$baseUrl}/waInstance{$idInstance}/sendMessage/{$tokenInstance}";
            $response = Http::timeout(25)->asJson()->post($endpoint, [
                'chatId' => $formattedTarget,
                'message' => $finalMessage,
            ]);

            $isSuccess = $response->successful();
            $respBody = $response->body();
            $status = $isSuccess ? 'sent' : 'failed';

            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $formattedTarget,
                'message' => $finalMessage,
                'status' => $status,
                'provider' => 'green_api',
                'response_payload' => $respBody,
                'sent_at' => $isSuccess ? now() : null,
            ]);

            if (! $isSuccess) {
                Log::warning("Green-API Send Failed [HTTP {$response->status()}]: {$respBody}");
            }

            $decoded = json_decode($respBody, true) ?: [];

            return [
                'success' => $isSuccess,
                'status' => $status,
                'id_message' => $decoded['idMessage'] ?? null,
                'target' => $formattedTarget,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => $isSuccess ? null : "HTTP {$response->status()}: {$respBody}",
            ];
        } catch (\Throwable $e) {
            Log::error('Green-API Send Exception: '.$e->getMessage());

            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $formattedTarget,
                'message' => $finalMessage,
                'status' => 'failed',
                'provider' => 'green_api',
                'response_payload' => json_encode(['error' => $e->getMessage()]),
                'sent_at' => null,
            ]);

            return [
                'success' => false,
                'status' => 'failed',
                'target' => $formattedTarget,
                'message' => $finalMessage,
                'log_id' => $log->id,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Kirim file/dokumen/gambar ke target WhatsApp via Green-API, GOWA, atau mode simulasi.
     */
    public function sendFile(string $target, mixed $file, string $caption = '', array $meta = []): array
    {
        $config = $this->getConfig();
        $target = trim($target);
        $environment = $meta['environment'] ?? $config['mode'];
        $contextLabel = $meta['context_label'] ?? null;

        $finalCaption = $caption;
        if ($environment === 'sandbox') {
            $headerLabel = $contextLabel ?: 'Target Produksi';
            $prefix = "[SANDBOX MODE | Target Production: {$headerLabel}]\n\n";
            if (! str_starts_with($finalCaption, '[SANDBOX MODE')) {
                $finalCaption = $prefix.$finalCaption;
            }
        }

        $type = $meta['type'] ?? 'file_send';
        $milestone = $meta['milestone'] ?? null;
        $eventId = $meta['event_id'] ?? null;
        $divisionId = $meta['division_id'] ?? null;
        $taskId = $meta['task_id'] ?? null;
        $provider = $config['provider'];

        // Ekstraksi data file
        if ($file instanceof \Illuminate\Http\UploadedFile) {
            $fileName = $file->getClientOriginalName();
            $fileContents = file_get_contents($file->getRealPath());
            $mimeType = $file->getMimeType() ?: 'application/octet-stream';
        } elseif (is_string($file) && file_exists($file)) {
            $fileName = basename($file);
            $fileContents = file_get_contents($file);
            $mimeType = mime_content_type($file) ?: 'application/octet-stream';
        } else {
            return [
                'success' => false,
                'status' => 'failed',
                'target' => $target,
                'message' => $finalCaption,
                'error' => 'File tidak ditemukan atau format tidak valid',
            ];
        }

        if (empty($target)) {
            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => '(Belum diatur / Kosong)',
                'message' => "[File: {$fileName}] ".$finalCaption,
                'status' => 'simulated',
                'provider' => 'simulation',
                'response_payload' => json_encode(['note' => 'Target ID WhatsApp belum diatur']),
                'sent_at' => now(),
            ]);

            return [
                'success' => true,
                'status' => 'simulated',
                'target' => $target,
                'message' => $finalCaption,
                'log_id' => $log->id,
                'error' => 'Target ID WhatsApp belum diatur',
            ];
        }

        if ($provider === 'simulation') {
            $log = WhatsappLog::create([
                'type' => $type,
                'milestone' => $milestone,
                'environment' => $environment,
                'event_id' => $eventId,
                'division_id' => $divisionId,
                'task_id' => $taskId,
                'recipient' => $target,
                'message' => "[File: {$fileName}] ".$finalCaption,
                'status' => 'simulated',
                'provider' => 'simulation',
                'response_payload' => json_encode([
                    'note' => 'Disimulasikan secara lokal (provider=simulation)',
                    'file_name' => $fileName,
                    'mime_type' => $mimeType,
                ]),
                'sent_at' => now(),
            ]);

            return [
                'success' => true,
                'status' => 'simulated',
                'target' => $target,
                'message' => $finalCaption,
                'log_id' => $log->id,
                'error' => null,
            ];
        }

        // 1. KIRIM FILE VIA GREEN-API
        if ($provider === 'green_api') {
            $mediaUrl = rtrim($config['green_api_media_url'] ?: 'https://7107.api.greenapi.com', '/');
            $idInstance = $config['green_api_id_instance'];
            $tokenInstance = $config['green_api_token_instance'];

            if (empty($idInstance) || empty($tokenInstance)) {
                $log = WhatsappLog::create([
                    'type' => $type,
                    'milestone' => $milestone,
                    'environment' => $environment,
                    'event_id' => $eventId,
                    'division_id' => $divisionId,
                    'task_id' => $taskId,
                    'recipient' => $target,
                    'message' => "[File: {$fileName}] ".$finalCaption,
                    'status' => 'simulated',
                    'provider' => 'green_api',
                    'response_payload' => json_encode(['note' => 'Kredensial Green-API belum diisi']),
                    'sent_at' => now(),
                ]);

                return [
                    'success' => true,
                    'status' => 'simulated',
                    'target' => $target,
                    'message' => $finalCaption,
                    'log_id' => $log->id,
                    'error' => null,
                ];
            }

            $formattedTarget = $this->formatTargetForGreenApi($target);

            // Green-API membatasi panjang field caption maksimal 1.024 karakter
            $greenCaption = mb_strlen($finalCaption) > 1024 ? mb_substr($finalCaption, 0, 1021).'...' : $finalCaption;

            try {
                $endpoint = "{$mediaUrl}/waInstance{$idInstance}/sendFileByUpload/{$tokenInstance}";
                $response = Http::timeout(60)
                    ->attach('file', $fileContents, $fileName)
                    ->post($endpoint, [
                        'chatId' => $formattedTarget,
                        'fileName' => $fileName,
                        'caption' => $greenCaption,
                    ]);

                $isSuccess = $response->successful();
                $respBody = $response->body();
                $status = $isSuccess ? 'sent' : 'failed';

                $log = WhatsappLog::create([
                    'type' => $type,
                    'milestone' => $milestone,
                    'environment' => $environment,
                    'event_id' => $eventId,
                    'division_id' => $divisionId,
                    'task_id' => $taskId,
                    'recipient' => $formattedTarget,
                    'message' => "[File: {$fileName}] ".$finalCaption,
                    'status' => $status,
                    'provider' => 'green_api',
                    'response_payload' => $respBody,
                    'sent_at' => $isSuccess ? now() : null,
                ]);

                $decoded = json_decode($respBody, true) ?: [];

                return [
                    'success' => $isSuccess,
                    'status' => $status,
                    'id_message' => $decoded['idMessage'] ?? null,
                    'target' => $formattedTarget,
                    'message' => $finalCaption,
                    'log_id' => $log->id,
                    'error' => $isSuccess ? null : "HTTP {$response->status()}: {$respBody}",
                ];
            } catch (\Throwable $e) {
                Log::error('Green-API sendFile Exception: '.$e->getMessage());

                $log = WhatsappLog::create([
                    'type' => $type,
                    'milestone' => $milestone,
                    'environment' => $environment,
                    'event_id' => $eventId,
                    'division_id' => $divisionId,
                    'task_id' => $taskId,
                    'recipient' => $formattedTarget,
                    'message' => "[File: {$fileName}] ".$finalCaption,
                    'status' => 'failed',
                    'provider' => 'green_api',
                    'response_payload' => json_encode(['error' => $e->getMessage()]),
                    'sent_at' => null,
                ]);

                return [
                    'success' => false,
                    'status' => 'failed',
                    'target' => $formattedTarget,
                    'message' => $finalCaption,
                    'log_id' => $log->id,
                    'error' => $e->getMessage(),
                ];
            }
        }

        // 2. KIRIM FILE VIA GOWA VPS REST API
        if ($provider === 'gowa') {
            $baseUrl = rtrim($config['gowa_base_url'] ?: 'https://wa.sumestawsome.xyz', '/');
            $user = $config['gowa_user'];
            $pass = $config['gowa_pass'];
            $deviceId = $config['gowa_device_id'];

            $formattedTarget = $this->formatTargetForGowa($target);

            try {
                $isImage = str_starts_with($mimeType, 'image/');
                $endpoint = $isImage ? "{$baseUrl}/send/image" : "{$baseUrl}/send/file";
                $fileField = $isImage ? 'image' : 'file';

                $req = Http::withBasicAuth($user, $pass)->timeout(60);
                if (! empty($deviceId)) {
                    $req->withHeaders(['X-Device-Id' => $deviceId]);
                }

                $response = $req->attach($fileField, $fileContents, $fileName)
                    ->post($endpoint, [
                        'phone' => $formattedTarget,
                        'caption' => $finalCaption,
                    ]);

                $isSuccess = $response->successful();
                $respBody = $response->body();
                $status = $isSuccess ? 'sent' : 'failed';

                $log = WhatsappLog::create([
                    'type' => $type,
                    'milestone' => $milestone,
                    'environment' => $environment,
                    'event_id' => $eventId,
                    'division_id' => $divisionId,
                    'task_id' => $taskId,
                    'recipient' => $formattedTarget,
                    'message' => "[File: {$fileName}] ".$finalCaption,
                    'status' => $status,
                    'provider' => 'gowa',
                    'response_payload' => $respBody,
                    'sent_at' => $isSuccess ? now() : null,
                ]);

                $decoded = json_decode($respBody, true) ?: [];

                return [
                    'success' => $isSuccess,
                    'status' => $status,
                    'id_message' => $decoded['idMessage'] ?? null,
                    'target' => $formattedTarget,
                    'message' => $finalCaption,
                    'log_id' => $log->id,
                    'error' => $isSuccess ? null : "HTTP {$response->status()}: {$respBody}",
                ];
            } catch (\Throwable $e) {
                Log::error('GOWA sendFile Exception: '.$e->getMessage());

                $log = WhatsappLog::create([
                    'type' => $type,
                    'milestone' => $milestone,
                    'environment' => $environment,
                    'event_id' => $eventId,
                    'division_id' => $divisionId,
                    'task_id' => $taskId,
                    'recipient' => $formattedTarget,
                    'message' => "[File: {$fileName}] ".$finalCaption,
                    'status' => 'failed',
                    'provider' => 'gowa',
                    'response_payload' => json_encode(['error' => $e->getMessage()]),
                    'sent_at' => null,
                ]);

                return [
                    'success' => false,
                    'status' => 'failed',
                    'target' => $formattedTarget,
                    'message' => $finalCaption,
                    'log_id' => $log->id,
                    'error' => $e->getMessage(),
                ];
            }
        }

        // Fonnte fallback
        return [
            'success' => false,
            'status' => 'failed',
            'target' => $target,
            'message' => $finalCaption,
            'error' => 'Provider Fonnte tidak mendukung pengiriman file secara langsung melalui endpoint ini. Silakan gunakan Green-API atau GOWA VPS.',
        ];
    }

    /**
     * Ambil daftar grup WhatsApp yang terhubung di provider aktif (Green-API atau GOWA).
     */
    public function fetchGroups(): array
    {
        $config = $this->getConfig();
        $provider = $config['provider'];

        if ($provider === 'green_api') {
            return $this->fetchGroupsFromGreenApi($config);
        }

        if ($provider === 'gowa') {
            return $this->fetchGroupsFromGowa($config);
        }

        return [
            'success' => false,
            'message' => 'Provider '.strtoupper($provider).' tidak mendukung penarikan daftar grup otomatis. Silakan gunakan provider Green-API atau GOWA VPS.',
            'groups' => [],
        ];
    }

    /**
     * Ambil daftar grup WhatsApp via Green-API (getChats).
     */
    protected function fetchGroupsFromGreenApi(array $config): array
    {
        $baseUrl = rtrim($config['green_api_url'] ?: 'https://7107.api.greenapi.com', '/');
        $idInstance = $config['green_api_id_instance'];
        $tokenInstance = $config['green_api_token_instance'];

        if (empty($idInstance) || empty($tokenInstance)) {
            return [
                'success' => false,
                'message' => 'Kredensial Green-API (ID Instance atau API Token Instance) belum diisi.',
                'groups' => [],
            ];
        }

        try {
            $endpoint = "{$baseUrl}/waInstance{$idInstance}/getChats/{$tokenInstance}";
            $response = Http::timeout(20)->get($endpoint);

            if (! $response->successful()) {
                return [
                    'success' => false,
                    'message' => "Gagal mengambil daftar grup Green-API (HTTP {$response->status()}): {$response->body()}",
                    'groups' => [],
                ];
            }

            $rawChats = $response->json();
            if (! is_array($rawChats)) {
                $rawChats = [];
            }

            $normalized = [];
            foreach ($rawChats as $chat) {
                $chatId = $chat['id'] ?? '';
                $isGroup = (($chat['type'] ?? '') === 'group') || str_ends_with($chatId, '@g.us');
                if (! $isGroup) {
                    continue;
                }

                $normalized[] = [
                    'jid' => $chatId,
                    'name' => $chat['name'] ?: 'Grup Tanpa Nama',
                    'topic' => '',
                    'participants_count' => 0,
                    'is_parent' => false,
                ];
            }

            usort($normalized, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

            return [
                'success' => true,
                'count' => count($normalized),
                'groups' => $normalized,
                'message' => 'Berhasil memuat '.count($normalized).' grup dari Green-API.',
            ];
        } catch (\Throwable $e) {
            Log::error('Green-API fetchGroups exception: '.$e->getMessage());

            return [
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghubungi server Green-API: '.$e->getMessage(),
                'groups' => [],
            ];
        }
    }

    /**
     * Ambil daftar grup WhatsApp yang terhubung di perangkat VPS GOWA.
     */
    protected function fetchGroupsFromGowa(array $config): array
    {
        $baseUrl = rtrim($config['gowa_base_url'] ?: 'https://wa.sumestawsome.xyz', '/');
        $user = $config['gowa_user'] ?: 'bantukoor';
        $pass = $config['gowa_pass'] ?: 'BantuKoor2026!';
        $deviceId = $config['gowa_device_id'] ?: '';

        try {
            $req = Http::withBasicAuth($user, $pass)->timeout(20);
            if (! empty($deviceId)) {
                $req->withHeaders(['X-Device-Id' => $deviceId]);
            }

            $response = $req->get("{$baseUrl}/user/my/groups");
            if (! $response->successful()) {
                return [
                    'success' => false,
                    'message' => "Gagal mengambil daftar grup (HTTP {$response->status()}): {$response->body()}",
                    'groups' => [],
                ];
            }

            $data = $response->json();
            $rawGroups = data_get($data, 'results.data')
                ?? data_get($data, 'results')
                ?? data_get($data, 'data')
                ?? [];

            if (! is_array($rawGroups)) {
                $rawGroups = [];
            }

            $normalized = [];
            foreach ($rawGroups as $g) {
                $jid = $g['JID'] ?? $g['jid'] ?? $g['id'] ?? '';
                if (! str_ends_with($jid, '@g.us')) {
                    continue;
                }

                $normalized[] = [
                    'jid' => $jid,
                    'name' => $g['Name'] ?? $g['name'] ?? $g['Subject'] ?? 'Grup Tanpa Nama',
                    'topic' => $g['Topic'] ?? $g['topic'] ?? '',
                    'participants_count' => count($g['Participants'] ?? []),
                    'is_parent' => (bool) ($g['IsParent'] ?? false),
                ];
            }

            // Urutkan grup berdasarkan nama secara alfabetis
            usort($normalized, fn ($a, $b) => strcasecmp($a['name'], $b['name']));

            return [
                'success' => true,
                'count' => count($normalized),
                'groups' => $normalized,
                'message' => 'Berhasil memuat '.count($normalized).' grup dari VPS WhatsApp.',
            ];
        } catch (\Throwable $e) {
            Log::error('GOWA fetchGroups exception: '.$e->getMessage());

            return [
                'success' => false,
                'message' => 'Terjadi kesalahan saat menghubungi server GOWA: '.$e->getMessage(),
                'groups' => [],
            ];
        }
    }

    /**
     * Kirim notifikasi WhatsApp saat jobdesc baru dibuat (mendukung teks dan lampiran file/gambar).
     */
    public function notifyTaskCreated(Task $task, mixed $file = null, string $customCaption = ''): array
    {
        $task->loadMissing(['event', 'division', 'pic', 'pics', 'coordinator']);
        $targetInfo = $this->resolveTargetGroup($task->event, $task->division);

        $message = WhatsappMessageTemplates::taskCreated($task, $customCaption);

        $meta = [
            'type' => 'task_created',
            'task_id' => $task->id,
            'event_id' => $task->event_id,
            'division_id' => $task->division_id,
            'context_label' => $targetInfo['context_label'],
            'environment' => $targetInfo['mode'],
        ];

        if ($file) {
            return $this->sendFile($targetInfo['target'], $file, $message, $meta);
        }

        return $this->sendMessage($targetInfo['target'], $message, $meta);
    }

    /**
     * Kirim notifikasi WhatsApp saat jobdesc diperbarui (perubahan tenggat, PIC, prioritas).
     */
    public function notifyTaskUpdated(Task $task, array $changes = []): array
    {
        $task->loadMissing(['event', 'division', 'pic', 'pics']);
        $targetInfo = $this->resolveTargetGroup($task->event, $task->division);

        $message = WhatsappMessageTemplates::taskUpdated($task, $changes);

        return $this->sendMessage($targetInfo['target'], $message, [
            'type' => 'task_updated',
            'task_id' => $task->id,
            'event_id' => $task->event_id,
            'division_id' => $task->division_id,
            'context_label' => $targetInfo['context_label'],
            'environment' => $targetInfo['mode'],
        ]);
    }

    /**
     * Kirim notifikasi WhatsApp saat jobdesc dibatalkan atau dihapus.
     */
    public function notifyTaskCancelled(Task $task, string $reason = ''): array
    {
        $task->loadMissing(['event', 'division', 'pic', 'pics']);
        $targetInfo = $this->resolveTargetGroup($task->event, $task->division);

        $message = WhatsappMessageTemplates::taskCancelled($task, $reason);

        return $this->sendMessage($targetInfo['target'], $message, [
            'type' => 'task_cancelled',
            'task_id' => $task->id,
            'event_id' => $task->event_id,
            'division_id' => $task->division_id,
            'context_label' => $targetInfo['context_label'],
            'environment' => $targetInfo['mode'],
        ]);
    }

    /**
     * Kirim notifikasi WhatsApp saat PIC menyetorkan hasil pekerjaan (Submitted / In Review).
     */
    public function notifyTaskSubmitted(Task $task, mixed $upload = null): array
    {
        $task->loadMissing(['event', 'division', 'pic', 'coordinator']);
        $targetInfo = $this->resolveTargetGroup($task->event, $task->division);

        $message = WhatsappMessageTemplates::taskSubmitted($task, $upload);

        return $this->sendMessage($targetInfo['target'], $message, [
            'type' => 'task_submitted',
            'task_id' => $task->id,
            'event_id' => $task->event_id,
            'division_id' => $task->division_id,
            'context_label' => $targetInfo['context_label'],
            'environment' => $targetInfo['mode'],
        ]);
    }

    /**
     * Kirim notifikasi WhatsApp saat Koordinator meminta revisi (Revision Requested).
     */
    public function notifyTaskRevisionRequested(Task $task, string $revisionNotes): array
    {
        $task->loadMissing(['event', 'division', 'pic', 'coordinator']);
        $targetInfo = $this->resolveTargetGroup($task->event, $task->division);

        $message = WhatsappMessageTemplates::taskRevisionRequested($task, $revisionNotes);

        return $this->sendMessage($targetInfo['target'], $message, [
            'type' => 'task_revision_requested',
            'task_id' => $task->id,
            'event_id' => $task->event_id,
            'division_id' => $task->division_id,
            'context_label' => $targetInfo['context_label'],
            'environment' => $targetInfo['mode'],
        ]);
    }

    /**
     * Kirim notifikasi WhatsApp saat tugas disetujui (Approved) & masuk arsip referensi.
     */
    public function notifyTaskApproved(Task $task): array
    {
        $task->loadMissing(['event', 'division', 'pic', 'coordinator']);
        $targetInfo = $this->resolveTargetGroup($task->event, $task->division);

        $message = WhatsappMessageTemplates::taskApproved($task);

        return $this->sendMessage($targetInfo['target'], $message, [
            'type' => 'task_approved',
            'task_id' => $task->id,
            'event_id' => $task->event_id,
            'division_id' => $task->division_id,
            'context_label' => $targetInfo['context_label'],
            'environment' => $targetInfo['mode'],
        ]);
    }

    /**
     * Kirim rekap progres keseluruhan acara ke grup WhatsApp.
     */
    public function notifyEventProgress(Event $event): array
    {
        $targetInfo = $this->resolveTargetGroup($event);

        $totalTasks = Task::where('event_id', $event->id)->where('is_archived', false)->count();
        $approvedTasks = Task::where('event_id', $event->id)->where('is_archived', false)->where('status', 'approved')->count();
        $inReviewTasks = Task::where('event_id', $event->id)->where('is_archived', false)->whereIn('status', ['menunggu_approval', 'perlu_revisi'])->count();
        $inProgressTasks = Task::where('event_id', $event->id)->where('is_archived', false)->whereIn('status', ['in_progress', 'todo', 'sedang_dikerjakan', 'belum_dimulai'])->count();

        $pct = $totalTasks > 0 ? (int) round(($approvedTasks / $totalTasks) * 100) : 0;
        $message = WhatsappMessageTemplates::eventProgressRecap(
            $event,
            $totalTasks,
            $approvedTasks,
            $inReviewTasks,
            $inProgressTasks,
            $pct
        );

        return $this->sendMessage($targetInfo['target'], $message, [
            'type' => 'event_progress_recap',
            'event_id' => $event->id,
            'context_label' => $targetInfo['context_label'],
            'environment' => $targetInfo['mode'],
        ]);
    }
}
