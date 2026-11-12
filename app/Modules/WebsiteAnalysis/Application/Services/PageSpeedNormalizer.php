<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

/**
 * Converts a PageSpeed Insights response into normalized, verifiable values.
 * FIELD data (CrUX, real users) and LAB data (Lighthouse) are kept separate
 * and metrics that are not present are simply absent (never invented).
 */
class PageSpeedNormalizer
{
    /** key => [lighthouse audit id, unit, good threshold, poor threshold] */
    public const LAB_METRICS = [
        'lcp' => ['largest-contentful-paint', 'ms', 2500, 4000],
        'fcp' => ['first-contentful-paint', 'ms', 1800, 3000],
        'cls' => ['cumulative-layout-shift', 'unitless', 0.1, 0.25],
        'tbt' => ['total-blocking-time', 'ms', 200, 600],
        'speed_index' => ['speed-index', 'ms', 3400, 5800],
        'ttfb' => ['server-response-time', 'ms', 800, 1800],
        'tti' => ['interactive', 'ms', 3800, 7300],
    ];

    /** key => CrUX metric name in loadingExperience.metrics */
    public const FIELD_METRICS = [
        'lcp' => 'LARGEST_CONTENTFUL_PAINT_MS',
        'inp' => 'INTERACTION_TO_NEXT_PAINT',
        'cls' => 'CUMULATIVE_LAYOUT_SHIFT_SCORE',
        'fcp' => 'FIRST_CONTENTFUL_PAINT_MS',
        'ttfb' => 'EXPERIMENTAL_TIME_TO_FIRST_BYTE',
    ];

    public const CATEGORY_KEYS = ['performance' => 'performance', 'accessibility' => 'accessibility', 'best-practices' => 'best_practices', 'seo' => 'seo'];

    /**
     * @param  array<string, mixed>  $psi
     * @return array{scores: array<string, ?int>, metrics: list<array<string, mixed>>, audits: list<array<string, mixed>>, lighthouse_version: ?string, fetch_time: ?string, final_url: ?string, has_field_data: bool, runtime_error: ?string}
     */
    public function normalize(array $psi): array
    {
        $lh = $psi['lighthouseResult'] ?? [];
        $audits = $lh['audits'] ?? [];

        $scores = [];
        foreach (self::CATEGORY_KEYS as $psiKey => $key) {
            $score = $lh['categories'][$psiKey]['score'] ?? null;
            $scores[$key] = is_numeric($score) ? (int) round($score * 100) : null;
        }

        $metrics = [];
        foreach (self::LAB_METRICS as $key => [$auditId, $unit, $good, $poor]) {
            $value = $audits[$auditId]['numericValue'] ?? null;
            if (! is_numeric($value)) {
                continue;
            }
            $value = (float) $value;
            $metrics[] = [
                'key' => $key, 'source' => 'lab', 'value' => round($value, $unit === 'unitless' ? 4 : 0), 'unit' => $unit,
                'display_value' => $audits[$auditId]['displayValue'] ?? null,
                'rating' => $value <= $good ? 'good' : ($value <= $poor ? 'needs_improvement' : 'poor'),
            ];
        }

        $field = $psi['loadingExperience']['metrics'] ?? [];
        $isOriginFallback = (bool) ($psi['loadingExperience']['origin_fallback'] ?? false);
        foreach (self::FIELD_METRICS as $key => $cruxKey) {
            if (! isset($field[$cruxKey]['percentile']) || ! is_numeric($field[$cruxKey]['percentile'])) {
                continue;
            }
            $raw = (float) $field[$cruxKey]['percentile'];
            $value = $key === 'cls' ? $raw / 100 : $raw; // CrUX reports CLS ×100
            $metrics[] = [
                'key' => $key, 'source' => 'field', 'value' => $value, 'unit' => $key === 'cls' ? 'unitless' : 'ms',
                'display_value' => $key === 'cls' ? number_format($value, 2) : number_format($value / 1000, 1).' s',
                'rating' => match ($field[$cruxKey]['category'] ?? null) {
                    'FAST' => 'good', 'AVERAGE' => 'needs_improvement', 'SLOW' => 'poor', default => null,
                },
                'scope' => $isOriginFallback ? 'origin' : 'url',
            ];
        }

        $normalizedAudits = [];
        foreach (self::CATEGORY_KEYS as $psiKey => $category) {
            foreach ($lh['categories'][$psiKey]['auditRefs'] ?? [] as $ref) {
                $audit = $audits[$ref['id']] ?? null;
                if (! $audit || in_array($audit['scoreDisplayMode'] ?? '', ['notApplicable', 'manual'], true)) {
                    continue;
                }
                $score = is_numeric($audit['score'] ?? null) ? (float) $audit['score'] : null;
                $normalizedAudits[] = [
                    'audit_id' => (string) $ref['id'],
                    'category' => $category,
                    'title' => mb_substr(strip_tags((string) ($audit['title'] ?? $ref['id'])), 0, 255),
                    'score' => $score,
                    'score_display_mode' => $audit['scoreDisplayMode'] ?? null,
                    'display_value' => isset($audit['displayValue']) ? mb_substr(strip_tags((string) $audit['displayValue']), 0, 255) : null,
                    'weight' => (float) ($ref['weight'] ?? 0),
                    'passed' => $score === null ? null : $score >= 0.9,
                ];
            }
        }

        return [
            'scores' => $scores,
            'metrics' => $metrics,
            'audits' => $normalizedAudits,
            'lighthouse_version' => $lh['lighthouseVersion'] ?? null,
            'fetch_time' => $lh['fetchTime'] ?? ($psi['analysisUTCTimestamp'] ?? null),
            'final_url' => $lh['finalDisplayedUrl'] ?? ($lh['finalUrl'] ?? null),
            'has_field_data' => collect($metrics)->contains('source', 'field'),
            'runtime_error' => $lh['runtimeError']['message'] ?? null,
        ];
    }
}
