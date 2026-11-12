<?php

namespace App\Modules\WebsiteAnalysis\Jobs;

use App\Modules\Core\Jobs\Concerns\TracksProcess;
use App\Modules\WebsiteAnalysis\Application\Services\WebsiteAnalysisPipeline;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class FinalizeWebsiteAnalysisJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksProcess;

    public int $tries = 3;

    public int $timeout = 60;

    public function __construct(public readonly int $analysisId) {}

    public function handle(WebsiteAnalysisPipeline $pipeline): void
    {
        $this->restoreContext();
        if ($analysis = WebsiteAnalysis::find($this->analysisId)) {
            $pipeline->finalize($analysis, $this->trackedProcess());
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($analysis = WebsiteAnalysis::find($this->analysisId)) {
            app(WebsiteAnalysisPipeline::class)->fail($analysis, $this->trackedProcess(), $e?->getMessage() ?? 'Finalization failed');
        }
    }
}
