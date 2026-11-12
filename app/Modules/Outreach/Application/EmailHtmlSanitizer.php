<?php

namespace App\Modules\Outreach\Application;

use Symfony\Component\HtmlSanitizer\HtmlSanitizer;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerConfig;

/** Whitelist sanitizer for composer HTML (formatting + links only). */
class EmailHtmlSanitizer
{
    private HtmlSanitizer $sanitizer;

    public function __construct()
    {
        $config = (new HtmlSanitizerConfig)
            ->allowElement('p')->allowElement('br')->allowElement('strong')->allowElement('b')
            ->allowElement('em')->allowElement('i')->allowElement('u')->allowElement('ul')->allowElement('ol')
            ->allowElement('li')->allowElement('blockquote')
            ->allowElement('a', ['href', 'title'])
            ->allowLinkSchemes(['http', 'https', 'mailto'])
            ->forceAttribute('a', 'rel', 'noopener noreferrer')
            ->withMaxInputLength(100_000);
        $this->sanitizer = new HtmlSanitizer($config);
    }

    public function clean(?string $html): string
    {
        $clean = $this->sanitizer->sanitize((string) $html);

        return trim(preg_replace('/(<p>\s*<\/p>\s*){2,}/', '<p></p>', $clean) ?? $clean);
    }

    public function toText(string $html): string
    {
        $text = preg_replace(['/<br\s*\/?>/i', '/<\/(p|li|blockquote)>/i', '/<li>/i'], ["\n", "\n\n", '- '], $html) ?? $html;

        return trim(html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }
}
