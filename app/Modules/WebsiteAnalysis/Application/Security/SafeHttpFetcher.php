<?php

namespace App\Modules\WebsiteAnalysis\Application\Security;

use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use App\Modules\WebsiteAnalysis\Domain\Exceptions\UnsafeUrlException;
use GuzzleHttp\Exception\TransferException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Fetches ONE public HTML page (the homepage) safely:
 *  - URL validated before the request and after EVERY redirect (manual redirects)
 *  - DNS pinning with CURLOPT_RESOLVE to the validated IPs (anti DNS-rebinding)
 *  - hard timeouts, max body size, max redirects, GET only, no cookies
 * It never follows links, downloads assets or executes content.
 */
class SafeHttpFetcher
{
    public const MAX_BYTES = 1_500_000;

    public const MAX_REDIRECTS = 4;

    private const TOO_LARGE = 'response exceeds the size limit';

    public function __construct(private readonly UrlSafetyValidator $validator) {}

    /**
     * @param  int  $maxBytes  hard limit for the body (aborted while downloading, never above MAX_BYTES)
     * @param  string  $accept  Accept header (assessments also read robots.txt, sitemap.xml, security.txt)
     */
    public function fetch(string $url, int $timeout = 12, int $maxBytes = self::MAX_BYTES, string $accept = 'text/html,application/xhtml+xml'): FetchedPage
    {
        $maxBytes = max(1024, min($maxBytes, self::MAX_BYTES));
        $redirects = [];
        $redirectStatuses = [];
        $current = $url;

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            $target = $this->validator->validate($current);
            $resolve = array_map(fn ($ip) => "{$target->host}:{$target->port}:".(str_contains($ip, ':') ? "[$ip]" : $ip), $target->ips);

            try {
                // Guzzle 8 only accepts allow-listed cURL options: DNS pinning stays a cURL option,
                // protocol and size limits use the equivalent Guzzle request options.
                $response = Http::withOptions([
                    'allow_redirects' => false,
                    'protocols' => ['http', 'https'],
                    'curl' => [CURLOPT_RESOLVE => $resolve],
                    'on_headers' => function ($r) use ($maxBytes) {
                        if ((int) $r->getHeaderLine('Content-Length') > $maxBytes + 65536) {
                            throw new RuntimeException(self::TOO_LARGE);
                        }
                    },
                    // Abort bodies without Content-Length as soon as they exceed the limit.
                    'progress' => function ($downloadTotal, $downloaded) use ($maxBytes) {
                        if ($downloaded > $maxBytes + 65536) {
                            throw new RuntimeException(self::TOO_LARGE);
                        }
                    },
                    'stream' => false,
                ])->timeout($timeout)->connectTimeout(6)
                    ->withHeaders(['Accept' => $accept, 'User-Agent' => 'BusinessLeadsIntelligence-Analyzer/1.0'])
                    ->get($target->url);
            } catch (RequestException $e) {
                // The transfer was aborted (timeout or size limit) AFTER the headers arrived with a 4xx/5xx
                // status: Laravel then reports it as a RequestException. Status and headers are real;
                // the partial body is discarded and the page is flagged as truncated.
                return $this->page($url, $target->url, $e->response, '', true, $redirects, $redirectStatuses);
            } catch (ConnectionException|TransferException $e) {
                $reason = str_contains($e->getMessage(), self::TOO_LARGE) ? 'response too large' : (str_contains($e->getMessage(), 'timed out') ? 'timeout' : 'connection error');
                throw new UnsafeUrlException('the website could not be reached (:reason)', ['reason' => __($reason)]);
            }

            if (in_array($response->status(), [301, 302, 303, 307, 308], true)) {
                $location = (string) $response->header('Location');
                if ($location === '') {
                    throw new UnsafeUrlException('redirect without location');
                }
                $redirects[] = $current;
                $redirectStatuses[] = $response->status();
                $current = $this->absolute($location, $target->url);

                continue;
            }

            $body = (string) $response->body();
            $truncated = strlen($body) > $maxBytes;

            return $this->page($url, $target->url, $response, $truncated ? substr($body, 0, $maxBytes) : $body, $truncated, $redirects, $redirectStatuses);
        }

        throw new UnsafeUrlException('too many redirects');
    }

    /**
     * @param  list<string>  $redirects
     * @param  list<int>  $redirectStatuses
     */
    private function page(string $requested, string $final, Response $response, string $body, bool $truncated, array $redirects, array $redirectStatuses): FetchedPage
    {
        $lines = array_change_key_case(array_map(fn ($v) => array_values(array_map('strval', (array) $v)), $response->headers()));

        return new FetchedPage(
            requestedUrl: $requested,
            finalUrl: $final,
            status: $response->status(),
            headers: array_map(fn ($v) => implode(', ', $v), $lines),
            body: $body,
            redirects: $redirects,
            truncated: $truncated,
            headerLines: $lines,
            redirectStatuses: $redirectStatuses,
        );
    }

    private function absolute(string $location, string $base): string
    {
        if (preg_match('#^https?://#i', $location)) {
            return $location;
        }
        $p = parse_url($base);
        $origin = $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
        if (str_starts_with($location, '//')) {
            return $p['scheme'].':'.$location;
        }
        if (str_starts_with($location, '/')) {
            return $origin.$location;
        }
        $dir = rtrim(dirname($p['path'] ?? '/'), '/');

        return $origin.$dir.'/'.$location;
    }
}
