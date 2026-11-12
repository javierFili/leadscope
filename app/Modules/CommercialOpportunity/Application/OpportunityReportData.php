<?php

namespace App\Modules\CommercialOpportunity\Application;

use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\Leads\Domain\Models\Company;

/** Read service for Reports: localized snapshot of the latest opportunity analysis. */
class OpportunityReportData
{
    public function section(Company $company, string $locale): ?array
    {
        $a = OpportunityAnalysis::query()->where('company_id', $company->id)->where('is_latest', true)->with(['signals', 'services'])->first();
        if (! $a) {
            return null;
        }

        return [
            'uuid' => $a->uuid, 'score' => $a->score, 'classification' => $a->classification, 'coverage' => $a->coverage,
            'computed_at' => $a->computed_at?->toIso8601String(), 'profile_version' => $a->profile_version, 'scoring_version' => $a->scoring_version,
            'dimensions' => collect($a->breakdown)->map(fn ($f) => ['label' => __($f['label'], [], $locale), 'value' => $f['value'], 'weight' => $f['weight'], 'contribution' => $f['contribution'], 'available' => $f['available'], 'detail' => $f['detail']])->all(),
            'signals' => $a->signals->map(fn ($s) => [
                'code' => $s->code, 'name' => __($s->name, [], $locale), 'need' => __($s->need, [], $locale), 'priority' => $s->priority,
                'confidence' => $s->confidence, 'evidence' => array_map(fn ($e) => ($e['title'] ?? $e['ref']).(isset($e['severity']) ? " ({$e['severity']})" : ''), $s->evidence),
            ])->all(),
            'services' => $a->services->map(fn ($s) => ['code' => $s->code, 'name' => __($s->name, [], $locale), 'signals' => $s->signal_codes])->all(),
            'insufficient_data' => $a->inputs['insufficient_data'] ?? [],
        ];
    }
}
