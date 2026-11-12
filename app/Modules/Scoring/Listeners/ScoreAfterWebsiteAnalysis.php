<?php

namespace App\Modules\Scoring\Listeners;

use App\Modules\Scoring\Application\ScoringService;
use App\Modules\WebsiteAnalysis\Events\WebsiteAnalysisCompleted;

class ScoreAfterWebsiteAnalysis
{
    public function __construct(private readonly ScoringService $scoring) {}

    public function handle(WebsiteAnalysisCompleted $event): void
    {
        $this->scoring->scoreWebsite($event->analysis);
        $this->scoring->scoreOpportunity($event->analysis->company);
    }
}
