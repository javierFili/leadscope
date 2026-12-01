<?php

namespace App\Modules\Crm\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Crm\Application\ActivityService;
use App\Modules\Crm\Application\CrmPresenter;
use App\Modules\Crm\Domain\Enums\ActivityType;
use App\Modules\Crm\Domain\Models\CrmActivity;
use App\Modules\Crm\Domain\Models\Deal;
use App\Modules\Leads\Domain\Models\Company;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class CrmActivityController extends Controller
{
    public function __construct(private readonly ActivityService $activities, private readonly CrmPresenter $presenter) {}

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('crm.manage');
        $v = $request->validate([
            'company' => ['required', 'uuid'], 'deal' => ['nullable', 'uuid'],
            'type' => ['required', Rule::in(ActivityType::values())], 'direction' => ['nullable', 'in:outbound,inbound,internal'],
            'subject' => ['required', 'string', 'max:255'], 'body' => ['nullable', 'string', 'max:5000'],
            'due_at' => ['nullable', 'date'], 'outcome' => ['nullable', 'string', 'max:40'],
        ]);
        $company = Company::where('uuid', $v['company'])->firstOrFail();
        $deal = isset($v['deal']) ? Deal::where('uuid', $v['deal'])->firstOrFail() : null;

        return ApiResponse::success($this->presenter->activity($this->activities->log($company, $v, $deal)), 'Activity recorded.', 201);
    }

    public function complete(Request $request, CrmActivity $activity): JsonResponse
    {
        Gate::authorize('crm.manage');
        $v = $request->validate(['outcome' => ['nullable', 'string', 'max:40']]);

        return ApiResponse::success($this->presenter->activity($this->activities->complete($activity, $v['outcome'] ?? null)), 'Activity completed.');
    }

    /** My pending tasks across deals (for the pipeline page). */
    public function pending(Request $request): JsonResponse
    {
        Gate::authorize('crm.view');
        $items = CrmActivity::query()->with(['deal:id,uuid,title', 'user:id,name'])->whereNull('done_at')->whereNotNull('due_at')
            ->when(! $request->boolean('all'), fn ($q) => $q->where('user_id', $request->user()->id))
            ->orderBy('due_at')->limit(50)->get();

        return ApiResponse::success($items->map(fn ($a) => $this->presenter->activity($a)));
    }
}
