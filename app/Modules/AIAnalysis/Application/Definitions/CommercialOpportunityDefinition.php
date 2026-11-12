<?php

namespace App\Modules\AIAnalysis\Application\Definitions;

use App\Modules\AIAnalysis\Application\Services\EvidencePackage;

/**
 * Commercial summary of the DETERMINISTIC opportunity analysis (signals,
 * services, Business Opportunity Score). The model explains and drafts; it
 * cannot add problems, services or metrics: every item must cite reference ids
 * from the evidence and every proposed service must be one the rules recommended.
 */
class CommercialOpportunityDefinition extends BaseDefinition
{
    public function type(): string
    {
        return 'commercial_opportunity';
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
        return "You are a senior digital consultant preparing a commercial brief for a sales team that offers web development, SEO, booking/ordering systems, security and e-mail configuration to small businesses.\n\n"
            .$this->groundingRules()
            ."\n- The Business Opportunity Score, the signals and the recommended services were computed by deterministic rules: explain them, never change, re-estimate or contradict them."
            ."\n- Only propose services listed in commercial_opportunity.recommended_services (use their exact service_code)."
            ."\n- Never invent vulnerabilities, technologies, revenue, budget or needs. Security findings come from passive checks: never describe them as a penetration test or certified audit."
            ."\n- Do not imply that the business can be contacted for marketing: contact data does not equal legal authorization (GDPR / art. 130 Codice Privacy).";
    }

    protected function task(array $context): string
    {
        return 'Write, in '.$this->language($context).', a commercial brief: a short summary, a factual profile of the business (only from verified company data), '
            .'the main problems (max 8, each citing evidence_refs such as "signal.x", "technical.y" or "security.z"), why they are an opportunity, '
            .'the proposed services (max 6, from recommended_services, each with a commercial argument and evidence_refs), an initial improvement proposal, '
            .'3–6 talking points for a first conversation, and the data limitations.';
    }

    public function schema(): array
    {
        $refs = ['type' => 'array', 'minItems' => 1, 'maxItems' => 6, 'items' => $this->str(80)];

        return [
            'type' => 'object', 'additionalProperties' => false,
            'required' => ['summary', 'business_profile', 'problems', 'opportunity_rationale', 'proposed_services', 'improvement_proposal', 'talking_points', 'limitations'],
            'properties' => [
                'summary' => $this->str(1200),
                'business_profile' => $this->str(800),
                'problems' => ['type' => 'array', 'maxItems' => 8, 'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => ['title', 'explanation', 'evidence_refs'],
                    'properties' => ['title' => $this->str(140), 'explanation' => $this->str(600), 'evidence_refs' => $refs],
                ]],
                'opportunity_rationale' => $this->str(1200),
                'proposed_services' => ['type' => 'array', 'maxItems' => 6, 'items' => [
                    'type' => 'object', 'additionalProperties' => false, 'required' => ['service_code', 'title', 'argument', 'evidence_refs', 'priority'],
                    'properties' => [
                        'service_code' => $this->str(60), 'title' => $this->str(140), 'argument' => $this->str(700),
                        'evidence_refs' => $refs, 'priority' => ['type' => 'string', 'enum' => ['high', 'medium', 'low']],
                    ],
                ]],
                'improvement_proposal' => $this->str(2000),
                'talking_points' => ['type' => 'array', 'maxItems' => 6, 'items' => $this->str(300)],
                'limitations' => ['type' => 'array', 'maxItems' => 8, 'items' => $this->str(300)],
            ],
        ];
    }

    public function postValidate(array $result, EvidencePackage $evidence, array $context): array
    {
        $discarded = [];
        $errors = [];
        if (! isset($evidence->facts['commercial_opportunity'])) {
            $errors[] = 'No opportunity analysis in the evidence.';
        }
        $allowedServices = array_column($evidence->facts['commercial_opportunity']['recommended_services'] ?? [], 'service_code');
        $result['problems'] = $this->filterByReference($result['problems'] ?? [], 'evidence_refs', $evidence, $discarded, 'problems');
        $services = $this->filterByReference($result['proposed_services'] ?? [], 'evidence_refs', $evidence, $discarded, 'proposed_services');
        $result['proposed_services'] = [];
        foreach ($services as $s) {
            if (in_array($s['service_code'], $allowedServices, true)) {
                $result['proposed_services'][] = $s;
            } else {
                $discarded[] = ['list' => 'proposed_services', 'item' => $s, 'reason' => 'service not recommended by the deterministic rules'];
            }
        }

        return ['result' => $result, 'discarded' => $discarded, 'errors' => $errors];
    }
}
