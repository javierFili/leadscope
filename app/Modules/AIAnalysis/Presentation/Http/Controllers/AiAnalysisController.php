<?php

namespace App\Modules\AIAnalysis\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\AIAnalysis\Application\Services\AiAnalysisService;
use App\Modules\AIAnalysis\Domain\Enums\AiAnalysisType;
use App\Modules\AIAnalysis\Domain\Models\AiAnalysis;
use App\Modules\AIAnalysis\Domain\Models\AiPromptVersion;
use App\Modules\Core\Domain\Exceptions\BusinessRuleException;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class AiAnalysisController extends Controller
{
    public function __construct(private readonly AiAnalysisService $service) {}

    public function store(Request $request, Company $company): JsonResponse
    {
        Gate::authorize('ai.run');
        $type = $request->validate(['type' => ['required', Rule::in(['executive_summary', 'website_findings', 'business_opportunities', 'commercial_report', 'commercial_opportunity'])]])['type'];
        $ai = $this->service->request(AiAnalysisType::from($type), $company);

        return ApiResponse::success($this->payload($ai), 'AI analysis queued.', 202);
    }

    public function full(Company $company): JsonResponse
    {
        Gate::authorize('ai.run');
        $analysis = $this->service->latestUsableAnalysis($company) ?? throw new BusinessRuleException('Run a website analysis first.', 'analysis_required');
        $items = $this->service->requestFullAnalysis($analysis);

        return ApiResponse::success(array_map(fn ($a) => $this->payload($a), $items), 'AI analyses queued.', 202);
    }

    public function forCompany(Company $company): JsonResponse
    {
        Gate::authorize('analysis.view');
        $all = AiAnalysis::query()->where('company_id', $company->id)->where('type', '!=', AiAnalysisType::EmailGeneration)
            ->with(['result', 'promptVersion:id,version'])->latest('id')->limit(60)->get();
        $latest = $all->groupBy(fn ($a) => $a->type->value)->map(fn ($group) => $this->payload($group->firstWhere('status.value', 'completed') ?? $group->first(), true));

        return ApiResponse::success(['latest' => $latest, 'history' => $all->map(fn ($a) => $this->payload($a))]);
    }

    public function show(AiAnalysis $aiAnalysis): JsonResponse
    {
        Gate::authorize($aiAnalysis->type === AiAnalysisType::EmailGeneration ? 'emails.view' : 'analysis.view');

        return ApiResponse::success($this->payload($aiAnalysis->load(['result', 'promptVersion:id,version']), true));
    }

    public function promptVersions(): JsonResponse
    {
        Gate::authorize('settings.manage');

        return ApiResponse::success(AiPromptVersion::query()->orderBy('type')->orderByDesc('id')->get()->map(fn ($p) => [
            'type' => $p->type, 'version' => $p->version, 'schema_version' => $p->schema_version, 'is_active' => $p->is_active,
            'checksum' => substr($p->checksum, 0, 12), 'created_at' => $p->created_at?->toIso8601String(),
            'system_prompt' => $p->system_prompt, 'schema' => $p->schema,
        ]));
    }

    private function payload(AiAnalysis $a, bool $withResult = false): array
    {
        return [
            'uuid' => $a->uuid, 'type' => $a->type->value, 'type_label' => __($a->type->label()), 'status' => $a->status->value,
            'provider' => $a->provider, 'model' => $a->model, 'prompt_version' => $a->promptVersion?->version, 'schema_version' => $a->schema_version,
            'language' => $a->language, 'input_tokens' => $a->input_tokens, 'output_tokens' => $a->output_tokens, 'duration_ms' => $a->duration_ms,
            'served_by_fallback' => $a->served_by_fallback, 'error_message' => $a->error_message, 'attempts' => $a->attempts,
            'created_at' => $a->created_at?->toIso8601String(), 'finished_at' => $a->finished_at?->toIso8601String(),
            'result' => $withResult ? $a->result?->result : null,
            'discarded_items' => $withResult ? count($a->result?->discarded_items ?? []) : null,
        ];
    }
}
