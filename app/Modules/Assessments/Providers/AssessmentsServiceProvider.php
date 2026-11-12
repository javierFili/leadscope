<?php

namespace App\Modules\Assessments\Providers;

use App\Modules\Assessments\Application\Services\AssessmentEvidenceContributor;
use App\Modules\Assessments\Application\Services\AssessmentTypeRegistry;
use App\Modules\Assessments\Application\Services\EloquentAssessmentReader;
use App\Modules\Assessments\Domain\Contracts\AssessmentReader;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Core\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Route;

/**
 * Shared assessment engine: persistence, runner, job, history/diff and read
 * contract. Assessment types (security, technical...) are registered by their
 * own modules through AssessmentTypeRegistry.
 */
class AssessmentsServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Assessments';
    }

    protected function registerModule(): void
    {
        $this->app->singleton(AssessmentTypeRegistry::class);
        $this->app->bind(AssessmentReader::class, EloquentAssessmentReader::class);
        $this->app->tag([AssessmentEvidenceContributor::class], 'ai.evidence_contributors');
    }

    protected function bootModule(): void
    {
        foreach (['assessment', 'fromAssessment', 'toAssessment'] as $param) {
            Route::bind($param, fn (string $v) => Assessment::where('uuid', $v)->firstOrFail());
        }
    }
}
