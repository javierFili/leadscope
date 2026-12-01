<?php

namespace App\Modules\Integrations\Console;

use App\Modules\Integrations\Application\LlmGateway;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Infrastructure\PageSpeed\PageSpeedClient;
use Illuminate\Console\Command;
use Throwable;

/**
 * REAL, minimal check of configured providers after a deployment (never run by the test-suite).
 * Each check makes one small call that may be billed (fractions of a cent).
 */
class IntegrationsSmokeCommand extends Command
{
    protected $signature = 'integrations:smoke {--provider=* : deepseek, anthropic, pagespeed (default: the active LLM provider)} {--force : do not ask for confirmation}';

    protected $description = 'Make one minimal REAL call per provider to verify credentials and response parsing (may cost a fraction of a cent).';

    public function handle(LlmGateway $llm, PageSpeedClient $pagespeed): int
    {
        $providers = $this->option('provider') ?: [$llm->activeProvider()];
        if (! $this->option('force') && ! $this->confirm('This makes REAL provider calls ('.implode(', ', $providers).'). Continue?')) {
            return self::SUCCESS;
        }

        $failed = 0;
        foreach ($providers as $provider) {
            try {
                $message = match ($provider) {
                    'deepseek', 'anthropic' => $this->llm($llm, $provider),
                    'pagespeed' => $this->pagespeed($pagespeed),
                    default => throw new \InvalidArgumentException("Unknown provider [{$provider}]"),
                };
                $this->components->info("{$provider}: OK — {$message}");
            } catch (IntegrationException|Throwable $e) {
                $failed++;
                $this->components->error("{$provider}: FAILED — ".$e->getMessage());
            }
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function llm(LlmGateway $llm, string $provider): string
    {
        $schema = ['type' => 'object', 'additionalProperties' => false, 'required' => ['status'], 'properties' => ['status' => ['type' => 'string', 'enum' => ['ok']]]];
        $request = $llm->resolve(new StructuredGenerationRequest(
            system: 'You are a health check. Reply with the required json.',
            prompt: 'Return {"status": "ok"} as json.',
            schema: $schema,
            operation: 'smoke_test',
            maxTokens: 200,
            tier: 'basic',
        ), $provider);
        $result = $llm->client($provider)->generate($request);

        return "model {$result->model}, {$result->inputTokens} in / {$result->outputTokens} out tokens, {$result->durationMs} ms";
    }

    private function pagespeed(PageSpeedClient $pagespeed): string
    {
        $pagespeed->run('https://example.com/', 'mobile', ['PERFORMANCE']);

        return 'Lighthouse result received for https://example.com/ (mobile)';
    }
}
