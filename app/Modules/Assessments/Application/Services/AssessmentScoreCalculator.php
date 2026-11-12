<?php

namespace App\Modules\Assessments\Application\Services;

use App\Modules\Assessments\Domain\DTOs\AssessmentTypeDefinition;
use App\Modules\Assessments\Domain\Enums\AnalyzerRunStatus;
use App\Modules\Assessments\Domain\Enums\CheckStatus;
use App\Modules\Assessments\Domain\Enums\Severity;
use App\Modules\Scoring\Application\ScoreProfileRepository;
use App\Modules\Scoring\Domain\DTOs\ScoreBreakdown;
use Illuminate\Support\Collection;

/**
 * Deterministic 0-100 score of an assessment from its findings (never from AI).
 *
 *   category value = max(0, 100 − Σ penalty(severity) × confidence)   over DETECTED findings
 *   score          = weighted average over EVALUATED categories (profile weights)
 *   coverage       = share of weight whose analyzers produced evidence
 *   confidence     = coverage × average confidence of evaluated checks
 *
 * Reproducible from the stored findings + profile version + scoring version.
 */
class AssessmentScoreCalculator
{
    public function __construct(private readonly ScoreProfileRepository $profiles) {}

    /**
     * @param  Collection<int, object{category: string, status: AnalyzerRunStatus}>  $runs
     * @param  Collection<int, object{category: string, status: CheckStatus, severity: Severity, confidence: float}>  $findings
     * @return array{breakdown: ScoreBreakdown, confidence: float, profile_version: int, scoring_version: string, summary: array<string, mixed>}
     */
    public function calculate(AssessmentTypeDefinition $type, Collection $runs, Collection $findings): array
    {
        $profile = $this->profiles->get($type->scoreProfile);
        $penalties = (array) config('assessments.severity_penalties');
        $values = [];

        foreach ($type->categories as $category => $label) {
            $categoryRuns = $runs->where('category', $category);
            $evaluated = $categoryRuns->contains(fn ($r) => $r->status === AnalyzerRunStatus::Completed);
            $detected = $findings->where('category', $category)->filter(fn ($f) => $f->status === CheckStatus::Detected);
            if (! $evaluated) {
                $reason = $categoryRuns->isEmpty() ? 'not run' : $categoryRuns->map(fn ($r) => $r->status->value)->unique()->implode(', ');
                $values[$category] = ['label' => $label, 'value' => null, 'detail' => "Not evaluated ({$reason})"];

                continue;
            }
            $penalty = $detected->sum(fn ($f) => ($penalties[$f->severity->value] ?? 0) * $f->confidence);
            $counts = $detected->groupBy(fn ($f) => $f->severity->value)->map->count();
            $detail = collect(Severity::ordered())->filter(fn ($s) => isset($counts[$s]))->map(fn ($s) => $counts[$s].' '.$s)->implode(', ');
            $values[$category] = ['label' => $label, 'value' => max(0, 100 - $penalty), 'detail' => $detail !== '' ? $detail : 'no issues detected'];
        }

        $breakdown = ScoreBreakdown::fromFactors($values, $profile->weights());
        $checked = $findings->filter(fn ($f) => $f->status->isEvaluated());
        $avgConfidence = $checked->isEmpty() ? 0.0 : (float) $checked->avg('confidence');

        $bySeverity = array_fill_keys(Severity::ordered(), 0);
        foreach ($findings->filter(fn ($f) => $f->status === CheckStatus::Detected) as $f) {
            $bySeverity[$f->severity->value]++;
        }
        $byStatus = $findings->groupBy(fn ($f) => $f->status->value)->map->count()->all();

        return [
            'breakdown' => $breakdown,
            'confidence' => round($breakdown->coverage / 100 * $avgConfidence, 3),
            'profile_version' => (int) $profile->version,
            'scoring_version' => (string) config('assessments.scoring_version'),
            'summary' => [
                'by_severity' => $bySeverity,
                'by_status' => $byStatus,
                'categories' => collect($values)->map(fn ($v, $k) => ['label' => $v['label'], 'evaluated' => $v['value'] !== null])->all(),
                'checks' => $findings->count(),
            ],
        ];
    }
}
