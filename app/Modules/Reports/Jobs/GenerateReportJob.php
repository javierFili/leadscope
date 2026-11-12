<?php

namespace App\Modules\Reports\Jobs;

use App\Modules\Core\Jobs\Concerns\TracksProcess;
use App\Modules\Reports\Application\ReportService;
use App\Modules\Reports\Domain\Models\Report;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

class GenerateReportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, TracksProcess;

    public int $tries = 2;

    public int $timeout = 170;

    public function __construct(public readonly int $reportId)
    {
        $this->onQueue('reports');
    }

    public function backoff(): array
    {
        return [30];
    }

    public function handle(ReportService $service): void
    {
        $this->restoreContext();
        $report = Report::find($this->reportId);
        if ($report && in_array($report->status, ['queued', 'generating'], true)) {
            $service->generate($report, $this->trackedProcess());
        }
    }

    public function failed(?Throwable $e): void
    {
        if ($report = Report::find($this->reportId)) {
            app(ReportService::class)->fail($report, $this->trackedProcess(), $e?->getMessage() ?? 'Unknown error');
        }
    }
}
