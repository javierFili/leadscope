<?php

namespace App\Modules\AIAnalysis\Jobs;

use App\Modules\AIAnalysis\Application\Services\AiAnalysisRunner;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\Core\Jobs\Concerns\TracksProcess;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\RateLimitedException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class RunAiAnalysisJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksProcess;

    public int $tries = 3;

    // Below DB_QUEUE_RETRY_AFTER (300): an email may need two Claude calls (draft + marketing review).
    public int $timeout = 280;

    public function __construct(public readonly int $aiAnalysisId)
    {
        $this->onQueue('ai');
    }

    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(AiAnalysisRunner $runner): void
    {
        $this->restoreContext();
        $ai = AiAnalysis::with(['company', 'websiteAnalysis'])->find($this->aiAnalysisId);
        if (! $ai) {
            return;
        }

        try {
            $runner->run($ai, $this->trackedProcess());
        } catch (RateLimitedException $e) {
            $this->tracker()->retrying($this->trackedProcess(), $e->getMessage(), $this->attempts());
            $this->release($e->retryAfterSeconds);
        } catch (IntegrationException $e) {
            if ($e->retryable && $this->attempts() < $this->tries) {
                $this->tracker()->retrying($this->trackedProcess(), $e->getMessage(), $this->attempts());
                throw $e;
            }
            $runner->fail($ai, $this->trackedProcess(), $e->getMessage());
        }
    }

    public function failed(?Throwable $e): void
    {
        $ai = AiAnalysis::find($this->aiAnalysisId);
        if ($ai && ! $ai->status->isFinished()) {
            app(AiAnalysisRunner::class)->fail($ai, $this->trackedProcess(), $e?->getMessage() ?? 'Unknown error');
        }
    }
}
