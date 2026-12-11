<?php

namespace App\Services\AI;

use App\Models\SystemSetting;
use App\Services\AI\Contracts\AiProviderInterface;
use App\Services\AI\Providers\GeminiProvider;
use App\Services\AI\Providers\GroqProvider;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;

class AiHealthCheckService
{
    public const CACHE_KEY_HEALTH = 'bantukoor:ai_provider_health_v1';

    public const CACHE_KEY_META = 'bantukoor:ai_provider_health_meta_v1';

    public function __construct(
        protected GeminiProvider $geminiProvider,
        protected GroqProvider $groqProvider
    ) {}

    /**
     * @return array<string, AiProviderInterface>
     */
    public function getProviders(): array
    {
        return [
            'gemini' => $this->geminiProvider,
            'groq' => $this->groqProvider,
        ];
    }

    public function getProvider(string $name): ?AiProviderInterface
    {
        return $this->getProviders()[$name] ?? null;
    }

    /**
     * Ambil snapshot health semua provider (tanpa memicu request HTTP eksternal saat GET Settings).
     */
    public function getAllStatuses(): array
    {
        $stored = Cache::get(self::CACHE_KEY_HEALTH, []);
        $result = [];

        foreach ($this->getProviders() as $name => $provider) {
            $entry = is_array($stored[$name] ?? null) ? $stored[$name] : [];
            $enabled = $provider->isEnabled();
            $configured = $provider->isConfigured();
            $currentModel = $provider->getModel();

            if (! $enabled) {
                $status = AiProviderInterface::STATUS_DISABLED;
            } elseif (! $configured) {
                $status = AiProviderInterface::STATUS_NOT_CONFIGURED;
            } elseif (! empty($entry['model']) && $entry['model'] !== $currentModel) {
                $status = AiProviderInterface::STATUS_UNKNOWN;
            } else {
                $status = $entry['status'] ?? AiProviderInterface::STATUS_UNKNOWN;
            }

            // Cek apakah cooldown sementara sudah kedaluwarsa (mis. RATE_LIMITED / TIMEOUT / UNAVAILABLE)
            $cooldownUntil = $entry['cooldown_until'] ?? null;
            if (
                $enabled
                && $configured
                && in_array($status, [
                    AiProviderInterface::STATUS_RATE_LIMITED,
                    AiProviderInterface::STATUS_TIMEOUT,
                    AiProviderInterface::STATUS_UNAVAILABLE,
                ], true)
                && is_string($cooldownUntil)
                && $cooldownUntil !== ''
            ) {
                try {
                    if (Carbon::parse($cooldownUntil)->isPast()) {
                        $status = AiProviderInterface::STATUS_UNKNOWN;
                    }
                } catch (\Throwable) {
                    // abaikan format timestamp rusak
                }
            }

            $result[$name] = [
                'provider' => $name,
                'model' => $currentModel,
                'enabled' => $enabled,
                'configured' => $configured,
                'status' => $status,
                'last_checked_at' => $entry['last_checked_at'] ?? null,
                'last_successful_request' => $entry['last_successful_request'] ?? null,
                'last_failed_request' => $entry['last_failed_request'] ?? null,
                'response_latency' => $entry['response_latency'] ?? null,
                'consecutive_failures' => (int) ($entry['consecutive_failures'] ?? 0),
                'error_category' => $entry['error_category'] ?? null,
                'sanitized_error' => $entry['sanitized_error'] ?? null,
                'cooldown_until' => $cooldownUntil,
            ];
        }

        return $result;
    }

    public function getHealthMeta(): array
    {
        $meta = Cache::get(self::CACHE_KEY_META, []);
        $intervalMinutes = $this->getHealthCheckIntervalMinutes();

        return [
            'last_health_check' => $meta['last_health_check'] ?? null,
            'last_successful_provider' => $meta['last_successful_provider'] ?? null,
            'health_check_interval_minutes' => $intervalMinutes,
        ];
    }

    public function getHealthCheckIntervalMinutes(): int
    {
        $val = (int) SystemSetting::getString(
            'ai_health_check_interval_minutes',
            (string) config('services.ai.health_check_interval_minutes', 15)
        );

        return max(5, min(1440, $val));
    }

    /**
     * Catat sinyal sukses (dari runtime request ataupun probe) agar health status tetap akurat tanpa probe boros.
     */
    public function recordSuccess(string $providerName, int $latencyMs, string $model): void
    {
        $stored = Cache::get(self::CACHE_KEY_HEALTH, []);
        $prev = is_array($stored[$providerName] ?? null) ? $stored[$providerName] : [];
        $nowIso = Carbon::now('Asia/Makassar')->toIso8601String();

        $stored[$providerName] = [
            'provider' => $providerName,
            'model' => $model,
            'status' => AiProviderInterface::STATUS_READY,
            'last_checked_at' => $nowIso,
            'last_successful_request' => $nowIso,
            'last_failed_request' => $prev['last_failed_request'] ?? null,
            'response_latency' => $latencyMs,
            'consecutive_failures' => 0,
            'error_category' => null,
            'sanitized_error' => null,
            'cooldown_until' => null,
        ];

        Cache::forever(self::CACHE_KEY_HEALTH, $stored);

        $meta = Cache::get(self::CACHE_KEY_META, []);
        $meta['last_successful_provider'] = $providerName;
        Cache::forever(self::CACHE_KEY_META, $meta);
    }

    /**
     * Catat kegagalan provider & pasang circuit-breaker cooldown yang sesuai kategori error.
     */
    public function recordFailure(
        string $providerName,
        string $status,
        string $model,
        int $latencyMs,
        string $sanitizedError,
        ?int $retryAfterSeconds = null
    ): void {
        $stored = Cache::get(self::CACHE_KEY_HEALTH, []);
        $prev = is_array($stored[$providerName] ?? null) ? $stored[$providerName] : [];
        $now = Carbon::now('Asia/Makassar');
        $failures = ((int) ($prev['consecutive_failures'] ?? 0)) + 1;

        $cooldownSeconds = match ($status) {
            AiProviderInterface::STATUS_RATE_LIMITED => max(60, $retryAfterSeconds ?? 120),
            AiProviderInterface::STATUS_TIMEOUT,
            AiProviderInterface::STATUS_UNAVAILABLE => min(300, 60 * $failures),
            AiProviderInterface::STATUS_MODEL_UNAVAILABLE => 300,
            default => null, // AUTH_ERROR tidak auto-cooldown; menunggu perubahan config / test manual
        };

        $stored[$providerName] = [
            'provider' => $providerName,
            'model' => $model,
            'status' => $status,
            'last_checked_at' => $now->toIso8601String(),
            'last_successful_request' => $prev['last_successful_request'] ?? null,
            'last_failed_request' => $now->toIso8601String(),
            'response_latency' => $latencyMs,
            'consecutive_failures' => $failures,
            'error_category' => $status,
            'sanitized_error' => $sanitizedError,
            'cooldown_until' => $cooldownSeconds ? $now->copy()->addSeconds($cooldownSeconds)->toIso8601String() : null,
        ];

        Cache::forever(self::CACHE_KEY_HEALTH, $stored);
    }

    /**
     * Invalidate status lama ketika API key, model, atau flag enable berubah di SettingsPage.
     */
    public function invalidateProvider(string $providerName): void
    {
        $stored = Cache::get(self::CACHE_KEY_HEALTH, []);
        if (isset($stored[$providerName])) {
            unset($stored[$providerName]);
            Cache::forever(self::CACHE_KEY_HEALTH, $stored);
        }
    }

    /**
     * Uji satu provider secara eksplisit (mis. tombol Test Connection di SettingsPage).
     */
    public function probeProvider(string $providerName): array
    {
        $provider = $this->getProvider($providerName);
        if (! $provider) {
            return [
                'success' => false,
                'provider' => $providerName,
                'status' => AiProviderInterface::STATUS_UNKNOWN,
                'error' => 'Provider AI tidak dikenal.',
            ];
        }

        if (! $provider->isEnabled()) {
            $this->invalidateProvider($providerName);

            return [
                'success' => false,
                'provider' => $providerName,
                'status' => AiProviderInterface::STATUS_DISABLED,
                'model' => $provider->getModel(),
                'error' => 'Provider saat ini dinonaktifkan.',
            ];
        }

        if (! $provider->isConfigured()) {
            $this->invalidateProvider($providerName);

            return [
                'success' => false,
                'provider' => $providerName,
                'status' => AiProviderInterface::STATUS_NOT_CONFIGURED,
                'model' => $provider->getModel(),
                'error' => 'API key belum dikonfigurasi.',
            ];
        }

        $res = $provider->healthCheck();

        if ($res['success']) {
            $this->recordSuccess($providerName, $res['latency_ms'], $res['model']);
        } else {
            $this->recordFailure(
                $providerName,
                $res['status'],
                $res['model'],
                $res['latency_ms'],
                (string) ($res['error'] ?? 'Health check gagal'),
                $res['retry_after_seconds'] ?? null
            );
        }

        return $res;
    }

    /**
     * Jalankan scheduled / manual health check pada seluruh provider terkonfigurasi.
     */
    public function runHealthChecks(bool $force = false): array
    {
        $now = Carbon::now('Asia/Makassar');
        $intervalMinutes = $this->getHealthCheckIntervalMinutes();
        $currentStatuses = $this->getAllStatuses();
        $results = [];

        foreach ($this->getProviders() as $name => $provider) {
            $state = $currentStatuses[$name];

            if (! $provider->isEnabled()) {
                $results[$name] = [
                    'provider' => $name,
                    'skipped' => true,
                    'reason' => 'disabled',
                    'status' => AiProviderInterface::STATUS_DISABLED,
                ];
                continue;
            }

            if (! $provider->isConfigured()) {
                $results[$name] = [
                    'provider' => $name,
                    'skipped' => true,
                    'reason' => 'not_configured',
                    'status' => AiProviderInterface::STATUS_NOT_CONFIGURED,
                ];
                continue;
            }

            // Hemat kuota: jika baru saja sukses dalam interval sehat dan tidak dipaksa, pakai sinyal sukses terakhir
            if (
                ! $force
                && $state['status'] === AiProviderInterface::STATUS_READY
                && ! empty($state['last_successful_request'])
            ) {
                try {
                    $lastOk = Carbon::parse($state['last_successful_request']);
                    if ($lastOk->diffInMinutes($now) < $intervalMinutes) {
                        $results[$name] = [
                            'provider' => $name,
                            'skipped' => true,
                            'reason' => 'recent_success_signal',
                            'status' => AiProviderInterface::STATUS_READY,
                            'latency_ms' => $state['response_latency'],
                        ];
                        continue;
                    }
                } catch (\Throwable) {
                    // lanjutkan probe
                }
            }

            // Jangan ulang probe AUTH_ERROR otomatis terus-menerus bila bukan manual check
            if (! $force && $state['status'] === AiProviderInterface::STATUS_AUTH_ERROR) {
                $results[$name] = [
                    'provider' => $name,
                    'skipped' => true,
                    'reason' => 'auth_error_awaiting_reconfig',
                    'status' => AiProviderInterface::STATUS_AUTH_ERROR,
                ];
                continue;
            }

            // Hormati cooldown aktif pada scheduled check
            if (! $force && ! empty($state['cooldown_until'])) {
                try {
                    if (Carbon::parse($state['cooldown_until'])->isFuture()) {
                        $results[$name] = [
                            'provider' => $name,
                            'skipped' => true,
                            'reason' => 'cooldown_active',
                            'status' => $state['status'],
                            'cooldown_until' => $state['cooldown_until'],
                        ];
                        continue;
                    }
                } catch (\Throwable) {
                    // lanjutkan probe
                }
            }

            $probe = $this->probeProvider($name);
            $results[$name] = [
                'provider' => $name,
                'skipped' => false,
                'status' => $probe['status'],
                'model' => $probe['model'] ?? $provider->getModel(),
                'latency_ms' => $probe['latency_ms'] ?? null,
                'error' => $probe['error'] ?? null,
            ];
        }

        $meta = Cache::get(self::CACHE_KEY_META, []);
        $meta['last_health_check'] = $now->toIso8601String();
        Cache::forever(self::CACHE_KEY_META, $meta);

        return $results;
    }

    /**
     * Pilih apakah provider layak dipanggil saat runtime (tidak disabled, terkonfigurasi, dan tidak sedang auth/cooldown).
     */
    public function isRuntimeEligible(string $providerName, ?array $state = null): bool
    {
        $state ??= $this->getAllStatuses()[$providerName] ?? null;
        if (! $state || empty($state['enabled']) || empty($state['configured'])) {
            return false;
        }

        $status = $state['status'] ?? AiProviderInterface::STATUS_UNKNOWN;
        if ($status === AiProviderInterface::STATUS_AUTH_ERROR) {
            return false;
        }

        if (! empty($state['cooldown_until'])) {
            try {
                if (Carbon::parse($state['cooldown_until'])->isFuture()) {
                    return false;
                }
            } catch (\Throwable) {
                // abaikan
            }
        }

        return true;
    }
}
