<?php

namespace App\Modules\Integrations\Application;

use App\Modules\Integrations\Domain\Models\IntegrationLog;
use App\Modules\Integrations\Domain\Models\ProviderUsageLog;
use App\Modules\Integrations\Infrastructure\Anthropic\ClaudeClient;
use App\Modules\Integrations\Infrastructure\DeepSeek\DeepSeekClient;
use App\Modules\Integrations\Infrastructure\Dns\DnsOverHttpsClient;
use App\Modules\Integrations\Infrastructure\GooglePlaces\GooglePlacesClient;
use App\Modules\Integrations\Infrastructure\PageSpeed\PageSpeedClient;
use App\Modules\Integrations\Infrastructure\Smtp\SmtpConnectionTester;
use App\Modules\Integrations\Infrastructure\WebRisk\WebRiskClient;

/** Status of every integration WITHOUT exposing credentials (only "set"/"missing"). */
class IntegrationStatusService
{
    public function __construct(
        private readonly GooglePlacesClient $places,
        private readonly PageSpeedClient $pagespeed,
        private readonly ClaudeClient $claude,
        private readonly SmtpConnectionTester $smtp,
        private readonly WebRiskClient $webrisk,
        private readonly DnsOverHttpsClient $doh,
        private readonly DeepSeekClient $deepseek,
        private readonly LlmGateway $llm,
        private readonly BudgetGuard $budget,
    ) {}

    /**
     * Costs of the current month: budgets with spend, and usage grouped by provider + SKU.
     *
     * @return array{month: string, budgets: list<array<string, mixed>>, by_sku: list<array<string, mixed>>, total: float, unpriced_rows: int}
     */
    public function costs(): array
    {
        $rows = ProviderUsageLog::query()->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('provider, sku, unit, SUM(quantity) as quantity, SUM(estimated_cost_usd) as cost, COUNT(*) as calls, SUM(estimated_cost_usd IS NULL) as unpriced')
            ->groupBy('provider', 'sku', 'unit')->orderBy('provider')->get();

        return [
            'month' => now()->format('Y-m'),
            'budgets' => $this->budget->status(),
            'by_sku' => $rows->map(fn ($r) => [
                'provider' => $r->provider, 'sku' => $r->sku, 'unit' => $r->unit, 'quantity' => (int) $r->quantity,
                'cost' => $r->cost !== null ? round((float) $r->cost, 4) : null, 'calls' => (int) $r->calls,
            ])->values()->all(),
            'total' => round((float) $rows->sum('cost'), 4),
            // Rows whose cost is unknown (no price for the SKU): reported, never counted as zero.
            'unpriced_rows' => (int) $rows->sum('unpriced'),
        ];
    }

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        $enabled = [
            'google_places' => (bool) config('google_places.enabled'),
            'pagespeed' => (bool) config('pagespeed.enabled'),
            'anthropic' => (bool) config('anthropic.enabled'),
            'deepseek' => (bool) config('deepseek.enabled'),
            'smtp' => config('mail.default') === 'smtp',
            'webrisk' => (bool) config('webrisk.enabled'),
            'dns_over_https' => (bool) config('dns_over_https.enabled'),
        ];
        $configured = [
            'google_places' => $this->places->isConfigured(),
            'pagespeed' => $this->pagespeed->isConfigured(),
            'anthropic' => $this->claude->isConfigured(),
            'deepseek' => $this->deepseek->isConfigured(),
            'smtp' => $this->smtp->isConfigured(),
            'webrisk' => $this->webrisk->isConfigured(),
            'dns_over_https' => $this->doh->isConfigured(),
        ];
        $details = [
            'google_places' => ['Language' => config('google_places.language'), 'Region' => config('google_places.region'), 'Retention' => config('google_places.retention_days').' days', 'Monthly limit' => (string) settings('discovery.monthly_request_limit', config('google_places.monthly_request_limit'))],
            'pagespeed' => ['Strategies' => 'mobile, desktop', 'Timeout' => config('pagespeed.timeout').' s'],
            'anthropic' => ['Model' => $this->claude->configuredModel(), 'Max tokens' => (string) settings('ai.max_tokens', config('anthropic.max_tokens')), 'Effort' => (string) settings('ai.effort', config('anthropic.effort')), 'API version' => config('anthropic.api_version'), 'Refusal fallback' => config('anthropic.refusal_fallback') ? 'on' : 'off'],
            'deepseek' => ['Active provider' => $this->llm->activeProvider() === 'deepseek' ? 'yes' : 'no', 'Models' => implode(', ', (array) config('deepseek.available_models')), 'Timeout' => config('deepseek.timeout').' s'],
            'webrisk' => ['Threat types' => implode(', ', (array) config('webrisk.threat_types')), 'Timeout' => config('webrisk.timeout').' s'],
            'dns_over_https' => ['Endpoint' => (string) config('dns_over_https.endpoint'), 'Use' => 'DNSSEC check only'],
            'smtp' => ['Mailer' => (string) config('mail.default'), 'Host' => (string) (config('mail.mailers.smtp.host') ?: '—'), 'Port' => (string) config('mail.mailers.smtp.port'), 'From' => (string) (config('mail.from.address') ?: '—')],
        ];

        return collect(config('integrations.providers'))->map(function (array $meta, string $key) use ($enabled, $configured, $details) {
            $logs = IntegrationLog::query()->where('provider', $key);
            $lastSuccess = (clone $logs)->where('success', true)->latest('created_at')->first();
            $lastError = (clone $logs)->where('success', false)->latest('created_at')->first();

            return [
                'key' => $key,
                'label' => $meta['label'],
                'module' => $meta['module'],
                'enabled' => $enabled[$key] ?? false,
                'configured' => $configured[$key] ?? false,
                // Only presence is reported, never values.
                // Read through config: env() returns null in production once the configuration is cached.
                'env' => collect($meta['env'])->map(fn (string $configKey, string $var) => ['name' => $var, 'set' => filled(config($configKey))])->values(),
                'details' => $details[$key] ?? [],
                'last_success_at' => $lastSuccess?->created_at?->toIso8601String(),
                'last_error_at' => $lastError?->created_at?->toIso8601String(),
                'last_error' => $lastError?->error_message,
                'requests_24h' => (clone $logs)->where('created_at', '>=', now()->subDay())->count(),
                'failures_24h' => (clone $logs)->where('success', false)->where('created_at', '>=', now()->subDay())->count(),
                'usage_month' => ProviderUsageLog::query()->where('provider', $key)->where('created_at', '>=', now()->startOfMonth())
                    ->selectRaw('unit, SUM(quantity) as quantity, SUM(estimated_cost_usd) as cost')->groupBy('unit')->get()
                    ->map(fn ($r) => ['unit' => $r->unit, 'quantity' => (int) $r->quantity, 'cost' => $r->cost !== null ? round((float) $r->cost, 4) : null]),
                'testable' => in_array($key, ['anthropic', 'smtp'], true),
            ];
        })->values()->all();
    }
}
