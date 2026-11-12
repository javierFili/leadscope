<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\Core\Support\Translatable;

/**
 * Deterministic technical findings derived ONLY from measured evidence.
 * Every finding cites the metric it comes from (source_metric) and the
 * observed value (evidence). Missing data never produces a finding.
 *
 * Texts are stored as English templates (translation keys) and the measured
 * values go to `params`, so they are shown in each user's language.
 */
class FindingRulesEngine
{
    /**
     * @param  array<string, mixed>  $evidence  output of AnalysisEvidenceBuilder::build()
     * @return list<array<string, mixed>>
     */
    public function evaluate(array $evidence): array
    {
        $f = [];
        $mobile = $evidence['strategies']['mobile'] ?? null;
        $desktop = $evidence['strategies']['desktop'] ?? null;
        $s = $evidence['signals'] ?? [];

        // ---- Performance ---------------------------------------------------
        if (($p = $mobile['scores']['performance'] ?? null) !== null) {
            if ($p < 50) {
                $f[] = $this->finding('perf_mobile_low', 'Low mobile performance', 'performance', 'high', 'The mobile Lighthouse performance score is :score/100 (poor below 50).', 'Mobile performance score: :score/100', 'Optimize images, reduce JavaScript and enable caching to speed up the mobile experience.', 'mobile.scores.performance', ['score' => $p]);
            } elseif ($p < 90) {
                $f[] = $this->finding('perf_mobile_average', 'Mobile performance can be improved', 'performance', 'medium', 'The mobile performance score is :score/100 (good is 90+).', 'Mobile performance score: :score/100', 'Address the main Lighthouse opportunities (render-blocking resources, image sizes, unused code).', 'mobile.scores.performance', ['score' => $p]);
            }
        }
        foreach (['mobile' => $mobile, 'desktop' => $desktop] as $strategy => $data) {
            $lcp = $data['lab']['lcp'] ?? null;
            if ($lcp && $lcp['rating'] !== 'good') {
                $sev = $lcp['rating'] === 'poor' ? ($strategy === 'mobile' ? 'high' : 'medium') : ($strategy === 'mobile' ? 'medium' : 'low');
                $f[] = $this->finding("lcp_{$strategy}", 'Slow main content loading (:strategy)', 'performance', $sev, 'Largest Contentful Paint (lab, :strategy) is :value; the recommended value is under 2.5 s.', 'LCP :strategy (lab): :value', 'Compress and resize the hero image, preload it and reduce server response time.', "{$strategy}.lab.lcp", ['strategy' => ['t' => $strategy], 'value' => $this->fmtMs($lcp['value'])]);
            }
        }
        if (($cls = $mobile['lab']['cls'] ?? null) && $cls['rating'] !== 'good') {
            $f[] = $this->finding('cls_mobile', 'Unstable layout while loading', 'performance', $cls['rating'] === 'poor' ? 'high' : 'medium', 'Cumulative Layout Shift (lab, mobile) is :value; good is ≤ 0.1.', 'CLS mobile (lab): :value', 'Reserve space for images, embeds and fonts to avoid content jumps.', 'mobile.lab.cls', ['value' => $cls['value']]);
        }
        if (($tbt = $mobile['lab']['tbt'] ?? null) && $tbt['rating'] !== 'good') {
            $f[] = $this->finding('tbt_mobile', 'Page blocked by heavy scripts', 'performance', $tbt['rating'] === 'poor' ? 'high' : 'medium', 'Total Blocking Time (lab, mobile) is :value; good is ≤ 200 ms.', 'TBT mobile (lab): :value', 'Defer non-critical JavaScript and remove unused third-party scripts.', 'mobile.lab.tbt', ['value' => $this->fmtMs($tbt['value'])]);
        }
        if (($inp = $mobile['field']['inp'] ?? null) && $inp['rating'] === 'poor') {
            $f[] = $this->finding('inp_field_poor', 'Slow responses to user interactions (real users)', 'performance', 'high', 'Real-user Interaction to Next Paint (field data) is :value; good is ≤ 200 ms.', 'INP mobile (field, p75): :value', 'Reduce main-thread work triggered by taps and clicks.', 'mobile.field.inp', ['value' => $this->fmtMs($inp['value'])]);
        }

        // ---- Mobile ----------------------------------------------------------
        if (($mobile['audits']['viewport'] ?? null) === false || (($s['html_parsed'] ?? false) && ($s['viewport_meta'] ?? true) === false)) {
            $f[] = $this->finding('mobile_viewport', 'Not optimized for mobile devices', 'mobile', 'high', 'The page has no valid viewport meta tag, so phones render a scaled-down desktop page.', 'Lighthouse "viewport" audit failed / no <meta name="viewport">', 'Add a responsive viewport meta tag and a mobile-first layout.', 'mobile.audits.viewport');
        }

        // ---- SEO -------------------------------------------------------------
        if (($mobile['audits']['is-crawlable'] ?? null) === false) {
            $f[] = $this->finding('seo_not_crawlable', 'Page blocked from search engine indexing', 'seo', 'critical', 'Lighthouse reports that search engines are prevented from indexing the page.', 'Lighthouse "is-crawlable" audit failed', 'Remove noindex directives / robots.txt blocks for public pages.', 'mobile.audits.is-crawlable');
        }
        if (($mobile['audits']['document-title'] ?? null) === false) {
            $f[] = $this->finding('seo_title_missing', 'Missing page title', 'seo', 'high', 'The page has no <title> element.', 'Lighthouse "document-title" audit failed', 'Add a descriptive title with business name, type and city.', 'mobile.audits.document-title');
        }
        if (($mobile['audits']['meta-description'] ?? null) === false) {
            $f[] = $this->finding('seo_meta_description', 'Missing meta description', 'seo', 'medium', 'The page has no meta description, reducing the quality of search result snippets.', 'Lighthouse "meta-description" audit failed', 'Write a unique 140–160 character description including location and offer.', 'mobile.audits.meta-description');
        }
        if (($seo = $mobile['scores']['seo'] ?? null) !== null && $seo < 80) {
            $f[] = $this->finding('seo_score_low', 'Basic SEO issues', 'seo', $seo < 60 ? 'high' : 'medium', 'The Lighthouse SEO score is :score/100.', 'SEO score (mobile): :score/100', 'Fix the failing SEO audits (titles, descriptions, link texts, crawlability).', 'mobile.scores.seo', ['score' => $seo]);
        }

        // ---- Accessibility / best practices -----------------------------------
        if (($a11y = $mobile['scores']['accessibility'] ?? null) !== null && $a11y < 80) {
            $failing = collect($mobile['failed_audits'] ?? [])->where('category', 'accessibility')->take(3)->pluck('title')->implode('; ');
            $f[] = $this->finding('a11y_low', 'Accessibility problems', 'accessibility', $a11y < 60 ? 'high' : 'medium', $failing ? 'The accessibility score is :score/100. Main issues: :issues.' : 'The accessibility score is :score/100.', 'Accessibility score (mobile): :score/100', 'Improve contrast, add alt texts and label form fields and buttons.', 'mobile.scores.accessibility', ['score' => $a11y, 'issues' => $failing]);
        }
        if (($bp = $mobile['scores']['best_practices'] ?? null) !== null && $bp < 80) {
            $f[] = $this->finding('best_practices_low', 'Web best-practice issues', 'best_practices', 'low', 'The best-practices score is :score/100.', 'Best practices score (mobile): :score/100', 'Fix console errors, deprecated APIs and insecure resources reported by Lighthouse.', 'mobile.scores.best_practices', ['score' => $bp]);
        }

        // ---- Security (from the homepage response) ---------------------------
        if (array_key_exists('https', $s)) {
            if (! $s['https']) {
                $f[] = $this->finding('security_no_https', 'Website not served over HTTPS', 'security', 'high', 'The final page is served over plain HTTP; browsers mark it as "Not secure".', 'Final URL: :url', 'Install a TLS certificate and redirect all HTTP traffic to HTTPS.', 'signals.https', ['url' => $s['final_url']]);
            } elseif (! ($s['hsts'] ?? false)) {
                $f[] = $this->finding('security_no_hsts', 'Missing HSTS header', 'security', 'low', 'HTTPS is used but the Strict-Transport-Security header is not set.', 'No Strict-Transport-Security header on the homepage response', 'Enable HSTS once all resources are served over HTTPS.', 'signals.hsts');
            }
            if (! ($s['x_content_type_options'] ?? false) && ! ($s['frame_protection'] ?? false)) {
                $f[] = $this->finding('security_headers', 'Basic security headers missing', 'security', 'low', 'Headers such as X-Content-Type-Options and X-Frame-Options/CSP frame-ancestors are absent.', 'Homepage response without X-Content-Type-Options and frame protection', 'Configure standard security headers on the web server.', 'signals.security_headers');
            }
        }

        // ---- Contactability (homepage HTML) -----------------------------------
        if ($s['html_parsed'] ?? false) {
            if (($s['tel_links'] ?? 0) === 0) {
                $f[] = $this->finding('contact_no_tel_link', 'Phone number not clickable', 'contactability', 'medium', 'The homepage has no tap-to-call (tel:) link, so mobile visitors cannot call with one tap.', 'No tel: links found on the homepage', 'Add a visible click-to-call button in the header.', 'signals.tel_links');
            }
            if (($s['mailto_links'] ?? 0) === 0 && ($s['forms'] ?? 0) === 0 && ! ($s['contact_page_link'] ?? false)) {
                $f[] = $this->finding('contact_no_method', 'No visible contact method', 'contactability', 'medium', 'The homepage has no email link, no form and no link to a contact page.', 'No mailto: links, forms or contact links on the homepage', 'Add a contact section or page with form, email and map.', 'signals.contact');
            }
        }

        return $f;
    }

    /** Renders a stored finding text (template + params) in the given locale. */
    public static function render(?string $text, ?array $params, ?string $locale = null): ?string
    {
        return $text === null ? null : (string) Translatable::render($text, $locale, $params ?? []);
    }

    private function finding(string $code, string $title, string $category, string $severity, string $description, string $evidence, string $recommendation, string $sourceMetric, array $params = []): array
    {
        return compact('code', 'title', 'category', 'severity', 'description', 'evidence', 'recommendation', 'params') + [
            'source_metric' => $sourceMetric, 'source' => 'rules', 'confidence' => 1.0,
        ];
    }

    private function fmtMs(float|int $ms): string
    {
        return $ms >= 1000 ? number_format($ms / 1000, 1).' s' : round($ms).' ms';
    }
}
