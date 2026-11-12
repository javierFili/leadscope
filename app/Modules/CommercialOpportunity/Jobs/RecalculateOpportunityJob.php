<?php

namespace App\Modules\CommercialOpportunity\Jobs;

use App\Modules\CommercialOpportunity\Application\OpportunityAnalysisService;
use App\Modules\Core\Jobs\Concerns\TracksProcess;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/** Recomputes the opportunity analysis of one company (DB-only work, `analysis` queue). */
class RecalculateOpportunityJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksProcess;

    public int $tries = 2;

    public int $timeout = 60;

    public function __construct(public readonly int $companyId, public readonly string $trigger = 'manual', public readonly ?int $userId = null)
    {
        $this->onQueue('analysis');
    }

    public function handle(OpportunityAnalysisService $service): void
    {
        $this->restoreContext();
        if ($company = Company::find($this->companyId)) {
            $service->recalculate($company, $this->trigger, $this->userId, $this->trackedProcess());
        }
    }

    public function failed(?Throwable $e): void
    {
        $this->tracker()->fail($this->trackedProcess(), $e?->getMessage() ?? 'Opportunity analysis failed');
    }
}
