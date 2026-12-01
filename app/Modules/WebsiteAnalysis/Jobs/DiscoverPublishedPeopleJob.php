<?php

namespace App\Modules\WebsiteAnalysis\Jobs;

use App\Modules\Core\Jobs\Concerns\TracksProcess;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Application\Services\PeopleDiscoveryService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class DiscoverPublishedPeopleJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksProcess;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $companyId) {}

    public function handle(PeopleDiscoveryService $service): void
    {
        $this->restoreContext();
        if ($company = Company::find($this->companyId)) {
            $service->run($company, $this->trackedProcess());
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->tracker()->fail($this->trackedProcess(), $e?->getMessage() ?? 'People discovery failed');
    }
}
