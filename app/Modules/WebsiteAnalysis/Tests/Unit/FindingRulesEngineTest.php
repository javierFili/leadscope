<?php

namespace App\Modules\WebsiteAnalysis\Tests\Unit;

use App\Modules\WebsiteAnalysis\Application\Services\FindingRulesEngine;
use Tests\TestCase;

class FindingRulesEngineTest extends TestCase
{
    public function test_no_evidence_means_no_findings(): void
    {
        $this->assertSame([], (new FindingRulesEngine)->evaluate(['strategies' => [], 'signals' => []]));
    }

    public function test_findings_are_derived_from_measured_values(): void
    {
        $evidence = [
            'strategies' => ['mobile' => [
                'scores' => ['performance' => 38, 'accessibility' => 92, 'best_practices' => 95, 'seo' => 70],
                'lab' => ['lcp' => ['value' => 5200.0, 'rating' => 'poor'], 'cls' => ['value' => 0.02, 'rating' => 'good']],
                'field' => [],
                'audits' => ['meta-description' => false, 'viewport' => true, 'is-crawlable' => true],
                'failed_audits' => [],
            ]],
            'signals' => ['https' => false, 'final_url' => 'http://x.example/', 'html_parsed' => true, 'tel_links' => 0, 'mailto_links' => 1, 'forms' => 0, 'contact_page_link' => false, 'viewport_meta' => true],
        ];

        // Texts are English templates + params; render them as the UI does.
        $f = collect((new FindingRulesEngine)->evaluate($evidence))
            ->map(function ($x) {
                foreach (['title', 'description', 'evidence', 'recommendation'] as $k) {
                    $x[$k] = FindingRulesEngine::render($x[$k], $x['params'], 'en');
                }

                return $x;
            })
            ->keyBy('code');

        $this->assertSame('high', $f['perf_mobile_low']['severity']);
        $this->assertStringContainsString('38/100', $f['perf_mobile_low']['evidence']);
        $this->assertSame('mobile.lab.lcp', $f['lcp_mobile']['source_metric']);
        $this->assertStringContainsString('5.2 s', $f['lcp_mobile']['evidence']);
        $this->assertArrayHasKey('seo_meta_description', $f->all());
        $this->assertArrayHasKey('seo_score_low', $f->all());
        $this->assertArrayHasKey('security_no_https', $f->all());
        $this->assertArrayHasKey('contact_no_tel_link', $f->all());
        $this->assertArrayNotHasKey('contact_no_method', $f->all(), 'mailto link exists');
        $this->assertArrayNotHasKey('cls_mobile', $f->all(), 'CLS is good');
        $this->assertArrayNotHasKey('a11y_low', $f->all());
        $this->assertArrayNotHasKey('mobile_viewport', $f->all());
        $this->assertTrue($f->every(fn ($x) => $x['source'] === 'rules' && $x['confidence'] === 1.0));
    }
}
