<?php

namespace App\Modules\Leads\Application\Services;

use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Read side of the Leads module: presets, search, filters, sorting, pagination. */
class CompanyQuery
{
    public const PRESETS = ['all', 'new', 'pending', 'analyzed', 'emailed', 'favorites'];

    public const SORTABLE = [
        'name' => 'name',
        'area' => 'area',
        'city' => 'city',
        'website_score' => 'website_score',
        'opportunity_score' => 'opportunity_score', // legacy, kept for old links (not offered in the UI since phase 2)
        'lead_score' => 'lead_score',
        'locations_count' => 'locations_count',
        'commercial_status' => 'commercial_status',
        'last_analyzed_at' => 'last_analyzed_at',
        'last_email_sent_at' => 'last_email_sent_at',
        'created_at' => 'created_at',
    ];

    /**
     * LeadScope 2.0 filters (phase 2). Sector, size, locations and scores are denormalized columns; technology,
     * signal and service read other modules' tables as LOGICAL references (raw table names, no model import),
     * the documented convention for reverse dependencies.
     *
     * @param  array<string, mixed>  $filters
     */
    private function applyIntelligenceFilters(Builder $query, array $filters): void
    {
        if (! empty($filters['sector'])) {
            $query->where(fn ($q) => $q->where('sector_code', $filters['sector'])->orWhere('sector_code', 'like', $filters['sector'].'.%'));
        }
        if (! empty($filters['min_locations'])) {
            $query->where('locations_count', '>=', (int) $filters['min_locations']);
        }
        if (isset($filters['lead_score_min']) && $filters['lead_score_min'] !== '') {
            $query->where('lead_score', '>=', (int) $filters['lead_score_min']);
        }
        if (isset($filters['lead_score_max']) && $filters['lead_score_max'] !== '') {
            $query->where('lead_score', '<=', (int) $filters['lead_score_max']);
        }
        if (! empty($filters['technology'])) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('company_facts')->whereColumn('company_facts.company_id', 'companies.id')
                ->where('company_facts.key', 'technology')->where('company_facts.is_current', true)->where('company_facts.subject', $filters['technology']));
        }
        if (! empty($filters['signal'])) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('opportunity_signals')->join('opportunity_analyses', 'opportunity_analyses.id', '=', 'opportunity_signals.opportunity_analysis_id')
                ->whereColumn('opportunity_signals.company_id', 'companies.id')->where('opportunity_analyses.is_latest', true)->where('opportunity_signals.code', $filters['signal']));
        }
        if (! empty($filters['service'])) {
            $query->whereExists(fn ($q) => $q->selectRaw('1')->from('opportunity_services')->join('opportunity_analyses', 'opportunity_analyses.id', '=', 'opportunity_services.opportunity_analysis_id')
                ->whereColumn('opportunity_analyses.company_id', 'companies.id')->where('opportunity_analyses.is_latest', true)->where('opportunity_services.code', $filters['service']));
        }
        if (! empty($filters['email_type'])) {
            $query->whereHas('contacts', fn (Builder $q) => match ($filters['email_type']) {
                'verified' => $q->where('type', 'email')->where('verification_status', 'verified'),
                'published' => $q->where('type', 'email')->where('origin', 'published_official'),
                'provider' => $q->where('type', 'email')->where('origin', 'provider_authorized'),
                default => $q->where('type', 'email'),
            });
        }
        if (! empty($filters['has_people'])) {
            $query->whereHas('people', fn (Builder $q) => $q->whereNotNull('role_code'));
        }
    }

    /** @param array<string, mixed> $filters */
    public function build(array $filters, ?User $user): Builder
    {
        $query = Company::query()->select('companies.*')->withFavoriteFlag($user);
        $this->applyPreset($query, $filters['preset'] ?? 'all', $user);

        if ($search = trim((string) ($filters['search'] ?? ''))) {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $search).'%';
            $digits = preg_replace('/\D+/', '', $search);
            $query->where(function (Builder $q) use ($like, $digits) {
                $q->where('name', 'like', $like)
                    ->orWhere('website', 'like', $like)
                    ->orWhere('formatted_address', 'like', $like)
                    ->orWhere('area', 'like', $like)
                    ->orWhere('email', 'like', $like);
                if (strlen((string) $digits) >= 4) {
                    $q->orWhere('phone_normalized', 'like', '%'.$digits.'%');
                }
            });
        }

        foreach (['country', 'city', 'area', 'business_category', 'commercial_status', 'size_band', 'lead_category'] as $field) {
            if (! empty($filters[$field])) {
                $query->where($field, $filters[$field]);
            }
        }

        if (! empty($filters['opportunity'])) {
            $levels = config('scoring.levels');
            match ($filters['opportunity']) {
                'high' => $query->where('opportunity_score', '>=', $levels['high']),
                'medium' => $query->whereBetween('opportunity_score', [$levels['medium'], $levels['high'] - 1]),
                'low' => $query->where('opportunity_score', '<', $levels['medium']),
                'pending' => $query->whereNull('opportunity_score'),
                default => null,
            };
        }

        if (! empty($filters['contact'])) {
            match ($filters['contact']) {
                'email' => $query->whereNotNull('email'),
                'phone' => $query->whereNotNull('phone_normalized'),
                'none' => $query->whereNull('email')->whereNull('phone_normalized'),
                default => null,
            };
        }

        if (isset($filters['has_website']) && $filters['has_website'] !== '') {
            filter_var($filters['has_website'], FILTER_VALIDATE_BOOL) ? $query->whereNotNull('website') : $query->whereNull('website');
        }

        if (! empty($filters['source'])) {
            $query->whereHas('sources', fn (Builder $q) => $q->where('provider', $filters['source']));
        }

        $this->applyIntelligenceFilters($query, $filters);

        $sort = self::SORTABLE[$filters['sort'] ?? ''] ?? 'created_at';
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        // Nulls always last, whatever the direction.
        $query->orderByRaw("{$sort} IS NULL")->orderBy($sort, $direction)->orderBy('companies.id', 'desc');

        return $query;
    }

    /** @param array<string, mixed> $filters */
    public function paginate(array $filters, ?User $user, int $perPage = 25): LengthAwarePaginator
    {
        return $this->build($filters, $user)
            ->withCount('sources')
            ->with(['sources:id,company_id,provider'])
            ->paginate(min(max($perPage, 5), 100))
            ->withQueryString();
    }

    public function applyPreset(Builder $query, string $preset, ?User $user): void
    {
        match ($preset) {
            'new' => $query->where('commercial_status', 'new')->whereNull('last_analyzed_at'),
            'pending' => $query->whereNotNull('website')->whereNull('last_analyzed_at'),
            'analyzed' => $query->whereNotNull('last_analyzed_at'),
            'emailed' => $query->whereNotNull('last_email_sent_at'), // set by Outreach when an email is actually sent
            'favorites' => $query->whereHas('favoritedBy', fn ($q) => $q->whereKey($user?->id ?? 0)),
            default => null,
        };
    }

    /** @return array<string, int> */
    public function presetCounts(?User $user): array
    {
        $counts = [];
        foreach (self::PRESETS as $preset) {
            $query = Company::query();
            $this->applyPreset($query, $preset, $user);
            $counts[$preset] = $query->count();
        }

        return $counts;
    }

    /** @return array<string, list<string>> distinct values for filter dropdowns */
    public function filterOptions(): array
    {
        $distinct = fn (string $col) => Company::query()->whereNotNull($col)->distinct()->orderBy($col)->limit(300)->pluck($col)->all();

        return [
            'countries' => $distinct('country'),
            'cities' => $distinct('city'),
            'areas' => $distinct('area'),
            'categories' => $distinct('business_category'),
            'sources' => DB::table('company_sources')->distinct()->orderBy('provider')->pluck('provider')->all(),
            // LeadScope 2.0 (logical references to other modules' tables: names only, no models).
            'sectors' => DB::table('sectors')->whereIn('code', Company::query()->whereNotNull('sector_code')->distinct()->select('sector_code'))
                ->orderBy('sort')->get(['code', 'name_es', 'name_en'])->map(fn ($s) => ['code' => $s->code, 'name' => app()->getLocale() === 'es' ? $s->name_es : $s->name_en])->all(),
            'technologies' => DB::table('company_facts')->where('key', 'technology')->where('is_current', true)->whereNotNull('subject')->distinct()->orderBy('subject')->limit(200)->pluck('subject')->all(),
            'signals' => DB::table('opportunity_signals')->join('opportunity_analyses', 'opportunity_analyses.id', '=', 'opportunity_signals.opportunity_analysis_id')
                ->where('opportunity_analyses.is_latest', true)->distinct()->orderBy('opportunity_signals.name')->limit(100)->get(['opportunity_signals.code', 'opportunity_signals.name'])->map(fn ($r) => (array) $r)->all(),
            'services' => DB::table('opportunity_services')->join('opportunity_analyses', 'opportunity_analyses.id', '=', 'opportunity_services.opportunity_analysis_id')
                ->where('opportunity_analyses.is_latest', true)->distinct()->orderBy('opportunity_services.name')->limit(100)->get(['opportunity_services.code', 'opportunity_services.name'])->map(fn ($r) => (array) $r)->all(),
        ];
    }
}
