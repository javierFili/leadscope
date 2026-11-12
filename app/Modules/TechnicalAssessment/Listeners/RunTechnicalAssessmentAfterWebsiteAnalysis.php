<?php

namespace App\Modules\TechnicalAssessment\Listeners;

use App\Modules\Assessments\Application\Services\AssessmentService;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\TechnicalAssessment\Providers\TechnicalAssessmentServiceProvider;
use App\Modules\WebsiteAnalysis\Events\WebsiteAnalysisCompleted;
use Illuminate\Support\Facades\Log;

/** New PageSpeed data → refresh the technical assessment (it reads, never re-runs, PageSpeed). */
class RunTechnicalAssessmentAfterWebsiteAnalysis
{
    public function __construct(private readonly AssessmentService $assessments) {}

    public function handle(WebsiteAnalysisCompleted $event): void
    {
        if (! config('technical_assessment.auto_after_website_analysis', true) || ! $event->analysis->company?->website) {
            return;
        }
        try {
            $this->assessments->request($event->analysis->company, TechnicalAssessmentServiceProvider::TYPE, 'website_analysis');
        } catch (BusinessRuleException $e) {
            Log::channel('analysis')->info('technical_assessment.auto_skipped', ['company' => $event->analysis->company_id, 'reason' => $e->getMessage()]);
        }
    }
}
