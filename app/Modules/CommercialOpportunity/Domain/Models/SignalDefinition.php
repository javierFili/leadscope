<?php

namespace App\Modules\CommercialOpportunity\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** Configurable opportunity signal: rule (JSON DSL) + need + recommended services. */
class SignalDefinition extends Model
{
    protected $table = 'opportunity_signal_definitions';

    protected $guarded = ['id'];

    protected $casts = ['rule' => 'array', 'relevant_categories' => 'array', 'is_active' => 'boolean', 'base_confidence' => 'float'];

    public function services(): BelongsToMany
    {
        return $this->belongsToMany(CommercialService::class, 'opportunity_signal_service', 'opportunity_signal_definition_id', 'commercial_service_id');
    }
}
