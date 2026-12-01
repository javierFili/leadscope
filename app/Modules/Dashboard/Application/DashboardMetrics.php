<?php

namespace App\Modules\Dashboard\Application;

use App\Modules\Core\Domain\Models\ActivityLog;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Outreach\Domain\Models\EmailDelivery;
use App\Modules\Outreach\Domain\Models\EmailDraft;
use App\Modules\Reports\Domain\Models\Report;
use App\Modules\Reports\Domain\Models\ReportVersion;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Read-only aggregates over the real data of every module. */
class DashboardMetrics
{
    /** @return array<string, mixed> */
    public function build(int $days, ?string $city): array
    {
        $to = CarbonImmutable::now();
        $from = $to->subDays($days)->startOfDay();
        $prevFrom = $from->subDays($days);
        $companies = fn () => Company::query()->when($city, fn ($q) => $q->where('city', $city));
        $inCompanies = fn (Builder $q) => $city ? $q->whereHas('company', fn ($c) => $c->where('city', $city)) : $q;
        $levels = config('scoring.levels');

        $count = fn (callable $make, CarbonImmutable $a, CarbonImmutable $b, string $col = 'created_at') => $make()->whereBetween($col, [$a, $b])->count();
        $delta = fn (int $now, int $prev) => $prev === 0 ? null : (int) round(($now - $prev) / $prev * 100);

        $newNow = $count($companies, $from, $to);
        $newPrev = $count($companies, $prevFrom, $from);
        $analysisQ = fn () => $inCompanies(WebsiteAnalysis::query()->whereIn('status', ['completed', 'partial']));
        $analyzedNow = $count($analysisQ, $from, $to, 'finished_at');
        $analyzedPrev = $count($analysisQ, $prevFrom, $from, 'finished_at');
        $reportsQ = fn () => ReportVersion::query()->when($city, fn ($q) => $q->whereHas('report.company', fn ($c) => $c->where('city', $city)));
        $reportsNow = $count($reportsQ, $from, $to, 'generated_at');
        $reportsPrev = $count($reportsQ, $prevFrom, $from, 'generated_at');

        return [
            'period' => ['days' => $days, 'from' => $from->toIso8601String(), 'to' => $to->toIso8601String(), 'city' => $city],
            'kpis' => [
                'total_companies' => ['value' => $companies()->count(), 'delta' => null],
                'new_leads' => ['value' => $newNow, 'delta' => $delta($newNow, $newPrev)],
                'websites_analyzed' => ['value' => $analyzedNow, 'delta' => $delta($analyzedNow, $analyzedPrev), 'total' => $companies()->whereNotNull('last_analyzed_at')->count()],
                'high_opportunities' => ['value' => $companies()->where('opportunity_score', '>=', $levels['high'])->count(), 'delta' => null], // legacy (API only)
                'high_leads' => ['value' => $companies()->whereIn('lead_category', ['strategic', 'high'])->count(), 'delta' => null],
                'reports_generated' => ['value' => $reportsNow, 'delta' => $delta($reportsNow, $reportsPrev)],
                'pending_emails' => ['value' => $inCompanies(EmailDraft::query()->whereIn('status', ['pending_review', 'approved', 'eligible_for_sending', 'queued']))->count(), 'delta' => null],
            ],
            'discovery_series' => $this->series($from, $to, [
                'discovered' => $companies()->whereBetween('created_at', [$from, $to])->selectRaw('DATE(created_at) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd'),
                'analyzed' => $analysisQ()->whereBetween('finished_at', [$from, $to])->selectRaw('DATE(finished_at) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd'),
            ]),
            'analysis_activity' => $this->series($from, $to, [
                'completed' => $inCompanies(WebsiteAnalysis::query()->whereIn('status', ['completed', 'partial']))->whereBetween('created_at', [$from, $to])->selectRaw('DATE(created_at) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd'),
                'failed' => $inCompanies(WebsiteAnalysis::query()->where('status', 'failed'))->whereBetween('created_at', [$from, $to])->selectRaw('DATE(created_at) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd'),
                'ai' => DB::table('ai_analyses')->where('status', 'completed')->whereBetween('created_at', [$from, $to])->selectRaw('DATE(created_at) d, COUNT(*) c')->groupBy('d')->pluck('c', 'd'),
            ]),
            'opportunity_distribution' => [
                'high' => $companies()->where('opportunity_score', '>=', $levels['high'])->count(),
                'medium' => $companies()->whereBetween('opportunity_score', [$levels['medium'], $levels['high'] - 1])->count(),
                'low' => $companies()->where('opportunity_score', '<', $levels['medium'])->count(),
                'pending' => $companies()->whereNull('opportunity_score')->count(),
            ],
            'lead_distribution' => collect(['strategic', 'high', 'medium', 'low', 'insufficient_data'])->mapWithKeys(fn ($c) => [$c => $companies()->where('lead_category', $c)->count()])
                ->put('pending', $companies()->whereNull('lead_category')->count())->all(),
            'website_score_distribution' => collect([[0, 19], [20, 39], [40, 59], [60, 79], [80, 100]])->map(fn ($r) => [
                'label' => "{$r[0]}–{$r[1]}", 'value' => $companies()->whereBetween('website_score', $r)->count(),
            ])->all(),
            'funnel' => $this->funnel($companies, $city),
            'crm' => $this->crm($city),
            'assessments' => app(AssessmentMetrics::class)->build($from, $city),
        ];
    }

    /** @return list<array{label: string, value: int}> */
    private function funnel(callable $companies, ?string $city): array
    {
        $companyIds = fn () => $companies()->select('id');

        return [
            ['label' => 'Discovered', 'value' => $companies()->count()],
            ['label' => 'Website analyzed', 'value' => $companies()->whereNotNull('last_analyzed_at')->count()],
            ['label' => 'Report generated', 'value' => Report::query()->whereIn('company_id', $companyIds())->where('current_version', '>', 0)->distinct()->count('company_id')],
            ['label' => 'Email drafted', 'value' => EmailDraft::query()->whereIn('company_id', $companyIds())->distinct()->count('company_id')],
            ['label' => 'Approved', 'value' => EmailDraft::query()->whereIn('company_id', $companyIds())->whereNotNull('approved_at')->distinct()->count('company_id')],
            ['label' => 'Contacted', 'value' => EmailDelivery::query()->join('email_drafts', 'email_drafts.id', '=', 'email_deliveries.email_draft_id')
                ->where('email_deliveries.status', 'sent')->whereIn('email_drafts.company_id', $companyIds())->distinct()->count('email_drafts.company_id')],
            ['label' => 'Converted', 'value' => $companies()->where('commercial_status', 'converted')->count()],
        ];
    }

    /**
     * CRM funnel: deals that ever reached each stage (from the stage history), plus outcomes.
     * Amounts are grouped by currency because different currencies are never added together.
     *
     * @return array<string, mixed>
     */
    private function crm(?string $city): array
    {
        $deals = fn () => Deal::query()->when($city, fn ($q) => $q->whereHas('company', fn ($c) => $c->where('city', $city)));
        $reached = DB::table('deal_stage_history')->whereIn('deal_id', $deals()->select('id'))->where('to_stage', '!=', DealStage::Lost->value)
            ->select('deal_id', 'to_stage')->get()->groupBy('deal_id')
            ->map(fn ($rows) => $rows->max(fn ($r) => DealStage::from($r->to_stage)->position()));
        $funnel = [];
        foreach ([...DealStage::open(), DealStage::Won] as $stage) {
            $funnel[] = ['stage' => $stage->value, 'label' => $stage->label(), 'value' => $reached->filter(fn ($p) => $p >= $stage->position())->count()];
        }

        return [
            'funnel' => $funnel,
            'open' => $deals()->open()->count(),
            'won' => $deals()->where('stage', DealStage::Won->value)->count(),
            'lost' => $deals()->where('stage', DealStage::Lost->value)->count(),
            'won_amount' => $deals()->where('stage', DealStage::Won->value)->whereNotNull('won_amount')->selectRaw('currency, SUM(won_amount) total')->groupBy('currency')->pluck('total', 'currency')->map(fn ($v) => (float) $v)->all(),
            'pipeline_amount' => $deals()->open()->whereNotNull('estimated_amount')->selectRaw('currency, SUM(estimated_amount) total')->groupBy('currency')->pluck('total', 'currency')->map(fn ($v) => (float) $v)->all(),
            'lost_reasons' => $deals()->where('stage', DealStage::Lost->value)->selectRaw('lost_reason, COUNT(*) n')->groupBy('lost_reason')->pluck('n', 'lost_reason')->map(fn ($v) => (int) $v)->all(),
        ];
    }

    /** @param array<string, Collection> $sets */
    private function series(CarbonImmutable $from, CarbonImmutable $to, array $sets): array
    {
        $labels = [];
        for ($d = $from; $d <= $to; $d = $d->addDay()) {
            $labels[] = $d->toDateString();
        }

        return ['labels' => $labels] + array_map(fn ($set) => array_map(fn ($day) => (int) ($set[$day] ?? 0), $labels), $sets);
    }

    public function recentActivity(int $limit = 10): array
    {
        $logs = ActivityLog::query()->with('user:id,name')->whereNotIn('action', ['auth.login', 'report.downloaded'])->latest('created_at')->limit($limit)->get();
        $companies = Company::withTrashed()->whereIn('id', $logs->pluck('company_id')->filter())->get(['id', 'uuid', 'name', 'area', 'city'])->keyBy('id');

        return $logs->map(fn (ActivityLog $a) => [
            'id' => $a->id, 'module' => $a->module, 'action' => $a->action, 'level' => $a->level, 'description' => $a->displayDescription(),
            'user' => $a->user?->name, 'created_at' => $a->created_at?->toIso8601String(),
            'company' => $a->company_id && isset($companies[$a->company_id]) ? $companies[$a->company_id]->only(['uuid', 'name', 'area', 'city']) : null,
        ])->all();
    }

    public function processes(int $limit = 10): array
    {
        return TrackedProcess::query()->with('user:id,name')
            ->where(fn ($q) => $q->whereIn('status', ['queued', 'running'])->orWhere('updated_at', '>=', now()->subDay()))
            ->orderByRaw("FIELD(status, 'running', 'queued', 'failed', 'completed', 'cancelled')")->latest('updated_at')->limit($limit)->get()
            ->map(fn (TrackedProcess $p) => [
                'uuid' => $p->uuid, 'module' => $p->module, 'type' => $p->type, 'label' => $p->displayLabel(), 'status' => $p->status->value,
                'progress' => ['current' => $p->progress_current, 'total' => $p->progress_total, 'percent' => $p->progressPercent()],
                'error' => $p->error_message, 'result' => $p->displayResult(), 'user' => $p->user?->name,
                'created_at' => $p->created_at?->toIso8601String(), 'started_at' => $p->started_at?->toIso8601String(), 'finished_at' => $p->finished_at?->toIso8601String(),
            ])->all();
    }
}
