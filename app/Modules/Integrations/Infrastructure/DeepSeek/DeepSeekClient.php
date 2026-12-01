<?php

namespace App\Modules\Integrations\Infrastructure\DeepSeek;

use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationResult;
use App\Modules\Integrations\Domain\Exceptions\IntegrationDisabledException;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\IntegrationNotConfiguredException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use App\Modules\Integrations\Domain\Exceptions\RateLimitedException;
use App\Modules\Integrations\Infrastructure\Anthropic\ClaudeSchemaValidator;
use Illuminate\Http\Client\PendingRequest;

/**
 * DeepSeek Chat Completions client (JSON output mode). DeepSeek has no strict
 * schema mode, so the full JSON Schema (including the constraints) is put in the
 * system prompt and the answer is validated locally with the same validator used
 * for Claude: an answer that does not validate is rejected, never "fixed".
 */
class DeepSeekClient implements StructuredGeneratorInterface
{
    public const PROVIDER = 'deepseek';

    public function __construct(
        private readonly IntegrationHttpClient $http,
        private readonly ClaudeSchemaValidator $validator,
        private readonly UsageRecorder $usage,
    ) {}

    public function providerName(): string
    {
        return self::PROVIDER;
    }

    public function isConfigured(): bool
    {
        return (bool) config('deepseek.enabled') && filled(config('deepseek.api_key'));
    }

    public function generate(StructuredGenerationRequest $request): StructuredGenerationResult
    {
        if (! config('deepseek.enabled')) {
            throw IntegrationDisabledException::for(self::PROVIDER);
        }
        if (blank(config('deepseek.api_key'))) {
            throw IntegrationNotConfiguredException::for(self::PROVIDER, 'Missing DEEPSEEK_API_KEY.');
        }

        $model = $request->model ?? 'deepseek-v4-pro';
        $payload = $this->payload($request, $model);
        $url = rtrim((string) config('deepseek.base_url'), '/').'/chat/completions';

        try {
            $sent = $this->http->send(self::PROVIDER, $request->operation, fn (PendingRequest $r) => $r->withToken((string) config('deepseek.api_key'))->post($url, $payload), [
                'timeout' => (int) config('deepseek.timeout', 150),
                'rate_limit_per_minute' => (int) config('deepseek.rate_limit_per_minute', 20),
                'retries' => 2,
                'method' => 'POST',
                'url' => $url,
            ]);
        } catch (IntegrationException $e) {
            throw $this->translate($e);
        }

        $body = $sent->response->json();
        if (! is_array($body)) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'response body is not JSON', true);
        }
        $this->recordUsage($request->operation, $model, $body['usage'] ?? [], $sent->log->id);

        $choice = $body['choices'][0] ?? null;
        $finish = (string) ($choice['finish_reason'] ?? '');
        $content = trim((string) ($choice['message']['content'] ?? ''));
        match ($finish) {
            'length' => throw ProviderResponseException::invalid(self::PROVIDER, 'the answer was truncated (max tokens reached)'),
            'content_filter' => throw ProviderResponseException::invalid(self::PROVIDER, 'the answer was blocked by the provider content filter'),
            'insufficient_system_resource', 'aborted' => throw ProviderResponseException::invalid(self::PROVIDER, "generation stopped ($finish)", true),
            default => null,
        };
        if ($content === '') {
            // Documented JSON-mode quirk: blank content with finish_reason "stop". Retrying usually works.
            throw ProviderResponseException::invalid(self::PROVIDER, 'empty answer', true);
        }

        $data = json_decode($this->stripFences($content), true);
        if (! is_array($data)) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'the answer is not a JSON object');
        }
        $errors = $this->validator->validate($data, $request->schema);
        if ($errors) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'schema validation failed: '.implode('; ', array_slice($errors, 0, 5)));
        }

        $usage = $body['usage'] ?? [];

        return new StructuredGenerationResult(
            data: $data,
            model: (string) ($body['model'] ?? $model),
            inputTokens: isset($usage['prompt_tokens']) ? (int) $usage['prompt_tokens'] : null,
            outputTokens: isset($usage['completion_tokens']) ? (int) $usage['completion_tokens'] : null,
            stopReason: $finish ?: 'stop',
            durationMs: $sent->durationMs,
            requestId: isset($body['id']) ? (string) $body['id'] : null,
        );
    }

    /** @return array<string, mixed> */
    public function payload(StructuredGenerationRequest $request, string $model): array
    {
        $schema = json_encode($request->schema, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $system = $request->system."\n\nOUTPUT FORMAT: answer with ONE json object and nothing else (no markdown, no comments). "
            .'The json object MUST validate against this JSON Schema, including every required property, enum value, '
            ."length and item-count limit:\n<json_schema>\n{$schema}\n</json_schema>";

        $thinking = $request->thinking ?? false;
        $payload = [
            'model' => $model,
            'messages' => [
                ['role' => 'system', 'content' => $system],
                ['role' => 'user', 'content' => $request->prompt],
            ],
            'response_format' => ['type' => 'json_object'],
            'max_tokens' => $request->maxTokens ?? 8000,
            'stream' => false,
            'thinking' => ['type' => $thinking ? 'enabled' : 'disabled'],
        ];
        if ($thinking) {
            $payload['reasoning_effort'] = match ($request->effort) {
                'low' => 'low',
                'xhigh', 'max' => 'max',
                default => 'high',
            };
        }

        return $payload;
    }

    /** @param array<string, mixed> $usage */
    private function recordUsage(string $operation, string $model, array $usage, int $logId): void
    {
        $hit = (int) ($usage['prompt_cache_hit_tokens'] ?? 0);
        $miss = (int) ($usage['prompt_cache_miss_tokens'] ?? max(0, (int) ($usage['prompt_tokens'] ?? 0) - $hit));
        $out = (int) ($usage['completion_tokens'] ?? 0);
        if ($miss > 0) {
            $this->usage->record(self::PROVIDER, $operation, 'input_tokens', $miss, model: $model, integrationLogId: $logId, sku: "{$model}:input");
        }
        if ($hit > 0) {
            $this->usage->record(self::PROVIDER, $operation, 'cache_read_tokens', $hit, model: $model, integrationLogId: $logId, sku: "{$model}:input_cache_hit");
        }
        if ($out > 0) {
            $this->usage->record(self::PROVIDER, $operation, 'output_tokens', $out, model: $model, integrationLogId: $logId, sku: "{$model}:output");
        }
    }

    private function stripFences(string $content): string
    {
        return preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $content) ?? $content;
    }

    private function translate(IntegrationException $e): IntegrationException
    {
        if ($e instanceof RateLimitedException) {
            return $e;
        }
        $message = match ($e->statusCode) {
            400, 422 => 'DeepSeek rejected the request (HTTP '.$e->statusCode.'). Check the model and the analysis schema. '.$e->getMessage(),
            401 => 'DeepSeek authentication failed: DEEPSEEK_API_KEY is invalid.',
            402 => 'The DeepSeek account has no balance left. Top it up in the DeepSeek platform and retry the analysis.',
            429 => 'DeepSeek rate limit reached. The job will retry later.',
            500, 503, 504 => 'DeepSeek is temporarily unavailable. The job will retry later.',
            default => $e->getMessage(),
        };

        return new IntegrationException($message, self::PROVIDER, $e->retryable, $e->statusCode, $e->errorType, $e);
    }
}
