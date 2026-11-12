<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Domain\Enums\CheckStatus;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Domain\Models\AssessmentFinding;

/** Differences between two executions of the same assessment type (by finding fingerprint). */
class AssessmentComparator
{
    /** @return array<string, mixed> */
    public function compare(Assessment $before, Assessment $after): array
    {
        $detected = fn (Assessment $a) => $a->findings()->where('status', CheckStatus::Detected->value)->get()->keyBy('fingerprint');
        $b = $detected($before);
        $a = $detected($after);
        $row = fn (AssessmentFinding $f) => ['code' => $f->code, 'category' => $f->category, 'severity' => $f->severity->value, 'title' => $f->translated()['title'], 'affected' => $f->affected];

        return [
            'before' => ['uuid' => $before->uuid, 'score' => $before->score, 'coverage' => $before->coverage, 'finished_at' => $before->finished_at?->toIso8601String(), 'scoring_version' => $before->scoring_version, 'profile_version' => $before->score_profile_version],
            'after' => ['uuid' => $after->uuid, 'score' => $after->score, 'coverage' => $after->coverage, 'finished_at' => $after->finished_at?->toIso8601String(), 'scoring_version' => $after->scoring_version, 'profile_version' => $after->score_profile_version],
            'score_delta' => $before->score !== null && $after->score !== null ? $after->score - $before->score : null,
            'new' => $a->diffKeys($b)->values()->map($row)->all(),
            'resolved' => $b->diffKeys($a)->values()->map($row)->all(),
            'changed' => $a->intersectByKeys($b)->filter(fn ($f, $k) => $f->severity !== $b[$k]->severity)
                ->map(fn ($f, $k) => $row($f) + ['previous_severity' => $b[$k]->severity->value])->values()->all(),
            'unchanged' => $a->intersectByKeys($b)->filter(fn ($f, $k) => $f->severity === $b[$k]->severity)->count(),
            'comparable' => $before->scoring_version === $after->scoring_version && $before->score_profile_version === $after->score_profile_version,
        ];
    }
}
