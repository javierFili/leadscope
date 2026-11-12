<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\DTOs\DetectedSignal;
use App\Modules\CommercialOpportunity\Domain\DTOs\OpportunityFacts;
use App\Modules\CommercialOpportunity\Domain\Models\CommercialService;

/** Maps detected signals to active catalog services, respecting category relevance. */
class ServiceRecommender
{
    public function __construct(private readonly SignalDetector $detector) {}

    /**
     * @param  list<DetectedSignal>  $signals
     * @return list<array{service: CommercialService, priority_score: float, signal_codes: list<string>, relevance: float}>
     */
    public function recommend(array $signals, OpportunityFacts $facts): array
    {
        $points = (array) config('commercial_opportunity.priority_points');
        $out = [];
        foreach ($signals as $signal) {
            foreach ($signal->definition->services as $service) {
                if (! $service->is_active) {
                    continue;
                }
                $relevance = min($signal->relevance, $this->detector->relevance($service->relevant_categories, $facts->category()));
                if ($relevance < (float) config('commercial_opportunity.relevance.min', 0.3)) {
                    continue;
                }
                $score = ($points[$signal->definition->priority] ?? 10) * $signal->confidence * $relevance;
                $entry = $out[$service->code] ?? ['service' => $service, 'priority_score' => 0.0, 'signal_codes' => [], 'relevance' => 0.0];
                $entry['priority_score'] += $score;
                $entry['signal_codes'][] = $signal->code();
                $entry['relevance'] = max($entry['relevance'], $relevance);
                $out[$service->code] = $entry;
            }
        }
        uasort($out, fn ($a, $b) => $b['priority_score'] <=> $a['priority_score']);

        return array_values(array_map(fn ($e) => ['priority_score' => round($e['priority_score'], 2)] + $e, $out));
    }
}
