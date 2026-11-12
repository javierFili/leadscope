<?php

namespace App\Modules\Scoring\Providers;

use App\Modules\AIAnalysis\Events\AiAnalysisCompleted;
use App\Modules\Core\Providers\ModuleServiceProvider;
use App\Modules\Scoring\Listeners\RescoreOpportunityAfterAi;
use App\Modules\Scoring\Listeners\ScoreAfterWebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Events\WebsiteAnalysisCompleted;
use Illuminate\Support\Facades\Event;

class ScoringServiceProvider extends ModuleServiceProvider
{
    protected function moduleName(): string
    {
        return 'Scoring';
    }

    protected function bootModule(): void
    {
        Event::listen(WebsiteAnalysisCompleted::class, ScoreAfterWebsiteAnalysis::class);
        Event::listen(AiAnalysisCompleted::class, RescoreOpportunityAfterAi::class);
    }
}
