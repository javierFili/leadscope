<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/** Prioritized list of leads by their latest opportunity analysis. */
class OpportunityQuery
{
    public const SORTS = [
        'score' => 'opportunity_analyses.score',
        'signals' => 'opportunity_analyses.signals_count',
        'severity' => 'opportunity_analyses.max_severity_rank',
        'potential' => 'opportunity_analyses.service_potential',
        'confidence' => 'opportunity_analyses.data_confidence',
        'computed_at' => 'opportunity_analyses.computed_at',
    ];

    /** @param array<string, mixed> $f */
    public function paginate(array $f, int $perPage = 25): LengthAwarePaginator
    {
        $sort = self::SORTS[$f['sort'] ?? 'score'] ?? self::SORTS['score'];
        // Severity rank: 0 = critical, so "most severe first" is ascending.
        $direction = ($f['direction'] ?? ($sort === self::SORTS['severity'] ? 'asc' : 'desc')) === 'asc' ? 'asc' : 'desc';

        return OpportunityAnalysis::query()->select('opportunity_analyses.*')
            ->join('companies', 'companies.id', '=', 'opportunity_analyses.company_id')->whereNull('companies.deleted_at')
            ->where('opportunity_analyses.is_latest', true)
            ->with(['company:id,uuid,name,city,area,business_category,website,commercial_status', 'services:id,opportunity_analysis_id,code,name,priority_score'])
            ->when($f['classification'] ?? null, fn ($q, $c) => $q->where('opportunity_analyses.classification', $c))
            ->when($f['service'] ?? null, fn ($q, $s) => $q->whereHas('services', fn ($x) => $x->where('code', $s)))
            ->when($f['search'] ?? null, fn ($q, $s) => $q->where('companies.name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $s).'%'))
            ->when($f['city'] ?? null, fn ($q, $c) => $q->where('companies.city', $c))
            ->orderByRaw("{$sort} IS NULL")->orderBy($sort, $direction)->orderByDesc('opportunity_analyses.id')
            ->paginate(min(max($perPage, 5), 100));
    }
}
