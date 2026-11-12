<?php

namespace App\Modules\Discovery\Jobs;

use App\Modules\Core\Jobs\Concerns\TracksProcess;
use App\Modules\Discovery\Application\Services\DiscoveryRunner;
use App\Modules\Discovery\Domain\Models\DiscoveryRun;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\RateLimitedException;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Throwable;

class RunDiscoveryJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels, TracksProcess;

    public int $tries = 3;

    public int $timeout = 170;

    public int $uniqueFor = 900;

    public function __construct(public readonly int $runId)
    {
        $this->onQueue('discovery');
    }

    public function uniqueId(): string
    {
        return (string) $this->runId;
    }

    /** @return list<int> seconds between attempts */
    public function backoff(): array
    {
        return [30, 120];
    }

    public function handle(DiscoveryRunner $runner): void
    {
        $this->restoreContext();
        $run = DiscoveryRun::find($this->runId);
        if (! $run) {
            return;
        }

        try {
            $runner->run($run, $this->trackedProcess());
        } catch (RateLimitedException $e) {
            $this->tracker()->retrying($this->trackedProcess(), $e->getMessage(), $this->attempts());
            $this->release($e->retryAfterSeconds);
        } catch (IntegrationException $e) {
            if (! $e->retryable) {
                $runner->fail($run, $this->trackedProcess(), $e->getMessage());

                return; // definitive: do not retry configuration/auth errors
            }
            $this->tracker()->retrying($this->trackedProcess(), $e->getMessage(), $this->attempts());
            throw $e;
        }
    }

    public function failed(?Throwable $e): void
    {
        $run = DiscoveryRun::find($this->runId);
        if ($run && ! $run->status->isFinished()) {
            app(DiscoveryRunner::class)->fail($run, $this->trackedProcess(), $e?->getMessage() ?? 'Unknown error');
        }
    }
}
