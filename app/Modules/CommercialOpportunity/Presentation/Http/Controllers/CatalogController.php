<?php

namespace App\Modules\CommercialOpportunity\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CommercialOpportunity\Application\CatalogService;
use App\Modules\CommercialOpportunity\Application\CatalogSynchronizer;
use App\Modules\CommercialOpportunity\Application\SignalRuleEvaluator;
use App\Modules\CommercialOpportunity\Domain\Models\CommercialService;
use App\Modules\CommercialOpportunity\Domain\Models\SignalDefinition;
use App\Modules\Core\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Service catalog and signal definitions, editable without code changes (admins). */
class CatalogController extends Controller
{
    public function __construct(private readonly CatalogService $catalog) {}

    public function page(): Response
    {
        Gate::authorize('analysis.view');

        return Inertia::render('Opportunities/Catalog', [
            'categories' => array_map(fn ($l) => __($l), config('discovery.categories')),
            'facts' => SignalRuleEvaluator::FACTS,
        ]);
    }

    public function index(CatalogSynchronizer $sync): JsonResponse
    {
        Gate::authorize('analysis.view');
        $sync->ensure();

        return ApiResponse::success([
            'services' => CommercialService::query()->orderBy('sort_order')->orderBy('id')->get()->map(fn ($s) => $s->only(['id', 'code', 'name', 'description', 'category', 'commercial_value', 'relevant_categories', 'is_active', 'sort_order']) + ['label' => __($s->name)]),
            'signals' => SignalDefinition::query()->with('services:id,code')->orderBy('id')->get()->map(fn ($s) => $s->only(['id', 'code', 'name', 'description', 'category', 'need', 'rule', 'priority', 'base_confidence', 'relevant_categories', 'is_active']) + ['label' => __($s->name), 'services' => $s->services->pluck('code')]),
        ]);
    }

    public function storeService(Request $request): JsonResponse
    {
        Gate::authorize('settings.manage');
        $data = $request->validate($this->serviceRules(true));

        return ApiResponse::success($this->catalog->saveService($data), 'Service saved.', 201);
    }

    public function updateService(Request $request, CommercialService $service): JsonResponse
    {
        Gate::authorize('settings.manage');

        return ApiResponse::success($this->catalog->saveService($request->validate($this->serviceRules(false)), $service), 'Service saved.');
    }

    public function storeSignal(Request $request): JsonResponse
    {
        Gate::authorize('settings.manage');
        $data = $request->validate($this->signalRules(true));

        return ApiResponse::success($this->catalog->createSignal($data), 'Signal saved.', 201);
    }

    public function updateSignal(Request $request, SignalDefinition $signal): JsonResponse
    {
        Gate::authorize('settings.manage');

        return ApiResponse::success($this->catalog->saveSignal($signal, $request->validate($this->signalRules(false))), 'Signal saved.');
    }

    private function serviceRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'code' => $create ? ['required', 'string', 'regex:/^[a-z0-9_]{2,60}$/', 'unique:commercial_services,code'] : ['prohibited'],
            'name' => [$req, 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000'],
            'category' => [$req, 'string', 'max:40'], 'commercial_value' => [$req, 'integer', 'min:0', 'max:100'],
            'relevant_categories' => ['nullable', 'array'], 'relevant_categories.*' => ['string', Rule::in(array_keys(config('discovery.categories')))],
            'is_active' => ['sometimes', 'boolean'], 'sort_order' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ];
    }

    private function signalRules(bool $create): array
    {
        $req = $create ? 'required' : 'sometimes';

        return [
            'code' => $create ? ['required', 'string', 'regex:/^[a-z0-9_]{2,60}$/', 'unique:opportunity_signal_definitions,code'] : ['prohibited'],
            'name' => [$req, 'string', 'max:120'], 'description' => ['nullable', 'string', 'max:1000'], 'need' => [$req, 'string', 'max:120'],
            'category' => ['sometimes', 'string', 'max:40'], 'priority' => [$req, Rule::in(['high', 'medium', 'low'])],
            'base_confidence' => ['sometimes', 'numeric', 'min:0', 'max:1'], 'rule' => [$req, 'array'],
            'relevant_categories' => ['nullable', 'array'], 'relevant_categories.*' => ['string', Rule::in(array_keys(config('discovery.categories')))],
            'services' => ['sometimes', 'array'], 'services.*' => ['string', 'exists:commercial_services,code'], 'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
