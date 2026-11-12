<?php

namespace App\Modules\Integrations\Infrastructure\Anthropic;

use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;

/** Builds Messages API payloads with Structured Outputs (output_config.format = json_schema). */
class ClaudeRequestBuilder
{
    public function __construct(private readonly ClaudeSchemaValidator $schemas) {}

    /**
     * @return array{payload: array<string, mixed>, headers: array<string, string>}
     */
    public function build(StructuredGenerationRequest $request, string $model, int $maxTokens, string $effort): array
    {
        // Note: temperature/top_p/top_k are intentionally not sent (rejected by API version 2026-10-21).
        $payload = [
            'model' => $model,
            'max_tokens' => $maxTokens,
            'system' => $request->system,
            'messages' => [
                ['role' => 'user', 'content' => $request->prompt],
            ],
            'output_config' => [
                'effort' => $effort,
                'format' => [
                    'type' => 'json_schema',
                    'schema' => $this->schemas->forApi($request->schema),
                ],
            ],
        ];

        $headers = [
            'x-api-key' => (string) config('anthropic.api_key'),
            'anthropic-version' => (string) config('anthropic.api_version'),
            'content-type' => 'application/json',
        ];

        if (config('anthropic.refusal_fallback') && in_array($model, (array) config('anthropic.refusal_fallback_models'), true)) {
            $headers['anthropic-beta'] = (string) config('anthropic.refusal_fallback_beta');
            $payload['fallbacks'] = 'default';
        }

        return ['payload' => $payload, 'headers' => $headers];
    }
}
