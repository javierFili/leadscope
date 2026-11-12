<?php

use App\Modules\SecurityAssessment\Application\Analyzers\CookieAnalyzer;
use App\Modules\SecurityAssessment\Application\Analyzers\DnsSecurityAnalyzer;
use App\Modules\SecurityAssessment\Application\Analyzers\HttpHeadersAnalyzer;
use App\Modules\SecurityAssessment\Application\Analyzers\MixedContentAnalyzer;
use App\Modules\SecurityAssessment\Application\Analyzers\ReputationAnalyzer;
use App\Modules\SecurityAssessment\Application\Analyzers\TechnologyExposureAnalyzer;
use App\Modules\SecurityAssessment\Application\Analyzers\TlsAnalyzer;

/*
|--------------------------------------------------------------------------
| Security Assessment (passive, non-intrusive). NOT a penetration test.
|--------------------------------------------------------------------------
| Add an analyzer: implement AnalyzerInterface and append the class below.
| Category weights: config/scoring.php → profiles.security (editable in Settings).
*/

return [
    'analyzers' => [
        TlsAnalyzer::class,
        HttpHeadersAnalyzer::class,
        CookieAnalyzer::class,
        DnsSecurityAnalyzer::class,
        TechnologyExposureAnalyzer::class,
        MixedContentAnalyzer::class,
        ReputationAnalyzer::class,
    ],

    'categories' => [
        'tls' => 'HTTPS & TLS',
        'http_headers' => 'HTTP security headers',
        'cookies' => 'Cookies',
        'dns_email' => 'DNS & e-mail security',
        'exposure' => 'Information exposure',
        'mixed_content' => 'Mixed content & third parties',
        'reputation' => 'Reputation',
    ],

    // Days a result is considered current (re-runs within this window can be skipped by "Run all").
    'validity_days' => (int) env('SECURITY_ASSESSMENT_VALIDITY_DAYS', 30),

    'tls' => [
        'expiry_warning_days' => 21,
        // One normal handshake each for TLS 1.0 and 1.1 (no cipher enumeration). Set false to skip.
        'probe_legacy_protocols' => (bool) env('SECURITY_TLS_PROBE_LEGACY', true),
    ],

    'dns' => [
        // Only well-known selectors are queried; not finding one is INCONCLUSIVE.
        'dkim_selectors' => ['default', 'google', 'selector1', 'selector2', 'k1', 'mail', 'dkim', 's1', 's2', 'smtp'],
    ],

    'cookies' => [
        'sensitive_pattern' => '/sess|sid$|^sid|auth|token|login|jwt|remember|PHPSESSID|JSESSIONID|ASP\.NET_SessionId|laravel_session|wordpress_logged_in|wp-settings|connect\.sid|csrf|xsrf/i',
        'non_sensitive_pattern' => '/^(_ga|_gid|_gat|_fbp|_gcl|__utm|_hj|cookielawinfo|cookieconsent|cmplz|pll_language|lang)/i',
    ],

    // Public CDNs whose versioned assets should use Subresource Integrity.
    'sri_cdn_pattern' => '#//(cdnjs\.cloudflare\.com|cdn\.jsdelivr\.net|unpkg\.com|code\.jquery\.com|stackpath\.bootstrapcdn\.com|maxcdn\.bootstrapcdn\.com|ajax\.googleapis\.com|use\.fontawesome\.com)/#i',
];
