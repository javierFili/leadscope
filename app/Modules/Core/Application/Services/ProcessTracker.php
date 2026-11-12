<?php

namespace App\Modules\Core\Application\Services;

use App\Modules\Core\Domain\Enums\ProcessStatus;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Support\CorrelationContext;
use Illuminate\Support\Facades\Auth;

class ProcessTracker
{
    public function __construct(private readonly CorrelationContext $correlation) {}

    public function start(
        string $module,
        string $type,
        string $label,
        ?string $subjectType = null,
        ?int $subjectId = null,
        ?int $companyId = null,
        ?int $total = null,
        array $labelParams = [],
    ): TrackedProcess {
        return TrackedProcess::create([
            'module' => $module,
            'type' => $type,
            'label' => mb_substr($label, 0, 255),
            'label_params' => $labelParams ?: null,
            'status' => ProcessStatus::Queued,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'company_id' => $companyId,
            'progress_current' => 0,
            'progress_total' => $total,
            'user_id' => Auth::id(),
            'correlation_id' => $this->correlation->get(),
        ]);
    }

    public function running(?TrackedProcess $process, ?int $total = null): void
    {
        $process?->update([
            'status' => ProcessStatus::Running,
            'started_at' => $process->started_at ?? now(),
            'progress_total' => $total ?? $process->progress_total,
            'error_message' => null,
        ]);
    }

    public function advance(?TrackedProcess $process, int $current, ?int $total = null): void
    {
        $process?->update(['progress_current' => $current] + ($total !== null ? ['progress_total' => $total] : []));
    }

    /** @param array<string, mixed> $params placeholders of the (English template) message */
    public function complete(?TrackedProcess $process, ?string $message = null, array $params = []): void
    {
        $process?->update([
            'status' => ProcessStatus::Completed,
            'finished_at' => now(),
            'progress_current' => $process->progress_total ?? $process->progress_current,
            'result_message' => $message,
            'result_params' => $params ?: null,
        ]);
    }

    public function fail(?TrackedProcess $process, string $error): void
    {
        $process?->update([
            'status' => ProcessStatus::Failed,
            'finished_at' => now(),
            'error_message' => mb_substr($error, 0, 1000),
        ]);
    }

    public function cancel(?TrackedProcess $process, ?string $message = null): void
    {
        $process?->update([
            'status' => ProcessStatus::Cancelled,
            'finished_at' => now(),
            'result_message' => $message,
        ]);
    }

    public function retrying(?TrackedProcess $process, string $error, int $attempt): void
    {
        $process?->update([
            'status' => ProcessStatus::Queued,
            'error_message' => mb_substr("Attempt {$attempt} failed: {$error}", 0, 1000),
        ]);
    }
}
