<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationResult;
use App\Modules\Integrations\Infrastructure\Anthropic\ClaudeClient;
use App\Modules\Integrations\Infrastructure\DeepSeek\DeepSeekClient;
use InvalidArgumentException;

/**
 * StructuredGeneratorInterface used by the application: delegates to the provider
 * selected in Settings › AI (default DeepSeek) and resolves the analysis tier into
 * model / reasoning / max tokens (config/llm.php). Explicit values in the request win.
 * Before the paid call, BudgetGuard checks the monthly budgets with a worst-case estimate.
 */
class LlmGateway implements StructuredGeneratorInterface
{
    public function __construct(
        private readonly DeepSeekClient $deepseek,
        private readonly ClaudeClient $claude,
        private readonly BudgetGuard $budget,
        private readonly PriceBook $prices,
    ) {}

    public function generate(StructuredGenerationRequest $request): StructuredGenerationResult
    {
        $client = $this->client();
        $resolved = $this->resolve($request, $client->providerName());
        $this->budget->assertCanSpend($client->providerName(), $this->estimateCost($client->providerName(), $resolved));

        return $client->generate($resolved);
    }

    public function providerName(): string
    {
        return $this->client()->providerName();
    }

    public function isConfigured(): bool
    {
        return $this->client()->isConfigured();
    }

    public function activeProvider(): string
    {
        $provider = (string) (function_exists('settings') ? settings('ai.provider', config('llm.default_provider')) : config('llm.default_provider'));

        return array_key_exists($provider, (array) config('llm.providers')) ? $provider : (string) config('llm.default_provider');
    }

    public function client(?string $provider = null): StructuredGeneratorInterface
    {
        return match ($provider ?? $this->activeProvider()) {
            DeepSeekClient::PROVIDER => $this->deepseek,
            ClaudeClient::PROVIDER => $this->claude,
            default => throw new InvalidArgumentException("Unknown LLM provider [{$provider}]"),
        };
    }

    /** @return array{model: ?string, thinking: bool, effort: ?string, max_tokens: int} */
    public function tierSettings(string $provider, string $tier): array
    {
        $config = config("llm.tiers.{$provider}.{$tier}") ?? config("llm.tiers.{$provider}.".config('llm.default_tier'));
        if ($provider === ClaudeClient::PROVIDER && ($config['model'] ?? null) === null) {
            $config['model'] = $this->claude->configuredModel();
        }

        return [
            'model' => $config['model'] ?? null,
            'thinking' => (bool) ($config['thinking'] ?? false),
            'effort' => $config['effort'] ?? null,
            'max_tokens' => (int) ($config['max_tokens'] ?? 8000),
        ];
    }

    public function resolve(StructuredGenerationRequest $request, string $provider): StructuredGenerationRequest
    {
        $tier = $request->tier ?? (string) (function_exists('settings') ? settings('ai.default_tier', config('llm.default_tier')) : config('llm.default_tier'));
        $t = $this->tierSettings($provider, $tier);

        return $request->with([
            'tier' => $tier,
            'model' => $request->model ?? $t['model'],
            'maxTokens' => $request->maxTokens ?? $t['max_tokens'],
            'effort' => $request->effort ?? $t['effort'],
            'thinking' => $request->thinking ?? $t['thinking'],
        ]);
    }

    /** Worst case: whole prompt as uncached input (≈ 4 characters per token) + max output tokens. */
    public function estimateCost(string $provider, StructuredGenerationRequest $request): float
    {
        $model = (string) $request->model;
        $inputTokens = (int) ceil((mb_strlen($request->system) + mb_strlen($request->prompt) + mb_strlen((string) json_encode($request->schema))) / 4);
        $in = $this->prices->unitCost($provider, "{$model}:input") ?? 0.0;
        $out = $this->prices->unitCost($provider, "{$model}:output") ?? 0.0;

        return round($inputTokens * $in + (int) $request->maxTokens * $out, 6);
    }
}
