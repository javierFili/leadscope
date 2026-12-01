<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\Core\Application\Services\ProcessTracker;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Support\CorrelationContext;
use App\Modules\Leads\Application\Services\PeopleService;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Application\Security\SafeHttpFetcher;
use App\Modules\WebsiteAnalysis\Jobs\DiscoverPublishedPeopleJob;
use Throwable;

/**
 * Reads at most two team/about pages of the company's own website (no login, SSRF-safe fetcher) and stores the people
 * published there as origin "published_official" with the page URL. Runs as a queued, tracked job.
 */
class PeopleDiscoveryService
{
    public function __construct(
        private readonly SafeHttpFetcher $fetcher,
        private readonly PublishedPeopleExtractor $extractor,
        private readonly PeopleService $people,
        private readonly ProcessTracker $tracker,
        private readonly CorrelationContext $correlation,
    ) {}

    public function request(Company $company): TrackedProcess
    {
        if (! $company->website) {
            throw new BusinessRuleException('The company has no website.', 'no_website');
        }
        $process = $this->tracker->start('WebsiteAnalysis', 'people_discovery', 'People published on the website of “:name”', 'company', $company->id, $company->id, labelParams: ['name' => $company->name]);
        $job = new DiscoverPublishedPeopleJob($company->id);
        $job->processId = $process->id;
        $job->correlationId = $this->correlation->get();
        dispatch($job->onQueue('analysis'));

        return $process;
    }

    /** @return array{pages: list<string>, added: int} */
    public function run(Company $company, ?TrackedProcess $process = null): array
    {
        $this->tracker->running($process);
        $home = $this->fetcher->fetch((string) $company->website, 10);
        $pages = $this->candidatePages($home->body, $home->finalUrl);
        $added = 0;
        $read = [];
        foreach (array_slice($pages, 0, (int) config('contact_intelligence.team_pages.max_pages', 2)) as $url) {
            try {
                $page = $this->fetcher->fetch($url, 10);
            } catch (Throwable) {
                continue;
            }
            $read[] = $page->finalUrl;
            foreach ($this->extractor->extract($page) as $p) {
                $before = $company->people()->count();
                $this->people->create($company, $p + ['origin' => 'published_official', 'source' => 'website', 'source_reference' => $page->finalUrl]);
                $added += $company->people()->count() > $before ? 1 : 0;
            }
        }
        $this->tracker->complete($process, ':count people found on :pages page(s)', ['count' => $added, 'pages' => count($read)]);

        return ['pages' => $read, 'added' => $added];
    }

    /** @return list<string> same-site links that look like team/about pages */
    private function candidatePages(string $html, string $base): array
    {
        $host = parse_url($base, PHP_URL_HOST);
        preg_match_all('/<a\s[^>]*href=["\']([^"\'#]+)["\'][^>]*>(.*?)<\/a>/is', $html, $m, PREG_SET_ORDER);
        $pattern = (string) config('contact_intelligence.team_pages.link_pattern');
        $urls = [];
        foreach ($m as [, $href, $label]) {
            if (! preg_match($pattern, $href.' '.strip_tags($label))) {
                continue;
            }
            $url = str_starts_with($href, 'http') ? $href : rtrim(preg_replace('#^(https?://[^/]+).*$#', '$1', $base) ?? $base, '/').'/'.ltrim($href, '/');
            if (parse_url($url, PHP_URL_HOST) === $host) {
                $urls[$url] = true;
            }
        }

        return array_keys($urls);
    }
}
