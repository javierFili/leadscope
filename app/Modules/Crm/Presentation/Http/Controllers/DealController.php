<?php

namespace App\Modules\Crm\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Crm\Application\CrmPresenter;
use App\Modules\Crm\Application\DealService;
use App\Modules\Crm\Domain\Enums\DealStage;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Crm\Presentation\Http\Requests\MoveStageRequest;
use App\Modules\Crm\Presentation\Http\Requests\SaveDealRequest;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DealController extends Controller
{
    public function __construct(private readonly DealService $deals, private readonly CrmPresenter $presenter) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Deal::class);
        $filters = $request->validate([
            'status' => ['nullable', 'in:open,won,lost,all'], 'stage' => ['nullable', 'string'], 'owner' => ['nullable', 'string'],
            'q' => ['nullable', 'string', 'max:100'], 'company' => ['nullable', 'uuid'],
        ]);

        return ApiResponse::success($this->presenter->board($filters, $request->user()));
    }

    public function store(SaveDealRequest $request): JsonResponse
    {
        $company = Company::where('uuid', $request->validated('company'))->firstOrFail();
        $deal = $this->deals->create($company, $request->safe()->except('company'));

        return ApiResponse::success($this->presenter->deal($deal->fresh()), 'Deal created.', 201);
    }

    public function show(Deal $deal): JsonResponse
    {
        $this->authorize('view', $deal);

        return ApiResponse::success($this->presenter->deal($deal, true));
    }

    public function update(SaveDealRequest $request, Deal $deal): JsonResponse
    {
        return ApiResponse::success($this->presenter->deal($this->deals->update($deal, $request->validated())), 'Deal updated.');
    }

    public function stage(MoveStageRequest $request, Deal $deal): JsonResponse
    {
        $this->deals->moveStage($deal, DealStage::from($request->validated('stage')), $request->safe()->except('stage'));

        return ApiResponse::success($this->presenter->deal($deal->fresh(), true), 'Stage updated.');
    }

    public function acceptSuggestion(Deal $deal): JsonResponse
    {
        $this->authorize('update', $deal);

        return ApiResponse::success($this->presenter->deal($this->deals->acceptSuggestion($deal)->fresh(), true), 'Stage updated.');
    }

    public function dismissSuggestion(Deal $deal): JsonResponse
    {
        $this->authorize('update', $deal);

        return ApiResponse::success($this->presenter->deal($this->deals->dismissSuggestion($deal), true), 'Suggestion dismissed.');
    }

    public function destroy(Deal $deal): JsonResponse
    {
        $this->authorize('delete', $deal);
        $this->deals->delete($deal);

        return ApiResponse::success(null, 'Deal deleted.');
    }

    /** CRM block of the company file: deals, activities and communications. */
    public function company(Company $company): JsonResponse
    {
        $this->authorize('viewAny', Deal::class);

        return ApiResponse::success($this->presenter->company($company));
    }
}
