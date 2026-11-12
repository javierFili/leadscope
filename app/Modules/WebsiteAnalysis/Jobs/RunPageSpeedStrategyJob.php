<?php

namespace App\Modules\WebsiteAnalysis\Jobs;

use App\Modules\Core\Jobs\Concerns\TracksProcess;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\RateLimitedException;
use App\Modules\WebsiteAnalysis\Application\Services\WebsiteAnalysisPipeline;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysisRun;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class RunPageSpeedStrategyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksProcess;

    public int $tries = 3;

    public int $timeout = 175;

    public function __construct(public readonly int $analysisId, public readonly string $strategy) {}

    public function backoff(): array
    {
        return [60, 180];
    }

    public function handle(WebsiteAnalysisPipeline $pipeline): void
    {
        $this->restoreContext();
        $analysis = WebsiteAnalysis::find($this->analysisId);
        if (! $analysis) {
            return;
        }

        try {
            $pipeline->runStrategy($analysis, $this->strategy, $this->trackedProcess());
        } catch (RateLimitedException $e) {
            $this->release($e->retryAfterSeconds);
        } catch (IntegrationException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                $this->tracker()->retrying($this->trackedProcess(), $e->getMessage(), $this->attempts());
                throw $e;
            }
            // Definitive failure of this strategy: record it and let the chain continue
            // (the analysis can still be completed as "partial" with the other strategy).
            $this->markRunFailed($e->getMessage());
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->markRunFailed($e?->getMessage() ?? 'Strategy failed');
        // The chain stops when a job fails: finalize explicitly so the analysis does not hang.
        $finalize = new FinalizeWebsiteAnalysisJob($this->analysisId);
        $finalize->processId = $this->processId;
        $finalize->correlationId = $this->correlationId;
        dispatch($finalize->onQueue('analysis'));
    }

    private function markRunFailed(string $error): void
    {
        $run = WebsiteAnalysisRun::firstOrCreate(['website_analysis_id' => $this->analysisId, 'strategy' => $this->strategy], ['status' => 'failed']);
        app(WebsiteAnalysisPipeline::class)->failRun($run, $error);
    }
}
