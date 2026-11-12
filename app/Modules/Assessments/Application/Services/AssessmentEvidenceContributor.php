<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\AIAnalysis\Domain\Contracts\EvidenceContributor;
use App\Modules\AIAnalysis\Domain\DTOs\EvidenceContribution;
use App\Modules\Assessments\Domain\Contracts\AssessmentReader;
use App\Modules\Leads\Domain\Models\Company;

/**
 * Adds the latest security/technical assessment results to the AI evidence
 * package. The AI may cite "<type>.<finding code>" ids; scores are given as
 * deterministic values it must not change.
 */
class AssessmentEvidenceContributor implements EvidenceContributor
{
    public function __construct(private readonly AssessmentReader $reader, private readonly AssessmentTypeRegistry $types) {}

    public function contribute(Company $company): ?EvidenceContribution
    {
        $facts = [];
        $refs = [];
        $unavailable = [];
        $input = [];
        foreach ($this->types->all() as $type => $definition) {
            $s = $this->reader->latest($company->id, $type);
            if (! $s) {
                $unavailable[] = "{$definition->label} (not executed)";

                continue;
            }
            $facts[$type] = [
                'assessed_at' => $s->finishedAt?->toIso8601String(),
                'stale' => $s->isStale(),
                'deterministic_score' => $s->score,
                'score_note' => 'Platform score 0-100 computed by rules (higher is better). Do not change it.',
                'coverage_percent' => $s->coverage,
                'detected_issues' => array_map(fn ($f) => [
                    'ref' => "{$type}.{$f['code']}", 'category' => $f['category'], 'severity' => $f['severity'],
                    'confidence' => $f['confidence'], 'title' => $f['title'], 'evidence' => $f['evidence'],
                ], array_slice($s->detected, 0, 30)),
                'checks_not_available' => array_keys(array_filter($s->checks, fn ($st) => in_array($st, ['not_available', 'not_configured', 'error'], true))),
            ];
            foreach ($s->detected as $f) {
                $refs[] = "{$type}.{$f['code']}";
            }
            $input["{$type}_assessment_id"] = $s->id;
        }
        if (! $facts) {
            return null;
        }

        return new EvidenceContribution('assessments', $facts, array_values(array_unique($refs)), $unavailable, $input);
    }
}
