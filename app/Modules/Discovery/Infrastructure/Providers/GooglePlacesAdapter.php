<?php

namespace App\Modules\Discovery\Infrastructure\Providers;

use App\Modules\Discovery\Domain\Contracts\DiscoveryProviderInterface;
use App\Modules\Discovery\Domain\Contracts\HasPersistencePolicy;
use App\Modules\Discovery\Domain\DTOs\DiscoveredPlace;
use App\Modules\Discovery\Domain\DTOs\DiscoveryCriteria;
use App\Modules\Discovery\Domain\DTOs\DiscoveryResult;
use App\Modules\Discovery\Domain\DTOs\ProviderPersistencePolicy;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Infrastructure\GooglePlaces\GooglePlacesClient;
use App\Modules\Leads\Domain\DTOs\CompanyData;

/** Discovery through Google Places API (New): Text Search (paginated) and Nearby Search. */
class GooglePlacesAdapter implements DiscoveryProviderInterface, HasPersistencePolicy
{
    /** Google place types accepted as includedType for Text/Nearby search. */
    private const SUPPORTED_TYPES = ['restaurant', 'pizza_restaurant', 'cafe', 'bar', 'bakery', 'hotel', 'dentist', 'lawyer', 'beauty_salon', 'gym'];

    public function __construct(private readonly GooglePlacesClient $client) {}

    public function getProviderName(): string
    {
        return 'google_places';
    }

    public function getCapabilities(): array
    {
        return [
            'label' => 'Google Places API (New)',
            'text_search' => true,
            'nearby_search' => true,
            'place_details' => true,
            'pagination' => true,
            'max_results' => (int) config('google_places.max_results_per_query', 60),
            'page_size' => (int) config('google_places.page_size', 20),
            'returns_email' => false,
            'categories' => self::SUPPORTED_TYPES,
        ];
    }

    public function persistencePolicy(): ProviderPersistencePolicy
    {
        return new ProviderPersistencePolicy(
            permanentFields: ['google_place_id'],
            retentionDays: (int) config('google_places.retention_days', 30),
            snapshotFields: ['displayName', 'formattedAddress', 'primaryType', 'businessStatus', 'googleMapsUri'],
            attribution: (string) config('google_places.attribution'),
            maxResultsPerSearch: (int) config('google_places.max_results_per_query', 60),
        );
    }

    public function isAvailable(): bool
    {
        return $this->client->isConfigured();
    }

    public function estimatedRequests(int $maxResults): int
    {
        return (int) ceil(min($maxResults, $this->persistencePolicy()->maxResultsPerSearch) / (int) config('google_places.page_size', 20));
    }

    public function search(DiscoveryCriteria $criteria): DiscoveryResult
    {
        $this->client->ensureAvailable();
        $max = min($criteria->maxResults, $this->persistencePolicy()->maxResultsPerSearch);

        return $criteria->mode === 'nearby' && $criteria->latitude !== null && $criteria->longitude !== null
            ? $this->nearby($criteria, min($max, 20))
            : $this->text($criteria, $max);
    }

    private function text(DiscoveryCriteria $criteria, int $max): DiscoveryResult
    {
        $places = [];
        $queries = [];
        $filtered = [];
        $partial = false;
        $pageToken = null;
        $page = 0;
        $pageSize = (int) config('google_places.page_size', 20);

        do {
            $page++;
            $body = array_filter([
                'textQuery' => $this->textQuery($criteria),
                'languageCode' => $criteria->language,
                'regionCode' => $criteria->country,
                'pageSize' => min($pageSize, $max - count($places)),
                'includedType' => in_array($criteria->category, self::SUPPORTED_TYPES, true) ? $criteria->category : null,
                'minRating' => isset($criteria->filters['min_rating']) ? (float) $criteria->filters['min_rating'] : null,
                'pageToken' => $pageToken,
                'locationBias' => $this->circle($criteria),
            ], fn ($v) => $v !== null && $v !== '');

            $started = hrtime(true);
            try {
                $json = $this->client->textSearch($body);
            } catch (IntegrationException $e) {
                $queries[] = $this->queryLog('text_search', $body, $page, 0, false, $e->getMessage(), $started);
                if ($page === 1) {
                    throw $e; // nothing obtained: let the job retry/fail
                }
                $partial = true;
                break;
            }

            $raw = $json['places'] ?? [];
            $queries[] = $this->queryLog('text_search', $body, $page, count($raw), true, null, $started);
            foreach ($raw as $place) {
                [$mapped, $reason] = $this->map($place, $criteria);
                if ($mapped) {
                    $places[$mapped->externalId] = $mapped;
                } elseif ($reason) {
                    $filtered[] = ['external_id' => (string) ($place['id'] ?? ''), 'name' => (string) ($place['displayName']['text'] ?? ''), 'reason' => $reason];
                }
            }
            $pageToken = $json['nextPageToken'] ?? null;
        } while ($pageToken && count($places) < $max && $page < 3);

        return new DiscoveryResult(array_values(array_slice($places, 0, $max, true)), $queries, $filtered, $partial);
    }

    private function nearby(DiscoveryCriteria $criteria, int $max): DiscoveryResult
    {
        $body = array_filter([
            'includedTypes' => in_array($criteria->category, self::SUPPORTED_TYPES, true) ? [$criteria->category] : null,
            'maxResultCount' => $max,
            'languageCode' => $criteria->language,
            'regionCode' => $criteria->country,
            'locationRestriction' => $this->circle($criteria),
        ], fn ($v) => $v !== null);

        $started = hrtime(true);
        $json = $this->client->nearbySearch($body);
        $places = [];
        $filtered = [];
        foreach ($json['places'] ?? [] as $place) {
            [$mapped, $reason] = $this->map($place, $criteria);
            if ($mapped) {
                $places[$mapped->externalId] = $mapped;
            } elseif ($reason) {
                $filtered[] = ['external_id' => (string) ($place['id'] ?? ''), 'name' => (string) ($place['displayName']['text'] ?? ''), 'reason' => $reason];
            }
        }

        return new DiscoveryResult(array_values($places), [$this->queryLog('nearby_search', $body, 1, count($json['places'] ?? []), true, null, $started)], $filtered);
    }

    private function textQuery(DiscoveryCriteria $criteria): string
    {
        $what = $criteria->query ?: (config("discovery.categories.{$criteria->category}") ?? $criteria->category ?? 'business');
        $country = config("discovery.countries.{$criteria->country}") ?? $criteria->country;

        return trim(implode(' ', array_filter([$what, $criteria->area, $criteria->city, $country])));
    }

    private function circle(DiscoveryCriteria $criteria): ?array
    {
        if ($criteria->latitude === null || $criteria->longitude === null) {
            return null;
        }

        return ['circle' => [
            'center' => ['latitude' => $criteria->latitude, 'longitude' => $criteria->longitude],
            'radius' => (float) min(50000, max(100, $criteria->radiusMeters ?? 2000)),
        ]];
    }

    /**
     * @param  array<string, mixed>  $place
     * @return array{0: ?DiscoveredPlace, 1: ?string} place or skip reason
     */
    public function map(array $place, DiscoveryCriteria $criteria): array
    {
        $id = (string) ($place['id'] ?? '');
        $name = trim((string) ($place['displayName']['text'] ?? ''));
        if ($id === '' || $name === '') {
            return [null, 'Incomplete provider record (missing id or name)'];
        }
        $status = $place['businessStatus'] ?? null;
        if (($criteria->filters['exclude_closed'] ?? true) && $status === 'CLOSED_PERMANENTLY') {
            return [null, 'Permanently closed'];
        }
        if (! empty($criteria->filters['only_with_website']) && empty($place['websiteUri'])) {
            return [null, 'No website (filter)'];
        }

        $components = [];
        foreach ($place['addressComponents'] ?? [] as $component) {
            foreach ($component['types'] ?? [] as $type) {
                $components[$type] ??= $component;
            }
        }
        $long = fn (string $type) => $components[$type]['longText'] ?? null;
        $street = trim(implode(' ', array_filter([$long('route'), $long('street_number')]))) ?: null;

        $company = new CompanyData(
            name: $name,
            businessCategory: $place['primaryType'] ?? $criteria->category,
            website: $place['websiteUri'] ?? null,
            phone: $place['internationalPhoneNumber'] ?? $place['nationalPhoneNumber'] ?? null,
            formattedAddress: $place['formattedAddress'] ?? null,
            street: $street,
            city: $long('locality') ?? $long('administrative_area_level_3') ?? $criteria->city,
            area: $long('sublocality_level_1') ?? $long('sublocality') ?? $long('neighborhood') ?? $criteria->area,
            region: $long('administrative_area_level_1'),
            postalCode: $long('postal_code'),
            country: $components['country']['shortText'] ?? $criteria->country,
            latitude: isset($place['location']['latitude']) ? (float) $place['location']['latitude'] : null,
            longitude: isset($place['location']['longitude']) ? (float) $place['location']['longitude'] : null,
            googlePlaceId: $id,
            businessStatus: $status,
            rating: isset($place['rating']) ? (float) $place['rating'] : null,
            ratingsCount: isset($place['userRatingCount']) ? (int) $place['userRatingCount'] : null,
        );

        $snapshot = [];
        foreach ($this->persistencePolicy()->snapshotFields as $field) {
            if (isset($place[$field])) {
                $snapshot[$field] = $place[$field];
            }
        }

        return [new DiscoveredPlace($id, $company, $snapshot ?: null), null];
    }

    private function queryLog(string $operation, array $body, int $page, int $results, bool $success, ?string $error, int $started): array
    {
        unset($body['pageToken']);

        return [
            'operation' => $operation, 'request' => $body, 'page' => $page, 'results' => $results,
            'success' => $success, 'error' => $error, 'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ];
    }
}
