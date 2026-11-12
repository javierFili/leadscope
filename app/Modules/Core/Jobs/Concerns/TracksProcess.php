<?php

namespace App\Modules\Core\Jobs\Concerns;

use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Support\CorrelationContext;

/**
 * Shared by module jobs: carries the correlation id from the dispatching
 * request into the worker and exposes the tracked dashboard process.
 */
trait TracksProcess
{
    public ?int $processId = null;

    public ?string $correlationId = null;

    protected function restoreContext(): void
    {
        if ($this->correlationId) {
            app(CorrelationContext::class)->set($this->correlationId);
        }
    }

    protected function trackedProcess(): ?TrackedProcess
    {
        return $this->processId ? TrackedProcess::find($this->processId) : null;
    }

    protected function tracker(): ProcessTracker
    {
        return app(ProcessTracker::class);
    }
}
