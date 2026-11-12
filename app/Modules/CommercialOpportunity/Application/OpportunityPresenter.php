<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;

/** API payloads of opportunity analyses (labels translated to the request locale). */
class OpportunityPresenter
{
    public function summary(OpportunityAnalysis $a): array
    {
        return [
            'uuid' => $a->uuid, 'score' => $a->score, 'classification' => $a->classification, 'coverage' => $a->coverage,
            'signals_count' => $a->signals_count, 'services_count' => $a->services_count, 'max_severity_rank' => $a->max_severity_rank,
            'service_potential' => $a->service_potential, 'data_confidence' => $a->data_confidence,
            'profile_version' => $a->profile_version, 'scoring_version' => $a->scoring_version, 'trigger' => $a->trigger,
            'is_latest' => $a->is_latest, 'computed_at' => $a->computed_at?->toIso8601String(),
        ];
    }

    public function detail(OpportunityAnalysis $a): array
    {
        $a->loadMissing(['signals', 'services']);

        return $this->summary($a) + [
            'formula' => __('Score = Σ (weight × dimension value) ÷ Σ weights of the available dimensions'),
            'breakdown' => collect($a->breakdown)->map(fn ($f) => ['label' => __($f['label'])] + $f)->values(),
            'signals' => $a->signals->map(fn ($s) => [
                'code' => $s->code, 'name' => __($s->name), 'category' => $s->category, 'need' => __($s->need), 'priority' => $s->priority,
                'confidence' => $s->confidence, 'relevance' => $s->relevance, 'evidence' => $s->evidence,
                'services' => $a->services->filter(fn ($sv) => in_array($s->code, $sv->signal_codes, true))->map(fn ($sv) => __($sv->name))->values(),
            ]),
            'services' => $a->services->map(fn ($s) => ['code' => $s->code, 'name' => __($s->name), 'priority_score' => $s->priority_score, 'signal_codes' => $s->signal_codes]),
            'inputs' => $a->inputs,
        ];
    }
}
