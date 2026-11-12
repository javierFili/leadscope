<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Application\Support\HtmlDocument;
use App\Modules\Assessments\Domain\Exceptions\RequestBudgetExceededException;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\WebsiteAnalysis\Domain\DTOs\ValidatedUrl;
use App\Modules\WebsiteAnalysis\Domain\Exceptions\UnsafeUrlException;
use Closure;

/**
 * Everything an analyzer may use during one assessment execution. Fetches are
 * memoized (each URL is requested once per execution) and limited by a
 * request budget, so the analyzed site receives only a handful of normal requests.
 */
class AnalysisContext
{
    private int $requests = 0;

    /** @var array<string, WebResource> */
    private array $resources = [];

    /** @var array<string, mixed> */
    private array $memo = [];

    /**
     * @param  array{id: int, name: string, category: ?string, phone: ?string, email: ?string, city: ?string}  $company
     */
    public function __construct(
        public readonly string $assessmentUuid,
        public readonly string $type,
        public readonly array $company,
        public readonly ValidatedUrl $target,
        private readonly PoliteFetcher $fetcher,
        private readonly int $requestBudget = 15,
    ) {}

    public function host(): string
    {
        return $this->target->host;
    }

    /** Domain without a leading "www." (DNS/e-mail checks). */
    public function domain(): string
    {
        return preg_replace('/^www\./', '', $this->target->host);
    }

    public function origin(string $scheme = 'https'): string
    {
        return $scheme.'://'.$this->target->host;
    }

    public function targetUrl(): string
    {
        return $this->target->url;
    }

    public function requestsMade(): int
    {
        return $this->requests;
    }

    /** @param list<string> $allowedTypes */
    public function fetch(string $url, array $allowedTypes = ['text/html', 'application/xhtml'], int $maxBytes = 1_500_000, string $accept = 'text/html,application/xhtml+xml'): WebResource
    {
        if (isset($this->resources[$url])) {
            return $this->resources[$url];
        }
        if ($this->requests >= $this->requestBudget) {
            return $this->resources[$url] = new WebResource(null, __('Request budget for this assessment reached (:limit requests).', ['limit' => $this->requestBudget]));
        }
        $this->requests++;

        try {
            return $this->resources[$url] = new WebResource($this->fetcher->fetch($url, $allowedTypes, $maxBytes, $accept));
        } catch (RequestBudgetExceededException $e) {
            return $this->resources[$url] = new WebResource(null, $e->getMessage());
        } catch (UnsafeUrlException $e) {
            // SSRF guard (forbidden destination) or unreachable host
            return $this->resources[$url] = new WebResource(null, $e->getMessage(), $e->isBlockedDestination());
        } catch (BusinessRuleException $e) {
            return $this->resources[$url] = new WebResource(null, $e->getMessage());
        }
    }

    public function homepage(): WebResource
    {
        return $this->fetch($this->target->url);
    }

    /** Parsed homepage HTML (null when it could not be fetched or is not HTML). */
    public function homepageHtml(): ?HtmlDocument
    {
        return $this->remember('homepage_html', function () {
            $home = $this->homepage();

            // Only a real 2xx HTML body is analyzed: an error page (503, 403...) or an empty/discarded body is not the homepage.
            return $home->found() && $home->page->body !== '' ? HtmlDocument::fromPage($home->page) : null;
        });
    }

    /** Why homepageHtml() is null: fetch error, HTTP error status, or a non-HTML/empty body. */
    public function homepageHtmlError(): string
    {
        $home = $this->homepage();
        if (! $home->ok()) {
            return (string) $home->error;
        }

        return $home->found() ? 'not HTML' : __('HTTP status :status', ['status' => $home->page->status]);
    }

    /** Plain-text resource at the site root (robots.txt, security.txt...). */
    public function fetchText(string $path, int $maxBytes = 200_000): WebResource
    {
        $base = $this->homepage()->page?->finalUrl ?? $this->target->url;
        $p = parse_url($base);
        $origin = ($p['scheme'] ?? 'https').'://'.($p['host'] ?? $this->target->host);

        return $this->fetch($origin.$path, ['text/plain', 'text/xml', 'application/xml', 'text/html'], $maxBytes, 'text/plain,application/xml,text/xml;q=0.9,*/*;q=0.1');
    }

    public function remember(string $key, Closure $callback): mixed
    {
        if (! array_key_exists($key, $this->memo)) {
            $this->memo[$key] = $callback();
        }

        return $this->memo[$key];
    }
}
