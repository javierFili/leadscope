<?php

namespace App\Modules\CompanyIntelligence\Listeners;

use App\Modules\Assessments\Events\AssessmentCompleted;
use App\Modules\CompanyIntelligence\Application\Contributors\AssessmentContributor;
use Illuminate\Support\Facades\Log;
use Throwable;

class RecordFactsFromAssessment
{
    public function __construct(private readonly AssessmentContributor $contributor) {}

    public function handle(AssessmentCompleted $event): void
    {
        if ($event->assessment->type !== 'technical') {
            return;
        }
        try {
            $this->contributor->contribute($event->assessment->company_id);
        } catch (Throwable $e) { // facts never break the assessment flow
            Log::warning('intelligence.assessment_facts_failed', ['assessment' => $event->assessment->uuid, 'error' => $e->getMessage()]);
        }
    }
}
