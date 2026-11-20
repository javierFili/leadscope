<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\AIAnalysis\Domain\Contracts\EvidenceContributor;
use App\Modules\AIAnalysis\Domain\DTOs\EvidenceContribution;
use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\Leads\Domain\Models\Company;

/**
 * Gives the AI the deterministic opportunity result: score, signals (citable as
 * "signal.<code>") with the finding refs that support them, and the services
 * the rules recommended. The AI can only explain these, never add or change them.
 */
class CommercialEvidenceContributor implements EvidenceContributor
{
    public function contribute(Company $company): ?EvidenceContribution
    {
        $a = OpportunityAnalysis::query()->where('company_id', $company->id)->where('is_latest', true)->with(['signals', 'services'])->first();
        if (! $a) {
            return null;
        }

        return new EvidenceContribution('commercial_opportunity', [
            'analysis_uuid' => $a->uuid,
            'computed_at' => $a->computed_at?->toIso8601String(),
            'business_opportunity_score' => $a->score,
            'classification' => $a->classification,
            'score_note' => 'Deterministic score computed by configurable rules. Do not change or re-estimate it.',
            'dimensions' => collect($a->breakdown)->map(fn ($f) => ['dimension' => $f['factor'], 'value' => $f['value'], 'weight' => $f['weight'], 'detail' => $f['detail']])->all(),
            'signals' => $a->signals->map(fn ($s) => [
                'ref' => "signal.{$s->code}", 'name' => $s->name, 'need' => $s->need, 'priority' => $s->priority, 'confidence' => $s->confidence,
                'evidence_refs' => array_values(array_unique(array_map(fn ($e) => $e['ref'], $s->evidence))),
            ])->all(),
            'recommended_services' => $a->services->map(fn ($s) => ['service_code' => $s->code, 'name' => $s->name, 'from_signals' => $s->signal_codes])->all(),
        ] + ((bool) settings('email.require_legal_basis', config('compliance.require_legal_basis'))
            ? ['contactability_note' => 'Finding a contact channel does not authorize sending marketing: GDPR and art. 130 of the Italian Privacy Code require a documented legal basis.']
            : []), $a->signals->map(fn ($s) => "signal.{$s->code}")->all(), array_map(fn ($c) => "Opportunity signal {$c}: insufficient data", $a->inputs['insufficient_data'] ?? []), ['opportunity_analysis_id' => $a->id]);
    }
}
