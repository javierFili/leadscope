<?php

namespace App\Modules\Crm\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Deal extends Model
{
    use HasUuid, SoftDeletes;

    protected $guarded = ['id', 'uuid'];

    protected $casts = [
        'stage' => DealStage::class,
        'suggested_stage' => DealStage::class,
        'service_codes' => 'array',
        'estimated_amount' => 'decimal:2',
        'won_amount' => 'decimal:2',
        'probability' => 'integer',
        'expected_close_date' => 'date',
        'next_activity_at' => 'datetime',
        'won_at' => 'datetime',
        'lost_at' => 'datetime',
        'closed_at' => 'datetime',
        'suggested_at' => 'datetime',
        'created_by_backfill' => 'boolean',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function history(): HasMany
    {
        return $this->hasMany(DealStageHistory::class)->orderByDesc('id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class)->latest();
    }

    public function meetings(): HasMany
    {
        return $this->hasMany(Meeting::class)->orderByDesc('scheduled_at');
    }

    public function proposals(): HasMany
    {
        return $this->hasMany(Proposal::class)->orderByDesc('version');
    }

    public function communications(): HasMany
    {
        return $this->hasMany(Communication::class)->orderByDesc('occurred_at');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNotIn('stage', [DealStage::Won->value, DealStage::Lost->value]);
    }

    public function isOpen(): bool
    {
        return ! $this->stage->isClosed();
    }
}
