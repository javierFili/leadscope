<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use DOMDocument;
use DOMXPath;

/**
 * Extracts verifiable signals from the homepage HTML. The HTML is untrusted:
 * it is parsed without network access, never rendered or executed, and only
 * booleans plus short sanitized strings (title, meta description) are kept.
 */
class HomepageInspector
{
    /** @return array<string, mixed> */
    public function inspect(FetchedPage $page): array
    {
        $headers = $page->headers;
        $https = str_starts_with(strtolower($page->finalUrl), 'https://');
        $signals = [
            'final_url' => $page->finalUrl,
            'http_status' => $page->status,
            'redirect_count' => count($page->redirects),
            'https' => $https,
            'http_redirects_to_https' => ! str_starts_with(strtolower($page->requestedUrl), 'https://') && $https,
            'hsts' => $https && isset($headers['strict-transport-security']),
            'x_content_type_options' => isset($headers['x-content-type-options']),
            'frame_protection' => isset($headers['x-frame-options']) || str_contains(strtolower($headers['content-security-policy'] ?? ''), 'frame-ancestors'),
            'content_security_policy' => isset($headers['content-security-policy']),
            'html_bytes' => strlen($page->body),
            'truncated' => $page->truncated,
        ];

        $html = $page->body;
        if (! str_contains(strtolower($headers['content-type'] ?? 'text/html'), 'html') || trim($html) === '') {
            return $signals + ['html_parsed' => false];
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $title = $this->clean($xpath->evaluate('string(//title)'));
        $meta = $this->clean($xpath->evaluate('string(//meta[translate(@name,"DESCRIPTION","description")="description"]/@content)'));
        $hrefs = array_map(fn ($n) => strtolower(trim($n->nodeValue)), iterator_to_array($xpath->query('//a/@href')));

        return $signals + [
            'html_parsed' => true,
            'title' => $title !== '' ? mb_substr($title, 0, 200) : null,
            'meta_description' => $meta !== '' ? mb_substr($meta, 0, 300) : null,
            'viewport_meta' => $xpath->query('//meta[translate(@name,"VIEWPORT","viewport")="viewport"]')->length > 0,
            'lang_attribute' => trim((string) $xpath->evaluate('string(//html/@lang)')) !== '',
            'h1_count' => $xpath->query('//h1')->length,
            'tel_links' => count(array_filter($hrefs, fn ($h) => str_starts_with($h, 'tel:'))),
            'mailto_links' => count(array_filter($hrefs, fn ($h) => str_starts_with($h, 'mailto:'))),
            'forms' => $xpath->query('//form')->length,
            'contact_page_link' => count(array_filter($hrefs, fn ($h) => preg_match('/contatt|contact|contacto|prenota|booking|reserv/', $h))) > 0,
            'booking_link' => count(array_filter($hrefs, fn ($h) => preg_match('/prenot|booking|reserv|thefork|opentable|quandoo/', $h))) > 0,
            'whatsapp_link' => count(array_filter($hrefs, fn ($h) => str_contains($h, 'wa.me') || str_contains($h, 'whatsapp'))) > 0,
            'images_without_alt' => $xpath->query('//img[not(@alt)]')->length,
            'images' => $xpath->query('//img')->length,
        ];
    }

    private function clean(mixed $text): string
    {
        $text = html_entity_decode(strip_tags((string) $text), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/u', ' ', preg_replace('/[\x00-\x1F\x7F]/u', ' ', $text) ?? '') ?? '');
    }
}
