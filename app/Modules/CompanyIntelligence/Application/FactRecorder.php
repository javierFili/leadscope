<?php

namespace App\Modules\CompanyIntelligence\Application;

use App\Modules\CompanyIntelligence\Domain\Enums\FactType;
use App\Modules\CompanyIntelligence\Domain\Models\CompanyFact;
use App\Modules\CompanyIntelligence\Events\CompanyFactsChanged;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of company_facts. Rules:
 *  - AI (source "ai") can only propose inferences;
 *  - a "fact" needs a verifiable source (website, assessment, places, registry, provider, manual…);
 *  - one current fact per company × key × source × subject: a different value supersedes the previous one (history kept);
 *  - evidence is bounded (4 KB).
 */
class FactRecorder
{
    public function __construct(private readonly FactDenormalizer $denormalizer) {}

    /**
     * @param  array<string, mixed>|null  $value
     * @param  array<string, mixed>  $evidence
     */
    public function record(
        int $companyId, string $key, ?array $value, FactType $type, float $confidence, string $sourceType, string $producedBy,
        ?string $sourceReference = null, array $evidence = [], ?string $subject = null, ?CarbonInterface $observedAt = null,
        ?CarbonInterface $expiresAt = null, ?int $aiAnalysisId = null, bool $notify = true,
    ): CompanyFact {
        $catalog = config("intelligence.keys.{$key}");
        if ($catalog === null) {
            throw new BusinessRuleException('Unknown fact key: :key.', 'unknown_fact_key', [], ['key' => $key]);
        }
        if ($sourceType === 'ai' && $type !== FactType::Inference) {
            throw new BusinessRuleException('AI can only propose inferences, never facts.', 'ai_fact_forbidden');
        }
        if ($type === FactType::Fact && ! in_array($sourceType, (array) config('intelligence.verifiable_sources'), true)) {
            throw new BusinessRuleException('A fact needs a verifiable source.', 'unverifiable_fact');
        }
        if ($type === FactType::Unknown) {
            $value = null;
        }
        $subject = $catalog['multi'] ? ($subject !== null ? mb_substr($subject, 0, 120) : null) : null;
        $evidence = $this->bound($evidence);
        $observedAt ??= now();
        $expiresAt ??= isset($catalog['ttl_days']) ? $observedAt->copy()->addDays((int) $catalog['ttl_days']) : null;

        $fact = DB::transaction(function () use ($companyId, $key, $value, $type, $confidence, $sourceType, $producedBy, $sourceReference, $evidence, $subject, $observedAt, $expiresAt, $aiAnalysisId) {
            $existing = CompanyFact::query()->where(['company_id' => $companyId, 'key' => $key, 'source_type' => $sourceType, 'subject' => $subject, 'is_current' => true])->lockForUpdate()->first();
            $attributes = [
                'confidence' => round(max(0, min(1, $confidence)), 2), 'source_reference' => $sourceReference ? mb_substr($sourceReference, 0, 500) : null,
                'evidence' => $evidence ?: null, 'observed_at' => $observedAt, 'expires_at' => $expiresAt, 'produced_by' => mb_substr($producedBy, 0, 60),
            ];
            if ($existing && $existing->fact_type === $type && $existing->value == $value) {
                $existing->update($attributes); // same observation again: refresh date, confidence and evidence

                return $existing;
            }
            $existing?->update(['is_current' => false]);

            return CompanyFact::create($attributes + [
                'company_id' => $companyId, 'key' => $key, 'value' => $value, 'fact_type' => $type, 'source_type' => $sourceType,
                'subject' => $subject, 'is_current' => true, 'ai_analysis_id' => $aiAnalysisId, 'created_by' => Auth::id(),
            ]);
        });

        if ($notify) {
            $this->changed($companyId);
        }

        return $fact;
    }

    /** Marks a fact as no longer current (e.g. wrong or retracted by a person). */
    public function retire(CompanyFact $fact): void
    {
        $fact->update(['is_current' => false]);
        $this->changed($fact->company_id);
    }

    /** Re-denormalizes the company and notifies listeners (Lead Score). */
    public function changed(int $companyId): void
    {
        $this->denormalizer->refresh($companyId);
        DB::afterCommit(fn () => CompanyFactsChanged::dispatch($companyId));
    }

    /** @param array<string, mixed> $evidence @return array<string, mixed> */
    private function bound(array $evidence): array
    {
        $max = (int) config('intelligence.evidence_max_bytes', 4096);
        $json = json_encode($evidence, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

        return strlen($json) <= $max ? $evidence : ['excerpt' => mb_strcut($json, 0, $max - 64), 'truncated' => true];
    }
}
