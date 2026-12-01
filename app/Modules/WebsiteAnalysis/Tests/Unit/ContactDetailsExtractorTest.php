<?php

namespace App\Modules\WebsiteAnalysis\Tests\Unit;

use App\Modules\WebsiteAnalysis\Application\Services\ContactDetailsExtractor;
use App\Modules\WebsiteAnalysis\Domain\DTOs\FetchedPage;
use PHPUnit\Framework\TestCase;

class ContactDetailsExtractorTest extends TestCase
{
    private function extract(string $body, string $url = 'https://www.trattoria.example/'): array
    {
        return (new ContactDetailsExtractor)->extract(new FetchedPage($url, $url, 200, ['content-type' => 'text/html'], '<html><body>'.$body.'</body></html>', [], false));
    }

    public function test_partita_iva_check_digit(): void
    {
        $this->assertTrue(ContactDetailsExtractor::isValidPartitaIva('01234567897'));
        $this->assertTrue(ContactDetailsExtractor::isValidPartitaIva('12345678903'));
        $this->assertFalse(ContactDetailsExtractor::isValidPartitaIva('01234567890'));
        $this->assertFalse(ContactDetailsExtractor::isValidPartitaIva('00000000000'));
        $this->assertFalse(ContactDetailsExtractor::isValidPartitaIva('1234567890'));
    }

    public function test_vat_number_in_common_footer_formats(): void
    {
        foreach ([
            '<footer>Trattoria Srl - P.IVA 01234567897</footer>',
            '<footer>P. IVA: IT01234567897</footer>',
            '<footer>Partita IVA n. 012 3456 7897</footer>',
            '<footer>C.F. e P.Iva<br>01234567897</footer>',
            '<footer><span>VAT</span> <span>IT 01234567897</span></footer>',
            '<footer>Sede legale Roma IT01234567897</footer>',
        ] as $html) {
            $this->assertSame('01234567897', $this->extract($html)['vat_number'], $html);
        }
    }

    public function test_vat_number_from_structured_data(): void
    {
        $html = '<script type="application/ld+json">{"@type":"Restaurant","vatID":"IT 01234567897"}</script>';

        $this->assertSame('01234567897', $this->extract($html)['vat_number']);
    }

    public function test_invalid_or_absent_vat_number_stays_missing(): void
    {
        $this->assertNull($this->extract('<footer>P.IVA 01234567890</footer>')['vat_number']); // wrong check digit
        $this->assertNull($this->extract('<p>Tel 06 12345678 - prezzi IVA inclusa</p>')['vat_number']);
    }

    public function test_business_vat_wins_over_agency_credits(): void
    {
        $html = '<p>Trattoria Srl P.IVA 01234567897</p><p>Contatti · P.IVA 01234567897</p><p>Sito realizzato da WebAgency P.IVA 12345678903</p>';

        $this->assertSame('01234567897', $this->extract($html)['vat_number']);
    }

    public function test_emails_from_mailto_text_cloudflare_and_obfuscation(): void
    {
        // Cloudflare e-mail protection: first byte is the XOR key
        $cf = '42'.implode('', array_map(fn ($c) => sprintf('%02x', ord($c) ^ 0x42), str_split('cf@trattoria.example')));
        $html = '<a href="mailto:Info@Trattoria.example?subject=Ciao">Scrivici</a>'
            .'<p>Prenotazioni: prenota [at] trattoria [dot] example</p>'
            .'<span class="__cf_email__" data-cfemail="'.$cf.'">[email protected]</span>';

        $this->assertSame(['info@trattoria.example', 'cf@trattoria.example', 'prenota@trattoria.example'], $this->extract($html)['emails']);
    }

    public function test_emails_filter_placeholders_pec_and_foreign_text_addresses(): void
    {
        $html = '<p>info@example.com logo@2x.png noreply@trattoria.example</p>'
            .'<p>PEC: trattoria@pec.it - trattoria@legalmail.it</p>'
            .'<p>Sito realizzato da hello@webagency.example</p>'
            .'<p>Scrivici a trattoria.roma@gmail.com</p>';

        $this->assertSame(['trattoria.roma@gmail.com'], $this->extract($html)['emails']);
    }

    public function test_own_domain_emails_first_and_capped(): void
    {
        $html = '<a href="mailto:owner@gmail.com">a</a><a href="mailto:a@trattoria.example">b</a>'
            .'<a href="mailto:b@trattoria.example">c</a><a href="mailto:c@trattoria.example">d</a>';

        $this->assertSame(['a@trattoria.example', 'b@trattoria.example', 'c@trattoria.example'], $this->extract($html)['emails']);
    }

    public function test_candidate_pages_are_same_site_contacts_first(): void
    {
        $html = '<a href="/privacy-policy">Privacy</a><a href="contatti/">Contatti</a>'
            .'<a href="https://www.iubenda.com/privacy-policy/1">Privacy</a><a href="/menu">Menu</a>'
            .'<a href="https://trattoria.example/note-legali">Note legali</a><a href="#contatti">Vai</a>';

        $this->assertSame(
            ['https://www.trattoria.example/contatti/', 'https://www.trattoria.example/privacy-policy'],
            $this->extract($html)['candidate_pages'],
        );
    }

    public function test_non_html_returns_nothing(): void
    {
        $page = new FetchedPage('https://x.example', 'https://x.example', 200, ['content-type' => 'application/pdf'], '%PDF', [], false);

        $this->assertSame(['emails' => [], 'vat_number' => null, 'tax_id' => null, 'candidate_pages' => []], (new ContactDetailsExtractor)->extract($page));
    }
}
