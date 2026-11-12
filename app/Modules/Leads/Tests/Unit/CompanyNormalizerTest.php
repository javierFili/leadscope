<?php

namespace App\Modules\Leads\Tests\Unit;

use App\Modules\Leads\Application\Services\CompanyNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class CompanyNormalizerTest extends TestCase
{
    private CompanyNormalizer $n;

    protected function setUp(): void
    {
        $this->n = new CompanyNormalizer;
    }

    public static function names(): array
    {
        return [
            ['Ristorante Da Mario S.r.l.', 'ristorante da mario'],
            ['  CAFFÈ   Né-Né  srl ', 'caffe ne ne'],
            ['Pizzeria L\'Arte SNC', 'pizzeria l arte'],
            ['Osteria del Ponte', 'osteria del ponte'],
        ];
    }

    #[DataProvider('names')]
    public function test_normalizes_names(string $input, string $expected): void
    {
        $this->assertSame($expected, $this->n->normalizeName($input));
    }

    public static function phones(): array
    {
        return [
            ['06 1234 5678', 'IT', '+390612345678'],
            ['+39 06 1234 5678', 'IT', '+390612345678'],
            ['0039 06 12345678', 'IT', '+390612345678'],
            ['333-123.4567', 'IT', '+393331234567'],
            ['abc', 'IT', null],
            ['', 'IT', null],
            ['123', 'IT', null],
        ];
    }

    #[DataProvider('phones')]
    public function test_normalizes_phones(string $input, string $country, ?string $expected): void
    {
        $this->assertSame($expected, $this->n->normalizePhone($input, $country));
    }

    public function test_website_and_domain(): void
    {
        $this->assertSame('http://damario.it', $this->n->normalizeWebsite('damario.it'));
        $this->assertSame('https://www.damario.it/menu', $this->n->normalizeWebsite('HTTPS://WWW.DaMario.it/menu'));
        $this->assertSame('damario.it', $this->n->extractDomain('https://www.damario.it/contatti'));
        $this->assertNull($this->n->normalizeWebsite('not a url'));
        $this->assertNull($this->n->extractDomain(null));
    }

    public function test_shared_domains_are_detected(): void
    {
        $this->assertTrue($this->n->isSharedDomain('facebook.com'));
        $this->assertTrue($this->n->isSharedDomain('m.facebook.com'));
        $this->assertFalse($this->n->isSharedDomain('damario.it'));
    }

    public function test_distance_and_similarity(): void
    {
        $this->assertEqualsWithDelta(0, $this->n->distanceMeters(41.9, 12.5, 41.9, 12.5), 0.01);
        $this->assertEqualsWithDelta(111.2, $this->n->distanceMeters(41.9, 12.5, 41.901, 12.5), 1);
        $this->assertNull($this->n->distanceMeters(null, 12.5, 41.9, 12.5));
        $this->assertSame(100.0, $this->n->nameSimilarity('da mario', 'da mario'));
        $this->assertGreaterThan(70, $this->n->nameSimilarity('trattoria da mario', 'da mario trattoria'));
        $this->assertLessThan(50, $this->n->nameSimilarity('da mario', 'sushi zen'));
    }
}
