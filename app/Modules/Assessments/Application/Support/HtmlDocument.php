<?php

namespace App\Modules\Assessments\Application\Support;

use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMNodeList;
use DOMXPath;

/**
 * Read-only view over untrusted HTML: parsed without network access
 * (LIBXML_NONET), never rendered or executed. Helpers return short,
 * sanitized strings only.
 */
final class HtmlDocument
{
    private function __construct(
        public readonly DOMDocument $dom,
        public readonly DOMXPath $xpath,
        public readonly string $url,
        public readonly int $bytes,
    ) {}

    public static function fromPage(FetchedPage $page): ?self
    {
        $type = $page->contentType();
        if (($type !== '' && ! str_contains($type, 'html')) || trim($page->body) === '') {
            return null;
        }

        return self::fromString($page->body, $page->finalUrl);
    }

    public static function fromString(string $html, string $url): self
    {
        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return new self($dom, new DOMXPath($dom), $url, strlen($html));
    }

    public function query(string $expression, ?DOMNode $context = null): DOMNodeList
    {
        $result = $this->xpath->query($expression, $context);

        return $result === false ? $this->xpath->query('/*[false()]') : $result;
    }

    public function count(string $expression): int
    {
        return $this->query($expression)->length;
    }

    public function string(string $expression): string
    {
        return self::clean((string) $this->xpath->evaluate("string({$expression})"));
    }

    public function meta(string $name): ?string
    {
        $lower = strtolower($name);
        $value = $this->string("//meta[translate(@name,'ABCDEFGHIJKLMNOPQRSTUVWXYZ','abcdefghijklmnopqrstuvwxyz')='{$lower}']/@content");

        return $value !== '' ? mb_substr($value, 0, 500) : null;
    }

    public function property(string $property): ?string
    {
        $value = $this->string("//meta[@property='{$property}']/@content");

        return $value !== '' ? mb_substr($value, 0, 500) : null;
    }

    /** @return list<DOMElement> */
    public function elements(string $expression): array
    {
        return array_values(array_filter(iterator_to_array($this->query($expression)), fn ($n) => $n instanceof DOMElement));
    }

    /** Visible text of the body (scripts, styles and templates removed), normalized. */
    public function text(int $max = 20000): string
    {
        $body = $this->query('//body')->item(0);
        if (! $body) {
            return '';
        }
        $clone = $body->cloneNode(true);
        $x = new DOMXPath($this->dom);
        foreach (iterator_to_array($x->query('.//script|.//style|.//noscript|.//template|.//svg', $clone) ?: []) as $n) {
            $n->parentNode?->removeChild($n);
        }

        return mb_substr(self::clean($clone->textContent), 0, $max);
    }

    /** @return list<array{href: string, text: string, rel: string}> absolute http(s), tel:, mailto: links */
    public function links(int $max = 500): array
    {
        $out = [];
        foreach ($this->elements('//a[@href]') as $a) {
            $href = trim($a->getAttribute('href'));
            $abs = $this->absolute($href);
            if ($abs === null) {
                continue;
            }
            $out[] = ['href' => $abs, 'text' => mb_substr(self::clean($a->textContent.' '.$a->getAttribute('aria-label').' '.$a->getAttribute('title')), 0, 120), 'rel' => strtolower($a->getAttribute('rel'))];
            if (count($out) >= $max) {
                break;
            }
        }

        return $out;
    }

    /** Absolute URL for an href/src, or null for javascript:, data:, fragments... */
    public function absolute(string $href): ?string
    {
        $href = trim($href);
        if ($href === '' || str_starts_with($href, '#')) {
            return null;
        }
        $lower = strtolower($href);
        if (preg_match('/^(tel|mailto|sms):/', $lower)) {
            return $href;
        }
        if (preg_match('/^[a-z][a-z0-9+.-]*:/', $lower) && ! preg_match('/^https?:/', $lower)) {
            return null; // javascript:, data:, ftp:...
        }
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        $p = parse_url($this->url);
        $scheme = $p['scheme'] ?? 'https';
        $origin = $scheme.'://'.($p['host'] ?? '');
        if (str_starts_with($href, '//')) {
            return $scheme.':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }
        $dir = rtrim(str_replace('\\', '/', dirname($p['path'] ?? '/')), '/');

        return $origin.$dir.'/'.$href;
    }

    public function host(): string
    {
        return strtolower((string) parse_url($this->url, PHP_URL_HOST));
    }

    /** Same site = same host ignoring a leading "www.". */
    public function isSameSite(string $url): bool
    {
        $strip = fn (string $h) => preg_replace('/^www\./', '', strtolower($h));
        $host = (string) parse_url($url, PHP_URL_HOST);

        return $host !== '' && $strip($host) === $strip($this->host());
    }

    /** @return list<array<string, mixed>> decoded JSON-LD objects (flattened @graph, max 20) */
    public function jsonLd(): array
    {
        $items = [];
        foreach ($this->elements("//script[@type='application/ld+json']") as $script) {
            $data = json_decode(trim($script->textContent), true);
            if (! is_array($data)) {
                continue;
            }
            $list = array_is_list($data) ? $data : [$data];
            foreach ($list as $item) {
                if (is_array($item) && isset($item['@graph']) && is_array($item['@graph'])) {
                    array_push($items, ...array_filter($item['@graph'], 'is_array'));
                } elseif (is_array($item)) {
                    $items[] = $item;
                }
            }
        }

        return array_slice($items, 0, 20);
    }

    /** @return list<string> schema.org @type values found in JSON-LD and microdata */
    public function schemaTypes(): array
    {
        $types = [];
        foreach ($this->jsonLd() as $item) {
            foreach ((array) ($item['@type'] ?? []) as $t) {
                if (is_string($t)) {
                    $types[] = $t;
                }
            }
        }
        foreach ($this->elements('//*[@itemtype]') as $el) {
            $types[] = basename(rtrim($el->getAttribute('itemtype'), '/'));
        }

        return array_values(array_unique($types));
    }

    public static function clean(string $text): string
    {
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]/u', ' ', $text) ?? '') ?? '');
    }
}
