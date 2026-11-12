<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Application\Support\EvidenceLimiter;
use App\Modules\Assessments\Domain\Contracts\AnalyzerInterface;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\AnalyzerRunStatus;
use App\Modules\Assessments\Domain\Enums\AssessmentStatus;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Domain\Models\AssessmentAnalyzerRun;
use App\Modules\Assessments\Events\AssessmentCompleted;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\WebsiteAnalysis\Application\Security\UrlSafetyValidator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Executes the analyzers of one assessment. Each analyzer is isolated: an
 * exception or failure in one (e.g. DNS) never prevents the others (e.g. TLS).
 * Re-running a job resumes: analyzers already finished are not repeated.
 */
class AssessmentRunner
{
    public function __construct(
        private readonly AssessmentTypeRegistry $types,
        private readonly UrlSafetyValidator $validator,
        private readonly PoliteFetcher $fetcher,
        private readonly AssessmentScoreCalculator $scorer,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
    ) {}

    public function run(Assessment $assessment, ?TrackedProcess $process): void
    {
        if ($assessment->status->isFinished()) {
            return;
        }
        $type = $this->types->get($assessment->type);
        $assessment->update(['status' => AssessmentStatus::Running, 'started_at' => $assessment->started_at ?? now()]);
        $this->tracker->running($process, count($type->analyzers));

        try {
            $target = $this->validator->validate((string) $assessment->target_url);
        } catch (BusinessRuleException $e) {
            $this->fail($assessment, $process, $e->getMessage());

            return;
        }

        $company = $assessment->company;
        $context = new AnalysisContext(
            $assessment->uuid, $assessment->type,
            ['id' => $company->id, 'name' => $company->name, 'category' => $company->business_category, 'phone' => $company->phone_normalized, 'email' => $company->email, 'city' => $company->city],
            $target, $this->fetcher, (int) config('assessments.http.request_budget', 15),
        );

        foreach ($type->analyzers as $index => $class) {
            if ($this->wasCancelled($assessment)) {
                $this->tracker->cancel($process, 'Cancelled by a user');

                return;
            }
            /** @var AnalyzerInterface $analyzer */
            $analyzer = app($class);
            $done = AssessmentAnalyzerRun::query()->where('assessment_id', $assessment->id)->where('analyzer', $analyzer->key())->first();
            if ($done && $done->status !== AnalyzerRunStatus::Error) {
                continue;
            }
            $this->execute($assessment, $analyzer, $context);
            $this->tracker->advance($process, $index + 1);
        }

        $this->finalize($assessment, $process);
    }

    private function execute(Assessment $assessment, AnalyzerInterface $analyzer, AnalysisContext $context): void
    {
        $startedAt = now();
        $started = hrtime(true);
        try {
            $result = $analyzer->analyze($context);
        } catch (Throwable $e) {
            Log::channel('analysis')->warning('assessment.analyzer_failed', ['assessment' => $assessment->uuid, 'analyzer' => $analyzer->key(), 'error' => $e->getMessage()]);
            $result = AnalyzerResult::error(mb_substr($e->getMessage(), 0, 500));
        }
        $duration = (int) ((hrtime(true) - $started) / 1_000_000);
        $limits = (array) config('assessments.limits');

        DB::transaction(function () use ($assessment, $analyzer, $result, $startedAt, $duration, $limits) {
            AssessmentAnalyzerRun::updateOrCreate(['assessment_id' => $assessment->id, 'analyzer' => $analyzer->key()], [
                'category' => $analyzer->category(), 'analyzer_version' => $analyzer->version(), 'status' => $result->status,
                'data' => $result->data ? EvidenceLimiter::limit($result->data, (int) ($limits['observation_bytes'] ?? 16000)) : null,
                'message' => $result->message ? mb_substr($result->message, 0, 1000) : null,
                'duration_ms' => $duration, 'started_at' => $startedAt, 'finished_at' => now(),
            ]);
            $assessment->findings()->where('analyzer', $analyzer->key())->delete();
            $seen = [];
            foreach ($result->findings as $f) {
                $fingerprint = sha1($assessment->type.'|'.$f->code.'|'.($f->affected ?? ''));
                if (isset($seen[$fingerprint])) {
                    continue; // one finding per code/affected resource
                }
                $seen[$fingerprint] = true;
                $assessment->findings()->create([
                    'company_id' => $assessment->company_id, 'type' => $assessment->type,
                    'analyzer' => $analyzer->key(), 'analyzer_version' => $analyzer->version(),
                    'code' => $f->code, 'category' => $f->category ?: $analyzer->category(), 'status' => $f->status, 'severity' => $f->severity,
                    'confidence' => max(0, min(1, $f->confidence)), 'title' => mb_substr($f->title, 0, 255),
                    'description' => $f->description ?: null, 'recommendation' => $f->recommendation ?: null, 'params' => $f->params ?: null,
                    'evidence' => $f->evidence ? EvidenceLimiter::limit($f->evidence, (int) ($limits['evidence_bytes'] ?? 4000)) : null,
                    'affected' => $f->affected ? mb_substr($f->affected, 0, 2048) : null, 'reference' => $f->reference,
                    'fingerprint' => $fingerprint, 'detected_at' => now(),
                ]);
            }
        });
    }

    private function finalize(Assessment $assessment, ?TrackedProcess $process): void
    {
        $type = $this->types->get($assessment->type);
        $runs = $assessment->runs()->get();
        $findings = $assessment->findings()->get();
        $errors = $runs->where('status', AnalyzerRunStatus::Error)->count();
        $status = match (true) {
            $runs->isEmpty() || $errors === $runs->count() => AssessmentStatus::Failed,
            $errors > 0 => AssessmentStatus::PartiallyCompleted,
            default => AssessmentStatus::Completed,
        };
        $score = $this->scorer->calculate($type, $runs, $findings);

        $assessment->update([
            'status' => $status,
            'score' => $status === AssessmentStatus::Failed ? null : $score['breakdown']->score,
            'coverage' => $score['breakdown']->coverage,
            'confidence' => $score['confidence'],
            'score_profile_version' => $score['profile_version'],
            'scoring_version' => $score['scoring_version'],
            'score_breakdown' => $score['breakdown']->factors,
            'summary' => $score['summary'],
            'finished_at' => now(),
            'expires_at' => now()->addDays($type->validityDays),
            'duration_ms' => $assessment->started_at ? (int) $assessment->started_at->diffInMilliseconds(now()) : null,
            'error_message' => $errors ? mb_substr($runs->where('status', AnalyzerRunStatus::Error)->map(fn ($r) => "{$r->analyzer}: {$r->message}")->implode(' | '), 0, 1000) : null,
        ]);

        $detected = $score['summary']['by_severity'];
        $total = array_sum($detected);
        if ($status === AssessmentStatus::Failed) {
            $this->tracker->fail($process, (string) $assessment->error_message);
        } else {
            $this->tracker->complete($process, ':count issue(s) detected', ['count' => $total]);
        }
        $this->activity->log($type->module, "assessment.{$status->value}", ':type :status: :count issue(s) detected', 'assessment', $assessment->id, $assessment->company_id,
            userId: $assessment->requested_by, level: $status === AssessmentStatus::Failed ? 'error' : 'info',
            replace: ['type' => ['t' => $type->label], 'status' => ['t' => str_replace('_', ' ', $status->value)], 'count' => $total]);
        Log::channel('analysis')->info('assessment.finished', ['assessment' => $assessment->uuid, 'type' => $assessment->type, 'status' => $status->value, 'score' => $assessment->score]);

        if ($status->hasResults()) {
            AssessmentCompleted::dispatch($assessment->fresh());
        }
    }

    public function fail(Assessment $assessment, ?TrackedProcess $process, string $error): void
    {
        $assessment->update(['status' => AssessmentStatus::Failed, 'error_message' => mb_substr($error, 0, 1000), 'finished_at' => now()]);
        $this->tracker->fail($process, $error);
        $label = $this->types->has($assessment->type) ? $this->types->get($assessment->type)->label : $assessment->type;
        $this->activity->log('Assessments', 'assessment.failed', ':type failed: :error', 'assessment', $assessment->id, $assessment->company_id, userId: $assessment->requested_by, level: 'error', replace: ['type' => ['t' => $label], 'error' => mb_substr($error, 0, 200)]);
    }

    private function wasCancelled(Assessment $assessment): bool
    {
        return Assessment::query()->whereKey($assessment->id)->value('status') === AssessmentStatus::Cancelled->value;
    }
}
