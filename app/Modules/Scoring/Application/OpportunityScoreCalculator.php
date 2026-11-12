<?php

namespace App\Modules\Scoring\Application;

use App\Modules\Core\Support\Translatable;
use App\Modules\Scoring\Domain\DTOs\ScoreBreakdown;

/**
 * Opportunity Score (0-100): commercial potential of offering web services.
 * It is an indicator for prioritization, NOT a conversion guarantee.
 *
 * Input (all optional, missing data reduces coverage instead of scoring zero):
 *  website_score, findings (severity counts), ai_opportunities (evidenced), has_website,
 *  https, viewport_ok, has_phone, has_email, website_coverage, category
 */
class OpportunityScoreCalculator
{
    public const LABELS = [
        'website_weakness' => 'Website weaknesses', 'technical_issues' => 'Relevant technical issues',
        'evidenced_opportunities' => 'Evidenced improvement opportunities', 'website_presence' => 'Website presence',
        'contactability' => 'Contact information available', 'data_confidence' => 'Data quality & confidence',
        'category_fit' => 'Business category fit',
    ];

    private const SEVERITY_POINTS = ['critical' => 30, 'high' => 20, 'medium' => 10, 'low' => 4];

    /** @param array<string, mixed> $in  @param array<string, int> $weights */
    public function calculate(array $in, array $weights): ScoreBreakdown
    {
        $values = [];
        $reasons = [];
        $hasWebsite = (bool) ($in['has_website'] ?? false);
        $analyzed = $in['website_score'] !== null && $hasWebsite;

        // 1. Weak website = room for improvement
        $values['website_weakness'] = $analyzed
            ? ['value' => 100 - $in['website_score'], 'detail' => "Website score {$in['website_score']}/100"]
            : ['value' => null, 'detail' => $hasWebsite ? 'Website not analyzed yet' : 'No website'];
        if ($analyzed && $in['website_score'] < 50) {
            $reasons[] = Translatable::make('Low website quality (score :score/100).', ['score' => $in['website_score']]);
        } elseif ($analyzed && $in['website_score'] < 70) {
            $reasons[] = Translatable::make('Below-average website quality (score :score/100).', ['score' => $in['website_score']]);
        }

        // 2. Severity-weighted technical findings
        if ($in['findings'] !== null) {
            $points = 0;
            foreach ($in['findings'] as $severity => $count) {
                $points += (self::SEVERITY_POINTS[$severity] ?? 0) * $count;
            }
            $values['technical_issues'] = ['value' => min(100, $points), 'detail' => collect($in['findings'])->filter()->map(fn ($c, $s) => "{$c} {$s}")->implode(', ') ?: 'none'];
            $serious = ($in['findings']['critical'] ?? 0) + ($in['findings']['high'] ?? 0);
            if ($serious > 0) {
                $reasons[] = Translatable::make(':count high-severity technical issue(s) detected.', ['count' => $serious]);
            }
        } else {
            $values['technical_issues'] = ['value' => null, 'detail' => 'No technical analysis'];
        }

        // 3. Opportunities supported by evidence (AI, validated references)
        if ($in['ai_opportunities'] !== null) {
            $strong = array_values(array_filter($in['ai_opportunities'], fn ($o) => ($o['confidence'] ?? 0) >= 0.6));
            $values['evidenced_opportunities'] = ['value' => min(100, count($strong) * 25), 'detail' => count($strong).' opportunities with confidence ≥ 0.6'];
            if ($strong) {
                $reasons[] = Translatable::make('Evidenced opportunities: :list.', ['list' => implode(', ', array_unique(array_map(fn ($o) => str_replace('_', ' ', $o['type']), $strong)))]);
            }
        } else {
            $values['evidenced_opportunities'] = ['value' => null, 'detail' => 'AI opportunity analysis not available'];
        }

        // 4. Presence: no website / insecure / not mobile-ready
        if (! $hasWebsite) {
            $values['website_presence'] = ['value' => 100, 'detail' => 'No website on record'];
            $reasons[] = Translatable::make('No website: opportunity for a new digital presence.');
        } elseif (($in['https'] ?? null) === null && ($in['viewport_ok'] ?? null) === null) {
            $values['website_presence'] = ['value' => null, 'detail' => 'Website not inspected'];
        } else {
            $weak = ($in['https'] === false) || ($in['viewport_ok'] === false);
            $values['website_presence'] = ['value' => $weak ? 60 : 20, 'detail' => $weak ? 'Website lacks HTTPS or mobile viewport' : 'Website present and basic requirements met'];
            if ($in['viewport_ok'] === false) {
                $reasons[] = Translatable::make('Poor mobile experience (no responsive viewport).');
            }
            if ($in['https'] === false) {
                $reasons[] = Translatable::make('Website not secured with HTTPS.');
            }
        }

        // 5. Can the business be reached?
        $contact = ($in['has_phone'] ? 1 : 0) + ($in['has_email'] ? 1 : 0);
        $values['contactability'] = ['value' => [10, 60, 100][$contact], 'detail' => ($in['has_phone'] ? 'phone' : 'no phone').' / '.($in['has_email'] ? 'email' : 'no email')];
        if ($contact === 0) {
            $reasons[] = Translatable::make('Weak contact visibility: no phone or email on file.');
        }

        // 6. Confidence in the data used
        $values['data_confidence'] = ['value' => $in['website_coverage'] ?? ($hasWebsite ? null : 50), 'detail' => isset($in['website_coverage']) ? "Website score coverage {$in['website_coverage']}%" : 'Coverage unknown'];

        // 7. Configurable commercial criterion
        $fit = config('scoring.category_fit');
        $values['category_fit'] = ['value' => $fit[$in['category'] ?? ''] ?? $fit['default'], 'detail' => $in['category'] ? "Category: {$in['category']}" : 'Category unknown'];

        foreach (self::LABELS as $k => $label) {
            $values[$k]['label'] = $label;
        }

        return ScoreBreakdown::fromFactors($values, $weights, $reasons);
    }
}
