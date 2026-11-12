<?php

namespace App\Modules\TechnicalAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\WebsiteAnalysis\Application\Services\AnalysisEvidenceBuilder;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAudit;

/**
 * Performance from the EXISTING Website Analysis (Google PageSpeed Insights):
 * this analyzer never calls PageSpeed itself. Original provider values are kept
 * in WebsiteAnalysis (metrics/audits); here they are referenced by analysis uuid.
 */
class PerformanceAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'performance';

    protected const CATEGORY = 'performance';

    protected const VERSION = '1.0';

    /** Lighthouse audit ids (classic + Lighthouse 12 "insights") per problem. */
    private const AUDITS = [
        'perf_render_blocking' => ['render-blocking-resources', 'render-blocking-insight'],
        'perf_unoptimized_images' => ['uses-optimized-images', 'modern-image-formats', 'uses-responsive-images', 'offscreen-images', 'image-delivery-insight'],
        'perf_excess_javascript' => ['unused-javascript', 'bootup-time', 'mainthread-work-breakdown', 'legacy-javascript', 'legacy-javascript-insight'],
        'perf_unused_css' => ['unused-css-rules', 'unminified-css'],
        'perf_cache_policy' => ['uses-long-cache-ttl', 'cache-insight'],
    ];

    public function __construct(private readonly AnalysisEvidenceBuilder $evidence) {}

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $analysis = WebsiteAnalysis::query()->where('company_id', $context->company['id'])->whereIn('status', ['completed', 'partial'])->latest('id')->first();
        if (! $analysis) {
            return AnalyzerResult::notAvailable(__('No PageSpeed results yet: run the Website Analysis (Google PageSpeed Insights) first.'), [
                $this->unavailable('perf_pagespeed', 'PageSpeed results', 'No completed Website Analysis (PageSpeed) is available for this company.'),
            ]);
        }
        $e = $this->evidence->build($analysis);
        $analyzedAt = $analysis->finished_at ?? $analysis->created_at;
        $staleDays = (int) config('technical_assessment.pagespeed_max_age_days', 30);
        $stale = $analyzedAt && $analyzedAt->lt(now()->subDays($staleDays));
        $conf = $stale ? 0.7 : 1.0;
        $m = ($e['strategies']['mobile']['status'] ?? null) === 'completed' ? $e['strategies']['mobile'] : null;
        $d = ($e['strategies']['desktop']['status'] ?? null) === 'completed' ? $e['strategies']['desktop'] : null;
        $source = ['website_analysis' => $analysis->uuid, 'analyzed_at' => $analyzedAt?->toIso8601String(), 'provider' => 'Google PageSpeed Insights'];
        $f = [];

        foreach (['mobile' => $m, 'desktop' => $d] as $strategy => $data) {
            $code = "perf_{$strategy}_slow";
            $score = $data['scores']['performance'] ?? null;
            if ($score === null) {
                $f[] = $this->unavailable($code, ':strategy performance', 'The :strategy PageSpeed run is not available (failed or not executed).', [], ['strategy' => ['t' => $strategy]]);

                continue;
            }
            $sev = $strategy === 'mobile'
                ? ($score < 50 ? Severity::High : ($score < 75 ? Severity::Medium : ($score < 90 ? Severity::Low : null)))
                : ($score < 50 ? Severity::Medium : ($score < 90 ? Severity::Low : null));
            $f[] = $sev
                ? $this->issue($code, $sev, 'Slow :strategy performance', 'The Lighthouse :strategy performance score is :score/100 (90+ is good).',
                    'Optimize images, reduce render-blocking resources and JavaScript, and enable caching.', ['score' => $score] + $source, $conf, $strategy, null, ['strategy' => ['t' => $strategy], 'score' => $score])
                : $this->ok($code, 'Good :strategy performance', ['score' => $score] + $source, $conf, $strategy, ['strategy' => ['t' => $strategy]]);
        }

        // Core Web Vitals: real-user (field) data preferred, lab data otherwise.
        $metric = function (string $key) use ($m) {
            if (isset($m['field'][$key]['rating'])) {
                return $m['field'][$key] + ['source' => 'field'];
            }

            return isset($m['lab'][$key]['rating']) ? $m['lab'][$key] + ['source' => 'lab'] : null;
        };
        foreach ([
            'perf_lcp_slow' => ['lcp', 'Slow main content loading (LCP)', 'Largest Contentful Paint (:source) is :value; good is ≤ 2.5 s.', 'Compress and preload the main image and reduce server response time.'],
            'perf_inp_slow' => ['inp', 'Slow response to interactions (INP)', 'Interaction to Next Paint (:source) is :value; good is ≤ 200 ms.', 'Reduce main-thread work triggered by taps and clicks.'],
            'perf_cls_unstable' => ['cls', 'Unstable layout while loading (CLS)', 'Cumulative Layout Shift (:source) is :value; good is ≤ 0.1.', 'Reserve space for images, embeds and fonts.'],
            'perf_fcp_slow' => ['fcp', 'Slow first render (FCP)', 'First Contentful Paint (:source) is :value; good is ≤ 1.8 s.', 'Inline critical CSS and defer non-critical resources.'],
            'perf_ttfb_slow' => ['ttfb', 'Slow server response (TTFB)', 'Time to First Byte (:source) is :value; good is ≤ 0.8 s.', 'Use page caching, a faster hosting plan or a CDN.'],
        ] as $code => [$key, $title, $desc, $reco]) {
            $v = $metric($key);
            if (! $v) {
                $f[] = $this->unavailable($code, $title, $key === 'inp' ? 'INP is only available from real-user (CrUX) data, which this site does not have.' : 'The metric is not available in the PageSpeed results.');

                continue;
            }
            $display = $v['unit'] === 'unitless' ? number_format((float) $v['value'], 2) : ($v['value'] >= 1000 ? number_format($v['value'] / 1000, 1).' s' : round($v['value']).' ms');
            $params = ['source' => ['t' => $v['source'] === 'field' ? 'real users' : 'lab'], 'value' => $display];
            $f[] = $v['rating'] === 'good'
                ? $this->ok($code, $title, ['value' => $v['value'], 'unit' => $v['unit'], 'source' => $v['source']] + $source, $conf, 'mobile', $params)
                : $this->issue($code, $v['rating'] === 'poor' ? Severity::High : Severity::Medium, $title, $desc, $reco, ['value' => $v['value'], 'unit' => $v['unit'], 'rating' => $v['rating'], 'source' => $v['source']] + $source, $conf, 'mobile', null, $params);
        }

        // Lighthouse diagnostics (failed audits are evidence; missing audits are "not available").
        $run = $analysis->runs()->where('strategy', $m ? 'mobile' : 'desktop')->first();
        $audits = $run ? WebsiteAudit::query()->where('website_analysis_run_id', $run->id)->whereIn('audit_id', array_merge(...array_values(self::AUDITS)))->get()->keyBy('audit_id') : collect();
        $labels = [
            'perf_render_blocking' => ['Render-blocking resources', 'Resources block the first paint of the page.', 'Defer or inline critical CSS/JS and load the rest asynchronously.'],
            'perf_unoptimized_images' => ['Images not optimized', 'Images could be smaller (compression, modern formats, responsive sizes or lazy loading).', 'Serve compressed WebP/AVIF images in the displayed size and lazy-load offscreen images.'],
            'perf_excess_javascript' => ['Excessive JavaScript', 'The page ships or executes more JavaScript than needed.', 'Remove unused scripts and plugins, split bundles and defer third-party code.'],
            'perf_unused_css' => ['Unnecessary CSS', 'The page loads CSS rules that are not used.', 'Remove unused CSS and minify stylesheets.'],
            'perf_cache_policy' => ['Static resources without efficient caching', 'Static assets are served with short cache lifetimes.', 'Set long Cache-Control lifetimes for versioned static assets.'],
        ];
        foreach (self::AUDITS as $code => $ids) {
            [$title, $desc, $reco] = $labels[$code];
            $present = $audits->only($ids);
            if ($present->isEmpty() || $present->every(fn ($a) => $a->passed === null)) {
                $f[] = $this->unavailable($code, $title, 'The related Lighthouse audits are not available in the stored results.');

                continue;
            }
            $failed = $present->filter(fn ($a) => $a->passed === false);
            $f[] = $failed->isNotEmpty()
                ? $this->issue($code, Severity::Medium, $title, $desc, $reco, ['audits' => $failed->map(fn ($a) => ['id' => $a->audit_id, 'title' => $a->title, 'value' => $a->display_value])->values()->all()] + $source, $conf, $run->strategy)
                : $this->ok($code, $title, ['audits' => $present->keys()->all()] + $source, $conf, $run->strategy);
        }

        return AnalyzerResult::completed($f, $source + [
            'stale' => $stale, 'status' => $analysis->status->value,
            'scores' => ['mobile' => $m['scores'] ?? null, 'desktop' => $d['scores'] ?? null],
            'lab' => array_map(fn ($x) => $x['value'], $m['lab'] ?? []), 'field' => array_map(fn ($x) => $x['value'], $m['field'] ?? []),
        ]);
    }
}
