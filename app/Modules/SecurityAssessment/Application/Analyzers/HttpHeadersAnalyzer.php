<?php

namespace App\Modules\SecurityAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\SecurityAssessment\Application\Support\CspPolicy;

/**
 * Presence AND value of the HTTP security headers on the homepage response.
 * A missing header is never "critical" by itself: severity depends on context
 * (e.g. frame protection matters more on pages with forms or password fields).
 */
class HttpHeadersAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'http_headers';

    protected const CATEGORY = 'http_headers';

    protected const VERSION = '1.0';

    private const HSTS_MIN_SECONDS = 15552000; // 180 days

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $home = $context->homepage();
        if (! $home->ok()) {
            return AnalyzerResult::notAvailable(__('The homepage could not be fetched: :error', ['error' => (string) $home->error]));
        }
        $page = $home->page;
        $h = $page->headers;
        $html = $context->homepageHtml();
        $hasPassword = $html && $html->count("//input[translate(@type,'PASSWORD','password')='password']") > 0;
        $hasForms = $html && $html->count('//form') > 0;
        $url = $page->finalUrl;
        $findings = [];

        // Strict-Transport-Security
        if (! $page->isHttps()) {
            $findings[] = $this->notApplicable('hdr_hsts_missing', 'Strict-Transport-Security', 'HSTS only applies to sites served over HTTPS.');
        } elseif (! isset($h['strict-transport-security'])) {
            $findings[] = $this->issue('hdr_hsts_missing', Severity::Low, 'Missing HSTS header', 'The HTTPS site does not send Strict-Transport-Security, so browsers may still try plain HTTP first.',
                'Send "Strict-Transport-Security: max-age=31536000; includeSubDomains" once the whole site works over HTTPS.', ['header' => null], 1.0, $url);
        } else {
            preg_match('/max-age\s*=\s*"?(\d+)/i', $h['strict-transport-security'], $m);
            $maxAge = isset($m[1]) ? (int) $m[1] : 0;
            $findings[] = $maxAge < self::HSTS_MIN_SECONDS
                ? $this->issue('hdr_hsts_weak', Severity::Low, 'HSTS max-age too short', 'HSTS max-age is :seconds seconds; at least 15552000 (180 days) is recommended.',
                    'Increase max-age to one year (31536000).', ['header' => $h['strict-transport-security']], 1.0, $url, null, ['seconds' => $maxAge])
                : $this->ok('hdr_hsts_weak', 'HSTS configured', ['header' => $h['strict-transport-security']]);
            $findings[] = $this->ok('hdr_hsts_missing', 'HSTS header present', ['header' => $h['strict-transport-security']]);
        }

        // Content-Security-Policy (value matters: a permissive policy is not equivalent to a strict one)
        $csp = $h['content-security-policy'] ?? null;
        if ($csp === null) {
            $reportOnly = isset($h['content-security-policy-report-only']);
            $findings[] = $this->issue('hdr_csp_missing', Severity::Low, $reportOnly ? 'CSP only in report-only mode' : 'Missing Content-Security-Policy',
                $reportOnly ? 'A Content-Security-Policy-Report-Only header is sent but no enforced policy, so nothing is blocked.' : 'No Content-Security-Policy header is sent; the browser has no extra protection against injected scripts.',
                'Define a Content-Security-Policy, starting in report-only mode, and enforce it once violations are fixed.',
                ['report_only' => $reportOnly ? mb_substr($h['content-security-policy-report-only'], 0, 300) : null], 1.0, $url);
        } else {
            $weak = (new CspPolicy($csp))->weaknesses();
            $findings[] = $this->ok('hdr_csp_missing', 'Content-Security-Policy present', ['header' => mb_substr($csp, 0, 300)]);
            $findings[] = $weak
                ? $this->issue('hdr_csp_permissive', Severity::Low, 'Permissive Content-Security-Policy', 'The policy is present but allows: :weaknesses.',
                    'Remove \'unsafe-inline\'/\'unsafe-eval\' and wildcard sources from script-src; use nonces or hashes.', ['header' => mb_substr($csp, 0, 300), 'weaknesses' => $weak], 1.0, $url, null, ['weaknesses' => implode('; ', $weak)])
                : $this->ok('hdr_csp_permissive', 'Content-Security-Policy restricts scripts', ['header' => mb_substr($csp, 0, 300)]);
        }

        // X-Content-Type-Options
        $xcto = strtolower(trim($h['x-content-type-options'] ?? ''));
        $findings[] = $xcto === 'nosniff'
            ? $this->ok('hdr_xcto_missing', 'X-Content-Type-Options: nosniff', ['header' => $xcto])
            : $this->issue('hdr_xcto_missing', Severity::Low, $xcto === '' ? 'Missing X-Content-Type-Options' : 'Invalid X-Content-Type-Options value',
                'Without "X-Content-Type-Options: nosniff" browsers may guess (sniff) content types of responses.', 'Send "X-Content-Type-Options: nosniff" on every response.', ['header' => $xcto ?: null], 1.0, $url);

        // Frame protection: X-Frame-Options or CSP frame-ancestors
        $xfo = strtoupper(trim($h['x-frame-options'] ?? ''));
        $frameAncestors = $csp !== null && (new CspPolicy($csp))->has('frame-ancestors');
        if (in_array($xfo, ['DENY', 'SAMEORIGIN'], true) || $frameAncestors) {
            $findings[] = $this->ok('hdr_frame_protection_missing', 'Clickjacking protection present', ['x_frame_options' => $xfo ?: null, 'csp_frame_ancestors' => $frameAncestors]);
        } else {
            $sev = $hasPassword ? Severity::Medium : Severity::Low;
            $findings[] = $this->issue('hdr_frame_protection_missing', $sev, 'Missing clickjacking protection',
                $hasPassword ? 'The page has a password field and can be embedded in frames by any site (no X-Frame-Options / frame-ancestors).' : 'The page can be embedded in frames by any site (no X-Frame-Options / CSP frame-ancestors).',
                'Send "X-Frame-Options: SAMEORIGIN" or a CSP "frame-ancestors \'self\'" directive.', ['x_frame_options' => $xfo ?: null, 'forms' => $hasForms, 'password_field' => $hasPassword], 1.0, $url);
        }

        // Referrer-Policy
        $ref = strtolower(trim($h['referrer-policy'] ?? ''));
        if ($ref === '') {
            $findings[] = $this->issue('hdr_referrer_policy_missing', Severity::Info, 'Missing Referrer-Policy', 'No Referrer-Policy is set; modern browsers default to strict-origin-when-cross-origin.',
                'Set "Referrer-Policy: strict-origin-when-cross-origin" explicitly.', ['header' => null], 1.0, $url);
        } elseif (in_array($ref, ['unsafe-url', 'no-referrer-when-downgrade'], true)) {
            $findings[] = $this->issue('hdr_referrer_policy_missing', Severity::Low, 'Weak Referrer-Policy', 'Referrer-Policy ":value" sends full URLs to other sites.',
                'Use "strict-origin-when-cross-origin" or stricter.', ['header' => $ref], 1.0, $url, null, ['value' => $ref]);
        } else {
            $findings[] = $this->ok('hdr_referrer_policy_missing', 'Referrer-Policy configured', ['header' => $ref]);
        }

        // Permissions-Policy
        $findings[] = isset($h['permissions-policy'])
            ? $this->ok('hdr_permissions_policy_missing', 'Permissions-Policy present', ['header' => mb_substr($h['permissions-policy'], 0, 300)])
            : $this->issue('hdr_permissions_policy_missing', Severity::Info, 'Missing Permissions-Policy', 'No Permissions-Policy limits browser features (camera, geolocation...) for embedded content.',
                'Add a Permissions-Policy disabling the features the site does not use.', ['header' => null], 1.0, $url);

        $observed = array_intersect_key($h, array_flip(['strict-transport-security', 'content-security-policy', 'content-security-policy-report-only', 'x-content-type-options', 'x-frame-options', 'referrer-policy', 'permissions-policy']));

        return AnalyzerResult::completed($findings, ['url' => $url, 'headers' => array_map(fn ($v) => mb_substr($v, 0, 300), $observed)]);
    }
}
