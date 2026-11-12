<?php

namespace App\Modules\TechnicalAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAudit;

/**
 * Mobile readiness observable without a browser: viewport declaration, zoom
 * restrictions, fixed-width hints, plus Lighthouse mobile audits when the
 * Website Analysis has them. Layout overflow and tap-target sizes need a
 * rendering engine: they are reported as "not available" instead of guessed.
 */
class MobileAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'mobile';

    protected const CATEGORY = 'mobile';

    protected const VERSION = '1.0';

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $html = $context->homepageHtml();
        if (! $html) {
            return AnalyzerResult::notAvailable(__('The homepage HTML is not available: :error', ['error' => $context->homepageHtmlError()]));
        }
        $url = $html->url;
        $f = [];
        $viewport = $html->meta('viewport');
        $data = ['viewport' => $viewport];

        if (! $viewport) {
            $f[] = $this->issue('mobile_viewport_missing', Severity::High, 'No responsive viewport', 'The page has no <meta name="viewport">, so phones render a scaled-down desktop page.', 'Add <meta name="viewport" content="width=device-width, initial-scale=1"> and a responsive layout.', [], 1.0, $url);
        } else {
            $v = strtolower(str_replace(' ', '', $viewport));
            $deviceWidth = str_contains($v, 'width=device-width');
            $f[] = $deviceWidth
                ? $this->ok('mobile_viewport_missing', 'Responsive viewport declared', ['viewport' => $viewport])
                : $this->issue('mobile_viewport_missing', Severity::Medium, 'Viewport not adapted to the device width', 'The viewport is ":viewport" instead of width=device-width.', 'Use width=device-width, initial-scale=1.', ['viewport' => $viewport], 1.0, $url, null, ['viewport' => $viewport]);
            $noZoom = str_contains($v, 'user-scalable=no') || str_contains($v, 'user-scalable=0') || (preg_match('/maximum-scale=([\d.]+)/', $v, $m) && (float) $m[1] <= 1.0);
            $f[] = $noZoom
                ? $this->issue('mobile_zoom_disabled', Severity::Medium, 'Zoom disabled on mobile', 'The viewport prevents users from zooming (":viewport"), a problem for users with low vision.', 'Remove user-scalable=no and maximum-scale=1 from the viewport.', ['viewport' => $viewport], 1.0, $url, null, ['viewport' => $viewport])
                : $this->ok('mobile_zoom_disabled', 'Zoom allowed', ['viewport' => $viewport]);
        }

        // Hints of fixed-width layouts in inline styles (low confidence: external CSS is not analyzed).
        $fixed = 0;
        foreach ($html->elements('//*[@style]') as $el) {
            if (preg_match('/(?:^|;)\s*(?:min-)?width\s*:\s*(\d{3,5})px/i', $el->getAttribute('style'), $m) && (int) $m[1] >= 960) {
                $fixed++;
            }
        }
        $tables = $html->count('//table[@width>=900]');
        $data += ['fixed_width_elements' => $fixed, 'wide_tables' => $tables];
        $f[] = ($fixed + $tables) > 0
            ? $this->issue('mobile_fixed_width', Severity::Low, 'Fixed-width elements may overflow on phones', ':count element(s) declare a fixed width of 960px or more.', 'Use fluid widths (max-width: 100%) and responsive layouts.', ['elements' => $fixed + $tables], 0.5, $url, null, ['count' => $fixed + $tables])
            : $this->ok('mobile_fixed_width', 'No fixed-width elements in inline styles', [], 0.5);

        // Lighthouse mobile audits (only if a Website Analysis exists)
        $analysis = WebsiteAnalysis::query()->where('company_id', $context->company['id'])->whereIn('status', ['completed', 'partial'])->latest('id')->first();
        $run = $analysis?->runs()->where('strategy', 'mobile')->where('status', 'completed')->first();
        $tap = $run ? WebsiteAudit::query()->where('website_analysis_run_id', $run->id)->whereIn('audit_id', ['tap-targets', 'target-size'])->first() : null;
        if ($tap && $tap->passed !== null) {
            $f[] = $tap->passed
                ? $this->ok('mobile_tap_targets', 'Touch targets adequately sized', ['audit' => $tap->audit_id, 'website_analysis' => $analysis->uuid])
                : $this->issue('mobile_tap_targets', Severity::Medium, 'Touch targets too small or too close', 'Lighthouse reports touch targets that are hard to tap (:value).', 'Make buttons and links at least 48×48 px with enough spacing.', ['audit' => $tap->audit_id, 'value' => $tap->display_value, 'website_analysis' => $analysis->uuid], 1.0, 'mobile', null, ['value' => (string) ($tap->display_value ?? $tap->title)]);
        } else {
            $f[] = $this->unavailable('mobile_tap_targets', 'Touch target size', 'Touch target size needs a rendered page (Lighthouse audit not available).');
        }
        $data['mobile_performance_score'] = $run?->performance_score;
        $data['rendering_checks'] = 'Viewport overflow and element layout require a headless browser provider (not configured).';

        return AnalyzerResult::completed($f, $data);
    }
}
