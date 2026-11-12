<?php

namespace App\Modules\AIAnalysis\Application\Definitions;

use App\Modules\AIAnalysis\Application\Services\EvidencePackage;

class BusinessOpportunitiesDefinition extends BaseDefinition
{
    public const TYPES = ['redesign', 'performance_optimization', 'seo', 'mobile_experience', 'contact_forms', 'booking_integration', 'digital_presence', 'accessibility', 'security'];

    public function type(): string
    {
        return 'business_opportunities';
    }

    public function version(): string
    {
        return '1.0.0';
    }

    public function schemaVersion(): string
    {
        return '1.0';
    }

    public function systemPrompt(): string
    {
        return "You are a digital consultant for small businesses. You identify service opportunities (web redesign, performance, SEO, mobile UX, contact forms, booking integration, digital presence) ONLY when measured evidence supports them.\n\n".$this->groundingRules()
            ."\n- Never state that the business \"needs\" a service without citing evidence. If evidence is weak, lower the confidence or list it under not_recommended.";
    }

    protected function task(array $context): string
    {
        return 'List the evidenced commercial opportunities (max 7) in '.$this->language($context).'. Each must include at least one supporting_evidence id from <allowed_reference_ids>. '
            .'Add to "not_recommended" the services that the evidence does NOT justify, with the reason.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object', 'additionalProperties' => false,
            'required' => ['opportunities', 'not_recommended'],
            'properties' => [
                'opportunities' => ['type' => 'array', 'maxItems' => 7, 'items' => [
                    'type' => 'object', 'additionalProperties' => false,
                    'required' => ['type', 'title', 'rationale', 'supporting_evidence', 'expected_benefit', 'priority', 'confidence'],
                    'properties' => [
                        'type' => ['type' => 'string', 'enum' => self::TYPES],
                        'title' => $this->str(120),
                        'rationale' => $this->str(800),
                        'supporting_evidence' => ['type' => 'array', 'minItems' => 1, 'maxItems' => 6, 'items' => $this->str(80)],
                        'expected_benefit' => $this->str(400),
                        'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                        'confidence' => $this->confidence(),
                    ],
                ]],
                'not_recommended' => ['type' => 'array', 'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => ['type', 'reason'],
                    'properties' => ['type' => ['type' => 'string', 'enum' => self::TYPES], 'reason' => $this->str(300)],
                ]],
            ],
        ];
    }

    public function postValidate(array $result, EvidencePackage $evidence, array $context): array
    {
        $discarded = [];
        $result['opportunities'] = $this->filterByReference($result['opportunities'], 'supporting_evidence', $evidence, $discarded, 'opportunities');

        return ['result' => $result, 'discarded' => $discarded, 'errors' => []];
    }
}
