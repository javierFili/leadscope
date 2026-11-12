<?php

namespace App\Modules\SecurityAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;

/**
 * Mixed content and third-party resources referenced by the homepage HTML.
 * Resources are only READ from the markup: nothing is downloaded and no form
 * is ever submitted.
 */
class MixedContentAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'mixed_content';

    protected const CATEGORY = 'mixed_content';

    protected const VERSION = '1.0';

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $home = $context->homepage();
        $html = $context->homepageHtml();
        if (! $home->ok() || ! $html) {
            return AnalyzerResult::notAvailable(__('The homepage HTML is not available: :error', ['error' => (string) ($home->error ?? 'not HTML')]));
        }
        $https = $home->page->isHttps();
        $url = $home->page->finalUrl;
        $f = [];

        $active = $this->collect($html, ['//script[@src]' => 'src', '//iframe[@src]' => 'src', "//link[translate(@rel,'STYLESHEET','stylesheet')='stylesheet'][@href]" => 'href', '//object[@data]' => 'data', '//embed[@src]' => 'src']);
        $passive = $this->collect($html, ['//img[@src]' => 'src', '//audio[@src]' => 'src', '//video[@src]' => 'src', '//source[@src]' => 'src', '//video[@poster]' => 'poster']);
        $isHttp = fn (string $u) => str_starts_with(strtolower($u), 'http://');
        $formsHttp = array_values(array_filter(array_map(fn ($form) => $html->absolute($form->getAttribute('action')) ?? '', $html->elements('//form[@action]')), $isHttp));
        $passwordFields = $html->count("//input[translate(@type,'PASSWORD','password')='password']");

        if ($https) {
            $mixedActive = array_values(array_filter($active, $isHttp));
            $mixedPassive = array_values(array_filter($passive, $isHttp));
            $f[] = $mixedActive
                ? $this->issue('mixed_active_content', Severity::High, 'Insecure scripts/frames on an HTTPS page', 'The HTTPS page loads :count script, stylesheet or frame resource(s) over HTTP; browsers block them and the page may break.',
                    'Load every resource over HTTPS (or with protocol-relative / relative URLs).', ['resources' => array_slice($mixedActive, 0, 10)], 1.0, $url, null, ['count' => count($mixedActive)])
                : $this->ok('mixed_active_content', 'No insecure active content', ['checked' => count($active)]);
            $f[] = $mixedPassive
                ? $this->issue('mixed_passive_content', Severity::Low, 'Insecure images or media on an HTTPS page', ':count image/media resource(s) are loaded over HTTP, so the page is not fully secure.',
                    'Serve images and media over HTTPS.', ['resources' => array_slice($mixedPassive, 0, 10)], 1.0, $url, null, ['count' => count($mixedPassive)])
                : $this->ok('mixed_passive_content', 'No insecure images or media', ['checked' => count($passive)]);
            $f[] = $formsHttp
                ? $this->issue('mixed_form_insecure_action', Severity::Medium, 'Form submits over HTTP', ':count form(s) on the HTTPS page send data to an HTTP address.',
                    'Point every form action to an HTTPS URL.', ['actions' => array_slice($formsHttp, 0, 5)], 1.0, $url, null, ['count' => count($formsHttp)])
                : $this->ok('mixed_form_insecure_action', 'Forms submit over HTTPS or relative URLs');
        } else {
            $f[] = $this->notApplicable('mixed_active_content', 'Mixed content', 'The page itself is served over HTTP (see the HTTPS findings).');
            $f[] = $passwordFields > 0
                ? $this->issue('mixed_password_over_http', Severity::High, 'Password field on a page served over HTTP', 'The homepage contains :count password field(s) but is served without encryption.',
                    'Serve the site exclusively over HTTPS.', ['password_fields' => $passwordFields], 1.0, $url, null, ['count' => $passwordFields])
                : $this->notApplicable('mixed_password_over_http', 'Password fields over HTTP', 'No password field on the homepage.');
        }

        // Third-party resources and Subresource Integrity on static CDN assets
        $host = $html->host();
        $third = array_values(array_filter(array_merge($active, $passive), fn ($u) => preg_match('#^https?://#i', $u) && ! $html->isSameSite($u)));
        $thirdHosts = array_values(array_unique(array_map(fn ($u) => strtolower((string) parse_url($u, PHP_URL_HOST)), $third)));
        $cdn = (string) config('security_assessment.sri_cdn_pattern');
        $noSri = [];
        foreach ($html->elements("//script[@src]|//link[translate(@rel,'STYLESHEET','stylesheet')='stylesheet'][@href]") as $el) {
            $src = $html->absolute($el->getAttribute('src') ?: $el->getAttribute('href')) ?? '';
            if ($src && ! $html->isSameSite($src) && preg_match($cdn, $src) && ! $el->hasAttribute('integrity')) {
                $noSri[] = $src;
            }
        }
        $f[] = $noSri
            ? $this->issue('thirdparty_no_sri', Severity::Low, 'CDN assets without Subresource Integrity', ':count script/stylesheet(s) are loaded from public CDNs without an integrity hash.',
                'Add integrity and crossorigin attributes to versioned CDN assets.', ['resources' => array_slice($noSri, 0, 10)], 1.0, $url, 'https://developer.mozilla.org/docs/Web/Security/Subresource_Integrity', ['count' => count($noSri)])
            : $this->ok('thirdparty_no_sri', 'CDN assets use Subresource Integrity or none are used');

        return AnalyzerResult::completed($f, [
            'https' => $https, 'host' => $host, 'active_resources' => count($active), 'passive_resources' => count($passive),
            'third_party_hosts' => array_slice($thirdHosts, 0, 20), 'iframes' => array_slice(array_map(fn ($e) => $html->absolute($e->getAttribute('src')), $html->elements('//iframe[@src]')), 0, 10),
            'forms' => $html->count('//form'), 'password_fields' => $passwordFields,
        ]);
    }

    /** @param array<string, string> $map xpath => attribute @return list<string> absolute URLs */
    private function collect($html, array $map): array
    {
        $out = [];
        foreach ($map as $xpath => $attr) {
            foreach ($html->elements($xpath) as $el) {
                if ($abs = $html->absolute($el->getAttribute($attr))) {
                    $out[] = $abs;
                }
            }
        }

        return array_values(array_unique($out));
    }
}
