<?php

namespace App\Modules\Dashboard\Application;

use App\Modules\Assessments\Domain\Enums\AssessmentStatus;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Domain\Models\AssessmentFinding;
use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\CommercialOpportunity\Domain\Models\OpportunityService;
use App\Modules\Core\Support\Translatable;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/** Read-only aggregates of the assessment and opportunity modules (real queries, no placeholders). */
class AssessmentMetrics
{
    /** @return array<string, mixed> */
    public function build(CarbonImmutable $from, ?string $city): array
    {
        $inCity = fn (Builder $q, string $column = 'company_id') => $city ? $q->whereIn($column, fn ($s) => $s->select('id')->from('companies')->where('city', $city)->whereNull('deleted_at')) : $q;
        $latestIds = fn (string $type) => $inCity(Assessment::query()->where('type', $type)->whereIn('status', AssessmentStatus::usable()))
            ->selectRaw('MAX(id)')->groupBy('company_id');
        $latestOpp = fn () => $inCity(OpportunityAnalysis::query()->where('is_latest', true));
        $problems = fn (string $type, array $severities) => AssessmentFinding::query()->whereIn('assessment_id', $latestIds($type))
            ->where('status', 'detected')->whereIn('severity', $severities);

        $top = function (string $type) use ($problems) {
            $rows = $problems($type, ['critical', 'high', 'medium', 'low'])->selectRaw('code, ANY_VALUE(title) as title, ANY_VALUE(params) as params, COUNT(DISTINCT company_id) as companies')
                ->groupBy('code')->orderByDesc('companies')->limit(8)->get();

            return $rows->map(fn ($r) => ['code' => $r->code, 'label' => (string) Translatable::render($r->title, null, is_array($r->params) ? $r->params : []), 'value' => (int) $r->companies])->all();
        };
        $levels = $latestOpp()->selectRaw('classification, COUNT(*) c')->groupBy('classification')->pluck('c', 'classification');

        return [
            'technically_analyzed' => $inCity(Assessment::query()->where('type', 'technical')->whereIn('status', AssessmentStatus::usable()))->distinct()->count('company_id'),
            'security_analyzed' => $inCity(Assessment::query()->where('type', 'security')->whereIn('status', AssessmentStatus::usable()))->distinct()->count('company_id'),
            'with_security_problems' => $problems('security', ['critical', 'high', 'medium'])->distinct()->count('company_id'),
            'with_opportunities' => $latestOpp()->where('signals_count', '>', 0)->count(),
            'opportunity_levels' => collect(['high', 'medium', 'low', 'not_prioritized', 'insufficient_data'])->mapWithKeys(fn ($k) => [$k => (int) ($levels[$k] ?? 0)])->all(),
            'top_services' => OpportunityService::query()->whereIn('opportunity_analysis_id', $latestOpp()->select('id'))
                ->selectRaw('code, MIN(name) as name, COUNT(*) as c')->groupBy('code')->orderByDesc('c')->limit(8)->get()
                ->map(fn ($r) => ['code' => $r->code, 'label' => __($r->name), 'value' => (int) $r->c])->all(),
            'top_technical_problems' => $top('technical'),
            'top_security_problems' => $top('security'),
            'pending' => $inCity(Assessment::query()->whereIn('status', [AssessmentStatus::Pending, AssessmentStatus::Running]))->count(),
            'failed' => $inCity(Assessment::query()->where('status', AssessmentStatus::Failed)->where('created_at', '>=', $from))->count(),
            'partial' => $inCity(Assessment::query()->where('status', AssessmentStatus::PartiallyCompleted)->where('created_at', '>=', $from))->count(),
        ];
    }
}
