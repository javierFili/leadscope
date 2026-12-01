<?php

namespace App\Modules\Integrations\Infrastructure\Anthropic;

use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Application\PriceBook;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationResult;
use App\Modules\Integrations\Domain\Exceptions\IntegrationDisabledException;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\IntegrationNotConfiguredException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use Illuminate\Http\Client\PendingRequest;

/** Anthropic Messages API client (Laravel HTTP Client, Structured Outputs). */
class ClaudeClient implements StructuredGeneratorInterface
{
    public const PROVIDER = 'anthropic';

    public function __construct(
        private readonly IntegrationHttpClient $http,
        private readonly ClaudeRequestBuilder $builder,
        private readonly ClaudeResponseParser $parser,
        private readonly ClaudeSchemaValidator $validator,
        private readonly ClaudeExceptionHandler $errors,
        private readonly UsageRecorder $usage,
        private readonly PriceBook $prices,
    ) {}

    public function providerName(): string
    {
        return self::PROVIDER;
    }

    public function isConfigured(): bool
    {
        return (bool) config('anthropic.enabled') && filled(config('anthropic.api_key'));
    }

    public function configuredModel(): string
    {
        return (string) (function_exists('settings') ? settings('ai.model', config('anthropic.model')) : config('anthropic.model'));
    }

    public function generate(StructuredGenerationRequest $request): StructuredGenerationResult
    {
        if (! config('anthropic.enabled')) {
            throw IntegrationDisabledException::for(self::PROVIDER);
        }
        if (blank(config('anthropic.api_key'))) {
            throw IntegrationNotConfiguredException::for(self::PROVIDER, 'Missing ANTHROPIC_API_KEY.');
        }

        $model = $request->model ?? $this->configuredModel();
        $maxTokens = $request->maxTokens ?? (int) settings('ai.max_tokens', config('anthropic.max_tokens'));
        $effort = $request->effort ?? (string) settings('ai.effort', config('anthropic.effort'));
        ['payload' => $payload, 'headers' => $headers] = $this->builder->build($request, $model, $maxTokens, $effort);
        $url = config('anthropic.base_url').'/messages';

        try {
            $sent = $this->http->send(self::PROVIDER, $request->operation, fn (PendingRequest $r) => $r->withHeaders($headers)->post($url, $payload), [
                'timeout' => (int) config('anthropic.timeout', 120),
                'rate_limit_per_minute' => (int) config('anthropic.rate_limit_per_minute', 20),
                'retries' => 2,
                'method' => 'POST',
                'url' => $url,
            ]);
        } catch (IntegrationException $e) {
            throw $this->errors->handle($e);
        }

        $body = $sent->response->json();
        if (! is_array($body)) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'response body is not JSON');
        }
        $parsed = $this->parser->parse($body);

        $this->recordUsage($request->operation, $parsed['model'] ?: $model, $parsed['input_tokens'], $parsed['output_tokens'], $sent->log->id);

        $errors = $this->validator->validate($parsed['data'], $request->schema);
        if ($errors) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'schema validation failed: '.implode('; ', array_slice($errors, 0, 5)));
        }

        return new StructuredGenerationResult(
            data: $parsed['data'],
            model: $parsed['model'] ?: $model,
            inputTokens: $parsed['input_tokens'],
            outputTokens: $parsed['output_tokens'],
            stopReason: $parsed['stop_reason'],
            durationMs: $sent->durationMs,
            requestId: $parsed['id'],
            servedByFallback: $parsed['fallback'],
        );
    }

    /** Lightweight credential check (Models API, no generation cost). */
    public function ping(): array
    {
        if (! $this->isConfigured()) {
            return ['ok' => false, 'message' => 'ANTHROPIC_API_KEY is not configured.'];
        }
        try {
            $url = config('anthropic.base_url').'/models/'.$this->configuredModel();
            $this->http->send(self::PROVIDER, 'ping', fn (PendingRequest $r) => $r->withHeaders([
                'x-api-key' => (string) config('anthropic.api_key'),
                'anthropic-version' => (string) config('anthropic.api_version'),
            ])->get($url), ['timeout' => 15, 'retries' => 1, 'method' => 'GET', 'url' => $url]);

            return ['ok' => true, 'message' => 'API key valid and model '.$this->configuredModel().' available.'];
        } catch (IntegrationException $e) {
            return ['ok' => false, 'message' => $this->errors->handle($e)->getMessage()];
        }
    }

    /**
     * Prices come from provider_prices (SKU "<model>:input" / "<model>:output"); the static
     * table in config/anthropic.php is only a fallback when the SKU is not priced.
     */
    private function recordUsage(string $operation, string $model, ?int $input, ?int $output, int $logId): void
    {
        $price = config("anthropic.pricing.{$model}");
        foreach (['input' => $input, 'output' => $output] as $kind => $tokens) {
            if ($tokens === null) {
                continue;
            }
            $sku = "{$model}:{$kind}";
            $fallback = ! $this->prices->price(self::PROVIDER, $sku) && $price ? $tokens / 1_000_000 * $price[$kind] : null;
            $this->usage->record(self::PROVIDER, $operation, "{$kind}_tokens", $tokens, $fallback, $model, $logId, $sku);
        }
    }
}
