<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Core\Domain\Models\TrackedProcess;

/** API payloads of assessments (translated to the request locale). */
class AssessmentPresenter
{
    public function __construct(private readonly AssessmentTypeRegistry $types) {}

    public function summary(Assessment $a): array
    {
        $type = $this->types->has($a->type) ? $this->types->get($a->type) : null;

        return [
            'uuid' => $a->uuid, 'type' => $a->type, 'type_label' => $type ? __($type->label) : $a->type,
            'status' => $a->status->value, 'score' => $a->score, 'coverage' => $a->coverage, 'confidence' => $a->confidence,
            'summary' => $a->summary, 'target_url' => $a->target_url, 'trigger' => $a->trigger,
            'engine_version' => $a->engine_version, 'scoring_version' => $a->scoring_version, 'profile_version' => $a->score_profile_version,
            'error_message' => $a->error_message, 'duration_ms' => $a->duration_ms, 'stale' => $a->isStale(),
            'created_at' => $a->created_at?->toIso8601String(), 'started_at' => $a->started_at?->toIso8601String(),
            'finished_at' => $a->finished_at?->toIso8601String(), 'expires_at' => $a->expires_at?->toIso8601String(),
        ];
    }

    public function detail(Assessment $a): array
    {
        $a->loadMissing(['runs', 'findings']);
        $type = $this->types->has($a->type) ? $this->types->get($a->type) : null;
        $process = $a->tracked_process_id ? TrackedProcess::find($a->tracked_process_id) : null;
        $findings = $a->findings->sortBy([fn ($x, $y) => $this->statusOrder($x->status->value) <=> $this->statusOrder($y->status->value), fn ($x, $y) => $x->severity->rank() <=> $y->severity->rank()])->values();

        return $this->summary($a) + [
            'categories' => collect($type?->categories ?? [])->map(fn ($label, $key) => ['key' => $key, 'label' => __($label)])->values(),
            'breakdown' => collect($a->score_breakdown ?? [])->map(fn ($f) => ['label' => __($f['label'])] + $f)->values(),
            'runs' => $a->runs->map(fn ($r) => [
                'analyzer' => $r->analyzer, 'category' => $r->category, 'version' => $r->analyzer_version, 'status' => $r->status->value,
                'message' => $r->message, 'duration_ms' => $r->duration_ms, 'data' => $r->data, 'finished_at' => $r->finished_at?->toIso8601String(),
            ]),
            'findings' => $findings->map(fn ($f) => $f->toPayload()),
            'progress' => $process ? ['current' => $process->progress_current, 'total' => $process->progress_total, 'percent' => $process->progressPercent(), 'status' => $process->status->value] : null,
        ];
    }

    private function statusOrder(string $status): int
    {
        return ['detected' => 0, 'error' => 1, 'not_configured' => 2, 'not_available' => 3, 'not_detected' => 4, 'not_applicable' => 5][$status] ?? 9;
    }
}
