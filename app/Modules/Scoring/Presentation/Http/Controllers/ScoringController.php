<?php

namespace App\Modules\Scoring\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Core\Support\Translatable;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Scoring\Application\ScoreProfileRepository;
use App\Modules\Scoring\Application\ScoringService;
use App\Modules\Scoring\Domain\Models\ScoreResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class ScoringController extends Controller
{
    public function forCompany(Company $company): JsonResponse
    {
        Gate::authorize('leads.view');
        $latest = fn (string $type) => ScoreResult::query()->where('company_id', $company->id)->where('type', $type)->with('factors')->latest('id')->first();

        return ApiResponse::success([
            'website' => $this->payload($latest('website')),
            'opportunity' => $this->payload($latest('opportunity')),
            'levels' => config('scoring.levels'),
        ]);
    }

    public function recalculate(Company $company, ScoringService $scoring): JsonResponse
    {
        Gate::authorize('analysis.run');

        return ApiResponse::success($this->payload($scoring->scoreOpportunity($company)->load('factors')), 'Opportunity score recalculated.');
    }

    public function profiles(ScoreProfileRepository $repo): JsonResponse
    {
        Gate::authorize('settings.manage');

        return ApiResponse::success(collect(ScoreProfileRepository::types())->mapWithKeys(fn ($t) => [$t => $this->profilePayload($repo->get($t))]));
    }

    public function updateProfile(Request $request, string $type, ScoreProfileRepository $repo): JsonResponse
    {
        Gate::authorize('settings.manage');
        abort_unless(in_array($type, ScoreProfileRepository::types(), true), 404);
        $weights = $request->validate(['weights' => ['required', 'array'], 'weights.*' => ['required', 'integer', 'min:0', 'max:100']])['weights'];

        return ApiResponse::success($this->profilePayload($repo->updateWeights($type, array_map('intval', $weights))), __('Scoring weights updated. New calculations will use version :version.', ['version' => $repo->get($type)->version]));
    }

    private function profilePayload($p): array
    {
        return ['type' => $p->type, 'name' => __($p->name), 'version' => $p->version, 'rules' => $p->rules->map(fn ($r) => ['label' => __($r->label)] + $r->only(['factor', 'weight']))];
    }

    private function payload(?ScoreResult $r): ?array
    {
        if (! $r) {
            return null;
        }

        return [
            'score' => $r->score, 'coverage' => $r->coverage, 'reasons' => Translatable::render($r->reasons ?? []), 'profile_version' => $r->profile_version,
            'calculated_at' => $r->calculated_at?->toIso8601String(),
            'factors' => $r->factors->map(fn ($f) => ['label' => __($f->label), 'detail' => $f->detail ? __($f->detail) : null] + $f->only(['factor', 'value', 'weight', 'contribution', 'available'])),
        ];
    }
}
