<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Domain\Exceptions\RequestBudgetExceededException;
use App\Modules\WebsiteAnalysis\Application\Security\SafeHttpFetcher;
use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Passive, rate-limited access to public resources of an analyzed site.
 * Reuses the SSRF-safe fetcher of WebsiteAnalysis (URL + DNS validation at every
 * hop, DNS pinning, size and time limits) and adds a per-domain rate limit and
 * a content-type allow list (bodies of unexpected types are discarded).
 */
class PoliteFetcher
{
    public function __construct(private readonly SafeHttpFetcher $fetcher) {}

    /**
     * @param  list<string>  $allowedTypes  content-type prefixes whose body is kept (e.g. "text/html")
     *
     * @throws RequestBudgetExceededException when the per-domain rate limit is reached
     */
    public function fetch(string $url, array $allowedTypes, int $maxBytes, string $accept): FetchedPage
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $key = 'assessment-domain:'.$host;
        $perMinute = (int) config('assessments.http.per_domain_per_minute', 20);
        if (RateLimiter::tooManyAttempts($key, $perMinute)) {
            throw new RequestBudgetExceededException(__('Request limit per domain reached (:limit/min).', ['limit' => $perMinute]));
        }
        RateLimiter::hit($key, 60);

        $page = $this->fetcher->fetch($url, (int) config('assessments.http.timeout', 10), $maxBytes, $accept);
        $type = $page->contentType();
        $allowed = $type === '' || collect($allowedTypes)->contains(fn ($t) => str_starts_with($type, $t));

        return $allowed ? $page : new FetchedPage($page->requestedUrl, $page->finalUrl, $page->status, $page->headers, '', $page->redirects, false, $page->headerLines, $page->redirectStatuses);
    }
}
