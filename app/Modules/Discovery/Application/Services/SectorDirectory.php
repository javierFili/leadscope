<?php

namespace App\Modules\Discovery\Application\Services;

use App\Modules\Core\Application\Services\AuditLogger;
use App\Modules\Discovery\Domain\Models\Sector;

/** Sector taxonomy: tree for the UI, Google type → sector mapping and search terms for discovery. */
class SectorDirectory
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @return list<array<string, mixed>> active sectors with their subsectors */
    public function tree(bool $includeInactive = false): array
    {
        $all = Sector::query()->when(! $includeInactive, fn ($q) => $q->where('active', true))->orderBy('sort')->orderBy('code')->get();

        return $all->whereNull('parent_id')->values()->map(fn (Sector $s) => $this->present($s) + [
            'children' => $all->where('parent_id', $s->id)->values()->map(fn (Sector $c) => $this->present($c))->all(),
        ])->all();
    }

    public function find(?string $code): ?Sector
    {
        return $code ? Sector::query()->where('code', $code)->first() : null;
    }

    /** Top-level sector whose Google types include the given place type (null when unknown). */
    public function forGoogleType(?string $type): ?Sector
    {
        if (! $type) {
            return null;
        }

        return Sector::query()->whereNull('parent_id')->where('active', true)->whereJsonContains('google_types', $type)->orderBy('sort')->first();
    }

    /**
     * Turns a sector choice into provider search parameters: the sector's first search term in the
     * search language becomes the text query (when none was typed), and its first Google type the category for nearby searches.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public function applyToSearch(array $data, string $language): array
    {
        $sector = $this->find($data['sector'] ?? null);
        if (! $sector) {
            return $data;
        }
        if (blank($data['query'] ?? null)) {
            $data['query'] = $sector->termsFor($language)[0] ?? $sector->name_es;
        }
        $types = $sector->google_types ?: ($sector->parent?->google_types ?? []);
        if (blank($data['category'] ?? null) && $types) {
            $supported = array_values(array_intersect($types, array_keys((array) config('discovery.categories'))));
            $data['category'] = $supported[0] ?? null;
        }

        return $data;
    }

    /** @param array<string, mixed> $data */
    public function update(Sector $sector, array $data): Sector
    {
        $before = $sector->only(array_keys($data));
        $sector->update($data);
        $this->audit->record('discovery.sector_updated', 'sector', $sector->id, $before, $sector->only(array_keys($data)));

        return $sector;
    }

    /** @param array<string, mixed> $data */
    public function create(array $data): Sector
    {
        $sector = Sector::create($data + ['sort' => (int) Sector::max('sort') + 10]);
        $this->audit->record('discovery.sector_created', 'sector', $sector->id, [], $sector->only(['code', 'name_es', 'icp_fit']));

        return $sector;
    }

    /** @return array<string, mixed> */
    private function present(Sector $s): array
    {
        return ['id' => $s->id, 'code' => $s->code, 'name' => $s->name(), 'name_es' => $s->name_es, 'name_en' => $s->name_en, 'icp_fit' => $s->icp_fit,
            'google_types' => $s->google_types ?? [], 'search_terms' => $s->search_terms ?? (object) [], 'active' => $s->active, 'parent_id' => $s->parent_id];
    }
}
