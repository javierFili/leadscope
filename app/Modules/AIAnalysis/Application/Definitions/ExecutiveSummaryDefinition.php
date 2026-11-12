<?php

namespace App\Modules\AIAnalysis\Application\Definitions;

use App\Modules\AIAnalysis\Application\Services\EvidencePackage;

class ExecutiveSummaryDefinition extends BaseDefinition
{
    public function type(): string
    {
        return 'executive_summary';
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
        return "You write concise executive summaries of a company's website quality for a sales team. Be factual, neutral and specific.\n\n".$this->groundingRules();
    }

    protected function task(array $context): string
    {
        return 'Write the executive summary in '.$this->language($context).': a 3-5 sentence summary, main problems, strengths, opportunities and prioritized recommendations. '
            .'Problems, strengths and opportunities must cite an evidence_ref from <allowed_reference_ids>. List unavailable information explicitly.';
    }

    public function schema(): array
    {
        $point = fn () => ['type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'detail', 'evidence_ref'], 'properties' => [
            'title' => $this->str(120), 'detail' => $this->str(500), 'evidence_ref' => $this->str(80),
        ]];

        return [
            'type' => 'object', 'additionalProperties' => false,
            'required' => ['summary', 'main_problems', 'strengths', 'opportunities', 'recommendations', 'confidence', 'unavailable_information'],
            'properties' => [
                'summary' => $this->str(1500),
                'main_problems' => ['type' => 'array', 'maxItems' => 6, 'items' => $point()],
                'strengths' => ['type' => 'array', 'maxItems' => 5, 'items' => $point()],
                'opportunities' => ['type' => 'array', 'maxItems' => 5, 'items' => $point()],
                'recommendations' => ['type' => 'array', 'maxItems' => 6, 'items' => ['type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'detail', 'priority'], 'properties' => [
                    'title' => $this->str(120), 'detail' => $this->str(500), 'priority' => ['type' => 'string', 'enum' => ['low', 'medium', 'high']],
                ]]],
                'confidence' => $this->confidence(),
                'unavailable_information' => ['type' => 'array', 'items' => $this->str(200)],
            ],
        ];
    }

    public function postValidate(array $result, EvidencePackage $evidence, array $context): array
    {
        $discarded = [];
        foreach (['main_problems', 'strengths', 'opportunities'] as $list) {
            $result[$list] = $this->filterByReference($result[$list], 'evidence_ref', $evidence, $discarded, $list);
        }

        return ['result' => $result, 'discarded' => $discarded, 'errors' => []];
    }
}
