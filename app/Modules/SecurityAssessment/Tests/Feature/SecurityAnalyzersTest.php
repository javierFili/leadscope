<?php

namespace App\Modules\SecurityAssessment\Tests\Feature;

use App\Modules\Assessments\Tests\AssessmentFixtures;
use App\Modules\Assessments\Tests\RunsAssessments;
use App\Modules\SecurityAssessment\Domain\DTOs\DnsAnswer;
use App\Modules\SecurityAssessment\Domain\DTOs\TlsProbe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** One scenario per required case of §13.1 (all network access is simulated). */
class SecurityAnalyzersTest extends TestCase
{
    use AssessmentFixtures, RefreshDatabase, RunsAssessments;

    protected function setUp(): void
    {
        parent::setUp();
        config(['technical_assessment.auto_after_website_analysis' => false, 'commercial_opportunity.auto_recalculate' => false]);
        $this->fakeSecureNetwork();
    }

    private function fakeSite(?string $html = null, ?array $headers = null, mixed $http = null): void
    {
        Http::fake([
            'http://www.trattoria.example*' => $http ?? Http::response('', 301, ['Location' => 'https://www.trattoria.example/']),
            'https://www.trattoria.example/.well-known/security.txt' => Http::response("Contact: mailto:sec@trattoria.example\nExpires: 2030-01-01T00:00:00Z", 200, ['Content-Type' => 'text/plain']),
            'https://www.trattoria.example*' => Http::response($html ?? self::goodHtml(), 200, $headers ?? self::secureHeaders()),
        ]);
    }

    public function test_well_configured_site_has_high_score_and_no_detected_problems(): void
    {
        $this->fakeSite();
        $a = $this->runAssessment($this->company(), 'security');

        $this->assertSame('completed', $a->status->value);
        $this->assertSame([], $a->findings->where('status.value', 'detected')->where('severity.value', '!=', 'info')->pluck('code')->values()->all());
        $this->assertGreaterThanOrEqual(95, $a->score);
        $this->assertEquals(100, $a->coverage);
        $this->assertSame(7, $a->runs->count());
        $this->assertStatus($a, 'tls_cert_expired', 'not_detected');
        $this->assertStatus($a, 'tls_http_not_redirected', 'not_detected');
        $this->assertStatus($a, 'dns_spf_missing', 'not_detected');
        $this->assertStatus($a, 'dns_dmarc_missing', 'not_detected');
        $this->assertStatus($a, 'dns_dnssec', 'not_detected');
        $this->assertStatus($a, 'reputation_listed', 'not_detected');
        $this->assertSame('1.0', $a->scoring_version);
        $this->assertSame(1, $a->score_profile_version);
        $this->assertNotNull($a->expires_at);
        // The TLS handshake goes to the SSRF-validated public IP only.
        $this->assertSame([['93.184.216.34']], $this->tlsFake->targets);
    }

    public function test_expired_and_mismatched_certificate(): void
    {
        $probe = self::validProbe('other.example', -3);
        $this->fakeTls(new TlsProbe(true, false, 'certificate verify failed', 'TLSv1.2', 'ECDHE-RSA-AES128-GCM-SHA256', 128, $probe->certificate, 1));
        $this->fakeSite();
        $a = $this->runAssessment($this->company(), 'security');

        $this->assertDetected($a, 'tls_cert_expired', 'critical');
        $this->assertDetected($a, 'tls_cert_hostname_mismatch', 'high');
        $this->assertSame(-3, $this->byCode($a)['tls_cert_expired']->evidence['days_left']);
        $this->assertLessThan(100, $a->score_breakdown[0]['value']);
    }

    public function test_certificate_expiring_soon_and_legacy_protocols(): void
    {
        $this->fakeTls(self::validProbe(daysLeft: 10), ['tlsv1.0' => true, 'tlsv1.1' => true]);
        $this->fakeSite();
        $a = $this->runAssessment($this->company(), 'security');

        $this->assertDetected($a, 'tls_cert_expiring_soon', 'medium');
        $this->assertDetected($a, 'tls_legacy_protocols', 'medium');
        $this->assertStatus($a, 'tls_cert_expired', 'not_detected');
    }

    public function test_http_only_site_without_https(): void
    {
        $this->fakeTls(TlsProbe::failed('Connection refused'));
        Http::fake([
            'https://www.trattoria.example*' => fn () => throw new ConnectionException('cURL error 7: Failed to connect'),
            'http://www.trattoria.example*' => Http::response(self::goodHtml(), 200, ['Content-Type' => 'text/html', 'Set-Cookie' => 'PHPSESSID=abc; path=/']),
        ]);
        $a = $this->runAssessment($this->company(['website' => 'http://www.trattoria.example']), 'security');

        $this->assertDetected($a, 'tls_no_https', 'high');
        $this->assertDetected($a, 'cookie_sent_over_http', 'high');
        $this->assertStatus($a, 'hdr_hsts_missing', 'not_applicable');
        $this->assertNotContains('tls_cert_expired', $a->findings->pluck('code')); // nothing invented without a certificate
    }

    public function test_http_not_redirected_to_https(): void
    {
        $this->fakeSite(http: Http::response(self::goodHtml(), 200, ['Content-Type' => 'text/html']));
        $a = $this->runAssessment($this->company(), 'security');
        $this->assertDetected($a, 'tls_http_not_redirected', 'medium');
    }

    public function test_missing_headers_and_permissive_csp(): void
    {
        $this->fakeSite(headers: ['Content-Type' => 'text/html']);
        $a = $this->runAssessment($this->company(), 'security');
        foreach (['hdr_hsts_missing', 'hdr_csp_missing', 'hdr_xcto_missing', 'hdr_frame_protection_missing'] as $code) {
            $this->assertDetected($a, $code, 'low');
        }
        $this->assertDetected($a, 'hdr_referrer_policy_missing', 'info');
        // A missing header is never critical by itself.
        $this->assertSame(0, $a->findings->where('category', 'http_headers')->whereIn('severity.value', ['critical', 'high'])->count());
    }

    public function test_permissive_csp_is_not_equivalent_to_a_strict_policy(): void
    {
        $this->fakeSite(headers: self::secureHeaders(['Content-Security-Policy' => "default-src * 'unsafe-inline' 'unsafe-eval'"]));
        $b = $this->runAssessment($this->company(), 'security');
        $this->assertDetected($b, 'hdr_csp_permissive');
        $this->assertStatus($b, 'hdr_csp_missing', 'not_detected');
        $this->assertStringContainsString('unsafe-eval', implode(' ', $this->byCode($b)['hdr_csp_permissive']->evidence['weaknesses']));
    }

    public function test_cookie_flags_distinguish_session_cookies(): void
    {
        $this->fakeSite(headers: self::secureHeaders(['Set-Cookie' => ['PHPSESSID=secret-value; path=/', '_ga=GA1.2.3; path=/; expires=Wed, 01 Jan 2031 00:00:00 GMT']]));
        $a = $this->runAssessment($this->company(), 'security');

        $this->assertDetected($a, 'cookie_no_secure', 'medium');
        $this->assertDetected($a, 'cookie_no_httponly', 'medium');
        $this->assertDetected($a, 'cookie_no_samesite', 'low');
        $this->assertDetected($a, 'cookie_flags_nonsensitive', 'info');
        $this->assertSame('PHPSESSID', $this->byCode($a)['cookie_no_secure']->affected);
        // Cookie values are never stored.
        $this->assertStringNotContainsString('secret-value', json_encode($a->findings->pluck('evidence')).json_encode($a->runs->pluck('data')));
    }

    public function test_spf_and_dmarc_absent_or_weak_and_dkim_inconclusive(): void
    {
        $this->fakeDnsRecords([
            'A trattoria.example' => DnsAnswer::found([['ip' => '93.184.216.34']]),
            'MX trattoria.example' => DnsAnswer::found([['target' => 'mx.trattoria.example', 'pri' => 10]]),
            'TXT trattoria.example' => DnsAnswer::found([['txt' => 'google-site-verification=x']]),
        ]);
        $this->fakeSite();
        $a = $this->runAssessment($this->company(), 'security');
        $this->assertDetected($a, 'dns_spf_missing', 'medium');
        $this->assertDetected($a, 'dns_dmarc_missing', 'medium');
        $this->assertStatus($a, 'dns_dkim', 'not_available'); // never "missing"
        $this->assertDetected($a, 'dns_caa_missing', 'info');

        $this->fakeDnsRecords(['TXT trattoria.example' => DnsAnswer::found([['txt' => 'v=spf1 +all']]), 'TXT _dmarc.trattoria.example' => DnsAnswer::found([['txt' => 'v=DMARC1; p=none']])] + $this->goodDns());
        $b = $this->runAssessment($this->company(), 'security');
        $this->assertDetected($b, 'dns_spf_permissive', 'medium');
        $this->assertDetected($b, 'dns_dmarc_policy_none', 'low');
        $this->assertStringContainsString('not evidence of compromise', $this->byCode($b)['dns_spf_permissive']->description);
    }

    public function test_null_mx_domain_without_spf_is_low_severity(): void
    {
        // RFC 7505 null MX: the domain explicitly accepts no mail.
        $this->fakeDnsRecords(['A trattoria.example' => DnsAnswer::found([['ip' => '93.184.216.34']]), 'MX trattoria.example' => DnsAnswer::found([['target' => '', 'pri' => 0]])]);
        $this->fakeSite();
        $a = $this->runAssessment($this->company(), 'security');
        $this->assertDetected($a, 'dns_spf_missing', 'low');
        $this->assertTrue($a->runs->firstWhere('analyzer', 'dns_email')->data['null_mx']);
    }

    public function test_dns_query_failure_is_not_a_missing_record(): void
    {
        $this->fakeDnsRecords(['TXT trattoria.example' => DnsAnswer::error('SERVFAIL'), 'TXT _dmarc.trattoria.example' => DnsAnswer::error('SERVFAIL')] + $this->goodDns());
        $this->fakeSite();
        $a = $this->runAssessment($this->company(), 'security');
        $this->assertStatus($a, 'dns_spf_missing', 'not_available');
        $this->assertStatus($a, 'dns_dmarc_missing', 'not_available');
    }

    public function test_dnssec_available_not_available_and_not_configured(): void
    {
        $this->fakeSite();
        $this->fakeDnssec(false);
        $this->assertDetected($this->runAssessment($this->company(), 'security'), 'dns_dnssec', 'low');

        $this->fakeDnssec(null);
        $this->assertStatus($this->runAssessment($this->company(), 'security'), 'dns_dnssec', 'not_available');

        $this->fakeDnssec(true, configured: false);
        $this->assertStatus($this->runAssessment($this->company(), 'security'), 'dns_dnssec', 'not_configured');
    }

    public function test_mixed_content_and_exposed_technical_information(): void
    {
        $this->fakeSite(self::poorHtml(), self::secureHeaders(['Server' => 'Apache/2.2.15 (CentOS)', 'X-Powered-By' => 'PHP/7.4.3']));
        $a = $this->runAssessment($this->company(), 'security');

        $this->assertDetected($a, 'mixed_active_content', 'high');
        $this->assertDetected($a, 'mixed_passive_content', 'low');
        $this->assertDetected($a, 'mixed_form_insecure_action', 'medium');
        $this->assertDetected($a, 'thirdparty_no_sri', 'low');
        $this->assertDetected($a, 'exposure_version_headers', 'low');
        $this->assertDetected($a, 'exposure_generator_version', 'low');
        $this->assertDetected($a, 'exposure_error_messages', 'medium');
        // Outdated claims only for exposed versions matching a sourced rule (PHP 7.4 < 8.2, Apache 2.2, jQuery 1.12).
        $outdated = $a->findings->where('code', 'exposure_outdated_version')->where('status.value', 'detected');
        $this->assertEqualsCanonicalizing(['PHP', 'Apache', 'jQuery'], $outdated->pluck('affected')->all());
        $this->assertSame('https://www.php.net/supported-versions.php', $outdated->firstWhere('affected', 'PHP')->reference);
        // WordPress 6.1 has a version but no rule: it is NOT called outdated.
        $this->assertNull($outdated->firstWhere('affected', 'WordPress'));
    }

    public function test_reputation_provider_not_configured_listed_and_failing(): void
    {
        $this->fakeSite();
        $this->fakeReputation(null);
        $a = $this->runAssessment($this->company(), 'security');
        $this->assertStatus($a, 'reputation_listed', 'not_configured');
        $this->assertSame('not_configured', $a->runs->firstWhere('analyzer', 'reputation')->status->value);
        $this->assertSame('completed', $a->status->value);
        $this->assertLessThan(100, $a->coverage); // not configured reduces coverage, never the score

        $this->fakeReputation(['MALWARE']);
        $this->assertDetected($this->runAssessment($this->company(), 'security'), 'reputation_listed', 'critical');

        $this->fakeReputation('error');
        $c = $this->runAssessment($this->company(), 'security');
        $this->assertSame('partially_completed', $c->status->value);
        $this->assertSame('error', $c->runs->firstWhere('analyzer', 'reputation')->status->value);
    }

    public function test_timeout_and_connection_errors_do_not_invent_findings(): void
    {
        $this->fakeTls(TlsProbe::failed('Connection timed out'));
        Http::fake(['*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out')]);
        $a = $this->runAssessment($this->company(), 'security');

        // Site unreachable: HTTP-based analyzers are not available, DNS still runs (a DNS failure would not stop TLS either).
        $this->assertSame('error', $a->runs->firstWhere('analyzer', 'tls')->status->value);
        $this->assertSame('not_available', $a->runs->firstWhere('analyzer', 'http_headers')->status->value);
        $this->assertSame('completed', $a->runs->firstWhere('analyzer', 'dns_email')->status->value);
        $this->assertSame('partially_completed', $a->status->value);
        $this->assertSame(0, $a->findings->where('category', 'http_headers')->where('status.value', 'detected')->count());
    }
}
