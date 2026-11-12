<?php

namespace App\Modules\TechnicalAssessment\Application\Support;

use App\Modules\Assessments\Application\Support\HtmlDocument;

/**
 * Observable business/conversion signals of a homepage (shared by the content
 * and conversion analyzers). Only what is present in the HTML is reported.
 */
final class SiteSignals
{
    /** @return array<string, mixed> */
    public static function extract(HtmlDocument $html): array
    {
        $links = $html->links();
        $hrefs = array_map(fn ($l) => strtolower($l['href']), $links);
        $texts = array_map(fn ($l) => strtolower($l['href'].' '.$l['text']), $links);
        $text = $html->text();
        $lower = mb_strtolower($text);
        $patterns = (array) config('technical_assessment.patterns');
        $any = fn (array $haystack, string $pattern) => count(array_filter($haystack, fn ($h) => preg_match($pattern, $h))) > 0;
        $buttons = array_map(fn ($b) => mb_strtolower(HtmlDocument::clean($b->textContent.' '.$b->getAttribute('value').' '.$b->getAttribute('aria-label'))), $html->elements("//button|//input[@type='submit' or @type='button']|//a[contains(@class,'btn') or contains(@class,'button') or contains(@class,'cta')]"));
        $forms = $html->elements('//form');
        $contactForm = false;
        $bookingForm = false;
        foreach ($forms as $form) {
            $fields = strtolower(implode(' ', array_map(fn ($e) => $e->getAttribute('type').' '.$e->getAttribute('name'), $html->elements('.//input|.//textarea|.//select', $form))).' '.$form->getAttribute('action').' '.$form->getAttribute('id').' '.$form->getAttribute('class'));
            $contactForm = $contactForm || (str_contains($fields, 'email') && ($html->query('.//textarea', $form)->length > 0 || str_contains($fields, 'message') || str_contains($fields, 'messaggio')));
            $bookingForm = $bookingForm || (bool) preg_match($patterns['booking'], $fields) || (str_contains($fields, 'date') && preg_match('/guest|persone|coperti|people|ospiti/', $fields));
        }
        $schema = $html->schemaTypes();
        $jsonLd = $html->jsonLd();
        $phones = [];
        preg_match_all('/(?:\+39[\s.]?)?(?:0\d{1,3}|3\d{2})[\s.\/-]?\d{3,4}[\s.-]?\d{3,4}/', $text, $pm);
        foreach (array_slice($pm[0] ?? [], 0, 10) as $p) {
            $phones[] = preg_replace('/\D+/', '', $p);
        }
        $hreflang = array_values(array_unique(array_filter(array_map(fn ($l) => strtolower($l->getAttribute('hreflang')), $html->elements("//link[@rel='alternate'][@hreflang]")))));
        $langLinks = $any($hrefs, '#(?:^|/|\?lang=|[.-])(en|it|de|fr|es)(?:/|$|\.html|-)#');
        $menuLinks = array_values(array_filter($links, fn ($l) => preg_match($patterns['menu'], strtolower($l['href'].' '.$l['text']))));

        return [
            'tel_links' => count(array_filter($hrefs, fn ($h) => str_starts_with($h, 'tel:'))),
            'mailto_links' => count(array_filter($hrefs, fn ($h) => str_starts_with($h, 'mailto:'))),
            'whatsapp' => $any($hrefs, '#wa\.me/|api\.whatsapp\.com|whatsapp:#'),
            'forms' => count($forms),
            'contact_form' => $contactForm,
            'contact_page_link' => $any($texts, $patterns['contact']),
            'booking_link' => $any($texts, $patterns['booking']),
            'booking_form' => $bookingForm,
            'booking_platform' => $any($hrefs, $patterns['booking_platforms']) || (bool) preg_match($patterns['booking_platforms'], substr(strtolower($html->dom->saveHTML() ?: ''), 0, 400000)),
            'ordering' => $any($texts, $patterns['ordering']),
            'menu_link' => (bool) $menuLinks,
            'menu_pdf_only' => $menuLinks && collect($menuLinks)->every(fn ($l) => str_ends_with(strtolower(parse_url($l['href'], PHP_URL_PATH) ?? ''), '.pdf')),
            'menu_on_page' => (bool) preg_match($patterns['menu_content'], $lower),
            'prices' => preg_match_all('/(?:€\s?\d{1,4}(?:[.,]\d{2})?|\d{1,4}(?:[.,]\d{2})?\s?(?:€|eur\b|euro\b))/u', $lower),
            'cta' => count(array_filter(array_merge($buttons, $texts), fn ($t) => preg_match($patterns['cta'], $t))),
            'opening_hours' => (bool) preg_match($patterns['hours'], $lower) || collect($jsonLd)->contains(fn ($i) => isset($i['openingHours']) || isset($i['openingHoursSpecification'])),
            'map' => $any($hrefs, '#google\.[a-z.]+/maps|maps\.app\.goo\.gl|goo\.gl/maps|maps\.apple\.com|openstreetmap#') || $html->count("//iframe[contains(@src,'google.com/maps') or contains(@src,'openstreetmap')]") > 0,
            'address_visible' => (bool) preg_match('/\b(via|viale|piazza|corso|largo|vicolo|calle|street|avenue)\s+[a-zà-ú]/iu', $text) || collect($jsonLd)->contains(fn ($i) => isset($i['address'])),
            'phones_in_text' => array_values(array_unique($phones)),
            'social' => array_values(array_unique(array_filter(array_map(fn ($h) => preg_match('#(facebook|instagram|tiktok|tripadvisor|linkedin|youtube)\.com#', $h, $m) ? $m[1] : null, $hrefs)))),
            'languages' => array_values(array_unique(array_merge($hreflang, $langLinks ? ['multiple_hint'] : []))),
            'word_count' => preg_match_all('/\p{L}{2,}/u', $text),
            'headings' => $html->count('//h1|//h2|//h3'),
            'images' => $html->count('//img'),
            'schema_types' => $schema,
            'description' => (bool) $html->meta('description'),
            'services_mentioned' => (bool) preg_match($patterns['services'], $lower),
        ];
    }
}
