<?php

namespace App\Modules\CommercialOpportunity\Listeners;

use App\Modules\Assessments\Events\AssessmentCompleted;
use App\Modules\CommercialOpportunity\Jobs\RecalculateOpportunityJob;

/** New security/technical results → recompute the opportunity analysis (no-op if inputs did not change). */
class RecalculateOpportunityOnNewResults
{
    public function handle(AssessmentCompleted $event): void
    {
        if (config('commercial_opportunity.auto_recalculate', true)) {
            dispatch(new RecalculateOpportunityJob($event->assessment->company_id, $event->assessment->type.'_assessment'));
        }
    }
}
