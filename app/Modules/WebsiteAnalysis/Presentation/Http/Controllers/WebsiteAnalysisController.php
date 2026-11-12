<?php

namespace App\Modules\WebsiteAnalysis\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\WebsiteAnalysis\Application\Services\AnalysisComparator;
use App\Modules\WebsiteAnalysis\Application\Services\AnalysisEvidenceBuilder;
use App\Modules\WebsiteAnalysis\Application\Services\WebsiteAnalysisService;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteAnalysis;
use App\Modules\WebsiteAnalysis\Domain\Models\WebsiteFinding;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WebsiteAnalysisController extends Controller
{
    public function page(): Response
    {
        Gate::authorize('analysis.view');

        return Inertia::render('WebsiteAnalysis/Index');
    }

    public function comparePage(WebsiteAnalysis $before, WebsiteAnalysis $after, AnalysisComparator $comparator): Response
    {
        Gate::authorize('analysis.view');
        abort_unless($before->company_id === $after->company_id, 404);

        return Inertia::render('WebsiteAnalysis/Compare', [
            'company' => $after->company->only(['uuid', 'name', 'website']),
            'comparison' => $comparator->compare($before, $after),
        ]);
    }

    /** Global list (Website Analysis menu). */
    public function index(Request $request): JsonResponse
    {
        Gate::authorize('analysis.view');
        $v = $request->validate(['status' => ['nullable', Rule::in(['queued', 'running', 'completed', 'partial', 'failed'])], 'search' => ['nullable', 'string', 'max:120']]);
        $page = WebsiteAnalysis::query()
            ->with(['company:id,uuid,name,website_score', 'runs:id,website_analysis_id,strategy,status,performance_score,seo_score'])
            ->withCount('findings')
            ->when($v['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($v['search'] ?? null, fn ($q, $s) => $q->whereHas('company', fn ($c) => $c->where('name', 'like', "%{$s}%")))
            ->latest()->paginate(20);

        return ApiResponse::success($page->getCollection()->map(fn ($a) => $this->summary($a)), meta: [
            'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem(),
        ]);
    }

    public function store(Company $company, WebsiteAnalysisService $service): JsonResponse
    {
        Gate::authorize('analysis.run');
        $analysis = $service->request($company);

        return ApiResponse::success(['uuid' => $analysis->uuid, 'status' => $analysis->status->value], 'Website analysis queued.', 202);
    }

    /** History of a company. */
    public function forCompany(Company $company): JsonResponse
    {
        Gate::authorize('analysis.view');
        $analyses = WebsiteAnalysis::query()->where('company_id', $company->id)->with('runs')->withCount('findings')->latest()->limit(50)->get();

        return ApiResponse::success($analyses->map(fn ($a) => $this->summary($a)));
    }

    public function show(WebsiteAnalysis $analysis, AnalysisEvidenceBuilder $evidence): JsonResponse
    {
        Gate::authorize('analysis.view');
        $analysis->load(['runs.metrics', 'runs.audits', 'company:id,uuid,name']);
        $process = $analysis->tracked_process_id ? TrackedProcess::find($analysis->tracked_process_id) : null;

        return ApiResponse::success($this->summary($analysis) + [
            'evidence' => $evidence->build($analysis),
            'homepage_signals' => $analysis->homepage_signals,
            'runs' => $analysis->runs->map(fn ($r) => [
                'strategy' => $r->strategy, 'status' => $r->status, 'url' => $r->url_analyzed, 'lighthouse_version' => $r->lighthouse_version,
                'fetched_at' => $r->fetched_at?->toIso8601String(), 'duration_ms' => $r->duration_ms, 'attempts' => $r->attempts, 'error' => $r->error_message,
                'has_field_data' => $r->has_field_data,
                'scores' => ['performance' => $r->performance_score, 'accessibility' => $r->accessibility_score, 'best_practices' => $r->best_practices_score, 'seo' => $r->seo_score],
                'metrics' => $r->metrics->map(fn ($m) => $m->only(['key', 'source', 'value', 'unit', 'display_value', 'rating', 'scope'])),
                'audits' => $r->audits->sortBy([['passed', 'asc'], ['weight', 'desc']])->values()->map(fn ($a) => $a->only(['audit_id', 'category', 'title', 'score', 'display_value', 'weight', 'passed'])),
            ]),
            'progress' => $process ? ['current' => $process->progress_current, 'total' => $process->progress_total, 'percent' => $process->progressPercent(), 'status' => $process->status->value] : null,
        ]);
    }

    public function findings(Company $company): JsonResponse
    {
        Gate::authorize('analysis.view');
        $latest = WebsiteAnalysis::query()->where('company_id', $company->id)->whereIn('status', ['completed', 'partial'])->latest()->first();
        if (! $latest) {
            return ApiResponse::success(['analysis' => null, 'findings' => []]);
        }
        $findings = $latest->findings()->get()->sortBy(fn ($f) => WebsiteFinding::SEVERITY_ORDER[$f->severity] ?? 9)->values();

        return ApiResponse::success([
            'analysis' => ['uuid' => $latest->uuid, 'finished_at' => $latest->finished_at?->toIso8601String()],
            'findings' => $findings->map(fn ($f) => $f->translated() + $f->only(['id', 'code', 'category', 'severity', 'source_metric', 'source', 'confidence', 'is_reviewed'])),
        ]);
    }

    public function reviewFinding(WebsiteFinding $finding): JsonResponse
    {
        Gate::authorize('analysis.view');
        $finding->update(['is_reviewed' => ! $finding->is_reviewed]);

        return ApiResponse::success(['is_reviewed' => $finding->is_reviewed]);
    }

    public function compare(WebsiteAnalysis $before, WebsiteAnalysis $after, AnalysisComparator $comparator): JsonResponse
    {
        Gate::authorize('analysis.view');
        abort_unless($before->company_id === $after->company_id, 404);

        return ApiResponse::success($comparator->compare($before, $after));
    }

    private function summary(WebsiteAnalysis $a): array
    {
        $runs = $a->relationLoaded('runs') ? $a->runs : collect();

        return [
            'uuid' => $a->uuid,
            'company' => $a->relationLoaded('company') && $a->company ? ['uuid' => $a->company->uuid, 'name' => $a->company->name, 'website_score' => $a->company->website_score] : null,
            'requested_url' => $a->requested_url,
            'final_url' => $a->final_url,
            'status' => $a->status->value,
            'version' => $a->analysis_version,
            'strategies' => $a->strategies,
            'scores' => $runs->mapWithKeys(fn ($r) => [$r->strategy => ['performance' => $r->performance_score, 'seo' => $r->seo_score, 'status' => $r->status]]),
            'findings_count' => $a->findings_count ?? null,
            'error_message' => $a->error_message,
            'duration_ms' => $a->duration_ms,
            'created_at' => $a->created_at?->toIso8601String(),
            'finished_at' => $a->finished_at?->toIso8601String(),
        ];
    }
}
