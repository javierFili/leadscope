<?php

namespace App\Modules\CompanyIntelligence\Application;

use App\Modules\CompanyIntelligence\Domain\Enums\FactType;
use App\Modules\CompanyIntelligence\Domain\Models\CompanyFact;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Support\Collection;

/**
 * Copies the current value of a few facts to companies (sector_code, size_band, size_confidence, locations_count)
 * so leads can be filtered and sorted. A person's (manual) value always wins; for the size, contradictory
 * sources resolve to the LOWEST band with reduced confidence (prudence, docs/LEAD_SCORING_MODEL.md §3.1).
 * AI proposals are shown in the company file but never drive these columns.
 */
class FactDenormalizer
{
    public function __construct(private readonly CompanyService $companies) {}

    public function refresh(int $companyId): void
    {
        $company = Company::find($companyId);
        if (! $company) {
            return;
        }
        $facts = CompanyFact::query()->current()->where('company_id', $companyId)->whereIn('key', ['sector', 'size_band', 'locations_count'])
            ->where('fact_type', '!=', FactType::Unknown->value)->where('source_type', '!=', 'ai')->get()->groupBy('key');

        $sector = $this->best($facts->get('sector', collect()));
        $locations = $this->best($facts->get('locations_count', collect()));
        [$band, $confidence] = $this->size($facts->get('size_band', collect()));

        $this->companies->recordIntelligence($company, [
            'sector_code' => $sector?->value['code'] ?? null,
            'size_band' => $band,
            'size_confidence' => $confidence,
            'locations_count' => isset($locations?->value['count']) ? (int) $locations->value['count'] : $company->locations_count,
        ]);
    }

    /** @param Collection<int, CompanyFact> $facts */
    private function best(Collection $facts): ?CompanyFact
    {
        return $facts->sortByDesc(fn (CompanyFact $f) => [$f->source_type === 'manual' ? 1 : 0, $f->fact_type === FactType::Fact ? 1 : 0, $f->confidence, $f->observed_at->timestamp])->first();
    }

    /** @param Collection<int, CompanyFact> $facts @return array{0: ?string, 1: ?float} */
    private function size(Collection $facts): array
    {
        $order = array_keys((array) config('intelligence.size_bands'));
        $facts = $facts->filter(fn (CompanyFact $f) => in_array($f->value['band'] ?? null, $order, true));
        if ($facts->isEmpty()) {
            return [null, null];
        }
        $manual = $facts->firstWhere('source_type', 'manual');
        if ($manual) {
            return [$manual->value['band'], 1.0];
        }
        $lowest = $facts->sortBy(fn (CompanyFact $f) => array_search($f->value['band'], $order, true))->first();
        $distinct = $facts->pluck('value.band')->unique()->count();
        $confidence = $lowest->confidence * ($distinct > 1 ? 0.8 : 1.0);

        return [$lowest->value['band'], round($confidence, 2)];
    }
}
