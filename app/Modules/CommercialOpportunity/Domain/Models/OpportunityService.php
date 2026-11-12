<?php

namespace App\Modules\CommercialOpportunity\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class OpportunityService extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['signal_codes' => 'array', 'priority_score' => 'float'];
}
