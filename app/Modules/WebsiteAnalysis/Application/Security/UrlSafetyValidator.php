<?php

namespace App\Modules\WebsiteAnalysis\Application\Security;

use App\Modules\WebsiteAnalysis\Domain\Contracts\DnsResolver;
use App\Modules\WebsiteAnalysis\Domain\DTOs\ValidatedUrl;
use App\Modules\WebsiteAnalysis\Domain\Exceptions\UnsafeUrlException;

/**
 * SSRF protection for any URL coming from users or providers:
 * http/https only, standard ports only, no credentials, no localhost/internal
 * names, every resolved IP must be public (no private/reserved/link-local/
 * loopback/CGNAT/multicast, IPv4 or IPv6, incl. IPv4-mapped IPv6).
 */
class UrlSafetyValidator
{
    private const ALLOWED_PORTS = [80, 443];

    private const BLOCKED_HOST_SUFFIXES = ['localhost', '.local', '.internal', '.localdomain', '.home.arpa', '.lan', '.corp'];

    public function __construct(private readonly DnsResolver $dns) {}

    public function validate(string $url): ValidatedUrl
    {
        $url = trim($url);
        if (strlen($url) > 2048) {
            throw new UnsafeUrlException('URL too long');
        }
        $parts = parse_url($url);
        if (! $parts || empty($parts['host']) || empty($parts['scheme'])) {
            throw new UnsafeUrlException('malformed URL');
        }
        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw new UnsafeUrlException('only http and https are allowed');
        }
        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeUrlException('credentials in URL are not allowed');
        }
        $port = (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80));
        if (! in_array($port, self::ALLOWED_PORTS, true)) {
            throw new UnsafeUrlException('port :port is not allowed', ['port' => $port]);
        }

        $host = strtolower(rtrim(trim($parts['host'], '[]'), '.'));
        foreach (self::BLOCKED_HOST_SUFFIXES as $suffix) {
            if ($host === ltrim($suffix, '.') || str_ends_with($host, $suffix)) {
                throw new UnsafeUrlException('internal host names are not allowed');
            }
        }

        if (filter_var($host, FILTER_VALIDATE_IP)) {
            $ips = [$host];
        } else {
            if (! str_contains($host, '.') || ! preg_match('/^[a-z0-9.-]+$/', $host)) {
                throw new UnsafeUrlException('invalid host name');
            }
            // Numeric/hex/octal IPv4 spellings (0x7f.1, 0177.0.0.1, 127.1) that are not canonical
            // dotted quads are resolved by libc to IPs: reject them instead of trusting DNS.
            if (preg_match('/^(0x[0-9a-f]+|[0-9]+)(\.(0x[0-9a-f]+|[0-9]+))*$/', $host)) {
                throw new UnsafeUrlException('invalid host name');
            }
            $ips = $this->dns->resolve($host);
            if ($ips === []) {
                throw new UnsafeUrlException('the domain does not resolve');
            }
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw new UnsafeUrlException('the host resolves to a private or reserved address');
            }
        }

        return new ValidatedUrl($url, $scheme, $host, $port, $ips);
    }

    public function isPublicIp(string $ip): bool
    {
        // IPv4-mapped IPv6 (::ffff:10.0.0.1) → check the embedded IPv4.
        if (preg_match('/^::ffff:(\d+\.\d+\.\d+\.\d+)$/i', $ip, $m)) {
            $ip = $m[1];
        }
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
            return false;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $long = ip2long($ip);
            $blocked = [
                ['100.64.0.0', 10],  // CGNAT
                ['192.0.0.0', 24],   // IETF protocol assignments
                ['198.18.0.0', 15],  // benchmarking
                ['224.0.0.0', 4],    // multicast
                ['0.0.0.0', 8],
            ];
            foreach ($blocked as [$net, $bits]) {
                $mask = -1 << (32 - $bits);
                if (($long & $mask) === (ip2long($net) & $mask)) {
                    return false;
                }
            }

            return true;
        }
        $lower = strtolower($ip);

        return ! (str_starts_with($lower, 'fc') || str_starts_with($lower, 'fd') || str_starts_with($lower, 'fe8')
            || str_starts_with($lower, 'fe9') || str_starts_with($lower, 'fea') || str_starts_with($lower, 'feb')
            || str_starts_with($lower, 'ff') || $lower === '::1' || $lower === '::');
    }
}
