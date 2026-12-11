<?php

namespace App\Services\AI\Contracts;

interface AiProviderInterface
{
    public const STATUS_NOT_CONFIGURED = 'NOT_CONFIGURED';

    public const STATUS_UNKNOWN = 'UNKNOWN';

    public const STATUS_READY = 'READY';

    public const STATUS_RATE_LIMITED = 'RATE_LIMITED';

    public const STATUS_AUTH_ERROR = 'AUTH_ERROR';

    public const STATUS_MODEL_UNAVAILABLE = 'MODEL_UNAVAILABLE';

    public const STATUS_TIMEOUT = 'TIMEOUT';

    public const STATUS_UNAVAILABLE = 'UNAVAILABLE';

    public const STATUS_DISABLED = 'DISABLED';

    public const STATUS_CONTENT_SAFETY = 'CONTENT_SAFETY';

    public function name(): string;

    public function isEnabled(): bool;

    public function isConfigured(): bool;

    public function getModel(): string;

    /**
     * Hasilkan balasan teks dari provider.
     *
     * @return array{
     *   success: bool,
     *   provider: string,
     *   model: string,
     *   text: ?string,
     *   latency_ms: int,
     *   status: string,
     *   is_safety_refusal: bool,
     *   retry_after_seconds: ?int,
     *   error: ?string
     * }
     */
    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): array;

    /**
     * Probe minimal untuk memverifikasi apakah endpoint & model benar-benar siap melayani generasi teks.
     */
    public function healthCheck(): array;
}
