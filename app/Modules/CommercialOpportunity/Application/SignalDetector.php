<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\DTOs\DetectedSignal;
use App\Modules\CommercialOpportunity\Domain\DTOs\OpportunityFacts;
use App\Modules\CommercialOpportunity\Domain\Models\SignalDefinition;
use Illuminate\Support\Collection;

/** Runs every active signal definition against the facts. */
class SignalDetector
{
    public function __construct(private readonly SignalRuleEvaluator $evaluator) {}

    /**
     * @param  Collection<int, SignalDefinition>  $definitions
     * @return array{detected: list<DetectedSignal>, insufficient: list<string>, not_relevant: list<string>}
     */
    public function detect(Collection $definitions, OpportunityFacts $facts): array
    {
        $detected = [];
        $insufficient = [];
        $notRelevant = [];
        foreach ($definitions->where('is_active', true) as $definition) {
            $relevance = $this->relevance($definition->relevant_categories, $facts->category());
            if ($relevance < (float) config('commercial_opportunity.relevance.min', 0.3)) {
                $notRelevant[] = $definition->code;

                continue;
            }
            $r = $this->evaluator->evaluate((array) $definition->rule, $facts);
            if ($r['result'] === null) {
                $insufficient[] = $definition->code;
            } elseif ($r['result'] === true) {
                $detected[] = new DetectedSignal($definition, round(min(1, $definition->base_confidence * $r['confidence']), 2), $relevance, $r['evidence']);
            }
        }

        return compact('detected', 'insufficient') + ['not_relevant' => $notRelevant];
    }

    /** @param list<string>|null $categories */
    public function relevance(?array $categories, ?string $category): float
    {
        $r = (array) config('commercial_opportunity.relevance');
        if (! $categories) {
            return 1.0;
        }
        if ($category === null) {
            return (float) ($r['unknown_category'] ?? 0.6);
        }

        return in_array($category, $categories, true) ? (float) ($r['listed'] ?? 1.0) : (float) ($r['other_category'] ?? 0.25);
    }
}
