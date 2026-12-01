<?php

namespace App\Modules\AIAnalysis\Listeners;

use App\Modules\AIAnalysis\Application\Services\AiAnalysisService;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;
use App\Modules\WebsiteAnalysis\Events\WebsiteAnalysisCompleted;
use Illuminate\Support\Facades\Log;

class RunAiAfterWebsiteAnalysis
{
    public function __construct(private readonly AiAnalysisService $service, private readonly StructuredGeneratorInterface $generator) {}

    public function handle(WebsiteAnalysisCompleted $event): void
    {
        if (! settings('ai.auto_run_after_website_analysis', false) || ! $this->generator->isConfigured()) {
            return;
        }
        try {
            $this->service->requestFullAnalysis($event->analysis);
        } catch (BusinessRuleException $e) {
            Log::channel('ai')->warning('ai.auto_run_skipped', ['analysis' => $event->analysis->uuid, 'reason' => $e->getMessage()]);
        }
    }
}
