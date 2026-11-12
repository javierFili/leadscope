<?php

namespace App\Modules\Integrations\Infrastructure\GooglePlaces;

use App\Modules\Integrations\Application\IntegrationHttpClient;
use App\Modules\Integrations\Application\UsageRecorder;
use App\Modules\Integrations\Domain\Exceptions\IntegrationDisabledException;
use App\Modules\Integrations\Domain\Exceptions\IntegrationNotConfiguredException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use Illuminate\Http\Client\PendingRequest;

/**
 * Google Places API (New) — https://places.googleapis.com/v1
 * Only the fields listed in config('google_places.field_masks') are requested.
 */
class GooglePlacesClient
{
    public const PROVIDER = 'google_places';

    public function __construct(
        private readonly IntegrationHttpClient $http,
        private readonly UsageRecorder $usage,
    ) {}

    public function isConfigured(): bool
    {
        return (bool) config('google_places.enabled') && filled(config('google_places.api_key'));
    }

    /** @param array<string, mixed> $body places:searchText request body */
    public function textSearch(array $body): array
    {
        return $this->post('places:searchText', 'text_search', $body, config('google_places.field_masks.search'));
    }

    /** @param array<string, mixed> $body places:searchNearby request body */
    public function nearbySearch(array $body): array
    {
        $mask = array_values(array_filter(config('google_places.field_masks.search'), fn ($f) => $f !== 'nextPageToken'));

        return $this->post('places:searchNearby', 'nearby_search', $body, $mask);
    }

    public function placeDetails(string $placeId, ?string $language = null): array
    {
        $this->ensureAvailable();
        if (! preg_match('/^[A-Za-z0-9_-]{10,300}$/', $placeId)) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'invalid place id');
        }
        $url = config('google_places.base_url').'/places/'.$placeId;
        $sent = $this->http->send(self::PROVIDER, 'place_details', fn (PendingRequest $r) => $this->authorize($r, config('google_places.field_masks.details'))
            ->get($url, ['languageCode' => $language ?? config('google_places.language')]), $this->options('GET', $url));
        $this->usage->record(self::PROVIDER, 'place_details', 'request', 1, integrationLogId: $sent->log->id);

        return $this->decode($sent->response->json());
    }

    /** @param list<string> $fieldMask */
    private function post(string $path, string $operation, array $body, array $fieldMask): array
    {
        $this->ensureAvailable();
        $url = config('google_places.base_url').'/'.$path;
        $sent = $this->http->send(self::PROVIDER, $operation, fn (PendingRequest $r) => $this->authorize($r, $fieldMask)->post($url, $body), $this->options('POST', $url));
        $this->usage->record(self::PROVIDER, $operation, 'request', 1, integrationLogId: $sent->log->id);

        return $this->decode($sent->response->json());
    }

    private function authorize(PendingRequest $request, array $fieldMask): PendingRequest
    {
        return $request->withHeaders([
            'X-Goog-Api-Key' => (string) config('google_places.api_key'),
            'X-Goog-FieldMask' => implode(',', $fieldMask),
        ]);
    }

    private function options(string $method, string $url): array
    {
        return [
            'timeout' => (int) config('google_places.timeout', 20),
            'rate_limit_per_minute' => (int) config('google_places.rate_limit_per_minute', 60),
            'method' => $method,
            'url' => $url,
        ];
    }

    private function decode(mixed $json): array
    {
        if (! is_array($json)) {
            throw ProviderResponseException::invalid(self::PROVIDER, 'response is not a JSON object', true);
        }

        return $json;
    }

    public function ensureAvailable(): void
    {
        if (! config('google_places.enabled')) {
            throw IntegrationDisabledException::for(self::PROVIDER);
        }
        if (blank(config('google_places.api_key'))) {
            throw IntegrationNotConfiguredException::for(self::PROVIDER, 'Missing GOOGLE_PLACES_API_KEY.');
        }
    }
}
