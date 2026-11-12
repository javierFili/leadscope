<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;

/** Compares two executions metric by metric (same strategy and source only). */
class AnalysisComparator
{
    public function __construct(private readonly AnalysisEvidenceBuilder $evidence) {}

    /** @return array<string, mixed> */
    public function compare(WebsiteAnalysis $before, WebsiteAnalysis $after): array
    {
        $a = $this->evidence->build($before);
        $b = $this->evidence->build($after);
        $rows = [];
        foreach (['mobile', 'desktop'] as $strategy) {
            foreach (['performance', 'accessibility', 'best_practices', 'seo'] as $cat) {
                $rows[] = $this->row("$strategy · {$cat} score", $a['strategies'][$strategy]['scores'][$cat] ?? null, $b['strategies'][$strategy]['scores'][$cat] ?? null, true);
            }
            foreach (['lab', 'field'] as $source) {
                $keys = array_unique(array_merge(array_keys($a['strategies'][$strategy][$source] ?? []), array_keys($b['strategies'][$strategy][$source] ?? [])));
                foreach ($keys as $key) {
                    $rows[] = $this->row("$strategy · {$source} · ".strtoupper($key), $a['strategies'][$strategy][$source][$key]['value'] ?? null, $b['strategies'][$strategy][$source][$key]['value'] ?? null, false);
                }
            }
        }

        return [
            'before' => ['uuid' => $before->uuid, 'date' => $a['analysis']['analyzed_at']],
            'after' => ['uuid' => $after->uuid, 'date' => $b['analysis']['analyzed_at']],
            'rows' => array_values(array_filter($rows, fn ($r) => $r['before'] !== null || $r['after'] !== null)),
            'findings' => ['before' => $before->findings()->count(), 'after' => $after->findings()->count()],
        ];
    }

    private function row(string $label, ?float $before, ?float $after, bool $higherIsBetter): array
    {
        $delta = ($before !== null && $after !== null) ? round($after - $before, 4) : null;
        $trend = $delta === null || $delta == 0 ? 'same' : (($delta > 0) === $higherIsBetter ? 'better' : 'worse');

        return compact('label', 'before', 'after', 'delta', 'trend');
    }
}
