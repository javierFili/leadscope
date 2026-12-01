<?php

namespace App\Modules\Discovery\Domain\DTOs;

/** Provider-independent search criteria (sector, location and limits are all configurable). */
final class DiscoveryCriteria
{
    /** Pseudo-category: every business type of config('discovery.categories') around the map point. */
    public const ALL_TYPES = 'all';

    /** @param array<string, mixed> $filters min_rating, only_with_website, exclude_closed */
    public function __construct(
        public readonly string $country,
        public readonly string $city,
        public readonly ?string $area = null,
        public readonly ?string $category = null,
        public readonly ?string $query = null,
        public readonly ?int $radiusMeters = null,
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
        public readonly int $maxResults = 20,
        public readonly string $language = 'es',
        public readonly string $mode = 'text',
        public readonly array $filters = [],
        public readonly ?string $sector = null,
        public readonly ?string $region = null,
    ) {}

    /** Default language of the results for a country (config discovery.country_languages, otherwise Spanish). */
    public static function languageFor(string $country): string
    {
        return (string) (config('discovery.country_languages.'.strtoupper($country)) ?? 'es');
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            country: strtoupper((string) $data['country']),
            city: (string) $data['city'],
            area: $data['area'] ?? null,
            category: $data['category'] ?? null,
            query: $data['query'] ?? null,
            radiusMeters: isset($data['radius_meters']) ? (int) $data['radius_meters'] : null,
            latitude: isset($data['latitude']) ? (float) $data['latitude'] : null,
            longitude: isset($data['longitude']) ? (float) $data['longitude'] : null,
            maxResults: (int) ($data['max_results'] ?? 20),
            language: (string) ($data['language'] ?? self::languageFor((string) $data['country'])),
            mode: (string) ($data['mode'] ?? 'text'),
            filters: (array) ($data['filters'] ?? []),
            sector: $data['sector'] ?? null,
            region: $data['region'] ?? null,
        );
    }

    public function allTypes(): bool
    {
        return $this->category === self::ALL_TYPES;
    }

    public function toArray(): array
    {
        return [
            'country' => $this->country, 'city' => $this->city, 'area' => $this->area, 'category' => $this->category,
            'query' => $this->query, 'radius_meters' => $this->radiusMeters, 'latitude' => $this->latitude,
            'longitude' => $this->longitude, 'max_results' => $this->maxResults, 'language' => $this->language,
            'mode' => $this->mode, 'filters' => $this->filters, 'sector' => $this->sector, 'region' => $this->region,
        ];
    }

    public function label(): string
    {
        $what = $this->query ?: __(match (true) {
            $this->allTypes() => 'All types of business',
            (bool) $this->category => config("discovery.categories.{$this->category}") ?? $this->category,
            default => 'Businesses',
        });

        return __(':what in :where', ['what' => $what, 'where' => implode(', ', array_filter([$this->area, $this->city, $this->region, $this->country]))]);
    }
}
