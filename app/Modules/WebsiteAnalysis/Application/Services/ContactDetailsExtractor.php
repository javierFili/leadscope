<?php

namespace App\Modules\WebsiteAnalysis\Application\Services;

use App\Modules\Leads\Application\Services\TaxIdValidator;
use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use DOMDocument;
use DOMXPath;

/**
 * Reads the business details a company publishes on its own website: e-mail
 * addresses and the Italian VAT number (Partita IVA, mandatory on Italian
 * business websites, art. 35 DPR 633/72). The HTML is untrusted and parsed
 * offline. Nothing is guessed: a VAT number is kept only if its check digit is
 * valid, and an e-mail only if it looks like the business's own address.
 * Finding an address never implies permission to use it (see Compliance).
 */
class ContactDetailsExtractor
{
    public const MAX_EMAILS = 3;

    public const MAX_EXTRA_PAGES = 2;

    private const FREE_MAIL = '/^(gmail|googlemail|libero|virgilio|alice|tin|tim|tiscali|fastwebnet|email|inwind|iol|hotmail|outlook|live|msn|yahoo|ymail|icloud|me|aol|gmx|protonmail|proton|pm|vodafone|teletu|katamail)\.(com|it|es|fr|de|co\.uk|net|me)$/';

    private const PLACEHOLDER_DOMAIN = '/(^|\.)(example|domain|dominio|tuodominio|yourdomain|yoursite|tuosito|sentry|sentry-next|wixpress|email-protection)\.[a-z.]+$|\.(png|jpe?g|gif|svg|webp|css|js)$/';

    // Certified mail (PEC) is meant for legal communications, not for commercial contact.
    private const PEC_DOMAIN = '/(^|\.)(pec|postacert|cert|legalmail|arubapec|pecimprese|registerpec|sicurezzapostale)\.|(^|\.)pec\.it$/';

    private const VAT_LABEL = '/partita\s*i\.?\s*v\.?\s*a|\bp\.?\s*i\.?\s*v\.?\s*a\b|\bp\.?\s*iva\b|\bvat\b/iu';

    private const EXTRA_PAGE = '/contatt|contact|dove-siamo|chi-siamo|about|note-legali|legal|privacy|impressum|azienda/';

    /** @return array{emails: list<string>, vat_number: ?string, tax_id: ?string, candidate_pages: list<string>} */
    public function extract(FetchedPage $page, ?string $country = null): array
    {
        $empty = ['emails' => [], 'vat_number' => null, 'tax_id' => null, 'candidate_pages' => []];
        if (! str_contains(strtolower($page->headers['content-type'] ?? 'text/html'), 'html') || trim($page->body) === '') {
            return $empty;
        }

        $dom = new DOMDocument;
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">'.$page->body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_COMPACT);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $xpath = new DOMXPath($dom);

        $jsonLd = $this->jsonLdValues($xpath);
        $deliberate = $jsonLd['email'];
        foreach ($xpath->query('//a/@href') as $href) {
            $value = trim($href->nodeValue);
            if (stripos($value, 'mailto:') === 0) {
                $address = explode('?', substr($value, 7), 2)[0];
                array_push($deliberate, ...explode(',', rawurldecode($address)));
            } elseif (preg_match('/email-protection#([0-9a-f]+)/i', $value, $m)) {
                $deliberate[] = $this->decodeCloudflare($m[1]);
            }
        }
        foreach ($xpath->query('//*[@data-cfemail]/@data-cfemail') as $attr) {
            $deliberate[] = $this->decodeCloudflare($attr->nodeValue);
        }

        foreach ($xpath->query('//script|//style|//noscript|//template') as $node) {
            $node->parentNode?->removeChild($node);
        }
        $text = implode(' ', array_map(fn ($n) => $n->nodeValue, iterator_to_array($xpath->query('//body//text()'))));
        $text = preg_replace('/\s+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '';

        $site = $this->host($page->finalUrl);

        return [
            'emails' => $this->emails($deliberate, $this->emailsInText($text), $site),
            'vat_number' => $this->vatNumber($text, $jsonLd['vat']),
            'tax_id' => $this->taxId($text, $jsonLd['vat'], $country),
            'candidate_pages' => $this->candidatePages($xpath, $page->finalUrl, $site),
        ];
    }

    /** Partita IVA check digit (11 digits, Luhn variant). */
    public static function isValidPartitaIva(string $value): bool
    {
        if (preg_match('/^\d{11}$/', $value) !== 1 || $value === '00000000000') {
            return false;
        }
        $sum = 0;
        for ($i = 0; $i < 10; $i++) {
            $digit = (int) $value[$i];
            if ($i % 2 === 1) {
                $digit *= 2;
                $digit = $digit > 9 ? $digit - 9 : $digit;
            }
            $sum += $digit;
        }

        return (10 - $sum % 10) % 10 === (int) $value[10];
    }

    /** @return array{email: list<string>, vat: list<string>} */
    private function jsonLdValues(DOMXPath $xpath): array
    {
        $found = ['email' => [], 'vat' => []];
        foreach ($xpath->query("//script[contains(translate(@type,'LDJSON','ldjson'),'ld+json')]") as $script) {
            $data = json_decode(trim($script->textContent), true);
            if (! is_array($data)) {
                continue;
            }
            array_walk_recursive($data, function ($value, $key) use (&$found) {
                if (! is_string($value) || ! is_string($key)) {
                    return;
                }
                $key = strtolower($key);
                if ($key === 'email') {
                    $found['email'][] = preg_replace('/^mailto:/i', '', $value);
                } elseif (in_array($key, ['vatid', 'taxid'], true)) {
                    $found['vat'][] = $value;
                }
            });
        }

        return $found;
    }

    /** @return list<string> */
    private function emailsInText(string $text): array
    {
        // Common obfuscations: "info [at] example [dot] it", "info(chiocciola)example.it".
        $text = preg_replace('/\s*[\[(]\s*(?:at|chiocciola)\s*[\])]\s*/iu', '@', $text) ?? $text;
        $text = preg_replace('/\s*[\[(]\s*(?:dot|punto)\s*[\])]\s*/iu', '.', $text) ?? $text;
        preg_match_all('/[a-z0-9][a-z0-9._%+-]{0,63}@[a-z0-9](?:[a-z0-9-]{0,62}\.)+[a-z]{2,24}\b/i', $text, $m);

        return $m[0];
    }

    /**
     * Addresses linked on purpose (mailto, structured data, protected e-mails) are accepted from any
     * domain; addresses only seen in the text must belong to the site's domain or a free mail provider
     * (a web agency's address in the footer credits is not the business's contact).
     *
     * @param  list<string>  $deliberate
     * @param  list<string>  $inText
     * @return list<string>
     */
    private function emails(array $deliberate, array $inText, string $site): array
    {
        $candidates = [];
        foreach ([[$deliberate, true], [$inText, false]] as [$list, $isDeliberate]) {
            foreach ($list as $raw) {
                $email = strtolower(trim((string) $raw, " \t\n\r\0\x0B.,;:<>()[]\"'"));
                if (isset($candidates[$email]) || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                    continue;
                }
                [$local, $domain] = explode('@', $email, 2);
                if (preg_match(self::PLACEHOLDER_DOMAIN, $domain) || preg_match(self::PEC_DOMAIN, $domain)
                    || preg_match('/^(no-?reply|do-?not-?reply|mailer-daemon|postmaster)$/', $local)) {
                    continue;
                }
                $own = $site !== '' && ($domain === $site || str_ends_with($domain, '.'.$site) || str_ends_with($site, '.'.$domain));
                if (! $isDeliberate && ! $own && ! preg_match(self::FREE_MAIL, $domain)) {
                    continue;
                }
                $candidates[$email] = $own ? 0 : 1;
            }
        }
        asort($candidates, SORT_NUMERIC); // stable: own-domain first, original order otherwise

        return array_slice(array_keys($candidates), 0, self::MAX_EMAILS);
    }

    /** @param  list<string>  $structured */
    private function vatNumber(string $text, array $structured): ?string
    {
        $found = [];
        foreach ($structured as $value) {
            $digits = preg_replace('/^IT/i', '', preg_replace('/[\s.\-]/', '', $value) ?? '') ?? '';
            if (self::isValidPartitaIva($digits)) {
                $found[] = $digits;
            }
        }
        if (preg_match_all(self::VAT_LABEL, $text, $labels, PREG_OFFSET_CAPTURE)) {
            foreach ($labels[0] as [$label, $offset]) {
                $after = substr($text, $offset + strlen($label), 60);
                if (preg_match('/^[^0-9]{0,25}?(?:IT\s?)?(\d(?:[ .]?\d){10})(?!\d)/iu', $after, $m)) {
                    $digits = preg_replace('/\D/', '', $m[1]) ?? '';
                    if (self::isValidPartitaIva($digits)) {
                        $found[] = $digits;
                    }
                }
            }
        }
        if (preg_match_all('/\bIT\s?(\d{11})\b/', $text, $m)) {
            array_push($found, ...array_filter($m[1], fn ($v) => self::isValidPartitaIva($v)));
        }
        if ($found === []) {
            return null;
        }
        // The business's own number is usually the most repeated one (an agency's number in the
        // credits appears once); on a tie, the first one found wins.
        $counts = array_count_values($found);
        $best = max($counts);

        return (string) collect($found)->first(fn ($v) => $counts[$v] === $best);
    }

    /**
     * Fiscal id of the company's country (NIT, RUC, RUT, CUIT, CNPJ, RFC…), from structured data or next to its label,
     * accepted only when the country's check digit is valid. Most repeated wins, as for the VAT number.
     *
     * @param  list<string>  $structured
     */
    private function taxId(string $text, array $structured, ?string $country): ?string
    {
        $type = TaxIdValidator::typeFor($country);
        if ($type === null || $type === 'PIVA') {
            return null;
        }
        $validator = new TaxIdValidator;
        $found = [];
        foreach ($structured as $value) {
            if ($tax = $validator->normalize($country, (string) $value)) {
                $found[] = $tax['value'];
            }
        }
        $label = '/\b'.preg_quote($type, '/').'\b/u';
        if (preg_match_all($label, $text, $labels, PREG_OFFSET_CAPTURE)) {
            foreach ($labels[0] as [$l, $offset]) {
                $after = substr($text, $offset + strlen($l), 50);
                if (preg_match('/^[^0-9A-Z]{0,12}([0-9A-Z][0-9A-Z.\-\/ ]{5,22}[0-9K])/u', $after, $m) && ($tax = $validator->normalize($country, $m[1]))) {
                    $found[] = $tax['value'];
                }
            }
        }
        if ($found === []) {
            return null;
        }
        $counts = array_count_values($found);

        return (string) collect($found)->first(fn ($v) => $counts[$v] === max($counts));
    }

    /** @return list<string> same-site pages (contacts first, then legal pages) likely to show the details */
    private function candidatePages(DOMXPath $xpath, string $base, string $site): array
    {
        $pages = [];
        foreach ($xpath->query('//a[@href]') as $a) {
            $url = $this->absolute(trim($a->getAttribute('href')), $base);
            if ($url === null || $this->host($url) !== $site || str_ends_with(strtolower(parse_url($url, PHP_URL_PATH) ?? ''), '.pdf')) {
                continue;
            }
            $haystack = strtolower(($url).' '.trim($a->textContent));
            if (rtrim($url, '/') === rtrim(explode('#', $base)[0], '/') || ! preg_match(self::EXTRA_PAGE, $haystack)) {
                continue;
            }
            $pages[$url] = preg_match('/contatt|contact|dove-siamo/', $haystack) ? 0 : 1;
        }
        asort($pages, SORT_NUMERIC);

        return array_slice(array_keys($pages), 0, self::MAX_EXTRA_PAGES);
    }

    private function absolute(string $href, string $base): ?string
    {
        $href = explode('#', $href)[0];
        if ($href === '' || preg_match('/^(mailto|tel|sms|javascript|data|whatsapp):/i', $href)) {
            return null;
        }
        $parts = parse_url($base);
        if (! isset($parts['scheme'], $parts['host'])) {
            return null;
        }
        $origin = $parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        if (preg_match('#^https?://#i', $href)) {
            return $href;
        }
        if (str_starts_with($href, '//')) {
            return $parts['scheme'].':'.$href;
        }
        if (str_starts_with($href, '/')) {
            return $origin.$href;
        }
        $dir = preg_replace('#/[^/]*$#', '/', $parts['path'] ?? '/') ?: '/';

        return $origin.$dir.$href;
    }

    private function host(string $url): string
    {
        return preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST))) ?? '';
    }

    private function decodeCloudflare(string $hex): string
    {
        if (strlen($hex) < 4 || strlen($hex) % 2 !== 0 || ! ctype_xdigit($hex)) {
            return '';
        }
        $key = hexdec(substr($hex, 0, 2));
        $out = '';
        for ($i = 2; $i < strlen($hex); $i += 2) {
            $out .= chr(hexdec(substr($hex, $i, 2)) ^ $key);
        }

        return $out;
    }
}
