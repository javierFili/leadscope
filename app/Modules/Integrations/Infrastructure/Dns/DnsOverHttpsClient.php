<?php

namespace App\Modules\Integrations\Infrastructure\Dns;

use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Domain\Exceptions\IntegrationDisabledException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use Illuminate\Http\Client\PendingRequest;

/** JSON DNS-over-HTTPS (RFC 8484 JSON flavour: Cloudflare / Google). Used for DNSSEC only. */
class DnsOverHttpsClient
{
    public const PROVIDER = 'dns_over_https';

    public function __construct(private readonly IntegrationHttpClient $http) {}

    public function isConfigured(): bool
    {
        return (bool) config('dns_over_https.enabled') && filled(config('dns_over_https.endpoint'));
    }

    /** @return array{status: int, ad: bool, answers: list<array{type: int, data: string}>} */
    public function query(string $name, string $type): array
    {
        if (! $this->isConfigured()) {
            throw IntegrationDisabledException::for(self::PROVIDER);
        }
        $endpoint = (string) config('dns_over_https.endpoint');
        $sent = $this->http->send(self::PROVIDER, 'query_'.strtolower($type), fn (PendingRequest $r) => $r->withHeaders(['Accept' => 'application/dns-json'])
            ->get($endpoint, ['name' => $name, 'type' => $type, 'do' => 'true']), [
                'timeout' => (int) config('dns_over_https.timeout', 8), 'rate_limit_per_minute' => (int) config('dns_over_https.rate_limit_per_minute', 60),
                'retries' => 2, 'method' => 'GET', 'url' => $endpoint,
            ]);
        $json = $sent->response->json();
        if (! is_array($json) || ! isset($json['Status'])) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'invalid DNS JSON');
        }

        return [
            'status' => (int) $json['Status'],
            'ad' => (bool) ($json['AD'] ?? false),
            'answers' => array_map(fn ($a) => ['type' => (int) ($a['type'] ?? 0), 'data' => (string) ($a['data'] ?? '')], (array) ($json['Answer'] ?? [])),
        ];
    }
}
