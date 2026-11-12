<?php

namespace App\Modules\Scoring\Tests\Unit;

use App\Modules\Core\Support\Translatable;
use App\Modules\Scoring\Application\OpportunityScoreCalculator;
use App\Modules\Scoring\Application\WebsiteScoreCalculator;
use App\Modules\Scoring\Domain\DTOs\ScoreBreakdown;
use Tests\TestCase;

class ScoreCalculatorsTest extends TestCase
{
    private array $websiteWeights = ['performance' => 25, 'seo' => 20, 'mobile' => 20, 'security' => 15, 'contactability' => 10, 'best_practices_ux' => 10];

    public function test_missing_data_is_not_scored_as_zero(): void
    {
        $b = ScoreBreakdown::fromFactors(['a' => ['label' => 'A', 'value' => 80], 'b' => ['label' => 'B', 'value' => null]], ['a' => 50, 'b' => 50]);
        $this->assertSame(80, $b->score);
        $this->assertSame(50.0, $b->coverage);
        $this->assertFalse($b->factors[1]['available']);
        $this->assertNull(ScoreBreakdown::fromFactors(['a' => ['label' => 'A', 'value' => null]], ['a' => 100])->score);
    }

    public function test_website_score_from_evidence(): void
    {
        $evidence = [
            'strategies' => [
                'mobile' => ['status' => 'completed', 'scores' => ['performance' => 40, 'accessibility' => 70, 'best_practices' => 80, 'seo' => 60], 'audits' => ['viewport' => true], 'field' => []],
                'desktop' => ['status' => 'completed', 'scores' => ['performance' => 80, 'accessibility' => 70, 'best_practices' => 80, 'seo' => 80], 'audits' => [], 'field' => []],
            ],
            'signals' => ['https' => true, 'hsts' => false, 'x_content_type_options' => true, 'frame_protection' => false, 'html_parsed' => true, 'tel_links' => 0, 'mailto_links' => 1, 'forms' => 0, 'contact_page_link' => true, 'booking_link' => false],
        ];
        $b = (new WebsiteScoreCalculator)->calculate($evidence, $this->websiteWeights);
        $f = collect($b->factors)->keyBy('factor');

        $this->assertEquals(56, $f['performance']['value']);   // 40×0.6 + 80×0.4
        $this->assertEquals(70, $f['seo']['value']);
        $this->assertEquals(70, $f['mobile']['value']);        // avg(40, 100)
        $this->assertEquals(70, $f['security']['value']);      // 40 + 20 + 10
        $this->assertEquals(50, $f['contactability']['value']); // mailto 35 + contact page 15
        $this->assertEquals(75, $f['best_practices_ux']['value']);
        $this->assertSame(100.0, $b->coverage);
        $this->assertSame(65, $b->score); // (56×25 + 70×20 + 70×20 + 70×15 + 50×10 + 75×10) / 100
    }

    public function test_website_score_with_only_mobile_reduces_nothing_but_coverage_stays_honest(): void
    {
        $evidence = ['strategies' => ['mobile' => ['status' => 'completed', 'scores' => ['performance' => 50, 'accessibility' => null, 'best_practices' => null, 'seo' => null], 'audits' => [], 'field' => []], 'desktop' => ['status' => 'failed']], 'signals' => []];
        $b = (new WebsiteScoreCalculator)->calculate($evidence, $this->websiteWeights);
        $this->assertSame(50, $b->score);
        $this->assertSame(45.0, $b->coverage); // performance 25 + mobile 20
    }

    public function test_opportunity_score_and_reasons(): void
    {
        $weights = config('scoring.opportunity');
        $b = (new OpportunityScoreCalculator)->calculate([
            'website_score' => 35, 'has_website' => true, 'findings' => ['high' => 2, 'medium' => 3],
            'ai_opportunities' => [['type' => 'seo', 'confidence' => 0.8], ['type' => 'mobile_experience', 'confidence' => 0.7], ['type' => 'redesign', 'confidence' => 0.3]],
            'https' => true, 'viewport_ok' => false, 'has_phone' => true, 'has_email' => false, 'website_coverage' => 90.0, 'category' => 'restaurant',
        ], $weights);

        $f = collect($b->factors)->keyBy('factor');
        $this->assertEquals(65, $f['website_weakness']['value']);
        $this->assertEquals(70, $f['technical_issues']['value']);
        $this->assertEquals(50, $f['evidenced_opportunities']['value']);
        $this->assertEquals(60, $f['website_presence']['value']);
        $this->assertEquals(60, $f['contactability']['value']);
        $this->assertEquals(90, $f['category_fit']['value']);
        $this->assertSame(100.0, $b->coverage);
        $this->assertGreaterThan(55, $b->score);
        $reasons = implode(' ', Translatable::render($b->reasons));
        $this->assertStringContainsString('Low website quality (score 35/100)', $reasons);
        $this->assertStringContainsString('2 high-severity', $reasons);
        $this->assertStringContainsString('Poor mobile experience', $reasons);
        $this->assertStringNotContainsString('redesign', $reasons, 'low-confidence opportunity is not a reason');
    }

    public function test_company_without_website(): void
    {
        $b = (new OpportunityScoreCalculator)->calculate(['website_score' => null, 'has_website' => false, 'findings' => null, 'ai_opportunities' => null, 'has_phone' => false, 'has_email' => false, 'category' => null], config('scoring.opportunity'));
        $f = collect($b->factors)->keyBy('factor');
        $this->assertEquals(100, $f['website_presence']['value']);
        $this->assertFalse($f['website_weakness']['available']);
        $this->assertLessThan(100.0, $b->coverage);
        $this->assertStringContainsString('No website', implode(' ', Translatable::render($b->reasons)));
    }
}
