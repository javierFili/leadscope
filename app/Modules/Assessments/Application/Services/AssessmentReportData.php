<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Domain\Enums\CheckStatus;
use App\Modules\Assessments\Domain\Models\Assessment;

/** Read service for Reports: localized, self-contained section of the latest usable assessment. */
class AssessmentReportData
{
    public function __construct(private readonly AssessmentTypeRegistry $types) {}

    /** @return array<string, mixed>|null */
    public function section(int $companyId, string $type, string $locale): ?array
    {
        $a = Assessment::query()->where('company_id', $companyId)->where('type', $type)->usable()->latest('id')->with(['runs', 'findings'])->first();
        if (! $a) {
            return null;
        }
        $definition = $this->types->get($type);
        $detected = $a->findings->filter(fn ($f) => $f->status === CheckStatus::Detected)->sortBy(fn ($f) => $f->severity->rank())->values();
        $unavailable = $a->findings->filter(fn ($f) => in_array($f->status, [CheckStatus::NotAvailable, CheckStatus::NotConfigured, CheckStatus::Error], true));

        return [
            'uuid' => $a->uuid, 'status' => $a->status->value, 'score' => $a->score, 'coverage' => $a->coverage, 'confidence' => $a->confidence,
            'finished_at' => $a->finished_at?->toIso8601String(), 'stale' => $a->isStale(), 'target' => $a->target_url,
            'engine_version' => $a->engine_version, 'scoring_version' => $a->scoring_version, 'profile_version' => $a->score_profile_version,
            'categories' => collect($a->score_breakdown ?? [])->map(fn ($f) => ['label' => __($f['label'], [], $locale), 'value' => $f['value'], 'weight' => $f['weight'], 'available' => $f['available']])->all(),
            'by_severity' => $a->summary['by_severity'] ?? [],
            'findings' => $detected->map(fn ($f) => $f->translated($locale) + [
                'code' => $f->code, 'category' => __($definition->categories[$f->category] ?? $f->category, [], $locale), 'severity' => $f->severity->value,
                'confidence' => $f->confidence, 'evidence' => $f->evidence ?? [], 'affected' => $f->affected, 'reference' => $f->reference, 'analyzer' => "{$f->analyzer} v{$f->analyzer_version}",
            ])->all(),
            'not_evaluated' => $unavailable->map(fn ($f) => $f->translated($locale)['title'].' — '.$f->translated($locale)['description'])->unique()->values()->all(),
            'analyzers' => $a->runs->map(fn ($r) => ['analyzer' => $r->analyzer, 'version' => $r->analyzer_version, 'status' => $r->status->value])->all(),
        ];
    }
}
