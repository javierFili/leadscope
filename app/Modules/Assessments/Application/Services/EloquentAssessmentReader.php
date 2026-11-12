<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Domain\Contracts\AssessmentReader;
use App\Modules\Assessments\Domain\DTOs\AssessmentSnapshot;
use App\Modules\Assessments\Domain\Enums\CheckStatus;
use App\Modules\Assessments\Domain\Models\Assessment;

class EloquentAssessmentReader implements AssessmentReader
{
    public function latest(int $companyId, string $type): ?AssessmentSnapshot
    {
        $a = Assessment::query()->where('company_id', $companyId)->where('type', $type)->usable()->latest('id')
            ->with(['runs', 'findings'])->first();
        if (! $a) {
            return null;
        }
        $detected = $a->findings->filter(fn ($f) => $f->status === CheckStatus::Detected)
            ->sortBy(fn ($f) => $f->severity->rank())->values()
            ->map(fn ($f) => [
                'code' => $f->code, 'category' => $f->category, 'severity' => $f->severity->value, 'confidence' => (float) $f->confidence,
                'title' => $f->translated('en')['title'], 'evidence' => $f->evidence ?? [], 'analyzer' => $f->analyzer, 'affected' => $f->affected,
            ])->all();
        $checks = [];
        foreach ($a->findings as $f) {
            // A code may appear for several resources: "detected" wins.
            if (($checks[$f->code] ?? null) !== CheckStatus::Detected->value) {
                $checks[$f->code] = $f->status->value;
            }
        }

        return new AssessmentSnapshot(
            id: $a->id, uuid: $a->uuid, type: $a->type, status: $a->status->value, score: $a->score,
            coverage: (float) $a->coverage, confidence: (float) $a->confidence, finishedAt: $a->finished_at, expiresAt: $a->expires_at,
            detected: $detected, checks: $checks,
            observations: $a->runs->mapWithKeys(fn ($r) => [$r->analyzer => $r->data ?? []])->all(),
            analyzers: $a->runs->mapWithKeys(fn ($r) => [$r->analyzer => $r->status->value])->all(),
            scoringVersion: $a->scoring_version,
        );
    }
}
