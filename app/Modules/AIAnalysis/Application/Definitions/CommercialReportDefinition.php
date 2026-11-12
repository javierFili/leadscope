<?php

namespace App\Modules\AIAnalysis\Application\Definitions;

use App\Modules\AIAnalysis\Application\Services\EvidencePackage;

class CommercialReportDefinition extends BaseDefinition
{
    public function type(): string
    {
        return 'commercial_report';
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
        return "You write the narrative sections of a professional business opportunity report addressed to the owner of a local business. Tone: respectful, clear, non-technical, no hype.\n\n".$this->groundingRules();
    }

    protected function task(array $context): string
    {
        return 'Write the report content in '.$this->language($context).'. Key findings must cite evidence_ref ids. Include a short methodology note (Google PageSpeed Insights lab/field data and a homepage check) and the data limitations.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object', 'additionalProperties' => false,
            'required' => ['title', 'overview', 'current_situation', 'key_findings', 'recommended_actions', 'opportunity_summary', 'methodology_note', 'data_limitations'],
            'properties' => [
                'title' => $this->str(150),
                'overview' => $this->str(1500),
                'current_situation' => $this->str(1500),
                'key_findings' => ['type' => 'array', 'maxItems' => 8, 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'explanation', 'evidence_ref', 'severity'], 'properties' => [
                    'title' => $this->str(120), 'explanation' => $this->str(700), 'evidence_ref' => $this->str(80), 'severity' => ['type' => 'string', 'enum' => ['low', 'medium', 'high', 'critical']],
                ]]],
                'recommended_actions' => ['type' => 'array', 'maxItems' => 8, 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'description', 'priority', 'expected_impact'], 'properties' => [
                    'title' => $this->str(120), 'description' => $this->str(700), 'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']], 'expected_impact' => $this->str(300),
                ]]],
                'opportunity_summary' => $this->str(1200),
                'methodology_note' => $this->str(800),
                'data_limitations' => ['type' => 'array', 'items' => $this->str(300)],
            ],
        ];
    }

    public function postValidate(array $result, EvidencePackage $evidence, array $context): array
    {
        $discarded = [];
        $result['key_findings'] = $this->filterByReference($result['key_findings'], 'evidence_ref', $evidence, $discarded, 'key_findings');

        return ['result' => $result, 'discarded' => $discarded, 'errors' => []];
    }
}
