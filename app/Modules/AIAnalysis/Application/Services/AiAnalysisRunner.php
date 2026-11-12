<?php

namespace App\Modules\AIAnalysis\Application\Services;

use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisStatus;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\AIAnalysis\Events\AiAnalysisCompleted;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * evidence → versioned prompt → structured JSON (schema enforced by the API)
 * → local schema + semantic validation → persistence → event.
 */
class AiAnalysisRunner
{
    public function __construct(
        private readonly DefinitionRegistry $definitions,
        private readonly EvidencePackageBuilder $evidence,
        private readonly StructuredGeneratorInterface $generator,
        private readonly ProcessTracker $tracker,
        private readonly ActivityLogger $activity,
    ) {}

    public function run(AiAnalysis $ai, ?TrackedProcess $process): void
    {
        if ($ai->status->isFinished()) {
            return;
        }
        $definition = $this->definitions->get($ai->type->value);
        $prompt = $this->definitions->register($definition);
        $package = $this->evidence->build($ai->company, $ai->websiteAnalysis);
        $context = ($ai->context ?? []) + ['language' => $ai->language];

        $ai->update([
            'status' => AiAnalysisStatus::Running, 'started_at' => $ai->started_at ?? now(), 'attempts' => $ai->attempts + 1,
            'prompt_version_id' => $prompt->id, 'schema_version' => $definition->schemaVersion(),
            'input_reference' => $package->inputReference, 'input_hash' => $package->hash(),
        ]);
        $this->tracker->running($process);

        $result = $this->generator->generate(new StructuredGenerationRequest(
            system: $definition->systemPrompt(),
            prompt: $definition->buildUserPrompt($package, $context),
            schema: $definition->schema(),
            operation: $ai->type->value,
        ));

        $checked = $definition->postValidate($result->data, $package, $context);
        if ($checked['errors']) {
            throw ProviderResponseException::invalid($this->generator->providerName(), implode(' ', $checked['errors']));
        }

        DB::transaction(function () use ($ai, $result, $checked) {
            $ai->result()->updateOrCreate([], [
                'result' => $checked['result'],
                'discarded_items' => $checked['discarded'] ?: null,
                'validated_at' => now(),
            ]);
            if ($ai->type === AiAnalysisType::WebsiteFindings && $ai->websiteAnalysis) {
                $ai->websiteAnalysis->findings()->where('source', 'ai')->delete();
                foreach ($checked['result']['findings'] as $f) {
                    $ai->websiteAnalysis->findings()->create([
                        'company_id' => $ai->company_id, 'code' => 'ai_'.substr(md5($f['title'].$f['source_metric']), 0, 12),
                        'title' => $f['title'], 'category' => $f['category'], 'severity' => $f['severity'], 'description' => $f['description'],
                        'evidence' => $f['evidence'], 'recommendation' => $f['recommendation'], 'source_metric' => $f['source_metric'],
                        'source' => 'ai', 'confidence' => $f['confidence'], 'ai_analysis_id' => $ai->id,
                    ]);
                }
            }
            $ai->update([
                'status' => AiAnalysisStatus::Completed, 'model' => $result->model, 'input_tokens' => $result->inputTokens,
                'output_tokens' => $result->outputTokens, 'stop_reason' => $result->stopReason, 'served_by_fallback' => $result->servedByFallback,
                'duration_ms' => $result->durationMs, 'finished_at' => now(), 'error_message' => null,
            ]);
        });

        $discarded = count($checked['discarded']);
        $this->tracker->complete($process, $discarded ? ':count unsupported item(s) discarded' : null, ['count' => $discarded]);
        $this->activity->log('AIAnalysis', 'ai.completed', $discarded ? 'AI :type completed (:count unsupported item(s) discarded)' : 'AI :type completed', 'ai_analysis', $ai->id, $ai->company_id, ['model' => $result->model, 'tokens' => [$result->inputTokens, $result->outputTokens]], $ai->requested_by, replace: ['type' => ['t' => $ai->type->label()], 'count' => $discarded]);
        Log::channel('ai')->info('ai.completed', ['ai' => $ai->uuid, 'type' => $ai->type->value, 'model' => $result->model, 'input_tokens' => $result->inputTokens, 'output_tokens' => $result->outputTokens, 'discarded' => $discarded]);

        AiAnalysisCompleted::dispatch($ai->fresh(['result']));
    }

    public function fail(AiAnalysis $ai, ?TrackedProcess $process, string $error): void
    {
        $ai->update(['status' => AiAnalysisStatus::Failed, 'error_message' => mb_substr($error, 0, 1000), 'finished_at' => now()]);
        $this->tracker->fail($process ?? TrackedProcess::find($ai->tracked_process_id), $error);
        $this->activity->log('AIAnalysis', 'ai.failed', 'AI :type failed: :error', 'ai_analysis', $ai->id, $ai->company_id, userId: $ai->requested_by, level: 'error', replace: ['type' => ['t' => $ai->type->label()], 'error' => mb_substr($error, 0, 200)]);
        Log::channel('ai')->error('ai.failed', ['ai' => $ai->uuid, 'error' => $error]);
    }
}
