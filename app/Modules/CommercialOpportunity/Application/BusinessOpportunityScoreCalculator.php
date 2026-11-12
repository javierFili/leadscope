<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\DTOs\DetectedSignal;
use App\Modules\CommercialOpportunity\Domain\DTOs\OpportunityFacts;
use App\Modules\Scoring\Domain\DTOs\ScoreBreakdown;

/**
 * Business Opportunity Score (0-100), deterministic and reproducible:
 *
 *   score = Σ weight_d × value_d / Σ weight_d     over AVAILABLE dimensions
 *
 *  - business_fit         config scoring.category_fit[category]; 0 if permanently closed; unknown category → n/a
 *  - technical_needs      Σ priority_points × confidence × relevance of detected signals (max 100)
 *  - commercial_potential Σ service commercial_value × relevance of recommended services (max 100); no revenue is estimated
 *  - contactability       verifiable business channels (points in config); NOT a legal authorization to send marketing
 *  - data_confidence      average of assessment coverage, freshness and company-file completeness
 */
class BusinessOpportunityScoreCalculator
{
    public const LABELS = [
        'business_fit' => 'Business Fit', 'technical_needs' => 'Technical Needs', 'commercial_potential' => 'Commercial Potential',
        'contactability' => 'Contactability', 'data_confidence' => 'Data Confidence',
    ];

    /**
     * @param  list<DetectedSignal>  $signals
     * @param  list<array{service: object, priority_score: float, signal_codes: list<string>, relevance: float}>  $services
     * @param  array<string, int>  $weights
     */
    public function calculate(OpportunityFacts $facts, array $signals, array $services, array $weights): ScoreBreakdown
    {
        $c = $facts->company;
        $hasWebsite = (bool) ($c['has_website'] ?? false);
        $anyAssessment = (bool) array_filter($facts->assessments);
        $evaluable = ! $hasWebsite || $anyAssessment; // without a website the "no website" fact is evaluable
        $v = [];

        // Business fit
        if (($c['business_status'] ?? null) === 'CLOSED_PERMANENTLY') {
            $v['business_fit'] = ['value' => 0, 'detail' => 'Business permanently closed'];
        } elseif (! ($c['category'] ?? null)) {
            $v['business_fit'] = ['value' => null, 'detail' => 'Business category unknown'];
        } else {
            $fit = (array) config('scoring.category_fit');
            $v['business_fit'] = ['value' => $fit[$c['category']] ?? $fit['default'] ?? 50, 'detail' => "Category: {$c['category']}"];
        }

        // Technical needs
        $points = (array) config('commercial_opportunity.priority_points');
        if ($evaluable) {
            $sum = array_sum(array_map(fn (DetectedSignal $s) => ($points[$s->definition->priority] ?? 10) * $s->confidence * $s->relevance, $signals));
            $v['technical_needs'] = ['value' => min(100, $sum), 'detail' => count($signals).' signal(s): '.implode(', ', array_map(fn ($s) => $s->code(), array_slice($signals, 0, 6)))];
        } else {
            $v['technical_needs'] = ['value' => null, 'detail' => 'No security or technical assessment yet'];
        }

        // Commercial potential (configurable service values, no invented revenue)
        if ($evaluable) {
            $sum = array_sum(array_map(fn ($s) => $s['service']->commercial_value * $s['relevance'], $services));
            $v['commercial_potential'] = ['value' => min(100, $sum), 'detail' => count($services).' service(s): '.implode(', ', array_map(fn ($s) => $s['service']->code, array_slice($services, 0, 6)))];
        } else {
            $v['commercial_potential'] = ['value' => null, 'detail' => 'No assessment to derive services from'];
        }

        // Contactability
        $p = (array) config('commercial_opportunity.contactability_points');
        $parts = array_filter([
            'email_found' => (bool) ($c['has_email'] ?? false),
            'email_verified' => (bool) ($c['email_verified'] ?? false),
            'phone_found' => (bool) ($c['has_phone'] ?? false),
            'contact_form' => (bool) ($c['has_contact_form'] ?? false),
            'social' => (bool) ($c['has_social'] ?? false),
        ]);
        $v['contactability'] = ['value' => min(100, array_sum(array_map(fn ($k) => $p[$k] ?? 0, array_keys($parts)))), 'detail' => $parts ? implode(', ', array_keys($parts)) : 'no verifiable channel'];

        // Data confidence
        $components = [];
        $newest = null;
        foreach ($facts->assessments as $s) {
            if ($s) {
                $components[] = $s->coverage;
                $newest = $newest === null || ($s->finishedAt && $s->finishedAt->gt($newest)) ? $s->finishedAt : $newest;
            }
        }
        if ($newest) {
            $age = (int) $newest->diffInDays(now());
            $fresh = 10;
            foreach ((array) config('commercial_opportunity.freshness') as $days => $value) {
                if ($age <= (int) $days) {
                    $fresh = (int) $value;
                    break;
                }
            }
            $components[] = $fresh;
        }
        $known = array_filter([$c['category'] ?? null, $c['has_phone'] ?? null, $c['has_address'] ?? null, $c['has_website'] ?? null], fn ($x) => $x !== null && $x !== false);
        $components[] = count($known) / 4 * 100;
        $v['data_confidence'] = ['value' => array_sum($components) / count($components), 'detail' => count($components).' component(s): coverage, freshness, company file'];

        foreach (self::LABELS as $k => $label) {
            $v[$k]['label'] = $label;
        }

        return ScoreBreakdown::fromFactors($v, $weights);
    }

    public static function classify(?int $score): string
    {
        if ($score === null) {
            return 'insufficient_data';
        }
        $t = (array) config('commercial_opportunity.classification');

        return match (true) {
            $score >= ($t['high'] ?? 80) => 'high',
            $score >= ($t['medium'] ?? 60) => 'medium',
            $score >= ($t['low'] ?? 40) => 'low',
            default => 'not_prioritized',
        };
    }
}
