<?php

namespace App\Modules\Discovery\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Discovery\Application\Services\SectorDirectory;
use App\Modules\Discovery\Domain\Models\Sector;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Sector taxonomy administration (LeadScope 2.0, phase 2). Reading is open to discovery users; changes need settings.manage. */
class SectorController extends Controller
{
    public function __construct(private readonly SectorDirectory $sectors) {}

    public function page(): Response
    {
        Gate::authorize('discovery.view');

        return Inertia::render('Discovery/Sectors', ['googleTypes' => array_keys((array) config('discovery.categories'))]);
    }

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('discovery.view');

        return ApiResponse::success($this->sectors->tree($request->boolean('include_inactive')));
    }

    private function rules(bool $creating): array
    {
        return [
            'code' => [$creating ? 'required' : 'prohibited', 'string', 'max:60', 'regex:/^[a-z0-9_]+(\.[a-z0-9_]+)?$/', 'unique:sectors,code'],
            'parent_code' => [$creating ? 'nullable' : 'prohibited', 'string', Rule::exists('sectors', 'code')->whereNull('parent_id')],
            'name_es' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'name_en' => [$creating ? 'required' : 'sometimes', 'string', 'max:120'],
            'icp_fit' => ['sometimes', 'integer', 'between:0,100'],
            'active' => ['sometimes', 'boolean'],
            'google_types' => ['sometimes', 'array', 'max:20'],
            'google_types.*' => ['string', 'max:60', 'regex:/^[a-z_]+$/'],
            'search_terms' => ['sometimes', 'array'],
            'search_terms.*' => ['array', 'max:10'],
            'search_terms.*.*' => ['string', 'max:80'],
        ];
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('settings.manage');
        $data = $request->validate($this->rules(true));
        if (isset($data['parent_code'])) {
            $data['parent_id'] = Sector::where('code', $data['parent_code'])->value('id');
        }
        unset($data['parent_code']);

        return ApiResponse::success($this->sectors->create($data), 'Sector created.', 201);
    }

    public function update(Request $request, Sector $sector): JsonResponse
    {
        Gate::authorize('settings.manage');

        return ApiResponse::success($this->sectors->update($sector, $request->validate($this->rules(false))), 'Sector updated.');
    }
}
