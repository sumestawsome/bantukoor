<?php

namespace App\Services\AI\Providers;

use App\Models\SystemSetting;
use App\Services\AI\Contracts\AiProviderInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

class GroqProvider implements AiProviderInterface
{
    public function name(): string
    {
        return 'groq';
    }

    public function isEnabled(): bool
    {
        return filter_var(
            SystemSetting::get('groq_enabled', config('services.groq.enabled', true)),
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
            'groq_model',
            (string) config('services.groq.chat_model', config('services.groq.model', 'openai/gpt-oss-120b'))
        ) ?: 'openai/gpt-oss-120b';
    }

    private function getApiKey(): string
    {
        return SystemSetting::getSecret('groq_api_key', (string) config('services.groq.key', ''));
    }

    public function generateText(string $systemPrompt, string $userPrompt, array $options = []): array
    {
        $model = trim((string) ($options['model'] ?? $this->getModel())) ?: 'llama-3.3-70b-versatile';
        $apiKey = $this->getApiKey();

        if (! $this->isEnabled()) {
            return $this->failResult($model, 0, self::STATUS_DISABLED, false, null, 'Provider Groq dinonaktifkan.');
        }

        if ($apiKey === '') {
            return $this->failResult($model, 0, self::STATUS_NOT_CONFIGURED, false, null, 'API key Groq belum dikonfigurasi.');
        }

        $connectTimeout = (int) ($options['connect_timeout'] ?? config('services.ai.connect_timeout', 3));
        $requestTimeout = (int) ($options['timeout'] ?? config('services.ai.request_timeout', 8));
        $temperature = (float) ($options['temperature'] ?? 0.2);
        $maxTokens = (int) ($options['max_tokens'] ?? 450);

        $messages = [];
        if (trim($systemPrompt) !== '') {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }
        $messages[] = ['role' => 'user', 'content' => $userPrompt];

        $body = [
            'model' => $model,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
            'messages' => $messages,
        ];
        if (str_contains(strtolower($model), 'gpt-oss')) {
            $body['reasoning_effort'] = 'low';
        }

        $started = microtime(true);

        try {
            $response = Http::withToken($apiKey)
                ->connectTimeout($connectTimeout)
                ->timeout($requestTimeout)
                ->post('https://api.groq.com/openai/v1/chat/completions', $body);

            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            if (! $response->successful()) {
                return $this->classifyHttpFailure($response->status(), $response->body(), $response->header('Retry-After'), $model, $latencyMs, $apiKey);
            }

            $json = $response->json();
            if (! is_array($json)) {
                return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, null, 'Respons JSON Groq tidak valid.');
            }

            $finishReason = (string) data_get($json, 'choices.0.finish_reason', '');
            if (strtolower($finishReason) === 'content_filter') {
                return $this->failResult($model, $latencyMs, self::STATUS_CONTENT_SAFETY, true, null, 'Permintaan ditolak oleh kebijakan keamanan konten.');
            }

            $text = trim((string) data_get($json, 'choices.0.message.content', ''));
            if ($text === '') {
                return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, null, 'Groq mengembalikan teks kosong.');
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

            return $this->failResult($model, $latencyMs, self::STATUS_TIMEOUT, false, null, 'Koneksi / timeout ke Groq API: '.$this->sanitizeError($e->getMessage(), $apiKey));
        } catch (\Throwable $e) {
            $latencyMs = (int) round((microtime(true) - $started) * 1000);

            return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, null, 'Kesalahan internal Groq client: '.$this->sanitizeError($e->getMessage(), $apiKey));
        }
    }

    public function healthCheck(): array
    {
        return $this->generateText(
            'Respond only with OK.',
            'OK',
            [
                'max_tokens' => 64,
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
        $errCode = is_array($decoded) ? strtolower((string) data_get($decoded, 'error.code', '')) : '';
        $sanitized = $this->sanitizeError($rawMsg, $apiKey);
        $lower = strtolower($sanitized);

        if ($httpStatus === 401 || $httpStatus === 403 || str_contains($lower, 'invalid api key')) {
            return $this->failResult($model, $latencyMs, self::STATUS_AUTH_ERROR, false, null, "HTTP {$httpStatus}: API key Groq tidak valid.");
        }

        if ($httpStatus === 429 || str_contains($lower, 'rate limit') || str_contains($lower, 'quota')) {
            return $this->failResult($model, $latencyMs, self::STATUS_RATE_LIMITED, false, $retryAfter ?: 90, "HTTP {$httpStatus}: Batas laju / kuota Groq tercapai.");
        }

        if ($httpStatus === 404 || $errCode === 'model_not_found' || str_contains($lower, 'decommissioned') || str_contains($lower, 'does not exist')) {
            return $this->failResult($model, $latencyMs, self::STATUS_MODEL_UNAVAILABLE, false, null, "HTTP {$httpStatus}: Model Groq '{$model}' tidak tersedia.");
        }

        if ($httpStatus >= 500) {
            return $this->failResult($model, $latencyMs, self::STATUS_UNAVAILABLE, false, $retryAfter, "HTTP {$httpStatus}: Layanan Groq sedang gangguan server.");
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
