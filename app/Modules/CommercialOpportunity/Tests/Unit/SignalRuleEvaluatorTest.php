<?php

namespace App\Modules\CommercialOpportunity\Tests\Unit;

use App\Modules\Assessments\Domain\DTOs\AssessmentSnapshot;
use App\Modules\CommercialOpportunity\Application\BusinessOpportunityScoreCalculator;
use App\Modules\CommercialOpportunity\Application\SignalRuleEvaluator;
use App\Modules\CommercialOpportunity\Domain\DTOs\OpportunityFacts;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use Tests\TestCase;

class SignalRuleEvaluatorTest extends TestCase
{
    private function snapshot(array $detected, array $checks, bool $stale = false): AssessmentSnapshot
    {
        return new AssessmentSnapshot(1, 'uuid-1', 'technical', 'completed', 60, 100.0, 0.9, now(), $stale ? now()->subDay() : now()->addDays(10),
            array_map(fn ($d) => $d + ['category' => 'conversion', 'confidence' => 0.9, 'title' => $d['code'], 'evidence' => [], 'analyzer' => 'conversion', 'affected' => null], $detected), $checks, [], []);
    }

    private function facts(?AssessmentSnapshot $technical, array $company = []): OpportunityFacts
    {
        return new OpportunityFacts(1, $company + ['has_website' => true, 'category' => 'restaurant'], ['technical' => $technical, 'security' => null]);
    }

    private function rule(string $min = 'low', string $match = 'any'): array
    {
        return ['match' => $match, 'conditions' => [['type' => 'finding', 'source' => 'technical', 'codes' => ['conv_no_online_booking', 'conv_no_cta'], 'min_severity' => $min]]];
    }

    public function test_detected_finding_fires_with_traceable_evidence(): void
    {
        $r = (new SignalRuleEvaluator)->evaluate($this->rule(), $this->facts($this->snapshot([['code' => 'conv_no_online_booking', 'severity' => 'medium']], ['conv_no_online_booking' => 'detected', 'conv_no_cta' => 'not_detected'])));
        $this->assertTrue($r['result']);
        $this->assertSame('technical.conv_no_online_booking', $r['evidence'][0]['ref']);
        $this->assertSame('uuid-1', $r['evidence'][0]['assessment']);
        $this->assertSame(0.9, $r['confidence']);
    }

    public function test_severity_threshold_and_negative_result(): void
    {
        $facts = $this->facts($this->snapshot([['code' => 'conv_no_cta', 'severity' => 'low']], ['conv_no_cta' => 'detected', 'conv_no_online_booking' => 'not_detected']));
        $this->assertFalse((new SignalRuleEvaluator)->evaluate($this->rule('medium'), $facts)['result']);
        $this->assertTrue((new SignalRuleEvaluator)->evaluate($this->rule('low'), $facts)['result']);
    }

    public function test_missing_data_is_unknown_and_never_fires(): void
    {
        $ev = new SignalRuleEvaluator;
        $this->assertNull($ev->evaluate($this->rule(), $this->facts(null))['result']);                                   // no assessment
        $this->assertNull($ev->evaluate($this->rule(), $this->facts($this->snapshot([], ['conv_no_cta' => 'not_available'])))['result']); // inconclusive check
        $this->assertNull($ev->evaluate(['match' => 'all', 'conditions' => [['type' => 'fact', 'fact' => 'company.has_social', 'op' => 'eq', 'value' => false]]], $this->facts(null))['result']);
    }

    public function test_fact_conditions_and_all_any_logic(): void
    {
        $ev = new SignalRuleEvaluator;
        $noWeb = $this->facts(null, ['has_website' => false]);
        $rule = ['match' => 'all', 'conditions' => [['type' => 'fact', 'fact' => 'company.has_website', 'op' => 'eq', 'value' => false], ['type' => 'fact', 'fact' => 'company.category', 'op' => 'in', 'value' => ['restaurant', 'bar']]]];
        $r = $ev->evaluate($rule, $noWeb);
        $this->assertTrue($r['result']);
        $this->assertSame(['company.has_website', 'company.category'], array_column($r['evidence'], 'ref'));
        $rule['conditions'][1]['value'] = ['hotel'];
        $this->assertFalse($ev->evaluate($rule, $noWeb)['result']);
    }

    public function test_stale_assessment_lowers_confidence(): void
    {
        $r = (new SignalRuleEvaluator)->evaluate($this->rule(), $this->facts($this->snapshot([['code' => 'conv_no_cta', 'severity' => 'medium']], ['conv_no_cta' => 'detected'], stale: true)));
        $this->assertEqualsWithDelta(0.72, $r['confidence'], 0.001);
    }

    public function test_rule_validation_rejects_invalid_definitions(): void
    {
        $ev = new SignalRuleEvaluator;
        $this->assertSame('any', $ev->validate($this->rule())['match']);
        foreach ([null, ['match' => 'any', 'conditions' => []], ['match' => 'xor', 'conditions' => [[]]],
            ['match' => 'any', 'conditions' => [['type' => 'finding', 'source' => 'crm', 'codes' => ['x']]]],
            ['match' => 'any', 'conditions' => [['type' => 'finding', 'source' => 'technical', 'codes' => ['DROP TABLE']]]],
            ['match' => 'any', 'conditions' => [['type' => 'fact', 'fact' => 'company.revenue', 'op' => 'gte', 'value' => 1]]],
            ['match' => 'any', 'conditions' => [['type' => 'php', 'code' => 'exec()']]]] as $bad) {
            try {
                $ev->validate($bad);
                $this->fail('Accepted invalid rule: '.json_encode($bad));
            } catch (BusinessRuleException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_classification_thresholds(): void
    {
        $this->assertSame('high', BusinessOpportunityScoreCalculator::classify(80));
        $this->assertSame('medium', BusinessOpportunityScoreCalculator::classify(79));
        $this->assertSame('medium', BusinessOpportunityScoreCalculator::classify(60));
        $this->assertSame('low', BusinessOpportunityScoreCalculator::classify(40));
        $this->assertSame('not_prioritized', BusinessOpportunityScoreCalculator::classify(39));
        $this->assertSame('insufficient_data', BusinessOpportunityScoreCalculator::classify(null));
        config(['commercial_opportunity.classification' => ['high' => 90, 'medium' => 70, 'low' => 50]]);
        $this->assertSame('medium', BusinessOpportunityScoreCalculator::classify(85));
    }
}
