<?php

namespace App\Modules\CommercialOpportunity\Domain\Models;

use Illuminate\Database\Eloquent\Model;

class OpportunitySignal extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['evidence' => 'array', 'confidence' => 'float', 'relevance' => 'float'];
}
