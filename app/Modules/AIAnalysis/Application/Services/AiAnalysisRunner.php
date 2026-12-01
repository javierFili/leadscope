<?php

namespace App\Modules\AIAnalysis\Application\Services;

use App\Modules\AIAnalysis\Domain\Contracts\RefinableDefinition;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisStatus;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\AIAnalysis\Events\AiAnalysisCompleted;
use App\Modules\Core\Application\Services\ActivityLogger;
use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Integrations\Application\UsageContext;
use App\Modules\Integrations\Domain\Contracts\StructuredGeneratorInterface;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationRequest;
use App\Modules\Integrations\Domain\DTOs\StructuredGenerationResult;
use App\Modules\Integrations\Domain\Exceptions\IntegrationException;
use App\Modules\Integrations\Domain\Exceptions\ProviderResponseException;
use App\Modules\Integrations\Domain\Models\ProviderUsageLog;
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
        private readonly UsageContext $usageContext,
    ) {}

    public function run(AiAnalysis $ai, ?TrackedProcess $process): void
    {
        if ($ai->status->isFinished()) {
            return;
        }
        // Every provider call made for this analysis is attributed to it (cost per company / analysis / tier).
        $this->usageContext->within($ai->company_id, $ai->id, $ai->tier, fn () => $this->execute($ai, $process));
    }

    private function execute(AiAnalysis $ai, ?TrackedProcess $process): void
    {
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
            tier: $ai->tier,
        ));

        $checked = $definition->postValidate($result->data, $package, $context);
        if ($checked['errors']) {
            throw ProviderResponseException::invalid($this->generator->providerName(), implode(' ', $checked['errors']));
        }
        $usage = ['input' => $result->inputTokens, 'output' => $result->outputTokens, 'duration' => $result->durationMs];
        if ($definition instanceof RefinableDefinition && $definition->needsRefinement($context)) {
            [$result, $checked] = $this->refine($definition, $package, $context, $result, $checked, $usage);
        }

        DB::transaction(function () use ($ai, $result, $checked, $usage) {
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
                'status' => AiAnalysisStatus::Completed, 'model' => $result->model, 'input_tokens' => $usage['input'],
                'output_tokens' => $usage['output'], 'stop_reason' => $result->stopReason, 'served_by_fallback' => $result->servedByFallback,
                'duration_ms' => $usage['duration'], 'finished_at' => now(), 'error_message' => null,
                'estimated_cost_usd' => ProviderUsageLog::query()->where('ai_analysis_id', $ai->id)->sum('estimated_cost_usd'),
            ]);
        });

        $discarded = count($checked['discarded']);
        $this->tracker->complete($process, $discarded ? ':count unsupported item(s) discarded' : null, ['count' => $discarded]);
        $this->activity->log('AIAnalysis', 'ai.completed', $discarded ? 'AI :type completed (:count unsupported item(s) discarded)' : 'AI :type completed', 'ai_analysis', $ai->id, $ai->company_id, ['model' => $result->model, 'tokens' => [$usage['input'], $usage['output']]], $ai->requested_by, replace: ['type' => ['t' => $ai->type->label()], 'count' => $discarded]);
        Log::channel('ai')->info('ai.completed', ['ai' => $ai->uuid, 'type' => $ai->type->value, 'model' => $result->model, 'input_tokens' => $usage['input'], 'output_tokens' => $usage['output'], 'discarded' => $discarded]);

        AiAnalysisCompleted::dispatch($ai->fresh(['result']));
    }

    /**
     * Second pass (e.g. marketing review of an email): same schema and evidence,
     * same post-validation. The first draft is kept in the result for audit; if the
     * review fails or does not validate, the first draft is used with a warning.
     *
     * @param  array{input: int, output: int, duration: int}  $usage  accumulated in place
     * @return array{0: StructuredGenerationResult, 1: array}
     */
    private function refine(RefinableDefinition $definition, EvidencePackage $package, array $context, StructuredGenerationResult $first, array $firstChecked, array &$usage): array
    {
        $fallback = function (string $reason) use ($first, $firstChecked) {
            Log::channel('ai')->warning('ai.refinement_skipped', ['reason' => $reason]);
            $firstChecked['result']['warnings'] = array_values(array_merge($firstChecked['result']['warnings'] ?? [], ['The marketing review could not be applied; this is the first draft. ('.mb_substr($reason, 0, 200).')']));

            return [$first, $firstChecked];
        };

        try {
            $second = $this->generator->generate(new StructuredGenerationRequest(
                system: $definition->refinementSystemPrompt(),
                prompt: $definition->buildRefinementPrompt($package, $context, $firstChecked['result']),
                schema: $definition->schema(),
                operation: $definition->type().'_refinement',
                tier: $this->usageContext->current()['tier'],
            ));
        } catch (IntegrationException $e) {
            return $fallback($e->getMessage());
        }
        $usage['input'] += $second->inputTokens;
        $usage['output'] += $second->outputTokens;
        $usage['duration'] += $second->durationMs;

        $checked = $definition->postValidate($second->data, $package, $context);
        if ($checked['errors']) {
            return $fallback(implode(' ', $checked['errors']));
        }
        $checked['result']['first_draft'] = $firstChecked['result'];
        $checked['discarded'] = array_merge($firstChecked['discarded'], $checked['discarded']);

        return [$second, $checked];
    }

    public function fail(AiAnalysis $ai, ?TrackedProcess $process, string $error): void
    {
        $ai->update(['status' => AiAnalysisStatus::Failed, 'error_message' => mb_substr($error, 0, 1000), 'finished_at' => now()]);
        $this->tracker->fail($process ?? TrackedProcess::find($ai->tracked_process_id), $error);
        $this->activity->log('AIAnalysis', 'ai.failed', 'AI :type failed: :error', 'ai_analysis', $ai->id, $ai->company_id, userId: $ai->requested_by, level: 'error', replace: ['type' => ['t' => $ai->type->label()], 'error' => mb_substr($error, 0, 200)]);
        Log::channel('ai')->error('ai.failed', ['ai' => $ai->uuid, 'error' => $error]);
    }
}
