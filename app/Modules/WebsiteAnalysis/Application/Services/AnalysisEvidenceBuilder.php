<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;

/**
 * Canonical, verifiable evidence of an analysis. Consumed by the findings
 * rules, Scoring, the AI module (as data, never instructions) and Reports.
 */
class AnalysisEvidenceBuilder
{
    /** Audits whose pass/fail status is referenced by rules and scoring. */
    public const KEY_AUDITS = ['viewport', 'document-title', 'meta-description', 'is-crawlable', 'http-status-code', 'image-alt', 'link-text', 'crawlable-anchors', 'robots-txt', 'hreflang', 'canonical', 'color-contrast', 'tap-targets'];

    /** @return array<string, mixed> */
    public function build(WebsiteAnalysis $analysis): array
    {
        $analysis->loadMissing(['runs.metrics', 'runs.audits']);
        $strategies = [];

        foreach ($analysis->runs as $run) {
            $lab = [];
            $field = [];
            foreach ($run->metrics as $m) {
                $entry = ['value' => $m->value, 'unit' => $m->unit, 'display' => $m->display_value, 'rating' => $m->rating];
                if ($m->source === 'field') {
                    $field[$m->key] = $entry + ['scope' => $m->scope];
                } else {
                    $lab[$m->key] = $entry;
                }
            }
            $audits = [];
            foreach ($run->audits as $a) {
                if (in_array($a->audit_id, self::KEY_AUDITS, true) && $a->passed !== null) {
                    $audits[$a->audit_id] = $a->passed;
                }
            }
            $strategies[$run->strategy] = [
                'status' => $run->status,
                'scores' => [
                    'performance' => $run->performance_score,
                    'accessibility' => $run->accessibility_score,
                    'best_practices' => $run->best_practices_score,
                    'seo' => $run->seo_score,
                ],
                'lab' => $lab,
                'field' => $field,
                'audits' => $audits,
                'failed_audits' => $run->audits->where('passed', false)->sortByDesc('weight')
                    ->groupBy('category')->flatMap(fn ($g) => $g->take(8))
                    ->map(fn ($a) => ['id' => $a->audit_id, 'category' => $a->category, 'title' => $a->title, 'display_value' => $a->display_value, 'score' => $a->score])
                    ->values()->all(),
                'lighthouse_version' => $run->lighthouse_version,
                'fetched_at' => $run->fetched_at?->toIso8601String(),
            ];
        }

        return [
            'analysis' => [
                'uuid' => $analysis->uuid,
                'requested_url' => $analysis->requested_url,
                'final_url' => $analysis->final_url,
                'status' => $analysis->status->value,
                'version' => $analysis->analysis_version,
                'analyzed_at' => ($analysis->finished_at ?? $analysis->created_at)?->toIso8601String(),
            ],
            'strategies' => $strategies,
            'signals' => $analysis->homepage_signals ?? [],
        ];
    }
}
