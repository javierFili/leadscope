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

class PrepareWebsiteAnalysisJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksProcess;

    public int $tries = 2;

    public int $timeout = 90; // homepage + up to two contact/legal pages

    public function __construct(public readonly int $analysisId) {}

    public function handle(WebsiteAnalysisPipeline $pipeline): void
    {
        $this->restoreContext();
        if ($analysis = WebsiteAnalysis::find($this->analysisId)) {
            // On unsafe/unreachable URLs the analysis is marked failed and the
            // following chained jobs become no-ops (they check the status).
            $pipeline->prepare($analysis, $this->trackedProcess());
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($analysis = WebsiteAnalysis::find($this->analysisId)) {
            app(WebsiteAnalysisPipeline::class)->fail($analysis, $this->trackedProcess(), $e?->getMessage() ?? 'Preparation failed');
        }
    }
}
