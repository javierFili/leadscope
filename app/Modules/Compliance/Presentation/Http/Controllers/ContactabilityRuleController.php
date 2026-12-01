<?php

namespace App\Modules\Compliance\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Compliance\Application\ContactabilityRuleService;
use App\Modules\Compliance\Domain\Models\ContactabilityRule;
use App\Modules\Compliance\Presentation\Http\Requests\SaveContactabilityRuleRequest;
use App\Modules\Core\Presentation\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ContactabilityRuleController extends Controller
{
    public function __construct(private readonly ContactabilityRuleService $service) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('compliance.view');
        $country = strtoupper($request->string('country')->trim()->toString());
        $rules = ContactabilityRule::query()->with('reviewer:id,name')
            ->when(! $request->boolean('include_retired'), fn ($q) => $q->active())
            ->when($country !== '', fn ($q) => $q->where('country_code', $country))
            ->orderBy('country_code')->orderBy('channel')->orderBy('recipient_type')->orderBy('source_type')->orderByDesc('version')
            ->get();

        return ApiResponse::success($rules->map(fn (ContactabilityRule $r) => $r->toArray() + ['reviewer' => $r->reviewer?->name]));
    }

    public function store(SaveContactabilityRuleRequest $request): JsonResponse
    {
        return ApiResponse::success($this->service->create($request->validated()), 'Rule saved as a draft. It blocks contact until it is reviewed.', 201);
    }

    public function update(SaveContactabilityRuleRequest $request, ContactabilityRule $rule): JsonResponse
    {
        $saved = $this->service->update($rule, $request->validated());

        return ApiResponse::success($saved, $saved->is($rule) ? 'Draft updated.' : 'New draft version created. The reviewed version keeps applying until this one is reviewed.');
    }

    public function review(ContactabilityRule $rule): JsonResponse
    {
        Gate::authorize('compliance.rules.manage');

        return ApiResponse::success($this->service->review($rule), 'Rule reviewed: it now applies.');
    }

    public function retire(Request $request, ContactabilityRule $rule): JsonResponse
    {
        Gate::authorize('compliance.rules.manage');

        return ApiResponse::success($this->service->retire($rule, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason']), 'Rule retired.');
    }
}
