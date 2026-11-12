<?php

namespace App\Modules\WebsiteAnalysis\Tests\Unit;

use App\Modules\WebsiteAnalysis\Application\Security\UrlSafetyValidator;
use App\Modules\WebsiteAnalysis\Domain\Contracts\DnsResolver;
use App\Modules\WebsiteAnalysis\Domain\Exceptions\UnsafeUrlException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class UrlSafetyValidatorTest extends TestCase
{
    private function validator(array $dns = []): UrlSafetyValidator
    {
        return new UrlSafetyValidator(new class($dns) implements DnsResolver
        {
            public function __construct(private array $dns) {}

            public function resolve(string $host): array
            {
                return $this->dns[$host] ?? [];
            }
        });
    }

    public static function unsafe(): array
    {
        return [
            'ftp scheme' => ['ftp://example.org'],
            'file scheme' => ['file:///etc/passwd'],
            'javascript' => ['javascript:alert(1)'],
            'localhost' => ['http://localhost/admin'],
            'loopback ip' => ['http://127.0.0.1/'],
            'private 10/8' => ['http://10.1.2.3/'],
            'private 192.168' => ['https://192.168.1.1/'],
            'metadata service' => ['http://169.254.169.254/latest/meta-data'],
            'cgnat' => ['http://100.64.0.10/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'ipv6 unique local' => ['http://[fd00::1]/'],
            'ipv4 mapped ipv6' => ['http://[::ffff:10.0.0.1]/'],
            'non standard port' => ['http://example.org:8080/'],
            'credentials' => ['http://user:pass@example.org/'],
            'internal tld' => ['http://intranet.local/'],
            'unresolvable' => ['http://does-not-resolve.example/'],
            'rebinding to private' => ['http://evil.example/'],
            'mixed public and private' => ['http://mixed.example/'],
            'malformed' => ['http:///nohost'],
        ];
    }

    #[DataProvider('unsafe')]
    public function test_rejects_unsafe_urls(string $url): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->validator(['evil.example' => ['10.0.0.5'], 'mixed.example' => ['93.184.216.34', '192.168.0.10']])->validate($url);
    }

    public function test_accepts_public_http_and_https(): void
    {
        $v = $this->validator(['www.example.org' => ['93.184.216.34', '2606:2800:220:1:248:1893:25c8:1946']]);
        $ok = $v->validate('https://www.example.org/menu?x=1');
        $this->assertSame('www.example.org', $ok->host);
        $this->assertSame(443, $ok->port);
        $this->assertCount(2, $ok->ips);
        $this->assertSame(80, $v->validate('http://www.example.org')->port);
    }
}
