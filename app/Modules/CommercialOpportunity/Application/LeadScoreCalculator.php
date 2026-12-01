<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CompanyIntelligence\Domain\DTOs\FactView;
use App\Modules\Scoring\Domain\DTOs\ScoreBreakdown;

/**
 * Lead Score (0-100): attractiveness of the ACCOUNT (docs/LEAD_SCORING_MODEL.md §3). Pure and deterministic:
 * the same input always gives the same score. Weighted average over AVAILABLE dimensions only; every dimension
 * carries its evidence, confidence and, when unavailable, the reason. AI inferences are never an input.
 */
class LeadScoreCalculator
{
    /**
     * @param  array{size: ?array{band: string, confidence: float, sources: list<string>}, sector: ?array{code: string, icp_fit: int, source: string, confidence: float},
     *     country: ?string, opportunity: ?array{score: ?int, signals: int, uuid: string}, timing: list<array{key: string, subject: ?string, observed_at: string}>, timing_sources: bool,
     *     channels: array<string, bool>, quality: array{completeness: float, days_since_update: ?int, sources: int}}  $in
     * @param  array<string, int>  $weights
     * @return array{breakdown: ScoreBreakdown, details: array<string, array{evidence: array, confidence: ?float, missing_reason: ?string}>}
     */
    public function calculate(array $in, array $weights): array
    {
        $labels = (array) config('scoring.profiles.lead.labels');
        $values = [];
        $details = [];
        $set = function (string $key, ?float $value, array $evidence, ?float $confidence, ?string $missing, ?string $detail = null) use (&$values, &$details, $labels) {
            $values[$key] = ['label' => $labels[$key] ?? $key, 'value' => $value, 'detail' => $detail ? mb_substr($detail, 0, 500) : null];
            $details[$key] = ['evidence' => $evidence, 'confidence' => $confidence, 'missing_reason' => $value === null ? $missing : null];
        };

        // Capacity: size band value × confidence of the band.
        $bands = (array) config('intelligence.size_bands');
        if ($in['size'] && isset($bands[$in['size']['band']])) {
            $set('capacity', $bands[$in['size']['band']] * $in['size']['confidence'], ['band' => $in['size']['band'], 'sources' => $in['size']['sources']], $in['size']['confidence'], null,
                "{$in['size']['band']} × {$in['size']['confidence']}");
        } else {
            $set('capacity', null, [], null, 'No size signal (employees, locations, registry)');
        }

        // ICP fit: sector fit × country priority.
        if ($in['sector']) {
            $factor = (float) (config('scoring.lead.country_factor.'.strtoupper((string) $in['country'])) ?? config('scoring.lead.country_factor.default', 0.7));
            $set('icp_fit', $in['sector']['icp_fit'] * $factor, ['sector' => $in['sector']['code'], 'icp_fit' => $in['sector']['icp_fit'], 'country' => $in['country'], 'country_factor' => $factor, 'source' => $in['sector']['source']],
                $in['sector']['confidence'], null, "{$in['sector']['code']} {$in['sector']['icp_fit']} × {$factor}");
        } else {
            $set('icp_fit', null, [], null, 'Sector unknown');
        }

        // Need: reads the Opportunity Score (never recomputes it).
        if ($in['opportunity'] && $in['opportunity']['score'] !== null) {
            $set('need', (float) $in['opportunity']['score'], ['opportunity_analysis' => $in['opportunity']['uuid'], 'signals' => $in['opportunity']['signals']], 0.9, null);
        } else {
            $set('need', null, [], null, 'No opportunity analysis yet');
        }

        // Timing: recent growth signals (180 days). Unavailable while no source of such signals exists.
        $points = ['new_location' => 30, 'hiring_signal' => 25, 'expansion_signal' => 25, 'process_signal' => 15];
        if ($in['timing'] !== [] || $in['timing_sources']) {
            $score = 0;
            foreach (collect($in['timing'])->unique('key') as $t) {
                $score += $points[$t['key']] ?? 0;
            }
            $set('timing', (float) min(100, $score), ['signals' => $in['timing']], 0.8, null);
        } else {
            $set('timing', null, [], null, 'No news, job or branch-opening signals yet');
        }

        // Accessibility: legitimate channels to reach a decision maker (0 = none). Never missing.
        $channelPoints = ['decision_maker' => 35, 'email_verified' => 25, 'email' => 15, 'phone' => 15, 'contact_form' => 10, 'whatsapp' => 10];
        $acc = 0;
        foreach ($in['channels'] as $channel => $present) {
            $acc += $present ? ($channelPoints[$channel] ?? 0) : 0;
        }
        if (($in['channels']['email_verified'] ?? false) && ($in['channels']['email'] ?? false)) {
            $acc -= $channelPoints['email']; // a verified email counts once
        }
        $set('accessibility', (float) min(100, $acc), ['channels' => array_keys(array_filter($in['channels']))], 1.0, null);

        // Data quality: completeness, freshness and independent sources. Never missing.
        $q = $in['quality'];
        $fresh = match (true) {
            $q['days_since_update'] === null => 10,
            $q['days_since_update'] <= 30 => 100,
            $q['days_since_update'] <= 90 => 60,
            $q['days_since_update'] <= 365 => 30,
            default => 10,
        };
        $sources = $q['sources'] >= 3 ? 100 : ($q['sources'] === 2 ? 75 : ($q['sources'] === 1 ? 40 : 0));
        $set('data_quality', round(($q['completeness'] * 100 + $fresh + $sources) / 3, 2), ['completeness' => $q['completeness'], 'freshness' => $fresh, 'sources' => $q['sources']], 1.0, null);

        return ['breakdown' => ScoreBreakdown::fromFactors($values, $weights), 'details' => $details];
    }

    /** Priority category from both scores (§5). Missing Opportunity Score counts as 0. */
    public function category(?int $lead, float $coverage, ?int $opportunity, ?array $size, bool $verifiedChannel): string
    {
        $t = (array) config('scoring.lead.categories');
        $opp = $opportunity ?? 0;
        if ($lead === null || $coverage < (float) config('scoring.lead.min_coverage', 50)) {
            return 'insufficient_data';
        }
        $bigEnough = $size && in_array($size['band'], ['medium', 'large', 'corporate'], true) && $size['confidence'] >= 0.8;

        return match (true) {
            $lead >= $t['strategic']['lead'] && $opp >= $t['strategic']['opportunity'] && $bigEnough && $verifiedChannel => 'strategic',
            $lead >= $t['high']['lead'] && $opp >= $t['high']['opportunity'] => 'high',
            $lead >= $t['medium']['lead'] || ($opp >= $t['medium']['opportunity_alt'] && $lead >= $t['medium']['lead_alt']) => 'medium',
            default => 'low',
        };
    }

    /** @param list<FactView> $facts @return array{band: string, confidence: float, sources: list<string>}|null */
    public static function size(array $facts): ?array
    {
        $order = array_keys((array) config('intelligence.size_bands'));
        $sizes = array_values(array_filter($facts, fn (FactView $f) => $f->key === 'size_band' && ! $f->isAi() && in_array($f->value['band'] ?? null, $order, true)));
        if ($sizes === []) {
            return null;
        }
        foreach ($sizes as $f) {
            if ($f->sourceType === 'manual') {
                return ['band' => $f->value['band'], 'confidence' => 1.0, 'sources' => ['manual']];
            }
        }
        usort($sizes, fn ($a, $b) => array_search($a->value['band'], $order, true) <=> array_search($b->value['band'], $order, true));
        $distinct = count(array_unique(array_map(fn ($f) => $f->value['band'], $sizes)));

        return ['band' => $sizes[0]->value['band'], 'confidence' => round($sizes[0]->confidence * ($distinct > 1 ? 0.8 : 1.0), 2), 'sources' => array_values(array_unique(array_map(fn ($f) => $f->sourceType, $sizes)))];
    }
}
