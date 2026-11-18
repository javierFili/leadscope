<?php

namespace App\Modules\Discovery\Application\Services;

use App\Modules\Discovery\Domain\Models\DiscoveryCity;
use Illuminate\Support\Str;

/** Searches the seeded cities of a country (prefix matches first, then by population). */
class CityDirectory
{
    /** @return list<array{name: string, region: ?string, latitude: float, longitude: float, population: int}> */
    public function search(string $country, ?string $term, int $limit = 20): array
    {
        $term = trim((string) $term);
        $query = DiscoveryCity::query()->where('country_code', strtoupper($country));

        if ($term !== '') {
            $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], $term);
            $ascii = str_replace(['\\', '%', '_'], ['\\\\', '\%', '\_'], Str::ascii($term));
            $query->where(fn ($q) => $q->where('name', 'like', $escaped.'%')->orWhere('ascii_name', 'like', $ascii.'%')
                ->orWhere('name', 'like', '% '.$escaped.'%')->orWhere('name', 'like', '%-'.$escaped.'%'))
                ->orderByRaw('CASE WHEN name LIKE ? OR ascii_name LIKE ? THEN 0 ELSE 1 END', [$escaped.'%', $ascii.'%']);
        }

        return $query->orderByDesc('population')->orderBy('name')->limit(min(max($limit, 1), 50))
            ->get(['name', 'region', 'latitude', 'longitude', 'population'])
            ->map(fn (DiscoveryCity $c) => ['name' => $c->name, 'region' => $c->region, 'latitude' => $c->latitude, 'longitude' => $c->longitude, 'population' => $c->population])
            ->all();
    }

    /** @return list<string> country codes that have seeded cities */
    public function countriesWithCities(): array
    {
        return DiscoveryCity::query()->distinct()->pluck('country_code')->all();
    }
}
