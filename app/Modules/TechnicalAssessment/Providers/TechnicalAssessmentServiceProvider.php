<?php

namespace App\Modules\TechnicalAssessment\Providers;

use App\Modules\Assessments\Application\Services\AssessmentTypeRegistry;
use App\Modules\Assessments\Domain\DTOs\AssessmentTypeDefinition;
use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\TechnicalAssessment\Listeners\RunTechnicalAssessmentAfterWebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Events\WebsiteAnalysisCompleted;
use Illuminate\Support\Facades\Event;

/** Technical assessment of the website and digital presence, built on WebsiteAnalysis results. */
class TechnicalAssessmentServiceProvider extends ModuleServiceProvider
{
    public const TYPE = 'technical';

    protected function moduleName(): string
    {
        return 'TechnicalAssessment';
    }

    protected function bootModule(): void
    {
        $this->app->make(AssessmentTypeRegistry::class)->register(new AssessmentTypeDefinition(
            type: self::TYPE,
            label: 'Technical Assessment',
            module: 'TechnicalAssessment',
            analyzers: (array) config('technical_assessment.analyzers'),
            categories: (array) config('technical_assessment.categories'),
            scoreProfile: 'technical',
            validityDays: (int) config('technical_assessment.validity_days', 30),
        ));
        Event::listen(WebsiteAnalysisCompleted::class, RunTechnicalAssessmentAfterWebsiteAnalysis::class);
    }
}
