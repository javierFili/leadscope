<?php

namespace App\Modules\Scoring\Listeners;

use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\AIAnalysis\Events\AiAnalysisCompleted;
use App\Modules\Scoring\Application\ScoringService;

class RescoreOpportunityAfterAi
{
    public function __construct(private readonly ScoringService $scoring) {}

    public function handle(AiAnalysisCompleted $event): void
    {
        if ($event->analysis->type === AiAnalysisType::BusinessOpportunities) {
            $this->scoring->scoreOpportunity($event->analysis->company);
        }
    }
}
