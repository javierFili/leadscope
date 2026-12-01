<?php

namespace App\Modules\Leads\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Leads\Domain\Enums\CommercialStatus;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

class Company extends Model
{
    use HasFactory, HasUuid, SoftDeletes;

    protected $guarded = ['id', 'uuid'];

    protected $casts = [
        'commercial_status' => CommercialStatus::class,
        'latitude' => 'float',
        'longitude' => 'float',
        'rating' => 'float',
        'ratings_count' => 'integer',
        'website_score' => 'integer',
        'opportunity_score' => 'integer',
        'last_enriched_at' => 'datetime',
        'last_analyzed_at' => 'datetime',
        'last_email_sent_at' => 'datetime',
        'vat_found_at' => 'datetime',
        'size_confidence' => 'float',
        'locations_count' => 'integer',
        'lead_score' => 'integer',
    ];

    public function sources(): HasMany
    {
        return $this->hasMany(CompanySource::class);
    }

    public function contacts(): HasMany
    {
        return $this->hasMany(CompanyContact::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(CompanyLocation::class)->orderByDesc('is_headquarters')->orderBy('city');
    }

    public function people(): HasMany
    {
        return $this->hasMany(CompanyPerson::class)->orderBy('full_name');
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(CompanyGroup::class, 'group_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(CompanyNote::class)->latest();
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(CompanyStatusHistory::class)->latest('created_at');
    }

    public function favoritedBy(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'company_favorites')->withPivot('created_at');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function isFavoriteOf(?User $user): bool
    {
        if (! $user) {
            return false;
        }
        if (array_key_exists('is_favorite', $this->attributes)) {
            return (bool) $this->attributes['is_favorite'];
        }

        return $this->favoritedBy()->whereKey($user->id)->exists();
    }

    public function scopeWithFavoriteFlag(Builder $query, ?User $user): Builder
    {
        return $query->addSelect(['is_favorite' => DB::table('company_favorites')
            ->selectRaw('count(*)')
            ->whereColumn('company_favorites.company_id', 'companies.id')
            ->where('company_favorites.user_id', $user?->id ?? 0)]);
    }

    public function opportunityLevel(): string
    {
        if ($this->opportunity_score === null) {
            return 'pending';
        }
        $levels = config('scoring.levels');

        return $this->opportunity_score >= $levels['high'] ? 'high' : ($this->opportunity_score >= $levels['medium'] ? 'medium' : 'low');
    }
}
