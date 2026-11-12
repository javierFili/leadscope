<?php

namespace App\Modules\TechnicalAssessment\Application\Analyzers;

use App\Modules\Assessments\Application\Services\AnalysisContext;
use App\Modules\Assessments\Application\Support\BaseAnalyzer;
use App\Modules\Assessments\Application\Support\HtmlDocument;
use App\Modules\Assessments\Domain\DTOs\AnalyzerResult;
use App\Modules\Assessments\Domain\Enums\Severity;
use DOMDocument;

/**
 * Technical SEO of the homepage, robots.txt, sitemap and a LIMITED number of
 * internal links. This is technical SEO, not search ranking: no claim is made
 * about indexing in Google without evidence from Google itself.
 */
class SeoAnalyzer extends BaseAnalyzer
{
    protected const KEY = 'seo';

    protected const CATEGORY = 'seo';

    protected const VERSION = '1.0';

    public function analyze(AnalysisContext $context): AnalyzerResult
    {
        $home = $context->homepage();
        if (! $home->ok()) {
            return AnalyzerResult::notAvailable(__('The homepage could not be fetched: :error', ['error' => (string) $home->error]));
        }
        $page = $home->page;
        $url = $page->finalUrl;
        $f = [];
        $data = ['url' => $url, 'status' => $page->status, 'redirects' => count($page->redirects)];

        if ($page->status >= 400) {
            $f[] = $this->issue('seo_http_error', Severity::High, 'Homepage returns an HTTP error', 'The homepage answers with HTTP :status.', 'Fix the server error so the page can be visited and indexed.', ['status' => $page->status], 1.0, $url, null, ['status' => $page->status]);

            return AnalyzerResult::completed($f, $data);
        }
        $f[] = $this->ok('seo_http_error', 'Homepage answers successfully', ['status' => $page->status]);
        $f[] = count($page->redirects) > 2
            ? $this->issue('seo_redirect_chain', Severity::Low, 'Long redirect chain', 'Reaching the homepage takes :count redirects.', 'Link directly to the final URL and reduce redirects to one.', ['chain' => array_merge($page->redirects, [$url])], 1.0, $url, null, ['count' => count($page->redirects)])
            : $this->ok('seo_redirect_chain', 'Short redirect chain', ['redirects' => count($page->redirects)]);

        $html = $context->homepageHtml();
        if (! $html) {
            return AnalyzerResult::completed($f, $data + ['html' => false]);
        }

        // Title & description
        $title = $html->string('//title');
        $desc = $html->meta('description');
        $data += ['title' => mb_substr($title, 0, 120), 'title_length' => mb_strlen($title), 'meta_description_length' => $desc ? mb_strlen($desc) : 0];
        if ($title === '') {
            $f[] = $this->issue('seo_title_missing', Severity::High, 'Missing page title', 'The homepage has no <title>.', 'Add a descriptive title with business name, activity and city (50–60 characters).', [], 1.0, $url);
        } else {
            $f[] = $this->ok('seo_title_missing', 'Page title present', ['title' => mb_substr($title, 0, 120)]);
            $len = mb_strlen($title);
            $f[] = ($len < 15 || $len > 65)
                ? $this->issue('seo_title_length', Severity::Low, 'Title length not optimal', 'The title has :length characters (recommended 15–65).', 'Rewrite the title to 50–60 characters including activity and location.', ['title' => mb_substr($title, 0, 120), 'length' => $len], 1.0, $url, null, ['length' => $len])
                : $this->ok('seo_title_length', 'Title length adequate', ['length' => $len]);
        }
        if (! $desc) {
            $f[] = $this->issue('seo_meta_description_missing', Severity::Medium, 'Missing meta description', 'The homepage has no meta description, so search engines build the snippet themselves.', 'Write a unique 140–160 character description with location and offer.', [], 1.0, $url);
        } else {
            $len = mb_strlen($desc);
            $f[] = ($len < 50 || $len > 170)
                ? $this->issue('seo_meta_description_missing', Severity::Low, 'Meta description length not optimal', 'The meta description has :length characters (recommended 50–170).', 'Rewrite it to about 150 characters.', ['length' => $len], 1.0, $url, null, ['length' => $len])
                : $this->ok('seo_meta_description_missing', 'Meta description present', ['length' => $len]);
        }

        // Headings
        $h1 = $html->count('//h1');
        $data['h1_count'] = $h1;
        $f[] = match (true) {
            $h1 === 0 => $this->issue('seo_h1_missing', Severity::Medium, 'No H1 heading', 'The homepage has no <h1> describing its main topic.', 'Add one H1 with the business name and main activity.', ['h1_count' => 0], 1.0, $url),
            $h1 > 1 => $this->issue('seo_h1_missing', Severity::Low, 'Several H1 headings', 'The homepage has :count <h1> elements.', 'Keep a single H1 and use H2/H3 for sections.', ['h1_count' => $h1], 1.0, $url, null, ['count' => $h1]),
            default => $this->ok('seo_h1_missing', 'One H1 heading', ['h1_count' => 1]),
        };
        $skips = $this->headingSkips($html);
        $f[] = $skips
            ? $this->issue('seo_heading_hierarchy', Severity::Low, 'Heading levels skipped', 'The heading structure skips levels (:skips).', 'Use headings in order (H1 → H2 → H3) to describe the page structure.', ['skips' => $skips], 1.0, $url, null, ['skips' => implode(', ', array_slice($skips, 0, 5))])
            : $this->ok('seo_heading_hierarchy', 'Heading hierarchy consistent');

        // Indexability directives (page level only; actual indexing is not verifiable here)
        $robotsMeta = strtolower((string) $html->meta('robots'));
        $xRobots = strtolower($page->headers['x-robots-tag'] ?? '');
        $noindex = str_contains($robotsMeta, 'noindex') || str_contains($xRobots, 'noindex');
        $f[] = $noindex
            ? $this->issue('seo_noindex', Severity::Critical, 'Homepage asks search engines not to index it', 'A "noindex" directive is present (meta robots or X-Robots-Tag).', 'Remove noindex from public pages.', ['meta_robots' => $robotsMeta ?: null, 'x_robots_tag' => $xRobots ?: null], 1.0, $url)
            : $this->ok('seo_noindex', 'No noindex directive', ['meta_robots' => $robotsMeta ?: null]);

        // Canonical
        $canonical = $html->string("//link[translate(@rel,'CANONICAL','canonical')='canonical']/@href");
        $data['canonical'] = $canonical ?: null;
        if ($canonical === '') {
            $f[] = $this->issue('seo_canonical_missing', Severity::Low, 'No canonical URL', 'The homepage does not declare a canonical URL.', 'Add <link rel="canonical"> with the preferred URL.', [], 1.0, $url);
        } else {
            $abs = $html->absolute($canonical) ?? $canonical;
            $f[] = $html->isSameSite($abs)
                ? $this->ok('seo_canonical_missing', 'Canonical URL declared', ['canonical' => $abs])
                : $this->issue('seo_canonical_missing', Severity::Medium, 'Canonical points to another site', 'The canonical URL (:canonical) points to a different domain.', 'Point the canonical to this site\'s own URL.', ['canonical' => $abs], 1.0, $url, null, ['canonical' => mb_substr($abs, 0, 120)]);
        }

        // Open Graph
        $og = ['og:title' => $html->property('og:title'), 'og:description' => $html->property('og:description'), 'og:image' => $html->property('og:image')];
        $missingOg = array_keys(array_filter($og, fn ($v) => ! $v));
        $f[] = $missingOg
            ? $this->issue('seo_open_graph_missing', Severity::Low, 'Incomplete Open Graph tags', 'Missing :tags, so shared links show poor previews on social networks and messaging apps.', 'Add og:title, og:description and og:image.', ['missing' => $missingOg], 1.0, $url, null, ['tags' => implode(', ', $missingOg)])
            : $this->ok('seo_open_graph_missing', 'Open Graph tags present');

        // Images without alt
        $images = $html->count('//img');
        $noAlt = $html->count('//img[not(@alt)]');
        $data += ['images' => $images, 'images_without_alt' => $noAlt];
        $f[] = $noAlt > 0
            ? $this->issue('seo_images_without_alt', $noAlt >= 5 ? Severity::Medium : Severity::Low, 'Images without alt text', ':count of :total images have no alt attribute.', 'Describe every meaningful image with an alt text.', ['without_alt' => $noAlt, 'images' => $images], 1.0, $url, null, ['count' => $noAlt, 'total' => $images])
            : ($images ? $this->ok('seo_images_without_alt', 'All images have alt text', ['images' => $images]) : $this->notApplicable('seo_images_without_alt', 'Image alt text', 'No images on the homepage.'));

        // Structured data
        $types = $html->schemaTypes();
        $data['schema_types'] = $types;
        $f[] = $types
            ? $this->ok('seo_structured_data_missing', 'Structured data present', ['types' => $types])
            : $this->issue('seo_structured_data_missing', Severity::Low, 'No structured data', 'No Schema.org structured data (JSON-LD or microdata) was found.', 'Add Schema.org JSON-LD describing the business.', [], 1.0, $url);
        $local = (array) config('technical_assessment.local_business_categories', []);
        if (in_array($context->company['category'], $local, true) || $context->company['category'] === null) {
            $localTypes = (array) config('technical_assessment.local_business_schema_types', []);
            $hasLocal = collect($types)->contains(fn ($t) => in_array($t, $localTypes, true));
            $f[] = $hasLocal
                ? $this->ok('seo_local_business_schema_missing', 'LocalBusiness structured data present', ['types' => $types])
                : $this->issue('seo_local_business_schema_missing', Severity::Medium, 'No LocalBusiness structured data', 'The site does not describe the business (address, opening hours, phone) with LocalBusiness structured data, which helps local search.',
                    'Add Schema.org LocalBusiness (e.g. Restaurant) JSON-LD with name, address, phone, hours and geo coordinates.', ['types' => $types], $context->company['category'] ? 1.0 : 0.7, $url);
        }

        // robots.txt & sitemap
        $robots = $context->fetchText('/robots.txt', 100_000);
        $sitemaps = [];
        if ($robots->found()) {
            $txt = $robots->page->body;
            preg_match_all('/^\s*Sitemap:\s*(\S+)/mi', $txt, $sm);
            $sitemaps = array_slice($sm[1] ?? [], 0, 3);
            $blocksAll = $this->blocksEverything($txt);
            $data['robots_txt'] = ['found' => true, 'sitemaps' => $sitemaps, 'blocks_all' => $blocksAll];
            $f[] = $this->ok('seo_robots_txt_missing', 'robots.txt present', ['url' => $robots->page->finalUrl]);
            $f[] = $blocksAll
                ? $this->issue('seo_robots_blocks_all', Severity::High, 'robots.txt blocks the whole site', 'robots.txt contains "Disallow: /" for all user agents.', 'Allow crawling of public pages in robots.txt.', ['robots_excerpt' => mb_substr($txt, 0, 300)], 1.0, $robots->page->finalUrl)
                : $this->ok('seo_robots_blocks_all', 'robots.txt does not block the whole site');
        } elseif ($robots->notFound()) {
            $data['robots_txt'] = ['found' => false];
            $f[] = $this->issue('seo_robots_txt_missing', Severity::Low, 'No robots.txt', 'The site has no robots.txt (HTTP :status).', 'Publish a robots.txt that references the sitemap.', ['status' => $robots->page->status], 1.0, $url, null, ['status' => $robots->page->status]);
        } else {
            $f[] = $this->unavailable('seo_robots_txt_missing', 'robots.txt', 'robots.txt could not be checked: :error', [], ['error' => (string) ($robots->error ?? 'HTTP '.$robots->page?->status)]);
        }

        $sitemapUrl = $sitemaps[0] ?? null;
        $sitemap = $sitemapUrl && $html->isSameSite($sitemapUrl)
            ? $context->fetch($sitemapUrl, ['application/xml', 'text/xml', 'text/plain', 'application/x-gzip'], 500_000, 'application/xml,text/xml')
            : $context->fetchText('/sitemap.xml', 500_000);
        if ($sitemap->found()) {
            $count = $this->sitemapEntries($sitemap->page->body);
            $data['sitemap'] = ['url' => $sitemap->page->finalUrl, 'entries' => $count];
            $f[] = $count === null
                ? $this->issue('seo_sitemap_missing', Severity::Low, 'Sitemap is not valid XML', 'The sitemap at :url could not be parsed as a sitemap.', 'Publish a valid XML sitemap (urlset or sitemapindex).', ['url' => $sitemap->page->finalUrl], 1.0, $sitemap->page->finalUrl, null, ['url' => $sitemap->page->finalUrl])
                : $this->ok('seo_sitemap_missing', 'XML sitemap present', ['url' => $sitemap->page->finalUrl, 'entries' => $count]);
        } elseif ($sitemap->notFound()) {
            $data['sitemap'] = ['found' => false];
            $f[] = $this->issue('seo_sitemap_missing', Severity::Low, 'No XML sitemap', 'No sitemap was found (robots.txt reference or /sitemap.xml).', 'Generate an XML sitemap and reference it in robots.txt.', [], 1.0, $url);
        } else {
            $f[] = $this->unavailable('seo_sitemap_missing', 'XML sitemap', 'The sitemap could not be checked: :error', [], ['error' => (string) ($sitemap->error ?? 'HTTP '.$sitemap->page?->status)]);
        }

        // Limited broken-link check (same-site links only, small budget)
        $max = (int) config('technical_assessment.seo.max_link_checks', 4);
        $links = collect($html->links())->pluck('href')->filter(fn ($h) => preg_match('#^https?://#i', $h) && $html->isSameSite($h))
            ->map(fn ($h) => preg_replace('/#.*$/', '', $h))->reject(fn ($h) => rtrim($h, '/') === rtrim($url, '/'))->unique()->take($max)->values();
        $broken = [];
        $checked = 0;
        foreach ($links as $link) {
            $r = $context->fetch($link, ['text/html', 'application/xhtml'], 300_000);
            if ($r->ok()) {
                $checked++;
                if ($r->page->status >= 400) {
                    $broken[] = ['url' => $link, 'status' => $r->page->status];
                }
            }
        }
        $data['links_checked'] = $checked;
        if ($checked === 0) {
            $f[] = $this->unavailable('seo_broken_links', 'Broken internal links', 'No internal link could be checked.');
        } else {
            $f[] = $broken
                ? $this->issue('seo_broken_links', Severity::Medium, 'Broken internal links', ':count of :checked internal links checked return an error.', 'Fix or remove links that lead to error pages.', ['broken' => $broken, 'checked' => $checked], 1.0, $url, null, ['count' => count($broken), 'checked' => $checked])
                : $this->ok('seo_broken_links', 'No broken links among those checked', ['checked' => $checked], 0.8);
        }

        return AnalyzerResult::completed($f, $data);
    }

    /** @return list<string> e.g. ["h1→h3"] */
    private function headingSkips(HtmlDocument $html): array
    {
        $levels = array_map(fn ($n) => (int) substr($n->nodeName, 1), $html->elements('//h1|//h2|//h3|//h4|//h5|//h6'));
        $skips = [];
        $prev = 0;
        foreach ($levels as $l) {
            if ($prev > 0 && $l > $prev + 1) {
                $skips[] = "h{$prev}→h{$l}";
            }
            $prev = $l;
        }

        return array_values(array_unique($skips));
    }

    private function blocksEverything(string $robots): bool
    {
        $groupAll = false;
        foreach (preg_split('/\r?\n/', $robots) as $line) {
            $line = trim(preg_replace('/#.*/', '', $line));
            if (preg_match('/^user-agent:\s*(.+)$/i', $line, $m)) {
                $groupAll = trim($m[1]) === '*';
            } elseif ($groupAll && preg_match('/^disallow:\s*\/\s*$/i', $line)) {
                return true;
            }
        }

        return false;
    }

    /** Number of <url>/<sitemap> entries, or null when the body is not a sitemap (XXE-safe parsing). */
    private function sitemapEntries(string $xml): ?int
    {
        if (! str_contains($xml, '<urlset') && ! str_contains($xml, '<sitemapindex')) {
            return null;
        }
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $ok = $dom->loadXML($xml, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (! $ok) {
            return null;
        }

        return $dom->getElementsByTagName('url')->length + $dom->getElementsByTagName('sitemap')->length;
    }
}
