<?php

namespace App\Modules\CommercialOpportunity\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/** A service the company sells (catalog editable from the application). */
class CommercialService extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['relevant_categories' => 'array', 'is_active' => 'boolean', 'commercial_value' => 'integer'];

    public function signals(): BelongsToMany
    {
        return $this->belongsToMany(SignalDefinition::class, 'opportunity_signal_service', 'commercial_service_id', 'opportunity_signal_definition_id');
    }
}
