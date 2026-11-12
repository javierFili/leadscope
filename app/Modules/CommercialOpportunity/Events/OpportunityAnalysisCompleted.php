<?php

namespace App\Modules\CommercialOpportunity\Events;

use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** A new (changed) opportunity analysis was stored. Extension point (notifications, CRM sync...). */
class OpportunityAnalysisCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(public readonly OpportunityAnalysis $analysis) {}
}
