<?php

namespace App\Modules\Scoring\Application;

use App\Modules\Scoring\Domain\DTOs\ScoreBreakdown;

/**
 * Website Score (0-100, higher = better) from analysis evidence.
 * Category rules (documented in docs/MODULES.md#scoring):
 *  - performance        : mobile perf ×0.6 + desktop perf ×0.4 (renormalized if one is missing)
 *  - seo                : average of available Lighthouse SEO scores
 *  - mobile             : average of mobile perf score, viewport check (100/0), and real-user CWV assessment
 *  - security           : HTTPS 40 + HSTS 20 + HTTP→HTTPS or HTTPS-only 20 + X-Content-Type-Options 10 + frame protection 10
 *  - contactability     : tel: link 35 + mailto/form 35 + contact page link 15 + booking link 15
 *  - best_practices_ux  : average of available best-practices and accessibility scores
 */
class WebsiteScoreCalculator
{
    public const LABELS = [
        'performance' => 'Performance', 'seo' => 'SEO', 'mobile' => 'Mobile', 'security' => 'Security',
        'contactability' => 'Contactability', 'best_practices_ux' => 'Best Practices / UX',
    ];

    /** @param array<string, int> $weights */
    public function calculate(array $evidence, array $weights): ScoreBreakdown
    {
        $m = $evidence['strategies']['mobile'] ?? null;
        $d = $evidence['strategies']['desktop'] ?? null;
        $s = $evidence['signals'] ?? [];
        $ok = fn ($x) => $x && ($x['status'] ?? null) === 'completed';
        $m = $ok($m) ? $m : null;
        $d = $ok($d) ? $d : null;

        $values = [];

        $perf = $this->weighted([[$m['scores']['performance'] ?? null, 0.6], [$d['scores']['performance'] ?? null, 0.4]]);
        $values['performance'] = ['value' => $perf, 'detail' => $this->detail(['mobile' => $m['scores']['performance'] ?? null, 'desktop' => $d['scores']['performance'] ?? null])];

        $values['seo'] = ['value' => $this->avg([$m['scores']['seo'] ?? null, $d['scores']['seo'] ?? null]), 'detail' => $this->detail(['mobile' => $m['scores']['seo'] ?? null, 'desktop' => $d['scores']['seo'] ?? null])];

        $viewport = isset($m['audits']['viewport']) ? ($m['audits']['viewport'] ? 100 : 0) : (array_key_exists('viewport_meta', $s) ? ($s['viewport_meta'] ? 100 : 0) : null);
        $field = $this->fieldAssessment($m['field'] ?? []);
        $values['mobile'] = ['value' => $this->avg([$m['scores']['performance'] ?? null, $viewport, $field]), 'detail' => $this->detail(['mobile perf' => $m['scores']['performance'] ?? null, 'viewport' => $viewport, 'real-user CWV' => $field])];

        if (array_key_exists('https', $s)) {
            $sec = ($s['https'] ? 40 : 0) + (($s['hsts'] ?? false) ? 20 : 0) + ($s['https'] ? 20 : 0)
                + (($s['x_content_type_options'] ?? false) ? 10 : 0) + (($s['frame_protection'] ?? false) ? 10 : 0);
            $values['security'] = ['value' => $sec, 'detail' => 'HTTPS '.($s['https'] ? 'yes' : 'no').', HSTS '.(($s['hsts'] ?? false) ? 'yes' : 'no')];
        } else {
            $values['security'] = ['value' => null, 'detail' => 'Homepage not inspected'];
        }

        if ($s['html_parsed'] ?? false) {
            $contact = (($s['tel_links'] ?? 0) > 0 ? 35 : 0) + ((($s['mailto_links'] ?? 0) > 0 || ($s['forms'] ?? 0) > 0) ? 35 : 0)
                + (($s['contact_page_link'] ?? false) ? 15 : 0) + (($s['booking_link'] ?? false) ? 15 : 0);
            $values['contactability'] = ['value' => $contact, 'detail' => "tel links: {$s['tel_links']}, mailto: {$s['mailto_links']}, forms: {$s['forms']}"];
        } else {
            $values['contactability'] = ['value' => null, 'detail' => 'Homepage HTML not available'];
        }

        $values['best_practices_ux'] = ['value' => $this->avg([$m['scores']['best_practices'] ?? null, $m['scores']['accessibility'] ?? null, $d['scores']['best_practices'] ?? null, $d['scores']['accessibility'] ?? null]), 'detail' => null];

        foreach (self::LABELS as $k => $label) {
            $values[$k]['label'] = $label;
        }

        return ScoreBreakdown::fromFactors($values, $weights);
    }

    /** Real-user Core Web Vitals: good=100, needs improvement=50, poor=0 (average of available). */
    private function fieldAssessment(array $field): ?float
    {
        $map = ['good' => 100, 'needs_improvement' => 50, 'poor' => 0];
        $vals = [];
        foreach (['lcp', 'inp', 'cls'] as $k) {
            if (isset($field[$k]['rating'], $map[$field[$k]['rating']])) {
                $vals[] = $map[$field[$k]['rating']];
            }
        }

        return $vals ? array_sum($vals) / count($vals) : null;
    }

    private function avg(array $values): ?float
    {
        $v = array_filter($values, fn ($x) => $x !== null);

        return $v ? array_sum($v) / count($v) : null;
    }

    /** @param list<array{0: ?float, 1: float}> $pairs */
    private function weighted(array $pairs): ?float
    {
        $sum = 0;
        $w = 0;
        foreach ($pairs as [$value, $weight]) {
            if ($value !== null) {
                $sum += $value * $weight;
                $w += $weight;
            }
        }

        return $w > 0 ? $sum / $w : null;
    }

    private function detail(array $parts): string
    {
        return collect($parts)->map(fn ($v, $k) => "{$k}: ".($v === null ? 'n/a' : round($v)))->implode(', ');
    }
}
