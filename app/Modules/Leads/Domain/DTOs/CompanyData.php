<?php

namespace App\Modules\Leads\Domain\DTOs;

/**
 * Provider-independent, already-normalized company candidate.
 * Built by discovery adapters and manual forms.
 */
final class CompanyData
{
    public function __construct(
        public readonly string $name,
        public readonly ?string $businessCategory = null,
        public readonly ?string $website = null,
        public readonly ?string $phone = null,
        public readonly ?string $email = null,
        public readonly ?string $formattedAddress = null,
        public readonly ?string $street = null,
        public readonly ?string $city = null,
        public readonly ?string $area = null,
        public readonly ?string $region = null,
        public readonly ?string $postalCode = null,
        public readonly ?string $country = null,
        public readonly ?float $latitude = null,
        public readonly ?float $longitude = null,
        public readonly ?string $googlePlaceId = null,
        public readonly ?string $businessStatus = null,
        public readonly ?float $rating = null,
        public readonly ?int $ratingsCount = null,
        public readonly ?string $description = null,
        public readonly ?string $taxId = null,
    ) {}

    /** @return list<string> snake_case attribute names */
    public static function fields(): array
    {
        return ['name', 'business_category', 'website', 'phone', 'email', 'formatted_address', 'street', 'city', 'area',
            'region', 'postal_code', 'country', 'latitude', 'longitude', 'google_place_id', 'business_status', 'rating',
            'ratings_count', 'description', 'tax_id'];
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            name: (string) $data['name'],
            businessCategory: $data['business_category'] ?? null,
            website: $data['website'] ?? null,
            phone: $data['phone'] ?? null,
            email: $data['email'] ?? null,
            formattedAddress: $data['formatted_address'] ?? null,
            street: $data['street'] ?? null,
            city: $data['city'] ?? null,
            area: $data['area'] ?? null,
            region: $data['region'] ?? null,
            postalCode: $data['postal_code'] ?? null,
            country: isset($data['country']) ? strtoupper((string) $data['country']) : null,
            latitude: isset($data['latitude']) ? (float) $data['latitude'] : null,
            longitude: isset($data['longitude']) ? (float) $data['longitude'] : null,
            googlePlaceId: $data['google_place_id'] ?? null,
            businessStatus: $data['business_status'] ?? null,
            rating: isset($data['rating']) ? (float) $data['rating'] : null,
            ratingsCount: isset($data['ratings_count']) ? (int) $data['ratings_count'] : null,
            description: $data['description'] ?? null,
            taxId: $data['tax_id'] ?? null,
        );
    }

    /** @return array<string, mixed> snake_case attributes, nulls included */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'business_category' => $this->businessCategory,
            'website' => $this->website,
            'phone' => $this->phone,
            'email' => $this->email,
            'formatted_address' => $this->formattedAddress,
            'street' => $this->street,
            'city' => $this->city,
            'area' => $this->area,
            'region' => $this->region,
            'postal_code' => $this->postalCode,
            'country' => $this->country,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'google_place_id' => $this->googlePlaceId,
            'business_status' => $this->businessStatus,
            'rating' => $this->rating,
            'ratings_count' => $this->ratingsCount,
            'description' => $this->description,
            'tax_id' => $this->taxId,
        ];
    }

    /** @return list<string> names of the non-empty fields */
    public function providedFields(): array
    {
        return array_keys(array_filter($this->toArray(), fn ($v) => $v !== null && $v !== ''));
    }
}
