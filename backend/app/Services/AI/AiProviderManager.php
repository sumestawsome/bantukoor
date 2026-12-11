<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AiProviderInterface;
use Carbon\Carbon;

class AiProviderManager
{
    public const PREFERRED_ORDER = ['gemini', 'groq'];

    public function __construct(
        protected AiHealthCheckService $healthService
    ) {}

    public function getPreferredProvider(): string
    {
        return 'gemini';
    }

    /**
     * Hitung snapshot overview arsitektur Dual AI Provider:
     * preferred_provider (tetap Gemini), active_provider, fallback_provider, last_successful_provider.
     */
    public function getOverview(): array
    {
        $statuses = $this->healthService->getAllStatuses();
        $meta = $this->healthService->getHealthMeta();

        $activeProvider = $this->resolveActiveProvider($statuses);
        $fallbackProvider = $this->resolveFallbackProvider($statuses, $activeProvider);

        foreach ($statuses as $name => &$row) {
            $row['is_preferred'] = $name === $this->getPreferredProvider();
            $row['is_active'] = $name === $activeProvider;
            $row['is_standby'] = $name !== $activeProvider
                && $row['enabled']
                && $row['configured']
                && in_array($row['status'], [AiProviderInterface::STATUS_READY, AiProviderInterface::STATUS_UNKNOWN], true);
            $row['ui_badge'] = $this->computeUiBadge($row);
        }
        unset($row);

        return [
            'preferred_provider' => $this->getPreferredProvider(),
            'active_provider' => $activeProvider,
            'fallback_provider' => $fallbackProvider,
            'last_successful_provider' => $meta['last_successful_provider'],
            'automatic_failover_enabled' => true,
            'automatic_recovery_enabled' => true,
            'health_check_interval_minutes' => $meta['health_check_interval_minutes'],
            'last_health_check' => $meta['last_health_check'],
            'providers' => $statuses,
        ];
    }

    /**
     * Eksekusi text generation dengan automatic failover (Gemini -> Groq -> Non-AI Fallback).
     * Maksimal 1 percobaan per provider per siklus.
     */
    public function generateWithFailover(
        string $systemPrompt,
        string $userPrompt,
        array $options = []
    ): array {
        $forceProvider = $options['force_provider'] ?? null;
        $providers = $this->healthService->getProviders();
        $statuses = $this->healthService->getAllStatuses();

        $candidates = [];
        if ($forceProvider && isset($providers[$forceProvider])) {
            $candidates = [$forceProvider];
        } else {
            // Prioritas selalu mengikuti urutan: Gemini -> Groq (hanya yang eligible saat runtime)
            foreach (self::PREFERRED_ORDER as $name) {
                if ($this->healthService->isRuntimeEligible($name, $statuses[$name] ?? null)) {
                    $candidates[] = $name;
                }
            }
        }

        $attempts = [];
        $failoverOccurred = false;
        $primaryCandidate = $candidates[0] ?? null;

        foreach ($candidates as $index => $providerName) {
            $provider = $providers[$providerName];
            $res = $provider->generateText($systemPrompt, $userPrompt, $options);

            $attempts[] = [
                'provider' => $providerName,
                'model' => $res['model'],
                'success' => $res['success'],
                'status' => $res['status'],
                'latency_ms' => $res['latency_ms'],
                'error' => $res['error'],
            ];

            if ($res['success']) {
                $this->healthService->recordSuccess($providerName, $res['latency_ms'], $res['model']);
                if ($index > 0 || ($primaryCandidate !== null && $primaryCandidate !== 'gemini')) {
                    $failoverOccurred = true;
                }

                return [
                    'success' => true,
                    'provider' => $providerName,
                    'model' => $res['model'],
                    'text' => $res['text'],
                    'latency_ms' => $res['latency_ms'],
                    'failover_occurred' => $failoverOccurred,
                    'attempts' => $attempts,
                    'error' => null,
                ];
            }

            // Penolakan safety policy TIDAK boleh diakali dengan failover ke provider lain
            if (! empty($res['is_safety_refusal'])) {
                return [
                    'success' => false,
                    'provider' => $providerName,
                    'model' => $res['model'],
                    'text' => null,
                    'latency_ms' => $res['latency_ms'],
                    'failover_occurred' => false,
                    'is_safety_refusal' => true,
                    'attempts' => $attempts,
                    'error' => $res['error'],
                ];
            }

            // Kegagalan infrastruktur / provider: catat ke health state lalu failover ke kandidat berikutnya
            if (! in_array($res['status'], [AiProviderInterface::STATUS_DISABLED, AiProviderInterface::STATUS_NOT_CONFIGURED], true)) {
                $this->healthService->recordFailure(
                    $providerName,
                    $res['status'],
                    $res['model'],
                    $res['latency_ms'],
                    (string) ($res['error'] ?? 'Provider gagal merespons'),
                    $res['retry_after_seconds'] ?? null
                );
            }

            $failoverOccurred = true;
        }

        // Hitung pesan error ringkas yang aman (sanitized)
        $lastError = ! empty($attempts)
            ? ($attempts[array_key_last($attempts)]['error'] ?? 'Semua provider AI tidak tersedia.')
            : 'Tidak ada provider AI yang aktif dan terkonfigurasi.';

        return [
            'success' => false,
            'provider' => 'none',
            'model' => null,
            'text' => null,
            'latency_ms' => array_sum(array_column($attempts, 'latency_ms')),
            'failover_occurred' => $failoverOccurred,
            'is_safety_refusal' => false,
            'attempts' => $attempts,
            'error' => $lastError,
        ];
    }

    private function resolveActiveProvider(array $statuses): ?string
    {
        foreach (self::PREFERRED_ORDER as $name) {
            if ($this->healthService->isRuntimeEligible($name, $statuses[$name] ?? null)) {
                return $name;
            }
        }

        return null;
    }

    private function resolveFallbackProvider(array $statuses, ?string $activeProvider): ?string
    {
        foreach (self::PREFERRED_ORDER as $name) {
            if ($name === $activeProvider) {
                continue;
            }
            if ($this->healthService->isRuntimeEligible($name, $statuses[$name] ?? null)) {
                return $name;
            }
        }

        return null;
    }

    private function computeUiBadge(array $row): string
    {
        if (! empty($row['is_active'])) {
            return 'ACTIVE';
        }
        if (! empty($row['is_standby'])) {
            return 'STANDBY';
        }

        return match ($row['status']) {
            AiProviderInterface::STATUS_READY => 'READY',
            AiProviderInterface::STATUS_NOT_CONFIGURED => 'NOT CONFIGURED',
            AiProviderInterface::STATUS_RATE_LIMITED => 'RATE LIMITED',
            AiProviderInterface::STATUS_DISABLED => 'DISABLED',
            AiProviderInterface::STATUS_UNKNOWN => 'STANDBY',
            default => 'UNAVAILABLE',
        };
    }

    public static function formatCheckTimestamp(?string $iso): ?string
    {
        if (! $iso) {
            return null;
        }

        try {
            return Carbon::parse($iso)->timezone('Asia/Makassar')->format('d M Y, H:i:s').' WITA';
        } catch (\Throwable) {
            return $iso;
        }
    }
}
