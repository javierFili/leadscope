<?php

namespace App\Modules\Assessments\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Assessments\Application\Services\AssessmentComparator;
use App\Modules\Assessments\Application\Services\AssessmentPresenter;
use App\Modules\Assessments\Application\Services\AssessmentService;
use App\Modules\Assessments\Application\Services\AssessmentTypeRegistry;
use App\Modules\Assessments\Domain\Models\Assessment;
use App\Modules\Assessments\Domain\Models\AssessmentFinding;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AssessmentController extends Controller
{
    public function __construct(
        private readonly AssessmentService $service,
        private readonly AssessmentPresenter $presenter,
        private readonly AssessmentTypeRegistry $types,
    ) {}

    /** History of a company (optionally one type). */
    public function index(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('analysis.view');
        $v = $request->validate(['type' => ['nullable', Rule::in(array_keys($this->types->all()))]]);
        $items = Assessment::query()->where('company_id', $company->id)->when($v['type'] ?? null, fn ($q, $t) => $q->where('type', $t))
            ->latest('id')->limit(50)->get();

        return ApiResponse::success($items->map(fn ($a) => $this->presenter->summary($a)));
    }

    /** Latest execution of a type with findings, runs and progress (null when never run). */
    public function latest(Company $company, string $type): JsonResponse
    {
        Gate::authorize('analysis.view');
        abort_unless($this->types->has($type), 404);
        $latest = Assessment::query()->where('company_id', $company->id)->where('type', $type)->latest('id')->first();

        return ApiResponse::success($latest ? $this->presenter->detail($latest) : null);
    }

    public function store(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('analysis.run');
        $v = $request->validate(['type' => ['required', Rule::in(array_keys($this->types->all()))]]);
        $assessment = $this->service->request($company, $v['type']);

        return ApiResponse::success($this->presenter->summary($assessment), 'Assessment queued.', 202);
    }

    public function show(Assessment $assessment): JsonResponse
    {
        Gate::authorize('analysis.view');

        return ApiResponse::success($this->presenter->detail($assessment));
    }

    public function finding(AssessmentFinding $finding): JsonResponse
    {
        Gate::authorize('analysis.view');

        return ApiResponse::success($finding->toPayload() + ['assessment' => $finding->assessment->uuid]);
    }

    public function cancel(Assessment $assessment): JsonResponse
    {
        Gate::authorize('analysis.run');

        return ApiResponse::success($this->presenter->summary($this->service->cancel($assessment)), 'Assessment cancelled.');
    }

    public function retry(Assessment $assessment): JsonResponse
    {
        Gate::authorize('analysis.run');

        return ApiResponse::success($this->presenter->summary($this->service->retry($assessment)), 'Assessment queued.', 202);
    }

    public function compare(Assessment $fromAssessment, Assessment $toAssessment, AssessmentComparator $comparator): JsonResponse
    {
        Gate::authorize('analysis.view');
        abort_unless($fromAssessment->company_id === $toAssessment->company_id && $fromAssessment->type === $toAssessment->type, 404);

        return ApiResponse::success($comparator->compare($fromAssessment, $toAssessment));
    }
}
