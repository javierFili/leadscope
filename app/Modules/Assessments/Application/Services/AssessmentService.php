<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Domain\Enums\AssessmentStatus;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Jobs\RunAssessmentJob;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Use cases: request (deduplicated, validity-aware), cancel and retry assessments. */
class AssessmentService
{
    public function __construct(
        private readonly AssessmentTypeRegistry $types,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
        private readonly CorrelationContext $correlation,
    ) {}

    /**
     * Queues an assessment. With $reuseValid = true a still-valid previous result
     * is returned instead of analyzing the site again (data validity control).
     */
    public function request(Company $company, string $type, string $trigger = 'manual', bool $reuseValid = false): Assessment
    {
        $definition = $this->types->get($type);
        if ($definition->requiresWebsite && ! $company->website) {
            throw new BusinessRuleException('This company has no website to analyze.', 'no_website');
        }
        if ($reuseValid && ($valid = $this->latestValid($company, $type))) {
            return $valid;
        }

        try {
            return Cache::lock("assessment:{$type}:{$company->id}", 15)->block(5, function () use ($company, $type, $trigger, $definition) {
                $active = Assessment::query()->where('company_id', $company->id)->where('type', $type)
                    ->whereIn('status', [AssessmentStatus::Pending, AssessmentStatus::Running])->exists();
                if ($active) {
                    throw new BusinessRuleException('An assessment of this type is already in progress for this company.', 'assessment_in_progress');
                }

                return DB::transaction(function () use ($company, $type, $trigger, $definition) {
                    $assessment = Assessment::create([
                        'company_id' => $company->id, 'type' => $type, 'status' => AssessmentStatus::Pending,
                        'target_url' => $company->website, 'target_host' => parse_url((string) $company->website, PHP_URL_HOST) ?: null,
                        'engine_version' => Assessment::ENGINE_VERSION, 'requested_by' => Auth::id(), 'trigger' => $trigger,
                        'correlation_id' => $this->correlation->get(),
                    ]);
                    $process = $this->tracker->start($definition->module, "{$type}_assessment", ':type: :name', 'assessment', $assessment->id, $company->id, count($definition->analyzers), ['type' => ['t' => $definition->label], 'name' => $company->name]);
                    $assessment->update(['tracked_process_id' => $process->id]);
                    $this->activity->log($definition->module, 'assessment.requested', ':type requested', 'assessment', $assessment->id, $company->id, replace: ['type' => ['t' => $definition->label]]);

                    $job = new RunAssessmentJob($assessment->id);
                    $job->processId = $process->id;
                    $job->correlationId = $this->correlation->get();
                    dispatch($job);

                    return $assessment;
                });
            });
        } catch (LockTimeoutException) {
            throw new BusinessRuleException('An assessment of this type is already in progress for this company.', 'assessment_in_progress');
        }
    }

    public function cancel(Assessment $assessment): Assessment
    {
        if (! $assessment->status->isActive()) {
            throw new BusinessRuleException('Only pending or running assessments can be cancelled.', 'not_cancellable');
        }
        $assessment->update(['status' => AssessmentStatus::Cancelled, 'finished_at' => now(), 'error_message' => 'Cancelled by a user']);
        $this->tracker->cancel(TrackedProcess::find($assessment->tracked_process_id), 'Cancelled by a user');
        $this->activity->log('Assessments', 'assessment.cancelled', ':type cancelled', 'assessment', $assessment->id, $assessment->company_id, replace: ['type' => ['t' => $this->types->get($assessment->type)->label]]);

        return $assessment;
    }

    /** Runs again a failed / partial / cancelled assessment as a new execution (history is kept). */
    public function retry(Assessment $assessment): Assessment
    {
        if (! in_array($assessment->status, [AssessmentStatus::Failed, AssessmentStatus::PartiallyCompleted, AssessmentStatus::Cancelled], true)) {
            throw new BusinessRuleException('Only failed, partial or cancelled assessments can be retried.', 'not_retryable');
        }

        return $this->request($assessment->company, $assessment->type, 'retry');
    }

    public function latestValid(Company $company, string $type): ?Assessment
    {
        return Assessment::query()->where('company_id', $company->id)->where('type', $type)->usable()
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()))->latest('id')->first();
    }
}
