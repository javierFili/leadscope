<?php

namespace App\Modules\CompanyIntelligence\Domain\Models;

use App\Modules\CompanyIntelligence\Domain\Enums\FactType;
use App\Modules\Users\Domain\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CompanyFact extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'value' => 'array', 'evidence' => 'array', 'fact_type' => FactType::class, 'confidence' => 'float',
        'observed_at' => 'datetime', 'expires_at' => 'datetime', 'is_current' => 'boolean',
    ];

    public function scopeCurrent(Builder $q): Builder
    {
        return $q->where('is_current', true)->where(fn ($w) => $w->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
