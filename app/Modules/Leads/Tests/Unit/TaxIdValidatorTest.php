<?php

namespace App\Modules\Leads\Tests\Unit;

use App\Modules\Leads\Application\Services\TaxIdValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class TaxIdValidatorTest extends TestCase
{
    /** Valid examples are built with each country's published check-digit algorithm. */
    public static function valid(): array
    {
        return [
            'BO NIT' => ['BO', '1020703023', 'NIT', '1020703023'],
            'PE RUC' => ['PE', '20100070970', 'RUC', '20100070970'],
            'EC RUC private' => ['EC', '1790016919001', 'RUC', '1790016919001'],
            'EC RUC natural' => ['EC', '1710034065001', 'RUC', '1710034065001'],
            'PY RUC' => ['PY', '80012345-0', 'RUC', '800123450'],
            'CL RUT' => ['CL', '76.086.428-5', 'RUT', '760864285'],
            'CL RUT K' => ['CL', '10.000.013-K', 'RUT', '10000013K'],
            'UY RUT' => ['UY', '211003420017', 'RUT', '211003420017'],
            'AR CUIT' => ['AR', '30-50001091-2', 'CUIT', '30500010912'],
            'BR CNPJ' => ['BR', '11.222.333/0001-81', 'CNPJ', '11222333000181'],
            'CO NIT' => ['CO', '860.002.964-4', 'NIT', '8600029644'],
            'MX RFC' => ['MX', 'ABC680524P76', 'RFC', 'ABC680524P76'],
            'IT PIVA' => ['IT', 'IT 01234567897', 'PIVA', '01234567897'],
        ];
    }

    #[DataProvider('valid')]
    public function test_valid_ids(string $country, string $raw, string $type, string $value): void
    {
        $this->assertSame(['type' => $type, 'value' => $value], (new TaxIdValidator)->normalize($country, $raw));
    }

    public function test_invalid_ids(): void
    {
        $v = new TaxIdValidator;
        foreach ([['PE', '20100070971'], ['CL', '76.086.428-6'], ['AR', '30-50001091-3'], ['BR', '11.222.333/0001-82'], ['BR', '11111111111111'],
            ['CO', '860.002.964-5'], ['UY', '211003420018'], ['EC', '1790016919000'], ['BO', '123'], ['MX', '123'], ['XX', '123456789'], ['PE', null]] as [$c, $raw]) {
            $this->assertNull($v->normalize($c, $raw), "{$c} {$raw}");
        }
    }
}
