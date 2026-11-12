<?php

namespace App\Modules\Integrations\Infrastructure\WebRisk;

use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Integrations\Domain\Exceptions\IntegrationDisabledException;
use App\Modules\Integrations\Domain\Exceptions\IntegrationNotConfiguredException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use Illuminate\Http\Client\PendingRequest;

/** Google Web Risk API v1 uris:search (lookup of one URL against Google threat lists). */
class WebRiskClient
{
    public const PROVIDER = 'webrisk';

    public function __construct(private readonly IntegrationHttpClient $http, private readonly UsageRecorder $usage) {}

    public function isConfigured(): bool
    {
        return (bool) config('webrisk.enabled') && filled(config('webrisk.api_key'));
    }

    /** @return list<string> threat types (empty = not listed) */
    public function search(string $uri): array
    {
        if (! config('webrisk.enabled')) {
            throw IntegrationDisabledException::for(self::PROVIDER);
        }
        if (blank(config('webrisk.api_key'))) {
            throw IntegrationNotConfiguredException::for(self::PROVIDER, 'Missing GOOGLE_WEB_RISK_API_KEY.');
        }
        $query = http_build_query(['uri' => $uri, 'key' => config('webrisk.api_key')])
            .'&'.implode('&', array_map(fn ($t) => 'threatTypes='.urlencode($t), (array) config('webrisk.threat_types')));
        $endpoint = (string) config('webrisk.endpoint');

        $sent = $this->http->send(self::PROVIDER, 'uris_search', fn (PendingRequest $r) => $r->get($endpoint.'?'.$query), [
            'timeout' => (int) config('webrisk.timeout', 10), 'rate_limit_per_minute' => (int) config('webrisk.rate_limit_per_minute', 30),
            'retries' => 2, 'method' => 'GET', 'url' => $endpoint,
        ]);
        $this->usage->record(self::PROVIDER, 'uris_search', 'request', 1, integrationLogId: $sent->log->id);
        $json = $sent->response->json();
        if (! is_array($json)) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'invalid JSON');
        }

        return array_values(array_filter((array) ($json['threat']['threatTypes'] ?? []), 'is_string'));
    }
}
