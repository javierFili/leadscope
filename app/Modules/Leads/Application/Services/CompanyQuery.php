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
        'opportunity_score' => 'opportunity_score',
        'commercial_status' => 'commercial_status',
        'last_analyzed_at' => 'last_analyzed_at',
        'last_email_sent_at' => 'last_email_sent_at',
        'created_at' => 'created_at',
    ];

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

        foreach (['country', 'city', 'area', 'business_category', 'commercial_status'] as $field) {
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
        ];
    }
}
