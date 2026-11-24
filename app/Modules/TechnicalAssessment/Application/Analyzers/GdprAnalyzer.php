<?php

namespace App\Modules\TechnicalAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Application\Support\HtmlDocument;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;

/**
 * Passive GDPR / cookie-law indicators of the homepage (it is NOT a legal audit):
 * privacy and cookie policy links, cookie consent tool, trackers or tracking
 * cookies set before consent, forms without a privacy notice and GDPR references
 * in the privacy policy. Only the HTML served to an anonymous visitor is read:
 * JavaScript is not executed, nothing is clicked or submitted.
 */
class GdprAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'gdpr';

    protected const CATEGORY = 'privacy';

    protected const VERSION = '1.0';

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $html = $context->homepageHtml();
        if (! $html) {
            return AnalyzerResult::notAvailable(__('The homepage HTML is not available: :error', ['error' => $context->homepageHtmlError()]));
        }
        $p = (array) config('technical_assessment.gdpr');
        $url = $html->url;
        if (preg_match($p['third_party_hosts'], $html->host())) {
            return AnalyzerResult::notAvailable(__('The website on record is a page of a third-party platform (:host): its privacy compliance is managed by the platform.', ['host' => $html->host()]));
        }
        $source = substr($html->dom->saveHTML() ?: '', 0, 600000);
        $links = $html->links();
        $match = fn (string $pattern) => array_values(array_filter($links, fn ($l) => preg_match($pattern, mb_strtolower($l['href'].' '.$l['text']))));
        $f = [];

        // 1. Privacy policy
        $privacyLinks = $match($p['privacy_link']);
        $f[] = $privacyLinks
            ? $this->ok('gdpr_no_privacy_policy', 'Privacy policy link present', ['link' => $privacyLinks[0]['href']], 0.9)
            : $this->issue('gdpr_no_privacy_policy', Severity::Medium, 'No privacy policy link', 'No link to a privacy policy was found on the homepage. The GDPR requires informing visitors how their personal data is processed (art. 13).', 'Publish a privacy policy and link it in the footer of every page.', ['checked_links' => count($links)], 0.85, $url);

        // 2. Consent tool and trackers
        $cmp = $this->detect($source, (array) $p['consent_tools']);
        $bannerText = (bool) preg_match($p['banner_text'], mb_strtolower($html->text(40000)));
        $hasConsent = $cmp !== [] || $bannerText;
        $trackers = $this->detect($source, (array) $p['trackers']);
        $cookies = $this->trackingCookies($context, (string) $p['tracking_cookies']);

        $f[] = $cookies
            ? $this->issue('gdpr_tracking_cookie_before_consent', Severity::High, 'Tracking cookies set before consent', 'The homepage response itself sets tracking cookies (:cookies) before the visitor has given any consent.', 'Set analytics and marketing cookies only after the visitor accepts them in the cookie banner.', ['cookies' => $cookies], 1.0, $url, null, ['cookies' => implode(', ', $cookies)])
            : $this->ok('gdpr_tracking_cookie_before_consent', 'No tracking cookie set by the homepage response', [], 0.7);

        if ($trackers && ! $hasConsent) {
            $f[] = $this->issue('gdpr_trackers_without_consent', Severity::High, 'Trackers without a cookie consent banner', 'The homepage loads :trackers, but no cookie consent banner or consent tool was found in its source. These tools need the visitor\'s prior consent.', 'Add a cookie consent banner (consent management platform) that blocks trackers until the visitor accepts them.', ['trackers' => $trackers], 0.7, $url, null, ['trackers' => implode(', ', $trackers)]);
        } elseif ($trackers) {
            $f[] = $this->ok('gdpr_trackers_without_consent', 'Cookie consent tool present', ['trackers' => $trackers, 'consent_tools' => $cmp ?: ['banner text']], 0.7);
        } else {
            $f[] = $this->ok('gdpr_trackers_without_consent', 'No third-party trackers found in the page source', ['consent_tools' => $cmp], 0.6);
        }

        // 3. Cookie policy (often linked from inside the consent banner, hence lower confidence with a CMP)
        $cookieLinks = $match($p['cookie_link']);
        if ($cookieLinks) {
            $f[] = $this->ok('gdpr_no_cookie_policy', 'Cookie policy link present', ['link' => $cookieLinks[0]['href']], 0.9);
        } elseif ($trackers || $cmp) {
            $f[] = $this->issue('gdpr_no_cookie_policy', Severity::Low, 'No cookie policy link', 'The site uses cookies or a consent tool, but no link to a cookie policy was found on the homepage.', 'Publish a cookie policy listing the cookies used and link it in the footer and in the banner.', [], $cmp ? 0.5 : 0.75, $url);
        } else {
            $f[] = $this->notApplicable('gdpr_no_cookie_policy', 'Cookie policy', 'No trackers or consent tool were detected.');
        }

        // 4. Forms collecting personal data without a privacy notice / consent
        $unprotected = 0;
        $personalForms = 0;
        foreach ($html->elements('//form') as $form) {
            $fields = strtolower(implode(' ', array_map(fn ($e) => $e->getAttribute('type').' '.$e->getAttribute('name'), $html->elements('.//input|.//textarea', $form))));
            if (! preg_match('/email|mail|tel|phone|telefono|nome|name|nombre/', $fields) || preg_match('/search|cerca|buscar|\bs\b/', $fields) && ! str_contains($fields, 'email')) {
                continue;
            }
            $personalForms++;
            $formText = mb_strtolower($form->textContent);
            if (! preg_match($p['form_notice'], $formText.' '.$fields)) {
                $unprotected++;
            }
        }
        if ($personalForms === 0) {
            $f[] = $this->notApplicable('gdpr_form_without_privacy_notice', 'Privacy notice in forms', 'No form collecting personal data on the homepage.');
        } else {
            $f[] = $unprotected
                ? $this->issue('gdpr_form_without_privacy_notice', Severity::Medium, 'Form without privacy notice', ':count form(s) collecting personal data show no privacy notice or consent checkbox.', 'Add a short privacy notice with a link to the privacy policy (and a consent checkbox for marketing) to every form.', ['forms' => $personalForms, 'without_notice' => $unprotected], 0.75, $url, null, ['count' => $unprotected])
                : $this->ok('gdpr_form_without_privacy_notice', 'Forms show a privacy notice', ['forms' => $personalForms], 0.75);
        }

        // 5. The privacy policy mentions the GDPR (one extra request, same site only)
        $f[] = $this->policyContent($context, $html, $privacyLinks, $p);

        return AnalyzerResult::completed($f, [
            'privacy_policy_link' => $privacyLinks[0]['href'] ?? null,
            'cookie_policy_link' => $cookieLinks[0]['href'] ?? null,
            'consent_tools' => $cmp,
            'banner_text' => $bannerText,
            'trackers' => $trackers,
            'tracking_cookies' => $cookies,
            'personal_data_forms' => $personalForms,
            'forms_without_notice' => $unprotected,
            'note' => 'passive check of the HTML served before consent; JavaScript is not executed, so banners injected later (e.g. via Tag Manager) may not be visible',
        ]);
    }

    /** @param array<string, string> $patterns name => regex */
    private function detect(string $source, array $patterns): array
    {
        return array_keys(array_filter($patterns, fn ($regex) => preg_match($regex, $source) === 1));
    }

    /** Names of tracking cookies set by the first homepage response. */
    private function trackingCookies(AnalysisContext $context, string $pattern): array
    {
        $page = $context->homepage()->page;
        $names = [];
        foreach ((array) ($page?->headerLines['set-cookie'] ?? []) as $line) {
            $name = trim(strtok((string) $line, '='));
            if ($name !== '' && preg_match($pattern, $name)) {
                $names[] = $name;
            }
        }

        return array_values(array_unique($names));
    }

    private function policyContent(AnalysisContext $context, HtmlDocument $html, array $privacyLinks, array $p): mixed
    {
        if (! $privacyLinks) {
            return $this->notApplicable('gdpr_privacy_policy_outdated', 'Privacy policy content', 'No privacy policy link found.');
        }
        $href = $html->absolute($privacyLinks[0]['href']);
        if ($href && preg_match($p['policy_providers'], $href)) {
            return $this->ok('gdpr_privacy_policy_outdated', 'Privacy policy generated by a specialised provider', ['link' => $href], 0.8);
        }
        if (! $href || ! $html->isSameSite($href)) {
            return $this->unavailable('gdpr_privacy_policy_outdated', 'Privacy policy content', 'The privacy policy is hosted on another site and was not downloaded.', ['link' => $href]);
        }
        $page = $context->fetch($href);
        $doc = $page->found() ? HtmlDocument::fromPage($page->page) : null;
        if (! $doc) {
            return $this->unavailable('gdpr_privacy_policy_outdated', 'Privacy policy content', 'The privacy policy page could not be downloaded.', ['link' => $href]);
        }

        return preg_match($p['gdpr_reference'], mb_strtolower($doc->text(60000)))
            ? $this->ok('gdpr_privacy_policy_outdated', 'Privacy policy refers to the GDPR', ['link' => $href], 0.8)
            : $this->issue('gdpr_privacy_policy_outdated', Severity::Low, 'Privacy policy without GDPR references', 'The privacy policy does not mention the GDPR (Regulation (EU) 2016/679): it may be outdated.', 'Update the privacy policy to the GDPR (data controller, purposes, legal basis, retention, rights of the data subject).', ['link' => $href], 0.7, $href);
    }
}
