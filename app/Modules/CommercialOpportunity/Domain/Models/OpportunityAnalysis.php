<?php

namespace App\Modules\CommercialOpportunity\Domain\Models;

use App\Modules\Core\Domain\Models\Concerns\HasUuid;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class OpportunityAnalysis extends Model
{
    use HasUuid;

    protected $guarded = ['id', 'uuid'];

    protected $casts = [
        'breakdown' => 'array', 'inputs' => 'array', 'coverage' => 'float', 'score' => 'integer',
        'is_latest' => 'boolean', 'computed_at' => 'datetime',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class)->withTrashed();
    }

    public function signals(): HasMany
    {
        return $this->hasMany(OpportunitySignal::class)->orderByRaw("FIELD(priority, 'high', 'medium', 'low')")->orderByDesc('confidence');
    }

    public function services(): HasMany
    {
        return $this->hasMany(OpportunityService::class)->orderByDesc('priority_score');
    }
}
