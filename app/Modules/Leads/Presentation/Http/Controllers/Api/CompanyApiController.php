<?php

namespace App\Modules\Leads\Presentation\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Application\Services\CompanyQuery;
use App\Modules\Leads\Application\Services\CompanyService;
use App\Modules\Leads\Domain\DTOs\CompanyData;
use App\Modules\Leads\Domain\Enums\CommercialStatus;
use App\Modules\Leads\Domain\Enums\ContactType;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Leads\Presentation\Http\Requests\CompanyIndexRequest;
use App\Modules\Leads\Presentation\Http\Requests\CompanyRequest;
use App\Modules\Leads\Presentation\Http\Resources\CompanyDetailResource;
use App\Modules\Leads\Presentation\Http\Resources\CompanyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class CompanyApiController extends Controller
{
    public function __construct(private readonly CompanyService $service) {}

    public function index(CompanyIndexRequest $request, CompanyQuery $query): JsonResponse
    {
        $page = $query->paginate($request->validated(), $request->user(), (int) $request->input('per_page', 25));

        return ApiResponse::success(CompanyResource::collection($page));
    }

    public function show(Request $request, Company $company): JsonResponse
    {
        $this->authorize('view', $company);

        return ApiResponse::success(new CompanyDetailResource($company->load(['contacts', 'sources', 'assignee', 'locations', 'group'])));
    }

    public function store(CompanyRequest $request): JsonResponse
    {
        $data = $request->validated();
        $company = $this->service->create(CompanyData::fromArray(collect($data)->except(['email', 'email_source', 'force'])->all()), $request->boolean('force'));
        if (! empty($data['email'])) {
            $this->service->addContact($company, ContactType::Email, $data['email'], 'manual', $data['email_source']);
        }

        return ApiResponse::success(new CompanyDetailResource($company->fresh(['contacts', 'sources', 'locations', 'group'])), 'Company created.', 201);
    }

    public function update(CompanyRequest $request, Company $company): JsonResponse
    {
        $data = $request->validated();
        $company = $this->service->update($company, collect($data)->except(['email', 'email_source', 'force'])->all());
        if (! empty($data['email']) && ! $company->contacts()->where('type', ContactType::Email)->where('normalized_value', strtolower($data['email']))->exists()) {
            $this->service->addContact($company, ContactType::Email, $data['email'], 'manual', $data['email_source'] ?? null, primary: true);
        }

        return ApiResponse::success(new CompanyDetailResource($company->fresh(['contacts', 'sources', 'locations', 'group'])), 'Company updated.');
    }

    public function destroy(Company $company): JsonResponse
    {
        $this->authorize('delete', $company);
        $this->service->archive($company);

        return ApiResponse::success(null, 'Company archived.');
    }

    public function favorite(Request $request, Company $company): JsonResponse
    {
        $this->authorize('favorite', $company);
        $favorite = $this->service->toggleFavorite($company, $request->user());

        return ApiResponse::success(['is_favorite' => $favorite], $favorite ? 'Added to favorites.' : 'Removed from favorites.');
    }

    public function status(Request $request, Company $company): JsonResponse
    {
        $this->authorize('changeStatus', $company);
        $validated = $request->validate([
            'status' => ['required', Rule::enum(CommercialStatus::class)],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);
        $this->service->changeStatus($company, CommercialStatus::from($validated['status']), $validated['reason'] ?? null);

        return ApiResponse::success(['commercial_status' => $company->commercial_status->value], 'Status updated.');
    }

    public function duplicateCheck(CompanyRequest $request): JsonResponse
    {
        $data = CompanyData::fromArray(['name' => $request->input('name', '')] + collect($request->validated())->except(['email', 'email_source', 'force'])->all());
        $ignore = $request->filled('ignore') ? Company::where('uuid', $request->input('ignore'))->value('id') : null;
        $match = $this->service->previewDuplicate($data, $ignore);

        return ApiResponse::success([
            'classification' => $match->classification->value,
            'score' => $match->score,
            'reasons' => $match->reasonTexts(),
            'company' => $match->company ? ['uuid' => $match->company->uuid, 'name' => $match->company->name, 'address' => $match->company->formatted_address] : null,
        ]);
    }

    /** Multi-select actions from the leads table. */
    public function bulk(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'action' => ['required', Rule::in(['status', 'favorite', 'unfavorite', 'archive'])],
            'ids' => ['required', 'array', 'min:1', 'max:200'],
            'ids.*' => ['uuid'],
            'status' => ['required_if:action,status', 'nullable', Rule::enum(CommercialStatus::class)],
        ]);
        $companies = Company::whereIn('uuid', $validated['ids'])->get();
        $ability = ['status' => 'changeStatus', 'favorite' => 'favorite', 'unfavorite' => 'favorite', 'archive' => 'delete'][$validated['action']];
        foreach ($companies as $company) {
            $this->authorize($ability, $company);
        }

        DB::transaction(function () use ($companies, $validated, $request) {
            foreach ($companies as $company) {
                match ($validated['action']) {
                    'status' => $this->service->changeStatus($company, CommercialStatus::from($validated['status']), 'Bulk update'),
                    'favorite' => $company->isFavoriteOf($request->user()) ?: $this->service->toggleFavorite($company, $request->user()),
                    'unfavorite' => ! $company->isFavoriteOf($request->user()) ?: $this->service->toggleFavorite($company, $request->user()),
                    'archive' => $this->service->archive($company),
                };
            }
        });

        return ApiResponse::success(['affected' => $companies->count()], __(':count companies updated.', ['count' => $companies->count()]));
    }
}
