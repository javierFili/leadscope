<?php

namespace App\Modules\WebsiteAnalysis\Tests\Unit;

use App\Modules\WebsiteAnalysis\Application\Services\PageSpeedNormalizer;
use App\Modules\WebsiteAnalysis\Tests\PageSpeedFixtures;
use PHPUnit\Framework\TestCase;

class PageSpeedNormalizerTest extends TestCase
{
    use PageSpeedFixtures;

    public function test_scores_lab_metrics_and_audits(): void
    {
        $n = (new PageSpeedNormalizer)->normalize(self::psiResponse());

        $this->assertSame(['performance' => 42, 'accessibility' => 71, 'best_practices' => 83, 'seo' => 75], $n['scores']);
        $lcp = collect($n['metrics'])->firstWhere('key', 'lcp');
        $this->assertSame(['lab', 4800.0, 'ms', 'poor'], [$lcp['source'], $lcp['value'], $lcp['unit'], $lcp['rating']]);
        $this->assertSame('needs_improvement', collect($n['metrics'])->firstWhere('key', 'cls')['rating']);
        $this->assertFalse($n['has_field_data']);
        $this->assertNull(collect($n['metrics'])->firstWhere('key', 'inp'), 'INP has no lab value: it must not be invented');
        $this->assertSame('12.6.0', $n['lighthouse_version']);

        $meta = collect($n['audits'])->firstWhere('audit_id', 'meta-description');
        $this->assertSame(['seo', false], [$meta['category'], $meta['passed']]);
        $this->assertNull(collect($n['audits'])->firstWhere('audit_id', 'manual-check'), 'manual audits are skipped');
    }

    public function test_field_data_is_kept_separate_and_cls_is_rescaled(): void
    {
        $n = (new PageSpeedNormalizer)->normalize(self::psiResponse(field: [
            'LARGEST_CONTENTFUL_PAINT_MS' => ['percentile' => 3100, 'category' => 'AVERAGE'],
            'INTERACTION_TO_NEXT_PAINT' => ['percentile' => 560, 'category' => 'SLOW'],
            'CUMULATIVE_LAYOUT_SHIFT_SCORE' => ['percentile' => 5, 'category' => 'FAST'],
        ]));
        $field = collect($n['metrics'])->where('source', 'field')->keyBy('key');

        $this->assertTrue($n['has_field_data']);
        $this->assertSame(3100.0, $field['lcp']['value']);
        $this->assertSame('needs_improvement', $field['lcp']['rating']);
        $this->assertSame('poor', $field['inp']['rating']);
        $this->assertSame(0.05, $field['cls']['value']);
        $this->assertSame(4800.0, collect($n['metrics'])->where('source', 'lab')->firstWhere('key', 'lcp')['value']);
        $this->assertArrayNotHasKey('fcp', $field->all());
    }

    public function test_incomplete_response_produces_nulls_not_values(): void
    {
        $n = (new PageSpeedNormalizer)->normalize(['lighthouseResult' => ['categories' => ['performance' => ['score' => null]], 'audits' => []]]);
        $this->assertNull($n['scores']['performance']);
        $this->assertNull($n['scores']['seo']);
        $this->assertSame([], $n['metrics']);
        $this->assertSame([], $n['audits']);
    }
}
