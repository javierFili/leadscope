<?php

namespace App\Modules\CommercialOpportunity\Presentation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\CommercialOpportunity\Application\LeadScoreService;
use App\Modules\Core\Presentation\Http\ApiResponse;
use App\Modules\Leads\Domain\Models\Company;
use App\Modules\Scoring\Application\ScoreProfileRepository;
use App\Modules\Scoring\Domain\Models\ScoreResult;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class LeadScoreController extends Controller
{
    public function show(Company $company, ScoreProfileRepository $profiles): JsonResponse
    {
        $this->authorize('view', $company);
        $result = ScoreResult::query()->with('factors')->where('company_id', $company->id)->where('type', 'lead')->where('is_latest', true)->first();
        $profile = $profiles->get('lead');

        return ApiResponse::success([
            'result' => $result ? [
                'score' => $result->score, 'coverage' => $result->coverage, 'confidence' => $result->confidence, 'category' => $result->reasons['category'] ?? null,
                'model_version' => $result->model_version, 'profile_version' => $result->profile_version, 'calculated_at' => $result->calculated_at?->toIso8601String(),
                'missing' => $result->missing ?? [],
                'factors' => $result->factors->map(fn ($f) => [
                    'factor' => $f->factor, 'label' => $f->label, 'value' => $f->value, 'weight' => $f->weight, 'contribution' => $f->contribution, 'available' => $f->available,
                    'detail' => $f->detail, 'evidence' => $f->evidence, 'confidence' => $f->confidence, 'missing_reason' => $f->missing_reason,
                ]),
            ] : null,
            'profile' => ['version' => $profile->version, 'weights' => $profile->weights()],
            'history' => ScoreResult::query()->where('company_id', $company->id)->where('type', 'lead')->latest('id')->limit(10)->get(['score', 'coverage', 'profile_version', 'model_version', 'calculated_at']),
        ]);
    }

    public function recalculate(Company $company, LeadScoreService $scores): JsonResponse
    {
        Gate::authorize('analysis.run');
        $scores->recalculate($company, true);

        return $this->show($company->fresh(), app(ScoreProfileRepository::class));
    }
}
