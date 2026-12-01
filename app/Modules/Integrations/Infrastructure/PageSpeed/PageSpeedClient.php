<?php

namespace App\Modules\Integrations\Infrastructure\PageSpeed;

use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Integrations\Domain\Exceptions\IntegrationDisabledException;
use App\Modules\Integrations\Domain\Exceptions\IntegrationNotConfiguredException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use Illuminate\Http\Client\PendingRequest;

/** Google PageSpeed Insights API v5 (runPagespeed). Google fetches the URL, not this server. */
class PageSpeedClient
{
    public const PROVIDER = 'pagespeed';

    /** Seconds available for the HTTP attempts of one strategy run (job timeout minus margin). */
    public const REQUEST_BUDGET_SECONDS = 160;

    public function __construct(
        private readonly IntegrationHttpClient $http,
        private readonly UsageRecorder $usage,
    ) {}

    public function isConfigured(): bool
    {
        return (bool) config('pagespeed.enabled') && filled(config('pagespeed.api_key'));
    }

    /**
     * @param  list<string>  $categories  PERFORMANCE | ACCESSIBILITY | BEST_PRACTICES | SEO
     * @return array<string, mixed> decoded PSI response
     */
    public function run(string $url, string $strategy, array $categories, ?string $locale = null, ?int $timeout = null): array
    {
        if (! config('pagespeed.enabled')) {
            throw IntegrationDisabledException::for(self::PROVIDER);
        }
        if (blank(config('pagespeed.api_key'))) {
            throw IntegrationNotConfiguredException::for(self::PROVIDER, 'Missing PAGESPEED_API_KEY.');
        }

        // PSI expects repeated `category=` parameters (not category[0]=).
        $query = http_build_query(['url' => $url, 'strategy' => $strategy, 'locale' => $locale ?? config('pagespeed.locale'), 'key' => config('pagespeed.api_key')])
            .'&'.implode('&', array_map(fn ($c) => 'category='.urlencode($c), $categories));
        $endpoint = config('pagespeed.endpoint');

        $timeout ??= (int) config('pagespeed.timeout', 90);
        $sent = $this->http->send(self::PROVIDER, "run_{$strategy}", fn (PendingRequest $r) => $r->get($endpoint.'?'.$query), [
            'timeout' => $timeout,
            'rate_limit_per_minute' => (int) config('pagespeed.rate_limit_per_minute', 20),
            // In-request attempts must fit in the queued job's time limit (RunPageSpeedStrategyJob::$timeout = 175 s);
            // otherwise the worker is killed. With the default 90 s timeout this is 1 attempt: the job itself
            // retries later (backoff 60 s / 180 s), which also suits PageSpeed's transient overloads better.
            'retries' => max(1, min(2, intdiv(self::REQUEST_BUDGET_SECONDS, max(1, $timeout + 10)))),
            'method' => 'GET',
            'url' => $endpoint,
        ]);
        $this->usage->record(self::PROVIDER, "run_{$strategy}", 'request', 1, integrationLogId: $sent->log->id, sku: 'pagespeed_run');

        $json = $sent->response->json();
        if (! is_array($json) || ! isset($json['lighthouseResult'])) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'missing lighthouseResult');
        }

        return $json;
    }
}
