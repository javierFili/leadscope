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
    /** Google place types accepted as includedType: the keys of config('discovery.categories'). */
    private function isSupportedType(?string $category): bool
    {
        return $category !== null && array_key_exists($category, (array) config('discovery.categories'));
    }

    /** Nearby Search returns at most 20 places per request (no pagination). */
    private const NEARBY_PAGE = 20;

    /** "All types": when the circle is saturated it is split into 6 smaller circles around the centre. */
    private const SUB_AREA_ANGLES = [0, 60, 120, 180, 240, 300];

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
            'categories' => array_keys((array) config('discovery.categories')),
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

    public function estimatedRequests(int $maxResults, ?DiscoveryCriteria $criteria = null): int
    {
        if ($criteria?->allTypes()) {
            // One Nearby Search (max 20 places) + up to 6 sub-areas when the zone is saturated.
            return $maxResults <= self::NEARBY_PAGE ? 1 : 1 + count(self::SUB_AREA_ANGLES);
        }

        return (int) ceil(min($maxResults, $this->persistencePolicy()->maxResultsPerSearch) / (int) config('google_places.page_size', 20));
    }

    public function search(DiscoveryCriteria $criteria): DiscoveryResult
    {
        $this->client->ensureAvailable();
        $max = min($criteria->maxResults, $this->persistencePolicy()->maxResultsPerSearch);

        if ($criteria->allTypes()) {
            if (! $this->hasCircle($criteria)) {
                throw new \InvalidArgumentException('Searching all types of business needs a point on the map.');
            }

            return $this->nearbyAllTypes($criteria, $max);
        }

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
                'includedType' => $this->isSupportedType($criteria->category) ? $criteria->category : null,
                'minRating' => isset($criteria->filters['min_rating']) ? (float) $criteria->filters['min_rating'] : null,
                'pageToken' => $pageToken,
                // With a centre + radius the search is restricted to the circle's bounding box and
                // results outside the circle are discarded in map(); otherwise it is a plain text search.
                'locationRestriction' => $this->boundingBox($criteria),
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

    /**
     * Every configured business type inside the circle. One request returns the 20 most relevant places;
     * if it is full, the circle is covered by 6 smaller circles (results are de-duplicated and still
     * filtered by the main radius in map()) until $max places are collected.
     */
    private function nearbyAllTypes(DiscoveryCriteria $criteria, int $max): DiscoveryResult
    {
        $r = $this->radius($criteria);
        $areas = [[$criteria->latitude, $criteria->longitude, $r]];
        foreach (self::SUB_AREA_ANGLES as $deg) {
            $dLat = ($r / 2) * cos(deg2rad($deg)) / 111_320;
            $dLng = ($r / 2) * sin(deg2rad($deg)) / (111_320 * max(0.01, cos(deg2rad($criteria->latitude))));
            $areas[] = [$criteria->latitude + $dLat, $criteria->longitude + $dLng, $r * 0.62]; // 0.62 r: no gaps at the edge
        }

        $places = [];
        $filtered = [];
        $queries = [];
        $partial = false;
        foreach ($areas as $i => [$lat, $lng, $radius]) {
            $body = [
                'includedTypes' => array_keys((array) config('discovery.categories')),
                'maxResultCount' => self::NEARBY_PAGE,
                'languageCode' => $criteria->language,
                'regionCode' => $criteria->country,
                'locationRestriction' => ['circle' => ['center' => ['latitude' => $lat, 'longitude' => $lng], 'radius' => (float) $radius]],
            ];
            $started = hrtime(true);
            try {
                $json = $this->client->nearbySearch($body);
            } catch (IntegrationException $e) {
                $queries[] = $this->queryLog('nearby_search', $body, $i + 1, 0, false, $e->getMessage(), $started);
                if ($i === 0) {
                    throw $e;
                }
                $partial = true;
                break;
            }
            $raw = $json['places'] ?? [];
            $queries[] = $this->queryLog('nearby_search', $body, $i + 1, count($raw), true, null, $started);
            foreach ($raw as $place) {
                if (isset($places[(string) ($place['id'] ?? '')])) {
                    continue;
                }
                [$mapped, $reason] = $this->map($place, $criteria);
                if ($mapped) {
                    $places[$mapped->externalId] = $mapped;
                } elseif ($reason) {
                    $filtered[(string) ($place['id'] ?? '')] = ['external_id' => (string) ($place['id'] ?? ''), 'name' => (string) ($place['displayName']['text'] ?? ''), 'reason' => $reason];
                }
            }
            // Fewer than a full page in the whole circle: there is nothing else to find.
            if (($i === 0 && count($raw) < self::NEARBY_PAGE) || count($places) >= $max) {
                break;
            }
        }

        return new DiscoveryResult(array_values(array_slice($places, 0, $max, true)), $queries, array_values($filtered), $partial);
    }

    private function nearby(DiscoveryCriteria $criteria, int $max): DiscoveryResult
    {
        $body = array_filter([
            'includedTypes' => $this->isSupportedType($criteria->category) ? [$criteria->category] : null,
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
        if ($this->hasCircle($criteria)) {
            // The map circle already sets the place: city/country in the text would fight the restriction.
            return trim(implode(' ', array_filter([$what, $criteria->area])));
        }
        $country = config("discovery.countries.{$criteria->country}") ?? $criteria->country;

        return trim(implode(' ', array_filter([$what, $criteria->area, $criteria->city, $criteria->region, $country])));
    }

    private function hasCircle(DiscoveryCriteria $criteria): bool
    {
        return $criteria->latitude !== null && $criteria->longitude !== null;
    }

    private function radius(DiscoveryCriteria $criteria): float
    {
        return (float) min((int) config('discovery.max_radius_meters', 50000), max(100, $criteria->radiusMeters ?? 2000));
    }

    /** Text Search only accepts a rectangle as locationRestriction: the square that contains the circle. */
    private function boundingBox(DiscoveryCriteria $criteria): ?array
    {
        if (! $this->hasCircle($criteria)) {
            return null;
        }
        $r = $this->radius($criteria);
        $dLat = $r / 111_320;
        $dLng = $r / (111_320 * max(0.01, cos(deg2rad($criteria->latitude))));

        return ['rectangle' => [
            'low' => ['latitude' => max(-90, $criteria->latitude - $dLat), 'longitude' => max(-180, $criteria->longitude - $dLng)],
            'high' => ['latitude' => min(90, $criteria->latitude + $dLat), 'longitude' => min(180, $criteria->longitude + $dLng)],
        ]];
    }

    /** Great-circle distance in metres. */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $a = sin(deg2rad($lat2 - $lat1) / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin(deg2rad($lng2 - $lng1) / 2) ** 2;

        return 6_371_000 * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    private function circle(DiscoveryCriteria $criteria): ?array
    {
        if ($criteria->latitude === null || $criteria->longitude === null) {
            return null;
        }

        return ['circle' => [
            'center' => ['latitude' => $criteria->latitude, 'longitude' => $criteria->longitude],
            'radius' => $this->radius($criteria),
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
        $website = $criteria->filters['website'] ?? (! empty($criteria->filters['only_with_website']) ? 'with' : 'any');
        if ($website === 'with' && empty($place['websiteUri'])) {
            return [null, 'No website (filter)'];
        }
        if ($website === 'without' && ! empty($place['websiteUri'])) {
            return [null, 'Has a website (filter)'];
        }
        if ($this->hasCircle($criteria) && isset($place['location']['latitude'], $place['location']['longitude'])
            && self::distanceMeters($criteria->latitude, $criteria->longitude, (float) $place['location']['latitude'], (float) $place['location']['longitude']) > $this->radius($criteria)) {
            return [null, 'Outside the search radius'];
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
            businessCategory: $place['primaryType'] ?? ($criteria->allTypes() ? null : $criteria->category),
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
