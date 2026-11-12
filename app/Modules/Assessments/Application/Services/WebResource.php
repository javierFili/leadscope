<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;

/** Result of fetching one public resource: the page, or why it is not available. */
final class WebResource
{
    public function __construct(
        public readonly ?FetchedPage $page,
        public readonly ?string $error = null,
        public readonly bool $blocked = false,
    ) {}

    public function ok(): bool
    {
        return $this->page !== null;
    }

    /** The resource exists (2xx). 404/410 mean "not found", other errors are inconclusive. */
    public function found(): bool
    {
        return $this->page !== null && $this->page->status >= 200 && $this->page->status < 300;
    }

    public function notFound(): bool
    {
        return $this->page !== null && in_array($this->page->status, [404, 410], true);
    }
}
