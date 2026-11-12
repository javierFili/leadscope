<?php

namespace App\Modules\Assessments\Tests\Feature;

use App\Modules\Assessments\Application\Services\PoliteFetcher;
use App\Modules\Assessments\Domain\Exceptions\RequestBudgetExceededException;
use App\Modules\Assessments\Tests\AssessmentFixtures;
use App\Modules\Assessments\Tests\RunsAssessments;
use App\Modules\WebsiteAnalysis\Application\Security\SafeHttpFetcher;
use App\Modules\WebsiteAnalysis\Application\Security\UrlSafetyValidator;
use App\Modules\WebsiteAnalysis\Domain\Contracts\DnsResolver;
use App\Modules\WebsiteAnalysis\Domain\Exceptions\UnsafeUrlException;
use GuzzleHttp\Exception\ResponseTimeoutException;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * SSRF protection used by every analyzer (§7, §13.2). No test reaches an
 * internal system: DNS is simulated and HTTP is faked with stray requests blocked.
 */
class SsrfProtectionTest extends TestCase
{
    use AssessmentFixtures, RefreshDatabase, RunsAssessments;

    protected function setUp(): void
    {
        parent::setUp();
        config(['commercial_opportunity.auto_recalculate' => false]);
    }

    public static function forbidden(): array
    {
        return [
            'localhost' => ['http://localhost/'],
            'localhost subdomain' => ['http://admin.localhost/'],
            'loopback 127.0.0.1' => ['http://127.0.0.1/'],
            'loopback 127.1' => ['http://127.1/'],
            'decimal ip' => ['http://2130706433/'],
            'hex ip' => ['http://0x7f.0.0.1/'],
            'octal ip' => ['http://0177.0.0.1/'],
            'private 10/8' => ['http://10.0.0.8/'],
            'private 172.16/12' => ['http://172.20.1.1/'],
            'private 192.168/16' => ['https://192.168.0.1/'],
            'cgnat' => ['http://100.100.1.1/'],
            'unspecified' => ['http://0.0.0.0/'],
            'link-local v4' => ['http://169.254.10.10/'],
            'aws/gcp/azure metadata ip' => ['http://169.254.169.254/latest/meta-data/'],
            'gcp metadata host' => ['http://metadata.google.internal/computeMetadata/v1/'],
            'alibaba metadata ip' => ['http://100.100.100.200/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'ipv6 unspecified' => ['http://[::]/'],
            'ipv6 unique local' => ['http://[fc00::1]/'],
            'ipv6 link-local' => ['http://[fe80::1]/'],
            'ipv6 multicast' => ['http://[ff02::1]/'],
            'ipv4-mapped ipv6' => ['http://[::ffff:127.0.0.1]/'],
            'internal tld' => ['http://db.internal/'],
            'lan tld' => ['http://router.lan/'],
            'domain resolving to private' => ['http://intranet.example/'],
            'domain resolving to private v6' => ['http://v6.example/'],
            'mixed public and private answers' => ['http://mixed.example/'],
            'ftp' => ['ftp://www.example.org/'],
            'file' => ['file:///etc/passwd'],
            'gopher' => ['gopher://www.example.org:70/'],
            'dict' => ['dict://www.example.org:2628/'],
            'javascript' => ['javascript:alert(1)'],
            'internal port' => ['http://www.example.org:6379/'],
            'credentials' => ['http://user:pw@www.example.org/'],
            'malformed no host' => ['http:///path'],
            'malformed garbage' => ['ht!tp://%%%'],
            'no scheme' => ['www.example.org'],
        ];
    }

    #[DataProvider('forbidden')]
    public function test_forbidden_destinations_are_rejected(string $url): void
    {
        $this->fakeResolver(['intranet.example' => ['10.1.1.1'], 'v6.example' => ['fd12::1'], 'mixed.example' => ['93.184.216.34', '127.0.0.1']]);
        $this->expectException(UnsafeUrlException::class);
        app(UrlSafetyValidator::class)->validate($url);
    }

    public function test_redirect_to_private_ip_or_metadata_is_blocked_after_the_hop(): void
    {
        $this->fakeResolver();
        Http::fake(['www.example.org/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest/meta-data/iam'])]);
        try {
            app(SafeHttpFetcher::class)->fetch('https://www.example.org/start');
            $this->fail('Redirect to metadata endpoint was followed');
        } catch (UnsafeUrlException $e) {
            $this->assertTrue($e->isBlockedDestination());
        }
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '169.254'));
    }

    public function test_dns_rebinding_between_hops_is_detected(): void
    {
        // First resolution public, later resolution private (rebinding / changed DNS).
        $this->app->instance(DnsResolver::class, new class implements DnsResolver
        {
            private int $calls = 0;

            public function resolve(string $host): array
            {
                return ++$this->calls === 1 ? ['93.184.216.34'] : ['192.168.1.10'];
            }
        });
        Http::fake(['www.rebind.example/*' => Http::response('', 301, ['Location' => 'https://www.rebind.example/next'])]);
        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('private or reserved');
        app(SafeHttpFetcher::class)->fetch('https://www.rebind.example/');
    }

    public function test_assessment_of_site_resolving_to_private_network_fails_without_any_request(): void
    {
        $this->fakeResolver(['www.trattoria.example' => ['10.0.0.5']]);
        $this->fakeDnsRecords();
        $this->fakeTls();
        $this->fakeDnssec(true);
        $this->fakeReputation([]);
        Http::fake();

        $a = $this->runAssessment($this->company(), 'security');
        $this->assertSame('failed', $a->status->value);
        $this->assertStringContainsString('private or reserved', $a->error_message);
        $this->assertSame([], $this->tlsFake->targets); // no TLS connection either
        $this->assertSame(0, $a->runs->count());
        Http::assertNothingSent();
    }

    public function test_analyzer_resources_are_revalidated_and_blocked_redirects_are_reported(): void
    {
        $this->fakeResolver();
        $this->fakeDnsRecords($this->goodDns());
        $this->fakeTls();
        $this->fakeDnssec(true);
        $this->fakeReputation([]);
        Http::fake([
            'https://www.trattoria.example/.well-known/security.txt' => Http::response('', 302, ['Location' => 'http://127.0.0.1:8080/admin']),
            'http://www.trattoria.example*' => Http::response('', 301, ['Location' => 'https://www.trattoria.example/']),
            'https://www.trattoria.example*' => Http::response(self::goodHtml(), 200, self::secureHeaders()),
        ]);
        $a = $this->runAssessment($this->company(), 'security');
        $this->assertStatus($a, 'exposure_security_txt', 'not_available');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '127.0.0.1'));
    }

    public function test_response_size_and_content_type_are_limited(): void
    {
        $this->fakeResolver();
        Http::fake(['www.example.org/*' => Http::response(str_repeat('a', 300_000), 200, ['Content-Type' => 'application/octet-stream'])]);
        $page = app(SafeHttpFetcher::class)->fetch('https://www.example.org/big', 5, 100_000);
        $this->assertTrue($page->truncated);
        $this->assertSame(100_000, strlen($page->body));

        $resource = app(PoliteFetcher::class)->fetch('https://www.example.org/bin', ['text/html'], 100_000, 'text/html');
        $this->assertSame('', $resource->body); // unexpected content type: body discarded
    }

    public function test_transfer_aborted_after_an_error_status_keeps_status_and_headers(): void
    {
        // Real case (Madrid run): a slow 1 MB "503" page hit the timeout after the headers had arrived;
        // Laravel reports that as a RequestException, which used to fail whole analyzers.
        $this->fakeResolver();
        Http::fake(['www.example.org/*' => fn ($request) => throw new ResponseTimeoutException(
            'cURL error 28: Operation timed out',
            $request->toPsrRequest(),
            new Response(503, ['Content-Type' => 'text/html', 'X-Frame-Options' => 'DENY']),
        )]);

        $page = app(SafeHttpFetcher::class)->fetch('https://www.example.org/');
        $this->assertSame(503, $page->status);
        $this->assertSame('DENY', $page->headers['x-frame-options']);
        $this->assertSame('', $page->body);
        $this->assertTrue($page->truncated);
    }

    public function test_per_domain_rate_limit(): void
    {
        $this->fakeResolver();
        config(['assessments.http.per_domain_per_minute' => 2]);
        Http::fake(['www.example.org/*' => Http::response('<html></html>', 200, ['Content-Type' => 'text/html'])]);
        $fetcher = app(PoliteFetcher::class);
        $fetcher->fetch('https://www.example.org/1', ['text/html'], 1000, 'text/html');
        $fetcher->fetch('https://www.example.org/2', ['text/html'], 1000, 'text/html');
        $this->expectException(RequestBudgetExceededException::class);
        $fetcher->fetch('https://www.example.org/3', ['text/html'], 1000, 'text/html');
    }
}
