<?php

namespace App\Services\AI\Providers;

use App\Models\SystemSetting;
use App\Services\AI\Contracts\AiProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GeminiProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'gemini';
    }

    public function isEnabled(): bool
    {
        return filter_var(
            SystemSetting::get('gemini_enabled', config('services.gemini.enabled', true)),
            FILTER_VALIDATE_BOOLEAN
        );
    }

    public function isConfigured(): bool
    {
        return $this->getApiKey() !== '';
    }

    public function getModel(): string
    {
        return SystemSetting::getString(
            'gemini_model',
            (string) config('services.gemini.chat_model', 'gemini-3.5-flash-lite')
        ) ?: 'gemini-3.5-flash-lite';
    }

    private function getApiKey(): string
    {
        return SystemSetting::getSecret('gemini_api_key', (string) config('services.gemini.key', ''));
    }

    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): array
    {
        $model = trim((string) ($options['model'] ?? $this->getModel())) ?: 'gemini-3.5-flash-lite';
        $apiKey = $this->getApiKey();

        if (! $this->isEnabled()) {
            return $this->failResult($model, 0, self::STATUS_DISABLED, false, null, 'Provider Gemini dinonaktifkan.');
        }

        if ($apiKey === '') {
            return $this->failResult($model, 0, self::STATUS_NOT_CONFIGURED, false, null, 'API key Gemini belum dikonfigurasi.');
        }

        $connectTimeout = (int) ($options['connect_timeout'] ?? config('services.ai.connect_timeout', 3));
        $requestTimeout = (int) ($options['timeout'] ?? config('services.ai.request_timeout', 8));
        $temperature = (float) ($options['temperature'] ?? 0.2);
        $maxOutputTokens = (int) ($options['max_tokens'] ?? 450);

        $endpoint = "https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent";

        $payload = [
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => [
                        ['text' => $userPrompt],
                    ],
                ],
            ],
            'generationConfig' => [
                'temperature' => $temperature,
                'maxOutputTokens' => $maxOutputTokens,
            ],
        ];

        if (trim($systemPrompt) !== '') {
            $payload['systemInstruction'] = [
                'parts' => [
                    ['text' => $systemPrompt],
                ],
            ];
        }

        $started = microtime(true);

        try {
            $response = Http::withHeaders([
                'Content-Type' => 'application/json',
                'X-goog-api-key' => $apiKey,
            ])
                ->connectTimeout($connectTimeout)
                ->timeout($requestTimeout)
                ->post($endpoint, $payload);

            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            if (! $response->successful()) {
                return $this->classifyHttpFailure($response->status(), $response->body(), $response->header('Retry-After'), $model, $latencyMs, $apiKey);
            }

            $json = $response->json();
            if (! is_array($json)) {
                return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, null, 'Respons JSON Gemini tidak valid.');
            }

            $blockReason = (string) data_get($json, 'promptFeedback.blockReason', '');
            $finishReason = (string) data_get($json, 'candidates.0.finishReason', '');

            if (in_array(strtoupper($blockReason), ['SAFETY', 'BLOCKLIST', 'PROHIBITED_CONTENT', 'SPII'], true)
                || in_array(strtoupper($finishReason), ['SAFETY', 'RECITATION', 'PROHIBITED_CONTENT'], true)
            ) {
                return $this->failResult($model, $latencyMs, self::STATUS_CONTENT_SAFETY, true, null, 'Permintaan ditolak oleh kebijakan keamanan konten.');
            }

            $parts = data_get($json, 'candidates.0.content.parts', []);
            $text = '';
            if (is_array($parts)) {
                foreach ($parts as $part) {
                    if (is_array($part) && isset($part['text'])) {
                        $text .= (string) $part['text'];
                    }
                }
            }
            $text = trim($text);

            if ($text === '') {
                return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, null, 'Gemini mengembalikan teks kosong.');
            }

            return [
                'success' => true,
                'provider' => $this->name(),
                'model' => $model,
                'text' => $text,
                'latency_ms' => $latencyMs,
                'status' => self::STATUS_READY,
                'is_safety_refusal' => false,
                'retry_after_seconds' => null,
                'error' => null,
            ];
        } catch (ConnectionException $e) {
            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            return $this->failResult($model, $latencyMs, self::STATUS_TIMEOUT, false, null, 'Koneksi / timeout ke Gemini API: '.$this->sanitizeError($e->getMessage(), $apiKey));
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, null, 'Kesalahan internal Gemini client: '.$this->sanitizeError($e->getMessage(), $apiKey));
        }
    }

    public function healthCheck(): array
    {
        return $this->generateText(
            'Respond only with OK.',
            'OK',
            [
                'max_tokens' => 8,
                'temperature' => 0.0,
                'timeout' => min(8, (int) config('services.ai.request_timeout', 8)),
            ]
        );
    }

    private function classifyHttpFailure(
        int $httpStatus,
        string $body,
        ?string $retryAfterHeader,
        string $model,
        int $latencyMs,
        string $apiKey
    ): array {
        $retryAfter = is_numeric($retryAfterHeader) ? (int) $retryAfterHeader : null;
        $decoded = json_decode($body, true);
        $rawMsg = is_array($decoded) ? (string) data_get($decoded, 'error.message', $body) : $body;
        $sanitized = $this->sanitizeError($rawMsg, $apiKey);
        $lower = strtolower($sanitized);

        if ($httpStatus === 401 || $httpStatus === 403 || str_contains($lower, 'api key') || str_contains($lower, 'permission denied')) {
            return $this->failResult($model, $latencyMs, self::STATUS_AUTH_ERROR, false, null, "HTTP {$httpStatus}: Kredensial Gemini tidak valid atau ditolak.");
        }

        if ($httpStatus === 429 || str_contains($lower, 'quota') || str_contains($lower, 'rate limit') || str_contains($lower, 'resource exhausted')) {
            return $this->failResult($model, $latencyMs, self::STATUS_RATE_LIMITED, false, $retryAfter ?: 120, "HTTP {$httpStatus}: Kuota / batas laju Gemini tercapai.");
        }

        if ($httpStatus === 404 || ($httpStatus === 400 && (str_contains($lower, 'model') || str_contains($lower, 'not found') || str_contains($lower, 'not supported')))) {
            return $this->failResult($model, $latencyMs, self::STATUS_MODEL_UNAVAILABLE, false, null, "HTTP {$httpStatus}: Model Gemini '{$model}' tidak tersedia.");
        }

        if ($httpStatus >= 500) {
            return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, $retryAfter, "HTTP {$httpStatus}: Layanan Gemini sedang mengalami gangguan server.");
        }

        return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, $retryAfter, "HTTP {$httpStatus}: {$sanitized}");
    }

    private function failResult(
        string $model,
        int $latencyMs,
        string $status,
        bool $isSafetyRefusal,
        ?int $retryAfterSeconds,
        string $error
    ): array {
        return [
            'success' => false,
            'provider' => $this->name(),
            'model' => $model,
            'text' => null,
            'latency_ms' => $latencyMs,
            'status' => $status,
            'is_safety_refusal' => $isSafetyRefusal,
            'retry_after_seconds' => $retryAfterSeconds,
            'error' => $error,
        ];
    }

    private function sanitizeError(string $message, string $secret): string
    {
        $clean = trim(preg_replace('/\s+/', ' ', $message) ?? $message);
        if ($secret !== '') {
            $clean = str_replace($secret, '[REDACTED]', $clean);
        }

        return mb_substr($clean, 0, 220);
    }
}
