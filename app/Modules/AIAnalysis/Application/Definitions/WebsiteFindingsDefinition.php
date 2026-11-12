<?php

namespace App\Modules\AIAnalysis\Application\Definitions;

use App\Modules\AIAnalysis\Application\Services\EvidencePackage;

class WebsiteFindingsDefinition extends BaseDefinition
{
    public const CATEGORIES = ['performance', 'mobile', 'seo', 'accessibility', 'security', 'contactability', 'best_practices', 'content'];

    public function type(): string
    {
        return 'website_findings';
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
        return "You are a senior web performance and UX auditor. You interpret Lighthouse/PageSpeed and homepage measurements for small local businesses and explain the findings in plain business language.\n\n".$this->groundingRules();
    }

    protected function task(array $context): string
    {
        return 'Produce the list of website findings (max 10), ordered by business impact, written in '.$this->language($context).'. '
            .'Each finding must cite exactly one source_metric from <allowed_reference_ids>, quote the observed value in "evidence", '
            .'and give a concrete recommendation. Confidence (0-1) expresses how strongly the evidence supports the finding. '
            .'Use "notes" to state relevant missing data.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => ['findings', 'notes'],
            'properties' => [
                'findings' => [
                    'type' => 'array', 'maxItems' => 10,
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['title', 'category', 'severity', 'description', 'evidence', 'recommendation', 'confidence', 'source_metric'],
                        'properties' => [
                            'title' => $this->str(120),
                            'category' => ['type' => 'string', 'enum' => self::CATEGORIES],
                            'severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
                            'description' => $this->str(800),
                            'evidence' => $this->str(400),
                            'recommendation' => $this->str(600),
                            'confidence' => $this->confidence(),
                            'source_metric' => $this->str(80),
                        ],
                    ],
                ],
                'notes' => ['type' => 'array', 'items' => $this->str(300)],
            ],
        ];
    }

    public function postValidate(array $result, EvidencePackage $evidence, array $context): array
    {
        $discarded = [];
        $result['findings'] = $this->filterByReference($result['findings'], 'source_metric', $evidence, $discarded, 'findings');

        return ['result' => $result, 'discarded' => $discarded, 'errors' => []];
    }
}
