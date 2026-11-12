<?php

namespace App\Modules\Assessments\Jobs;

use App\Modules\Assessments\Application\Services\AssessmentRunner;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Core\Jobs\Concerns\TracksProcess;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** Runs every analyzer of one assessment on the existing `analysis` queue. */
class RunAssessmentJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksProcess;

    public int $tries = 2;

    public int $timeout = 170;

    public int $uniqueFor = 600;

    public function __construct(public readonly int $assessmentId)
    {
        $this->onQueue('analysis');
    }

    public function uniqueId(): string
    {
        return (string) $this->assessmentId;
    }

    public function backoff(): array
    {
        return [60];
    }

    public function handle(AssessmentRunner $runner): void
    {
        $this->restoreContext();
        if ($assessment = Assessment::find($this->assessmentId)) {
            $runner->run($assessment, $this->trackedProcess());
        }
    }

    public function failed(?Throwable $e): void
    {
        $assessment = Assessment::find($this->assessmentId);
        if ($assessment && ! $assessment->status->isFinished()) {
            app(AssessmentRunner::class)->fail($assessment, $this->trackedProcess(), $e?->getMessage() ?? 'Assessment failed');
        }
    }
}
