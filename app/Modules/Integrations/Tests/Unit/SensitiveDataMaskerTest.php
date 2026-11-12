<?php

namespace App\Modules\Integrations\Tests\Unit;

use App\Modules\Integrations\Application\SensitiveDataMasker;
use Tests\TestCase;

class SensitiveDataMaskerTest extends TestCase
{
    public function test_endpoint_drops_query_string(): void
    {
        $this->assertSame('https://www.googleapis.com/pagespeedonline/v5/runPagespeed', (new SensitiveDataMasker)->endpoint('https://www.googleapis.com/pagespeedonline/v5/runPagespeed?url=x&key=AIzaSECRET'));
    }

    public function test_text_redacts_keys_and_configured_secrets(): void
    {
        config(['anthropic.api_key' => 'my-anthropic-secret-123']);
        $masked = (new SensitiveDataMasker)->text('error key=AIzaSyA1234567890abcdef token: abc123 "x-api-key":"my-anthropic-secret-123" sk-ant-api03-ABCDEFGHIJKLMNOP');
        $this->assertStringNotContainsString('AIzaSyA1234567890abcdef', $masked);
        $this->assertStringNotContainsString('abc123', $masked);
        $this->assertStringNotContainsString('my-anthropic-secret-123', $masked);
        $this->assertStringNotContainsString('ABCDEFGHIJKLMNOP', $masked);
    }
}
