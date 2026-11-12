<?php

namespace App\Modules\CommercialOpportunity\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AIAnalysis\Application\Services\AiAnalysisService;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\CommercialOpportunity\Application\ContactabilityCompliance;
use App\Modules\CommercialOpportunity\Application\FullAnalysisOrchestrator;
use App\Modules\CommercialOpportunity\Application\OpportunityAnalysisService;
use App\Modules\CommercialOpportunity\Application\OpportunityPresenter;
use App\Modules\CommercialOpportunity\Application\OpportunityQuery;
use App\Modules\CommercialOpportunity\Domain\Models\CommercialService;
use App\Modules\CommercialOpportunity\Domain\Models\OpportunityAnalysis;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Domain\Models\TrackedProcess;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OpportunityController extends Controller
{
    public function __construct(private readonly OpportunityAnalysisService $service, private readonly OpportunityPresenter $presenter) {}

    public function page(): Response
    {
        Gate::authorize('analysis.view');

        return Inertia::render('Opportunities/Index', [
            'services' => CommercialService::query()->orderBy('sort_order')->get(['code', 'name'])->map(fn ($s) => ['code' => $s->code, 'name' => __($s->name)]),
            'classification' => config('commercial_opportunity.classification'),
        ]);
    }

    public function index(Request $request, OpportunityQuery $query): JsonResponse
    {
        Gate::authorize('analysis.view');
        $v = $request->validate([
            'classification' => ['nullable', Rule::in(['high', 'medium', 'low', 'not_prioritized', 'insufficient_data'])],
            'service' => ['nullable', 'string', 'max:60'], 'search' => ['nullable', 'string', 'max:120'], 'city' => ['nullable', 'string', 'max:120'],
            'sort' => ['nullable', Rule::in(array_keys(OpportunityQuery::SORTS))], 'direction' => ['nullable', Rule::in(['asc', 'desc'])],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:100'],
        ]);
        $page = $query->paginate($v, (int) ($v['per_page'] ?? 25));

        return ApiResponse::success($page->getCollection()->map(fn ($a) => $this->presenter->summary($a) + [
            'company' => $a->company?->only(['uuid', 'name', 'city', 'area', 'business_category', 'website']),
            'services' => $a->services->take(4)->map(fn ($s) => ['code' => $s->code, 'name' => __($s->name)])->values(),
        ]), meta: ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total(), 'from' => $page->firstItem(), 'to' => $page->lastItem()]);
    }

    /** Latest analysis + history + compliance status (kept separate from the score). */
    public function forCompany(Company $company, ContactabilityCompliance $compliance): JsonResponse
    {
        Gate::authorize('analysis.view');
        $latest = $this->service->latest($company);
        $history = OpportunityAnalysis::query()->where('company_id', $company->id)->latest('id')->limit(20)->get();
        $processing = TrackedProcess::query()->active()->where('type', 'opportunity_analysis')->where('company_id', $company->id)->exists();

        return ApiResponse::success([
            'latest' => $latest ? $this->presenter->detail($latest) : null,
            'history' => $history->map(fn ($a) => $this->presenter->summary($a)),
            'processing' => $processing,
            'compliance' => Gate::allows('compliance.view') ? $compliance->status($company) : null,
            'classification' => config('commercial_opportunity.classification'),
        ]);
    }

    public function show(OpportunityAnalysis $opportunityAnalysis): JsonResponse
    {
        Gate::authorize('analysis.view');

        return ApiResponse::success($this->presenter->detail($opportunityAnalysis));
    }

    public function store(Company $company): JsonResponse
    {
        Gate::authorize('analysis.run');
        $process = $this->service->request($company);

        return ApiResponse::success(['process' => $process->uuid], 'Opportunity analysis queued.', 202);
    }

    public function runAll(Company $company, FullAnalysisOrchestrator $orchestrator): JsonResponse
    {
        Gate::authorize('analysis.run');

        return ApiResponse::success($orchestrator->run($company), 'Analyses queued.', 202);
    }

    /** Claude writes the commercial summary from the deterministic analysis (never changes it). */
    public function aiSummary(Company $company, AiAnalysisService $ai): JsonResponse
    {
        Gate::authorize('ai.run');
        if (! $this->service->latest($company)) {
            throw new BusinessRuleException('Run the opportunity analysis before requesting the AI summary.', 'opportunity_required');
        }
        $analysis = $ai->request(AiAnalysisType::CommercialOpportunity, $company);

        return ApiResponse::success(['uuid' => $analysis->uuid, 'status' => $analysis->status->value], 'AI analysis queued.', 202);
    }
}
