<?php

namespace App\Modules\WebsiteAnalysis\Domain\DTOs;

final class FetchedPage
{
    /**
     * @param  array<string, string>  $headers  lower-cased response headers
     * @param  list<string>  $redirects  every URL visited before the final one
     * @param  array<string, list<string>>  $headerLines  lower-cased headers keeping every value (e.g. one per Set-Cookie)
     * @param  list<int>  $redirectStatuses  HTTP status of each redirect hop (same order as $redirects)
     */
    public function __construct(
        public readonly string $requestedUrl,
        public readonly string $finalUrl,
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
        public readonly array $redirects,
        public readonly bool $truncated,
        public readonly array $headerLines = [],
        public readonly array $redirectStatuses = [],
    ) {}

    public function isHttps(): bool
    {
        return str_starts_with(strtolower($this->finalUrl), 'https://');
    }

    public function contentType(): string
    {
        return strtolower(trim(explode(';', $this->headers['content-type'] ?? '')[0]));
    }
}
