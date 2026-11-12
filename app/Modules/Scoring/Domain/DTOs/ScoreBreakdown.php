<?php

namespace App\Modules\Scoring\Domain\DTOs;

final class ScoreBreakdown
{
    /**
     * @param  list<array{factor: string, label: string, value: ?float, weight: int, contribution: ?float, available: bool, detail: ?string}>  $factors
     * @param  list<array{t: string, p: array}>  $reasons  translatable templates
     */
    public function __construct(
        public readonly ?int $score,
        public readonly float $coverage,
        public readonly array $factors,
        public readonly array $reasons = [],
    ) {}

    /**
     * Weighted average over AVAILABLE factors only (missing data is not
     * treated as zero); coverage = share of weight that could be evaluated.
     *
     * @param  array<string, array{label: string, value: ?float, detail?: ?string}>  $values
     * @param  array<string, int>  $weights
     */
    public static function fromFactors(array $values, array $weights, array $reasons = []): self
    {
        $totalWeight = array_sum($weights);
        $availableWeight = 0;
        $sum = 0.0;
        $factors = [];
        foreach ($weights as $factor => $weight) {
            $v = $values[$factor]['value'] ?? null;
            $v = $v === null ? null : max(0.0, min(100.0, (float) $v));
            if ($v !== null && $weight > 0) {
                $availableWeight += $weight;
                $sum += $v * $weight;
            }
            $factors[] = [
                'factor' => $factor, 'label' => $values[$factor]['label'] ?? $factor, 'value' => $v === null ? null : round($v, 2),
                'weight' => $weight, 'contribution' => null, 'available' => $v !== null, 'detail' => $values[$factor]['detail'] ?? null,
            ];
        }
        foreach ($factors as &$f) {
            $f['contribution'] = ($f['available'] && $availableWeight > 0) ? round($f['value'] * $f['weight'] / $availableWeight, 2) : null;
        }

        return new self(
            score: $availableWeight > 0 ? (int) round($sum / $availableWeight) : null,
            coverage: $totalWeight > 0 ? round($availableWeight / $totalWeight * 100, 2) : 0.0,
            factors: $factors,
            reasons: $reasons,
        );
    }
}
