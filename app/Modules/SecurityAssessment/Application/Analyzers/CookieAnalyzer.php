<?php

namespace App\Modules\SecurityAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;

/**
 * Attributes of the cookies set by the homepage response. Cookie VALUES are
 * never stored. Session/authentication cookies are judged strictly; analytics
 * and other functional cookies only produce informational findings.
 */
class CookieAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'cookies';

    protected const CATEGORY = 'cookies';

    protected const VERSION = '1.0';

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $home = $context->homepage();
        if (! $home->ok()) {
            return AnalyzerResult::notAvailable(__('The homepage could not be fetched: :error', ['error' => (string) $home->error]));
        }
        $page = $home->page;
        $https = $page->isHttps();
        $cookies = array_map(fn ($line) => $this->parse($line), $page->headerLines['set-cookie'] ?? []);
        $cookies = array_values(array_filter($cookies));
        if (! $cookies) {
            return AnalyzerResult::completed([$this->notApplicable('cookies_none', 'Cookies', 'The homepage response does not set cookies.')], ['cookies' => []]);
        }

        $findings = [];
        $minor = [];
        foreach ($cookies as $c) {
            $name = $c['name'];
            $ev = ['cookie' => $name, 'secure' => $c['secure'], 'httponly' => $c['httponly'], 'samesite' => $c['samesite'], 'lifetime_days' => $c['lifetime_days'], 'sensitive' => $c['sensitive']];
            if (! $c['sensitive']) {
                if (! $c['secure'] || ! $c['samesite']) {
                    $minor[] = $name;
                }

                continue;
            }
            if (! $https) {
                $findings[] = $this->issue('cookie_sent_over_http', Severity::High, 'Session cookie sent over plain HTTP', 'The session-like cookie ":name" is set on a page served over HTTP and can be intercepted.',
                    'Serve the site over HTTPS only and mark the cookie Secure.', $ev, 0.9, $name, null, ['name' => $name]);
            } elseif (! $c['secure']) {
                $findings[] = $this->issue('cookie_no_secure', Severity::Medium, 'Session cookie without Secure flag', 'The session-like cookie ":name" lacks the Secure attribute and could be sent over unencrypted connections.',
                    'Add the Secure attribute to session and authentication cookies.', $ev, 0.9, $name, null, ['name' => $name]);
            } else {
                $findings[] = $this->ok('cookie_no_secure', 'Session cookie marked Secure', $ev, 0.9, $name);
            }
            $findings[] = $c['httponly']
                ? $this->ok('cookie_no_httponly', 'Session cookie marked HttpOnly', $ev, 0.9, $name)
                : $this->issue('cookie_no_httponly', Severity::Medium, 'Session cookie without HttpOnly flag', 'The session-like cookie ":name" is readable from JavaScript, increasing the impact of XSS.',
                    'Add the HttpOnly attribute to session and authentication cookies.', $ev, 0.9, $name, null, ['name' => $name]);
            $findings[] = $c['samesite']
                ? $this->ok('cookie_no_samesite', 'SameSite attribute set', $ev, 0.9, $name)
                : $this->issue('cookie_no_samesite', Severity::Low, 'Session cookie without SameSite', 'The session-like cookie ":name" has no SameSite attribute (browsers apply Lax by default, older ones none).',
                    'Set SameSite=Lax (or Strict) explicitly.', $ev, 0.9, $name, null, ['name' => $name]);
            if ($c['lifetime_days'] !== null && $c['lifetime_days'] > 365) {
                $findings[] = $this->issue('cookie_long_lived_session', Severity::Low, 'Very long-lived session cookie', 'The session-like cookie ":name" lives :days days.',
                    'Limit session cookie lifetime and rotate identifiers.', $ev, 0.8, $name, null, ['name' => $name, 'days' => $c['lifetime_days']]);
            }
        }
        if ($minor) {
            $findings[] = $this->issue('cookie_flags_nonsensitive', Severity::Info, 'Functional cookies without Secure/SameSite', 'Non-session cookies without some attributes: :names.',
                'Review cookie attributes in the CMS/analytics configuration.', ['cookies' => array_slice($minor, 0, 15)], 0.7, null, null, ['names' => implode(', ', array_slice($minor, 0, 8))]);
        }

        return AnalyzerResult::completed($findings, ['https' => $https, 'cookies' => array_map(fn ($c) => array_diff_key($c, ['value' => 1]), $cookies)]);
    }

    /** @return array{name: string, secure: bool, httponly: bool, samesite: ?string, lifetime_days: ?int, sensitive: bool}|null */
    private function parse(string $line): ?array
    {
        $parts = array_map('trim', explode(';', $line));
        $first = array_shift($parts);
        if (! $first || ! str_contains($first, '=')) {
            return null;
        }
        $name = trim(explode('=', $first, 2)[0]);
        $attrs = [];
        foreach ($parts as $p) {
            [$k, $v] = array_pad(explode('=', $p, 2), 2, null);
            $attrs[strtolower(trim($k))] = $v === null ? true : trim($v);
        }
        $lifetime = null;
        if (isset($attrs['max-age']) && is_numeric($attrs['max-age'])) {
            $lifetime = (int) floor(((int) $attrs['max-age']) / 86400);
        } elseif (isset($attrs['expires']) && is_string($attrs['expires']) && ($t = strtotime($attrs['expires']))) {
            $lifetime = (int) floor(($t - time()) / 86400);
        }
        $pattern = (string) config('security_assessment.cookies.sensitive_pattern');
        $nonSensitive = (string) config('security_assessment.cookies.non_sensitive_pattern');

        return [
            'name' => mb_substr($name, 0, 80),
            'secure' => isset($attrs['secure']),
            'httponly' => isset($attrs['httponly']),
            'samesite' => isset($attrs['samesite']) && is_string($attrs['samesite']) ? ucfirst(strtolower($attrs['samesite'])) : null,
            'lifetime_days' => $lifetime,
            'sensitive' => (bool) preg_match($pattern, $name) && ! preg_match($nonSensitive, $name),
        ];
    }
}
