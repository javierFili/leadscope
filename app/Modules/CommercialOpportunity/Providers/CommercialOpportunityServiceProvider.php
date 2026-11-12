<?php

namespace App\Modules\CommercialOpportunity\Providers;

use App\Modules\Assessments\Events\AssessmentCompleted;
use App\Modules\CommercialOpportunity\Application\CommercialEvidenceContributor;
use App\Modules\CommercialOpportunity\Console\SyncCatalogCommand;
use App\Modules\CommercialOpportunity\Domain\Models\CommercialService;
use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\CommercialOpportunity\Domain\Models\SignalDefinition;
use App\Modules\CommercialOpportunity\Listeners\RecalculateOpportunityOnNewResults;
use App\Modules\Core\Providers\ModuleServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

/** Turns security/technical results into evidenced, prioritized commercial opportunities. */
class CommercialOpportunityServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'CommercialOpportunity';
    }

    protected function registerModule(): void
    {
        $this->app->tag([CommercialEvidenceContributor::class], 'ai.evidence_contributors');
    }

    protected function bootModule(): void
    {
        Route::bind('opportunityAnalysis', fn (string $v) => OpportunityAnalysis::where('uuid', $v)->firstOrFail());
        Route::bind('service', fn (string $v) => CommercialService::where('code', $v)->firstOrFail());
        Route::bind('signal', fn (string $v) => SignalDefinition::where('code', $v)->firstOrFail());
        Event::listen(AssessmentCompleted::class, RecalculateOpportunityOnNewResults::class);
        if ($this->app->runningInConsole()) {
            $this->commands([SyncCatalogCommand::class]);
        }
    }
}
